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

    /** Namen verbergen: de lijst en het scherm tonen alleen de deelnemercode. */
    #[Session]
    public bool $blind = true;

    public string $search = '';

    public string $sort = 'code';

    public string $testedOn = '';

    /** @var array<int|string, array{scores?: array<string, mixed>, strengths?: ?string, opportunities?: ?string}> Ingevulde kaarten per uitserveerregel. */
    public array $cards = [];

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
        }
    }

    public function getSubheading(): ?string
    {
        return 'Per bakker: binnenmelden, cijfers invullen, rapport en certificaat maken en mailen.';
    }

    /**
     * De bakkers van deze editie die betaald hebben, met waar ze staan in de keuring.
     *
     * @return list<array{ulid: string, code: string, name: string, province: string, state: string, grade: ?float}>
     */
    #[Computed]
    public function rows(): array
    {
        $edition = Edition::current();

        if ($edition === null) {
            return [];
        }

        $rows = Entry::query()
            ->where('edition_id', $edition->getKey())
            ->whereIn('status', [...self::waitingStatuses(), ...self::openStatuses(), ...self::doneStatuses()])
            ->with(['province', 'publicationItems'])
            ->get()
            ->map(fn (Entry $entry): array => [
                'ulid' => $entry->ulid,
                'code' => self::code($entry),
                'name' => $entry->public_name,
                'province' => (string) $entry->province?->name,
                'state' => self::state($entry),
                'grade' => self::grade($entry),
            ]);

        $needle = mb_strtolower(trim($this->search));

        if ($needle !== '') {
            $rows = $rows->filter(fn (array $row): bool => str_contains(mb_strtolower($row['code'].' '.$row['province'].' '.($this->blind ? '' : $row['name'])), $needle));
        }

        return ($this->sort === 'cijfer'
            ? $rows->sortBy([['grade', 'desc'], ['code', 'asc']])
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
            ->with(['province', 'edition', 'company.primaryLocation', 'confidentialReport', 'publicationItems'])
            ->first();
    }

    /**
     * Het open monster van de gekozen bakker. Dit is een inzage in de kluis en wordt vastgelegd.
     */
    #[Computed]
    public function sample(): ?Sample
    {
        $entry = $this->current();

        return $entry === null ? null : EntryScoring::sample($entry);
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

        return $entry === null ? null : PersonalReport::for($entry, preview: true);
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

    public function select(string $ulid): void
    {
        $this->selected = $ulid;
        $this->tab = 'beoordelen';
        $this->forgetSelection();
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

        if ($entry === null || self::state($entry) !== 'wacht') {
            return;
        }

        try {
            $sample = $receive($entry, new IntakeData(pieceCount: self::DEFAULT_PIECE_COUNT, notes: 'Binnengemeld bij de keuring.'), auth()->user(), SampleRound::Provincial, notify: false);
            $sample = $assign($sample, auth()->user());
            $queue([$sample]);
        } catch (Throwable $exception) {
            Notification::make()->title('Niet binnengemeld')->body($exception->getMessage())->danger()->send();

            return;
        }

        $this->forgetSelection();
        unset($this->rows);

        Notification::make()->title('Binnen. Je kunt de cijfers nu invullen.')->success()->send();
    }

    /**
     * Slaat de ingevulde kaarten op en maakt de uitslag definitief. Daarna ligt het cijfer vast en
     * staat het rapport klaar.
     */
    public function save(FinalizeResult $finalize): void
    {
        $sample = $this->sample();

        if ($sample === null) {
            Notification::make()->title('Geen open monster')->body('Meld de oliebollen eerst binnen.')->warning()->send();

            return;
        }

        try {
            if ($this->pending()->isNotEmpty()) {
                ScoreEntry::save($sample, ['tested_on' => $this->testedOn, 'cards' => $this->cards], auth()->user());
            }

            $result = $finalize($sample->refresh(), auth()->user());
        } catch (InvalidArgumentException $exception) {
            Notification::make()->title('Nog niet opgeslagen')->body($exception->getMessage())->warning()->send();

            return;
        } catch (Throwable $exception) {
            $this->forgetSelection();
            Notification::make()->title('Nog niet definitief')->body($exception->getMessage())->warning()->send();

            return;
        }

        $this->forgetSelection();
        unset($this->rows);
        $this->tab = 'rapport';

        Notification::make()->title("Opgeslagen. Het cijfer is {$result->formattedTotal()}.")->success()->send();
    }

    /**
     * Geeft het rapport vrij: het staat dan in het portaal en de bakker krijgt één mail met de link.
     */
    public function mailReport(PublishPersonalReport $publish): void
    {
        $report = $this->current()?->confidentialReport;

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
        $this->cards = [];
        unset($this->current, $this->sample, $this->pending, $this->report);
    }
}
