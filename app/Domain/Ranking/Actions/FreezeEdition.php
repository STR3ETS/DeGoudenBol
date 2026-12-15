<?php

namespace App\Domain\Ranking\Actions;

use App\Domain\Edition\Enums\EditionStatus;
use App\Domain\Edition\Models\Edition;
use App\Domain\Participants\Enums\EntryStatus;
use App\Domain\Participants\Models\Entry;
use App\Domain\Platform\Services\AuditLogger;
use App\Domain\Ranking\Data\RankedPosition;
use App\Domain\Ranking\Enums\BatchStatus;
use App\Domain\Ranking\Enums\FinalistStatus;
use App\Domain\Ranking\Enums\SnapshotStatus;
use App\Domain\Ranking\Events\EditionFrozen;
use App\Domain\Ranking\Models\Finalist;
use App\Domain\Ranking\Models\PublicationItem;
use App\Domain\Testing\Enums\SampleRound;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Bevriezing (docs/04 §3): in één transactie de definitieve snapshot per provincie, de
 * provinciewinnaars en de finale-inschrijvingen. De lijsten blijven onder embargo tot de reveal
 * op de publicatiedag; erkenningen en assets volgen via EditionFrozen.
 *
 * Bevriezen kan zodra alle uitslagen zijn goedgekeurd (door een ander dan de indiener), ook als ze nog op hun
 * publicatiemoment wachten (dec 2026): dan kunnen beslisronde en finale vóór de publicatiedag en wordt
 * alles op dat moment tegelijk openbaar. Er mag geen keuring of uitslag meer openstaan, anders zou een
 * bakker stilletjes van de lijst vallen.
 */
final class FreezeEdition
{
    public function __construct(
        private readonly RecomputeRanking $recompute,
        private readonly AuditLogger $audit,
    ) {}

    public function __invoke(Edition $edition, ?User $by = null): Edition
    {
        if (! in_array($edition->status, [EditionStatus::Testing, EditionStatus::Closed], true)) {
            throw new LogicException('Alleen een editie in de testfase of gesloten fase kan worden bevroren (status: '.$edition->status->getLabel().').');
        }

        $this->assertNothingOpen($edition);

        $edition->loadMissing('provinces');
        $pending = [];

        foreach ($edition->provinces as $province) {
            $data = $this->recompute->provincial($edition, $province->getKey(), includeApproved: true);

            if ($data->needsTieBreak()) {
                // De beslisronde komt klaar te staan, ook als de lijst nog niet openbaar is.
                $this->recompute->syncTieBreakRounds($edition, $province->getKey(), $data);
                $pending[] = $province->name;
            }
        }

        if ($pending !== []) {
            throw new LogicException('Beslissende beoordeling nog niet afgerond in: '.implode(', ', $pending).'. De bevriezing wacht daarop.');
        }

        $frozen = DB::transaction(function () use ($edition, $by): Edition {
            $listLength = $edition->settings->provincialListLength;
            $finalists = 0;

            foreach ($edition->provinces as $province) {
                $snapshot = ($this->recompute)($edition, $province->getKey(), null, SnapshotStatus::Frozen, publish: false, includeApproved: true);
                $winner = $snapshot->positions()->where('position', 1)->first();

                if ($winner === null || Finalist::query()->where('edition_id', $edition->getKey())->where('entry_id', $winner->entry_id)->exists()) {
                    continue;
                }

                if ($finalists >= $edition->settings->maxFinalists) {
                    break;
                }

                Finalist::query()->create([
                    'edition_id' => $edition->getKey(),
                    'province_id' => $province->getKey(),
                    'entry_id' => $winner->entry_id,
                    'origin' => 'province_winner',
                    'province_position' => 1,
                    'status' => FinalistStatus::Invited,
                    'invited_at' => now(),
                ]);

                $finalists++;
            }

            $edition->forceFill(['status' => EditionStatus::Frozen])->save();

            $this->audit->record('edition.frozen', $edition, ['finalists' => $finalists, 'list_length' => $listLength], $by);

            return $edition;
        });

        EditionFrozen::dispatch($frozen);

        return $frozen;
    }

    /**
     * @return list<RankedPosition>
     */
    public function preview(Edition $edition, int $provinceId): array
    {
        return $this->recompute->provincial($edition, $provinceId, includeApproved: true)->positions;
    }

    /**
     * Een uitslag die nog niet is goedgekeurd of een keuring die nog openstaat, zou bij de bevriezing
     * buiten de lijst vallen. Dan eerst afmaken.
     */
    private function assertNothingOpen(Edition $edition): void
    {
        $unapproved = PublicationItem::query()
            ->where('round', SampleRound::Provincial->value)
            ->whereHas('batch', fn ($query) => $query->where('edition_id', $edition->getKey())->whereIn('status', [BatchStatus::Draft, BatchStatus::PendingApproval]))
            ->count();

        if ($unapproved > 0) {
            throw new LogicException("Nog {$unapproved} ".($unapproved === 1 ? 'uitslag is' : 'uitslagen zijn').' nog niet goedgekeurd. Dien de publicatie in en laat hem goedkeuren.');
        }

        $open = Entry::query()
            ->where('edition_id', $edition->getKey())
            ->whereIn('status', [EntryStatus::Received, EntryStatus::Numbered, EntryStatus::Scored, EntryStatus::Reviewed])
            ->count();

        if ($open > 0) {
            throw new LogicException("Nog {$open} ".($open === 1 ? 'bakker is' : 'bakkers zijn').' binnen maar niet definitief gekeurd. Maak die keuringen eerst definitief.');
        }
    }
}
