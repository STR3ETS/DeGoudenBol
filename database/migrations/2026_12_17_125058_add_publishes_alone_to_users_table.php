<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Eazyonline, 17 dec 2026: een medewerker kan zijn eigen publicatie, correctiedossier en scorecorrectie
 * zelf goedkeuren, zonder tweede persoon. Staat standaard uit; aan te zetten bij Platform > Medewerkers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('publishes_alone')->default(false)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('publishes_alone');
        });
    }
};
