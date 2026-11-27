<?php

namespace Tests\Feature\Testing;

use App\Domain\Intake\Actions\AssignSampleNumber;
use App\Domain\Intake\Actions\ReceiveSample;
use App\Domain\Intake\Data\IntakeData;
use App\Domain\Intake\Notifications\EntryReceivedNotification;
use App\Domain\Participants\Actions\RegisterEntry;
use App\Domain\Participants\Enums\EntryStatus;
use App\Domain\Participants\Models\DeliverySlot;
use App\Domain\Participants\Models\Entry;
use App\Domain\Platform\Enums\StaffRole;
use App\Domain\Ranking\Models\ConfidentialReport;
use App\Domain\Ranking\Notifications\ReportAvailableNotification;
use App\Domain\Testing\Actions\FinalizeResult;
use App\Domain\Testing\Actions\QueueSamplesForPanel;
use App\Domain\Testing\Enums\SampleStatus;
use App\Domain\Testing\Enums\ScorecardSource;
use App\Domain\Testing\Enums\SessionStatus;
use App\Domain\Testing\Models\Panelist;
use App\Domain\Testing\Models\PaperEntry;
use App\Domain\Testing\Models\Sample;
use App\Domain\Testing\Models\Scorecard;
use App\Domain\Testing\Models\ServingAssignment;
use App\Domain\Testing\Models\TestSession;
use App\Domain\Vault\Models\VaultAccessLog;
use App\Filament\Pages\Intake;
use App\Filament\Resources\Entries\Pages\ManageEntries;
use App\Filament\Resources\Samples\Pages\ListSamples;
use App\Filament\Support\EntryScoring;
use App\Filament\Support\ScoreEntry;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsRegistrations;
use Tests\TestCase;

/**
 * Vereenvoudigde keuring (verzoek Gill 27 nov 2026): ontvangst per lijst, monsters vanzelf klaar
 * voor de jury, scores van de juryleden op één scherm en in één keer definitief.
 */
class QuickJudgingTest extends TestCase
{
    use BuildsRegistrations, RefreshDatabase;

    private Entry $entry;

    private User $intake;

    private User $reviewer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->setUpRegistrationWorld();
        $this->configure(['auto_queue_samples' => true, 'paper_double_entry' => false, 'min_valid_cards' => 3]);

        $this->entry = app(RegisterEntry::class)($this->edition, $this->registrationData());
        $this->entry->forceFill(['status' => EntryStatus::Scheduled, 'confirmed_at' => now(), 'delivery_code' => 'ABCD-2345'])->save();

        $this->intake = User::factory()->create();
        $this->intake->assignRole(StaffRole::Intake->value);
        $this->reviewer = User::factory()->create();
        $this->reviewer->assignRole(StaffRole::Reviewer->value);
    }

    #[Test]
    public function receiving_from_the_list_numbers_the_sample_and_queues_it_for_every_active_panelist(): void
    {
        Notification::fake();
        $this->panelists(3);
        Panelist::factory()->create(['user_id' => User::factory()->create()->getKey(), 'pool_status' => 'inactive']);

        Livewire::actingAs($this->intake)
            ->test(Intake::class)
            ->set('day', 'open')
            ->assertSee('Bakkerij Testers')
            ->assertSee('ABCD-2345')
            ->assertSee('Nog niet binnen')
            ->set('notifyBakers', false)
            ->call('quickReceive', $this->entry->ulid)
            ->assertSet('numbers', [$this->entry->ulid => '0001'])
            ->assertDontSee('Nog niet binnen');

        $sample = Sample::query()->sole();
        $this->assertSame('0001', $sample->sample_number);
        $this->assertSame(SampleStatus::Scheduled, $sample->status);
        $this->assertSame(EntryStatus::Numbered, $this->entry->refresh()->status);

        $session = TestSession::query()->sole();
        $this->assertSame(SessionStatus::Running, $session->status);
        $this->assertStringStartsWith(QueueSamplesForPanel::SESSION_PREFIX, $session->name);
        $this->assertSame(3, $session->panelists()->count());
        $this->assertSame(3, ServingAssignment::query()->where('sample_id', $sample->getKey())->count());

        // Achteraf registreren: de bakker krijgt geen bericht "vandaag ontvangen".
        Notification::assertNothingSent();
    }

    #[Test]
    public function the_baker_is_told_about_the_receipt_when_the_box_is_ticked(): void
    {
        Notification::fake();
        $this->panelists(1);

        Livewire::actingAs($this->intake)
            ->test(Intake::class)
            ->set('day', 'open')
            ->set('notifyBakers', true)
            ->call('quickReceiveAll');

        Notification::assertSentTimes(EntryReceivedNotification::class, 1);
    }

    #[Test]
    public function without_the_setting_a_received_sample_waits_for_a_planned_session(): void
    {
        $this->configure(['auto_queue_samples' => false]);
        $this->panelists(3);

        Livewire::actingAs($this->intake)
            ->test(Intake::class)
            ->set('day', 'open')
            ->call('quickReceive', $this->entry->ulid);

        $this->assertSame(SampleStatus::Numbered, Sample::query()->sole()->status);
        $this->assertSame(0, TestSession::query()->count());
    }

    #[Test]
    public function test_numbers_stay_hidden_until_the_intake_desk_asks_for_them(): void
    {
        $this->receive();

        // Wat al binnen is, staat niet meer in "nog niet binnen".
        Livewire::actingAs($this->intake)
            ->test(Intake::class)
            ->set('day', 'open')
            ->assertDontSee('Bakkerij Testers');

        // De lijst "zelf gebracht" toont de ontvangen bakker, maar het nummer pas na een gelogde inzage.
        $slot = DeliverySlot::factory()->create(['edition_id' => $this->edition->getKey()]);
        $this->entry->forceFill(['delivery_slot_id' => $slot->getKey()])->save();
        $reads = VaultAccessLog::query()->count();

        Livewire::actingAs($this->intake)
            ->test(Intake::class)
            ->set('day', 'slots')
            ->assertSee('Bakkerij Testers')
            ->assertSet('numbers', [])
            ->call('revealNumbers')
            ->assertSet('numbers', [$this->entry->ulid => '0001']);

        $this->assertSame($reads + 1, VaultAccessLog::query()->count());
        $this->assertSame('testnummers bij ontvangstlijst', VaultAccessLog::query()->latest('id')->value('reason'));
    }

    #[Test]
    public function a_sample_received_before_the_jury_existed_is_queued_as_soon_as_scores_are_entered(): void
    {
        $sample = $this->receive();

        $this->assertSame(0, TestSession::query()->count());

        $this->panelists(3);

        $this->assertCount(3, ScoreEntry::pending($sample));
        $this->assertSame(1, TestSession::query()->count());

        // Een vierde jurylid dat later bijkomt, krijgt het monster ook; de eerste drie houden hun regel.
        $this->panelists(1);
        $this->assertCount(4, ScoreEntry::pending($sample->refresh()));
        $this->assertSame(1, TestSession::query()->count());
    }

    #[Test]
    public function all_cards_of_a_sample_are_entered_at_once_and_count_after_one_entry(): void
    {
        $sample = $this->receive();
        $this->panelists(3);
        $assignments = ScoreEntry::pending($sample);
        $testedOn = now()->subDays(10)->toDateString();

        $cards = [];

        foreach ($assignments as $index => $assignment) {
            $cards[$assignment->getKey()] = ['scores' => $this->scores(20 + $index), 'strengths' => $index === 0 ? 'Luchtig en goed gevuld' : null, 'opportunities' => null];
        }

        // Een half ingevulde kaart houdt alles tegen: er wordt niets opgeslagen.
        $incomplete = $cards;
        unset($incomplete[$assignments[2]->getKey()]['scores']['geur']);

        try {
            ScoreEntry::save($sample, ['tested_on' => $testedOn, 'cards' => $incomplete], $this->reviewer);
            $this->fail('Een onvolledige kaart is opgeslagen');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('Geur', $exception->getMessage());
        }

        $this->assertSame(0, Scorecard::query()->count());
        $this->assertSame(0, PaperEntry::query()->count());

        // Twee kaarten nu, de derde blijft leeg en volgt later.
        $two = $cards;
        $two[$assignments[2]->getKey()] = ['scores' => array_fill_keys(array_keys($this->scores()), null), 'strengths' => '', 'opportunities' => ''];

        $this->assertSame('2 kaarten opgeslagen; ze tellen mee.', ScoreEntry::save($sample, ['tested_on' => $testedOn, 'cards' => $two], $this->reviewer));
        $this->assertSame(2, Scorecard::query()->count());
        $this->assertCount(1, ScoreEntry::pending($sample));

        $card = Scorecard::query()->firstOrFail();
        $this->assertSame(ScorecardSource::Paper, $card->source);
        $this->assertSame($testedOn, $card->submitted_at->setTimezone('Europe/Amsterdam')->toDateString());
        $this->assertSame(SampleStatus::Scored, $sample->refresh()->status);
    }

    #[Test]
    public function the_review_list_enters_scores_and_finalises_complete_samples_in_one_go(): void
    {
        $sample = $this->receive();
        $second = $this->receive(['companyName' => 'Kraam Twee', 'email' => 'twee@example.test', 'postcode' => '6811 AC']);
        $this->panelists(3);
        $testedOn = now()->subDays(2)->toDateString();

        $cards = [];

        foreach (ScoreEntry::pending($sample) as $assignment) {
            $cards[$assignment->getKey()] = ['scores' => $this->scores(), 'strengths' => 'Mooie korst', 'opportunities' => 'Iets minder vet'];
        }

        Livewire::actingAs($this->reviewer)
            ->test(ListSamples::class)
            ->set('activeTab', 'alle')
            ->assertTableActionVisible('enterScores', $sample)
            ->callTableAction('enterScores', $sample, data: ['tested_on' => $testedOn, 'cards' => $cards])
            ->assertHasNoTableActionErrors()
            ->callTableBulkAction('finalize', [$sample, $second]);

        $this->assertSame(3, Scorecard::query()->where('sample_id', $sample->getKey())->count());
        $this->assertTrue($sample->refresh()->result->isFinal());

        // Het tweede monster heeft nog geen kaarten en blijft open.
        $this->assertNotSame(SampleStatus::Final, $second->refresh()->status);

        $report = ConfidentialReport::query()->sole();
        $this->assertSame($this->entry->getKey(), $report->entry_id);
        $this->assertSame($testedOn, $report->tested_on->toDateString());
        $this->assertStringContainsString('Mooie korst', (string) $report->strengths);
        $this->assertSame(EntryStatus::Linked, $this->entry->refresh()->status);
    }

    #[Test]
    public function only_score_review_may_enter_scores_or_finalise(): void
    {
        $sample = $this->receive();
        $this->panelists(3);

        $admin = User::factory()->create();
        $admin->assignRole(StaffRole::Admin->value);

        Livewire::actingAs($admin)
            ->test(ListSamples::class)
            ->set('activeTab', 'alle')
            ->assertTableActionHidden('enterScores', $sample)
            ->assertTableBulkActionHidden('finalize');
    }

    #[Test]
    public function scores_are_entered_and_finalised_from_the_entries_list_by_baker_name(): void
    {
        // Verzoek Bennie 27 nov 2026: werken op de naam van de bakker, vanaf de lijst met inschrijvingen.
        $this->configure(['min_valid_cards' => 1]);
        $sample = $this->receive();
        $this->panelists(1);
        $operator = $this->operator();
        $assignment = ScoreEntry::pending($sample)->sole();
        $reads = VaultAccessLog::query()->count();

        $list = Livewire::actingAs($operator)
            ->test(ManageEntries::class)
            ->assertCanSeeTableRecords([$this->entry])
            ->assertTableColumnStateSet('keuring', 'Keuren', $this->entry);

        // De lijst tonen is geen inzage in de kluis; het invoeren wel.
        $this->assertSame($reads, VaultAccessLog::query()->count());

        $list->callTableAction('judgeEntry', $this->entry, data: [
            'tested_on' => now()->toDateString(),
            'cards' => [$assignment->getKey() => ['scores' => $this->scores(), 'strengths' => 'Mooie korst', 'opportunities' => null]],
            'finalize' => true,
        ])->assertHasNoTableActionErrors();

        $this->assertSame($sample->getKey(), Scorecard::query()->sole()->sample_id);
        $this->assertGreaterThan(0, VaultAccessLog::query()->where('reason', EntryScoring::VAULT_REASON)->where('actor', $operator->email)->count());
        $this->assertTrue($sample->refresh()->result->isFinal());
        $this->assertSame(EntryStatus::Linked, $this->entry->refresh()->status);
    }

    #[Test]
    public function cards_entered_earlier_are_finalised_from_the_entries_list_without_new_cards(): void
    {
        $this->configure(['min_valid_cards' => 1]);
        $sample = $this->receive();
        $this->panelists(1);
        $assignment = ScoreEntry::pending($sample)->sole();
        $list = Livewire::actingAs($this->operator())->test(ManageEntries::class);

        $list->callTableAction('judgeEntry', $this->entry, data: [
            'tested_on' => now()->toDateString(),
            'cards' => [$assignment->getKey() => ['scores' => $this->scores(), 'strengths' => null, 'opportunities' => null]],
        ]);

        // Alleen opslaan maakt niets definitief.
        $this->assertFalse($sample->refresh()->result->isFinal());

        $list->callTableAction('judgeEntry', $this->entry, data: ['tested_on' => now()->toDateString(), 'finalize' => true]);

        $this->assertTrue($sample->refresh()->result->isFinal());
        $this->assertSame(1, Scorecard::query()->count());
    }

    #[Test]
    public function finalising_from_the_entries_list_waits_for_enough_cards(): void
    {
        $sample = $this->receive();
        $this->panelists(3);

        Livewire::actingAs($this->operator())
            ->test(ManageEntries::class)
            ->callTableAction('judgeEntry', $this->entry, data: ['tested_on' => now()->toDateString(), 'finalize' => true])
            ->assertNotified('Nog niet definitief');

        $this->assertNotSame(SampleStatus::Final, $sample->refresh()->status);
        $this->assertSame(EntryStatus::Numbered, $this->entry->refresh()->status);
    }

    #[Test]
    public function the_entries_list_offers_scoring_only_to_staff_with_vault_access_and_score_review(): void
    {
        $this->receive();
        $this->panelists(1);

        // Scorecontrole zonder toegang tot de kluis ziet geen namen bij scores, ook niet als beheerder.
        $adminReviewer = User::factory()->create();
        $adminReviewer->assignRole(StaffRole::Admin->value, StaffRole::Reviewer->value);

        foreach ([$adminReviewer, $this->intake] as $user) {
            Livewire::actingAs($user)
                ->test(ManageEntries::class)
                ->assertTableActionHidden('judgeEntry', $this->entry);
        }

        $this->assertSame(0, VaultAccessLog::query()->where('reason', EntryScoring::VAULT_REASON)->count());
    }

    #[Test]
    public function the_entries_list_offers_scoring_only_once_the_sample_has_a_number(): void
    {
        $this->panelists(1);

        Livewire::actingAs($this->operator())
            ->test(ManageEntries::class)
            ->assertTableActionHidden('judgeEntry', $this->entry)
            ->assertTableColumnStateNotSet('keuring', 'Keuren', $this->entry);
    }

    #[Test]
    public function the_report_is_opened_and_mailed_to_the_baker_from_the_entries_list(): void
    {
        Notification::fake();
        $this->configure(['min_valid_cards' => 1]);
        $sample = $this->receive();
        $this->panelists(1);
        $operator = $this->operator();
        $assignment = ScoreEntry::pending($sample)->sole();
        ScoreEntry::save($sample, ['tested_on' => now()->toDateString(), 'cards' => [$assignment->getKey() => ['scores' => $this->scores(), 'strengths' => 'Mooie korst', 'opportunities' => null]]], $operator);

        // Zonder definitieve uitslag is er nog geen rapport om te openen of te mailen.
        Livewire::actingAs($operator)
            ->test(ManageEntries::class)
            ->assertTableColumnStateNotSet('rapport', 'Pdf of printen', $this->entry)
            ->assertTableActionHidden('mailEntryReport', $this->entry);

        app(FinalizeResult::class)($sample->refresh(), $operator);
        $report = ConfidentialReport::query()->sole();

        Livewire::actingAs($operator)
            ->test(ManageEntries::class)
            ->assertTableColumnStateSet('rapport', 'Pdf of printen', $this->entry)
            ->assertTableColumnStateSet('rapport_mail', 'Rapport mailen', $this->entry)
            ->callTableAction('mailEntryReport', $this->entry)
            ->assertNotified('Rapport vrijgegeven en gemaild');

        $this->assertTrue($report->refresh()->isPublished());
        Notification::assertSentTimes(ReportAvailableNotification::class, 1);

        // Eenmaal gemaild is de knop weg; de kolom toont wanneer.
        Livewire::actingAs($operator)
            ->test(ManageEntries::class)
            ->assertTableActionHidden('mailEntryReport', $this->entry);
    }

    /**
     * Medewerker die de kluis mag inzien (ontvangst) én scores mag invoeren (scorecontrole).
     */
    private function operator(): User
    {
        $operator = User::factory()->create();
        $operator->assignRole(StaffRole::Intake->value, StaffRole::Reviewer->value);

        return $operator;
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function configure(array $changes): void
    {
        $this->edition->forceFill(['settings' => $this->edition->settings->with($changes)])->save();
    }

    private function panelists(int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $user = User::factory()->create();
            $user->assignRole(StaffRole::Panelist->value);
            Panelist::factory()->create(['user_id' => $user->getKey(), 'edition_id' => $this->edition->getKey()]);
        }
    }

    /**
     * @param  array<string, mixed>|null  $registration  Een extra inschrijving; standaard de inschrijving uit de opzet.
     */
    private function receive(?array $registration = null): Sample
    {
        $entry = $this->entry;

        if ($registration !== null) {
            $entry = app(RegisterEntry::class)($this->edition, $this->registrationData($registration));
            $entry->forceFill(['status' => EntryStatus::Scheduled, 'confirmed_at' => now()])->save();
        }

        $this->actingAs($this->intake);
        $sample = app(ReceiveSample::class)($entry, new IntakeData(pieceCount: 20), $this->intake, notify: false);
        $sample = app(AssignSampleNumber::class)($sample, $this->intake);
        app(QueueSamplesForPanel::class)([$sample]);
        auth()->logout();

        return $sample->refresh();
    }

    /**
     * @return array<string, int>
     */
    private function scores(int $smaak = 20): array
    {
        return [
            'smaak' => $smaak,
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
