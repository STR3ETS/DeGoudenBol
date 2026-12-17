<?php

use App\Domain\Edition\Models\Edition;
use App\Domain\Vouchers\Enums\CampaignStatus;
use App\Domain\Vouchers\Models\VoucherCampaign;
use Illuminate\Database\Migrations\Migration;

/**
 * Editie 2026 (Bennie, 17 dec 2026): "€45 graag veranderen naar €25 en 30 december". De cadeaubonnen
 * van de Top 10-actie zijn € 25 waard en te verzilveren tot en met woensdag 30 december. Acties die nog
 * niet gestart zijn, gaan mee. Aan te passen bij Instellingen > Editie.
 */
return new class extends Migration
{
    public function up(): void
    {
        $edition = Edition::query()->where('year', 2026)->first();

        if ($edition === null) {
            return;
        }

        $edition->forceFill([
            'settings' => $edition->settings->with(['voucher_value_cents' => 2500]),
            'last_redeem_day' => '2026-12-30',
        ])->save();

        VoucherCampaign::query()
            ->where('edition_id', $edition->getKey())
            ->where('status', CampaignStatus::Draft)
            ->update(['voucher_value_cents' => 2500, 'last_redeem_day' => '2026-12-30']);
    }

    public function down(): void
    {
        // Gegevensmigratie; terugdraaien gaat via de backoffice.
    }
};
