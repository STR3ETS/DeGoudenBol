<?php

namespace App\Filament\Pages;

use App\Domain\Edition\Models\Edition;
use App\Domain\Intake\Actions\AssignSampleNumber;
use App\Domain\Intake\Actions\ReceiveSample;
use App\Domain\Intake\Data\IntakeData;
use App\Domain\Intake\Enums\PickupStatus;
use App\Domain\Intake\Models\PickupDay;
use App\Domain\Intake\Services\DeliveryCode;
use App\Domain\Participants\Enums\Allergen;
use App\Domain\Participants\Enums\EntryStatus;
use App\Domain\Participants\Models\Entry;
use App\Domain\Platform\Enums\StaffRole;
use App\Domain\Testing\Actions\QueueSamplesForPanel;
use App\Domain\Testing\Enums\SampleRound;
use App\Domain\Testing\Models\Sample;
use App\Domain\Vault\Services\VaultService;
use App\Support\DutchTime;
use BackedEnum;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Throwable;
use UnitEnum;

/**
 * Stap 3 en 4 uit het kernproces: aanleverbewijs scannen, ontvangst vastleggen (tijd, temperatuur,
 * stuks, foto), versheidsklok starten en direct een testnummer met etiket uitgeven.
 * Dit is de enige plek in de backoffice waar identiteit en testnummer elkaar raken.
 */
class Intake extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;

    protected static string|UnitEnum|null $navigationGroup = 'Testdagen';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Ontvangst & registratie';

    protected static ?string $title = 'Ontvangst & registratie';

    protected static ?string $slug = 'ontvangst';

    protected string $view = 'filament.pages.intake';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array<string, mixed>|null */
    public ?array $entry = null;

    /** @var array<string, mixed>|null */
    public ?array $lastSample = null;

    /** Welke lijst "verwacht" open staat: `pickup:{id}`, `slots` of `open`. */
    public string $day = '';

    /** Stuur de bakker het bericht "vandaag ontvangen"; uit bij achteraf registreren. */
    public bool $notifyBakers = false;

    /** @var array<string, string> Testnummers die deze medewerker heeft opgevraagd of zojuist uitgaf (inschrijving => nummer). */
    public array $numbers = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRole(StaffRole::Intake->value) ?? false;
    }

    public function mount(): void
    {
        $this->form->fill([
            'round' => SampleRound::Provincial->value,
            'piece_count' => Edition::current()?->settings->piecesPerEntry ?? 8,
            'assign_number' => true,
        ]);

        $this->day = $this->defaultDay();
        $this->notifyBakers = $this->dayIsToday();
    }

    public function updatedDay(): void
    {
        $this->notifyBakers = $this->dayIsToday();
    }

    /**
     * @return array<string, string>
     */
    public function dayOptions(): array
    {
        $edition = Edition::current();
        $options = [];

        foreach ($edition ? PickupDay::query()->where('edition_id', $edition->getKey())->orderBy('date')->get() : [] as $pickupDay) {
            $options["pickup:{$pickupDay->getKey()}"] = 'Ophalen · '.$pickupDay->label();
        }

        return [...$options, 'slots' => 'Zelf gebracht (aanlevermoment)', 'open' => 'Alles wat nog niet binnen is'];
    }

    /**
     * De bakkers van de gekozen dag, met wat er nog moet gebeuren. Vervangt het scannen van ieder bewijs
     * (verzoek Gill 27 nov 2026); de testnummers blijven verborgen tot ze worden opgevraagd.
     *
     * @return list<array{ulid: string, name: string, province: string, code: ?string, status: string, receivable: bool, number: ?string}>
     */
    #[Computed]
    public function expected(): array
    {
        $edition = Edition::current();

        if ($edition === null) {
            return [];
        }

        $query = Entry::query()
            ->where('edition_id', $edition->getKey())
            ->whereNotIn('status', [EntryStatus::PendingPayment, EntryStatus::Withdrawn, EntryStatus::Cancelled])
            ->with('province')
            ->orderBy('public_name');

        if (str_starts_with($this->day, 'pickup:')) {
            $query->whereHas('pickupRequest', fn (Builder $pickup) => $pickup
                ->where('pickup_day_id', (int) substr($this->day, 7))
                ->whereIn('status', array_filter(PickupStatus::cases(), fn (PickupStatus $status) => $status->isActive())));
        } elseif ($this->day === 'slots') {
            $query->whereNotNull('delivery_slot_id');
        } else {
            $query->whereIn('status', ReceiveSample::receivableStatuses(SampleRound::Provincial));
        }

        return $query->get()->map(fn (Entry $entry): array => [
            'ulid' => $entry->ulid,
            'name' => $entry->public_name,
            'province' => (string) $entry->province?->name,
            'code' => $entry->delivery_code,
            'status' => $entry->status->getLabel(),
            'receivable' => in_array($entry->status, ReceiveSample::receivableStatuses(SampleRound::Provincial), true),
            'number' => $this->numbers[$entry->ulid] ?? null,
        ])->all();
    }

    public function quickReceive(string $ulid): void
    {
        $this->receiveExpected([$ulid]);
    }

    public function quickReceiveAll(): void
    {
        $this->receiveExpected(array_column(array_filter($this->expected, fn (array $row) => $row['receivable']), 'ulid'));
    }

    /**
     * Toont de testnummers van de lijst. Iedere inzage in de kluis wordt vastgelegd.
     */
    public function revealNumbers(): void
    {
        $ulids = array_column(array_filter($this->expected, fn (array $row) => ! $row['receivable']), 'ulid');

        if ($ulids === []) {
            Notification::make()->title('Er is in deze lijst nog niets ontvangen')->warning()->send();

            return;
        }

        $sampleIds = app(VaultService::class)->sampleIdsForEntries($ulids, 'testnummers bij ontvangstlijst');
        $samples = Sample::query()->whereKey(array_values($sampleIds))->pluck('sample_number', 'id');

        foreach ($sampleIds as $ulid => $sampleId) {
            if (filled($samples[$sampleId] ?? null)) {
                $this->numbers[$ulid] = $samples[$sampleId];
            }
        }

        unset($this->expected);
    }

    /**
     * Ontvangst zonder scannen: monster aanmaken, testnummer geven en (als de editie dat wil) klaarzetten voor de jury.
     *
     * @param  list<string>  $ulids
     */
    private function receiveExpected(array $ulids): void
    {
        $edition = Edition::current();
        $allowed = array_column(array_filter($this->expected, fn (array $row) => $row['receivable']), 'ulid');
        $entries = Entry::query()->whereIn('ulid', array_intersect($ulids, $allowed))->orderBy('public_name')->get();

        if ($edition === null || $entries->isEmpty()) {
            Notification::make()->title('Niets om te ontvangen')->warning()->send();

            return;
        }

        $note = $this->dayIsToday() ? null : 'Achteraf geregistreerd ('.mb_strtolower($this->dayOptions()[$this->day] ?? 'ontvangstlijst').').';
        $samples = [];
        $failed = [];

        foreach ($entries as $entry) {
            try {
                $sample = app(ReceiveSample::class)($entry, new IntakeData(pieceCount: $edition->settings->piecesPerEntry, notes: $note), auth()->user(), SampleRound::Provincial, $this->notifyBakers);
                $sample = app(AssignSampleNumber::class)($sample, auth()->user());
                $samples[] = $sample;
                $this->numbers[$entry->ulid] = (string) $sample->sample_number;
            } catch (Throwable $exception) {
                $failed[] = "{$entry->public_name}: {$exception->getMessage()}";
            }
        }

        $session = $samples === [] ? null : app(QueueSamplesForPanel::class)($samples);
        unset($this->expected);

        $count = count($samples);
        $body = match (true) {
            $samples === [] => null,
            $session !== null => 'De monsters staan klaar voor de jury.',
            $edition->settings->autoQueueSamples => 'Er zijn nog geen juryleden; maak ze aan bij Testdagen > Panelleden. De monsters komen daarna vanzelf op hun lijst.',
            default => 'Testcoördinatie plant de monsters in een testsessie.',
        };

        $notification = Notification::make()
            ->title($count === 1 ? '1 monster ontvangen en genummerd' : "{$count} monsters ontvangen en genummerd")
            ->body(trim($body.' '.($failed === [] ? '' : 'Niet gelukt: '.implode(' ', $failed))))
            ->status($failed === [] ? 'success' : 'warning');

        if ($failed !== []) {
            $notification->persistent();
        }

        $notification->send();
    }

    private function defaultDay(): string
    {
        $edition = Edition::current();
        $today = DutchTime::display(now())->toDateString();

        $pickupDay = $edition === null ? null : PickupDay::query()
            ->where('edition_id', $edition->getKey())
            ->where('date', '<=', $today)
            ->orderByDesc('date')
            ->first();

        return $pickupDay ? "pickup:{$pickupDay->getKey()}" : 'open';
    }

    private function dayIsToday(): bool
    {
        if (! str_starts_with($this->day, 'pickup:')) {
            return true;
        }

        return PickupDay::query()->find((int) substr($this->day, 7))?->date->toDateString() === DutchTime::display(now())->toDateString();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->columns(2)
            ->components([
                TextInput::make('code')
                    ->label('Aanlevercode (QR)')
                    ->placeholder('XXXX-XXXX')
                    ->autofocus()
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn () => $this->lookup())
                    ->extraInputAttributes(['data-intake-code' => 'true', 'autocomplete' => 'off', 'autocapitalize' => 'characters']),
                Select::make('round')
                    ->label('Ronde')
                    ->options(SampleRound::class)
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn () => $this->lookup())
                    ->helperText('Beslisronde en finale: nieuwe monsters (B01…, F01…) van al gepubliceerde deelnemers.'),
                TextInput::make('temperature_c')->label('Temperatuur (°C)')->numeric()->step(0.1),
                TextInput::make('piece_count')->label('Aantal stuks')->numeric()->integer()->minValue(1)->required(),
                FileUpload::make('photo')->label('Foto van het monster')->image()->disk('local')->directory('intakes')->visibility('private')->columnSpanFull(),
                Textarea::make('notes')->label('Opmerkingen')->rows(2)->columnSpanFull(),
                Toggle::make('assign_number')->label('Direct testnummer toekennen en etiket klaarzetten')->columnSpanFull(),
            ]);
    }

    public function lookup(): void
    {
        $this->entry = null;
        $code = app(DeliveryCode::class)->normalize((string) ($this->data['code'] ?? ''));

        if ($code === null) {
            return;
        }

        $entry = Entry::query()->where('delivery_code', $code)->with(['province', 'deliverySlot.testLocation', 'edition', 'company'])->first();

        if ($entry === null) {
            Notification::make()->title('Onbekende aanlevercode')->body("Er is geen inschrijving met code {$code}.")->danger()->send();

            return;
        }

        $receivable = in_array($entry->status, ReceiveSample::receivableStatuses($this->round()), true);

        $this->entry = [
            'ulid' => $entry->ulid,
            'name' => $entry->public_name,
            'company' => $entry->company->name,
            'province' => $entry->province->name,
            'status' => $entry->status->getLabel(),
            'receivable' => $receivable,
            'allergens' => array_map(fn (string $allergen) => Allergen::tryFrom($allergen)?->getLabel() ?? $allergen, $entry->allergens ?? []),
            'slot' => $entry->deliverySlot ? DutchTime::format($entry->deliverySlot->starts_at, 'dd D MMM, HH:mm').' – '.DutchTime::format($entry->deliverySlot->ends_at, 'HH:mm') : null,
            'notes' => $entry->product_notes,
            'plain_addon' => $entry->plain_addon,
        ];

        if (! $receivable) {
            Notification::make()->title('Deze inschrijving kan nu niet worden ontvangen in de '.strtolower($this->round()->getLabel()))->body('Status: '.$entry->status->getLabel())->warning()->send();
        }
    }

    public function receive(): void
    {
        $state = $this->form->getState();

        if ($this->entry === null) {
            $this->lookup();
        }

        if ($this->entry === null || ! $this->entry['receivable']) {
            Notification::make()->title('Scan of typ eerst een geldige aanlevercode')->warning()->send();

            return;
        }

        $entry = Entry::query()->where('ulid', $this->entry['ulid'])->firstOrFail();
        $round = $this->round();

        try {
            $sample = app(ReceiveSample::class)($entry, new IntakeData(
                pieceCount: (int) $state['piece_count'],
                temperatureC: filled($state['temperature_c'] ?? null) ? (float) $state['temperature_c'] : null,
                photoPath: $state['photo'] ?? null,
                notes: $state['notes'] ?? null,
            ), auth()->user(), $round);

            if ($state['assign_number'] ?? false) {
                $sample = app(AssignSampleNumber::class)($sample, auth()->user());
                app(QueueSamplesForPanel::class)([$sample]);
            }
        } catch (Throwable $exception) {
            Notification::make()->title('Ontvangst niet gelukt')->body($exception->getMessage())->danger()->send();

            return;
        }

        $this->lastSample = [
            'number' => $sample->sample_number,
            'ulid' => $sample->ulid,
            'fresh_until' => DutchTime::format($sample->intake->freshness_expires_at, 'HH:mm'),
            'label_url' => $sample->sample_number ? route('etiket', $sample) : null,
        ];

        $this->entry = null;
        unset($this->expected);
        $this->form->fill([
            'code' => '',
            'round' => $round->value,
            'piece_count' => Edition::current()?->settings->piecesPerEntry ?? 8,
            'assign_number' => true,
        ]);

        Notification::make()
            ->title($sample->sample_number ? "Monster ontvangen: testnummer {$sample->sample_number}" : 'Monster ontvangen')
            ->body('Versheidsklok loopt tot '.$this->lastSample['fresh_until'].'.')
            ->success()
            ->send();
    }

    private function round(): SampleRound
    {
        return SampleRound::tryFrom((string) ($this->data['round'] ?? '')) ?? SampleRound::Provincial;
    }
}
