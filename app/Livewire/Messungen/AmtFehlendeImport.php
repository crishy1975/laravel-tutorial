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

    public $datei = null;
    public ?int $jahr = null;
    public ?string $stand = null;      // Y-m-d, Stand der Amt-Liste
    public ?string $dateiname = null;

    public array $rows = [];
    public array $hinweise = [];
    public ?string $errorMessage = null;
    public ?string $erfolg = null;

    // Vorschau-Filter
    public string $ansicht = 'alle';   // alle | messen | export | pruefen | ohne_anlage

    public function mount(): void
    {
        $this->jahr = (int) date('Y');
    }

    public function updatedDatei(): void
    {
        $this->reset(['rows', 'hinweise', 'errorMessage', 'erfolg']);

        if (!$this->datei) {
            return;
        }

        $ext = strtolower($this->datei->getClientOriginalExtension());
        if (!in_array($ext, ['xls', 'xlsx', 'csv'], true)) {
            $this->errorMessage = 'Bitte eine XLS-, XLSX- oder CSV-Datei auswählen.';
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
            $svc = app(AmtFehlendeService::class);
            $result = $svc->parse($this->datei->getRealPath(), $this->dateiname);

            if (empty($result['rows'])) {
                $this->errorMessage = implode(' ', $result['fehler']) ?: 'Keine Anlagen in der Datei gefunden.';
                return;
            }

            if ($result['jahr']) {
                $this->jahr = $result['jahr'];
            }
            $this->stand = $result['stand'] ?? now()->format('Y-m-d');
            $this->hinweise = $result['fehler'];
            $this->rows = $svc->abgleichen($result['rows'], (int) $this->jahr);
        } catch (\Throwable $e) {
            Log::error('AmtFehlendeImport: Datei konnte nicht gelesen werden', ['msg' => $e->getMessage()]);
            $this->errorMessage = 'Datei konnte nicht gelesen werden: ' . $e->getMessage();
        }
    }

    /**
     * Jahr geändert → Abgleich mit Messungen dieses Jahres neu berechnen.
     */
    public function updatedJahr(): void
    {
        if (!empty($this->rows) && $this->jahr) {
            $this->rows = app(AmtFehlendeService::class)->abgleichen($this->rows, (int) $this->jahr);
        }
    }

    public function speichern(): void
    {
        $this->errorMessage = null;

        if (empty($this->rows)) {
            $this->errorMessage = 'Keine Daten zum Übernehmen.';
            return;
        }
        if (!$this->jahr || $this->jahr < 2000 || $this->jahr > 2100) {
            $this->errorMessage = 'Bitte ein gültiges Jahr angeben.';
            return;
        }

        try {
            $anzahl = app(AmtFehlendeService::class)->speichern(
                (int) $this->jahr,
                $this->rows,
                $this->stand ?: null,
                (string) $this->dateiname
            );
            $this->erfolg = "{$anzahl} fehlende Anlagen für {$this->jahr} übernommen. Die Hinweise erscheinen jetzt in der Anlagenliste.";
            $this->reset(['datei', 'rows', 'hinweise']);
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
        $this->reset(['datei', 'rows', 'hinweise', 'errorMessage', 'erfolg', 'dateiname']);
    }

    /**
     * Kategorie pro Zeile (gleiche Logik wie Hinweis in der Anlagenliste,
     * vereinfacht ohne Listen-Stand-Vergleich bei "pruefen").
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
            $exp = \Carbon\Carbon::createFromFormat('d.m.Y', $r['exportiert_am'])->startOfDay();
            if ($exp->lte(\Carbon\Carbon::parse($stand)->startOfDay())) {
                return 'pruefen';
            }
        }
        return 'nachgereicht';
    }

    public function render()
    {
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

        return view('livewire.messungen.amt-fehlende-import', [
            'zaehler'    => $zaehler,
            'sichtbar'   => $sichtbar,
            'listenInfo' => $this->jahr ? AmtFehlend::listenInfo((int) $this->jahr) : null,
        ]);
    }
}
