<?php
// PFAD: database/migrations/2026_12_29_000001_add_quelle_to_terminanfragen.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'quelle'   => 20,    // leer = Homepage, telefon = Anruf, termin = selbst eingetragen
            'ergaenzt' => 100,   // beim Verknüpfen vom Gebäude übernommene Felder, z.B. "telefon,strasse"
        ] as $spalte => $laenge) {
            if (! Schema::hasColumn('terminanfragen', $spalte)) {
                Schema::table('terminanfragen', fn (Blueprint $table) => $table->string($spalte, $laenge)->nullable());
            }
        }
    }

    public function down(): void
    {
        Schema::table('terminanfragen', function (Blueprint $table) {
            $table->dropColumn(['quelle', 'ergaenzt']);
        });
    }
};
