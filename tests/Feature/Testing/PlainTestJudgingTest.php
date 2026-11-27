<?php

namespace Tests\Feature\Testing;

use App\Domain\Intake\Actions\ReceiveSample;
use App\Domain\Intake\Data\IntakeData;
use App\Domain\Participants\Actions\RegisterEntry;
use App\Domain\Participants\Enums\EntryStatus;
use App\Domain\Participants\Models\Entry;
use App\Domain\Platform\Enums\StaffRole;
use App\Domain\Ranking\Models\ConfidentialReport;
use App\Domain\Ranking\Models\JudgingDraft;
use App\Domain\Ranking\Models\PublicationItem;
use App\Domain\Ranking\Notifications\ReportAvailableNotification;
use App\Domain\Testing\Enums\SampleRound;
use App\Domain\Testing\Models\Panelist;
use App\Domain\Testing\Models\Sample;
use App\Domain\Testing\Models\Scorecard;
use App\Filament\Pages\Judging;
use App\Models\User;
use App\Support\Portal\PersonalReport;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsRegistrations;
use Tests\TestCase;

/**
 * De extra test van de naturel oliebol (vraag Gill 27 nov 2026): een bakker die hem kocht krijgt op het
 * scherm Keuring een tweede keuring met een eigen testnummer, eigen kaarten, een eigen rapport en een
 * eigen mail. De naturel telt niet mee voor de ranglijst en laat de inschrijving met rust.
 */
class PlainTestJudgingTest extends TestCase
{
    use BuildsRegistrations, RefreshDatabase;

    private Entry $entry;

    private User $operator;

    private string $juror;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->setUpRegistrationWorld();
        $this->edition->forceFill(['settings' => $this->edition->settings->with(['auto_queue_samples' => true, 'paper_double_entry' => false, 'min_valid_cards' => 1])])->save();

        $this->entry = app(RegisterEntry::class)($this->edition, $this->registrationData());
        $this->entry->forceFill(['status' => EntryStatus::Scheduled, 'confirmed_at' => now(), 'delivery_code' => 'ABCD-2345', 'plain_addon' => true])->save();

        $this->operator = User::factory()->create();
        $this->operator->assignRole(StaffRole::Intake->value, StaffRole::Reviewer->value);

        $juror = User::factory()->create();
        $juror->assignRole(StaffRole::Panelist->value);
        $this->juror = Panelist::factory()->create(['user_id' => $juror->getKey(), 'edition_id' => $this->edition->getKey()])->display_code;
    }

    #[Test]
    public function the_plain_oliebol_gets_its_own_number_scores_report_and_mail(): void
    {
        Notification::fake();

        $screen = Livewire::actingAs($this->operator)->test(Judging::class)
            ->assertSee('Deze bakker heeft twee keuringen')
            ->call('receive')
            ->call('chooseProduct', 'naturel')
            ->assertSee('De naturel oliebollen zijn nog niet binnen')
            ->call('receive');

        // Een tweede monster met een eigen nummer; de inschrijving volgt het hoofdproduct.
        $plain = Sample::query()->where('round', SampleRound::Plain)->sole();
        $this->assertSame('N001', $plain->sample_number);
        $this->assertSame('0001', Sample::query()->where('round', SampleRound::Provincial)->sole()->sample_number);
        $this->assertSame(EntryStatus::Numbered, $this->entry->refresh()->status);

        $this->fill($screen, 10, ['remarks' => ['smaak' => 'Mag voller']]);

        // Het concept van de naturel staat los van dat van de krentenbol.
        $this->assertSame(SampleRound::Plain, JudgingDraft::query()->sole()->round);

        $screen->call('makeFinal')->assertNotified('Definitief. Het cijfer is 7,0.');

        $report = ConfidentialReport::query()->sole();
        $this->assertTrue($report->isPlain());
        $this->assertSame(7.0, (float) $report->result_snapshot['total']);
        $this->assertSame(['smaak' => 'Mag voller'], $report->criterion_remarks);

        // Niets voor de ranglijst, en de krentenbol staat nog gewoon open.
        $this->assertSame(0, PublicationItem::query()->count());
        $this->assertSame(EntryStatus::Numbered, $this->entry->refresh()->status);
        $this->assertNull($this->entry->linked_at);
        $this->assertSame(1, Scorecard::query()->count());

        $screen->call('mailReport')->assertNotified('Het rapport is naar de bakker gemaild.');

        $this->assertTrue($report->refresh()->isPublished());
        Notification::assertSentTo(
            $this->entry->company->owners(),
            ReportAvailableNotification::class,
            fn (ReportAvailableNotification $mail, array $channels, object $owner): bool => $mail->round === SampleRound::Plain
                && str_contains((string) $mail->toMail($owner)->render(), 'Product: Oliebol naturel'),
        );

        // In het portaal staat nu alleen het naturel-rapport.
        $published = PersonalReport::publishedFor($this->entry->fresh());
        $this->assertCount(1, $published);
        $this->assertSame('Oliebol naturel', $published[0]->productLabel());
        $this->assertSame(7.0, $published[0]->grade);
    }

    #[Test]
    public function both_products_end_up_as_two_reports_for_the_baker(): void
    {
        Notification::fake();

        $screen = Livewire::actingAs($this->operator)->test(Judging::class)->call('receive');
        $this->fill($screen, 20)->call('finalizeAndMail');

        $screen->call('chooseProduct', 'naturel')->call('receive');
        $this->fill($screen, 10)->call('finalizeAndMail');

        $this->assertSame(2, ConfidentialReport::query()->whereNotNull('published_at')->count());
        $this->assertSame(1, PublicationItem::query()->count());
        $this->assertSame(EntryStatus::Linked, $this->entry->refresh()->status);
        Notification::assertSentTimes(ReportAvailableNotification::class, 2);

        // De lijst toont beide cijfers.
        $row = $screen->instance()->rows[0];
        $this->assertSame(8.0, $row['grade']);
        $this->assertSame(7.0, $row['plain']['grade']);

        // De bakker ziet in het portaal één document met twee pagina's.
        $owner = $this->entry->company->owners()->first();

        $this->actingAs($owner, 'participant')
            ->get(route('portaal.rapport', $this->entry->company))
            ->assertOk()
            ->assertSeeInOrder(['Oliebol met krenten en rozijnen', '8,0', 'Oliebol naturel', '7,0']);

        $this->actingAs($owner, 'participant')
            ->get(route('portaal.uitslag', $this->entry->company))
            ->assertOk()
            ->assertSeeInOrder(['Oliebol met krenten en rozijnen', 'Oliebol naturel']);
    }

    #[Test]
    public function a_baker_without_the_plain_test_has_one_judging(): void
    {
        $this->entry->forceFill(['plain_addon' => false])->save();

        $screen = Livewire::actingAs($this->operator)->test(Judging::class)
            ->assertDontSee('Deze bakker heeft twee keuringen')
            ->call('chooseProduct', 'naturel')
            ->call('receive');

        // Het scherm valt terug op het hoofdproduct.
        $this->assertSame(SampleRound::Provincial, Sample::query()->sole()->round);
        $this->assertNull($screen->instance()->rows[0]['plain']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('naturel-test niet gekocht');

        app(ReceiveSample::class)($this->entry->refresh(), new IntakeData(pieceCount: 20), $this->operator, SampleRound::Plain);
    }

    #[Test]
    public function the_plain_oliebol_is_received_only_once(): void
    {
        Livewire::actingAs($this->operator)->test(Judging::class)->call('chooseProduct', 'naturel')->call('receive');

        $this->assertSame(1, Sample::query()->where('round', SampleRound::Plain)->count());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('al binnengemeld');

        $this->actingAs($this->operator);
        app(ReceiveSample::class)($this->entry->refresh(), new IntakeData(pieceCount: 20), $this->operator, SampleRound::Plain);
    }

    /**
     * Vult de kaart volledig in; met smaak 20 is het cijfer 8,0, met smaak 10 een 7,0.
     *
     * @param  array<string, mixed>  $extra
     */
    private function fill(Testable $screen, int $taste, array $extra = []): Testable
    {
        return $screen->set("cards.{$this->juror}", ['scores' => array_map('strval', [
            'smaak' => $taste,
            'structuur_luchtigheid' => 16,
            'versheid' => 12,
            'vulling_verhouding' => 12,
            'uiterlijk' => 8,
            'geur' => 4,
            'vetopname_mondgevoel' => 4,
            'totaalindruk' => 4,
        ]), ...$extra]);
    }
}
