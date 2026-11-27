<?php

use App\Domain\Edition\Models\Edition;
use Illuminate\Database\Migrations\Migration;

/**
 * Verzoek Gill 27 nov 2026 voor editie 2026: de keuring moet eenvoudiger. Monsters staan na ontvangst
 * vanzelf klaar voor de jury en een door de organisatie ingevoerde kaart telt na één invoer.
 * Het minimum aantal kaarten per monster blijft ongemoeid: dat staat in het testreglement en is een
 * besluit van de organisatie. Alles is aan te passen in de backoffice.
 */
return new class extends Migration
{
    public function up(): void
    {
        $edition = Edition::query()->where('year', 2026)->first();

        if ($edition === null) {
            return;
        }

        $edition->forceFill(['settings' => $edition->settings->with([
            'auto_queue_samples' => true,
            'paper_double_entry' => false,
        ])])->save();
    }

    public function down(): void
    {
        // Gegevensmigratie; terugdraaien gaat via de backoffice.
    }
};
