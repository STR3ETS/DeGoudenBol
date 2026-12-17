<?php

namespace Tests\Feature\Testing;

use App\Domain\Edition\Enums\EditionStatus;
use App\Domain\Edition\Models\Province;
use App\Domain\Participants\Actions\RegisterEntry;
use App\Domain\Participants\Enums\EntryStatus;
use App\Domain\Participants\Models\Entry;
use App\Domain\Platform\Enums\StaffRole;
use App\Domain\Ranking\Actions\FreezeEdition;
use App\Domain\Ranking\Enums\BatchStatus;
use App\Domain\Ranking\Enums\TieBreakStatus;
use App\Domain\Ranking\Models\ConfidentialReport;
use App\Domain\Ranking\Models\Finalist;
use App\Domain\Ranking\Models\JudgingDraft;
use App\Domain\Ranking\Models\PublicationBatch;
use App\Domain\Ranking\Models\PublicationItem;
use App\Domain\Ranking\Models\TieBreakRound;
use App\Domain\Ranking\Notifications\ReportAvailableNotification;
use App\Domain\Testing\Enums\SampleRound;
use App\Domain\Testing\Models\Panelist;
use App\Domain\Testing\Models\Sample;
use App\Filament\Pages\Judging;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsRegistrations;
use Tests\TestCase;

/**
 * De laatste stappen op het scherm Keuring (dec 2026): alle ingevulde keuringen in één keer
 * definitief, een beslisronde bij een gelijke stand en de finale voor de provinciewinnaars.
 */
class JudgingRankingRoundsTest extends TestCase
{
    use BuildsRegistrations, RefreshDatabase;

    private Entry $first;

    private Entry $second;

    private User $operator;

    private string $juror;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->setUpRegistrationWorld();
        $this->edition->forceFill([
            'settings' => $this->edition->settings->with(['auto_queue_samples' => true, 'paper_double_entry' => false, 'min_valid_cards' => 1]),
            'main_publication_at' => now()->addDay()->startOfHour(),
        ])->save();

        $this->first = $this->registered('Bakkerij Een', 'een@example.test', '11111111', 'AAAA-1111');
        $this->second = $this->registered('Bakkerij Twee', 'twee@example.test', '22222222', 'BBBB-2222');
        $this->first->forceFill(['plain_addon' => true])->save();

        $this->operator = User::factory()->create();
        $this->operator->assignRole(StaffRole::Intake->value, StaffRole::Reviewer->value);

        $juror = User::factory()->create();
        $juror->assignRole(StaffRole::Panelist->value);
        $this->juror = Panelist::factory()->create(['user_id' => $juror->getKey(), 'edition_id' => $this->edition->getKey()])->display_code;
    }

    #[Test]
    public function every_completed_concept_is_made_final_in_one_click_without_mailing(): void
    {
        Notification::fake();

        $screen = Livewire::actingAs($this->operator)->test(Judging::class);

        $this->judge($screen, $this->first, 20);
        $this->judge($screen, $this->first, 18, 'naturel');
        $this->judge($screen, $this->second, 16);

        // Een half ingevulde kaart telt niet mee.
        $screen->call('select', $this->second->ulid)->set("cards.{$this->juror}.scores.geur", '');

        $screen->assertSee('Alles definitief maken')
            ->call('finalizeAll')
            ->assertNotified('2 keuringen zijn definitief.');

        $this->assertSame(EntryStatus::Linked, $this->first->refresh()->status);
        $this->assertSame(EntryStatus::Numbered, $this->second->refresh()->status);
        $this->assertSame(2, ConfidentialReport::query()->count(), 'Krentenbol én naturel van de eerste bakker.');
        $this->assertSame(1, JudgingDraft::query()->count());
        Notification::assertNotSentTo($this->first->company->owners(), ReportAvailableNotification::class);

        $screen->assertDontSee('Alles definitief maken');
    }

    #[Test]
    public function every_final_report_is_mailed_in_one_click_after_checking(): void
    {
        Notification::fake();

        $screen = Livewire::actingAs($this->operator)->test(Judging::class);

        $this->judge($screen, $this->first, 20);
        $this->judge($screen, $this->first, 18, 'naturel');
        $this->judge($screen, $this->second, 16);
        $screen->call('select', $this->second->ulid)->set("cards.{$this->juror}.scores.geur", '');
        $screen->call('finalizeAll');

        // Alleen de definitieve rapporten: krentenbol en naturel van de eerste bakker.
        $screen->assertSee('Alle rapporten mailen')
            ->call('mailAllReports')
            ->assertNotified('2 rapporten zijn naar de bakkers gemaild.');

        $this->assertSame(2, ConfidentialReport::query()->whereNotNull('published_at')->count());
        Notification::assertSentTo($this->first->company->owners(), ReportAvailableNotification::class, fn (ReportAvailableNotification $mail): bool => $mail->round === SampleRound::Plain);
        Notification::assertSentTo($this->first->company->owners(), ReportAvailableNotification::class, fn (ReportAvailableNotification $mail): bool => $mail->round === SampleRound::Provincial);
        Notification::assertNotSentTo($this->second->company->owners(), ReportAvailableNotification::class);

        // Opnieuw klikken mailt niemand twee keer.
        $screen->assertDontSee('Alle rapporten mailen')->call('mailAllReports');
        Notification::assertSentTimes(ReportAvailableNotification::class, 2);
    }

    #[Test]
    public function a_wrong_province_is_corrected_until_the_result_is_submitted(): void
    {
        $drenthe = Province::query()->where('slug', 'drenthe')->firstOrFail();

        $screen = Livewire::actingAs($this->operator)->test(Judging::class);
        $this->judge($screen, $this->first, 20);
        $this->judge($screen, $this->second, 16);
        $screen->call('finalizeAll');

        // Beide staan in Gelderland; de eerste staat bovenaan.
        $gelderland = collect($screen->instance()->leaders())->firstWhere('province', 'Gelderland');
        $this->assertSame([$this->first->ulid], array_column($gelderland['leaders'], 'ulid'));

        // De kraam van de eerste staat in Drenthe: de provincie en zijn klaarstaande uitslag gaan mee.
        $screen->call('select', $this->first->ulid)
            ->assertSee('Provincie wijzigen')
            ->set('provinceChoice', (string) $drenthe->getKey())
            ->call('changeProvince')
            ->assertNotified('Deze bakker staat nu in Drenthe.');

        $this->assertSame($drenthe->getKey(), $this->first->refresh()->province_id);
        $this->assertSame($drenthe->getKey(), PublicationItem::query()->where('entry_id', $this->first->getKey())->sole()->province_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'entry.province_changed']);

        $leaders = collect($screen->instance()->leaders());
        $this->assertSame([$this->first->ulid], array_column($leaders->firstWhere('province', 'Drenthe')['leaders'], 'ulid'));
        $this->assertSame([$this->second->ulid], array_column($leaders->firstWhere('province', 'Gelderland')['leaders'], 'ulid'));

        // Is de uitslag ingediend, dan kan het niet meer.
        PublicationBatch::query()->sole()->forceFill(['status' => BatchStatus::PendingApproval])->save();

        $screen->call('select', $this->first->ulid)
            ->set('provinceChoice', (string) $this->second->province_id)
            ->call('changeProvince')
            ->assertNotified('Provincie niet gewijzigd');

        $this->assertSame($drenthe->getKey(), $this->first->refresh()->province_id);
    }

    #[Test]
    public function a_tie_break_and_the_finale_are_judged_on_the_same_screen(): void
    {
        Notification::fake();

        $screen = Livewire::actingAs($this->operator)->test(Judging::class);
        $this->judge($screen, $this->first, 20);
        $this->judge($screen, $this->second, 20);
        $screen->call('finalizeAll');

        // Twee mensen keuren de publicatie goed; die wacht op het publicatiemoment.
        PublicationBatch::query()->sole()->forceFill(['status' => BatchStatus::Approved])->save();
        $this->edition->forceFill(['status' => EditionStatus::Closed])->save();

        $publisher = User::factory()->create();
        $publisher->assignRole(StaffRole::Publisher->value);

        try {
            app(FreezeEdition::class)($this->edition, $publisher);
            $this->fail('Bevroren met een gelijke stand op plaats 1');
        } catch (LogicException) {
            $round = TieBreakRound::query()->sole();
        }

        // Beslisronde: beide bakkers krijgen de keuze, een nieuw nummer en geen rapport.
        $screen = Livewire::actingAs($this->operator)->test(Judging::class)
            ->call('select', $this->first->ulid)
            ->assertSee('Deze bakker heeft drie keuringen')
            ->call('chooseProduct', 'beslisronde')
            ->assertSee('Beslisronde: oliebollen zijn binnen');

        $this->judge($screen, $this->first, 18, 'beslisronde');
        $screen->call('makeFinal')->assertSet('tab', 'beoordelen');

        $this->judge($screen, $this->second, 22, 'beslisronde');
        $screen->call('makeFinal');

        $this->assertSame(['B01', 'B02'], Sample::query()->where('round', SampleRound::TieBreak)->orderBy('id')->pluck('sample_number')->all());
        $this->assertSame(TieBreakStatus::Decided, $round->refresh()->status);
        $this->assertSame([$this->second->getKey(), $this->first->getKey()], $round->outcome_order);
        $this->assertSame(2, ConfidentialReport::query()->count(), 'De beslisronde maakt geen rapport.');

        // Bevriezen: de winnaar van de beslisronde gaat naar de finale.
        app(FreezeEdition::class)($this->edition, $publisher);
        $this->assertSame($this->second->getKey(), Finalist::query()->sole()->entry_id);

        $screen = Livewire::actingAs($this->operator)->test(Judging::class)
            ->call('showOnly', 'finale')
            ->call('select', $this->second->ulid)
            ->call('chooseProduct', 'finale')
            ->assertSee('Finale: oliebollen zijn binnen');

        $this->judge($screen, $this->second, 23, 'finale');
        $screen->call('makeFinal')->assertNotified('Definitief. Het cijfer is 8,3.');

        $item = PublicationItem::query()->where('round', SampleRound::Final->value)->sole();
        $this->assertSame($this->second->getKey(), $item->entry_id);
        $this->assertSame(BatchStatus::Draft, $item->batch->status);

        $row = collect($screen->instance()->rows)->firstWhere('ulid', $this->second->ulid);
        $this->assertSame(8.3, $row['final']['grade']);
        $this->assertSame('klaar', $row['tiebreak']);
        $screen->assertSee('De finale ligt vast');
    }

    /**
     * Kiest de bakker en de keuring, meldt de oliebollen zo nodig binnen en vult de kaart; met smaak 20
     * is het cijfer 8,0.
     */
    private function judge(Testable $screen, Entry $entry, int $taste, string $product = 'krenten'): Testable
    {
        $screen->call('select', $entry->ulid);

        if ($product !== 'krenten') {
            $screen->call('chooseProduct', $product);
        }

        if ($screen->instance()->workState() === 'wacht') {
            $screen->call('receive');
        }

        return $screen->set("cards.{$this->juror}", ['scores' => array_map('strval', [
            'smaak' => $taste,
            'structuur_luchtigheid' => 16,
            'versheid' => 12,
            'vulling_verhouding' => 12,
            'uiterlijk' => 8,
            'geur' => 4,
            'vetopname_mondgevoel' => 4,
            'totaalindruk' => 4,
        ])]);
    }

    private function registered(string $name, string $email, string $kvk, string $code): Entry
    {
        $entry = app(RegisterEntry::class)($this->edition, $this->registrationData(['companyName' => $name, 'publicName' => $name, 'email' => $email, 'kvkNumber' => $kvk]));
        $entry->forceFill(['status' => EntryStatus::Scheduled, 'confirmed_at' => now(), 'delivery_code' => $code])->save();

        return $entry;
    }
}
