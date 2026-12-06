<?php
// app/Services/AmtFehlendeService.php

namespace App\Services;

use App\Models\AmtFehlend;
use App\Models\Impianto;
use App\Models\Messung;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Liest die Amt-Liste "fehlende Messungen" (XLS/XLSX/CSV) und gleicht sie
 * mit Anlagen (impianti) und Messungen ab.
 */
class AmtFehlendeService
{
    /**
     * Spalten der Amt-Datei → interne Felder.
     * Erkennung über die Kopfzeile (Groß-/Kleinschreibung egal), Reihenfolge beliebig.
     */
    private const SPALTEN = [
        'anlagencode'        => ['anlagencode', 'codice impianto', 'kodex'],
        'bezugssubjekt'      => ['bezugssubjekt', 'soggetto di riferimento', 'betreiber'],
        'adresse'            => ['adresse', 'indirizzo'],
        'hersteller'         => ['hersteller', 'costruttore'],
        'brennstoff'         => ['brennstoff', 'combustibile'],
        'baujahr'            => ['baujahr', 'anno di costruzione'],
        'leistung'           => ['nom.-leistung', 'nennleistung', 'leistung', 'potenza nominale'],
        'letzte_messung_amt' => ['letzte messung', 'ultima misura', 'ultima misurazione'],
    ];

    /**
     * Datei einlesen.
     *
     * @return array{rows: array, stand: ?string, jahr: ?int, fehler: array}
     */
    public function parse(string $pfad, string $originalName = ''): array
    {
        $fehler = [];

        $spreadsheet = IOFactory::load($pfad);
        $sheet = $spreadsheet->getSheet(0);
        $daten = $sheet->toArray(null, true, false, false);

        // Stand der Liste: Erstell-/Änderungsdatum aus den Datei-Eigenschaften
        $stand = null;
        $props = $spreadsheet->getProperties();
        $ts = $props->getModified() ?: $props->getCreated();
        if ($ts) {
            $stand = Carbon::createFromTimestamp($ts, 'Europe/Rome')->format('Y-m-d');
        }

        // Jahr aus dem Dateinamen ("…_2026.xls")
        $jahr = null;
        if (preg_match('/(20\d{2})/', $originalName, $m)) {
            $jahr = (int) $m[1];
        }

        if (count($daten) < 2) {
            return ['rows' => [], 'stand' => $stand, 'jahr' => $jahr, 'fehler' => ['Die Datei enthält keine Daten.']];
        }

        // Kopfzeile auswerten
        $kopf = array_map(fn($v) => mb_strtolower(trim((string) $v)), $daten[0]);
        $index = [];
        foreach (self::SPALTEN as $feld => $namen) {
            foreach ($kopf as $i => $titel) {
                if (in_array($titel, $namen, true)) {
                    $index[$feld] = $i;
                    break;
                }
            }
        }

        if (!isset($index['anlagencode'])) {
            return ['rows' => [], 'stand' => $stand, 'jahr' => $jahr, 'fehler' => [
                'Spalte "Anlagencode" nicht gefunden. Gefundene Spalten: ' . implode(', ', $daten[0]),
            ]];
        }

        $rows = [];
        $gesehen = [];
        foreach (array_slice($daten, 1) as $nr => $zeile) {
            $roh = trim((string) ($zeile[$index['anlagencode']] ?? ''));
            if ($roh === '') {
                continue; // Leerzeile
            }
            // Excel liefert Zahlen manchmal als "33263.0"
            if (preg_match('/^\d+\.0+$/', $roh)) {
                $roh = (string) (int) $roh;
            }
            $code = AmtFehlend::normalisiereCode($roh);

            if (isset($gesehen[$code])) {
                $fehler[] = 'Zeile ' . ($nr + 2) . ": Anlagencode {$roh} doppelt – ignoriert.";
                continue;
            }
            $gesehen[$code] = true;

            $wert = fn(string $feld) => isset($index[$feld]) ? trim((string) ($zeile[$index[$feld]] ?? '')) : null;

            $rows[] = [
                'zeile'              => $nr + 2,
                'anlagencode'        => $code,
                'bezugssubjekt'      => $wert('bezugssubjekt'),
                'adresse'            => $wert('adresse'),
                'hersteller'         => $wert('hersteller'),
                'brennstoff'         => $wert('brennstoff'),
                'baujahr'            => $wert('baujahr'),
                'leistung'           => $wert('leistung'),
                'letzte_messung_amt' => $this->parseDatum(isset($index['letzte_messung_amt']) ? ($zeile[$index['letzte_messung_amt']] ?? null) : null),
            ];
        }

        return ['rows' => $rows, 'stand' => $stand, 'jahr' => $jahr, 'fehler' => $fehler];
    }

    /**
     * Zeilen mit eigenen Daten abgleichen (für die Vorschau).
     * Ergänzt pro Zeile: feld_a, anlage_name, messung_datum, exportiert_am.
     */
    public function abgleichen(array $rows, int $jahr): array
    {
        // Alle Anlagen: normalisierter Kodex → Anlage
        $anlagen = Impianto::query()
            ->get(['Feld_a', 'Feld_w', 'Feld_x'])
            ->keyBy(fn($a) => AmtFehlend::normalisiereCode($a->Feld_a));

        // Messungen im Jahr: normalisierter Kodex → [letzte Messung, letzter Export]
        $messungen = Messung::query()
            ->whereRaw('RIGHT(cMIS_DATA, 4) = ?', [(string) $jahr])
            ->orderByRaw("STR_TO_DATE(cMIS_DATA, '%d%m%Y') ASC")
            ->orderBy('cMIS_ORA')
            ->get(['id', 'cIM_CODICE', 'cMIS_DATA2', 'exported_at']);

        $proAnlage = [];
        foreach ($messungen as $m) {
            $k = AmtFehlend::normalisiereCode($m->cIM_CODICE);
            $proAnlage[$k]['letzte'] = $m->cMIS_DATA2;
            if ($m->exported_at) {
                $alt = $proAnlage[$k]['export'] ?? null;
                if (!$alt || $m->exported_at > $alt) {
                    $proAnlage[$k]['export'] = $m->exported_at;
                }
            }
        }

        foreach ($rows as &$r) {
            $a = $anlagen->get($r['anlagencode']);
            $r['feld_a']        = $a?->Feld_a;
            $r['anlage_name']   = $a?->Feld_w;
            $r['anlage_status'] = $a?->Feld_x;
            $r['messung_datum'] = $proAnlage[$r['anlagencode']]['letzte'] ?? null;
            $r['exportiert_am'] = isset($proAnlage[$r['anlagencode']]['export'])
                ? Carbon::parse($proAnlage[$r['anlagencode']]['export'])->format('d.m.Y')
                : null;
        }
        unset($r);

        return $rows;
    }

    /**
     * Liste für ein Jahr speichern (ersetzt die bisherige Liste dieses Jahres).
     */
    public function speichern(int $jahr, array $rows, ?string $stand, string $datei): int
    {
        return DB::transaction(function () use ($jahr, $rows, $stand, $datei) {
            AmtFehlend::where('jahr', $jahr)->delete();

            $now = now();
            $insert = [];
            foreach ($rows as $r) {
                $insert[] = [
                    'jahr'               => $jahr,
                    'anlagencode'        => $r['anlagencode'],
                    'bezugssubjekt'      => mb_substr((string) $r['bezugssubjekt'], 0, 255),
                    'adresse'            => mb_substr((string) $r['adresse'], 0, 255),
                    'hersteller'         => mb_substr((string) $r['hersteller'], 0, 100),
                    'brennstoff'         => mb_substr((string) $r['brennstoff'], 0, 100),
                    'baujahr'            => mb_substr((string) $r['baujahr'], 0, 10),
                    'leistung'           => mb_substr((string) $r['leistung'], 0, 20),
                    'letzte_messung_amt' => $r['letzte_messung_amt'],
                    'listen_stand'       => $stand,
                    'datei'              => mb_substr($datei, 0, 255),
                    'created_at'         => $now,
                    'updated_at'         => $now,
                ];
            }
            foreach (array_chunk($insert, 200) as $chunk) {
                AmtFehlend::insert($chunk);
            }
            return count($insert);
        });
    }

    /**
     * "26.05.2025", "2025-05-26" oder Excel-Seriennummer → "Y-m-d" (oder null)
     */
    private function parseDatum($wert): ?string
    {
        if ($wert === null || $wert === '') {
            return null;
        }
        if (is_numeric($wert) && (float) $wert > 20000) {
            return ExcelDate::excelToDateTimeObject((float) $wert)->format('Y-m-d');
        }
        $s = trim((string) $wert);
        foreach (['d.m.Y', 'd/m/Y', 'Y-m-d', 'd.m.y'] as $fmt) {
            try {
                $d = Carbon::createFromFormat('!' . $fmt, $s);
                if ($d && $d->format($fmt) === $s) {
                    return $d->format('Y-m-d');
                }
            } catch (\Throwable $e) {
                // nächstes Format
            }
        }
        return null;
    }
}
