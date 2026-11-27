<?php

namespace App\Filament\Resources\Samples\Pages;

use App\Domain\Edition\Models\ScoringModel;
use App\Domain\Platform\Enums\StaffRole;
use App\Domain\Testing\Actions\ApproveScoreCorrection;
use App\Domain\Testing\Actions\FinalizeResult;
use App\Domain\Testing\Actions\InvalidateScorecard;
use App\Domain\Testing\Actions\RecalculateResult;
use App\Domain\Testing\Actions\RequestScoreCorrection;
use App\Domain\Testing\Models\Panelist;
use App\Domain\Testing\Models\Sample;
use App\Domain\Testing\Models\Scorecard;
use App\Domain\Testing\Models\ScoreCorrection;
use App\Domain\Testing\Models\ServingAssignment;
use App\Domain\Testing\Services\ScoreCalculator;
use App\Filament\Resources\Samples\SampleResource;
use App\Filament\Support\ScoreEntry;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Scorecontrole per monster: kaarten nakijken, afwijkers en ontbrekende kaarten, papieren
 * invoer, correcties met vier ogen en de uitslag definitief maken.
 */
class ReviewSample extends ViewRecord
{
    protected static string $resource = SampleResource::class;

    protected string $view = 'filament.samples.review';

    /** @var Collection<int, ServingAssignment>|null */
    private ?Collection $pending = null;

    public function getTitle(): string
    {
        return 'Monster '.$this->getRecord()->label();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        /** @var Sample $sample */
        $sample = $this->getRecord()->fresh(['intake', 'result', 'sessions', 'scorecards.corrections', 'scorecards.panelist', 'assignments.panelist']);
        $model = ScoringModel::query()->where('edition_id', $sample->edition_id)->where('is_active', true)->with('criteria')->first();
        $calculator = app(ScoreCalculator::class);
        $codes = $model?->criteria->pluck('code')->all() ?? [];

        return [
            'sample' => $sample,
            'criteria' => $model?->criteria ?? collect(),
            'cards' => $sample->scorecards->sortBy(fn (Scorecard $card) => $card->panelist->display_code)->values(),
            'effective' => $sample->scorecards->mapWithKeys(fn (Scorecard $card) => [$card->getKey() => $calculator->effectiveScores($card, $codes)]),
            'outliers' => $sample->result?->flags['outliers'] ?? [],
            'pendingAssignments' => $this->pendingAssignments($sample),
            'canReview' => $this->canReview(),
            'hasPanel' => Panelist::query()->active()->exists(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('recalculate')
                ->label('Herberekenen')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->visible(fn () => $this->canReview() && ! $this->getRecord()->result?->isFinal())
                ->action(function (RecalculateResult $recalculate): void {
                    $recalculate($this->getRecord());
                    Notification::make()->title('Uitslag herberekend')->success()->send();
                }),
            Action::make('finalize')
                ->label('Definitief maken')
                ->icon(Heroicon::OutlinedCheckBadge)
                ->color('primary')
                ->requiresConfirmation()
                ->modalHeading('Uitslag definitief maken')
                ->modalDescription('Daarna wordt het testnummer via de kluis aan de deelnemer gekoppeld en gaat het resultaat naar de eerstvolgende publicatiebatch.')
                ->visible(fn () => $this->canReview() && ! $this->getRecord()->result?->isFinal() && $this->getRecord()->scorecards()->exists())
                ->action(function (FinalizeResult $finalize): void {
                    $this->run(fn () => $finalize($this->getRecord(), auth()->user()), 'Uitslag definitief gemaakt');
                }),
        ];
    }

    public function invalidateCardAction(): Action
    {
        return Action::make('invalidateCard')
            ->label('Ongeldig verklaren')
            ->color('danger')
            ->requiresConfirmation()
            ->schema([
                Textarea::make('reason')->label('Reden')->required()->rows(2),
            ])
            ->action(function (array $arguments, array $data, InvalidateScorecard $invalidate): void {
                $card = Scorecard::query()->findOrFail($arguments['card']);
                $this->run(fn () => $invalidate($card, $data['reason'], auth()->user()), 'Kaart ongeldig verklaard');
            });
    }

    public function requestCorrectionAction(): Action
    {
        return Action::make('requestCorrection')
            ->label('Correctie aanvragen')
            ->modalHeading('Invoerfout corrigeren')
            ->modalDescription('Alleen voor aantoonbare invoerfouten; het smaakoordeel verandert nooit. Een andere scorecontroleur keurt de correctie goed.')
            ->fillForm(function (array $arguments): array {
                $card = Scorecard::query()->findOrFail($arguments['card']);

                return ['scores' => $card->scores];
            })
            ->schema(fn (): array => [
                Grid::make(4)->schema($this->scoreInputs()),
                Textarea::make('reason')->label('Reden')->required()->rows(2),
            ])
            ->action(function (array $arguments, array $data, RequestScoreCorrection $request): void {
                $card = Scorecard::query()->findOrFail($arguments['card']);
                $this->run(fn () => $request($card, array_map('intval', $data['scores']), $data['reason'], auth()->user()), 'Correctie aangevraagd; een collega moet goedkeuren');
            });
    }

    public function approveCorrectionAction(): Action
    {
        return Action::make('approveCorrection')
            ->label('Goedkeuren')
            ->color('success')
            ->requiresConfirmation()
            ->action(function (array $arguments, ApproveScoreCorrection $approve): void {
                $correction = ScoreCorrection::query()->findOrFail($arguments['correction']);
                $this->run(fn () => $approve($correction, auth()->user()), 'Correctie goedgekeurd en verwerkt');
            });
    }

    public function rejectCorrectionAction(): Action
    {
        return Action::make('rejectCorrection')
            ->label('Afwijzen')
            ->color('gray')
            ->schema([
                Textarea::make('reason')->label('Reden van afwijzing')->required()->rows(2),
            ])
            ->action(function (array $arguments, array $data, ApproveScoreCorrection $approve): void {
                $correction = ScoreCorrection::query()->findOrFail($arguments['correction']);
                $this->run(fn () => $approve($correction, auth()->user(), approve: false, rejectionReason: $data['reason']), 'Correctie afgewezen');
            });
    }

    public function paperEntryAction(): Action
    {
        return ScoreEntry::action('paperEntry')
            ->modalHeading(fn (): string => ScoreEntry::heading($this->getRecord()))
            ->modalDescription(fn (): string => ScoreEntry::description($this->getRecord()))
            ->visible(fn () => $this->canReview() && ! $this->getRecord()->result?->isFinal() && $this->pendingAssignments($this->getRecord())->isNotEmpty())
            ->schema(fn (): array => ScoreEntry::schema($this->getRecord()))
            ->action(function (Action $action, array $data): void {
                ScoreEntry::handle($action, $this->getRecord(), $data);
                $this->pending = null;
            });
    }

    /**
     * @return array<int, TextInput>
     */
    private function scoreInputs(): array
    {
        $model = ScoringModel::query()->where('edition_id', $this->getRecord()->edition_id)->where('is_active', true)->with('criteria')->first();

        return $model?->criteria->map(fn ($criterion) => TextInput::make("scores.{$criterion->code}")
            ->label("{$criterion->name} (max {$criterion->max_points})")
            ->numeric()->integer()->minValue(0)->maxValue($criterion->max_points)->required())->all() ?? [];
    }

    /**
     * @return Collection<int, ServingAssignment>
     */
    private function pendingAssignments(Sample $sample): Collection
    {
        return $this->pending ??= ScoreEntry::pending($sample);
    }

    private function canReview(): bool
    {
        return auth()->user()?->hasRole(StaffRole::Reviewer->value) ?? false;
    }

    /**
     * Voert een actie uit en vertaalt een domeinfout naar een nette melding.
     */
    private function run(callable $callback, ?string $successTitle = null): void
    {
        try {
            $message = $callback();
            Notification::make()->title($successTitle ?? (is_string($message) ? $message : 'Verwerkt'))->success()->send();
        } catch (Throwable $exception) {
            Notification::make()->title('Niet uitgevoerd')->body($exception->getMessage())->danger()->send();
        }
    }
}
