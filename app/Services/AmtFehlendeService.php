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
 * Liest die Amt-Liste "fehlende Messungen" und gleicht sie mit Anlagen + Messungen ab.
 *
 * Ablauf:
 *   1. lesenDatei() / lesenText()  → Kopfzeile + Rohzeilen
 *   2. erkenneZuordnung()          → welche Spalte ist welches Feld (automatisch)
 *   3. zeilenAufbauen()            → Einträge nach Zuordnung (ggf. vom Benutzer korrigiert)
 *   4. abgleichen()                → mit eigenen Anlagen/Messungen verknüpfen
 *   5. speichern()
 *
 * Das Amt liefert die Liste in wechselnden Formaten (Spalten/Überschriften),
 * daher die tolerante Erkennung und die manuelle Zuordnung im Zweifelsfall.
 */
class AmtFehlendeService
{
    /**
     * Felder mit Anzeigename (wie in der Amt-Liste) und erkannten Überschriften.
     * Überschriften werden vor dem Vergleich normalisiert: klein, nur Buchstaben/Ziffern.
     * ("Nom.-Leistung" → "nomleistung", "Letzte Messung" → "letztemessung")
     */
    public const FELDER = [
        'anlagencode' => [
            'label' => 'CODE',
            'namen' => ['code', 'anlagencode', 'kodex', 'codex', 'codice', 'codiceimpianto', 'impianto', 'anlage', 'anlagenkodex'],
        ],
        'bezugssubjekt' => [
            'label' => 'Bezugssubjekt',
            'namen' => ['bezugssubjekt', 'betreiber', 'soggettodiriferimento', 'soggetto', 'conduttore', 'name', 'nome'],
        ],
        'adresse' => [
            'label' => 'Adresse',
            'namen' => ['adresse', 'anschrift', 'indirizzo', 'ubicazione', 'aufstellungsort'],
        ],
        'hersteller' => [
            'label' => 'Hersteller',
            'namen' => ['hersteller', 'kesselhersteller', 'costruttore', 'produttore', 'marca'],
        ],
        'leistung' => [
            'label' => 'kW',
            'namen' => ['kw', 'nomleistung', 'nennleistung', 'leistung', 'leistungkw', 'nennwaermeleistung', 'potenza', 'potenzanominale', 'potenzakw'],
        ],
        'brennstoff' => [
            'label' => 'Brennstoff',
            'namen' => ['brennstoff', 'combustibile'],
        ],
        'baujahr' => [
            'label' => 'Baujahr',
            'namen' => ['baujahr', 'anno', 'annodicostruzione', 'annocostruzione'],
        ],
        'letzte_messung_amt' => [
            'label' => 'Letzte Messung',
            'namen' => ['letztemessung', 'letztekontrolle', 'ultimamisura', 'ultimamisurazione', 'ultimocontrollo', 'datum', 'data'],
        ],
    ];

    // ───────────────────────────── 1. Lesen ─────────────────────────────

    /**
     * Datei lesen (XLS, XLSX, CSV, TXT/TSV).
     *
     * @return array{kopf: array, zeilen: array, stand: ?string, jahr: ?int}
     */
    public function lesenDatei(string $pfad, string $originalName): array
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $stand = null;

        if (in_array($ext, ['csv', 'txt', 'tsv'], true)) {
            $daten = $this->textZuTabelle((string) file_get_contents($pfad));
        } else {
            $spreadsheet = IOFactory::load($pfad);
            $daten = $spreadsheet->getSheet(0)->toArray(null, true, false, false);

            // Stand der Liste aus den Datei-Eigenschaften
            $props = $spreadsheet->getProperties();
            $ts = $props->getModified() ?: $props->getCreated();
            if ($ts) {
                $stand = Carbon::createFromTimestamp($ts, 'Europe/Rome')->format('Y-m-d');
            }
        }

        $jahr = preg_match('/(20\d{2})/', $originalName, $m) ? (int) $m[1] : null;

        return $this->kopfFinden($daten) + ['stand' => $stand, 'jahr' => $jahr];
    }

    /**
     * Eingefügten Text lesen (aus Excel oder E-Mail kopiert, Tab/Semikolon/Komma getrennt).
     *
     * @return array{kopf: array, zeilen: array, stand: null, jahr: null}
     */
    public function lesenText(string $text): array
    {
        return $this->kopfFinden($this->textZuTabelle($text)) + ['stand' => null, 'jahr' => null];
    }

    /**
     * Text → 2D-Array. Encoding (UTF-8 / Windows-1252) und Trennzeichen werden erkannt.
     */
    private function textZuTabelle(string $text): array
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
        $enc = mb_detect_encoding($text, ['UTF-8', 'Windows-1252', 'ISO-8859-1'], true);
        if ($enc && $enc !== 'UTF-8') {
            $text = mb_convert_encoding($text, 'UTF-8', $enc);
        }

        $zeilen = preg_split('/\r\n|\r|\n/', trim($text));

        // Trennzeichen: das häufigste in den ersten Zeilen (Tab bevorzugt)
        $probe = implode("\n", array_slice($zeilen, 0, 10));
        $trenner = "\t";
        $max = substr_count($probe, "\t");
        foreach ([';', ','] as $t) {
            if (substr_count($probe, $t) > $max * 1.5) {
                $max = substr_count($probe, $t);
                $trenner = $t;
            }
        }

        $daten = [];
        foreach ($zeilen as $z) {
            if (trim($z) === '') {
                continue;
            }
            $daten[] = array_map('trim', str_getcsv($z, $trenner));
        }
        return $daten;
    }

    /**
     * Kopfzeile suchen (die ersten 10 Zeilen: erste Zeile, in der eine CODE-Spalte erkannt wird).
     * Wird keine gefunden, gilt die erste Zeile als Kopf.
     */
    private function kopfFinden(array $daten): array
    {
        $daten = array_values(array_filter($daten, fn($z) => count(array_filter($z, fn($v) => trim((string) $v) !== '')) > 0));

        $kopfIndex = 0;
        foreach (array_slice($daten, 0, 10) as $i => $zeile) {
            foreach ($zeile as $zelle) {
                if (in_array(self::normalisiereTitel($zelle), self::FELDER['anlagencode']['namen'], true)) {
                    $kopfIndex = $i;
                    break 2;
                }
            }
        }

        $kopf = array_map(fn($v) => trim((string) $v), $daten[$kopfIndex] ?? []);
        $zeilen = array_slice($daten, $kopfIndex + 1);

        return ['kopf' => $kopf, 'zeilen' => $zeilen];
    }

    public static function normalisiereTitel($titel): string
    {
        $t = mb_strtolower(trim((string) $titel));
        $t = strtr($t, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'à' => 'a', 'è' => 'e', 'é' => 'e', 'ì' => 'i', 'ò' => 'o', 'ù' => 'u']);
        return preg_replace('/[^a-z0-9]/', '', $t);
    }

    // ─────────────────────────── 2. Zuordnung ───────────────────────────

    /**
     * Automatische Zuordnung Feld → Spaltenindex (als String, '' = nicht vorhanden).
     */
    public function erkenneZuordnung(array $kopf): array
    {
        $zuordnung = array_fill_keys(array_keys(self::FELDER), '');
        $vergeben = [];

        foreach (self::FELDER as $feld => $def) {
            foreach ($kopf as $i => $titel) {
                if (isset($vergeben[$i])) {
                    continue;
                }
                if (in_array(self::normalisiereTitel($titel), $def['namen'], true)) {
                    $zuordnung[$feld] = (string) $i;
                    $vergeben[$i] = true;
                    break;
                }
            }
        }
        return $zuordnung;
    }

    /**
     * Gründe für Rückfrage beim Benutzer (leeres Array = alles eindeutig).
     */
    public function zweifel(array $kopf, array $zeilen, array $zuordnung): array
    {
        $zweifel = [];

        if (($zuordnung['anlagencode'] ?? '') === '') {
            $zweifel[] = 'Die Spalte mit dem Anlagen-CODE wurde nicht erkannt – bitte zuordnen.';
        } else {
            // Plausibilität: CODE sollte fast immer eine Zahl sein
            $i = (int) $zuordnung['anlagencode'];
            $werte = array_filter(array_map(fn($z) => trim((string) ($z[$i] ?? '')), $zeilen), fn($v) => $v !== '');
            $keineZahl = count(array_filter($werte, fn($v) => !preg_match('/^\d+(\.0+)?$/', $v)));
            if (count($werte) > 0 && $keineZahl / count($werte) > 0.2) {
                $zweifel[] = "In der Spalte „{$kopf[$i]}“ sind {$keineZahl} von " . count($werte) . ' Werten keine Zahl – ist das wirklich der CODE?';
            }
        }

        $zugeordnet = array_filter($zuordnung, fn($v) => $v !== '');
        foreach ($kopf as $i => $titel) {
            if ($titel !== '' && !in_array((string) $i, $zugeordnet, true)) {
                $zweifel[] = "Spalte „{$titel}“ ist unbekannt – sie wird ignoriert, außer du ordnest sie unten einem Feld zu.";
            }
        }

        return $zweifel;
    }

    // ─────────────────────────── 3. Aufbauen ────────────────────────────

    /**
     * Rohzeilen nach Zuordnung in Einträge umwandeln.
     *
     * @return array{rows: array, fehler: array}
     */
    public function zeilenAufbauen(array $zeilen, array $zuordnung): array
    {
        $fehler = [];
        if (($zuordnung['anlagencode'] ?? '') === '') {
            return ['rows' => [], 'fehler' => []];
        }

        $wert = function (array $zeile, string $feld) use ($zuordnung) {
            $i = $zuordnung[$feld] ?? '';
            return $i === '' ? null : trim((string) ($zeile[(int) $i] ?? ''));
        };

        $rows = [];
        $gesehen = [];
        foreach ($zeilen as $nr => $zeile) {
            $roh = (string) $wert($zeile, 'anlagencode');
            if ($roh === '') {
                continue;
            }
            if (preg_match('/^\d+\.0+$/', $roh)) {
                $roh = (string) (int) $roh; // Excel: "33263.0"
            }
            $code = AmtFehlend::normalisiereCode($roh);

            if (isset($gesehen[$code])) {
                $fehler[] = "CODE {$roh} kommt doppelt vor – zweiter Eintrag ignoriert.";
                continue;
            }
            $gesehen[$code] = true;

            $rows[] = [
                'anlagencode'        => $code,
                'bezugssubjekt'      => $wert($zeile, 'bezugssubjekt'),
                'adresse'            => $wert($zeile, 'adresse'),
                'hersteller'         => $wert($zeile, 'hersteller'),
                'leistung'           => $wert($zeile, 'leistung'),
                'brennstoff'         => $wert($zeile, 'brennstoff'),
                'baujahr'            => $wert($zeile, 'baujahr'),
                'letzte_messung_amt' => $this->parseDatum($wert($zeile, 'letzte_messung_amt')),
            ];
        }

        return ['rows' => $rows, 'fehler' => $fehler];
    }

    // ─────────────────────────── 4. Abgleich ────────────────────────────

    /**
     * Ergänzt pro Zeile: feld_a, anlage_name, anlage_status, bemerkung,
     * messung_datum, messung_id, ergebnis, stadio, anzahl, exportiert_am.
     */
    public function abgleichen(array $rows, int $jahr): array
    {
        $anlagen = Impianto::query()
            ->get(['Feld_a', 'Feld_w', 'Feld_x', 'bemerkung'])
            ->keyBy(fn($a) => AmtFehlend::normalisiereCode($a->Feld_a));

        $messungen = Messung::query()
            ->whereRaw('RIGHT(cMIS_DATA, 4) = ?', [(string) $jahr])
            ->orderByRaw("STR_TO_DATE(cMIS_DATA, '%d%m%Y') ASC")
            ->orderBy('cMIS_ORA')
            ->get(['id', 'cIM_CODICE', 'cMIS_DATA2', 'cMIS_STADIO', 'strEsito', 'exported_at']);

        $proAnlage = [];
        foreach ($messungen as $m) {
            $k = AmtFehlend::normalisiereCode($m->cIM_CODICE);
            $proAnlage[$k]['letzte'] = $m->cMIS_DATA2;
            $proAnlage[$k]['id'] = $m->id;
            $proAnlage[$k]['esito'] = $m->strEsito;
            $proAnlage[$k]['stadio'] = $m->cMIS_STADIO;
            $proAnlage[$k]['anzahl'] = ($proAnlage[$k]['anzahl'] ?? 0) + 1;
            if ($m->exported_at && (!isset($proAnlage[$k]['export']) || $m->exported_at > $proAnlage[$k]['export'])) {
                $proAnlage[$k]['export'] = $m->exported_at;
            }
        }

        foreach ($rows as &$r) {
            $a = $anlagen->get($r['anlagencode']);
            $r['feld_a']        = $a?->Feld_a;
            $r['anlage_name']   = $a?->Feld_w;
            $r['anlage_status'] = $a?->Feld_x;
            $r['bemerkung']     = $a?->bemerkung;
            $r['messung_datum'] = $proAnlage[$r['anlagencode']]['letzte'] ?? null;
            $r['messung_id']    = $proAnlage[$r['anlagencode']]['id'] ?? null;
            $r['ergebnis']      = $proAnlage[$r['anlagencode']]['esito'] ?? null;
            $r['stadio']        = $proAnlage[$r['anlagencode']]['stadio'] ?? null;
            $r['anzahl']        = $proAnlage[$r['anlagencode']]['anzahl'] ?? 0;
            $r['exportiert_am'] = isset($proAnlage[$r['anlagencode']]['export'])
                ? Carbon::parse($proAnlage[$r['anlagencode']]['export'])->format('d.m.Y')
                : null;
        }
        unset($r);

        return $rows;
    }

    // ─────────────────────────── 5. Speichern ───────────────────────────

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
                    'bezugssubjekt'      => $this->kuerzen($r['bezugssubjekt'] ?? null, 255),
                    'adresse'            => $this->kuerzen($r['adresse'] ?? null, 255),
                    'hersteller'         => $this->kuerzen($r['hersteller'] ?? null, 100),
                    'brennstoff'         => $this->kuerzen($r['brennstoff'] ?? null, 100),
                    'baujahr'            => $this->kuerzen($r['baujahr'] ?? null, 10),
                    'leistung'           => $this->kuerzen($r['leistung'] ?? null, 20),
                    'letzte_messung_amt' => $r['letzte_messung_amt'] ?? null,
                    'listen_stand'       => $stand,
                    'datei'              => $this->kuerzen($datei, 255),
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

    private function kuerzen($wert, int $max): ?string
    {
        $s = trim((string) $wert);
        return $s === '' ? null : mb_substr($s, 0, $max);
    }

    /**
     * "26.05.2025", "26.05.25", "2025-05-26" oder Excel-Seriennummer → "Y-m-d" (oder null)
     */
    private function parseDatum($wert): ?string
    {
        if ($wert === null || $wert === '') {
            return null;
        }
        if (is_numeric($wert) && (float) $wert > 20000 && (float) $wert < 80000) {
            return ExcelDate::excelToDateTimeObject((float) $wert)->format('Y-m-d');
        }
        $s = trim((string) $wert);
        if (preg_match('/^(\d{1,2})[.\/-](\d{1,2})[.\/-](\d{2}|\d{4})$/', $s, $m)) {
            $jahr = strlen($m[3]) === 2 ? 2000 + (int) $m[3] : (int) $m[3];
            if (checkdate((int) $m[2], (int) $m[1], $jahr)) {
                return sprintf('%04d-%02d-%02d', $jahr, $m[2], $m[1]);
            }
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return "{$m[1]}-{$m[2]}-{$m[3]}";
        }
        return null;
    }
}
