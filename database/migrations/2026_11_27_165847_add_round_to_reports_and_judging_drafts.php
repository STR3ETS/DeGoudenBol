<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Een bakker met de extra naturel-test krijgt een tweede keuring en een tweede rapport. Rapport en
     * concept horen daarom bij een inschrijving én een ronde ("provincial" of "plain"), niet meer alleen
     * bij de inschrijving. Het naturel-rapport bewaart zijn uitslag zelf: het telt niet mee voor de
     * ranglijst en heeft dus geen publicatie-item.
     */
    public function up(): void
    {
        Schema::table('confidential_reports', function (Blueprint $table): void {
            $table->string('round', 16)->default('provincial')->after('entry_id');
            $table->json('result_snapshot')->nullable()->after('criterion_remarks');
            $table->unique(['entry_id', 'round']);
        });

        Schema::table('confidential_reports', function (Blueprint $table): void {
            $table->dropUnique(['entry_id']);
        });

        Schema::table('judging_drafts', function (Blueprint $table): void {
            $table->string('round', 16)->default('provincial')->after('entry_id');
            $table->unique(['entry_id', 'round']);
        });

        Schema::table('judging_drafts', function (Blueprint $table): void {
            $table->dropUnique(['entry_id']);
        });
    }

    public function down(): void
    {
        Schema::table('judging_drafts', function (Blueprint $table): void {
            $table->unique('entry_id');
        });

        Schema::table('judging_drafts', function (Blueprint $table): void {
            $table->dropUnique(['entry_id', 'round']);
            $table->dropColumn('round');
        });

        Schema::table('confidential_reports', function (Blueprint $table): void {
            $table->unique('entry_id');
        });

        Schema::table('confidential_reports', function (Blueprint $table): void {
            $table->dropUnique(['entry_id', 'round']);
            $table->dropColumn(['round', 'result_snapshot']);
        });
    }
};
