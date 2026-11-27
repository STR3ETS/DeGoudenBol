<?php

namespace App\Domain\Testing\Actions;

use App\Domain\Edition\Models\Edition;
use App\Domain\Platform\Services\AuditLogger;
use App\Domain\Testing\Data\PaperEntryOutcome;
use App\Domain\Testing\Enums\AssignmentStatus;
use App\Domain\Testing\Enums\SampleStatus;
use App\Domain\Testing\Enums\ScorecardSource;
use App\Domain\Testing\Models\PaperEntry;
use App\Domain\Testing\Models\Scorecard;
use App\Domain\Testing\Models\ServingAssignment;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * Kaart die de organisatie invoert namens een panellid (papieren kaart of notities). Standaard voeren
 * twee mensen onafhankelijk in en ontstaat pas bij twee gelijke invoeren een scorekaart met bron
 * "paper"; met de editie-instelling "dubbel invoeren" uit volstaat één invoer.
 */
final class EnterPaperScorecard
{
    public function __construct(
        private readonly RecalculateResult $recalculate,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, int>  $scores
     * @param  CarbonInterface|null  $testedAt  Moment van de keuring als de kaart achteraf wordt ingevoerd; standaard nu.
     */
    public function __invoke(ServingAssignment $assignment, array $scores, ?string $strengths, ?string $opportunities, User $enteredBy, ?CarbonInterface $testedAt = null): PaperEntryOutcome
    {
        $assignment->loadMissing(['sample', 'session']);

        if (Scorecard::query()->where('sample_id', $assignment->sample_id)->where('panelist_id', $assignment->panelist_id)->exists()) {
            throw new LogicException('Voor dit panellid en monster bestaat al een scorekaart.');
        }

        if (PaperEntry::query()->where('sample_id', $assignment->sample_id)->where('panelist_id', $assignment->panelist_id)->where('entered_by', $enteredBy->getKey())->exists()) {
            throw new LogicException('U heeft deze kaart al ingevoerd; de tweede invoer moet door iemand anders gebeuren.');
        }

        $entry = PaperEntry::query()->create([
            'sample_id' => $assignment->sample_id,
            'panelist_id' => $assignment->panelist_id,
            'test_session_id' => $assignment->test_session_id,
            'scores' => array_map('intval', $scores),
            'strengths' => $strengths,
            'opportunities' => $opportunities,
            'entered_by' => $enteredBy->getKey(),
        ]);

        if (! (Edition::query()->find($assignment->session->edition_id)?->settings->paperDoubleEntry ?? true)) {
            return new PaperEntryOutcome($entry, $this->confirm($assignment, $entry, $enteredBy, $testedAt), false);
        }

        $others = PaperEntry::query()
            ->where('sample_id', $assignment->sample_id)
            ->where('panelist_id', $assignment->panelist_id)
            ->whereKeyNot($entry->getKey())
            ->get();

        if ($others->isEmpty()) {
            return new PaperEntryOutcome($entry, null, false);
        }

        if ($others->first(fn (PaperEntry $other) => $other->matches($entry)) === null) {
            return new PaperEntryOutcome($entry, null, true);
        }

        return new PaperEntryOutcome($entry, $this->confirm($assignment, $entry, $enteredBy, $testedAt), false);
    }

    /**
     * Maakt van de invoer een onveranderlijke scorekaart en rekent de voorlopige uitslag opnieuw uit.
     */
    private function confirm(ServingAssignment $assignment, PaperEntry $entry, User $enteredBy, ?CarbonInterface $testedAt): Scorecard
    {
        $card = DB::connection('testing')->transaction(function () use ($assignment, $entry, $testedAt): Scorecard {
            $card = Scorecard::query()->create([
                'uuid' => (string) Str::uuid(),
                'sample_id' => $assignment->sample_id,
                'panelist_id' => $assignment->panelist_id,
                'test_session_id' => $assignment->test_session_id,
                'scores' => $entry->normalizedScores(),
                'strengths' => $entry->strengths,
                'opportunities' => $entry->opportunities,
                'submitted_at' => $testedAt ?? now(),
                'source' => ScorecardSource::Paper,
            ]);

            $assignment->forceFill(['status' => AssignmentStatus::Scored])->save();

            if (in_array($assignment->sample->status, [SampleStatus::Numbered, SampleStatus::Scheduled], true)) {
                $assignment->sample->forceFill(['status' => SampleStatus::Scored])->save();
            }

            return $card;
        });

        ($this->recalculate)($assignment->sample->refresh());
        $this->audit->record('scorecard.paper_confirmed', null, ['card' => $card->uuid], $enteredBy);

        return $card;
    }
}
