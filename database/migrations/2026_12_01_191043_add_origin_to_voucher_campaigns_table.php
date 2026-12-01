<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('voucher_campaigns', function (Blueprint $table): void {
            // Waarom een ondernemer een actie heeft: zijn plek in de Top 10, of omdat hij zich ervoor
            // aanmeldde. Mails en pagina's noemen de Top 10 alleen in het eerste geval.
            $table->string('origin', 16)->default('top10')->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('voucher_campaigns', function (Blueprint $table): void {
            $table->dropColumn('origin');
        });
    }
};
