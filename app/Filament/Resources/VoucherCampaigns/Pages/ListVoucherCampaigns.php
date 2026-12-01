<?php

namespace App\Filament\Resources\VoucherCampaigns\Pages;

use App\Domain\Edition\Models\Edition;
use App\Domain\Participants\Enums\EntryStatus;
use App\Domain\Participants\Models\Entry;
use App\Domain\Platform\Enums\StaffRole;
use App\Domain\Vouchers\Actions\CreateVoucherCampaigns;
use App\Domain\Vouchers\Actions\StartVoucherCampaign;
use App\Domain\Vouchers\Enums\CampaignStatus;
use App\Domain\Vouchers\Exceptions\VoucherException;
use App\Domain\Vouchers\Models\VoucherCampaign;
use App\Filament\Resources\VoucherCampaigns\VoucherCampaignResource;
use App\Support\DutchTime;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;

class ListVoucherCampaigns extends ListRecords
{
    protected static string $resource = VoucherCampaignResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->startForBakerAction(),
            Action::make('createForEdition')
                ->label('Acties aanmaken voor de Top 10')
                ->icon(Heroicon::OutlinedSparkles)
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription('Maakt voor iedere ondernemer in een bevroren provinciale Top 10 een cadeaubonnenactie aan (bestaande acties blijven staan). Gebeurt normaal automatisch bij de bevriezing.')
                ->visible(fn () => self::mayManage())
                ->action(function (CreateVoucherCampaigns $create): void {
                    $edition = Edition::current();

                    if ($edition === null) {
                        Notification::make()->title('Geen lopende editie')->warning()->send();

                        return;
                    }

                    $count = $create($edition);

                    Notification::make()->title("{$count} nieuwe acties aangemaakt")->success()->send();
                }),
        ];
    }

    /**
     * Een bakker wil zelf meedoen met de like-en-deelactie, los van de Top 10 (verzoek Gill 1 dec 2026).
     */
    private function startForBakerAction(): Action
    {
        return Action::make('startForBaker')
            ->label('Actie starten voor een bakker')
            ->icon(Heroicon::OutlinedGift)
            ->visible(fn () => self::mayManage())
            ->modalHeading('Like-en-deelactie starten voor een bakker')
            ->modalDescription('De bakker geeft cadeaubonnen weg aan klanten. Hij voert de winnaars in zijn portaal in; iedere winnaar krijgt een mail met een bon met QR-code, en de bakker scant die in zijn portaal. De bakker betaalt de bonnen zelf. Start je vandaag, dan krijgt de bakker meteen een mail.')
            ->modalSubmitActionLabel('Actie starten')
            ->fillForm(fn (): array => self::defaults())
            ->schema([
                Select::make('entry_id')->label('Bakker')->required()->searchable()
                    ->options(fn (): array => self::bakersWithoutCampaign())
                    ->helperText('Alleen bakkers die betaald hebben en nog geen actie hebben.'),
                Grid::make(2)->schema([
                    TextInput::make('winner_count')->label('Aantal bonnen')->numeric()->integer()->minValue(1)->maxValue(50)->required(),
                    TextInput::make('voucher_value')->label('Waarde per bon')->prefix('€')->numeric()->integer()->minValue(1)->maxValue(500)->required(),
                ]),
                Grid::make(3)->schema([
                    DateTimePicker::make('starts_at')->label('Start')->seconds(false)->required(),
                    DateTimePicker::make('winners_deadline_at')->label('Winnaars invoeren tot')->seconds(false)->required()->after('starts_at'),
                    DatePicker::make('last_redeem_day')->label('Bonnen geldig t/m')->timezone((string) config('app.timezone'))->required(),
                ]),
            ])
            ->action(function (array $data, StartVoucherCampaign $start): void {
                $entry = Entry::query()->whereKey($data['entry_id'])->where('edition_id', Edition::current()?->getKey())->first();

                if ($entry === null) {
                    Notification::make()->title('Bakker niet gevonden')->warning()->send();

                    return;
                }

                try {
                    $campaign = $start(
                        $entry,
                        (int) $data['winner_count'],
                        (int) $data['voucher_value'] * 100,
                        CarbonImmutable::parse($data['starts_at'], 'UTC'),
                        CarbonImmutable::parse($data['winners_deadline_at'], 'UTC'),
                        CarbonImmutable::parse(substr((string) $data['last_redeem_day'], 0, 10), 'UTC'),
                        auth()->user(),
                    );
                } catch (VoucherException $exception) {
                    Notification::make()->title('Niet gestart')->body($exception->getMessage())->warning()->send();

                    return;
                }

                Notification::make()
                    ->title($campaign->status === CampaignStatus::Open ? "De actie van {$entry->public_name} is gestart" : "De actie van {$entry->public_name} staat klaar")
                    ->body($campaign->status === CampaignStatus::Open
                        ? 'De bakker heeft een mail gekregen en kan in zijn portaal de winnaars invoeren.'
                        : 'Op '.DutchTime::format($campaign->starts_at, 'D MMMM [om] HH:mm').' gaat de actie open en krijgt de bakker een mail.')
                    ->success()
                    ->send();
            });
    }

    /**
     * De standaardwaarden van de editie: het aantal bonnen en de waarde, en dezelfde einddatums als de
     * actie van de Top 10. De start staat op nu.
     *
     * @return array<string, mixed>
     */
    private static function defaults(): array
    {
        $edition = Edition::current();
        $publication = $edition?->main_publication_at ?? CarbonImmutable::now();
        $deadline = DutchTime::display($publication)->addHours((int) config('vouchers.winners_deadline_hours', 48))->setTime(12, 0)->utc();

        if ($deadline->isPast()) {
            $deadline = DutchTime::display(now())->addDays(7)->setTime(12, 0)->utc();
        }

        $lastDay = $edition?->last_redeem_day ?? $deadline->addDays(5);

        return [
            'winner_count' => $edition?->settings->voucherCountPerWinner ?? 10,
            'voucher_value' => (int) round(($edition?->settings->voucherValueCents ?? 4500) / 100),
            'starts_at' => now()->startOfMinute(),
            'winners_deadline_at' => $deadline,
            'last_redeem_day' => $lastDay->toDateString(),
        ];
    }

    /**
     * @return array<int, string>
     */
    private static function bakersWithoutCampaign(): array
    {
        $edition = Edition::current();

        if ($edition === null) {
            return [];
        }

        return Entry::query()
            ->where('edition_id', $edition->getKey())
            ->whereIn('status', array_filter(EntryStatus::occupying(), fn (EntryStatus $status): bool => $status !== EntryStatus::PendingPayment))
            ->whereNotIn('company_id', VoucherCampaign::query()->where('edition_id', $edition->getKey())->select('company_id'))
            ->orderBy('public_name')
            ->pluck('public_name', 'id')
            ->all();
    }

    private static function mayManage(): bool
    {
        return auth()->user()?->hasAnyRole([StaffRole::VoucherManager->value, StaffRole::Admin->value]) ?? false;
    }
}
