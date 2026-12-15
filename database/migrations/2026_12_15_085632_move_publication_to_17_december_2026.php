<?php

use App\Domain\Edition\Enums\EditionStatus;
use App\Domain\Edition\Models\Edition;
use App\Support\DutchTime;
use Illuminate\Database\Migrations\Migration;

/**
 * Verzoek Bennie (dec 2026) voor editie 2026: de inschrijving dicht (gevraagd voor vrijdag 11 december)
 * en de uitslag op donderdag 17 december 12:00 in plaats van maandag 21 december: de provinciale Top
 * 10's, de provinciewinnaars en de landelijke Top 5 tegelijk. De finale en de beslisrondes vinden
 * daarvoor plaats. De finaledatum is nog niet bekend en staat daarom leeg. Alles is aan te passen bij
 * Instellingen > Editie.
 */
return new class extends Migration
{
    public function up(): void
    {
        $edition = Edition::query()->where('year', 2026)->first();

        if ($edition === null || in_array($edition->status, [EditionStatus::Frozen, EditionStatus::Published, EditionStatus::Archived], true)) {
            return;
        }

        $publication = DutchTime::toUtc('2026-12-17 12:00');

        $edition->forceFill([
            'status' => EditionStatus::Closed,
            'registration_closes_at' => $edition->registration_closes_at ?? now(),
            'freeze_at' => DutchTime::toUtc('2026-12-16 12:00'),
            'main_publication_at' => $publication,
            'final_test_day' => null,
            'national_result_at' => $publication,
            'settings' => $edition->settings->with(['national_list_length' => 5]),
        ])->save();

        foreach ($edition->provinces()->pluck('provinces.id') as $provinceId) {
            $edition->provinces()->updateExistingPivot($provinceId, ['reveal_at' => $publication]);
        }
    }

    public function down(): void
    {
        // Gegevensmigratie; terugdraaien gaat via de backoffice.
    }
};
