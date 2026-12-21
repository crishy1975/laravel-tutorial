<?php
// app/Livewire/Messungen/AmtFehlendeImport.php

namespace App\Livewire\Messungen;

use App\Models\AmtFehlend;
use App\Services\AmtFehlendeService;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
class AmtFehlendeImport extends Component
{
    use WithFileUploads;

    // Quelle
    public $datei = null;
    public string $eingefuegt = '';     // Liste per Kopieren & Einfügen
    public ?string $dateiname = null;

    // Einstellungen
    public ?int $jahr = null;
    public ?string $stand = null;       // Y-m-d, Stand der Amt-Liste

    // Gelesene Rohdaten + Spalten-Zuordnung
    public array $kopf = [];            // Überschriften aus der Liste
    public array $rohZeilen = [];       // Zeilen ohne Kopf
    public array $zuordnung = [];       // Feld → Spaltenindex ('' = nicht vorhanden)
    public bool $zuordnungOffen = false;

    // Ergebnis
    public array $rows = [];
    public array $hinweise = [];
    public ?string $errorMessage = null;
    public ?string $erfolg = null;

    // Vorschau-/Listen-Filter
    public string $ansicht = 'alle';    // alle | messen | export | pruefen | nachgereicht | ohne_anlage
    public string $suche = '';          // Text: CODE, Name, Adresse, Hersteller, Bemerkung
    public string $sortierung = 'amt';  // amt | code | bemerkung | hinweis | adresse
    public bool $neueListeOffen = false;

    public function mount(): void
    {
        $this->jahr = (int) date('Y');
    }

    // ─────────────── Einlesen ───────────────

    public function updatedDatei(): void
    {
        $this->zuruecksetzenErgebnis();

        if (!$this->datei) {
            return;
        }

        $ext = strtolower($this->datei->getClientOriginalExtension());
        if (!in_array($ext, ['xls', 'xlsx', 'csv', 'txt', 'tsv'], true)) {
            $this->errorMessage = 'Bitte eine XLS-, XLSX-, CSV- oder TXT-Datei auswählen.';
            $this->datei = null;
            return;
        }
        if ($this->datei->getSize() > 5 * 1024 * 1024) {
            $this->errorMessage = 'Die Datei ist größer als 5 MB.';
            $this->datei = null;
            return;
        }

        try {
            $this->dateiname = $this->datei->getClientOriginalName();
            $gelesen = app(AmtFehlendeService::class)->lesenDatei($this->datei->getRealPath(), $this->dateiname);
            $this->uebernehmeGelesen($gelesen);
        } catch (\Throwable $e) {
            Log::error('AmtFehlendeImport: Datei konnte nicht gelesen werden', ['msg' => $e->getMessage()]);
            $this->errorMessage = 'Datei konnte nicht gelesen werden: ' . $e->getMessage();
        }
    }

    public function einfuegenLesen(): void
    {
        $this->zuruecksetzenErgebnis();

        if (trim($this->eingefuegt) === '') {
            $this->errorMessage = 'Bitte zuerst die Liste in das Textfeld einfügen.';
            return;
        }

        $this->datei = null;
        $this->dateiname = 'eingefügt ' . now('Europe/Rome')->format('d.m.Y H:i');
        $gelesen = app(AmtFehlendeService::class)->lesenText($this->eingefuegt);
        $this->uebernehmeGelesen($gelesen);
    }

    private function uebernehmeGelesen(array $gelesen): void
    {
        if (empty($gelesen['kopf']) || empty($gelesen['zeilen'])) {
            $this->errorMessage = 'Keine Daten gefunden. Enthält die Liste eine Überschriften-Zeile und mindestens eine Anlage?';
            return;
        }

        if (!empty($gelesen['jahr'])) {
            $this->jahr = $gelesen['jahr'];
        }
        $this->stand = $gelesen['stand'] ?? now('Europe/Rome')->format('Y-m-d');
        $this->kopf = $gelesen['kopf'];
        $this->rohZeilen = $gelesen['zeilen'];

        $svc = app(AmtFehlendeService::class);
        $this->zuordnung = $svc->erkenneZuordnung($this->kopf);

        // Im Zweifel: Zuordnung aufklappen und nachfragen
        $this->zuordnungOffen = !empty($svc->zweifel($this->kopf, $this->rohZeilen, $this->zuordnung));

        $this->aufbauen();
    }

    /**
     * Zeilen nach aktueller Zuordnung aufbauen und mit eigenen Daten abgleichen.
     */
    private function aufbauen(): void
    {
        $svc = app(AmtFehlendeService::class);
        $ergebnis = $svc->zeilenAufbauen($this->rohZeilen, $this->zuordnung);
        $this->hinweise = $ergebnis['fehler'];
        $this->rows = $this->jahr ? $svc->abgleichen($ergebnis['rows'], (int) $this->jahr) : $ergebnis['rows'];
    }

    // ─────────────── Zuordnung ändern ───────────────

    public function updatedZuordnung($wert, $feld): void
    {
        // Eine Spalte gehört nur einem Feld: die eben gewählte gewinnt
        if ($wert !== '' && $wert !== null) {
            foreach ($this->zuordnung as $anderes => $idx) {
                if ($anderes !== $feld && (string) $idx === (string) $wert) {
                    $this->zuordnung[$anderes] = '';
                }
            }
        }
        $this->aufbauen();
    }

    public function updatedJahr(): void
    {
        if (!empty($this->rohZeilen) && $this->jahr) {
            $this->aufbauen();
        }
    }

    // ─────────────── Speichern / Löschen ───────────────

    public function speichern(): void
    {
        $this->errorMessage = null;
        $svc = app(AmtFehlendeService::class);

        if (($this->zuordnung['anlagencode'] ?? '') === '') {
            $this->errorMessage = 'Bitte zuerst die Spalte mit dem CODE zuordnen.';
            $this->zuordnungOffen = true;
            return;
        }
        if (empty($this->rows)) {
            $this->errorMessage = 'Keine Daten zum Übernehmen.';
            return;
        }
        if (!$this->jahr || $this->jahr < 2000 || $this->jahr > 2100) {
            $this->errorMessage = 'Bitte ein gültiges Jahr angeben.';
            return;
        }

        try {
            $anzahl = $svc->speichern((int) $this->jahr, $this->rows, $this->stand ?: null, (string) $this->dateiname);
            $this->erfolg = "{$anzahl} fehlende Anlagen für {$this->jahr} übernommen. Die Hinweise erscheinen jetzt in der Anlagenliste.";
            $this->reset(['datei', 'eingefuegt', 'kopf', 'rohZeilen', 'zuordnung', 'rows', 'hinweise', 'zuordnungOffen', 'neueListeOffen', 'ansicht', 'suche']);
        } catch (\Throwable $e) {
            Log::error('AmtFehlendeImport: Speichern fehlgeschlagen', ['msg' => $e->getMessage()]);
            $this->errorMessage = 'Speichern fehlgeschlagen: ' . $e->getMessage();
        }
    }

    public function listeLoeschen(): void
    {
        $n = AmtFehlend::where('jahr', $this->jahr)->delete();
        $this->erfolg = "Amt-Liste {$this->jahr} gelöscht ({$n} Einträge).";
    }

    public function abbrechen(): void
    {
        $this->reset(['datei', 'eingefuegt', 'dateiname', 'kopf', 'rohZeilen', 'zuordnung', 'rows', 'hinweise', 'errorMessage', 'erfolg', 'zuordnungOffen']);
    }

    private function zuruecksetzenErgebnis(): void
    {
        $this->reset(['kopf', 'rohZeilen', 'zuordnung', 'rows', 'hinweise', 'errorMessage', 'erfolg', 'zuordnungOffen']);
    }

    // ─────────────── Gespeicherte Liste ───────────────

    /**
     * Gespeicherte Amt-Liste des Jahres, verknüpft mit Anlagen und Messungen.
     */
    protected function gespeicherteZeilen(): array
    {
        $rows = AmtFehlend::where('jahr', (int) $this->jahr)
            ->orderBy('id')
            ->get()
            ->map(fn($e) => [
                'anlagencode'        => $e->anlagencode,
                'bezugssubjekt'      => $e->bezugssubjekt,
                'adresse'            => $e->adresse,
                'hersteller'         => $e->hersteller,
                'leistung'           => $e->leistung,
                'brennstoff'         => $e->brennstoff,
                'baujahr'            => $e->baujahr,
                'letzte_messung_amt' => $e->letzte_messung_amt?->format('Y-m-d'),
            ])
            ->all();

        return app(AmtFehlendeService::class)->abgleichen($rows, (int) $this->jahr);
    }

    /**
     * Bemerkung einer Anlage speichern (gleiches Feld wie in der Anlagenliste).
     */
    public function setBemerkung($feldA, $wert): void
    {
        $b = mb_substr(trim((string) $wert), 0, 5);
        \Illuminate\Support\Facades\DB::table((new \App\Models\Impianto)->getTable())
            ->where('Feld_a', $feldA)
            ->update(['bemerkung' => $b === '' ? null : $b]);
    }

    // ─────────────── Anzeige ───────────────

    /**
     * Kategorie pro Zeile (gleiche Logik wie der Hinweis in der Anlagenliste).
     */
    public static function kategorie(array $r, ?string $stand): string
    {
        if (empty($r['feld_a'])) {
            return 'ohne_anlage';
        }
        if (empty($r['messung_datum'])) {
            return 'messen';
        }
        if (empty($r['exportiert_am'])) {
            return 'export';
        }
        if ($stand) {
            $exp = \Carbon\Carbon::createFromFormat('!d.m.Y', $r['exportiert_am']);
            if ($exp->lte(\Carbon\Carbon::parse($stand)->startOfDay())) {
                return 'pruefen';
            }
        }
        return 'nachgereicht';
    }

    /**
     * Tabelle berechnen (gemeinsam für Anzeige und Excel-Export).
     * Berücksichtigt Karten-Filter, Suche und Sortierung.
     */
    protected function berechneTabelle(): array
    {
        $svc = app(AmtFehlendeService::class);
        $listenInfo = $this->jahr ? AmtFehlend::listenInfo((int) $this->jahr) : null;

        // Modus: Import (neue Liste gelesen) oder gespeicherte Liste anzeigen
        $modus = !empty($this->kopf) ? 'import' : ($listenInfo ? 'liste' : 'leer');

        if ($modus === 'liste') {
            $quelle = $this->gespeicherteZeilen();
            $stand = $listenInfo['stand']?->format('Y-m-d');
        } else {
            $quelle = $this->rows;
            $stand = $this->stand;
        }

        $zaehler = ['alle' => count($quelle), 'messen' => 0, 'export' => 0, 'pruefen' => 0, 'nachgereicht' => 0, 'ohne_anlage' => 0];
        $sichtbar = [];
        $suche = mb_strtolower(trim($this->suche));
        foreach ($quelle as $r) {
            $k = self::kategorie($r, $stand);
            $zaehler[$k]++;
            if ($this->ansicht !== 'alle' && $this->ansicht !== $k) {
                continue;
            }
            if ($suche !== '') {
                $text = mb_strtolower(implode(' ', [
                    $r['anlagencode'], $r['bezugssubjekt'] ?? '', $r['adresse'] ?? '',
                    $r['hersteller'] ?? '', $r['bemerkung'] ?? '', $r['anlage_name'] ?? '',
                ]));
                if (!str_contains($text, $suche)) {
                    continue;
                }
            }
            $r['_kategorie'] = $k;
            $sichtbar[] = $r;
        }

        // Sortierung (Standard: Reihenfolge der Amt-Liste)
        $rang = ['messen' => 1, 'pruefen' => 2, 'export' => 3, 'nachgereicht' => 4, 'ohne_anlage' => 5];
        match ($this->sortierung) {
            'code'      => usort($sichtbar, fn($a, $b) => (int) $a['anlagencode'] <=> (int) $b['anlagencode']),
            'bemerkung' => usort($sichtbar, fn($a, $b) => [($a['bemerkung'] ?? '') === '', $a['bemerkung'] ?? '', (int) $a['anlagencode']]
                                                       <=> [($b['bemerkung'] ?? '') === '', $b['bemerkung'] ?? '', (int) $b['anlagencode']]),
            'hinweis'   => usort($sichtbar, fn($a, $b) => [$rang[$a['_kategorie']], (int) $a['anlagencode']] <=> [$rang[$b['_kategorie']], (int) $b['anlagencode']]),
            'adresse'   => usort($sichtbar, fn($a, $b) => strcmp((string) ($a['adresse'] ?? ''), (string) ($b['adresse'] ?? ''))),
            default     => null,
        };

        // Spalten nur anzeigen, wenn die Amt-Liste sie überhaupt enthält
        if ($modus === 'liste') {
            $spalten = array_values(array_filter(array_keys(AmtFehlendeService::FELDER), function ($feld) use ($quelle) {
                foreach ($quelle as $r) {
                    if (($r[$feld] ?? '') !== '' && ($r[$feld] ?? null) !== null) {
                        return true;
                    }
                }
                return false;
            }));
        } else {
            $spalten = array_keys(array_filter($this->zuordnung, fn($v) => $v !== '' && $v !== null));
        }

        return compact('modus', 'zaehler', 'sichtbar', 'spalten', 'stand', 'listenInfo');
    }

    // ─────────────── Excel-Export ───────────────

    /**
     * Die angezeigte Tabelle (mit Filter, Suche, Sortierung) als farbige Excel-Datei.
     */
    public function exportXls()
    {
        ['modus' => $modus, 'zaehler' => $zaehler, 'sichtbar' => $sichtbar,
         'spalten' => $spalten, 'stand' => $stand, 'listenInfo' => $listenInfo] = $this->berechneTabelle();

        if (empty($sichtbar)) {
            $this->errorMessage = 'Keine Zeilen für den Export.';
            return null;
        }

        $felder = AmtFehlendeService::FELDER;
        $Fill = \PhpOffice\PhpSpreadsheet\Style\Fill::class;
        $Border = \PhpOffice\PhpSpreadsheet\Style\Border::class;
        $Coord = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::class;
        $TEXT = \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING;

        // Farben (wie auf der Seite)
        $zeilenFarbe = [
            'messen'       => 'F8D7DA',  // rot
            'export'       => 'FFF3CD',  // gelb
            'pruefen'      => 'D6D8DB',  // grau
            'nachgereicht' => 'D1ECF1',  // hellblau
            'ohne_anlage'  => 'EEEEEE',  // hellgrau
        ];
        $hinweisFarbe = [
            'messen'       => ['DC3545', 'FFFFFF'],
            'export'       => ['FFC107', '000000'],
            'pruefen'      => ['212529', 'FFFFFF'],
            'nachgereicht' => ['0DCAF0', '000000'],
            'ohne_anlage'  => ['6C757D', 'FFFFFF'],
        ];
        $hinweisText = [
            'messen' => 'messen', 'export' => 'exportieren', 'pruefen' => 'prüfen',
            'nachgereicht' => 'nachgereicht', 'ohne_anlage' => 'Anlage fehlt bei uns',
        ];

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Amt-Liste ' . $this->jahr);
        $spreadsheet->getDefaultStyle()->getFont()->setName('Calibri')->setSize(10);

        // ── Kopf: Zeile 1 Gruppen, Zeile 2 Spalten ──
        $unsere = ['Bem.', "Messung {$this->jahr}", 'Stadio', 'Ergebnis', 'Exportiert am', 'Hinweis'];
        $nLand = count($spalten);
        $nGesamt = $nLand + count($unsere);
        $col = fn(int $i) => $Coord::stringFromColumnIndex($i);   // 1-basiert
        $landEnde = $col($nLand);
        $unsereStart = $col($nLand + 1);
        $ende = $col($nGesamt);

        $sheet->setCellValue('A1', 'Liste vom Land');
        $sheet->mergeCells("A1:{$landEnde}1");
        $sheet->setCellValue("{$unsereStart}1", "Unsere Daten {$this->jahr}");
        $sheet->mergeCells("{$unsereStart}1:{$ende}1");
        $sheet->getStyle("A1:{$landEnde}1")->getFill()->setFillType($Fill::FILL_SOLID)->getStartColor()->setRGB('F1AEB5');
        $sheet->getStyle("{$unsereStart}1:{$ende}1")->getFill()->setFillType($Fill::FILL_SOLID)->getStartColor()->setRGB('9EC5FE');
        $sheet->getStyle("A1:{$ende}1")->getFont()->setBold(true)->setSize(11);
        $sheet->getStyle("A1:{$ende}1")->getAlignment()->setHorizontal('center');

        $kopf = array_merge(array_map(fn($f) => $felder[$f]['label'], $spalten), $unsere);
        $sheet->fromArray($kopf, null, 'A2');
        $sheet->getStyle("A2:{$landEnde}2")->getFill()->setFillType($Fill::FILL_SOLID)->getStartColor()->setRGB('F8D7DA');
        $sheet->getStyle("{$unsereStart}2:{$ende}2")->getFill()->setFillType($Fill::FILL_SOLID)->getStartColor()->setRGB('CFE2FF');
        $sheet->getStyle("A2:{$ende}2")->getFont()->setBold(true);
        $sheet->getStyle("A2:{$ende}2")->getBorders()->getBottom()->setBorderStyle($Border::BORDER_MEDIUM);

        // ── Daten ──
        $z = 3;
        foreach ($sichtbar as $r) {
            $kat = $r['_kategorie'];
            $werte = [];
            foreach ($spalten as $feld) {
                $werte[] = $feld === 'letzte_messung_amt'
                    ? ($r['letzte_messung_amt'] ? \Carbon\Carbon::parse($r['letzte_messung_amt'])->format('d.m.Y') : '')
                    : ($r[$feld] ?? '');
            }
            $werte[] = (string) ($r['bemerkung'] ?? '');
            $werte[] = $r['messung_datum'] ?? '';
            $werte[] = $r['stadio'] ?? '';
            $werte[] = ($r['ergebnis'] ?? null) === '1' ? 'positiv' : (($r['ergebnis'] ?? null) === '0' ? 'negativ' : '');
            $werte[] = $r['exportiert_am'] ?? '';
            $werte[] = $hinweisText[$kat] ?? '';

            $sheet->fromArray($werte, null, 'A' . $z);

            // CODE + Bemerkung als Text (keine Zahl, führende Nullen bleiben)
            $codeIdx = array_search('anlagencode', $spalten, true);
            if ($codeIdx !== false) {
                $sheet->setCellValueExplicit($col($codeIdx + 1) . $z, (string) $r['anlagencode'], $TEXT);
            }
            $sheet->setCellValueExplicit($col($nLand + 1) . $z, (string) ($r['bemerkung'] ?? ''), $TEXT);

            // Zeilenfarbe nach Hinweis
            $sheet->getStyle("A{$z}:{$ende}{$z}")->getFill()->setFillType($Fill::FILL_SOLID)
                ->getStartColor()->setRGB($zeilenFarbe[$kat] ?? 'FFFFFF');

            // Hinweis-Zelle kräftig
            [$bg, $fg] = $hinweisFarbe[$kat] ?? ['FFFFFF', '000000'];
            $hz = $ende . $z;
            $sheet->getStyle($hz)->getFill()->getStartColor()->setRGB($bg);
            $sheet->getStyle($hz)->getFont()->setBold(true)->getColor()->setRGB($fg);

            // Ergebnis grün/rot
            $ez = $col($nLand + 4) . $z;
            if (($r['ergebnis'] ?? null) === '1') {
                $sheet->getStyle($ez)->getFill()->getStartColor()->setRGB('D1E7DD');
                $sheet->getStyle($ez)->getFont()->setBold(true)->getColor()->setRGB('0F5132');
            } elseif (($r['ergebnis'] ?? null) === '0') {
                $sheet->getStyle($ez)->getFill()->getStartColor()->setRGB('DC3545');
                $sheet->getStyle($ez)->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
            }

            // Bemerkung fett
            $sheet->getStyle($col($nLand + 1) . $z)->getFont()->setBold(true);
            $z++;
        }
        $letzte = $z - 1;

        // ── Formatierung ──
        $sheet->getStyle("A2:{$ende}{$letzte}")->getBorders()->getAllBorders()
            ->setBorderStyle($Border::BORDER_THIN)->getColor()->setRGB('BBBBBB');
        // Trennlinie zwischen Land und unseren Daten
        $sheet->getStyle("{$landEnde}1:{$landEnde}{$letzte}")->getBorders()->getRight()->setBorderStyle($Border::BORDER_MEDIUM);
        // zentrierte Spalten
        foreach (['leistung', 'baujahr', 'letzte_messung_amt'] as $f) {
            $i = array_search($f, $spalten, true);
            if ($i !== false) {
                $sheet->getStyle($col($i + 1) . "2:" . $col($i + 1) . $letzte)->getAlignment()->setHorizontal('center');
            }
        }
        $sheet->getStyle("{$unsereStart}2:{$ende}{$letzte}")->getAlignment()->setHorizontal('center');

        for ($i = 1; $i <= $nGesamt; $i++) {
            $sheet->getColumnDimension($col($i))->setAutoSize(true);
        }
        $sheet->freezePane('B3');
        $sheet->setAutoFilter("A2:{$ende}{$letzte}");

        // Drucken: Querformat, auf Seitenbreite, Kopf wiederholen
        $sheet->getPageSetup()
            ->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)->setFitToHeight(0)
            ->setRowsToRepeatAtTopByStartAndEnd(1, 2);

        // ── Blatt 2: Zusammenfassung + Legende ──
        $info = $spreadsheet->createSheet();
        $info->setTitle('Info');
        $stand = $listenInfo['stand'] ?? null;
        $info->fromArray([
            ['Amt-Liste fehlende Messungen ' . $this->jahr],
            [],
            ['Stand der Liste', $modus === 'liste' ? ($stand?->format('d.m.Y') ?? '—') : ($this->stand ? \Carbon\Carbon::parse($this->stand)->format('d.m.Y') : '—')],
            ['Quelle', $modus === 'liste' ? ($listenInfo['datei'] ?? '') : (string) $this->dateiname],
            ['Exportiert', now('Europe/Rome')->format('d.m.Y H:i')],
            ['Zeilen im Export', count($sichtbar) . ' von ' . $zaehler['alle']],
            ['Filter', $hinweisText[$this->ansicht] ?? 'Alle'],
            ['Suche', $this->suche ?: '—'],
            [],
            ['Hinweis', 'Anzahl', 'Bedeutung'],
            ['messen', $zaehler['messen'], 'Auf der Amt-Liste, bei uns keine Messung im Jahr'],
            ['exportieren', $zaehler['export'], 'Gemessen, aber noch nicht ans Amt exportiert'],
            ['prüfen', $zaehler['pruefen'], 'Vor Erstellung der Liste exportiert, vom Amt nicht übernommen'],
            ['nachgereicht', $zaehler['nachgereicht'], 'Nach Erstellung der Liste exportiert'],
            ['Anlage fehlt bei uns', $zaehler['ohne_anlage'], 'CODE existiert nicht in unserer Anlagenliste'],
        ], null, 'A1');
        $info->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $info->getStyle('A3:A8')->getFont()->setBold(true);
        $info->getStyle('A10:C10')->getFont()->setBold(true);
        foreach (['messen' => 11, 'export' => 12, 'pruefen' => 13, 'nachgereicht' => 14, 'ohne_anlage' => 15] as $kat => $zeile) {
            [$bg, $fg] = $hinweisFarbe[$kat];
            $info->getStyle("A{$zeile}")->getFill()->setFillType($Fill::FILL_SOLID)->getStartColor()->setRGB($bg);
            $info->getStyle("A{$zeile}")->getFont()->setBold(true)->getColor()->setRGB($fg);
            $info->getStyle("B{$zeile}:C{$zeile}")->getFill()->setFillType($Fill::FILL_SOLID)->getStartColor()->setRGB($zeilenFarbe[$kat]);
        }
        foreach (['A', 'B', 'C'] as $c) {
            $info->getColumnDimension($c)->setAutoSize(true);
        }
        $spreadsheet->setActiveSheetIndex(0);

        $dateiname = 'Amt-Liste_fehlende_' . $this->jahr . '_' . now('Europe/Rome')->format('Y-m-d_Hi') . '.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save('php://output');
        }, $dateiname, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function render()
    {
        $svc = app(AmtFehlendeService::class);
        ['modus' => $modus, 'zaehler' => $zaehler, 'sichtbar' => $sichtbar,
         'spalten' => $spalten, 'listenInfo' => $listenInfo] = $this->berechneTabelle();

        return view('livewire.messungen.amt-fehlende-import', [
            'modus'      => $modus,
            'zaehler'    => $zaehler,
            'sichtbar'   => $sichtbar,
            'spalten'    => $spalten,
            'felder'     => AmtFehlendeService::FELDER,
            'zweifel'    => !empty($this->kopf) ? $svc->zweifel($this->kopf, $this->rohZeilen, $this->zuordnung) : [],
            'listenInfo' => $listenInfo,
        ]);
    }
}
