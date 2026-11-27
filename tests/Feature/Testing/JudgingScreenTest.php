<?php

namespace Tests\Feature\Testing;

use App\Domain\Intake\Notifications\EntryReceivedNotification;
use App\Domain\Participants\Actions\RegisterEntry;
use App\Domain\Participants\Enums\EntryStatus;
use App\Domain\Participants\Models\Entry;
use App\Domain\Platform\Enums\StaffRole;
use App\Domain\Ranking\Models\ConfidentialReport;
use App\Domain\Ranking\Models\JudgingDraft;
use App\Domain\Ranking\Notifications\ReportAvailableNotification;
use App\Domain\Testing\Enums\PoolStatus;
use App\Domain\Testing\Models\Panelist;
use App\Domain\Testing\Models\Sample;
use App\Domain\Testing\Models\Scorecard;
use App\Domain\Vault\Models\VaultAccessLog;
use App\Filament\Pages\Judging;
use App\Filament\Support\EntryScoring;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsRegistrations;
use Tests\TestCase;

/**
 * De keuring op één scherm (verzoek Bennie 27 nov 2026): binnenmelden, cijfers invullen, rapport en
 * mailen voor één bakker, zonder de bestaande regels los te laten. Wat wordt ingetypt is een concept
 * dat vanzelf wordt bewaard; pas "definitief maken" legt de scorekaart vast.
 */
class JudgingScreenTest extends TestCase
{
    use BuildsRegistrations, RefreshDatabase;

    private Entry $entry;

    private User $operator;

    /** De jurycode waaronder het scherm de kaart bewaart. */
    private string $juror;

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
        $this->juror = Panelist::factory()->create(['user_id' => $juror->getKey(), 'edition_id' => $this->edition->getKey()])->display_code;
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

        $screen->assertSee('Definitief maken');
        $this->fill($screen, ['strengths' => 'Mooie korst', 'opportunities' => 'Iets minder vet'])
            ->call('makeFinal')
            ->assertSet('tab', 'rapport')
            ->assertNotified('Definitief. Het cijfer is 8,0.');

        $this->assertTrue($sample->refresh()->result->isFinal());
        $this->assertSame(EntryStatus::Linked, $this->entry->refresh()->status);

        $report = ConfidentialReport::query()->sole();
        $this->assertFalse($report->isPublished());

        $screen->call('mailReport')->assertNotified('Het rapport is naar de bakker gemaild.');

        $this->assertTrue($report->refresh()->isPublished());
        Notification::assertSentTimes(ReportAvailableNotification::class, 1);
    }

    #[Test]
    public function typing_is_kept_as_a_concept_that_can_still_be_changed(): void
    {
        $screen = Livewire::actingAs($this->operator)->test(Judging::class)->call('receive')
            ->set("cards.{$this->juror}.scores.smaak", '20')
            ->set("cards.{$this->juror}.remarks.smaak", 'Vol van smaak');

        // Bewaard zonder dat er een kaart is ingediend.
        $this->assertSame(['scores' => ['smaak' => '20'], 'remarks' => ['smaak' => 'Vol van smaak']], JudgingDraft::query()->sole()->cards[$this->juror]);
        $this->assertSame(0, Scorecard::query()->count());

        $screen->set("cards.{$this->juror}.scores.smaak", '18')
            ->set("cards.{$this->juror}.remarks.smaak", '');

        $this->assertSame(['scores' => ['smaak' => '18']], JudgingDraft::query()->sole()->cards[$this->juror]);

        // Wie het scherm later opnieuw opent, gaat verder waar hij was.
        Livewire::actingAs($this->operator)
            ->test(Judging::class)
            ->assertSet("cards.{$this->juror}.scores.smaak", '18')
            ->assertSee('1/8');
    }

    #[Test]
    public function a_concept_can_be_wiped_without_leaving_a_scorecard(): void
    {
        $screen = Livewire::actingAs($this->operator)->test(Judging::class)->call('receive');

        $this->fill($screen)->call('discardDraft')->assertSet("cards.{$this->juror}.scores.smaak", '')->assertNotified('De invoer is gewist.');

        $this->assertSame(0, JudgingDraft::query()->count());
        $this->assertSame(0, Scorecard::query()->count());
        $this->assertSame(EntryStatus::Numbered, $this->entry->refresh()->status);
    }

    #[Test]
    public function the_concept_report_shows_the_grade_before_anything_is_final(): void
    {
        $url = route('documenten.rapport-concept', ['entry' => $this->entry->ulid]);
        $screen = Livewire::actingAs($this->operator)->test(Judging::class)->call('receive')
            ->set("cards.{$this->juror}.scores.smaak", '20');

        // Zolang er cijfers ontbreken, is er nog geen rapport.
        $this->actingAs($this->operator)->get($url)->assertNotFound();

        $this->fill($screen, ['remarks' => ['smaak' => 'Vol van smaak']])
            ->set('tab', 'rapport')
            ->assertSee('Dit is het concept.');

        $this->get($url)
            ->assertOk()
            ->assertSee('de cijfers zijn nog niet definitief')
            ->assertSee('8,0')
            ->assertSee('Vol van smaak')
            ->assertSee('ABCD-2345')
            ->assertDontSee('Bakkerij Testers');

        $this->assertSame(0, ConfidentialReport::query()->count());
        $this->assertSame(0, Scorecard::query()->count());

        // Wie niet mag keuren, ziet ook het concept niet.
        $admin = User::factory()->create();
        $admin->assignRole(StaffRole::Admin->value, StaffRole::Reviewer->value);
        $this->actingAs($admin)->get($url)->assertForbidden();
    }

    #[Test]
    public function making_it_final_moves_the_remarks_to_the_report_and_drops_the_concept(): void
    {
        $screen = Livewire::actingAs($this->operator)->test(Judging::class)->call('receive');

        $this->fill($screen, ['remarks' => ['smaak' => 'Vol van smaak']])->call('makeFinal');

        $report = ConfidentialReport::query()->sole();
        $this->assertSame(['smaak' => 'Vol van smaak'], $report->criterion_remarks);
        $this->assertSame(0, JudgingDraft::query()->count());
        $this->assertEquals($this->scores(), Scorecard::query()->sole()->scores);

        $this->actingAs($this->operator)
            ->get(route('documenten.rapporten', ['ids' => $report->getKey(), 'ingesloten' => 1]))
            ->assertOk()
            ->assertSee('Opmerking')
            ->assertSee('Vol van smaak')
            ->assertDontSee('geldige scorekaarten');
    }

    #[Test]
    public function final_and_mail_can_be_done_in_one_click(): void
    {
        Notification::fake();

        $screen = Livewire::actingAs($this->operator)->test(Judging::class)->call('receive');

        $this->fill($screen)->set('tab', 'mail')
            ->assertSee('Definitief maken en mailen')
            ->call('finalizeAndMail')
            ->assertSet('tab', 'mail')
            ->assertNotified('Het rapport is naar de bakker gemaild.');

        $this->assertTrue(Sample::query()->sole()->result->isFinal());
        $this->assertTrue(ConfidentialReport::query()->sole()->isPublished());
        Notification::assertSentTimes(ReportAvailableNotification::class, 1);
    }

    #[Test]
    public function the_mail_to_the_baker_can_be_read_on_the_screen_without_sending_it(): void
    {
        Notification::fake();

        // Met "blind keuren" aan blijft de mail dicht: de naam van de bakker staat erin.
        $screen = Livewire::actingAs($this->operator)->test(Judging::class)
            ->set('tab', 'mail')
            ->assertSee('In de mail staat de naam van de bakker')
            ->set('blind', false)
            ->assertSee('Dit staat in de mail');

        $this->actingAs($this->operator)
            ->get(route('documenten.rapport-mail', ['entry' => $this->entry->ulid]))
            ->assertOk()
            ->assertSee('Uw persoonlijke keuringsrapport is nu beschikbaar')
            ->assertSee('Bekijk uw keuringsrapport')
            ->assertSee('Bakkerij Testers');

        Notification::assertNothingSent();

        // Wie niet mag keuren, ziet de mail niet.
        $admin = User::factory()->create();
        $admin->assignRole(StaffRole::Admin->value, StaffRole::Reviewer->value);
        $this->actingAs($admin)->get(route('documenten.rapport-mail', ['entry' => $this->entry->ulid]))->assertForbidden();
    }

    #[Test]
    public function after_final_the_texts_can_still_be_changed_but_the_scorecard_cannot(): void
    {
        $screen = Livewire::actingAs($this->operator)->test(Judging::class)->call('receive');
        $this->fill($screen, ['strengths' => 'Mooie korst'])->call('makeFinal');
        $hash = Scorecard::query()->sole()->hash;

        $screen->assertSet('texts.strengths', '- Mooie korst')
            ->set('texts.strengths', 'Mooie, krokante korst')
            ->set('texts.remarks.geur', 'Fris');

        $report = ConfidentialReport::query()->sole();
        $this->assertSame('Mooie, krokante korst', $report->strengths);
        $this->assertSame(['geur' => 'Fris'], $report->criterion_remarks);
        $this->assertSame($this->operator->getKey(), $report->edited_by);

        // Cijfers typen heeft nu geen effect meer: de kaart ligt vast en er komt geen nieuw concept.
        $screen->set("cards.{$this->juror}.scores.smaak", '1');

        $this->assertSame(0, JudgingDraft::query()->count());
        $this->assertSame($hash, Scorecard::query()->sole()->hash);
        $this->assertTrue(Scorecard::query()->sole()->hashMatches());
    }

    #[Test]
    public function a_half_filled_card_cannot_be_made_final(): void
    {
        $screen = Livewire::actingAs($this->operator)->test(Judging::class)->call('receive');
        $scores = $this->scores();
        unset($scores['geur']);

        $screen->set("cards.{$this->juror}", ['scores' => $scores])
            ->call('makeFinal')
            ->assertNotified('Nog niet definitief')
            ->assertSet('tab', 'beoordelen');

        $this->assertSame(0, Scorecard::query()->count());
        $this->assertSame(EntryStatus::Numbered, $this->entry->refresh()->status);

        // Het concept blijft staan, zodat het ontbrekende cijfer er nog bij kan.
        $this->assertSame(1, JudgingDraft::query()->count());
    }

    #[Test]
    public function without_a_juror_the_screen_says_so_instead_of_offering_an_empty_form(): void
    {
        Panelist::query()->update(['pool_status' => PoolStatus::Inactive]);

        Livewire::actingAs($this->operator)
            ->test(Judging::class)
            ->call('receive')
            ->assertSee('Er is nog geen jurylid voor dit monster')
            ->assertDontSee('wire:click="makeFinal"', false);
    }

    #[Test]
    public function the_report_shown_on_the_screen_does_not_name_the_baker(): void
    {
        $screen = Livewire::actingAs($this->operator)->test(Judging::class)->call('receive');
        $this->fill($screen)->call('makeFinal');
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
     * Vult de kaart van het jurylid volledig in, zoals het scherm dat veld voor veld doet.
     *
     * @param  array<string, mixed>  $extra  Opmerkingen en toelichting bij de scores.
     */
    private function fill(Testable $screen, array $extra = []): Testable
    {
        return $screen->set("cards.{$this->juror}", ['scores' => array_map('strval', $this->scores()), ...$extra]);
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
