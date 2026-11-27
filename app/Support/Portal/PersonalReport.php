<?php

namespace App\Support\Portal;

use App\Domain\Edition\Models\ScoringModel;
use App\Domain\Participants\Models\Entry;
use App\Domain\Ranking\Enums\ReportStatus;
use App\Domain\Ranking\Models\ConfidentialReport;
use App\Domain\Ranking\Models\PublicationItem;
use App\Domain\Testing\Enums\SampleRound;
use App\Support\DutchTime;
use Illuminate\Support\Collection;

/**
 * Leesmodel voor het officiële beoordelingsrapport (naar het aangeleverde rapportsjabloon): de
 * onderdelen met score en maximum, de totaalscore op 100 punten en de toelichting van het panel.
 * De scores komen uit de gekoppelde uitslag, niet uit de ranking; het rapport bestaat dus al vóór
 * de landelijke publicatie. Een bakker met de extra naturel-test heeft twee rapporten.
 */
final readonly class PersonalReport
{
    /**
     * @param  list<array{code: string, name: string, score: float|null, max: int, remark: string|null}>  $criteria
     * @param  bool  $concept  De cijfers zijn nog niet definitief; alleen op het scherm Keuring.
     */
    private function __construct(
        public Entry $entry,
        public ConfidentialReport $report,
        public array $criteria,
        public ?float $totalPoints,
        public ?float $grade,
        public ?int $cardCount,
        public bool $concept = false,
    ) {}

    /**
     * @param  bool  $preview  Ook een rapport dat nog niet is vrijgegeven; alleen voor de redactie in de backoffice.
     * @param  SampleRound  $round  Het hoofdproduct of de extra naturel-test.
     */
    public static function for(Entry $entry, bool $preview = false, SampleRound $round = SampleRound::Provincial): ?self
    {
        $entry->loadMissing(['company.primaryLocation', 'edition', 'province', 'confidentialReport', 'plainReport', 'publicationItems']);
        $report = $entry->reportFor($round);

        if ($report === null || (! $preview && ! $report->isPublished())) {
            return null;
        }

        return self::build($entry, $report);
    }

    /**
     * Het rapport bij één rapportrecord; de backoffice werkt met een lijst van rapporten.
     */
    public static function forReport(ConfidentialReport $report): ?self
    {
        $entry = $report->entry;

        if ($entry === null) {
            return null;
        }

        $entry->loadMissing(['company.primaryLocation', 'edition', 'province', 'publicationItems']);

        return self::build($entry, $report);
    }

    /**
     * De vrijgegeven rapporten van een bakker, het hoofdproduct eerst.
     *
     * @return list<self>
     */
    public static function publishedFor(Entry $entry): array
    {
        return array_values(array_filter([self::for($entry), self::for($entry, round: SampleRound::Plain)]));
    }

    /**
     * Het rapport zoals het wordt als het concept van het scherm Keuring nu definitief zou worden.
     * Bestaat alleen als alle cijfers zijn ingevuld; er wordt niets opgeslagen.
     */
    public static function concept(Entry $entry, SampleRound $round = SampleRound::Provincial): ?self
    {
        $entry->loadMissing(['company.primaryLocation', 'edition', 'province', 'judgingDraft', 'plainDraft']);
        $draft = $entry->draftFor($round);

        $model = ScoringModel::query()->where('edition_id', $entry->edition_id)->where('is_active', true)->with('criteria')->first();
        $criteria = ($model?->criteria ?? collect())->map(fn ($criterion): array => ['code' => $criterion->code, 'max' => (int) $criterion->max_points])->values()->all();
        $averages = $draft?->averages($criteria);

        if ($draft === null || $averages === null) {
            return null;
        }

        $report = new ConfidentialReport([
            'round' => $round,
            'strengths' => $draft->notes('strengths'),
            'opportunities' => $draft->notes('opportunities'),
            'criterion_remarks' => $draft::remarksFrom($draft->cards),
            'tested_on' => $draft->tested_on ?? DutchTime::display(now())->toDateString(),
            'status' => ReportStatus::Draft,
        ]);

        return new self(
            entry: $entry,
            report: $report,
            criteria: self::criteria($model->criteria, $averages, $report->criterion_remarks ?? []),
            totalPoints: round(array_sum($averages), 1),
            grade: $draft->grade($criteria, $entry->edition->settings->roundingDecimals),
            cardCount: count($draft->cards),
            concept: true,
        );
    }

    /**
     * Het rapport gaat over de keuring in de eigen provincie; de finale heeft een eigen uitslag.
     */
    public function roundLabel(): string
    {
        return 'Provinciale ronde';
    }

    /**
     * Het beoordeelde product, bijvoorbeeld "Oliebol naturel".
     */
    public function productLabel(): string
    {
        return $this->entry->productLabelFor($this->report->round);
    }

    public function city(): ?string
    {
        return $this->entry->company->primaryLocation?->city;
    }

    public function hasRemarks(): bool
    {
        return collect($this->criteria)->contains(fn (array $criterion): bool => filled($criterion['remark']));
    }

    public static function number(?float $value): string
    {
        return $value === null ? '–' : rtrim(rtrim(number_format($value, 1, ',', '.'), '0'), ',');
    }

    /**
     * De uitslag van het hoofdproduct staat in het publicatie-item; die van de naturel in het rapport zelf.
     */
    private static function build(Entry $entry, ConfidentialReport $report): self
    {
        if ($report->isPlain()) {
            $snapshot = $report->result_snapshot ?? [];
        } else {
            /** @var PublicationItem|null $item */
            $item = $entry->publicationItems
                ->filter(fn (PublicationItem $item) => $item->round === SampleRound::Provincial)
                ->sortByDesc('id')
                ->first();

            $snapshot = $item?->result_snapshot ?? [];
        }

        $model = ScoringModel::query()
            ->where('edition_id', $entry->edition_id)
            ->when(isset($snapshot['scoring_model_version']), fn ($query) => $query->where('version', $snapshot['scoring_model_version']), fn ($query) => $query->where('is_active', true))
            ->with('criteria')
            ->first();

        return new self(
            entry: $entry,
            report: $report,
            criteria: self::criteria($model?->criteria ?? collect(), $snapshot['criterion_averages'] ?? [], $report->criterion_remarks ?? []),
            totalPoints: isset($snapshot['total_raw']) ? round((float) $snapshot['total_raw'], 1) : null,
            grade: isset($snapshot['total']) ? (float) $snapshot['total'] : null,
            cardCount: isset($snapshot['card_count']) ? (int) $snapshot['card_count'] : null,
        );
    }

    /**
     * @param  Collection<int, mixed>  $criteria
     * @param  array<string, mixed>  $averages
     * @param  array<string, mixed>  $remarks
     * @return list<array{code: string, name: string, score: float|null, max: int, remark: string|null}>
     */
    private static function criteria(Collection $criteria, array $averages, array $remarks): array
    {
        return $criteria->map(fn ($criterion): array => [
            'code' => $criterion->code,
            'name' => $criterion->name,
            'score' => isset($averages[$criterion->code]) ? round((float) $averages[$criterion->code], 1) : null,
            'max' => (int) $criterion->max_points,
            'remark' => filled($remarks[$criterion->code] ?? null) ? (string) $remarks[$criterion->code] : null,
        ])->values()->all();
    }
}
