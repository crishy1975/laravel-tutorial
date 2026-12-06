<?php
// database/migrations/2026_12_06_000002_create_amt_fehlende_table.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Liste "fehlende Messungen" vom Amt (XLS), pro Jahr.
 * Ein neuer Import ersetzt die Liste des jeweiligen Jahres komplett.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('amt_fehlende', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('jahr');
            $table->string('anlagencode', 16);          // normalisiert: ohne führende Nullen
            $table->string('bezugssubjekt')->nullable();
            $table->string('adresse')->nullable();
            $table->string('hersteller', 100)->nullable();
            $table->string('brennstoff', 100)->nullable();
            $table->string('baujahr', 10)->nullable();
            $table->string('leistung', 20)->nullable();
            $table->date('letzte_messung_amt')->nullable(); // "Letzte Messung" laut Amt
            $table->date('listen_stand')->nullable();       // Erstellungsdatum der Amt-Liste
            $table->string('datei')->nullable();            // Original-Dateiname
            $table->timestamps();

            $table->unique(['jahr', 'anlagencode']);
            $table->index('anlagencode');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('amt_fehlende');
    }
};
