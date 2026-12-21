<?php
// database/migrations/2026_12_21_000001_fix_messungen_datum_format.php

use App\Models\Messung;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Repariert Messungen mit unvollständigem Datum, z.B.
 *   cMIS_DATA = "120226" statt "12022026", cMIS_DATA2 = "12.02.26" statt "12.02.2026".
 * Solche Messungen fallen aus dem Jahresfilter (RIGHT(cMIS_DATA,4)), werden nie
 * exportiert und die Detailseite stürzt ab.
 *
 * Reparierte Messungen werden als "nicht exportiert" markiert → gehen beim
 * nächsten Amt-Export mit.
 */
return new class extends Migration
{
    public function up(): void
    {
        $kaputt = DB::table('messungen')
            ->where(function ($q) {
                $q->whereNull('cMIS_DATA')
                  ->orWhereRaw("cMIS_DATA NOT REGEXP '^[0-9]{8}$'")
                  ->orWhereNull('cMIS_DATA2')
                  ->orWhereRaw("cMIS_DATA2 NOT REGEXP '^[0-9]{2}\\\\.[0-9]{2}\\\\.[0-9]{4}$'")
                  // 8 Ziffern, aber kein gültiges Datum
                  ->orWhereRaw("STR_TO_DATE(cMIS_DATA, '%d%m%Y') IS NULL");
            })
            ->get(['id', 'cIM_CODICE', 'cMIS_DATA', 'cMIS_DATA2']);

        if ($kaputt->isEmpty()) {
            $this->info('Alle Messungen haben ein vollständiges Datum.');
            return;
        }

        $repariert = [];
        $unlesbar = [];

        foreach ($kaputt as $m) {
            $neu = Messung::normalisiereDatum($m->cMIS_DATA2, $m->cMIS_DATA);
            if (!$neu) {
                $unlesbar[] = "ID {$m->id} (Kodex {$m->cIM_CODICE}): cMIS_DATA='{$m->cMIS_DATA}', cMIS_DATA2='{$m->cMIS_DATA2}'";
                continue;
            }
            [$dmy, $formatiert] = $neu;

            DB::table('messungen')->where('id', $m->id)->update([
                'cMIS_DATA'               => $dmy,
                'cMIS_DATA2'              => $formatiert,
                'exported_at'             => null,
                'exported_to_email'       => null,
                'exported_kontrolleur_id' => null,
            ]);
            $repariert[] = "ID {$m->id} (Kodex {$m->cIM_CODICE}): '{$m->cMIS_DATA2}' → {$formatiert}";
        }

        $this->info(sprintf('%d Messungen mit unvollständigem Datum repariert (Export zurückgesetzt):', count($repariert)));
        foreach ($repariert as $r) {
            $this->info('  - ' . $r);
        }
        Log::info('Migration Datum-Format repariert', ['repariert' => $repariert]);

        if (!empty($unlesbar)) {
            $this->info('NICHT automatisch lesbar (bitte von Hand korrigieren):');
            foreach ($unlesbar as $u) {
                $this->info('  - ' . $u);
            }
            Log::warning('Migration Datum-Format: unlesbare Daten', ['unlesbar' => $unlesbar]);
        }
    }

    public function down(): void
    {
        // Nicht umkehrbar.
    }

    private function info(string $text): void
    {
        if (app()->runningInConsole()) {
            // Nur ASCII-sichere Ausgabe für die Windows-Konsole
            fwrite(STDOUT, str_replace(['→', 'ä', 'ö', 'ü'], ['->', 'ae', 'oe', 'ue'], $text) . PHP_EOL);
        }
    }
};
