<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('confidential_reports', function (Blueprint $table): void {
            // Korte opmerking per onderdeel op het rapport (optioneel), per criteriumcode.
            $table->json('criterion_remarks')->nullable()->after('opportunities');
        });
    }

    public function down(): void
    {
        Schema::table('confidential_reports', function (Blueprint $table): void {
            $table->dropColumn('criterion_remarks');
        });
    }
};
