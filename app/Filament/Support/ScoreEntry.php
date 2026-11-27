<?php

namespace App\Filament\Support;

use App\Domain\Edition\Models\Edition;
use App\Domain\Edition\Models\ScoringModel;
use App\Domain\Platform\Enums\StaffRole;
use App\Domain\Testing\Actions\EnterPaperScorecard;
use App\Domain\Testing\Actions\QueueSamplesForPanel;
use App\Domain\Testing\Models\Sample;
use App\Domain\Testing\Models\ServingAssignment;
use App\Models\User;
use App\Support\DutchTime;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Throwable;

/**
 * Scores invoeren namens de jury (verzoek Gill 27 nov 2026): per monster alle kaarten op één scherm,
 * op testnummer en panelcode. Gedeeld door de lijst en de detailpagina van scorecontrole. Een
 * ingevoerde kaart is daarna net zo onveranderlijk als een kaart uit de panel-app.
 */
final class ScoreEntry
{
    public static function action(string $name = 'enterScores'): Action
    {
        return Action::make($name)
            ->label('Scores invoeren')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->modalWidth('5xl')
            ->modalSubmitActionLabel('Kaarten opslaan')
            ->fillForm(fn (): array => ['tested_on' => DutchTime::display(now())->toDateString()]);
    }

    public static function allows(): bool
    {
        return auth()->user()?->hasRole(StaffRole::Reviewer->value) ?? false;
    }

    public static function heading(Sample $sample): string
    {
        return "Scores invoeren voor monster {$sample->label()}";
    }

    public static function description(Sample $sample): string
    {
        return self::doubleEntry($sample)
            ? 'Vul per jurylid de kaart in. Een tweede medewerker voert dezelfde kaarten nog een keer in; pas bij twee gelijke invoeren telt een kaart mee. Een kaart die u leeg laat, slaan we over.'
            : 'Vul per jurylid de kaart in. Een kaart die u leeg laat, slaan we over; die kunt u later nog invoeren. Opgeslagen kaarten liggen vast.';
    }

    /**
     * Panelleden die dit monster nog moeten beoordelen. Zet het monster zo nodig eerst klaar voor de jury.
     *
     * @return Collection<int, ServingAssignment>
     */
    public static function pending(Sample $sample): Collection
    {
        if (! $sample->result?->isFinal()) {
            app(QueueSamplesForPanel::class)->ensureFor($sample);
        }

        $scored = $sample->scorecards()->pluck('panelist_id')->all();

        return $sample->assignments()->with('panelist')->whereNotIn('panelist_id', $scored)->get()
            ->sortBy(fn (ServingAssignment $assignment) => $assignment->panelist->display_code)
            ->values();
    }

    /**
     * @return list<Component>
     */
    public static function schema(Sample $sample): array
    {
        $criteria = ScoringModel::query()->where('edition_id', $sample->edition_id)->where('is_active', true)->with('criteria')->first()?->criteria ?? collect();

        $components = [
            DatePicker::make('tested_on')->label('Gekeurd op')->required()
                ->maxDate(DutchTime::display(now())->endOfDay())
                ->helperText('De dag waarop de jury dit monster heeft geproefd. Deze datum komt op het rapport.'),
        ];

        foreach (self::pending($sample) as $assignment) {
            $key = "cards.{$assignment->getKey()}";

            $components[] = Section::make("Jurylid {$assignment->panelist->display_code}")
                ->compact()
                ->schema([
                    Grid::make(['default' => 2, 'md' => 4])->schema($criteria->map(fn ($criterion) => TextInput::make("{$key}.scores.{$criterion->code}")
                        ->label("{$criterion->name} (max {$criterion->max_points})")
                        ->numeric()->integer()->minValue(0)->maxValue($criterion->max_points))->all()),
                    Grid::make(['default' => 1, 'md' => 2])->schema([
                        Textarea::make("{$key}.strengths")->label('Sterke punten')->rows(2),
                        Textarea::make("{$key}.opportunities")->label('Verbeterpunten')->rows(2),
                    ]),
                ]);
        }

        return $components;
    }

    /**
     * Verwerkt het formulier binnen een actie: bij een onvolledige kaart blijft het venster open.
     *
     * @param  array<string, mixed>  $data
     */
    public static function handle(Action $action, Sample $sample, array $data): void
    {
        try {
            $message = self::save($sample, $data, auth()->user());
        } catch (InvalidArgumentException $exception) {
            Notification::make()->title('Nog niet opgeslagen')->body($exception->getMessage())->warning()->send();
            $action->halt();

            return;
        } catch (Throwable $exception) {
            Notification::make()->title('Niet uitgevoerd')->body($exception->getMessage())->danger()->send();

            return;
        }

        Notification::make()->title($message)->success()->send();
    }

    /**
     * Slaat alle ingevulde kaarten op. Eerst alles controleren, dan pas opslaan: een half ingevulde
     * kaart houdt de hele invoer tegen, zodat er niets ongemerkt wegvalt.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws InvalidArgumentException bij een onvolledige kaart of een score buiten het bereik
     */
    public static function save(Sample $sample, array $data, User $by): string
    {
        $criteria = ScoringModel::query()->where('edition_id', $sample->edition_id)->where('is_active', true)->with('criteria')->first()?->criteria ?? collect();
        $pending = self::pending($sample)->keyBy(fn (ServingAssignment $assignment) => $assignment->getKey());
        $cards = [];

        foreach ($data['cards'] ?? [] as $assignmentId => $card) {
            $assignment = $pending->get((int) $assignmentId);
            $scores = array_filter($card['scores'] ?? [], fn (mixed $value): bool => $value !== null && $value !== '');
            $strengths = filled($card['strengths'] ?? null) ? trim((string) $card['strengths']) : null;
            $opportunities = filled($card['opportunities'] ?? null) ? trim((string) $card['opportunities']) : null;

            if ($assignment === null || ($scores === [] && $strengths === null && $opportunities === null)) {
                continue;
            }

            $code = $assignment->panelist->display_code;
            $validated = [];

            foreach ($criteria as $criterion) {
                $value = $scores[$criterion->code] ?? null;

                if ($value === null || ! is_numeric($value) || (int) $value != $value) {
                    throw new InvalidArgumentException("Jurylid {$code}: vul bij {$criterion->name} een heel getal in, of laat de hele kaart leeg.");
                }

                if ((int) $value < 0 || (int) $value > $criterion->max_points) {
                    throw new InvalidArgumentException("Jurylid {$code}: {$criterion->name} moet tussen 0 en {$criterion->max_points} liggen.");
                }

                $validated[$criterion->code] = (int) $value;
            }

            $cards[] = [$assignment, $validated, $strengths, $opportunities];
        }

        if ($cards === []) {
            throw new InvalidArgumentException('Er is nog geen kaart ingevuld.');
        }

        $testedAt = self::testedAt($data['tested_on'] ?? null);
        $enter = app(EnterPaperScorecard::class);
        $confirmed = 0;
        $mismatches = 0;

        foreach ($cards as [$assignment, $scores, $strengths, $opportunities]) {
            $outcome = $enter($assignment, $scores, $strengths, $opportunities, $by, $testedAt);
            $confirmed += $outcome->isConfirmed() ? 1 : 0;
            $mismatches += $outcome->mismatch ? 1 : 0;
        }

        $count = count($cards);

        return match (true) {
            $mismatches > 0 => "{$mismatches} van {$count} ".($count === 1 ? 'kaart wijkt' : 'kaarten wijken').' af van de eerdere invoer; controleer en voer opnieuw in.',
            $confirmed === $count => $count === 1 ? '1 kaart opgeslagen; de kaart telt mee.' : "{$count} kaarten opgeslagen; ze tellen mee.",
            default => 'Eerste invoer bewaard; een collega voert dezelfde kaarten als tweede in.',
        };
    }

    private static function doubleEntry(Sample $sample): bool
    {
        return Edition::query()->find($sample->edition_id)?->settings->paperDoubleEntry ?? true;
    }

    /**
     * Vandaag: het moment van invoeren. Een eerdere dag: die dag om 12:00, zodat de datum op het rapport klopt.
     */
    private static function testedAt(mixed $date): ?CarbonInterface
    {
        $date = is_string($date) ? substr($date, 0, 10) : null;

        if ($date === null || $date >= DutchTime::display(now())->toDateString()) {
            return null;
        }

        return DutchTime::toUtc("{$date} 12:00");
    }
}
