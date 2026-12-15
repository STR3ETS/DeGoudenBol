<?php

namespace App\Domain\Testing\Actions;

use App\Domain\Edition\Models\Edition;
use App\Domain\Platform\Services\AuditLogger;
use App\Domain\Testing\Contracts\ExclusionSource;
use App\Domain\Testing\Enums\AssignmentStatus;
use App\Domain\Testing\Enums\SampleRound;
use App\Domain\Testing\Enums\SampleStatus;
use App\Domain\Testing\Enums\SessionStatus;
use App\Domain\Testing\Models\Panelist;
use App\Domain\Testing\Models\Sample;
use App\Domain\Testing\Models\ServingExclusion;
use App\Domain\Testing\Models\TestSession;
use App\Support\DutchTime;
use Illuminate\Support\Facades\DB;

/**
 * Vereenvoudigde keuring (verzoek Gill 27 nov 2026): een ontvangen en genummerd monster staat vanzelf
 * klaar voor alle actieve panelleden, zonder dat iemand een sessie plant of een schema genereert.
 * Per dag is er één lopende sessie waar nieuwe monsters bij komen. Belangenconflicten en allergenen
 * sluiten een panellid uit, net als bij het gewone uitserveerschema.
 */
final class QueueSamplesForPanel
{
    public const string SESSION_PREFIX = 'Keuring ';

    public function __construct(
        private readonly ExclusionSource $exclusions,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Zet de monsters klaar als de editie dat wil. Zonder actieve panelleden gebeurt er niets;
     * een volgende aanroep (of het openen van het monster bij scorecontrole) haalt dat in.
     *
     * @param  iterable<Sample>  $samples
     */
    public function __invoke(iterable $samples): ?TestSession
    {
        /** @var array<int, TestSession> $sessions */
        $sessions = [];
        $today = null;

        foreach ($samples as $sample) {
            if (! $this->canQueue($sample)) {
                continue;
            }

            $panelists = $this->activePanelistIds($sample->edition_id);

            if ($panelists === []) {
                return null;
            }

            // Staat het monster al in een sessie (een eerdere dag), dan vullen we die aan; anders de sessie van vandaag.
            $session = $sample->sessions()->first();

            if ($session === null) {
                $session = $today ??= $this->sessionOfToday($sample->edition_id);
                $session->samples()->attach($sample->getKey(), ['serving_order' => $session->samples()->count() + 1]);
            } elseif (! str_starts_with((string) $session->name, self::SESSION_PREFIX) || ! $session->status->acceptsScorecards()) {
                continue;
            }

            $session->panelists()->syncWithoutDetaching($panelists);
            $sessions[$session->getKey()] = $session;
        }

        foreach ($sessions as $session) {
            $this->syncAssignments($session);
        }

        return $today ?? (array_values($sessions)[0] ?? null);
    }

    /**
     * Staat de vereenvoudigde keuring aan voor de editie van dit monster?
     */
    public function enabledFor(Sample $sample): bool
    {
        return (bool) Edition::query()->find($sample->edition_id)?->settings->autoQueueSamples;
    }

    /**
     * Zet één monster alsnog klaar als er panelleden zijn die het nog niet op hun lijst hebben,
     * bijvoorbeeld omdat de jury pas na de ontvangst is aangemaakt.
     */
    public function ensureFor(Sample $sample): void
    {
        if (! $this->canQueue($sample)) {
            return;
        }

        $active = count($this->activePanelistIds($sample->edition_id));
        $handled = $sample->assignments()->count() + ServingExclusion::query()->where('sample_id', $sample->getKey())->count();

        if ($active > 0 && $handled < $active) {
            $this([$sample]);
        }
    }

    private function canQueue(Sample $sample): bool
    {
        return in_array($sample->round, [SampleRound::Provincial, SampleRound::Plain, SampleRound::TieBreak, SampleRound::Final], true)
            && $sample->status->canBeServed()
            && $this->enabledFor($sample);
    }

    /**
     * @return list<int>
     */
    private function activePanelistIds(int $editionId): array
    {
        return Panelist::query()->active()
            ->where(fn ($query) => $query->whereNull('edition_id')->orWhere('edition_id', $editionId))
            ->pluck('id')
            ->all();
    }

    /**
     * De lopende sessie van vandaag voor deze editie, of een nieuwe.
     */
    private function sessionOfToday(int $editionId): TestSession
    {
        $today = DutchTime::display(now());
        $name = self::SESSION_PREFIX.$today->format('d-m-Y');

        $session = TestSession::query()
            ->where('edition_id', $editionId)
            ->where('round', SampleRound::Provincial)
            ->where('name', $name)
            ->where('status', SessionStatus::Running)
            ->first();

        if ($session === null) {
            $session = TestSession::query()->create([
                'edition_id' => $editionId,
                'round' => SampleRound::Provincial,
                'name' => $name,
                'starts_at' => now(),
                'ends_at' => $today->endOfDay()->utc(),
                'status' => SessionStatus::Running,
                'max_samples' => 1,
                'notes' => 'Automatisch aangemaakt bij ontvangst (vereenvoudigde keuring).',
            ]);

            $this->audit->record('session.auto_created', null, ['session' => $session->ulid], null);
        }

        return $session;
    }

    /**
     * Iedere combinatie van panellid en monster in de sessie krijgt een uitservering, behalve bij een
     * uitsluiting. Bestaande uitserveringen en ingediende kaarten blijven staan.
     */
    private function syncAssignments(TestSession $session): void
    {
        $session->load(['samples', 'panelists']);

        $excluded = [];

        foreach ($this->exclusions->exclusionsFor($session) as $exclusion) {
            $excluded[$exclusion->panelistId][$exclusion->sampleId] = $exclusion->reason;
        }

        DB::connection('testing')->transaction(function () use ($session, $excluded): void {
            $existing = $session->assignments()->get(['panelist_id', 'sample_id', 'serving_order']);
            $samples = $session->samples->filter(fn (Sample $sample) => $sample->status->canBeServed());

            foreach ($session->panelists as $panelist) {
                $mine = $existing->where('panelist_id', $panelist->getKey());
                $order = (int) $mine->max('serving_order');

                foreach ($samples as $sample) {
                    if ($mine->contains('sample_id', $sample->getKey())) {
                        continue;
                    }

                    $reason = $excluded[$panelist->getKey()][$sample->getKey()] ?? null;

                    if ($reason !== null) {
                        $session->exclusions()->firstOrCreate(
                            ['panelist_id' => $panelist->getKey(), 'sample_id' => $sample->getKey()],
                            ['reason_code' => $reason],
                        );

                        continue;
                    }

                    $session->assignments()->create([
                        'panelist_id' => $panelist->getKey(),
                        'sample_id' => $sample->getKey(),
                        'serving_order' => ++$order,
                        'status' => AssignmentStatus::Pending,
                    ]);
                }
            }

            Sample::query()->whereKey($samples->modelKeys())
                ->where('status', SampleStatus::Numbered)
                ->update(['status' => SampleStatus::Scheduled]);

            $session->forceFill([
                'max_samples' => max($session->max_samples, $session->samples->count()),
                'schedule_generated_at' => now(),
            ])->save();
        });
    }
}
