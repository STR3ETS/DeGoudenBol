<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Concept van de keuring op het scherm Keuring: wat de organisatie al heeft ingetypt maar nog niet
        // definitief heeft gemaakt. Per inschrijving, zonder testnummer; de koppeling blijft in de kluis.
        Schema::create('judging_drafts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('entry_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('cards');
            $table->date('tested_on')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('judging_drafts');
    }
};
