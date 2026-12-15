<?php

use App\Domain\Edition\Models\Edition;
use App\Domain\Ranking\Enums\BatchStatus;
use App\Domain\Ranking\Models\PublicationBatch;
use Illuminate\Database\Migrations\Migration;

/**
 * Na het vervroegen van de publicatie naar 17 december 2026: publicaties die al klaarstonden voor het
 * oude moment (21 december), schuiven mee. Op 15 december stond er één in opbouw, ontstaan toen die
 * ochtend de eerste twee keuringen definitief werden.
 */
return new class extends Migration
{
    public function up(): void
    {
        $edition = Edition::query()->where('year', 2026)->first();

        if ($edition?->main_publication_at === null) {
            return;
        }

        PublicationBatch::query()
            ->where('edition_id', $edition->getKey())
            ->whereIn('status', [BatchStatus::Draft, BatchStatus::PendingApproval, BatchStatus::Approved])
            ->where('scheduled_at', '>', $edition->main_publication_at)
            ->update(['scheduled_at' => $edition->main_publication_at]);
    }

    public function down(): void
    {
        // Gegevensmigratie; terugdraaien gaat via de backoffice.
    }
};
