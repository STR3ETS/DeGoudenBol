<?php

namespace App\Filament\Resources\Entries;

use App\Domain\Edition\Models\Edition;
use App\Domain\Intake\Enums\PickupStatus;
use App\Domain\Participants\Actions\DeleteUnpaidEntry;
use App\Domain\Participants\Actions\ReviewDiscount;
use App\Domain\Participants\Enums\Allergen;
use App\Domain\Participants\Enums\DiscountStatus;
use App\Domain\Participants\Enums\EntryStatus;
use App\Domain\Participants\Models\Entry;
use App\Domain\Platform\Enums\StaffRole;
use App\Domain\Platform\Services\AuditLogger;
use App\Filament\Concerns\RestrictsToRoles;
use App\Filament\Resources\Entries\Pages\ManageEntries;
use App\Filament\Support\EntryScoring;
use App\Filament\Support\PaymentLinkActions;
use App\Filament\Support\ViewPortalAction;
use App\Http\Controllers\Admin\DocumentController;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use UnitEnum;

class EntryResource extends Resource
{
    use RestrictsToRoles;

    protected static ?string $model = Entry::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Bakkers';

    protected static ?int $navigationSort = 20;

    protected static ?string $navigationLabel = 'Inschrijvingen';

    protected static ?string $modelLabel = 'inschrijving';

    protected static ?string $pluralModelLabel = 'inschrijvingen';

    protected static ?string $recordTitleAttribute = 'public_name';

    protected static function allowedRoles(): array
    {
        return [StaffRole::Intake, StaffRole::Coordinator, StaffRole::Communication, StaffRole::Finance, StaffRole::VoucherManager];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('public_name')->label('Naam op de site')->required()->maxLength(120),
                TextInput::make('tagline')->label('Korte omschrijving')->maxLength(140),
                CheckboxList::make('allergens')->label('Allergenen')->options(Allergen::options())->columns(2)->columnSpanFull(),
                Textarea::make('product_notes')->label('Toelichting van de deelnemer')->rows(3)->columnSpanFull(),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Inschrijving')->columns(3)->schema([
                    TextEntry::make('public_name')->label('Naam op de site'),
                    TextEntry::make('company.name')->label('Bedrijf'),
                    TextEntry::make('status')->label('Status')->badge(),
                    TextEntry::make('edition.year')->label('Editie'),
                    TextEntry::make('province.name')->label('Provincie'),
                    TextEntry::make('package.name')->label('Pakket')->placeholder('–'),
                    TextEntry::make('registered_at')->label('Aangemeld')->dateTime('d-m-Y H:i'),
                    TextEntry::make('confirmed_at')->label('Bevestigd')->dateTime('d-m-Y H:i')->placeholder('–'),
                    TextEntry::make('reservation_expires_at')->label('Reservering tot')->dateTime('d-m-Y H:i')->placeholder('–'),
                ]),
                Section::make('Contact en adres')->columns(3)->schema([
                    TextEntry::make('company.contact_name')->label('Contactpersoon')->placeholder('–'),
                    TextEntry::make('email')->label('E-mail')
                        ->state(fn (Entry $record) => $record->company?->users->pluck('email')->implode(', ') ?: null)
                        ->copyable()->placeholder('–'),
                    TextEntry::make('company.contact_phone')->label('Telefoon')->copyable()->placeholder('–'),
                    TextEntry::make('address')->label('Adres')
                        ->state(fn (Entry $record) => ($location = $record->company?->primaryLocation) ? trim($location->street.' '.$location->house_number).', '.$location->postcode.' '.$location->city : null)
                        ->helperText(fn (Entry $record) => $record->company?->primaryLocation?->hide_address ? 'Huisadres: op de site staat alleen de plaats.' : null)
                        ->copyable()->placeholder('–'),
                    TextEntry::make('company.website')->label('Website')->url(fn (Entry $record) => $record->company?->website, shouldOpenInNewTab: true)->placeholder('–'),
                ]),
                Section::make('Product')->columns(2)->schema([
                    TextEntry::make('allergens')->label('Allergenen')->badge()->formatStateUsing(fn (string $state) => Allergen::tryFrom($state)?->getLabel() ?? $state)->placeholder('Geen opgegeven'),
                    TextEntry::make('product_notes')->label('Toelichting')->placeholder('–'),
                    TextEntry::make('tagline')->label('Korte omschrijving')->placeholder('–'),
                ]),
                Section::make('Tarief en betaling')->columns(3)->schema([
                    TextEntry::make('rate')->label('Tarief')->badge(),
                    IconEntry::make('plain_addon')->label('Extra test naturel')->boolean(),
                    IconEntry::make('video_addon')->label('Filmpje bij ophalen')->boolean(),
                    TextEntry::make('partner_package')->label('Partnerpakket')->placeholder('–'),
                    TextEntry::make('discount_status')->label('Kortingsactie')->badge()->placeholder('–'),
                    TextEntry::make('discount_proof_url')->label('Post')->url(fn (Entry $record) => $record->discount_proof_url, shouldOpenInNewTab: true)->placeholder('–'),
                    TextEntry::make('discount_note')->label('Toelichting korting')->placeholder('–'),
                    TextEntry::make('discountReviewer.name')->label('Gekeurd door')->placeholder('–'),
                    TextEntry::make('discount_reviewed_at')->label('Gekeurd op')->dateTime('d-m-Y H:i')->placeholder('–'),
                    TextEntry::make('order.number')->label('Order')->placeholder('–'),
                    TextEntry::make('order.status')->label('Orderstatus')->badge()->placeholder('–'),
                    TextEntry::make('order.total_cents')->label('Totaal incl. btw')->formatStateUsing(fn ($state) => Money::format((int) $state))->placeholder('–'),
                    TextEntry::make('order.invoice.number')->label('Factuur')->placeholder('–'),
                    // Ophaalservice apart betaald in het portaal: eigen order en factuur (vraag Gill 5 nov 2026).
                    TextEntry::make('pickupRequest.order.number')->label('Order ophaalservice')
                        ->helperText('Voorrijkosten, apart betaald in het portaal')
                        ->visible(fn (Entry $record) => $record->pickupRequest?->order !== null),
                    TextEntry::make('pickupRequest.order.total_cents')->label('Voorrijkosten incl. btw')
                        ->formatStateUsing(fn ($state) => Money::format((int) $state))
                        ->visible(fn (Entry $record) => $record->pickupRequest?->order !== null),
                    TextEntry::make('pickupRequest.order.invoice.number')->label('Factuur ophaalservice')->placeholder('–')
                        ->visible(fn (Entry $record) => $record->pickupRequest?->order !== null),
                    TextEntry::make('visibilitySpot.position')->label('Extra zichtbaarheid')
                        ->formatStateUsing(fn ($state, Entry $record) => "Plek {$state} · ".$record->visibilitySpot->formattedPrice().' excl. btw'.($record->visibilitySpot->isPaid() ? '' : ' (nog niet betaald)'))
                        ->placeholder('–'),
                    TextEntry::make('paid_total')->label('Totaal betaald incl. btw')
                        ->state(fn (Entry $record) => Money::format(self::paidTotalCents($record)))
                        ->helperText('Aanmelding plus eventuele voorrijkosten')
                        ->weight('bold'),
                ]),
                Section::make('Aanlevering')->columns(3)->schema([
                    TextEntry::make('delivery_method')->label('Methode')->badge()->placeholder('Nog niet gekozen'),
                    TextEntry::make('pickup_fee')->label('Voorrijkosten')->badge()
                        ->state(fn (Entry $record) => self::pickupFeeState($record))
                        ->color(fn (?string $state) => str_starts_with((string) $state, 'Betaald') ? 'success' : 'warning')
                        ->placeholder('–'),
                    TextEntry::make('delivery_code')->label('Deelnemercode')->placeholder('–'),
                    TextEntry::make('deliverySlot.starts_at')->label('Tijdslot')->dateTime('d-m-Y H:i')->placeholder('–'),
                    TextEntry::make('pickupRequest.day.date')->label('Ophaalvrijdag')->date('d-m-Y')->placeholder('–'),
                    TextEntry::make('pickupRequest.status')->label('Ophaalstatus')->badge()->placeholder('–'),
                    TextEntry::make('pickup_address')->label('Ophaaladres')
                        ->state(fn (Entry $record) => self::pickupAddress($record))
                        ->copyable()->placeholder('–'),
                    TextEntry::make('pickup_instructions')->label('Toelichting ophalen')
                        ->state(fn (Entry $record) => $record->pickupRequest?->instructions ?? ($record->pickup_preference['instructions'] ?? null))
                        ->placeholder('–'),
                ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['company.users', 'company.primaryLocation', 'province', 'package', 'order.invoice', 'edition', 'pickupRequest', 'confidentialReport']))
            ->defaultSort('registered_at', 'desc')
            ->columns([
                TextColumn::make('public_name')->label('Naam')->searchable()->sortable(),
                TextColumn::make('company.name')->label('Bedrijf')->searchable()->toggleable(),
                TextColumn::make('province.name')->label('Provincie')->sortable(),
                TextColumn::make('status')->label('Status')->badge(),
                ...EntryScoring::columns(),
                TextColumn::make('rate')->label('Tarief')->badge(),
                IconColumn::make('plain_addon')->label('Naturel')->boolean()->tooltip('Extra test naturel oliebol')->toggleable(),
                IconColumn::make('video_addon')->label('Filmpje')->boolean()->tooltip('Filmpje besteld, te maken bij het ophalen')->toggleable(),
                TextColumn::make('partner_package')->label('Partnerpakket')->badge()->placeholder('–')->toggleable(),
                TextColumn::make('discount_status')->label('Korting')->badge()->placeholder('–')
                    ->url(fn (Entry $record) => $record->discount_proof_url, shouldOpenInNewTab: true)
                    ->tooltip(fn (Entry $record) => $record->discount_proof_url ? 'Open de post' : null),
                TextColumn::make('package.name')->label('Pakket')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('order.status')->label('Betaling')->badge()->placeholder('–'),
                TextColumn::make('order.invoice.number')->label('Factuur')->placeholder('–')->toggleable(),
                TextColumn::make('delivery_method')->label('Aanlevering')->badge()->placeholder('–')->toggleable(),
                TextColumn::make('pickup_fee')->label('Ophalen')->badge()
                    ->state(fn (Entry $record) => self::pickupFeeState($record))
                    ->color(fn (?string $state) => str_starts_with((string) $state, 'Betaald') ? 'success' : 'warning')
                    ->placeholder('–')->toggleable(),
                TextColumn::make('email')->label('E-mail')
                    ->state(fn (Entry $record) => $record->company?->users->pluck('email')->implode(', ') ?: null)
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('company.users', fn (Builder $users) => $users->where('email', 'like', "%{$search}%")))
                    ->copyable()->placeholder('–')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('company.contact_phone')->label('Telefoon')->copyable()->placeholder('–')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('company.primaryLocation.city')->label('Plaats')->placeholder('–')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('registered_at')->label('Aangemeld')->dateTime('d-m-Y H:i')->sortable(),
                TextColumn::make('edition.year')->label('Editie')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('edition_id')->label('Editie')->options(fn () => Edition::query()->orderByDesc('year')->pluck('name', 'id')->all())->default(fn () => Edition::current()?->getKey()),
                SelectFilter::make('province')->label('Provincie')->relationship('province', 'name'),
                SelectFilter::make('status')->label('Status')->options(EntryStatus::class)->multiple(),
                SelectFilter::make('betaling')->label('Betaling')
                    ->options(['betaald' => 'Betaald', 'niet' => 'Niet betaald'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'betaald' => $query->whereHas('order', fn (Builder $order) => $order->whereNotNull('paid_at')),
                        'niet' => $query->whereDoesntHave('order', fn (Builder $order) => $order->whereNotNull('paid_at')),
                        default => $query,
                    }),
            ])
            ->headerActions([
                Action::make('export')
                    ->label('Exporteren (Excel/CSV)')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->color('gray')
                    ->action(fn (ManageEntries $livewire) => EntryExport::download($livewire->getFilteredTableQuery())),
            ])
            ->toolbarActions([
                BulkAction::make('certificates')
                    ->label('Certificaten als pdf')
                    ->icon(Heroicon::OutlinedDocumentArrowDown)
                    ->action(function (Collection $records, ManageEntries $livewire): void {
                        $ids = $records->filter(fn (Entry $entry) => DocumentController::hasCertificate($entry))->map(fn (Entry $entry) => $entry->getKey())->values()->all();

                        if ($ids === []) {
                            Notification::make()->title('Geen certificaten te maken')->body('Een certificaat is er voor bevestigde deelnemers; in deze selectie zit er geen.')->warning()->send();

                            return;
                        }

                        $livewire->redirect(route('documenten.certificaten', ['ids' => implode(',', $ids)]));
                    }),
                BulkAction::make('deleteUnpaid')
                    ->label('Testaanmeldingen verwijderen')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->visible(fn () => self::canDeleteEntries())
                    ->requiresConfirmation()
                    ->modalHeading('Geselecteerde aanmeldingen verwijderen?')
                    ->modalDescription('Alleen aanmeldingen zonder betaling worden verwijderd, met hun bedrijf en portaalaccount als die nergens anders bij horen. Betaalde aanmeldingen worden overgeslagen. Dit is niet terug te draaien.')
                    ->action(function (Collection $records, DeleteUnpaidEntry $delete): void {
                        $deleted = 0;

                        foreach ($records as $record) {
                            if (DeleteUnpaidEntry::canDelete($record)) {
                                $delete($record, auth()->user());
                                $deleted++;
                            }
                        }

                        $skipped = $records->count() - $deleted;
                        Notification::make()->title("{$deleted} verwijderd".($skipped > 0 ? ", {$skipped} overgeslagen (betaald of in de test)" : ''))->success()->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ])
            ->recordActions([
                Action::make('approveDiscount')
                    ->label('Korting goedkeuren')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->visible(fn (Entry $record) => self::canReviewDiscount($record))
                    ->requiresConfirmation()
                    ->modalHeading('Korting goedkeuren?')
                    ->modalDescription(fn (Entry $record) => 'Bekijk eerst de post'.($record->discount_proof_url ? " ({$record->discount_proof_url})" : '').'. De bakker krijgt een mail met de betaallink voor de actieprijs.')
                    ->action(fn (Entry $record, ReviewDiscount $review) => self::review($record, $review, true)),
                Action::make('rejectDiscount')
                    ->label('Afwijzen')
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('danger')
                    ->visible(fn (Entry $record) => self::canReviewDiscount($record))
                    ->schema([Textarea::make('note')->label('Reden voor de bakker')->required()->rows(3)->placeholder('Bijvoorbeeld: in de post is De Gouden Bol niet getagd.')])
                    ->modalHeading('Korting afwijzen')
                    ->modalDescription('De bakker krijgt de reden per mail en kan opnieuw aanleveren of de standaardprijs betalen.')
                    ->action(fn (Entry $record, array $data, ReviewDiscount $review) => self::review($record, $review, false, $data['note'])),
                PaymentLinkActions::show(),
                Action::make('certificate')
                    ->label('Certificaat')
                    ->icon(Heroicon::OutlinedDocumentArrowDown)
                    ->color('gray')
                    ->visible(fn (Entry $record) => DocumentController::hasCertificate($record))
                    ->url(fn (Entry $record) => route('documenten.certificaten', ['ids' => $record->getKey()]), shouldOpenInNewTab: true),
                ViewAction::make(),
                ViewPortalAction::make(),
                EditAction::make(),
                Action::make('withdraw')
                    ->label('Terugtrekken')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Inschrijving terugtrekken')
                    ->modalDescription('De deelnemer verdwijnt van de site en de plek in de provincie komt vrij. Het resultaat blijft in het archief.')
                    ->visible(fn (Entry $record) => $record->status->occupiesPlace())
                    ->action(function (Entry $record, AuditLogger $audit): void {
                        $record->forceFill(['status' => EntryStatus::Withdrawn, 'withdrawn_at' => now()])->save();
                        $audit->record('entry.withdrawn', $record, ['by' => auth()->user()?->email]);
                        Notification::make()->title('Inschrijving teruggetrokken')->success()->send();
                    }),
                Action::make('deleteUnpaid')
                    ->label('Verwijderen')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->visible(fn (Entry $record) => self::canDeleteEntries() && DeleteUnpaidEntry::canDelete($record))
                    ->requiresConfirmation()
                    ->modalHeading(fn (Entry $record) => "{$record->public_name} verwijderen?")
                    ->modalDescription('Voor test- of mislukte aanmeldingen zonder betaling. Het bedrijf en het portaalaccount gaan mee als ze nergens anders bij horen. Dit is niet terug te draaien.')
                    ->action(function (Entry $record, DeleteUnpaidEntry $delete): void {
                        try {
                            $delete($record, auth()->user());
                            Notification::make()->title('Aanmelding verwijderd')->success()->send();
                        } catch (InvalidArgumentException $exception) {
                            Notification::make()->title($exception->getMessage())->danger()->send();
                        }
                    }),
            ]);
    }

    /**
     * Voorrijkosten: betaald bij de aanmelding, apart betaald in het portaal, of nog open.
     */
    private static function pickupFeeState(Entry $record): ?string
    {
        $pickup = $record->pickupRequest;

        return match (true) {
            $record->pickup_prepaid => 'Betaald bij aanmelding',
            $pickup !== null && $pickup->isPaid() => 'Betaald in portaal',
            $pickup !== null && $pickup->status === PickupStatus::Requested => 'Nog niet betaald',
            default => null,
        };
    }

    /**
     * Alles wat voor deze inschrijving is betaald: de aanmeldorder en een apart betaalde ophaalorder.
     */
    private static function paidTotalCents(Entry $record): int
    {
        return collect([$record->order, $record->pickupRequest?->order, $record->visibilitySpot?->order])
            ->filter()
            ->unique(fn ($order) => $order->getKey())
            ->filter(fn ($order) => $order?->isPaid())
            ->sum('total_cents');
    }

    private static function pickupAddress(Entry $record): ?string
    {
        if ($record->pickupRequest !== null) {
            return $record->pickupRequest->address();
        }

        $preference = $record->pickup_preference ?? [];

        return isset($preference['street'])
            ? trim($preference['street'].' '.($preference['house_number'] ?? '')).', '.($preference['postcode'] ?? '').' '.($preference['city'] ?? '').' (gekozen bij aanmelding)'
            : null;
    }

    private static function canDeleteEntries(): bool
    {
        return (bool) auth()->user()?->hasAnyRole([StaffRole::Admin->value, StaffRole::Coordinator->value]);
    }

    private static function canReviewDiscount(Entry $record): bool
    {
        $user = auth()->user();

        return $record->isPendingPayment()
            && $record->wantsDiscount()
            && in_array($record->discount_status, [DiscountStatus::Submitted, DiscountStatus::AwaitingProof], true)
            && $user !== null
            && $user->hasAnyRole([StaffRole::Admin->value, StaffRole::Finance->value, StaffRole::Communication->value]);
    }

    private static function review(Entry $record, ReviewDiscount $review, bool $approve, ?string $note = null): void
    {
        try {
            $review($record, $approve, auth()->user(), $note);
            Notification::make()->title($approve ? 'Korting goedgekeurd; de bakker krijgt de betaallink' : 'Korting afgewezen; de bakker is gemaild')->success()->send();
        } catch (InvalidArgumentException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();
        }
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageEntries::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
