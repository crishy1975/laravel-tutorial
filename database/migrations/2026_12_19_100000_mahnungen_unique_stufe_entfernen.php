<?php
// Pfad: database/migrations/2026_12_19_100000_mahnungen_unique_stufe_entfernen.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Stufe 3 wird jetzt wiederholt → dieselbe Stufe darf pro Rechnung mehrfach vorkommen.
 * Entfernt einen evtl. vorhandenen UNIQUE-Index auf (rechnung_id, mahnstufe).
 * Macht nichts, wenn es keinen solchen Index gibt (sicher mehrfach ausführbar).
 */
return new class extends Migration
{
    public function up(): void
    {
        $indexe = collect(DB::select('SHOW INDEX FROM mahnungen'))
            ->groupBy('Key_name')
            ->filter(function ($spalten, $name) {
                if ($name === 'PRIMARY' || (int) $spalten->first()->Non_unique !== 0) {
                    return false; // nur UNIQUE-Indexe
                }
                $cols = $spalten->sortBy('Seq_in_index')->pluck('Column_name')->all();
                return in_array('rechnung_id', $cols) && in_array('mahnstufe', $cols);
            });

        if ($indexe->isEmpty()) {
            return;
        }

        // Normaler Index auf rechnung_id, damit der Foreign Key weiter einen Index hat
        $hatNormalenIndex = collect(DB::select("SHOW INDEX FROM mahnungen WHERE Column_name = 'rechnung_id' AND Seq_in_index = 1"))
            ->contains(fn($i) => !$indexe->has($i->Key_name));
        if (!$hatNormalenIndex) {
            DB::statement('ALTER TABLE mahnungen ADD INDEX mahnungen_rechnung_id_idx (rechnung_id)');
        }

        foreach ($indexe->keys() as $name) {
            DB::statement("ALTER TABLE mahnungen DROP INDEX `{$name}`");
            Log::info("Migration: UNIQUE-Index {$name} auf mahnungen entfernt (Stufe-3-Wiederholung)");
        }
    }

    public function down(): void
    {
        // Bewusst nichts: Wiederholte Stufe-3-Mahnungen würden einen UNIQUE-Index verletzen.
    }
};
