<?php
// database/migrations/2026_12_21_000002_fix_messungen_brennstoff_oel.php

use App\Models\Messung;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Repariert Brennstoff und Ölderivate (Altlast aus dem Import vom 19.03.2026):
 *
 *  1. cMIS_COMBUSTIBILE = NULL/leer → aus Nummer/Text ermitteln
 *     (sonst exportiert der Amt-Export Brennstoff 0 → Messung kommt beim Land nicht an)
 *  2. cMIS_COMBUSTIBILE_N / _P einheitlich zur ID (z.B. Holz 5 → 7, Pellets 4 → 7)
 *  3. Ölderivate: leer → nein; bei Gas/Flüssiggas/Pellets/Holz immer nein ('1')
 *     Heizöl mit "ja" wird NICHT geändert, nur zur Prüfung aufgelistet.
 *
 * Geänderte Messungen werden als "nicht exportiert" markiert → gehen beim
 * nächsten Amt-Export (erneut) mit.
 */
return new class extends Migration
{
    public function up(): void
    {
        $zaehler = ['brennstoff' => 0, 'nummer_text' => 0, 'oel' => 0, 'geaendert' => 0];
        $unklar = [];
        $oelPruefen = [];
        $details = [];

        DB::table('messungen')
            ->select('id', 'cIM_CODICE', 'cMIS_DATA2', 'cMIS_COMBUSTIBILE', 'cMIS_COMBUSTIBILE_N',
                     'cMIS_COMBUSTIBILE_P', 'cMIS_TRACCE_OLEO')
            ->orderBy('id')
            ->chunk(1000, function ($messungen) use (&$zaehler, &$unklar, &$oelPruefen, &$details) {
                foreach ($messungen as $m) {
                    $fuel = Messung::ermittleBrennstoffId($m->cMIS_COMBUSTIBILE, $m->cMIS_COMBUSTIBILE_N, $m->cMIS_COMBUSTIBILE_P);
                    if (!$fuel) {
                        $unklar[] = "ID {$m->id} (Kodex {$m->cIM_CODICE}, {$m->cMIS_DATA2}): "
                            . "ID='{$m->cMIS_COMBUSTIBILE}', Nr='{$m->cMIS_COMBUSTIBILE_N}', Text='{$m->cMIS_COMBUSTIBILE_P}'";
                        continue;
                    }

                    $update = [];
                    $was = [];

                    // 1) Brennstoff-ID
                    if ((string) $m->cMIS_COMBUSTIBILE !== $fuel) {
                        $update['cMIS_COMBUSTIBILE'] = $fuel;
                        $was[] = "Brennstoff '" . ($m->cMIS_COMBUSTIBILE ?? 'NULL') . "' → {$fuel}";
                        $zaehler['brennstoff']++;
                    }

                    // 2) Nummer + Text einheitlich
                    $nr = (string) Messung::BRENNSTOFFE[$fuel]['nr'];
                    $text = Messung::BRENNSTOFFE[$fuel]['text'];
                    if ((string) $m->cMIS_COMBUSTIBILE_N !== $nr || (string) $m->cMIS_COMBUSTIBILE_P !== $text) {
                        $update['cMIS_COMBUSTIBILE_N'] = $nr;
                        $update['cMIS_COMBUSTIBILE_P'] = $text;
                        if ((string) $m->cMIS_COMBUSTIBILE_N !== $nr) {
                            $was[] = "Nr {$m->cMIS_COMBUSTIBILE_N} → {$nr}";
                        }
                        $zaehler['nummer_text']++;
                    }

                    // 3) Ölderivate ('0' = ja, '1' = nein)
                    $oel = trim((string) $m->cMIS_TRACCE_OLEO);
                    $istOel = in_array($fuel, Messung::OEL_BRENNSTOFFE, true);
                    if ($oel !== '0' && $oel !== '1') {
                        $update['cMIS_TRACCE_OLEO'] = '1';
                        $was[] = "Öl leer → nein";
                        $zaehler['oel']++;
                    } elseif ($oel === '0' && !$istOel) {
                        $update['cMIS_TRACCE_OLEO'] = '1';
                        $was[] = "Öl ja → nein";
                        $zaehler['oel']++;
                    } elseif ($oel === '0' && $istOel) {
                        $oelPruefen[] = "ID {$m->id} (Kodex {$m->cIM_CODICE}, {$m->cMIS_DATA2})";
                    }

                    if (!empty($update)) {
                        // Nur echte Inhaltsänderungen lösen erneuten Export aus
                        // (reine Nr./Text-Angleichung ändert die Exportzeile nicht)
                        $exportRelevant = isset($update['cMIS_COMBUSTIBILE']) || isset($update['cMIS_TRACCE_OLEO']);
                        if ($exportRelevant) {
                            $update['exported_at'] = null;
                            $update['exported_to_email'] = null;
                            $update['exported_kontrolleur_id'] = null;
                        }
                        DB::table('messungen')->where('id', $m->id)->update($update);
                        $zaehler['geaendert']++;
                        $details[] = "ID {$m->id} (Kodex {$m->cIM_CODICE}, {$m->cMIS_DATA2}): " . implode(', ', $was);
                    }
                }
            });

        $this->info('Brennstoff/Ölderivate repariert:');
        $this->info("  Messungen geaendert:          {$zaehler['geaendert']}");
        $this->info("  Brennstoff ergaenzt/korrig.:  {$zaehler['brennstoff']}");
        $this->info("  Nummer/Text angeglichen:      {$zaehler['nummer_text']}");
        $this->info("  Oelderivate auf 'nein':       {$zaehler['oel']}");
        $this->info('  (Brennstoff- und Oel-Aenderungen sind wieder "nicht exportiert")');
        $this->info('  Einzelliste im Log: storage/logs/laravel.log');

        Log::info('Migration Brennstoff/Oel', ['zaehler' => $zaehler, 'details' => $details]);

        if (!empty($oelPruefen)) {
            $this->info('');
            $this->info('HEIZOEL mit Oelderivate = JA (nicht geaendert, bitte pruefen):');
            foreach ($oelPruefen as $z) {
                $this->info('  - ' . $z);
            }
        }

        if (!empty($unklar)) {
            $this->info('');
            $this->info('Brennstoff NICHT ermittelbar (bitte von Hand setzen):');
            foreach ($unklar as $z) {
                $this->info('  - ' . $z);
            }
            Log::warning('Migration Brennstoff/Oel: unklar', ['unklar' => $unklar]);
        }
    }

    public function down(): void
    {
        // Nicht umkehrbar.
    }

    private function info(string $text): void
    {
        if (app()->runningInConsole()) {
            fwrite(STDOUT, str_replace('→', '->', $text) . PHP_EOL);
        }
    }
};
