<?php

use App\Domain\Edition\Models\Edition;
use Illuminate\Database\Migrations\Migration;

/**
 * Verzoek Bennie voor editie 2026: op het certificaat van deelname staat boven "Namens de jury" niet
 * zijn eigen naam maar "De Gouden Bol". Aan te passen bij Instellingen > Editie.
 */
return new class extends Migration
{
    public function up(): void
    {
        $edition = Edition::query()->where('year', 2026)->first();

        if ($edition === null) {
            return;
        }

        $edition->forceFill(['settings' => $edition->settings->with(['certificate_signatory' => 'De Gouden Bol'])])->save();
    }

    public function down(): void
    {
        // Gegevensmigratie; terugdraaien gaat via de backoffice.
    }
};
