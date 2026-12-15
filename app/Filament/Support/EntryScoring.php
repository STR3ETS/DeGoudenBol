<?php

namespace App\Filament\Support;

use App\Domain\Participants\Enums\EntryStatus;
use App\Domain\Participants\Models\Entry;
use App\Domain\Ranking\Actions\PublishPersonalReport;
use App\Domain\Testing\Actions\FinalizeResult;
use App\Domain\Testing\Enums\SampleRound;
use App\Domain\Testing\Models\Sample;
use App\Domain\Vault\Services\VaultService;
use App\Filament\Resources\ConfidentialReports\ConfidentialReportResource;
use App\Models\User;
use App\Support\DutchTime;
use Filament\Actions\Action;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Throwable;

/**
 * De keuring vanaf de lijst met inschrijvingen (verzoek Bennie 27 nov 2026): scores invoeren, definitief
 * maken en het rapport openen of mailen op de naam van de bakker, in plaats van op het testnummer.
 *
 * De koppeling komt uit de kluis: alleen wie de kluis mag inzien (ontvangst of publicatie) én
 * scorecontrole doet, krijgt de keuringsknop, en iedere inzage wordt vastgelegd. De panel-app blijft
 * uitsluitend op testnummers werken.
 */
final class EntryScoring
{
    public const string VAULT_REASON = 'scores invoeren bij inschrijving';

    /**
     * Statussen waarin een inschrijving een genummerd monster kan hebben dat nog niet definitief is.
     *
     * @var list<EntryStatus>
     */
    private const array OPEN_STATUSES = [EntryStatus::Numbered, EntryStatus::Scored, EntryStatus::Reviewed];

    /**
     * Drie kolommen die samen de keuring van links naar rechts doorlopen: keuren, rapport, mailen.
     * Ze staan in de lijst direct na de status, zodat ze zonder schuiven in beeld zijn.
     *
     * @return list<TextColumn>
     */
    public static function columns(): array
    {
        return [
            TextColumn::make('keuring')
                ->label('Keuring')
                ->state(fn (Entry $record): ?string => self::allows($record) ? 'Keuren' : null)
                ->badge()
                ->color('primary')
                ->icon(Heroicon::OutlinedPencilSquare)
                ->tooltip('Scores van de jury invoeren en de uitslag definitief maken')
                ->placeholder('–')
                ->visible(fn (): bool => self::userMayJudge())
                ->action(self::judgeAction()),
            TextColumn::make('rapport')
                ->label('Rapport')
                ->state(fn (Entry $record): ?string => $record->confidentialReport === null ? null : 'Pdf of printen')
                ->badge()
                ->color('gray')
                ->icon(Heroicon::OutlinedDocumentArrowDown)
                ->tooltip('Opent het rapport; daar kunt u het printen of als pdf opslaan')
                ->placeholder('–')
                ->visible(fn (): bool => ConfidentialReportResource::canViewAny())
                ->url(fn (Entry $record): ?string => $record->confidentialReport === null ? null : route('documenten.rapporten', ['ids' => $record->confidentialReport->getKey()]), shouldOpenInNewTab: true),
            TextColumn::make('rapport_mail')
                ->label('Naar bakker')
                ->state(fn (Entry $record): ?string => match (true) {
                    $record->confidentialReport === null => null,
                    $record->confidentialReport->isPublished() => 'Gemaild '.DutchTime::format($record->confidentialReport->published_at, 'D MMM'),
                    default => 'Rapport mailen',
                })
                ->badge()
                ->color(fn (Entry $record): string => $record->confidentialReport?->isPublished() ? 'success' : 'primary')
                ->icon(fn (Entry $record): Heroicon => $record->confidentialReport?->isPublished() ? Heroicon::OutlinedCheck : Heroicon::OutlinedPaperAirplane)
                ->placeholder('–')
                ->visible(fn (): bool => ConfidentialReportResource::canViewAny())
                ->action(self::mailReportAction()),
        ];
    }

    /**
     * De keuringsknop verschijnt zodra de oliebollen binnen zijn en een testnummer hebben.
     */
    public static function allows(Entry $entry): bool
    {
        return in_array($entry->status, self::OPEN_STATUSES, true) && self::userMayJudge();
    }

    /**
     * Het open monster van deze inschrijving in een ronde: het nieuwste genummerde monster zonder
     * definitieve uitslag. Eén gelogde inzage in de kluis per verzoek, hoe vaak het scherm het ook nodig heeft.
     */
    public static function sample(Entry $entry, SampleRound $round = SampleRound::Provincial): ?Sample
    {
        return self::samples($entry, $round)->first(fn (Sample $sample): bool => ! $sample->result?->isFinal());
    }

    /**
     * Heeft deze inschrijving in deze ronde al een monster met een definitieve uitslag?
     */
    public static function hasFinishedSample(Entry $entry, SampleRound $round): bool
    {
        return self::samples($entry, $round)->contains(fn (Sample $sample): bool => (bool) $sample->result?->isFinal());
    }

    /**
     * De genummerde monsters van deze inschrijving in een ronde, nieuwste eerst (gelogde kluisinzage).
     *
     * @return Collection<int, Sample>
     */
    private static function samples(Entry $entry, SampleRound $round): Collection
    {
        $allowed = match ($round) {
            SampleRound::Provincial => self::allows($entry),
            SampleRound::Plain => $entry->plain_addon && self::userMayJudge(),
            default => self::userMayJudge(),
        };

        if (! $allowed) {
            return collect();
        }

        $attributes = request()->attributes;
        $key = self::sampleKey($entry, $round);

        if (! $attributes->has($key)) {
            $sampleIds = app(VaultService::class)->sampleIdsForEntry($entry->ulid, self::VAULT_REASON);

            $attributes->set($key, Sample::query()
                ->whereKey($sampleIds)
                ->where('round', $round)
                ->whereNotNull('sample_number')
                ->with('result')
                ->orderByDesc('id')
                ->get());
        }

        return $attributes->get($key);
    }

    /**
     * Na het binnenmelden bestaat er een nieuw monster; wat dit verzoek al had opgezocht klopt dan niet meer.
     */
    public static function forgetSample(Entry $entry, SampleRound $round = SampleRound::Provincial): void
    {
        request()->attributes->remove(self::sampleKey($entry, $round));
    }

    private static function sampleKey(Entry $entry, SampleRound $round): string
    {
        return 'entry-scoring.sample.'.$entry->getKey().'.'.$round->value;
    }

    /**
     * Wie zowel de kluis mag inzien als scores mag invoeren.
     */
    public static function userMayJudge(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ScoreEntry::allows() && app(VaultService::class)->allowsUser($user);
    }

    private static function judgeAction(): Action
    {
        // modal(): zonder dit bouwt de lijst het formulier al op om te zien of er een venster is,
        // en dat zou per regel een inzage in de kluis kosten.
        return ScoreEntry::action('judgeEntry')
            ->label('Keuren')
            ->modal()
            ->modalHeading(fn (Entry $record): string => "Keuring van {$record->public_name}")
            ->modalDescription(fn (Entry $record): string => self::description($record))
            ->modalSubmitActionLabel('Opslaan')
            ->visible(fn (Entry $record): bool => self::allows($record))
            ->schema(fn (Entry $record): array => self::schema($record))
            ->action(fn (Action $action, Entry $record, array $data, FinalizeResult $finalize) => self::judge($action, $record, $data, $finalize));
    }

    private static function mailReportAction(): Action
    {
        return Action::make('mailEntryReport')
            ->label('Rapport mailen')
            ->visible(fn (Entry $record): bool => ConfidentialReportResource::canViewAny() && $record->confidentialReport !== null && ! $record->confidentialReport->isPublished())
            ->requiresConfirmation()
            ->modalHeading(fn (Entry $record): string => "Rapport mailen naar {$record->public_name}?")
            ->modalDescription('De bakker krijgt één mail met de link naar zijn rapport in het portaal; daar kan hij het ook als pdf opslaan. De landelijke ranglijst blijft geheim.')
            ->modalSubmitActionLabel('Mailen')
            ->action(function (Entry $record, PublishPersonalReport $publish): void {
                try {
                    $publish($record->confidentialReport, auth()->user());
                } catch (InvalidArgumentException $exception) {
                    Notification::make()->title('Niet gemaild')->body($exception->getMessage())->warning()->send();

                    return;
                }

                Notification::make()->title('Rapport vrijgegeven en gemaild')->success()->send();
            });
    }

    /**
     * @return list<mixed>
     */
    private static function schema(Entry $entry): array
    {
        $sample = self::sample($entry);

        if ($sample === null) {
            return [];
        }

        return [
            ...ScoreEntry::schema($sample),
            Toggle::make('finalize')
                ->label('Uitslag direct definitief maken')
                ->helperText('Het cijfer ligt daarna vast en het conceptrapport komt klaar te staan. Dit kan niet worden teruggedraaid.'),
        ];
    }

    private static function description(Entry $entry): string
    {
        $sample = self::sample($entry);

        return $sample === null
            ? 'Voor deze bakker staat geen genummerd monster open.'
            : "Monster {$sample->label()}. ".ScoreEntry::description($sample);
    }

    /**
     * Slaat de ingevulde kaarten op en maakt de uitslag daarna definitief als dat is aangevinkt. Zonder
     * nieuwe kaarten kan alleen definitief maken ook: de kaarten staan er dan al.
     *
     * @param  array<string, mixed>  $data
     */
    private static function judge(Action $action, Entry $entry, array $data, FinalizeResult $finalize): void
    {
        $sample = self::sample($entry);

        if ($sample === null) {
            Notification::make()->title('Geen open monster')->body('Voor deze bakker staat geen genummerd monster open. Meld de oliebollen eerst binnen bij Ontvangst & registratie.')->warning()->send();

            return;
        }

        $wantsFinal = (bool) ($data['finalize'] ?? false);
        $messages = [];

        if (self::hasFilledCard($data) || ! $wantsFinal) {
            try {
                $messages[] = ScoreEntry::save($sample, $data, auth()->user());
            } catch (InvalidArgumentException $exception) {
                Notification::make()->title('Nog niet opgeslagen')->body($exception->getMessage())->warning()->send();
                $action->halt();

                return;
            }
        }

        if ($wantsFinal) {
            try {
                $result = $finalize($sample->refresh(), auth()->user());
                $messages[] = "Uitslag definitief: {$result->formattedTotal()}.";
            } catch (Throwable $exception) {
                Notification::make()->title('Nog niet definitief')->body(trim(implode(' ', $messages).' '.$exception->getMessage()))->warning()->send();

                return;
            }
        }

        Notification::make()->title(implode(' ', $messages))->success()->send();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function hasFilledCard(array $data): bool
    {
        foreach ($data['cards'] ?? [] as $card) {
            $scores = array_filter($card['scores'] ?? [], fn (mixed $value): bool => $value !== null && $value !== '');

            if ($scores !== [] || filled($card['strengths'] ?? null) || filled($card['opportunities'] ?? null)) {
                return true;
            }
        }

        return false;
    }
}
