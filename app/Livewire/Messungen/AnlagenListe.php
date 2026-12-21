<?php
// app/Livewire/Messungen/AnlagenListe.php

namespace App\Livewire\Messungen;

use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Layout;
use App\Models\Impianto;
use App\Models\Messung;
use App\Models\AmtFehlend;
use Illuminate\Support\Facades\DB;
use App\Services\GrenzwertService;
use Carbon\Carbon;

#[Layout('layouts.app')]
class AnlagenListe extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    // Filter
    public $filterKodex = '';
    public $filterBeschreibung = '';   // sucht in Feld_w (Name Aufstellungsort)
    public $filterStrasse = '';        // sucht in Feld_m/Feld_l (Straße Aufstellungsort DE/IT)
    public $filterOrt = '';            // sucht in Feld_i/Feld_h (Gemeinde Aufstellungsort DE/IT)
    public $filterHersteller = '';     // sucht in Feld_y (Hersteller Kessel)
    public $filterGemessen = '';
    public $filterExportStatus = '';   // '' | '1' (exportiert) | '0' (nicht exportiert)
    public $filterAmt = '';            // Amt-Liste fehlende: '' | fehlt | messen | export | pruefen | nachgereicht | nicht
    public $filterBemerkung = '';      // Kurz-Bemerkung: '' = alle, '__leer__' = ohne, sonst genauer Wert
    public $filterStatus = '1';        // Anlagen-Status (Feld_x): '1'=aktiv, '4'=stillgelegt, '5'=abmontiert, ''=alle. Default: nur aktive
    public $filterJahr;

    // Multi-Select für Amt-Export
    public array $selectedAnlagen = [];   // Array von Kodex-Werten (Feld_a)
    public bool $selectAllOnPage = false; // "Alle auf dieser Seite"-Toggle
    public string $bulkBemerkung = '';    // Bemerkung für alle ausgewählten Anlagen setzen

    // Event-Listener (Modal-Refresh nach Export)
    protected $listeners = ['messungen-exported' => 'refreshAfterExport'];

    // Sortierung
    public $sortField = 'Feld_i';
    public $sortDirection = 'asc';

    // Modal: Neue Messung
    public $showMessungModal = false;
    public $selectedAnlage = null;
    public $letzteMessung = null;
    public $modalError = null;
    public $messung = [
        'cMIS_STADIO' => '1',
        'cMIS_DATA2' => '',
        'cMIS_ORA' => '',
        'cMIS_COMBUSTIBILE' => 'FUEL_NAT_GAS',
        'cMIS_OSSIGENO' => '',
        'cMIS_ANIDRIDE_CARBONICA' => '',
        'cMIS_MONOSSSIDO' => '',
        'cMIS_BIOSSIDO_AZOTO' => '',
        'cMIS_T_GAS_COMB' => '',
        'cMIS_T_ARIA_COMB' => '',
        'cMIS_T_LIQ_CONV' => '',
        'cMIS_PERD_FUMI' => '',
        'cMIS_IND_OPACITA' => '0',
        'cMIS_TRACCE_OLEO' => '1',
    ];
    public $grenzwerte = null;

    protected $queryString = [
        'filterKodex' => ['except' => ''],
        'filterBeschreibung' => ['except' => ''],
        'filterStrasse' => ['except' => ''],
        'filterOrt' => ['except' => ''],
        'filterHersteller' => ['except' => ''],
        'filterGemessen' => ['except' => ''],
        'filterExportStatus' => ['except' => ''],
        'filterAmt' => ['except' => ''],
        'filterBemerkung' => ['except' => ''],
        'filterStatus' => ['except' => '1'],
        'filterJahr' => ['except' => ''],
    ];

    // Brennstoff-Mapping
    public const BRENNSTOFFE = [
        'FUEL_LIGHT_OIL' => ['nr' => 1, 'text' => 'Heizöl/gasolio'],
        'FUEL_HEAVY_OIL' => ['nr' => 1, 'text' => 'Heizöl/gasolio'],
        'FUEL_NAT_GAS'   => ['nr' => 3, 'text' => 'Erdgas/metano'],
        'FUEL_PROPANE'   => ['nr' => 6, 'text' => 'Flüssiggas/gas liquido'],
        'FUEL_BUTANE'    => ['nr' => 6, 'text' => 'Flüssiggas/gas liquido'],
        'FUEL_PELLETS'   => ['nr' => 4, 'text' => 'Pellets'],
        'FUEL_WOOD'      => ['nr' => 5, 'text' => 'Holz/legna'],
    ];

    public function mount()
    {
        if (!request()->hasAny([
            'filterKodex',
            'filterBeschreibung',
            'filterStrasse',
            'filterOrt',
            'filterHersteller',
            'filterGemessen',
            'filterExportStatus',
            'filterAmt',
            'filterBemerkung',
            'filterStatus',
            'filterJahr',
            'page',
        ])) {
            $saved = session('anlagen_filter', []);
            if (!empty($saved)) {
                $this->filterKodex = $saved['filterKodex'] ?? '';
                $this->filterBeschreibung = $saved['filterBeschreibung'] ?? '';
                $this->filterStrasse = $saved['filterStrasse'] ?? '';
                $this->filterOrt = $saved['filterOrt'] ?? '';
                $this->filterHersteller = $saved['filterHersteller'] ?? '';
                $this->filterGemessen = $saved['filterGemessen'] ?? '';
                $this->filterExportStatus = $saved['filterExportStatus'] ?? '';
                $this->filterAmt = $saved['filterAmt'] ?? '';
                $this->filterBemerkung = $saved['filterBemerkung'] ?? '';
                $this->filterStatus = $saved['filterStatus'] ?? '1';
                $this->filterJahr = $saved['filterJahr'] ?? date('Y');
                $this->sortField = $saved['sortField'] ?? 'Feld_i';
                $this->sortDirection = $saved['sortDirection'] ?? 'asc';
            } else {
                $this->filterJahr = date('Y');
            }
        } else {
            $this->filterJahr = $this->filterJahr ?: date('Y');
        }
    }

    private function saveToSession(): void
    {
        session(['anlagen_filter' => [
            'filterKodex' => $this->filterKodex,
            'filterBeschreibung' => $this->filterBeschreibung,
            'filterStrasse' => $this->filterStrasse,
            'filterOrt' => $this->filterOrt,
            'filterHersteller' => $this->filterHersteller,
            'filterGemessen' => $this->filterGemessen,
            'filterExportStatus' => $this->filterExportStatus,
            'filterAmt' => $this->filterAmt,
            'filterBemerkung' => $this->filterBemerkung,
            'filterStatus' => $this->filterStatus,
            'filterJahr' => $this->filterJahr,
            'sortField' => $this->sortField,
            'sortDirection' => $this->sortDirection,
        ]]);
    }

    public function applyFilters()
    {
        $this->resetPage();
        $this->saveToSession();
        $this->syncSelectAllOnPage();
    }

    public function updatingFilterKodex()       { }
    public function updatingFilterBeschreibung() { }
    public function updatingFilterStrasse()      { }
    public function updatingFilterOrt()          { }
    public function updatingFilterHersteller()   { }
    public function updatingFilterGemessen()     { }
    public function updatingFilterExportStatus() { }
    public function updatingFilterStatus()       { }
    public function updatingFilterAmt()          { }

    public function sortBy($field)
    {
        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = 'asc';
        }
        $this->saveToSession();
    }

    public function resetFilters()
    {
        $this->filterKodex = '';
        $this->filterBeschreibung = '';
        $this->filterStrasse = '';
        $this->filterOrt = '';
        $this->filterHersteller = '';
        $this->filterGemessen = '';
        $this->filterExportStatus = '';
        $this->filterAmt = '';
        $this->filterBemerkung = '';
        $this->filterStatus = '1';
        $this->filterJahr = date('Y');
        $this->resetPage();
        $this->saveToSession();
    }

    // ========== Kurz-Bemerkung ==========

    /**
     * Bemerkung normalisieren: trimmen, max. 5 Zeichen, leer → null.
     */
    protected function normalisiereBemerkung($wert): ?string
    {
        $b = mb_substr(trim((string) $wert), 0, 5);
        return $b === '' ? null : $b;
    }

    /**
     * Bemerkung einer Anlage direkt aus der Liste speichern (Inline-Feld).
     */
    public function setBemerkung($kodex, $wert): void
    {
        DB::table((new Impianto)->getTable())
            ->where('Feld_a', $kodex)
            ->update(['bemerkung' => $this->normalisiereBemerkung($wert)]);
    }

    /**
     * Bemerkung für alle ausgewählten Anlagen setzen (leer = löschen).
     */
    public function setBemerkungFuerAuswahl(): void
    {
        if (empty($this->selectedAnlagen)) {
            return;
        }
        $wert = $this->normalisiereBemerkung($this->bulkBemerkung);

        $n = DB::table((new Impianto)->getTable())
            ->whereIn('Feld_a', $this->selectedAnlagen)
            ->update(['bemerkung' => $wert]);

        session()->flash('success', $wert === null
            ? "Bemerkung bei {$n} Anlage(n) gelöscht."
            : "Bemerkung „{$wert}“ bei {$n} Anlage(n) gesetzt.");
        $this->bulkBemerkung = '';
    }

    /**
     * ALLE Bemerkungen bei allen Anlagen löschen.
     */
    public function alleBemerkungenLoeschen(): void
    {
        $n = DB::table((new Impianto)->getTable())
            ->whereNotNull('bemerkung')
            ->update(['bemerkung' => null]);

        $this->filterBemerkung = '';
        $this->resetPage();
        $this->saveToSession();

        session()->flash('success', "Bemerkungen bei {$n} Anlage(n) gelöscht.");
    }

    /**
     * Anzahl Anlagen mit Bemerkung (für Button/Bestätigung).
     */
    public function getAnzahlBemerkungenProperty(): int
    {
        return DB::table((new Impianto)->getTable())
            ->whereNotNull('bemerkung')
            ->where('bemerkung', '!=', '')
            ->count();
    }

    /**
     * Alle vorhandenen Kürzel (für das Filter-Dropdown).
     */
    public function getBemerkungenProperty(): array
    {
        return DB::table((new Impianto)->getTable())
            ->whereNotNull('bemerkung')
            ->where('bemerkung', '!=', '')
            ->distinct()
            ->orderBy('bemerkung')
            ->pluck('bemerkung')
            ->all();
    }

    // ========== Amt-Export ==========

    /**
     * Öffnet das Amt-Export-Modal (via Event).
     * Wenn Anlagen ausgewählt sind, werden deren letzte Messungen im Jahr ermittelt
     * und als explizite ID-Liste ans Modal übergeben.
     */
    public function openAmtExport()
    {
        if (empty($this->selectedAnlagen)) {
            session()->flash('error', 'Bitte mindestens eine Anlage auswählen.');
            return;
        }

        // Letzte Messung STUFE 1 pro ausgewählter Anlage im filterJahr ermitteln
        $messungIds = $this->getLetzteMessungIdsForSelectedAnlagen();

        if (empty($messungIds)) {
            session()->flash('error', 'Die ausgewählten Anlagen haben keine Messung Stufe 1 im Jahr ' . $this->filterJahr . '.');
            return;
        }

        // Hinweis: Anlagen mit Messungen, aber ohne Stufe 1 (werden nicht exportiert)
        $ohneStufe1 = $this->getAnlagenOhneStufe1();
        if (!empty($ohneStufe1)) {
            session()->flash('error', 'Ohne Messung Stufe 1 (werden NICHT exportiert): ' . implode(', ', $ohneStufe1));
        }

        $this->dispatch('open-amt-export-modal',
            jahr: (int) $this->filterJahr,
            messungIds: $messungIds
        )->to('messungen.amt-export');
    }

    /**
     * Ermittelt pro ausgewählter Anlage die ID der letzten Messung STUFE 1 im filterJahr.
     * Ans Amt geht nur Stufe 1 – eine Messung pro Anlage (letzte nach Datum + Uhrzeit).
     *
     * @return array<int, int>
     */
    protected function getLetzteMessungIdsForSelectedAnlagen(): array
    {
        if (empty($this->selectedAnlagen)) {
            return [];
        }

        $ids = [];
        foreach ($this->selectedAnlagen as $kodex) {
            $msg = Messung::where('cIM_CODICE', $kodex)
                ->whereRaw("RIGHT(cMIS_DATA, 4) = ?", [$this->filterJahr])
                ->where('cMIS_STADIO', '1')
                ->orderByRaw("STR_TO_DATE(cMIS_DATA, '%d%m%Y') DESC")
                ->orderBy('cMIS_ORA', 'desc')
                ->orderBy('id', 'desc')
                ->first();

            if ($msg) {
                $ids[] = (int) $msg->id;
            }
        }
        return $ids;
    }

    /**
     * Ausgewählte Anlagen, die im filterJahr Messungen haben, aber keine Stufe 1.
     *
     * @return array<int, string>
     */
    protected function getAnlagenOhneStufe1(): array
    {
        $ohne = [];
        foreach ($this->selectedAnlagen as $kodex) {
            $basis = Messung::where('cIM_CODICE', $kodex)
                ->whereRaw("RIGHT(cMIS_DATA, 4) = ?", [$this->filterJahr]);
            if ((clone $basis)->exists() && !(clone $basis)->where('cMIS_STADIO', '1')->exists()) {
                $ohne[] = $kodex;
            }
        }
        return $ohne;
    }

    /**
     * Toggle: alle Anlagen auf der aktuellen Seite auswählen/abwählen.
     */
    public function updatedSelectAllOnPage($value)
    {
        $pageKodexe = collect($this->anlagen->items())->pluck('Feld_a')->map(fn($k) => (string) $k)->all();

        if ($value) {
            // hinzufügen
            $this->selectedAnlagen = array_values(array_unique(array_merge($this->selectedAnlagen, $pageKodexe)));
        } else {
            // entfernen
            $this->selectedAnlagen = array_values(array_diff($this->selectedAnlagen, $pageKodexe));
        }
    }

    /**
     * Synct den "Alle auswählen"-Header-Toggle beim Seitenwechsel.
     */
    public function updatedPage()
    {
        $this->syncSelectAllOnPage();
    }

    /**
     * Nach manueller Einzel-Auswahl/Abwahl den Header-Toggle synchron halten.
     */
    public function updatedSelectedAnlagen(): void
    {
        $this->syncSelectAllOnPage();
    }

    protected function syncSelectAllOnPage(): void
    {
        $pageKodexe = collect($this->anlagen->items())->pluck('Feld_a')->map(fn($k) => (string) $k)->all();
        if (empty($pageKodexe)) {
            $this->selectAllOnPage = false;
            return;
        }
        $this->selectAllOnPage = count(array_diff($pageKodexe, $this->selectedAnlagen)) === 0;
    }

    /**
     * Auswahl leeren.
     */
    public function clearSelection(): void
    {
        $this->selectedAnlagen = [];
        $this->selectAllOnPage = false;
    }

    /**
     * Alle Anlagen (über alle Seiten) auswählen, die aktuell gefiltert sind.
     */
    public function selectAllFiltered(): void
    {
        $allKodexe = $this->getFilteredQuery()
            ->pluck('Feld_a')
            ->map(fn($k) => (string) $k)
            ->all();
        $this->selectedAnlagen = array_values(array_unique($allKodexe));
    }

    /**
     * Wird nach erfolgreichem Export aufgerufen (vom AmtExport-Component).
     */
    public function refreshAfterExport()
    {
        $this->selectedAnlagen = [];
        $this->selectAllOnPage = false;
        $this->resetPage();
    }

    // ========== Modal: Neue Messung ==========

    public function openMessungModal($anlageKodex)
    {
        $this->selectedAnlage = Impianto::where('Feld_a', $anlageKodex)->first();
        
        if (!$this->selectedAnlage) {
            return;
        }

        $this->letzteMessung = null;

        // Messung-Daten zurücksetzen
        $this->messung = [
            'cMIS_STADIO' => '1',
            'cMIS_DATA2' => now('Europe/Rome')->format('d.m.Y'),
            'cMIS_ORA' => now('Europe/Rome')->format('H:i'),
            'cMIS_COMBUSTIBILE' => 'FUEL_NAT_GAS',
            'cMIS_OSSIGENO' => '',
            'cMIS_ANIDRIDE_CARBONICA' => '',
            'cMIS_MONOSSSIDO' => '',
            'cMIS_BIOSSIDO_AZOTO' => '',
            'cMIS_T_GAS_COMB' => '',
            'cMIS_T_ARIA_COMB' => '',
            'cMIS_T_LIQ_CONV' => '60',
            'cMIS_PERD_FUMI' => '',
            'cMIS_IND_OPACITA' => '0',
            'cMIS_TRACCE_OLEO' => '1',
        ];
        
        $this->grenzwerte = null;
        $this->showMessungModal = true;
    }

    public function openMessungModalMitLetzer($anlageKodex)
    {
        $this->selectedAnlage = Impianto::where('Feld_a', $anlageKodex)->first();
        
        if (!$this->selectedAnlage) {
            return;
        }

        // Letzte Messung dieser Anlage im aktuellen Jahr laden
        $this->letzteMessung = Messung::where('cIM_CODICE', $anlageKodex)
            ->whereRaw("RIGHT(cMIS_DATA, 4) = ?", [$this->filterJahr])
            ->orderByRaw("STR_TO_DATE(cMIS_DATA, '%d%m%Y') DESC")
            ->orderBy('cMIS_ORA', 'desc')
            ->orderBy('id', 'desc')
            ->first();

        if (!$this->letzteMessung) {
            return;
        }

        // Werte aus letzter Messung übernehmen
        $this->messung = [
            'cMIS_STADIO' => $this->letzteMessung->cMIS_STADIO ?? '1',
            'cMIS_DATA2' => $this->letzteMessung->cMIS_DATA2 ?? now('Europe/Rome')->format('d.m.Y'),
            'cMIS_ORA' => $this->letzteMessung->cMIS_ORA ?? now('Europe/Rome')->format('H:i'),
            'cMIS_COMBUSTIBILE' => $this->letzteMessung->cMIS_COMBUSTIBILE ?? 'FUEL_NAT_GAS',
            'cMIS_OSSIGENO' => $this->letzteMessung->cMIS_OSSIGENO ?? '',
            'cMIS_ANIDRIDE_CARBONICA' => $this->letzteMessung->cMIS_ANIDRIDE_CARBONICA ?? '',
            'cMIS_MONOSSSIDO' => $this->letzteMessung->cMIS_MONOSSSIDO ?? '',
            'cMIS_BIOSSIDO_AZOTO' => $this->letzteMessung->cMIS_BIOSSIDO_AZOTO ?? '',
            'cMIS_T_GAS_COMB' => $this->letzteMessung->cMIS_T_GAS_COMB ?? '',
            'cMIS_T_ARIA_COMB' => $this->letzteMessung->cMIS_T_ARIA_COMB ?? '',
            'cMIS_T_LIQ_CONV' => $this->letzteMessung->cMIS_T_LIQ_CONV ?? '',
            'cMIS_PERD_FUMI' => $this->letzteMessung->cMIS_PERD_FUMI ?? '',
            'cMIS_IND_OPACITA' => $this->letzteMessung->cMIS_IND_OPACITA ?? '0',
            'cMIS_TRACCE_OLEO' => $this->letzteMessung->cMIS_TRACCE_OLEO ?? '1',
        ];
        
        $this->grenzwerte = null;
        $this->berechneGrenzwerte();
        $this->showMessungModal = true;
    }

    public function closeMessungModal()
    {
        $this->showMessungModal = false;
        $this->selectedAnlage = null;
        $this->letzteMessung = null;
        $this->messung = [];
        $this->grenzwerte = null;
        $this->modalError = null;
    }

    public function updatedMessung($value, $key)
    {
        // Grenzwerte berechnen wenn relevante Werte geändert werden
        if (in_array($key, ['cMIS_MONOSSSIDO', 'cMIS_BIOSSIDO_AZOTO', 'cMIS_IND_OPACITA', 'cMIS_TRACCE_OLEO', 'cMIS_COMBUSTIBILE'])) {
            $this->berechneGrenzwerte();
        }
    }

    protected function berechneGrenzwerte()
    {
        if (!$this->selectedAnlage) {
            return;
        }

        $brennstoff = $this->messung['cMIS_COMBUSTIBILE'] ?? 'FUEL_NAT_GAS';
        $leistung = (int) ($this->selectedAnlage->Feld_ab ?? 0);
        $baujahr = (int) ($this->selectedAnlage->Feld_z ?? 2000);
        $co = (int) ($this->messung['cMIS_MONOSSSIDO'] ?? 0);
        $nox = (int) ($this->messung['cMIS_BIOSSIDO_AZOTO'] ?? 0);
        $russ = (int) ($this->messung['cMIS_IND_OPACITA'] ?? 0);
        $oelspuren = ($this->messung['cMIS_TRACCE_OLEO'] ?? '1') === '0'; // '0' = Ja = true

        // GrenzwertService nutzen
        $service = new GrenzwertService();
        $service->pruefeGrenzwerte($brennstoff, $baujahr, $leistung, $co, $nox, $russ, $oelspuren);
        $result = $service->getResult();

        // Grenzwerte-Info holen
        $grenzwertInfo = GrenzwertService::getGrenzwerteInfo($brennstoff, $baujahr, $leistung);

        // Für die Anzeige im Modal aufbereiten
        $this->grenzwerte = [
            'co' => [
                'grenzwert' => $result['maxCo'],
                'status' => $result['coUeberschritten'] ? 'rot' : ($co > $result['maxCo'] * 0.8 ? 'gelb' : 'gruen'),
            ],
            'nox' => [
                'grenzwert' => $result['maxNoX'],
                'status' => $result['noxUeberschritten'] ? 'rot' : ($nox > $result['maxNoX'] * 0.8 ? 'gelb' : 'gruen'),
            ],
            'russ' => [
                'grenzwert' => $result['maxSoot'],
                'status' => $result['russUeberschritten'] ? 'rot' : 'gruen',
            ],
            'oel' => [
                'grenzwert' => 0,
                'status' => $result['oelspurenUeberschritten'] ? 'rot' : 'gruen',
            ],
        ];
    }

    public function saveMessung()
    {
        $this->modalError = null;
        
        // Validierung (Livewire-required-Check + Amt-Validierung)
        $this->validate([
            'messung.cMIS_STADIO' => 'required|integer|min:1',
            'messung.cMIS_DATA2' => 'required',
            'messung.cMIS_COMBUSTIBILE' => 'required',
        ], [
            'messung.cMIS_STADIO.required' => 'Stadio ist erforderlich.',
            'messung.cMIS_STADIO.min' => 'Stadio muss mindestens 1 sein (Stadio 0 wird vom Land nicht gelesen).',
            'messung.cMIS_STADIO.integer' => 'Stadio muss eine ganze Zahl sein.',
            'messung.cMIS_DATA2.required' => 'Datum ist erforderlich.',
            'messung.cMIS_COMBUSTIBILE.required' => 'Brennstoff ist erforderlich.',
        ]);

        // Amt-Validierung: alle Messfelder müssen vollständig und im Bereich sein
        $formErrors = app(\App\Services\AmtExportService::class)->validateForForm($this->messung);
        if (!empty($formErrors)) {
            $this->modalError = 'Daten unvollständig oder außerhalb der Bereiche. Speichern nicht möglich.';
            return;
        }

        if (!$this->selectedAnlage) {
            $this->modalError = 'Keine Anlage ausgewählt.';
            return;
        }

        try {
            // Datum konvertieren
            $datumParts = explode('.', $this->messung['cMIS_DATA2'] ?? '');
            $dateDMY = '';
            if (count($datumParts) === 3) {
                $dateDMY = $datumParts[0] . $datumParts[1] . $datumParts[2];
            }

            // Brennstoff-Info
            $fuelInfo = self::BRENNSTOFFE[$this->messung['cMIS_COMBUSTIBILE'] ?? 'FUEL_NAT_GAS'] ?? self::BRENNSTOFFE['FUEL_NAT_GAS'];

            // Komma zu Punkt konvertieren für Dezimalwerte
            $dezimalFelder = ['cMIS_OSSIGENO', 'cMIS_ANIDRIDE_CARBONICA', 'cMIS_PERD_FUMI', 
                              'cMIS_T_GAS_COMB', 'cMIS_T_ARIA_COMB', 'cMIS_T_LIQ_CONV'];
            foreach ($dezimalFelder as $feld) {
                if (isset($this->messung[$feld])) {
                    $this->messung[$feld] = str_replace(',', '.', $this->messung[$feld]);
                }
            }

            // Ganzzahl-Felder runden (max 3 Stellen)
            $intFelder = ['cMIS_MONOSSSIDO', 'cMIS_BIOSSIDO_AZOTO', 'cMIS_T_GAS_COMB', 'cMIS_T_ARIA_COMB', 'cMIS_T_LIQ_CONV'];
            foreach ($intFelder as $feld) {
                if (isset($this->messung[$feld]) && $this->messung[$feld] !== '') {
                    $this->messung[$feld] = (string) round((float) $this->messung[$feld]);
                }
            }

            // Grenzwerte berechnen für Ergebnis
            $this->berechneGrenzwerte();
            $esito = '1'; // Standard: positiv
            if ($this->grenzwerte) {
                if (($this->grenzwerte['co']['status'] ?? '') === 'rot' ||
                    ($this->grenzwerte['nox']['status'] ?? '') === 'rot' ||
                    ($this->grenzwerte['russ']['status'] ?? '') === 'rot' ||
                    ($this->grenzwerte['oel']['status'] ?? '') === 'rot') {
                    $esito = '0'; // negativ
                }
            }

            // Daten für Speicherung
            $data = [
                'cIM_CODICE' => $this->selectedAnlage->Feld_a,
                'cIM_NAME' => $this->selectedAnlage->Feld_w ?? '',
                'cMIS_TIPO' => '001',
                'cMIS_STADIO' => $this->messung['cMIS_STADIO'] ?? '1',
                'cMIS_DATA' => $dateDMY,
                'cMIS_DATA2' => $this->messung['cMIS_DATA2'] ?? '',
                'cMIS_ORA' => $this->messung['cMIS_ORA'] ?? '',
                'strEsito' => $esito,
                'cMIS_COMBUSTIBILE' => $this->messung['cMIS_COMBUSTIBILE'] ?? 'FUEL_NAT_GAS',
                'cMIS_COMBUSTIBILE_N' => $fuelInfo['nr'],
                'cMIS_COMBUSTIBILE_P' => $fuelInfo['text'],
                'cMIS_OSSIGENO' => $this->messung['cMIS_OSSIGENO'] ?? '',
                'cMIS_ANIDRIDE_CARBONICA' => $this->messung['cMIS_ANIDRIDE_CARBONICA'] ?? '',
                'cMIS_MONOSSSIDO' => $this->messung['cMIS_MONOSSSIDO'] ?? '',
                'cMIS_BIOSSIDO_AZOTO' => $this->messung['cMIS_BIOSSIDO_AZOTO'] ?? '',
                'cMIS_T_GAS_COMB' => $this->messung['cMIS_T_GAS_COMB'] ?? '',
                'cMIS_T_ARIA_COMB' => $this->messung['cMIS_T_ARIA_COMB'] ?? '',
                'cMIS_T_LIQ_CONV' => $this->messung['cMIS_T_LIQ_CONV'] ?? '',
                'cMIS_PERD_FUMI' => $this->messung['cMIS_PERD_FUMI'] ?? '',
                'cMIS_IND_OPACITA' => $this->messung['cMIS_IND_OPACITA'] ?? '0',
                'cMIS_TRACCE_OLEO' => $this->messung['cMIS_TRACCE_OLEO'] ?? '1',
                'boilerYear' => $this->selectedAnlage->Feld_z ?? '',
                'boilerPower' => $this->selectedAnlage->Feld_ab ?? '',
                'codeInImpianti' => 1,
            ];

            // Update wenn bestehende Messung, sonst Create
            if ($this->letzteMessung) {
                $gespeichert = $this->letzteMessung;
                $gespeichert->update($data);
                $message = 'Messung wurde aktualisiert.';
            } else {
                $gespeichert = Messung::create($data);
                $message = 'Messung wurde erstellt.';
            }
            $message = trim($message . ' ' . $gespeichert->speicherHinweis());

            $this->closeMessungModal();
            session()->flash('success', $message);
            
        } catch (\Exception $e) {
            $this->modalError = 'Fehler beim Speichern: ' . $e->getMessage();
        }
    }

    // ========== Properties ==========

    /**
     * Baut die gefilterte Anlagen-Query (ohne Sortierung/Paginierung).
     * Wird von getAnlagenProperty() und selectAllFiltered() genutzt.
     */
    protected function getFilteredQuery()
    {
        $query = Impianto::query();

        // Kodex
        if ($this->filterKodex) {
            $query->where('Feld_a', 'like', "%{$this->filterKodex}%");
        }

        // Name Aufstellungsort (Feld_w)
        if ($this->filterBeschreibung) {
            $query->where('Feld_w', 'like', "%{$this->filterBeschreibung}%");
        }

        // Straße Aufstellungsort: DE (Feld_m) oder IT (Feld_l)
        if ($this->filterStrasse) {
            $query->where(function ($q) {
                $q->where('Feld_m', 'like', "%{$this->filterStrasse}%")
                  ->orWhere('Feld_l', 'like', "%{$this->filterStrasse}%");
            });
        }

        // Gemeinde Aufstellungsort: DE (Feld_i) oder IT (Feld_h)
        if ($this->filterOrt) {
            $query->where(function ($q) {
                $q->where('Feld_i', 'like', "%{$this->filterOrt}%")
                  ->orWhere('Feld_h', 'like', "%{$this->filterOrt}%");
            });
        }

        // Hersteller Kessel (Feld_y)
        if ($this->filterHersteller) {
            $query->where('Feld_y', 'like', "%{$this->filterHersteller}%");
        }

        // Anlagen-Status (Feld_x): 1=aktiv, 4=stillgelegt, 5=abmontiert
        // Leerer Wert = alle Status anzeigen. Default '1' zeigt nur aktive.
        if ($this->filterStatus !== '' && $this->filterStatus !== null) {
            $query->where('Feld_x', $this->filterStatus);
        }

        // Messung ja/nein
        if ($this->filterGemessen === '1') {
            $query->mitMessungImJahr((int) $this->filterJahr);
        } elseif ($this->filterGemessen === '0') {
            $query->ohneMessungImJahr((int) $this->filterJahr);
        }

        // Export-Status: wirkt über Messungen im filterJahr
        if ($this->filterExportStatus === '1') {
            // Exportiert: mindestens eine Messung im Jahr wurde ans Amt geschickt
            $query->whereHas('messungen', function ($q) {
                $q->whereRaw("RIGHT(cMIS_DATA, 4) = ?", [$this->filterJahr])
                  ->whereNotNull('exported_at');
            });
        } elseif ($this->filterExportStatus === '0') {
            // Nicht exportiert: KEINE Messung im Jahr wurde ans Amt geschickt
            // (Anlage muss aber eine Messung im Jahr haben — sonst wäre sie
            // trivial "nicht exportiert" und würde die Liste überfluten)
            $query->whereHas('messungen', function ($q) {
                $q->whereRaw("RIGHT(cMIS_DATA, 4) = ?", [$this->filterJahr]);
            })->whereDoesntHave('messungen', function ($q) {
                $q->whereRaw("RIGHT(cMIS_DATA, 4) = ?", [$this->filterJahr])
                  ->whereNotNull('exported_at');
            });
        }

        // Kurz-Bemerkung
        if ($this->filterBemerkung === '__leer__') {
            $query->where(fn($q) => $q->whereNull('bemerkung')->orWhere('bemerkung', ''));
        } elseif ($this->filterBemerkung !== '' && $this->filterBemerkung !== null) {
            $query->where('bemerkung', $this->filterBemerkung);
        }

        // Amt-Liste "fehlende Messungen"
        $this->applyAmtFilter($query);

        return $query;
    }

    /**
     * Filter auf die Amt-Liste "fehlende Messungen" des filterJahr.
     * Logik identisch zu AmtFehlend::hinweis():
     *   messen       = auf Liste, keine eigene Messung im Jahr
     *   export       = auf Liste, gemessen, nichts exportiert
     *   pruefen      = auf Liste, exportiert, aber nur bis zum Listen-Stand
     *   nachgereicht = auf Liste, nach dem Listen-Stand exportiert
     */
    protected function applyAmtFilter($query): void
    {
        if ($this->filterAmt === '' || $this->filterAmt === null) {
            return;
        }

        $jahr = (int) $this->filterJahr;
        $jahrStr = (string) $jahr;
        $codes = AmtFehlend::where('jahr', $jahr)->pluck('anlagencode')->all();
        $norm = DB::raw(AmtFehlend::sqlNormalisiert('Feld_a'));

        if ($this->filterAmt === 'nicht') {
            if (!empty($codes)) {
                $query->whereNotIn($norm, $codes);
            }
            return;
        }

        // Alle anderen Varianten: nur Anlagen auf der Amt-Liste
        $query->whereIn($norm, !empty($codes) ? $codes : ['__keine__']);

        $stand = AmtFehlend::where('jahr', $jahr)->value('listen_stand');
        $standDatum = $stand ? \Carbon\Carbon::parse($stand)->format('Y-m-d') : null;

        $imJahr = fn($q) => $q->whereRaw('RIGHT(cMIS_DATA, 4) = ?', [$jahrStr]);

        switch ($this->filterAmt) {
            case 'messen':
                $query->ohneMessungImJahr($jahr);
                break;

            case 'export':
                $query->whereHas('messungen', $imJahr)
                      ->whereDoesntHave('messungen', fn($q) => $imJahr($q)->whereNotNull('exported_at'));
                break;

            case 'pruefen':
                $query->whereHas('messungen', fn($q) => $imJahr($q)->whereNotNull('exported_at'));
                if ($standDatum) {
                    $query->whereDoesntHave('messungen', fn($q) => $imJahr($q)
                        ->whereNotNull('exported_at')
                        ->whereRaw('DATE(exported_at) > ?', [$standDatum]));
                }
                break;

            case 'nachgereicht':
                if ($standDatum) {
                    $query->whereHas('messungen', fn($q) => $imJahr($q)
                        ->whereNotNull('exported_at')
                        ->whereRaw('DATE(exported_at) > ?', [$standDatum]));
                } else {
                    $query->whereHas('messungen', fn($q) => $imJahr($q)->whereNotNull('exported_at'));
                }
                break;

            // 'fehlt' = alle auf der Liste → keine weitere Einschränkung
        }
    }

    public function getAnlagenProperty()
    {
        return $this->getSortierteQuery()->paginate(25);
    }

    /**
     * Gefilterte + sortierte Query (gemeinsam für Liste und Excel-Export).
     */
    protected function getSortierteQuery()
    {
        $query = $this->getFilteredQuery();

        // Sortierung (Whitelist, da sortField vom Client kommt)
        $erlaubt = ['Feld_a', 'Feld_w', 'Feld_i', 'Feld_m', 'Feld_n', 'Feld_y', 'Feld_z', 'Feld_ab', 'bemerkung'];
        $feld = in_array($this->sortField, $erlaubt, true) ? $this->sortField : 'Feld_i';
        $dir = $this->sortDirection === 'desc' ? 'desc' : 'asc';

        if ($feld === 'bemerkung') {
            // Anlagen ohne Bemerkung immer ans Ende
            $query->orderByRaw("(bemerkung IS NULL OR bemerkung = '') ASC")
                  ->orderBy('bemerkung', $dir)
                  ->orderBy('Feld_i', 'asc');
        } else {
            $query->orderBy($feld, $dir);
        }

        // Sekundäre Sortierung nach Straße + Hausnummer
        if ($this->sortField !== 'Feld_m') {
            $query->orderBy('Feld_m', 'asc');
        }
        if ($this->sortField !== 'Feld_n') {
            $query->orderBy('Feld_n', 'asc');
        }

        return $query;
    }

    // ========== Excel-Export (wie Filter) ==========

    /**
     * Lädt die aktuell gefilterten Anlagen (alle Seiten, gleiche Sortierung) als Excel-Datei.
     */
    public function exportXls()
    {
        $jahr = (int) $this->filterJahr;
        $anlagen = $this->getSortierteQuery()->get();

        if ($anlagen->isEmpty()) {
            session()->flash('error', 'Keine Anlagen für den Export (Filter prüfen).');
            return null;
        }

        // --- Messungen des Jahres für alle Anlagen in EINER Abfrage (pro 1000 Kodexe) ---
        $letzte = [];       // Kodex → letzte Messung im Jahr
        $exportiert = [];   // Kodex → zuletzt exportierte Messung im Jahr
        foreach ($anlagen->pluck('Feld_a')->chunk(1000) as $codes) {
            $messungen = Messung::whereIn('cIM_CODICE', $codes->all())
                ->whereRaw('RIGHT(cMIS_DATA, 4) = ?', [(string) $jahr])
                ->orderByRaw("STR_TO_DATE(cMIS_DATA, '%d%m%Y') ASC")
                ->orderBy('cMIS_ORA')
                ->orderBy('id')
                ->get();
            foreach ($messungen as $m) {
                $k = (string) $m->cIM_CODICE;
                $letzte[$k] = $m; // aufsteigend sortiert → letzte gewinnt
                if ($m->exported_at && (!isset($exportiert[$k]) || $m->exported_at > $exportiert[$k]->exported_at)) {
                    $exportiert[$k] = $m;
                }
            }
        }

        $amtMap = AmtFehlend::mapFuerJahr($jahr);
        $statusText = ['1' => 'aktiv', '4' => 'stillgelegt', '5' => 'abmontiert'];

        // --- Tabelle aufbauen ---
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Anlagen ' . $jahr);

        $kopf = [
            'Kodex', 'Bem.', 'Aufstellungsort', 'Gemeinde', 'Straße', 'Nr.', 'Betreiber',
            'Hersteller', 'Baujahr', 'kW', 'Status',
            "Messung {$jahr}", 'Stadio', 'Brennstoff', 'CO mg/m³', 'NOx mg/m³', 'Ergebnis',
            'Exportiert am', 'Amt-Hinweis', 'Letzte Messung laut Amt',
        ];
        $sheet->fromArray($kopf, null, 'A1');

        $zeile = 2;
        foreach ($anlagen as $a) {
            $k = (string) $a->Feld_a;
            $m = $letzte[$k] ?? null;
            $e = $exportiert[$k] ?? null;
            $amtEintrag = $amtMap->get(AmtFehlend::normalisiereCode($a->Feld_a));
            $hinweis = AmtFehlend::hinweis($amtEintrag, $m, $e);

            $werte = [
                $k,
                (string) ($a->bemerkung ?? ''),
                $a->Feld_w,
                $a->Feld_i,
                $a->Feld_m,
                (string) $a->Feld_n,
                $a->Feld_o,
                $a->Feld_y,
                $a->Feld_z,
                $a->Feld_ab,
                $statusText[(string) $a->Feld_x] ?? $a->Feld_x,
                $m?->cMIS_DATA2,
                $m?->cMIS_STADIO,
                $m?->cMIS_COMBUSTIBILE_P,
                $m && $m->cMIS_MONOSSSIDO !== '' ? (int) $m->cMIS_MONOSSSIDO : null,
                $m && $m->cMIS_BIOSSIDO_AZOTO !== '' ? (int) $m->cMIS_BIOSSIDO_AZOTO : null,
                $m ? ($m->strEsito === '1' ? 'positiv' : ($m->strEsito === '0' ? 'negativ' : '')) : '',
                $e ? \Carbon\Carbon::parse($e->exported_at)->format('d.m.Y') : '',
                $hinweis['kurz'] ?? '',
                $amtEintrag?->letzte_messung_amt?->format('d.m.Y') ?? '',
            ];
            $sheet->fromArray($werte, null, 'A' . $zeile);

            // Kodex, Bemerkung, Hausnummer als Text (führende Nullen / "5" bleibt Text)
            foreach (['A' => $werte[0], 'B' => $werte[1], 'F' => $werte[5]] as $spalte => $text) {
                $sheet->setCellValueExplicit($spalte . $zeile, (string) $text, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }

            // Farben wie in der Liste
            if ($m && $m->strEsito === '0') {
                $sheet->getStyle("Q{$zeile}")->getFont()->getColor()->setRGB('C00000');
            }
            if ($hinweis) {
                $farbe = match ($hinweis['typ']) {
                    'messen'       => 'F8D7DA',
                    'export'       => 'FFF3CD',
                    'pruefen'      => 'D6D8DB',
                    default        => 'D1ECF1',
                };
                $sheet->getStyle("S{$zeile}")->getFill()
                    ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                    ->getStartColor()->setRGB($farbe);
            }
            $zeile++;
        }

        // Formatierung: Kopf fett, fixiert, Autofilter, Spaltenbreiten
        $letzteSpalte = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($kopf));
        $sheet->getStyle("A1:{$letzteSpalte}1")->getFont()->setBold(true);
        $sheet->getStyle("A1:{$letzteSpalte}1")->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setRGB('E9ECEF');
        $sheet->freezePane('B2');
        $sheet->setAutoFilter("A1:{$letzteSpalte}" . ($zeile - 1));
        for ($i = 1; $i <= count($kopf); $i++) {
            $sheet->getColumnDimension(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
        }

        // Zweites Blatt: welche Filter aktiv waren
        $info = $spreadsheet->createSheet();
        $info->setTitle('Filter');
        $info->fromArray([
            ['Erstellt', now('Europe/Rome')->format('d.m.Y H:i')],
            ['Anzahl Anlagen', $anlagen->count()],
            ['Jahr', $jahr],
            ['Kodex', $this->filterKodex],
            ['Aufstellungsort', $this->filterBeschreibung],
            ['Gemeinde', $this->filterOrt],
            ['Straße', $this->filterStrasse],
            ['Hersteller', $this->filterHersteller],
            ['Messung', ['1' => 'Ja', '0' => 'Nein'][$this->filterGemessen] ?? 'Alle'],
            ['Export', ['1' => 'Exportiert', '0' => 'Nicht exportiert'][$this->filterExportStatus] ?? 'Alle'],
            ['Status', $statusText[(string) $this->filterStatus] ?? 'Alle'],
            ['Bemerkung', $this->filterBemerkung === '__leer__' ? '(ohne)' : ($this->filterBemerkung ?: 'Alle')],
            ['Amt-Liste', $this->filterAmt ?: 'Alle'],
            ['Sortierung', $this->sortField . ' ' . $this->sortDirection],
        ], null, 'A1');
        $info->getColumnDimension('A')->setAutoSize(true);
        $info->getColumnDimension('B')->setAutoSize(true);
        $info->getStyle('A1:A14')->getFont()->setBold(true);
        $spreadsheet->setActiveSheetIndex(0);

        $dateiname = 'Anlagen_' . $jahr . '_' . now('Europe/Rome')->format('Y-m-d_Hi') . '.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save('php://output');
        }, $dateiname, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Live-Validierung der Eingaben im Messung-Modal.
     * Wird bei jeder Eingabe neu berechnet (Livewire-Computed-Property).
     * Leeres Array = alles OK → Speichern-Button aktiv.
     */
    public function getFormErrorsProperty(): array
    {
        if (!$this->showMessungModal || empty($this->messung)) {
            return [];
        }
        return app(\App\Services\AmtExportService::class)->validateForForm($this->messung);
    }

    public function getStatistikProperty()
    {
        $jahr = (int) $this->filterJahr;

        // Amt-Liste: wie viele davon sind unsere Anlagen, wie viele noch ohne Messung
        $amtCodes = AmtFehlend::where('jahr', $jahr)->pluck('anlagencode')->all();
        $amtFehlend = null;
        $amtMessen = null;
        if (!empty($amtCodes)) {
            $norm = DB::raw(AmtFehlend::sqlNormalisiert('Feld_a'));
            $amtFehlend = Impianto::whereIn($norm, $amtCodes)->count();
            $amtMessen = Impianto::whereIn($norm, $amtCodes)->ohneMessungImJahr($jahr)->count();
        }

        return [
            'total' => Impianto::count(),
            'mitMessung' => Impianto::mitMessungImJahr($jahr)->count(),
            'ohneMessung' => Impianto::ohneMessungImJahr($jahr)->count(),
            'amtListe' => count($amtCodes),     // Einträge in der Amt-Liste
            'amtFehlend' => $amtFehlend,        // davon bei uns als Anlage vorhanden
            'amtMessen' => $amtMessen,          // davon noch ohne Messung im Jahr
        ];
    }

    public function render()
    {
        $jahr = (int) $this->filterJahr;

        return view('livewire.messungen.anlagen-liste', [
            'anlagen' => $this->anlagen,
            'statistik' => $this->statistik,
            'amtMap' => AmtFehlend::mapFuerJahr($jahr),       // Key = normalisierter Kodex
            'amtInfo' => AmtFehlend::listenInfo($jahr),
            'bemerkungen' => $this->bemerkungen,
            'anzahlBemerkungen' => $this->anzahlBemerkungen,
            'brennstoffe' => self::BRENNSTOFFE,
            'formErrors' => $this->formErrors,
        ]);
    }
}
