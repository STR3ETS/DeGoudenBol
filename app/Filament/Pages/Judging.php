<?php

namespace App\Filament\Pages;

use App\Domain\Edition\Models\Edition;
use App\Domain\Edition\Models\ScoringModel;
use App\Domain\Intake\Actions\AssignSampleNumber;
use App\Domain\Intake\Actions\ReceiveSample;
use App\Domain\Intake\Data\IntakeData;
use App\Domain\Participants\Enums\EntryStatus;
use App\Domain\Participants\Models\Entry;
use App\Domain\Ranking\Actions\PublishPersonalReport;
use App\Domain\Ranking\Models\ConfidentialReport;
use App\Domain\Ranking\Models\JudgingDraft;
use App\Domain\Testing\Actions\FinalizeResult;
use App\Domain\Testing\Actions\QueueSamplesForPanel;
use App\Domain\Testing\Enums\SampleRound;
use App\Domain\Testing\Models\Sample;
use App\Domain\Testing\Models\ServingAssignment;
use App\Filament\Resources\ConfidentialReports\ConfidentialReportResource;
use App\Filament\Support\EntryScoring;
use App\Filament\Support\ScoreEntry;
use App\Http\Controllers\Admin\DocumentController;
use App\Support\DutchTime;
use App\Support\Portal\PersonalReport;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Session;
use Livewire\Attributes\Url;
use Throwable;

/**
 * De keuring op één scherm (verzoek Bennie 27 nov 2026, naar zijn eigen rapportgenerator): links de
 * bakkers met hun cijfer, rechts per bakker vier tabbladen: beoordelen, rapport, certificaat en e-mail.
 * Het scherm doet de bestaande stappen achter elkaar (ontvangen, nummeren, klaarzetten voor de jury,
 * kaarten invoeren, definitief maken, rapport vrijgeven); de regels daarvan blijven gelden.
 *
 * Wat hier wordt ingetypt, bewaart het scherm vanzelf als concept (verzoek Gill en Raphael, 27 nov
 * 2026): aanpassen en wissen kan tot "Definitief maken". Pas dan ontstaan de scorekaarten, en die
 * zijn onveranderlijk. De teksten op het rapport blijven daarna aan te passen.
 *
 * Wie de extra naturel-test kocht, heeft twee keuringen: bovenaan kies je "Krentenbol" of "Naturel".
 * De naturel is een tweede monster met een eigen testnummer, eigen kaarten en een eigen rapport; hij
 * telt niet mee voor de ranglijst en verandert de status van de inschrijving niet.
 *
 * Wie hier keurt, ziet welke bakker bij welk testnummer hoort. Het scherm is er daarom alleen voor wie
 * de kluis mag inzien én scores mag invoeren; iedere inzage wordt vastgelegd. Namen staan standaard uit.
 */
class Judging extends Page
{
    public const array TABS = ['beoordelen' => 'Beoordelen', 'rapport' => 'Rapport', 'certificaat' => 'Certificaat', 'mail' => 'E-mail'];

    /** Aantal oliebollen dat het systeem vastlegt als hier wordt binnengemeld (het vaste aantal per deelname). */
    private const int DEFAULT_PIECE_COUNT = 20;

    protected string $view = 'filament.pages.keuring';

    protected static ?string $slug = 'keuring';

    protected static ?string $title = 'Keuring';

    protected static ?string $navigationLabel = 'Keuring';

    protected static ?int $navigationSort = -1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    #[Url(as: 'bakker')]
    public ?string $selected = null;

    #[Url(as: 'tab')]
    public string $tab = 'beoordelen';

    /** Welke keuring van de bakker open staat: "krenten" (het hoofdproduct) of "naturel" (de extra test). */
    #[Url(as: 'product')]
    public string $product = 'krenten';

    /** Namen verbergen: de lijst en het scherm tonen alleen de deelnemercode. */
    #[Session]
    public bool $blind = true;

    public string $search = '';

    public string $sort = 'code';

    public string $testedOn = '';

    /** Langste tekst die het scherm in een tekstvak van het rapport bewaart. */
    private const int REPORT_TEXT_LENGTH = 2000;

    /** @var array<string, array{scores?: array<string, mixed>, remarks?: array<string, mixed>, strengths?: ?string, opportunities?: ?string}> Het concept: ingevulde kaarten per jurycode. */
    public array $cards = [];

    /** @var array{strengths: string, opportunities: string, remarks: array<string, mixed>} De teksten op het rapport, zodra het cijfer vastligt. */
    public array $texts = ['strengths' => '', 'opportunities' => '', 'remarks' => []];

    /** Tijdstip waarop het scherm voor het laatst iets bewaarde, om te laten zien dat opslaan vanzelf gaat. */
    public string $savedAt = '';

    public static function canAccess(): bool
    {
        return EntryScoring::userMayJudge();
    }

    public function mount(): void
    {
        $this->testedOn = DutchTime::display(now())->toDateString();

        if (! array_key_exists($this->tab, self::TABS)) {
            $this->tab = 'beoordelen';
        }

        if ($this->selected === null || $this->current() === null) {
            $this->selected = $this->rows[0]['ulid'] ?? null;
            unset($this->current);
        }

        $this->loadWork();
    }

    /**
     * Opslaan gaat vanzelf: iedere wijziging in een veld wordt meteen bewaard.
     */
    public function updated(string $property): void
    {
        if ($property === 'testedOn' || str_starts_with($property, 'cards.')) {
            $this->storeDraft();
        }

        if (str_starts_with($property, 'texts.')) {
            $this->storeTexts();
        }
    }

    public function getSubheading(): ?string
    {
        return 'Per bakker: binnenmelden, cijfers invullen, rapport en certificaat maken en mailen. Opslaan gaat vanzelf.';
    }

    /**
     * De bakkers van deze editie die betaald hebben, met waar ze staan in de keuring.
     *
     * @return list<array{ulid: string, code: string, name: string, province: string, state: string, grade: ?float, concept: ?float, filled: int, plain: ?array{grade: ?float, concept: ?float, filled: int}}>
     */
    #[Computed]
    public function rows(): array
    {
        $edition = Edition::current();

        if ($edition === null) {
            return [];
        }

        $criteria = $this->criteria();
        $decimals = $edition->settings->roundingDecimals;

        $rows = Entry::query()
            ->where('edition_id', $edition->getKey())
            ->whereIn('status', [...self::waitingStatuses(), ...self::openStatuses(), ...self::doneStatuses()])
            ->with(['province', 'publicationItems', 'judgingDraft', 'plainDraft', 'plainReport'])
            ->get()
            ->map(function (Entry $entry) use ($criteria, $decimals): array {
                $state = self::state($entry);
                $draft = $state === 'open' ? $entry->judgingDraft : null;

                return [
                    'ulid' => $entry->ulid,
                    'code' => self::code($entry),
                    'name' => $entry->public_name,
                    'province' => (string) $entry->province?->name,
                    'state' => $state,
                    'grade' => self::grade($entry),
                    'concept' => $draft?->grade($criteria, $decimals),
                    'filled' => $draft?->filled($criteria) ?? 0,
                    'plain' => ! $entry->plain_addon ? null : [
                        'grade' => isset($entry->plainReport?->result_snapshot['total']) ? (float) $entry->plainReport->result_snapshot['total'] : null,
                        'concept' => $entry->plainReport === null ? $entry->plainDraft?->grade($criteria, $decimals) : null,
                        'filled' => $entry->plainReport === null ? ($entry->plainDraft?->filled($criteria) ?? 0) : 0,
                    ],
                ];
            });

        $needle = mb_strtolower(trim($this->search));

        if ($needle !== '') {
            $rows = $rows->filter(fn (array $row): bool => str_contains(mb_strtolower($row['code'].' '.$row['province'].' '.($this->blind ? '' : $row['name'])), $needle));
        }

        return ($this->sort === 'cijfer'
            ? $rows->sortBy([fn (array $a, array $b): int => ($b['grade'] ?? $b['concept'] ?? -1) <=> ($a['grade'] ?? $a['concept'] ?? -1), ['code', 'asc']])
            : $rows->sortBy('code'))->values()->all();
    }

    /**
     * @return array{done: int, total: int}
     */
    public function progress(): array
    {
        $rows = collect($this->rows);

        return ['done' => $rows->where('state', 'klaar')->count(), 'total' => $rows->count()];
    }

    #[Computed]
    public function current(): ?Entry
    {
        $edition = Edition::current();

        if ($this->selected === null || $edition === null) {
            return null;
        }

        return Entry::query()
            ->where('edition_id', $edition->getKey())
            ->where('ulid', $this->selected)
            ->with(['province', 'edition', 'company.primaryLocation', 'confidentialReport', 'plainReport', 'publicationItems', 'judgingDraft', 'plainDraft'])
            ->first();
    }

    /**
     * De ronde van de keuring die open staat. Naturel alleen bij een bakker die de extra test kocht.
     */
    public function round(): SampleRound
    {
        return $this->product === 'naturel' && $this->current()?->plain_addon ? SampleRound::Plain : SampleRound::Provincial;
    }

    /**
     * Waar de open keuring staat: "wacht" (nog niet binnen), "open" (invullen) of "klaar" (cijfer ligt vast).
     * Het hoofdproduct volgt de status van de inschrijving; de naturel zijn eigen monster en rapport.
     */
    public function workState(): ?string
    {
        $entry = $this->current();

        if ($entry === null) {
            return null;
        }

        if ($this->round() !== SampleRound::Plain) {
            return self::state($entry);
        }

        return match (true) {
            $entry->plainReport !== null => 'klaar',
            $this->sample() !== null => 'open',
            default => 'wacht',
        };
    }

    /**
     * Het concept van de open keuring.
     */
    public function draft(): ?JudgingDraft
    {
        return $this->current()?->draftFor($this->round());
    }

    /**
     * Het rapport van de open keuring, zodra het cijfer vastligt.
     */
    public function finalReport(): ?ConfidentialReport
    {
        return $this->current()?->reportFor($this->round());
    }

    /**
     * Het open monster van de gekozen bakker. Dit is een inzage in de kluis en wordt vastgelegd.
     */
    #[Computed]
    public function sample(): ?Sample
    {
        $entry = $this->current();

        return $entry === null ? null : EntryScoring::sample($entry, $this->round());
    }

    /**
     * @return Collection<int, ServingAssignment>
     */
    #[Computed]
    public function pending(): Collection
    {
        $sample = $this->sample();

        return $sample === null ? collect() : ScoreEntry::pending($sample);
    }

    /**
     * @return list<array{code: string, name: string, max: int}>
     */
    #[Computed]
    public function criteria(): array
    {
        $edition = Edition::current();

        $criteria = $edition === null ? null : ScoringModel::query()
            ->where('edition_id', $edition->getKey())
            ->where('is_active', true)
            ->with('criteria')
            ->first()?->criteria;

        return ($criteria ?? collect())
            ->map(fn ($criterion): array => ['code' => $criterion->code, 'name' => $criterion->name, 'max' => (int) $criterion->max_points])
            ->values()
            ->all();
    }

    #[Computed]
    public function report(): ?PersonalReport
    {
        $entry = $this->current();

        return $entry === null ? null : PersonalReport::for($entry, preview: true, round: $this->round());
    }

    /**
     * Staan er al kaarten van de jury bij het open monster? Zo niet, en is er ook niets in te vullen,
     * dan ontbreekt het jurylid.
     */
    public function hasCards(): bool
    {
        return $this->sample()?->scorecards()->exists() ?? false;
    }

    public function mayViewReports(): bool
    {
        return ConfidentialReportResource::canViewAny();
    }

    public function hasCertificate(): bool
    {
        $entry = $this->current();

        return $entry !== null && DocumentController::hasCertificate($entry);
    }

    /**
     * Zijn in het concept alle cijfers ingevuld? Dan is er een conceptrapport en kan het definitief.
     */
    public function conceptReady(): bool
    {
        return $this->workState() === 'open' && ($this->draft()?->isComplete($this->criteria()) ?? false);
    }

    public function select(string $ulid): void
    {
        $this->selected = $ulid;
        $this->tab = 'beoordelen';
        $this->product = 'krenten';
        $this->forgetSelection();
        $this->loadWork();
    }

    /**
     * Wisselt tussen de keuring van de krentenbol en die van de naturel.
     */
    public function chooseProduct(string $product): void
    {
        $this->product = $product === 'naturel' ? 'naturel' : 'krenten';
        $this->tab = 'beoordelen';
        $this->forgetSelection();
        $this->loadWork();
    }

    public function openTab(string $tab): void
    {
        if (array_key_exists($tab, self::TABS)) {
            $this->tab = $tab;
        }
    }

    public function step(int $direction): void
    {
        $ulids = array_column($this->rows, 'ulid');
        $index = array_search($this->selected, $ulids, true);

        if ($ulids === []) {
            return;
        }

        $next = $index === false ? 0 : max(0, min(count($ulids) - 1, $index + $direction));
        $this->select($ulids[$next]);
    }

    public function updatedSearch(): void
    {
        unset($this->rows);
    }

    public function updatedBlind(): void
    {
        unset($this->rows);
    }

    public function sortBy(string $sort): void
    {
        $this->sort = $sort === 'cijfer' ? 'cijfer' : 'code';
        unset($this->rows);
    }

    /**
     * De oliebollen van de gekozen bakker zijn binnen: monster aanmaken, testnummer geven en klaarzetten
     * voor de jury. De bakker krijgt hier geen ontvangstmail; dat doet Ontvangst & registratie.
     */
    public function receive(ReceiveSample $receive, AssignSampleNumber $assign, QueueSamplesForPanel $queue): void
    {
        $entry = $this->current();
        $round = $this->round();

        if ($entry === null || $this->workState() !== 'wacht') {
            return;
        }

        try {
            $notes = $round === SampleRound::Plain ? 'Naturel binnengemeld bij de keuring.' : 'Binnengemeld bij de keuring.';
            $sample = $receive($entry, new IntakeData(pieceCount: self::DEFAULT_PIECE_COUNT, notes: $notes), auth()->user(), $round, notify: false);
            $sample = $assign($sample, auth()->user());
            $queue([$sample]);
        } catch (Throwable $exception) {
            Notification::make()->title('Niet binnengemeld')->body($exception->getMessage())->danger()->send();

            return;
        }

        EntryScoring::forgetSample($entry, $round);
        $this->forgetSelection();
        $this->loadWork();
        unset($this->rows);

        Notification::make()->title('Binnen. Je kunt de cijfers nu invullen.')->success()->send();
    }

    /**
     * Wist alles wat voor deze bakker is ingetypt en nog niet definitief is.
     */
    public function discardDraft(): void
    {
        if ($this->workState() !== 'open') {
            return;
        }

        $this->draft()?->delete();

        $this->forgetSelection();
        $this->loadWork();
        unset($this->rows);

        Notification::make()->title('De invoer is gewist.')->success()->send();
    }

    /**
     * Maakt van het concept scorekaarten en legt de uitslag vast. Daarna zijn de cijfers niet meer aan
     * te passen en staat het rapport klaar; de opmerkingen per onderdeel gaan mee naar het rapport.
     */
    public function makeFinal(FinalizeResult $finalize): bool
    {
        $entry = $this->current();
        $round = $this->round();
        $sample = $this->sample();

        if ($entry === null || $sample === null) {
            Notification::make()->title('Geen open monster')->body('Meld de oliebollen eerst binnen.')->warning()->send();

            return false;
        }

        try {
            $pending = $this->pending();

            if ($pending->isNotEmpty()) {
                $cards = $pending->mapWithKeys(fn (ServingAssignment $assignment): array => [$assignment->getKey() => $this->cards[$assignment->panelist->display_code] ?? []])->all();

                ScoreEntry::save($sample, ['tested_on' => $this->testedOn, 'cards' => $cards], auth()->user());
            }

            $result = $finalize($sample->refresh(), auth()->user());
        } catch (InvalidArgumentException $exception) {
            Notification::make()->title('Nog niet definitief')->body($exception->getMessage())->warning()->send();

            return false;
        } catch (Throwable $exception) {
            $this->forgetSelection();
            Notification::make()->title('Nog niet definitief')->body($exception->getMessage())->warning()->send();

            return false;
        }

        $remarks = JudgingDraft::remarksFrom($this->cards);

        if ($remarks !== []) {
            ConfidentialReport::query()->where('entry_id', $entry->getKey())->where('round', $round)->first()?->forceFill(['criterion_remarks' => $remarks])->save();
        }

        JudgingDraft::query()->where('entry_id', $entry->getKey())->where('round', $round)->delete();

        $this->forgetSelection();
        $this->loadWork();
        unset($this->rows);
        $this->tab = 'rapport';

        Notification::make()->title("Definitief. Het cijfer is {$result->formattedTotal()}.")->success()->send();

        return true;
    }

    /**
     * In één keer: het cijfer vastleggen en het rapport naar de bakker mailen.
     */
    public function finalizeAndMail(FinalizeResult $finalize, PublishPersonalReport $publish): void
    {
        if ($this->makeFinal($finalize)) {
            $this->tab = 'mail';
            $this->mailReport($publish);
        }
    }

    /**
     * Geeft het rapport vrij: het staat dan in het portaal en de bakker krijgt één mail met de link.
     */
    public function mailReport(PublishPersonalReport $publish): void
    {
        $report = $this->finalReport();

        if ($report === null || $report->isPublished() || ! $this->mayViewReports()) {
            return;
        }

        try {
            $publish($report, auth()->user());
        } catch (InvalidArgumentException $exception) {
            Notification::make()->title('Niet gemaild')->body($exception->getMessage())->warning()->send();

            return;
        }

        $this->forgetSelection();

        Notification::make()->title('Het rapport is naar de bakker gemaild.')->success()->send();
    }

    /**
     * Naam zoals het scherm hem toont; met "namen verbergen" alleen de deelnemercode.
     */
    public function displayName(string $name, string $code): string
    {
        return $this->blind ? "Deelnemer {$code}" : $name;
    }

    /**
     * De deelnemercode; een bakker die nog geen aanlevermoment koos heeft er geen en krijgt hier een
     * vaste korte code uit zijn inschrijving, zodat hij ook zonder naam te vinden is.
     */
    public static function code(Entry $entry): string
    {
        return (string) ($entry->delivery_code ?? mb_strtoupper(substr($entry->ulid, -6)));
    }

    public static function state(Entry $entry): string
    {
        return match (true) {
            in_array($entry->status, self::waitingStatuses(), true) => 'wacht',
            in_array($entry->status, self::openStatuses(), true) => 'open',
            default => 'klaar',
        };
    }

    /**
     * @return list<EntryStatus>
     */
    private static function waitingStatuses(): array
    {
        return ReceiveSample::receivableStatuses(SampleRound::Provincial);
    }

    /**
     * @return list<EntryStatus>
     */
    private static function openStatuses(): array
    {
        return [EntryStatus::Received, EntryStatus::Numbered, EntryStatus::Scored, EntryStatus::Reviewed];
    }

    /**
     * @return list<EntryStatus>
     */
    private static function doneStatuses(): array
    {
        return [EntryStatus::Linked, EntryStatus::Published, EntryStatus::Confidential];
    }

    private static function grade(Entry $entry): ?float
    {
        $item = $entry->publicationItems
            ->filter(fn ($item): bool => $item->round === SampleRound::Provincial)
            ->sortByDesc('id')
            ->first();

        return isset($item?->result_snapshot['total']) ? (float) $item->result_snapshot['total'] : null;
    }

    private function forgetSelection(): void
    {
        unset($this->current, $this->sample, $this->pending, $this->report);
    }

    /**
     * Zet voor de gekozen bakker klaar wat er al is: het concept zolang het cijfer open staat, de
     * teksten van het rapport zodra het vastligt.
     */
    private function loadWork(): void
    {
        $this->cards = [];
        $this->texts = ['strengths' => '', 'opportunities' => '', 'remarks' => []];
        $this->testedOn = DutchTime::display(now())->toDateString();
        $this->savedAt = '';

        $entry = $this->current();

        if ($entry === null) {
            return;
        }

        // Alle velden staan vooraf klaar, ook de lege: een lege lijst komt in de browser als lijst aan en
        // kan dan geen veld op naam bewaren.
        $blank = array_fill_keys(array_column($this->criteria(), 'code'), '');

        $state = $this->workState();

        if ($state === 'open') {
            $draft = $this->draft();
            $card = ['scores' => $blank, 'remarks' => $blank, 'strengths' => '', 'opportunities' => ''];
            $cards = $this->pending()->mapWithKeys(fn (ServingAssignment $assignment): array => [$assignment->panelist->display_code => $card])->all();

            $this->cards = array_replace_recursive($cards, $draft?->cards ?? []);
            $this->testedOn = $draft?->tested_on?->toDateString() ?? $this->testedOn;
        }

        $report = $state === 'klaar' ? $this->finalReport() : null;

        if ($report !== null) {
            $this->texts = ['strengths' => (string) $report->strengths, 'opportunities' => (string) $report->opportunities, 'remarks' => array_replace($blank, $report->criterion_remarks ?? [])];
        }
    }

    /**
     * Bewaart het concept. Velden die het scherm meestuurt gaan over de bewaarde heen; een veld dat
     * een ouder verzoek niet kent blijft staan, zodat twee verzoeken vlak na elkaar niets wegvegen.
     */
    private function storeDraft(): void
    {
        $entry = $this->current();
        $round = $this->round();

        if ($entry === null || $this->workState() !== 'open') {
            return;
        }

        DB::transaction(function () use ($entry, $round): void {
            $draft = JudgingDraft::query()->where('entry_id', $entry->getKey())->where('round', $round)->lockForUpdate()->first();
            $cards = JudgingDraft::clean(array_replace_recursive($draft?->cards ?? [], $this->cards));

            if ($cards === [] && $draft === null) {
                return;
            }

            JudgingDraft::query()->updateOrCreate(['entry_id' => $entry->getKey(), 'round' => $round], [
                'cards' => $cards,
                'tested_on' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->testedOn) === 1 ? $this->testedOn : null,
                'updated_by' => auth()->id(),
            ]);
        });

        $this->markSaved();
        unset($this->current, $this->rows);
    }

    /**
     * Bewaart de teksten op het rapport. De cijfers liggen dan al vast; die raakt dit niet.
     */
    private function storeTexts(): void
    {
        $report = $this->finalReport();

        if ($report === null || $this->workState() !== 'klaar' || ! $this->mayViewReports()) {
            return;
        }

        $remarks = JudgingDraft::remarksFrom(['rapport' => ['remarks' => $this->texts['remarks'] ?? []]]);

        $report->forceFill([
            'strengths' => self::reportText($this->texts['strengths'] ?? null),
            'opportunities' => self::reportText($this->texts['opportunities'] ?? null),
            'criterion_remarks' => $remarks === [] ? null : $remarks,
            'edited_by' => auth()->id(),
        ])->save();

        $this->markSaved();
        unset($this->report);
    }

    private static function reportText(mixed $value): ?string
    {
        $text = is_scalar($value) ? mb_substr(trim((string) $value), 0, self::REPORT_TEXT_LENGTH) : '';

        return $text === '' ? null : $text;
    }

    private function markSaved(): void
    {
        $this->savedAt = DutchTime::display(now())->format('H:i');
    }
}
