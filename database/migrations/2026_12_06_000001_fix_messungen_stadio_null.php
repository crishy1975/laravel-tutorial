<?php
// database/migrations/2026_12_06_000001_fix_messungen_stadio_null.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Stadio 0 (oder leer) wird vom Land nicht gelesen.
 * Alle betroffenen Messungen werden auf Stadio 1 gesetzt und
 * als "nicht exportiert" markiert, damit sie erneut ans Amt gehen.
 */
return new class extends Migration
{
    public function up(): void
    {
        $betroffen = DB::table('messungen')
            ->where(function ($q) {
                $q->whereNull('cMIS_STADIO')
                  ->orWhereRaw("TRIM(cMIS_STADIO) REGEXP '^0*$'");
            })
            ->get(['id', 'cIM_CODICE', 'cMIS_DATA', 'cMIS_TIPO', 'cMIS_ORA']);

        if ($betroffen->isEmpty()) {
            $this->info('Keine Messungen mit Stadio 0 gefunden.');
            return;
        }

        // Konflikte: am selben Tag gibt es für Kodex + Typ bereits Stadio 1
        $konflikte = [];
        foreach ($betroffen as $m) {
            $hatStadio1 = DB::table('messungen')
                ->where('id', '!=', $m->id)
                ->where('cIM_CODICE', $m->cIM_CODICE)
                ->where('cMIS_DATA', $m->cMIS_DATA)
                ->where('cMIS_TIPO', $m->cMIS_TIPO)
                ->where('cMIS_STADIO', '1')
                ->exists();
            if ($hatStadio1) {
                $konflikte[] = "ID {$m->id} (Kodex {$m->cIM_CODICE}, Datum {$m->cMIS_DATA}, {$m->cMIS_ORA})";
            }
        }

        DB::table('messungen')
            ->whereIn('id', $betroffen->pluck('id'))
            ->update([
                'cMIS_STADIO'             => '1',
                'exported_at'             => null,
                'exported_to_email'       => null,
                'exported_kontrolleur_id' => null,
            ]);

        $this->info(sprintf('%d Messungen von Stadio 0 auf Stadio 1 gesetzt (Export zurückgesetzt).', $betroffen->count()));
        Log::info('Migration Stadio 0 → 1', ['anzahl' => $betroffen->count(), 'ids' => $betroffen->pluck('id')->all()]);

        if (!empty($konflikte)) {
            $this->info('ACHTUNG – am selben Tag existiert bereits eine Messung mit Stadio 1 (bitte prüfen):');
            foreach ($konflikte as $k) {
                $this->info('  - ' . $k);
            }
            Log::warning('Migration Stadio 0 → 1: mögliche Doppelungen', ['konflikte' => $konflikte]);
        }
    }

    public function down(): void
    {
        // Nicht umkehrbar: ursprüngliche Stadio-0-Werte sind fachlich ungültig.
    }

    private function info(string $text): void
    {
        if (app()->runningInConsole()) {
            fwrite(STDOUT, $text . PHP_EOL);
        }
    }
};
