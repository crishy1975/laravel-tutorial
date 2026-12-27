<?php
// PFAD: database/migrations/2026_12_27_000002_add_zeitpunkte_to_terminanfragen.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['zugesagt_am', 'kalender_am'] as $spalte) {
            if (! Schema::hasColumn('terminanfragen', $spalte)) {
                Schema::table('terminanfragen', fn (Blueprint $table) => $table->dateTime($spalte)->nullable());
            }
        }

        // Schon zugesagte Termine: Zeitpunkt aus der letzten Änderung übernehmen
        DB::table('terminanfragen')
            ->whereNotNull('termin_datum')->whereNotNull('vorschlag_am')
            ->whereNull('vorschlag_datum')->whereNull('zugesagt_am')
            ->update(['zugesagt_am' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('terminanfragen', function (Blueprint $table) {
            $table->dropColumn(['zugesagt_am', 'kalender_am']);
        });
    }
};
