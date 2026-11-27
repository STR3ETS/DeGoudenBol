<?php

namespace Tests\Feature\Testing;

use App\Domain\Intake\Notifications\EntryReceivedNotification;
use App\Domain\Participants\Actions\RegisterEntry;
use App\Domain\Participants\Enums\EntryStatus;
use App\Domain\Participants\Models\Entry;
use App\Domain\Platform\Enums\StaffRole;
use App\Domain\Ranking\Models\ConfidentialReport;
use App\Domain\Ranking\Notifications\ReportAvailableNotification;
use App\Domain\Testing\Enums\PoolStatus;
use App\Domain\Testing\Models\Panelist;
use App\Domain\Testing\Models\Sample;
use App\Domain\Testing\Models\Scorecard;
use App\Domain\Testing\Models\ServingAssignment;
use App\Domain\Vault\Models\VaultAccessLog;
use App\Filament\Pages\Judging;
use App\Filament\Support\EntryScoring;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsRegistrations;
use Tests\TestCase;

/**
 * De keuring op één scherm (verzoek Bennie 27 nov 2026): binnenmelden, cijfers invullen, rapport en
 * mailen voor één bakker, zonder de bestaande regels los te laten.
 */
class JudgingScreenTest extends TestCase
{
    use BuildsRegistrations, RefreshDatabase;

    private Entry $entry;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->setUpRegistrationWorld();
        $this->edition->forceFill(['settings' => $this->edition->settings->with(['auto_queue_samples' => true, 'paper_double_entry' => false, 'min_valid_cards' => 1])])->save();

        $this->entry = app(RegisterEntry::class)($this->edition, $this->registrationData());
        $this->entry->forceFill(['status' => EntryStatus::Scheduled, 'confirmed_at' => now(), 'delivery_code' => 'ABCD-2345'])->save();

        // Wie de kluis mag inzien (ontvangst) én scores mag invoeren (scorecontrole).
        $this->operator = User::factory()->create();
        $this->operator->assignRole(StaffRole::Intake->value, StaffRole::Reviewer->value);

        $juror = User::factory()->create();
        $juror->assignRole(StaffRole::Panelist->value);
        Panelist::factory()->create(['user_id' => $juror->getKey(), 'edition_id' => $this->edition->getKey()]);
    }

    #[Test]
    public function one_baker_goes_from_received_to_mailed_report_on_this_screen(): void
    {
        Notification::fake();

        $screen = Livewire::actingAs($this->operator)
            ->test(Judging::class)
            ->assertSet('selected', $this->entry->ulid)
            ->assertSee('De oliebollen zijn nog niet binnen')
            ->call('receive');

        $sample = Sample::query()->sole();
        $this->assertSame('0001', $sample->sample_number);
        $this->assertSame(EntryStatus::Numbered, $this->entry->refresh()->status);

        // Binnenmelden op dit scherm stuurt de bakker geen ontvangstmail.
        Notification::assertNotSentTo($this->entry->company->owners(), EntryReceivedNotification::class);

        $assignment = ServingAssignment::query()->sole();

        $screen->assertSee('Opslaan en rapport maken')
            ->set("cards.{$assignment->getKey()}", ['scores' => $this->scores(), 'strengths' => 'Mooie korst', 'opportunities' => 'Iets minder vet'])
            ->call('save')
            ->assertSet('tab', 'rapport')
            ->assertNotified('Opgeslagen. Het cijfer is 8,0.');

        $this->assertTrue($sample->refresh()->result->isFinal());
        $this->assertSame(EntryStatus::Linked, $this->entry->refresh()->status);

        $report = ConfidentialReport::query()->sole();
        $this->assertFalse($report->isPublished());

        $screen->call('mailReport')->assertNotified('Het rapport is naar de bakker gemaild.');

        $this->assertTrue($report->refresh()->isPublished());
        Notification::assertSentTimes(ReportAvailableNotification::class, 1);
    }

    #[Test]
    public function a_half_filled_card_saves_nothing(): void
    {
        $screen = Livewire::actingAs($this->operator)->test(Judging::class)->call('receive');
        $assignment = ServingAssignment::query()->sole();
        $scores = $this->scores();
        unset($scores['geur']);

        $screen->set("cards.{$assignment->getKey()}", ['scores' => $scores, 'strengths' => null, 'opportunities' => null])
            ->call('save')
            ->assertNotified('Nog niet opgeslagen')
            ->assertSet('tab', 'beoordelen');

        $this->assertSame(0, Scorecard::query()->count());
        $this->assertSame(EntryStatus::Numbered, $this->entry->refresh()->status);
    }

    #[Test]
    public function without_a_juror_the_screen_says_so_instead_of_offering_an_empty_form(): void
    {
        Panelist::query()->update(['pool_status' => PoolStatus::Inactive]);

        Livewire::actingAs($this->operator)
            ->test(Judging::class)
            ->call('receive')
            ->assertSee('Er is nog geen jurylid voor dit monster')
            ->assertDontSee('Opslaan en rapport maken');
    }

    #[Test]
    public function the_report_shown_on_the_screen_does_not_name_the_baker(): void
    {
        $screen = Livewire::actingAs($this->operator)->test(Judging::class)->call('receive');
        $assignment = ServingAssignment::query()->sole();
        $screen->set("cards.{$assignment->getKey()}", ['scores' => $this->scores(), 'strengths' => null, 'opportunities' => null])->call('save');
        $report = ConfidentialReport::query()->sole();

        $this->actingAs($this->operator)
            ->get(route('documenten.rapporten', ['ids' => $report->getKey(), 'ingesloten' => 1]))
            ->assertOk()
            ->assertSee('ABCD-2345')
            ->assertDontSee('Bakkerij Testers')
            ->assertDontSee('Terug naar de rapporten');

        // Zonder die vlag blijft het document zoals het was, met de naam in de balk.
        $this->get(route('documenten.rapporten', ['ids' => $report->getKey()]))
            ->assertOk()
            ->assertSee('Bakkerij Testers')
            ->assertSee('Terug naar de rapporten');
    }

    #[Test]
    public function names_are_hidden_until_blind_judging_is_switched_off(): void
    {
        Livewire::actingAs($this->operator)
            ->test(Judging::class)
            ->assertSet('blind', true)
            ->assertDontSee('Bakkerij Testers')
            ->assertSee('Deelnemer ABCD-2345')
            ->set('blind', false)
            ->assertSee('Bakkerij Testers');
    }

    #[Test]
    public function opening_a_scoring_form_is_a_logged_vault_read(): void
    {
        $screen = Livewire::actingAs($this->operator)->test(Judging::class);

        // Zolang er niets binnen is, heeft het scherm de kluis niet nodig.
        $this->assertSame(0, VaultAccessLog::query()->where('reason', EntryScoring::VAULT_REASON)->count());

        $screen->call('receive');

        $this->assertGreaterThan(0, VaultAccessLog::query()->where('reason', EntryScoring::VAULT_REASON)->where('actor', $this->operator->email)->count());
    }

    #[Test]
    public function the_screen_is_closed_to_staff_who_may_not_see_which_baker_has_which_number(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(StaffRole::Admin->value, StaffRole::Reviewer->value);

        $intake = User::factory()->create();
        $intake->assignRole(StaffRole::Intake->value);

        foreach ([$admin, $intake] as $user) {
            Livewire::actingAs($user)->test(Judging::class)->assertForbidden();
        }
    }

    /**
     * Tachtig punten op het honderdpuntenmodel.
     *
     * @return array<string, int>
     */
    private function scores(): array
    {
        return [
            'smaak' => 20,
            'structuur_luchtigheid' => 16,
            'versheid' => 12,
            'vulling_verhouding' => 12,
            'uiterlijk' => 8,
            'geur' => 4,
            'vetopname_mondgevoel' => 4,
            'totaalindruk' => 4,
        ];
    }
}
