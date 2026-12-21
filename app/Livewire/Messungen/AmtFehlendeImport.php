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

    // Vorschau-Filter
    public string $ansicht = 'alle';    // alle | messen | export | pruefen | nachgereicht | ohne_anlage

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

    public function updatedZuordnung(): void
    {
        // Eine Spalte darf nur einem Feld gehören: zuletzt gewählte gewinnt
        $gesehen = [];
        foreach (array_reverse($this->zuordnung, true) as $feld => $idx) {
            if ($idx === '' || $idx === null) {
                continue;
            }
            if (isset($gesehen[$idx])) {
                $this->zuordnung[$feld] = '';
            }
            $gesehen[$idx] = true;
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
            $this->reset(['datei', 'eingefuegt', 'kopf', 'rohZeilen', 'zuordnung', 'rows', 'hinweise', 'zuordnungOffen']);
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

        $zaehler = ['alle' => count($this->rows), 'messen' => 0, 'export' => 0, 'pruefen' => 0, 'nachgereicht' => 0, 'ohne_anlage' => 0];
        $sichtbar = [];
        foreach ($this->rows as $r) {
            $k = self::kategorie($r, $this->stand);
            $zaehler[$k]++;
            if ($this->ansicht === 'alle' || $this->ansicht === $k) {
                $r['_kategorie'] = $k;
                $sichtbar[] = $r;
            }
        }

        // Spalten nur anzeigen, wenn die Amt-Liste sie überhaupt enthält
        $spalten = array_keys(array_filter($this->zuordnung, fn($v) => $v !== '' && $v !== null));

        return view('livewire.messungen.amt-fehlende-import', [
            'zaehler'    => $zaehler,
            'sichtbar'   => $sichtbar,
            'spalten'    => $spalten,
            'felder'     => AmtFehlendeService::FELDER,
            'zweifel'    => !empty($this->kopf) ? $svc->zweifel($this->kopf, $this->rohZeilen, $this->zuordnung) : [],
            'listenInfo' => $this->jahr ? AmtFehlend::listenInfo((int) $this->jahr) : null,
        ]);
    }
}
