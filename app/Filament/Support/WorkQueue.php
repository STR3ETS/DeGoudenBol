<?php

namespace App\Filament\Support;

use App\Console\Commands\SendPlanningRemindersCommand;
use App\Domain\Commerce\Enums\InvoiceStatus;
use App\Domain\Commerce\Enums\OfferStatus;
use App\Domain\Commerce\Enums\OrderStatus;
use App\Domain\Commerce\Enums\SponsorStatus;
use App\Domain\Commerce\Models\Invoice;
use App\Domain\Commerce\Models\Order;
use App\Domain\Commerce\Models\Sponsor;
use App\Domain\Commerce\Models\SponsorOffer;
use App\Domain\Edition\Enums\TermsType;
use App\Domain\Edition\Models\Edition;
use App\Domain\Edition\Models\TermsVersion;
use App\Domain\Intake\Enums\PickupStatus;
use App\Domain\Intake\Models\PickupRequest;
use App\Domain\Participants\Enums\DiscountStatus;
use App\Domain\Participants\Enums\EntryStatus;
use App\Domain\Participants\Enums\ModerationStatus;
use App\Domain\Participants\Enums\ObjectionStatus;
use App\Domain\Participants\Models\DeliverySlot;
use App\Domain\Participants\Models\Entry;
use App\Domain\Participants\Models\Objection;
use App\Domain\Participants\Models\Profile;
use App\Domain\Platform\Enums\StaffRole;
use App\Domain\Ranking\Enums\BatchStatus;
use App\Domain\Ranking\Enums\CorrectionCaseStatus;
use App\Domain\Ranking\Enums\FinalistStatus;
use App\Domain\Ranking\Models\ConfidentialReport;
use App\Domain\Ranking\Models\CorrectionCase;
use App\Domain\Ranking\Models\Finalist;
use App\Domain\Ranking\Models\PublicationBatch;
use App\Domain\Testing\Enums\CorrectionStatus;
use App\Domain\Testing\Enums\ResultStatus;
use App\Domain\Testing\Enums\SampleStatus;
use App\Domain\Testing\Enums\SessionStatus;
use App\Domain\Testing\Models\Sample;
use App\Domain\Testing\Models\ScoreCorrection;
use App\Domain\Testing\Models\TestSession;
use App\Domain\Vouchers\Enums\CampaignStatus;
use App\Domain\Vouchers\Models\VoucherCampaign;
use App\Filament\Pages\Intake;
use App\Filament\Pages\Setup;
use App\Filament\Pages\TestDay;
use App\Filament\Resources\Charities\CharityResource;
use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\ConfidentialReports\ConfidentialReportResource;
use App\Filament\Resources\CorrectionCases\CorrectionCaseResource;
use App\Filament\Resources\Entries\EntryResource;
use App\Filament\Resources\Finalists\FinalistResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Objections\ObjectionResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\PickupRequests\PickupRequestResource;
use App\Filament\Resources\Profiles\ProfileResource;
use App\Filament\Resources\PublicationBatches\PublicationBatchResource;
use App\Filament\Resources\Samples\SampleResource;
use App\Filament\Resources\SponsorOffers\SponsorOfferResource;
use App\Filament\Resources\Sponsors\SponsorResource;
use App\Filament\Resources\TermsVersions\TermsVersionResource;
use App\Filament\Resources\TestSessions\TestSessionResource;
use App\Filament\Resources\VoucherCampaigns\VoucherCampaignResource;
use App\Models\User;
use App\Support\DutchTime;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * "Jouw werk vandaag": per rol de dingen die nu aandacht vragen, met aantal en directe actie.
 * Zichtbaarheid volgt de resources (canViewAny), dus de beheerder ziet alles.
 *
 * @phpstan-type WorkItem array{title: string, text: string, count: int|null, url: string|null, action: string, tone: string, icon: string}
 */
final class WorkQueue
{
    /** @var list<WorkItem>|null */
    private ?array $items = null;

    /**
     * @param  array<string, mixed>|null  $finance
     */
    public function __construct(
        private readonly User $user,
        private readonly ?Edition $edition,
        private readonly CarbonImmutable $now,
        private readonly ?array $finance = null,
    ) {}

    /**
     * @return list<WorkItem>
     */
    public function items(): array
    {
        return $this->items ??= $this->build();
    }

    public function count(): int
    {
        return count($this->items());
    }

    /**
     * @return list<WorkItem>
     */
    private function build(): array
    {
        if ($this->edition === null) {
            return $this->setup();
        }

        return [
            ...$this->setup(),
            ...$this->registrationBlockedByTerms(),
            ...$this->testDay(),
            ...$this->deliveriesToday(),
            ...$this->sessionsToday(),
            ...$this->freshness(),
            ...$this->scoreReview(),
            ...$this->scoreCorrections(),
            ...$this->publication(),
            ...$this->objections(),
            ...$this->correctionCases(),
            ...$this->finalists(),
            ...$this->discounts(),
            ...$this->reports(),
            ...$this->pickups(),
            ...$this->unplanned(),
            ...$this->sponsors(),
            ...$this->profiles(),
            ...$this->voucherWinners(),
            ...$this->openOrders(),
            ...$this->overdueInvoices(),
            ...$this->charityPayouts(),
            ...$this->missingCoordinates(),
        ];
    }

    /**
     * Inrichten: zolang de inschrijving dicht is en er stappen open staan, is dat het eerste werk.
     * Staat alles klaar, dan is de knop "Inschrijving openzetten" het eerste werk, behalve als een
     * openingsdatum in de toekomst al gepland is.
     *
     * @return list<WorkItem>
     */
    private function setup(): array
    {
        if (! Setup::canAccess()) {
            return [];
        }

        $checklist = new SetupChecklist($this->edition);
        $registration = $checklist->registration();

        if (in_array($registration['state'], ['open', 'blocked'], true)) {
            return [];
        }

        if ($registration['can_open']) {
            if ($this->edition?->registration_opens_at?->isFuture()) {
                return [];
            }

            return [[
                'title' => 'Inschrijving openzetten',
                'text' => 'Alles staat klaar. Eén knop en bakkers kunnen zich aanmelden.',
                'count' => null,
                'url' => Setup::getUrl(),
                'action' => 'Openzetten',
                'tone' => 'goud',
                'icon' => 'heroicon-o-rocket-launch',
            ]];
        }

        $progress = $checklist->progress();

        if ($progress['done'] >= $progress['total']) {
            return [];
        }

        return [[
            'title' => $this->edition === null ? 'Editie aanmaken en inrichten' : 'Inrichting afmaken',
            'text' => "{$progress['done']} van {$progress['total']} stappen klaar. Daarna kan de inschrijving open.",
            'count' => $progress['total'] - $progress['done'],
            'url' => Setup::getUrl(),
            'action' => 'Inrichten',
            'tone' => 'goud',
            'icon' => 'heroicon-o-rocket-launch',
        ]];
    }

    /**
     * De inschrijving staat open (datums of status), maar zonder gepubliceerde deelnamevoorwaarden
     * blijft de aanmeldpagina dicht. Dit is de eerste regel in de werkvoorraad, want niemand kan aanmelden.
     *
     * @return list<WorkItem>
     */
    private function registrationBlockedByTerms(): array
    {
        if (! TermsVersionResource::canViewAny() || ! $this->edition->isRegistrationOpen()) {
            return [];
        }

        $missing = array_filter(
            [TermsType::Participation, TermsType::Privacy],
            fn (TermsType $type) => TermsVersion::latestPublished($type) === null,
        );

        if ($missing === []) {
            return [];
        }

        $labels = array_map(fn (TermsType $type) => strtolower($type->getLabel()), $missing);

        return [[
            'title' => 'Deelnamevoorwaarden publiceren',
            'text' => 'De inschrijving staat open, maar de aanmeldpagina blijft dicht zolang er geen gepubliceerde versie is van: '.implode(' en ', $labels).'.',
            'count' => count($missing),
            'url' => Setup::canAccess() ? Setup::getUrl() : TermsVersionResource::getUrl('index'),
            'action' => 'Publiceren',
            'tone' => 'fout',
            'icon' => 'heroicon-o-document-check',
        ]];
    }

    /**
     * Kortingsactie: bewijs ingediend; de bakker kan pas betalen na een beslissing.
     *
     * @return list<WorkItem>
     */
    private function discounts(): array
    {
        if (! EntryResource::canViewAny() || ! $this->user->hasAnyRole([StaffRole::Admin->value, StaffRole::Finance->value, StaffRole::Communication->value])) {
            return [];
        }

        $count = Entry::query()->where('edition_id', $this->edition->getKey())->where('status', EntryStatus::PendingPayment)
            ->where('discount_status', DiscountStatus::Submitted)->where('reservation_expires_at', '>', now())->count();

        return $count === 0 ? [] : [[
            'title' => 'Kortingen keuren',
            'text' => 'Bekijk de socialmedia-post en keur de korting goed of af. Tot die tijd kan de bakker niet betalen.',
            'count' => $count,
            'url' => EntryResource::getUrl('index', ['tab' => 'korting']),
            'action' => 'Keuren',
            'tone' => 'waarschuwing',
            'icon' => 'heroicon-o-receipt-percent',
        ]];
    }

    /**
     * Persoonlijke rapporten: binnen de termijn na de keuring vrijgeven (briefing 29 okt §7).
     *
     * @return list<WorkItem>
     */
    private function reports(): array
    {
        if (! ConfidentialReportResource::canViewAny()) {
            return [];
        }

        $open = ConfidentialReport::query()->open()->whereHas('entry', fn (Builder $query) => $query->where('edition_id', $this->edition->getKey())->whereNotNull('linked_at'));
        $late = (clone $open)->where('due_at', '<', now())->count();
        $soon = (clone $open)->where('due_at', '>=', now())->where('due_at', '<', $this->now->addDay()->endOfDay()->utc())->count();

        if ($late === 0 && $soon === 0) {
            return [];
        }

        return [[
            'title' => $late > 0 ? 'Rapporten te laat' : 'Rapporten vrijgeven',
            'text' => $late > 0
                ? "{$late} persoonlijke ".($late === 1 ? 'rapport is' : 'rapporten zijn').' over de termijn. Rond af en geef vrij.'.($soon > 0 ? " Daarna nog {$soon} vóór morgen." : '')
                : "{$soon} persoonlijke ".($soon === 1 ? 'rapport moet' : 'rapporten moeten').' uiterlijk morgen in het portaal staan.',
            'count' => $late + $soon,
            'url' => ConfidentialReportResource::getUrl('index'),
            'action' => 'Afronden',
            'tone' => $late > 0 ? 'fout' : 'waarschuwing',
            'icon' => 'heroicon-o-document-text',
        ]];
    }

    /**
     * Betaald, maar na twee herinneringen nog geen aanlevermoment of ophaalvrijdag: even bellen.
     *
     * @return list<WorkItem>
     */
    private function unplanned(): array
    {
        if (! EntryResource::canViewAny()) {
            return [];
        }

        $count = Entry::query()->where('edition_id', $this->edition->getKey())->awaitingPlanning()
            ->where('planning_reminders', '>=', SendPlanningRemindersCommand::DASHBOARD_AFTER)->count();

        return $count === 0 ? [] : [[
            'title' => 'Nog geen aanlevermoment',
            'text' => "{$count} ".($count === 1 ? 'bakker heeft' : 'bakkers hebben').' na twee herinneringen nog geen aanlevermoment of ophaalvrijdag gekozen. Neem contact op.',
            'count' => $count,
            'url' => EntryResource::getUrl('index'),
            'action' => 'Bellen',
            'tone' => 'waarschuwing',
            'icon' => 'heroicon-o-calendar-days',
        ]];
    }

    /**
     * Ophaalservice: betaalde aanvragen voor de komende vrijdag die nog geen chauffeur hebben.
     *
     * @return list<WorkItem>
     */
    private function pickups(): array
    {
        if (! PickupRequestResource::canViewAny()) {
            return [];
        }

        $count = PickupRequest::query()->where('edition_id', $this->edition->getKey())->where('status', PickupStatus::Paid)
            ->whereHas('day', fn (Builder $query) => $query->where('date', '<=', $this->now->addDays(7)->toDateString()))->count();

        return $count === 0 ? [] : [[
            'title' => 'Ophaalroute plannen',
            'text' => 'Betaalde ophaaladressen voor de komende vrijdag zonder chauffeur. Plan ze in en exporteer de route.',
            'count' => $count,
            'url' => PickupRequestResource::getUrl('index'),
            'action' => 'Inplannen',
            'tone' => 'waarschuwing',
            'icon' => 'heroicon-o-truck',
        ]];
    }

    /**
     * Sponsoring: betaalde aanmeldingen die gecontroleerd moeten worden, maatwerkaanvragen en acties.
     *
     * @return list<WorkItem>
     */
    private function sponsors(): array
    {
        $items = [];

        if (SponsorResource::canViewAny()) {
            $pending = Sponsor::query()->where('status', SponsorStatus::Pending)->whereHas('orders', fn (Builder $query) => $query->where('status', OrderStatus::Paid))->count();
            $requests = Sponsor::query()->where('status', SponsorStatus::Request)->count();

            if ($pending > 0) {
                $items[] = ['title' => 'Sponsoren controleren', 'text' => 'Betaald via de website. Controleer logo en gegevens en zet de vermelding online.', 'count' => $pending, 'url' => SponsorResource::getUrl('index', ['filters' => ['status' => ['value' => SponsorStatus::Pending->value]]]), 'action' => 'Controleren', 'tone' => 'waarschuwing', 'icon' => 'heroicon-o-sparkles'];
            }

            if ($requests > 0) {
                $items[] = ['title' => 'Sponsoraanvragen opvolgen', 'text' => 'Maatwerk of Top 10-reservering. Neem contact op en leg de afspraak vast.', 'count' => $requests, 'url' => SponsorResource::getUrl('index', ['filters' => ['status' => ['value' => SponsorStatus::Request->value]]]), 'action' => 'Opvolgen', 'tone' => 'info', 'icon' => 'heroicon-o-chat-bubble-left-right'];
            }
        }

        if (SponsorOfferResource::canViewAny()) {
            $offers = SponsorOffer::query()->where('status', OfferStatus::Submitted)->count();

            if ($offers > 0) {
                $items[] = ['title' => 'Sponsoracties beoordelen', 'text' => 'Pas na goedkeuring zichtbaar op de site en in het portaal.', 'count' => $offers, 'url' => SponsorOfferResource::getUrl('index'), 'action' => 'Beoordelen', 'tone' => 'info', 'icon' => 'heroicon-o-gift'];
            }
        }

        return $items;
    }

    /**
     * De testdag-cockpit: vandaag als er sessies of leveringen zijn, anders de eerstvolgende testdag.
     *
     * @return list<WorkItem>
     */
    private function testDay(): array
    {
        if (! TestDay::canAccess()) {
            return [];
        }

        $editionId = $this->edition->getKey();
        [$start, $end] = [$this->now->startOfDay()->utc(), $this->now->endOfDay()->utc()];

        $sessions = TestSession::query()->where('edition_id', $editionId)->whereBetween('starts_at', [$start, $end])->whereIn('status', [SessionStatus::Planned, SessionStatus::Running])->count();
        $slots = DeliverySlot::query()->where('edition_id', $editionId)->whereBetween('starts_at', [$start, $end])->count();

        if ($sessions > 0 || $slots > 0) {
            return [[
                'title' => 'Testdag vandaag',
                'text' => "{$sessions} ".($sessions === 1 ? 'sessie' : 'sessies')." · {$slots} ".($slots === 1 ? 'aanleverslot' : 'aanleverslots').' · tijdlijn, versheid en de knoppen op één scherm.',
                'count' => null,
                'url' => TestDay::getUrl(),
                'action' => 'Naar de testdag',
                'tone' => 'goud',
                'icon' => 'heroicon-o-calendar-days',
            ]];
        }

        $next = collect([
            TestSession::query()->where('edition_id', $editionId)->where('starts_at', '>', $end)->where('status', SessionStatus::Planned)->min('starts_at'),
            DeliverySlot::query()->where('edition_id', $editionId)->where('starts_at', '>', $end)->min('starts_at'),
        ])->filter()->min();

        if ($next === null) {
            return [];
        }

        $day = DutchTime::display(CarbonImmutable::parse($next))->startOfDay();

        if ($day->gt($this->now->addDays(14))) {
            return [];
        }

        return [[
            'title' => 'Volgende testdag '.$day->locale('nl')->isoFormat('dddd D MMMM'),
            'text' => 'Bekijk de planning van die dag alvast in de cockpit.',
            'count' => null,
            'url' => TestDay::getUrl(['dag' => $day->format('Y-m-d')]),
            'action' => 'Bekijken',
            'tone' => 'neutraal',
            'icon' => 'heroicon-o-calendar-days',
        ]];
    }

    /**
     * @return list<WorkItem>
     */
    private function deliveriesToday(): array
    {
        if (! Intake::canAccess()) {
            return [];
        }

        $slots = DeliverySlot::query()
            ->where('edition_id', $this->edition->getKey())
            ->whereBetween('starts_at', [$this->now->startOfDay()->utc(), $this->now->endOfDay()->utc()])
            ->withCount(['entries as expected_count' => fn (Builder $query) => $query->where('status', EntryStatus::Scheduled)])
            ->orderBy('starts_at')
            ->get();

        if ($slots->isEmpty()) {
            return [];
        }

        $expected = (int) $slots->sum('expected_count');

        return [[
            'title' => 'Leveringen vandaag',
            'text' => ($expected === 0 ? 'Alles is ontvangen' : "{$expected} nog te ontvangen").' · '.$slots->count().' '.($slots->count() === 1 ? 'slot' : 'slots').' van '.DutchTime::format($slots->first()->starts_at, 'HH:mm').' tot '.DutchTime::format($slots->last()->ends_at, 'HH:mm'),
            'count' => $expected,
            'url' => Intake::getUrl(),
            'action' => 'Ontvangen',
            'tone' => $expected > 0 ? 'goud' : 'succes',
            'icon' => 'heroicon-o-qr-code',
        ]];
    }

    /**
     * @return list<WorkItem>
     */
    private function sessionsToday(): array
    {
        if (! TestSessionResource::canViewAny()) {
            return [];
        }

        return TestSession::query()
            ->where('edition_id', $this->edition->getKey())
            ->whereBetween('starts_at', [$this->now->startOfDay()->utc(), $this->now->endOfDay()->utc()])
            ->whereIn('status', [SessionStatus::Planned, SessionStatus::Running])
            ->withCount(['samples', 'panelists'])
            ->orderBy('starts_at')
            ->get()
            ->map(function (TestSession $session): array {
                $hasSchedule = $session->schedule_generated_at !== null;
                $isRunning = $session->status === SessionStatus::Running;

                return [
                    'title' => $session->displayName().' · '.DutchTime::format($session->starts_at, 'HH:mm'),
                    'text' => "{$session->samples_count} monsters · {$session->panelists_count} panelleden · ".($hasSchedule ? ($isRunning ? 'loopt' : 'schema staat klaar') : 'schema nog niet gegenereerd'),
                    'count' => (int) $session->samples_count,
                    'url' => TestSessionResource::getUrl('view', ['record' => $session]),
                    'action' => $hasSchedule ? ($isRunning ? 'Bekijken' : 'Starten') : 'Schema genereren',
                    'tone' => $hasSchedule ? ($isRunning ? 'succes' : 'info') : 'waarschuwing',
                    'icon' => 'heroicon-o-beaker',
                ];
            })
            ->all();
    }

    /**
     * @return list<WorkItem>
     */
    private function freshness(): array
    {
        if (! SampleResource::canViewAny()) {
            return [];
        }

        $expiring = Sample::query()
            ->where('edition_id', $this->edition->getKey())
            ->whereIn('status', [SampleStatus::Received, SampleStatus::Numbered, SampleStatus::Scheduled])
            ->whereHas('intake', fn (Builder $query) => $query->whereBetween('freshness_expires_at', [$this->now->utc(), $this->now->addMinutes(90)->utc()]))
            ->count();

        if ($expiring === 0) {
            return [];
        }

        return [[
            'title' => 'Versheid loopt af',
            'text' => "{$expiring} ".($expiring === 1 ? 'monster verloopt' : 'monsters verlopen').' binnen anderhalf uur en '.($expiring === 1 ? 'is' : 'zijn').' nog niet beoordeeld.',
            'count' => $expiring,
            'url' => SampleResource::getUrl('index'),
            'action' => 'Bekijken',
            'tone' => 'fout',
            'icon' => 'heroicon-o-clock',
        ]];
    }

    /**
     * @return list<WorkItem>
     */
    private function scoreReview(): array
    {
        if (! SampleResource::canViewAny()) {
            return [];
        }

        $count = Sample::query()
            ->where('edition_id', $this->edition->getKey())
            ->whereHas('result', fn (Builder $query) => $query->where('status', ResultStatus::Pending))
            ->has('scorecards')
            ->count();

        if ($count === 0) {
            return [];
        }

        return [[
            'title' => 'Scorecontrole',
            'text' => "{$count} ".($count === 1 ? 'monster wacht' : 'monsters wachten').' op controle van gemiddelden en afwijkers.',
            'count' => $count,
            'url' => SampleResource::getUrl('index', ['filters' => ['needs_attention' => ['isActive' => true]]]),
            'action' => 'Controleren',
            'tone' => 'waarschuwing',
            'icon' => 'heroicon-o-clipboard-document-check',
        ]];
    }

    /**
     * @return list<WorkItem>
     */
    private function scoreCorrections(): array
    {
        if (! SampleResource::canViewAny()) {
            return [];
        }

        $count = ScoreCorrection::query()
            ->where('status', CorrectionStatus::Pending)
            ->when(! $this->user->publishes_alone, fn ($query) => $query->where('requested_by', '!=', $this->user->getKey()))
            ->count();

        if ($count === 0) {
            return [];
        }

        return [[
            'title' => 'Scorecorrecties',
            'text' => "{$count} ".($count === 1 ? 'correctie wacht' : 'correcties wachten').' op een tweede paar ogen.',
            'count' => $count,
            'url' => SampleResource::getUrl('index'),
            'action' => 'Beoordelen',
            'tone' => 'info',
            'icon' => 'heroicon-o-pencil-square',
        ]];
    }

    /**
     * @return list<WorkItem>
     */
    private function publication(): array
    {
        if (! PublicationBatchResource::canViewAny()) {
            return [];
        }

        $batch = PublicationBatch::query()
            ->where('edition_id', $this->edition->getKey())
            ->whereIn('status', [BatchStatus::Draft, BatchStatus::PendingApproval, BatchStatus::Approved])
            ->withCount(['items', 'approvals'])
            ->orderBy('scheduled_at')
            ->first();

        if ($batch === null) {
            return [];
        }

        $mine = ($batch->submitted_by === $this->user->getKey() && ! $this->user->publishes_alone)
            || $batch->approvals()->where('user_id', $this->user->getKey())->exists();

        [$action, $tone] = match ($batch->status) {
            BatchStatus::Draft => ['Indienen', 'info'],
            BatchStatus::PendingApproval => [$mine ? 'Wacht op collega' : 'Goedkeuren', 'waarschuwing'],
            default => ['Publiceren', 'succes'],
        };

        return [[
            'title' => 'Publicatie '.DutchTime::format($batch->scheduled_at, 'dddd D MMMM [om] HH:mm'),
            'text' => "{$batch->items_count} items · {$batch->approvals_count} van {$batch->requiredApprovals()} ".($batch->requiredApprovals() === 1 ? 'goedkeuring' : 'goedkeuringen').' · '.$batch->status->getLabel(),
            'count' => (int) $batch->items_count,
            'url' => PublicationBatchResource::getUrl('view', ['record' => $batch]),
            'action' => $action,
            'tone' => $tone,
            'icon' => 'heroicon-o-megaphone',
        ]];
    }

    /**
     * @return list<WorkItem>
     */
    private function objections(): array
    {
        if (! ObjectionResource::canViewAny()) {
            return [];
        }

        $count = Objection::query()->whereIn('status', [ObjectionStatus::Submitted, ObjectionStatus::Reviewing])->count();

        if ($count === 0) {
            return [];
        }

        return [[
            'title' => 'Bezwaren',
            'text' => "{$count} ".($count === 1 ? 'bezwaar is' : 'bezwaren zijn').' nog niet afgehandeld; reageer binnen drie werkdagen.',
            'count' => $count,
            'url' => ObjectionResource::getUrl('index'),
            'action' => 'Beoordelen',
            'tone' => 'waarschuwing',
            'icon' => 'heroicon-o-scale',
        ]];
    }

    /**
     * @return list<WorkItem>
     */
    private function correctionCases(): array
    {
        if (! CorrectionCaseResource::canViewAny()) {
            return [];
        }

        $count = CorrectionCase::query()
            ->where('status', CorrectionCaseStatus::PendingApproval)
            ->when(! $this->user->publishes_alone, fn ($query) => $query->where('submitted_by', '!=', $this->user->getKey()))
            ->count();

        if ($count === 0) {
            return [];
        }

        return [[
            'title' => 'Correcties na publicatie',
            'text' => "{$count} ".($count === 1 ? 'dossier wacht' : 'dossiers wachten').' op jouw goedkeuring.',
            'count' => $count,
            'url' => CorrectionCaseResource::getUrl('index'),
            'action' => 'Goedkeuren',
            'tone' => 'info',
            'icon' => 'heroicon-o-document-magnifying-glass',
        ]];
    }

    /**
     * @return list<WorkItem>
     */
    private function finalists(): array
    {
        if (! FinalistResource::canViewAny()) {
            return [];
        }

        $count = Finalist::query()->where('edition_id', $this->edition->getKey())->where('status', FinalistStatus::Invited)->count();

        if ($count === 0) {
            return [];
        }

        return [[
            'title' => 'Finale',
            'text' => "{$count} ".($count === 1 ? 'finalist heeft' : 'finalisten hebben').' de uitnodiging nog niet beantwoord.',
            'count' => $count,
            'url' => FinalistResource::getUrl('index'),
            'action' => 'Bekijken',
            'tone' => 'neutraal',
            'icon' => 'heroicon-o-trophy',
        ]];
    }

    /**
     * @return list<WorkItem>
     */
    private function profiles(): array
    {
        if (! ProfileResource::canViewAny()) {
            return [];
        }

        $count = Profile::query()->where('moderation_status', ModerationStatus::Pending)->count();

        if ($count === 0) {
            return [];
        }

        return [[
            'title' => 'Profielteksten keuren',
            'text' => "{$count} ".($count === 1 ? 'tekst is' : 'teksten zijn').' ingediend door bakkers en nog niet op de site.',
            'count' => $count,
            'url' => ProfileResource::getUrl('index'),
            'action' => 'Keuren',
            'tone' => 'waarschuwing',
            'icon' => 'heroicon-o-document-check',
        ]];
    }

    /**
     * @return list<WorkItem>
     */
    private function voucherWinners(): array
    {
        if (! VoucherCampaignResource::canViewAny()) {
            return [];
        }

        $campaigns = VoucherCampaign::query()
            ->where('edition_id', $this->edition->getKey())
            ->where('status', CampaignStatus::Open)
            ->withCount('winners')
            ->orderBy('winners_deadline_at')
            ->get()
            ->filter(fn (VoucherCampaign $campaign) => $campaign->winners_count < $campaign->winner_count);

        if ($campaigns->isEmpty()) {
            return [];
        }

        $first = $campaigns->first();

        return [[
            'title' => 'Winnaars invoeren',
            'text' => $campaigns->count().' '.($campaigns->count() === 1 ? 'actie wacht' : 'acties wachten').' op winnaars · uiterlijk '.DutchTime::format($first->winners_deadline_at, 'dddd D MMMM [om] HH:mm'),
            'count' => $campaigns->count(),
            'url' => $campaigns->count() === 1 ? VoucherCampaignResource::getUrl('view', ['record' => $first]) : VoucherCampaignResource::getUrl('index'),
            'action' => 'Invoeren',
            'tone' => 'goud',
            'icon' => 'heroicon-o-gift',
        ]];
    }

    /**
     * @return list<WorkItem>
     */
    private function openOrders(): array
    {
        if (! OrderResource::canViewAny()) {
            return [];
        }

        $count = Order::query()
            ->where('edition_id', $this->edition->getKey())
            ->where('status', OrderStatus::Pending)
            ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->count();

        if ($count === 0) {
            return [];
        }

        return [[
            'title' => 'Openstaande orders',
            'text' => "{$count} ".($count === 1 ? 'order wacht' : 'orders wachten').' op betaling; bankoverschrijvingen handmatig afboeken.',
            'count' => $count,
            'url' => OrderResource::getUrl('index', ['filters' => ['status' => ['value' => OrderStatus::Pending->value]]]),
            'action' => 'Afboeken',
            'tone' => 'info',
            'icon' => 'heroicon-o-shopping-bag',
        ]];
    }

    /**
     * @return list<WorkItem>
     */
    private function overdueInvoices(): array
    {
        if (! InvoiceResource::canViewAny()) {
            return [];
        }

        $count = Invoice::query()
            ->whereHas('order', fn (Builder $query) => $query->where('edition_id', $this->edition->getKey()))
            ->where(fn (Builder $query) => $query
                ->where('status', InvoiceStatus::Overdue)
                ->orWhere(fn (Builder $open) => $open->where('status', InvoiceStatus::Open)->where('due_at', '<', now())))
            ->count();

        if ($count === 0) {
            return [];
        }

        return [[
            'title' => 'Facturen over de vervaldatum',
            'text' => "{$count} ".($count === 1 ? 'factuur is' : 'facturen zijn').' nog niet betaald.',
            'count' => $count,
            'url' => InvoiceResource::getUrl('index'),
            'action' => 'Herinneren',
            'tone' => 'fout',
            'icon' => 'heroicon-o-document-currency-euro',
        ]];
    }

    /**
     * @return list<WorkItem>
     */
    private function charityPayouts(): array
    {
        $open = (int) ($this->finance['charity_open_cents'] ?? 0);

        if ($open <= 0 || ! CharityResource::canViewAny()) {
            return [];
        }

        return [[
            'title' => 'Goede doelen uitbetalen',
            'text' => Money::format($open).' gereserveerd en nog niet uitbetaald.',
            'count' => null,
            'url' => CharityResource::getUrl('index'),
            'action' => 'Uitbetalen',
            'tone' => 'goud',
            'icon' => 'heroicon-o-heart',
        ]];
    }

    /**
     * @return list<WorkItem>
     */
    private function missingCoordinates(): array
    {
        if (! EntryResource::canViewAny()) {
            return [];
        }

        $count = Entry::query()
            ->where('edition_id', $this->edition->getKey())
            ->confirmed()
            ->whereHas('company.primaryLocation', fn (Builder $query) => $query->whereNull('lat'))
            ->count();

        if ($count === 0) {
            return [];
        }

        return [[
            'title' => 'Adressen zonder coördinaten',
            'text' => 'Nodig voor de kaart en de provinciebepaling.',
            'count' => $count,
            'url' => CompanyResource::canViewAny() ? CompanyResource::getUrl('index') : EntryResource::getUrl('index'),
            'action' => 'Aanvullen',
            'tone' => 'neutraal',
            'icon' => 'heroicon-o-map-pin',
        ]];
    }
}
