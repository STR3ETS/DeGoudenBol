<?php

use App\Domain\Edition\Models\Edition;
use Illuminate\Database\Migrations\Migration;

/**
 * Editie 2026 (dec 2026): alleen Bennie en Gill werken in het systeem. Een publicatie heeft daarom één
 * goedkeuring nodig naast de indiener: de een dient in, de ander keurt goed. De indiener keurt nooit
 * zelf. Aan te passen bij Instellingen > Editie.
 */
return new class extends Migration
{
    public function up(): void
    {
        $edition = Edition::query()->where('year', 2026)->first();

        if ($edition === null) {
            return;
        }

        $edition->forceFill(['settings' => $edition->settings->with(['publication_approvals' => 1])])->save();
    }

    public function down(): void
    {
        // Gegevensmigratie; terugdraaien gaat via de backoffice.
    }
};
