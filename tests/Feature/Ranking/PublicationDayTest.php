<?php

namespace Tests\Feature\Ranking;

use App\Domain\Edition\Enums\EditionStatus;
use App\Domain\Participants\Actions\RegisterEntry;
use App\Domain\Participants\Enums\EntryStatus;
use App\Domain\Participants\Models\Entry;
use App\Domain\Platform\Enums\StaffRole;
use App\Domain\Platform\Models\AuditLog;
use App\Domain\Ranking\Actions\ApproveBatch;
use App\Domain\Ranking\Actions\FreezeEdition;
use App\Domain\Ranking\Actions\SubmitBatch;
use App\Domain\Ranking\Enums\BatchStatus;
use App\Domain\Ranking\Enums\FinalistStatus;
use App\Domain\Ranking\Enums\ItemVisibility;
use App\Domain\Ranking\Enums\TieBreakStatus;
use App\Domain\Ranking\Models\Finalist;
use App\Domain\Ranking\Models\PublicationBatch;
use App\Domain\Ranking\Models\RankingSnapshot;
use App\Domain\Ranking\Models\TieBreakRound;
use App\Domain\Ranking\Services\PublicationSchedule;
use App\Domain\Testing\Enums\ResultStatus;
use App\Domain\Testing\Enums\SampleRound;
use App\Domain\Testing\Enums\SampleStatus;
use App\Domain\Testing\Events\ResultFinalized;
use App\Domain\Testing\Models\Result;
use App\Domain\Testing\Models\Sample;
use App\Domain\Vault\Services\VaultService;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsRegistrations;
use Tests\TestCase;

/**
 * De publicatiedag naar voren (verzoek Bennie, dec 2026): zodra de uitslagen door twee mensen zijn
 * goedgekeurd, kunnen beslisronde, bevriezing en finale al plaatsvinden, terwijl er nog niets openbaar
 * is. Op het publicatiemoment gaan de provinciale lijsten en de landelijke lijst tegelijk online.
 */
class PublicationDayTest extends TestCase
{
    use BuildsRegistrations, RefreshDatabase;

    private Entry $first;

    private Entry $second;

    private User $intake;

    private User $publisher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->setUpRegistrationWorld();

        $this->edition->forceFill(['status' => EditionStatus::Closed, 'main_publication_at' => now()->addDay()->startOfHour()])->save();

        foreach ($this->edition->provinces as $province) {
            $this->edition->provinces()->updateExistingPivot($province->getKey(), ['reveal_at' => $this->edition->main_publication_at]);
        }

        $this->first = $this->registered('Bakkerij Een', 'een@example.test', '11111111');
        $this->second = $this->registered('Bakkerij Twee', 'twee@example.test', '22222222');

        $this->intake = User::factory()->create();
        $this->intake->assignRole(StaffRole::Intake->value);
        $this->publisher = User::factory()->create();
        $this->publisher->assignRole(StaffRole::Publisher->value);
    }

    #[Test]
    public function approved_results_are_frozen_before_the_publication_day_and_everything_goes_public_together(): void
    {
        Notification::fake();
        $province = $this->first->province;

        // Twee gelijke cijfers op plaats 1, goedgekeurd maar nog niet gepubliceerd.
        $this->approvedBatch([$this->first->getKey() => 8.0, $this->second->getKey() => 8.0]);

        try {
            app(FreezeEdition::class)($this->edition, $this->publisher);
            $this->fail('Bevroren met een gedeelde eerste plaats');
        } catch (LogicException $exception) {
            $this->assertStringContainsString($province->name, $exception->getMessage());
        }

        // De beslisronde staat klaar, terwijl de lijst nog niet openbaar is.
        $round = TieBreakRound::query()->where('province_id', $province->getKey())->sole();
        $this->assertSame(TieBreakStatus::Open, $round->status);
        $this->assertNull(RankingSnapshot::latestForProvince($this->edition->getKey(), $province->getKey()));

        $this->finalizeRoundResult($this->first, SampleRound::TieBreak, 'B01', totalRaw: 78.0);
        $this->finalizeRoundResult($this->second, SampleRound::TieBreak, 'B02', totalRaw: 82.5);

        $this->assertSame(TieBreakStatus::Decided, $round->refresh()->status);
        $this->assertNull(RankingSnapshot::latestForProvince($this->edition->getKey(), $province->getKey()), 'De beslisronde maakt niets openbaar.');

        // Bevriezen: de winnaar van de beslisronde staat bovenaan en gaat naar de finale.
        app(FreezeEdition::class)($this->edition, $this->publisher);

        $frozen = RankingSnapshot::frozenForProvince($this->edition->getKey(), $province->getKey());
        $this->assertSame([$this->second->getKey(), $this->first->getKey()], $frozen->positions()->pluck('entry_id')->all());
        $this->assertNull($frozen->published_at);
        $this->assertSame(FinalistStatus::Invited, Finalist::query()->where('entry_id', $this->second->getKey())->sole()->status);

        // Finale: de uitslag komt in een nieuwe publicatie voor hetzelfde moment.
        $this->finalizeRoundResult($this->second, SampleRound::Final, 'F01', totalRaw: 86.0, total: 8.6);

        $final = PublicationBatch::query()->where('status', BatchStatus::Draft)->sole();
        $this->assertTrue($final->scheduled_at->equalTo($this->edition->main_publication_at));
        $final->forceFill(['status' => BatchStatus::Approved])->save();

        // Vóór het publicatiemoment is er niets te zien.
        $this->artisan('publication:run')->assertSuccessful();
        $this->assertNull(RankingSnapshot::latestForProvince($this->edition->getKey(), $province->getKey()));
        $this->assertNull(RankingSnapshot::latestNational($this->edition->getKey()));
        $this->get(route('finale'))->assertOk()->assertDontSee('8,6');

        // Op het publicatiemoment: beide publicaties, de reveal en de landelijke lijst.
        $this->travelTo($this->edition->main_publication_at->addMinute());
        $this->artisan('publication:run')->assertSuccessful();

        $this->assertSame(EditionStatus::Published, $this->edition->refresh()->status);
        $this->assertSame(EntryStatus::Published, $this->first->refresh()->status);
        $this->assertSame(EntryStatus::Published, $this->second->refresh()->status);

        $public = RankingSnapshot::latestForProvince($this->edition->getKey(), $province->getKey());
        $this->assertSame($frozen->getKey(), $public->getKey(), 'Het publiek ziet de bevroren lijst, geen nieuwe voorlopige.');
        $this->assertSame([$this->second->getKey()], RankingSnapshot::latestNational($this->edition->getKey())->positions()->pluck('entry_id')->all());

        $this->get(route('provincies.show', $province))->assertOk()->assertSee('Definitieve Top')->assertSee('Bakkerij Twee');
        $this->get(route('finale'))->assertOk()->assertSee('Bakkerij Twee')->assertSee('8,6');
    }

    #[Test]
    public function a_batch_in_progress_follows_when_the_publication_day_moves_forward(): void
    {
        $batch = PublicationBatch::query()->create(['edition_id' => $this->edition->getKey(), 'scheduled_at' => $this->edition->main_publication_at->addDays(4), 'status' => BatchStatus::Draft]);

        $open = app(PublicationSchedule::class)->openBatch($this->edition->refresh());

        $this->assertSame($batch->getKey(), $open->getKey());
        $this->assertTrue($open->scheduled_at->equalTo($this->edition->main_publication_at));
    }

    #[Test]
    public function with_one_required_approval_two_people_can_publish_but_never_alone(): void
    {
        $this->edition->forceFill(['settings' => $this->edition->settings->with(['publication_approvals' => 1])])->save();

        $colleague = User::factory()->create();
        $colleague->assignRole(StaffRole::Publisher->value);

        $batch = $this->approvedBatch([$this->first->getKey() => 7.5]);
        $batch->forceFill(['status' => BatchStatus::Draft])->save();

        app(SubmitBatch::class)($batch, $this->publisher);

        try {
            app(ApproveBatch::class)($batch->refresh(), $this->publisher);
            $this->fail('De indiener keurde zijn eigen publicatie goed.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('eigen batch', $exception->getMessage());
        }

        app(ApproveBatch::class)($batch->refresh(), $colleague);

        $this->assertSame(BatchStatus::Approved, $batch->refresh()->status);
        $this->assertSame(1, $batch->requiredApprovals());
    }

    #[Test]
    public function two_administrators_can_publish_together_without_the_publication_role(): void
    {
        $this->edition->forceFill(['settings' => $this->edition->settings->with(['publication_approvals' => 1])])->save();

        [$bennie, $gill] = User::factory()->count(2)->create()->each->assignRole(StaffRole::Admin->value)->all();
        $reviewer = User::factory()->create();
        $reviewer->assignRole(StaffRole::Reviewer->value);

        $batch = $this->approvedBatch([$this->first->getKey() => 7.5]);
        $batch->forceFill(['status' => BatchStatus::Draft])->save();

        app(SubmitBatch::class)($batch, $gill);

        foreach ([[$gill, 'eigen batch'], [$reviewer, 'Alleen de rol Publicatie of een beheerder']] as [$user, $reason]) {
            try {
                app(ApproveBatch::class)($batch->refresh(), $user);
                $this->fail('Goedgekeurd zonder recht.');
            } catch (LogicException $exception) {
                $this->assertStringContainsString($reason, $exception->getMessage());
            }
        }

        app(ApproveBatch::class)($batch->refresh(), $bennie);

        $this->assertSame(BatchStatus::Approved, $batch->refresh()->status);
    }

    #[Test]
    public function only_an_account_that_may_publish_alone_approves_its_own_submission(): void
    {
        $this->edition->forceFill(['settings' => $this->edition->settings->with(['publication_approvals' => 1])])->save();

        $alone = User::factory()->create(['publishes_alone' => true]);
        $alone->assignRole(StaffRole::Admin->value);

        $batch = $this->approvedBatch([$this->first->getKey() => 7.5]);
        $batch->forceFill(['status' => BatchStatus::Draft])->save();

        // Een gewone indiener keurt nooit zelf goed.
        app(SubmitBatch::class)($batch, $this->publisher);

        try {
            app(ApproveBatch::class)($batch->refresh(), $this->publisher);
            $this->fail('De indiener keurde zijn eigen publicatie goed.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('eigen batch', $exception->getMessage());
        }

        // Met "Mag alleen publiceren" kan het wel, en de auditregel zegt dat.
        $batch->forceFill(['status' => BatchStatus::Draft, 'submitted_by' => null])->save();
        app(SubmitBatch::class)($batch->refresh(), $alone);
        app(ApproveBatch::class)($batch->refresh(), $alone);

        $this->assertSame(BatchStatus::Approved, $batch->refresh()->status);
        $this->assertTrue(AuditLog::query()->where('action', 'publication_batch.approved')->latest('id')->firstOrFail()->payload['own_submission']);
    }

    #[Test]
    public function freezing_waits_for_approval_and_for_open_judgings(): void
    {
        $batch = $this->approvedBatch([$this->first->getKey() => 7.5]);
        $batch->forceFill(['status' => BatchStatus::PendingApproval])->save();

        $this->assertFreezeRefused('nog niet goedgekeurd');

        $batch->forceFill(['status' => BatchStatus::Approved])->save();
        $this->second->forceFill(['status' => EntryStatus::Numbered])->save();

        $this->assertFreezeRefused('niet definitief gekeurd');

        $this->second->forceFill(['status' => EntryStatus::Registered])->save();
        app(FreezeEdition::class)($this->edition, $this->publisher);

        $this->assertSame(EditionStatus::Frozen, $this->edition->refresh()->status);
        $this->assertSame([$this->first->getKey()], Finalist::query()->pluck('entry_id')->all());
    }

    private function assertFreezeRefused(string $reason): void
    {
        try {
            app(FreezeEdition::class)($this->edition, $this->publisher);
            $this->fail('De bevriezing had geweigerd moeten worden.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString($reason, $exception->getMessage());
            $this->assertSame(EditionStatus::Closed, $this->edition->refresh()->status);
        }
    }

    private function registered(string $name, string $email, string $kvk): Entry
    {
        $entry = app(RegisterEntry::class)($this->edition, $this->registrationData(['companyName' => $name, 'publicName' => $name, 'email' => $email, 'kvkNumber' => $kvk]));
        $entry->forceFill(['status' => EntryStatus::Registered, 'confirmed_at' => now()])->save();

        return $entry;
    }

    /**
     * Uitslagen die door twee mensen zijn goedgekeurd en op het publicatiemoment wachten.
     *
     * @param  array<int, float>  $totals  entry_id => cijfer
     */
    private function approvedBatch(array $totals): PublicationBatch
    {
        $batch = PublicationBatch::query()->create(['edition_id' => $this->edition->getKey(), 'scheduled_at' => $this->edition->main_publication_at, 'status' => BatchStatus::Approved]);

        foreach ($totals as $entryId => $total) {
            Entry::query()->whereKey($entryId)->update(['status' => EntryStatus::Linked->value, 'linked_at' => now()]);

            $batch->items()->create([
                'entry_id' => $entryId,
                'province_id' => $this->first->province_id,
                'round' => SampleRound::Provincial,
                'visibility' => ItemVisibility::Public,
                'result_snapshot' => ['total' => $total, 'total_raw' => $total * 10, 'card_count' => 1, 'criterion_averages' => ['smaak' => 20.0, 'structuur_luchtigheid' => 16.0, 'versheid' => 8.0, 'vulling_verhouding' => 12.0], 'scoring_model_version' => 1],
            ]);
        }

        return $batch;
    }

    /**
     * Nieuw monster in een beslis- of finaleronde, gekoppeld via de kluis, met definitieve uitslag.
     */
    private function finalizeRoundResult(Entry $entry, SampleRound $round, string $number, float $totalRaw, ?float $total = null): void
    {
        $sample = Sample::factory()->create(['edition_id' => $this->edition->getKey(), 'round' => $round, 'sample_number' => $number, 'status' => SampleStatus::Final]);

        $this->actingAs($this->intake);
        app(VaultService::class)->link($sample->getKey(), $this->edition->getKey(), $entry->ulid, 'test '.$round->value);
        auth()->logout();

        $result = Result::query()->create([
            'sample_id' => $sample->getKey(),
            'scoring_model_version' => 1,
            'card_count' => 1,
            'criterion_averages' => ['smaak' => 20.0, 'structuur_luchtigheid' => 16.0, 'versheid' => 8.0, 'vulling_verhouding' => 12.0],
            'total_raw' => $totalRaw,
            'total' => $total ?? round($totalRaw / 10, 1),
            'flags' => ['missing_cards' => false, 'outliers' => []],
            'status' => ResultStatus::Final,
            'computed_at' => now(),
            'finalized_at' => now(),
        ]);

        event(new ResultFinalized($result));
    }
}
