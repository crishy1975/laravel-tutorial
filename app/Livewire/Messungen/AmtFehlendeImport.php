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

    public function render()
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
