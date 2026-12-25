<?php
// PFAD: database/migrations/2026_12_25_000001_create_terminanfragen_table.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('terminanfragen', function (Blueprint $table) {
            $table->id();
            $table->string('art', 20);                    // reinigung | pellet | anderes
            $table->string('name', 100);
            $table->string('telefon', 40);
            $table->string('strasse', 120);
            $table->string('ort', 80);
            $table->string('email', 150)->nullable();
            $table->string('rueckruf', 20)->default('egal'); // egal | vormittag | nachmittag
            $table->string('modell', 100)->nullable();
            $table->string('seriennummer', 60)->nullable();
            $table->boolean('typenschild_unbekannt')->default(false);
            $table->string('foto')->nullable();           // Pfad im Storage (nicht öffentlich)
            $table->text('nachricht')->nullable();
            $table->boolean('dringend')->default(false);
            $table->string('sprache', 2)->default('de');  // de | it
            // Zuordnung in uschiWeb (wird erst nach Bestätigung gesetzt)
            $table->unsignedBigInteger('gebaeude_id')->nullable()->index();
            $table->unsignedBigInteger('dokument_id')->nullable(); // Foto in gebaeude_dokumente
            $table->unsignedBigInteger('log_id')->nullable();      // Eintrag in gebaeude_logs
            $table->timestamp('erledigt_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('terminanfragen');
    }
};
