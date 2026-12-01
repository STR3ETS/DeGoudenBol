<?php

namespace Tests\Feature\Vouchers;

use App\Domain\Edition\Enums\TermsType;
use App\Domain\Edition\Models\TermsVersion;
use App\Domain\Participants\Actions\RegisterEntry;
use App\Domain\Participants\Enums\CompanyUserRole;
use App\Domain\Participants\Enums\EntryStatus;
use App\Domain\Participants\Models\Entry;
use App\Domain\Participants\Models\ParticipantUser;
use App\Domain\Platform\Enums\StaffRole;
use App\Domain\Ranking\Models\PublicationItem;
use App\Domain\Vouchers\Actions\ClaimVoucher;
use App\Domain\Vouchers\Actions\StartVoucherCampaign;
use App\Domain\Vouchers\Enums\CampaignOrigin;
use App\Domain\Vouchers\Enums\CampaignStatus;
use App\Domain\Vouchers\Exceptions\VoucherException;
use App\Domain\Vouchers\Models\Voucher;
use App\Domain\Vouchers\Models\VoucherCampaign;
use App\Domain\Vouchers\Notifications\CampaignOpenedNotification;
use App\Domain\Vouchers\Notifications\VoucherClaimNotification;
use App\Filament\Resources\VoucherCampaigns\Pages\ListVoucherCampaigns;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsRegistrations;
use Tests\TestCase;

/**
 * Een bakker wil zelf meedoen met de like-en-deelactie, los van de Top 10 (verzoek Gill 1 dec 2026). De
 * organisatie start de actie; die werkt als die van een Top 10-ondernemer maar noemt de Top 10 nergens.
 */
class OptInCampaignTest extends TestCase
{
    use BuildsRegistrations, RefreshDatabase;

    private Entry $entry;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->setUpRegistrationWorld();

        $this->edition->forceFill([
            'main_publication_at' => now()->addDays(20),
            'last_redeem_day' => now()->addDays(27)->toDateString(),
        ])->save();

        TermsVersion::factory()->ofType(TermsType::VoucherCampaign)->published()->create(['edition_id' => $this->edition->getKey(), 'version' => '2026.1']);

        $this->entry = app(RegisterEntry::class)($this->edition, $this->registrationData(['companyName' => 'Bakkerij Meedoener', 'publicName' => 'Bakkerij Meedoener']));
        $this->entry->forceFill(['status' => EntryStatus::Registered, 'confirmed_at' => now()])->save();

        $this->staff = User::factory()->create();
        $this->staff->assignRole(StaffRole::Admin->value);
    }

    #[Test]
    public function staff_start_an_action_for_a_baker_who_is_not_in_any_top_ten(): void
    {
        Notification::fake();

        Livewire::actingAs($this->staff)
            ->test(ListVoucherCampaigns::class)
            ->callAction('startForBaker', data: [
                'entry_id' => $this->entry->getKey(),
                'winner_count' => 5,
                'voucher_value' => 25,
                'starts_at' => now()->subMinute()->toDateTimeString(),
                'winners_deadline_at' => now()->addDays(10)->toDateTimeString(),
                'last_redeem_day' => now()->addDays(20)->toDateString(),
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('De actie van Bakkerij Meedoener is gestart');

        $campaign = VoucherCampaign::query()->sole();
        $this->assertSame(CampaignOrigin::OptIn, $campaign->origin);
        $this->assertSame(CampaignStatus::Open, $campaign->status);
        $this->assertSame(5, $campaign->winner_count);
        $this->assertSame(2500, $campaign->voucher_value_cents);
        $this->assertNotNull($campaign->terms_version_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'voucher_campaign.started_manually']);

        // De bakker krijgt de startmail, zonder dat die iets over de uitslag zegt.
        $owner = $this->owner();
        Notification::assertSentTo($owner, CampaignOpenedNotification::class, function (CampaignOpenedNotification $mail) use ($owner): bool {
            $html = (string) $mail->toMail($owner)->render();

            return str_contains($html, 'like, deel en win') && str_contains($html, '5 cadeaubonnen') && ! str_contains($html, 'Top 10');
        });

        // Niets in de ranglijst: de actie staat los van de uitslag.
        $this->assertSame(0, PublicationItem::query()->count());

        // De bakker is niet meer te kiezen; een tweede actie kan niet.
        $this->expectException(VoucherException::class);
        $this->expectExceptionMessage('heeft al een cadeaubonnenactie');

        app(StartVoucherCampaign::class)($this->entry, 5, 2500, now(), now()->addDays(10), now()->addDays(20), $this->staff);
    }

    #[Test]
    public function the_winner_gets_a_voucher_with_qr_code_and_never_reads_top_ten(): void
    {
        Notification::fake();

        $campaign = app(StartVoucherCampaign::class)($this->entry, 2, 4500, now(), now()->addDays(10), now()->addDays(20), $this->staff);

        $this->actingAs($this->owner(), 'participant')
            ->get(route('portaal.cadeaubonnen', $this->entry->company))
            ->assertOk()
            ->assertSee('U geeft 2 cadeaubonnen');

        $this->post(route('portaal.cadeaubonnen.winnaar', $this->entry->company), ['first_name' => 'Anna', 'last_initial' => 'j', 'email' => 'anna@example.test'])
            ->assertSessionHas('status');

        $token = null;
        Notification::assertSentOnDemand(VoucherClaimNotification::class, function (VoucherClaimNotification $mail, array $channels, object $notifiable) use (&$token): bool {
            $token = $mail->token;
            $html = (string) $mail->toMail($notifiable)->render();

            return str_contains($html, 'doet mee aan De Gouden Bol') && ! str_contains($html, 'Top 10');
        });

        auth('participant')->logout();

        $this->get(route('cadeaubon.claim', $token))
            ->assertOk()
            ->assertSee('Bakkerij Meedoener doet mee aan De Gouden Bol')
            ->assertDontSee('Top 10');

        $winner = $campaign->winners()->sole();
        app(ClaimVoucher::class)($winner, $campaign->terms_version_id, false, false);

        $this->assertSame(1, Voucher::query()->where('voucher_campaign_id', $campaign->getKey())->count());
    }

    #[Test]
    public function an_action_with_a_later_start_waits_and_does_not_mail_yet(): void
    {
        Notification::fake();

        $campaign = app(StartVoucherCampaign::class)($this->entry, 10, 4500, now()->addDays(3), now()->addDays(10), now()->addDays(20), $this->staff);

        $this->assertSame(CampaignStatus::Draft, $campaign->status);
        Notification::assertNothingSent();

        $this->travel(4)->days();
        $this->artisan('vouchers:tick')->assertSuccessful();

        $this->assertSame(CampaignStatus::Open, $campaign->fresh()->status);
        Notification::assertSentTo($this->owner(), CampaignOpenedNotification::class);
    }

    #[Test]
    public function wrong_dates_and_unpaid_bakers_are_refused(): void
    {
        $start = app(StartVoucherCampaign::class);

        foreach ([
            [now(), now()->subDay(), now()->addDays(20)],
            [now()->addDays(5), now()->addDays(2), now()->addDays(20)],
            [now(), now()->addDays(10), now()->addDays(5)],
        ] as [$startsAt, $deadline, $lastDay]) {
            try {
                $start($this->entry, 10, 4500, $startsAt, $deadline, $lastDay, $this->staff);
                $this->fail('Deze datums hadden geweigerd moeten worden.');
            } catch (VoucherException) {
                $this->assertSame(0, VoucherCampaign::query()->count());
            }
        }

        $this->entry->forceFill(['status' => EntryStatus::PendingPayment])->save();

        $this->expectException(VoucherException::class);
        $this->expectExceptionMessage('nog niet betaald');

        $start($this->entry, 10, 4500, now(), now()->addDays(10), now()->addDays(20), $this->staff);
    }

    #[Test]
    public function only_voucher_managers_and_admins_see_the_button(): void
    {
        $finance = User::factory()->create();
        $finance->assignRole(StaffRole::Finance->value);

        Livewire::actingAs($finance)->test(ListVoucherCampaigns::class)->assertActionHidden('startForBaker');
        Livewire::actingAs($this->staff)->test(ListVoucherCampaigns::class)->assertActionVisible('startForBaker');
    }

    private function owner(): ParticipantUser
    {
        return $this->entry->company->users()->wherePivot('role', CompanyUserRole::Owner->value)->firstOrFail();
    }
}
