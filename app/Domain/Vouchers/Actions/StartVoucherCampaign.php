<?php

namespace App\Domain\Vouchers\Actions;

use App\Domain\Edition\Enums\TermsType;
use App\Domain\Edition\Models\TermsVersion;
use App\Domain\Participants\Enums\EntryStatus;
use App\Domain\Participants\Models\Entry;
use App\Domain\Platform\Services\AuditLogger;
use App\Domain\Vouchers\Enums\CampaignOrigin;
use App\Domain\Vouchers\Enums\CampaignStatus;
use App\Domain\Vouchers\Exceptions\VoucherException;
use App\Domain\Vouchers\Models\VoucherCampaign;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * De organisatie start een cadeaubonnenactie voor één deelnemer die zelf mee wil doen ("like, deel en
 * win"), los van de Top 10 (verzoek Gill 1 dec 2026). De actie werkt verder precies als die van een
 * Top 10-ondernemer: winnaars invoeren in het portaal, claimlink, bon met QR-code, scannen.
 *
 * De actie zegt niets over de uitslag: mails en pagina's noemen de Top 10 niet.
 */
final class StartVoucherCampaign
{
    public function __construct(
        private readonly TickCampaigns $tick,
        private readonly AuditLogger $audit,
    ) {}

    public function __invoke(
        Entry $entry,
        int $winnerCount,
        int $voucherValueCents,
        CarbonInterface $startsAt,
        CarbonInterface $winnersDeadlineAt,
        CarbonInterface $lastRedeemDay,
        ?User $by = null,
    ): VoucherCampaign {
        if (! $entry->status->occupiesPlace() || $entry->status === EntryStatus::PendingPayment) {
            throw new VoucherException('Deze bakker doet niet (meer) mee of heeft nog niet betaald.');
        }

        if ($winnerCount < 1 || $voucherValueCents < 1) {
            throw new VoucherException('Vul een aantal bonnen en een waarde per bon in.');
        }

        if (! $winnersDeadlineAt->greaterThan($startsAt) || $winnersDeadlineAt->isPast()) {
            throw new VoucherException('De datum "winnaars invoeren tot" moet na de start en in de toekomst liggen.');
        }

        if ($lastRedeemDay->endOfDay()->lessThan($winnersDeadlineAt)) {
            throw new VoucherException('De laatste verzilverdag mag niet vóór de datum "winnaars invoeren tot" liggen.');
        }

        if (VoucherCampaign::query()->where('edition_id', $entry->edition_id)->where('company_id', $entry->company_id)->exists()) {
            throw new VoucherException('Deze bakker heeft al een cadeaubonnenactie.');
        }

        $campaign = DB::transaction(function () use ($entry, $winnerCount, $voucherValueCents, $startsAt, $winnersDeadlineAt, $lastRedeemDay, $by): VoucherCampaign {
            $campaign = VoucherCampaign::query()->create([
                'edition_id' => $entry->edition_id,
                'company_id' => $entry->company_id,
                'entry_id' => $entry->getKey(),
                'province_id' => $entry->province_id,
                'terms_version_id' => TermsVersion::latestPublished(TermsType::VoucherCampaign)?->getKey(),
                'starts_at' => $startsAt,
                'winners_deadline_at' => $winnersDeadlineAt,
                'last_redeem_day' => $lastRedeemDay->toDateString(),
                'winner_count' => $winnerCount,
                'voucher_value_cents' => $voucherValueCents,
                'status' => CampaignStatus::Draft,
                'origin' => CampaignOrigin::OptIn,
            ]);

            $this->audit->record('voucher_campaign.started_manually', $campaign, [
                'entry' => $entry->ulid,
                'winner_count' => $winnerCount,
                'voucher_value_cents' => $voucherValueCents,
            ], $by);

            return $campaign;
        });

        // Start de actie nu? Dan meteen openen en de bakker mailen, in plaats van te wachten op het uurlijkse tijdpad.
        if (! $campaign->starts_at->isFuture()) {
            $this->tick->open($campaign);
        }

        return $campaign->refresh();
    }
}
