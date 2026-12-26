<?php
// ═══════════════════════════════════════════════════════════════════════════════
// ZIEL: app/Http/Controllers/ReinigungsplanungController.php  (komplett ersetzen)
//
// ⭐ FaelligkeitsService wird NICHT bei index() aufgerufen –
//    faellig / datum_faelligkeit / letzter_termin kommen aus der DB.
//    Der Service läuft nur bei markErledigt() (Timeline-Eintrag).
//
// ⭐ Status "Angekündigt" (angekuendigt_am / angekuendigt_fuer)
// ⭐ Interne Nr. (intern) mit ±-Korrektur
// ⭐ NEU: Filterlogik zentral in buildQuery() – genutzt von
//         index(), export(), drucken() und ids() ("alle Seiten auswählen")
// ⭐ NEU: Filter "rechnung" = fehlt_aktuell (Rechnung Vorjahre, keine im akt. Jahr)
//         bzw. "ausgeblendet" (Flag rechnung_suche_ausblenden)
// ⭐ NEU: setRechnungAusblenden() – Flag einzeln/mehrfach setzen
// ⭐ NEU: drucken() – Druckliste mit aktuellem Filter + Sortierung,
//         mit Platz für Korrekturen (Name, Intern, Handy)
// ═══════════════════════════════════════════════════════════════════════════════

namespace App\Http\Controllers;

use App\Models\Gebaeude;
use App\Models\Textvorschlag;
use App\Models\Tour;
use App\Models\User;
use App\Services\AnlagenZuordnung;
use App\Services\FaelligkeitsService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

class ReinigungsplanungController extends Controller
{
    protected const SESSION_KEY = 'reinigungsplanung_filter';

    protected const FILTER_KEYS = ['codex', 'gebaeude', 'monat', 'tour', 'status', 'datum', 'person', 'rechnung', 'messung'];

    public function __construct(
        protected FaelligkeitsService $faelligkeitsService,
        protected AnlagenZuordnung $anlagenZuordnung,
    ) {}

    // ═══════════════════════════════════════════════════════════════════════
    // ÜBERSICHT
    // ═══════════════════════════════════════════════════════════════════════

    /**
     * Reinigungsplanung-Übersicht mit Filtern
     */
    public function index(Request $request)
    {
        // Wenn clear_filter gesetzt → Session löschen und redirect
        if ($request->has('clear_filter')) {
            $request->session()->forget(self::SESSION_KEY);
            return redirect()->route('reinigungsplanung.index');
        }

        // Filter aus Request (→ Session speichern) oder aus Session
        if ($request->hasAny(self::FILTER_KEYS)) {
            $filters = [];
            foreach (self::FILTER_KEYS as $key) {
                $filters[$key] = $request->input($key, '');
            }
            $request->session()->put(self::SESSION_KEY, $filters);
        } else {
            $filters = $this->filtersAusSession($request);
        }

        // Filter-Werte für die View
        $filterCodex    = $filters['codex'] ?? '';
        $filterGebaeude = $filters['gebaeude'] ?? '';
        $filterMonat    = $filters['monat'] ?? '';
        $filterTour     = $filters['tour'] ?? '';
        $filterStatus   = $filters['status'] ?? '';
        $filterDatum    = $filters['datum'] ?? '';
        $filterPerson   = $filters['person'] ?? '';
        $filterRechnung = $filters['rechnung'] ?? '';   // ⭐ NEU
        $filterMessung  = $filters['messung'] ?? '';    // ⭐ NEU: Messung heuer

        // ── Statistik (gleiche Filter, aber OHNE Status) ──────────────────
        $statsBase = $this->buildQuery(array_merge($filters, ['status' => '']));

        $stats = [
            'gesamt'       => (clone $statsBase)->count(),
            'offen'        => $this->buildQuery(array_merge($filters, ['status' => 'offen']))->count(),
            'angekuendigt' => $this->buildQuery(array_merge($filters, ['status' => 'angekuendigt']))->count(),
            'erledigt'     => $this->buildQuery(array_merge($filters, ['status' => 'erledigt']))->count(),
            // ⭐ NEU
            'nicht_erreicht' => $this->buildQuery(array_merge($filters, ['status' => 'nicht_erreicht']))->count(),
            'gemeldet'       => $this->buildQuery(array_merge($filters, ['status' => 'gemeldet']))->count(),
        ];

        // Anzahl offener Meldungen (unabhängig vom Filter) für den Button
        $meldungenOffen = Gebaeude::whereNotNull('nicht_erreicht_am')->whereNull('gemeldet_am')->count();

        // ── Liste (mit Status-Filter) ──────────────────────────────────────
        $perPage  = 20;
        $gebaeude = $this->buildQuery($filters)
            ->with(['touren'])
            ->sortByAddress()
            ->paginate($perPage)
            ->appends($filters);

        // Attribute für View (aus DB-Feldern, KEIN Service-Aufruf!)
        $gebaeude->getCollection()->transform(fn ($g) => $this->anzeigeAttribute($g));

        $touren = Tour::orderBy('name')->get(['id', 'name', 'aktiv']);
        $users  = User::orderBy('name')->get(['id', 'name']);
        $monate = $this->monatsNamen();

        $nachrichtVorschlaege = Textvorschlag::fuerKategorie('reinigung_nachricht');

        return view('reinigungsplanung.index', compact(
            'gebaeude',
            'touren',
            'users',
            'monate',
            'stats',
            'filterCodex',
            'filterGebaeude',
            'filterMonat',
            'filterTour',
            'filterStatus',
            'filterDatum',
            'filterPerson',
            'filterRechnung',
            'filterMessung',
            'nachrichtVorschlaege',
            'meldungenOffen'
        ));
    }

    /**
     * ⭐ NEU: Status "nicht erreicht" setzen / entfernen (einzeln oder mehrere)
     *
     * JSON: { "ids": [1,2,3], "aktiv": 1|0 }
     * Beim Entfernen wird auch "gemeldet" zurückgesetzt.
     *
     * Route: POST /reinigungsplanung/nicht-erreicht
     */
    public function setNichtErreicht(Request $request)
    {
        $data = $request->validate([
            'ids'   => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'aktiv' => ['required', 'boolean'],
        ]);

        $query = Gebaeude::whereIn('id', $data['ids']);

        // Jedes Gebäude einzeln und "atomar" ändern: Nur wer die Änderung
        // tatsächlich durchführt, schreibt ins Protokoll (verhindert doppelte
        // Einträge bei Doppelklick / gleichzeitigen Anfragen).
        if ($data['aktiv']) {
            $betroffen = (clone $query)->whereNull('nicht_erreicht_am')->get()
                ->filter(fn ($g) => Gebaeude::whereKey($g->id)
                    ->whereNull('nicht_erreicht_am')
                    ->update(['nicht_erreicht_am' => now()]) === 1);
        } else {
            $betroffen = (clone $query)->where(function ($q) {
                $q->whereNotNull('nicht_erreicht_am')->orWhereNotNull('gemeldet_am');
            })->get()
                ->filter(fn ($g) => Gebaeude::whereKey($g->id)
                    ->where(fn ($q) => $q->whereNotNull('nicht_erreicht_am')->orWhereNotNull('gemeldet_am'))
                    ->update(['nicht_erreicht_am' => null, 'gemeldet_am' => null]) === 1);
        }

        // ⭐ Vermerk im Protokoll
        foreach ($betroffen as $g) {
            if ($data['aktiv']) {
                $text = 'Kunde nicht erreicht – Überprüfung und Reinigung konnten nicht durchgeführt werden.';
                if ($g->angekuendigt_fuer) {
                    $text .= "\nAngekündigt für: " . $g->angekuendigt_fuer->format('d.m.Y');
                }
            } else {
                $text = $g->gemeldet_am
                    ? 'Markierung „nicht erreicht“ und „an Gemeinde gemeldet“ entfernt.'
                    : 'Markierung „nicht erreicht“ entfernt.';
            }
            $this->protokoll($g, $text);
        }

        return response()->json(['ok' => true, 'anzahl' => $betroffen->count()]);
    }

    /**
     * ⭐ NEU: Gebäude aus der Rechnungs-Suche ausblenden / wieder anzeigen
     *
     * JSON: { "ids": [1,2,3], "aktiv": 1|0 }
     *
     * Route: POST /reinigungsplanung/rechnung-ausblenden
     */
    public function setRechnungAusblenden(Request $request)
    {
        $data = $request->validate([
            'ids'   => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'aktiv' => ['required', 'boolean'],
        ]);

        $aktiv = (bool) $data['aktiv'];

        // Nur Gebäude, bei denen sich wirklich etwas ändert (→ Protokoll)
        $betroffen = Gebaeude::whereIn('id', $data['ids'])
            ->where(function ($q) use ($aktiv) {
                $aktiv
                    ? $q->where('rechnung_suche_ausblenden', false)->orWhereNull('rechnung_suche_ausblenden')
                    : $q->where('rechnung_suche_ausblenden', true);
            })
            ->get();

        Gebaeude::whereIn('id', $betroffen->pluck('id'))
            ->update(['rechnung_suche_ausblenden' => $aktiv]);

        foreach ($betroffen as $g) {
            $this->protokoll($g, $aktiv
                ? 'Aus der Rechnungs-Suche (Vorjahre ja, aktuelles Jahr nein) ausgeblendet.'
                : 'Wieder in der Rechnungs-Suche angezeigt.');
        }

        return response()->json(['ok' => true, 'anzahl' => $betroffen->count()]);
    }

    /**
     * ⭐ NEU: Alle Gebäude-IDs zum aktuellen Filter (alle Seiten).
     *
     * Für "Alle X Gebäude auf allen Seiten auswählen" in der Bulk-Leiste.
     * Nutzt exakt dieselben Filter wie die Liste (aus der Session).
     *
     * Route: GET /reinigungsplanung/ids
     */
    public function ids(Request $request)
    {
        $filters = $this->filtersAusSession($request);

        $ids = $this->buildQuery($filters)
            ->sortByAddress()
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->values();

        return response()->json([
            'ok'    => true,
            'count' => $ids->count(),
            'ids'   => $ids,
        ]);
    }

    // ═══════════════════════════════════════════════════════════════════════
    // AKTIONEN
    // ═══════════════════════════════════════════════════════════════════════

    /**
     * Schnell-Aktion: Als erledigt markieren (Timeline-Eintrag erstellen)
     *
     * ⭐ HIER wird der FaelligkeitsService aufgerufen - nur bei Änderungen!
     */
    public function markErledigt(Request $request, int $gebaeudeId)
    {
        $gebaeude = Gebaeude::findOrFail($gebaeudeId);

        $data = $request->validate([
            'datum'     => ['nullable', 'date'],
            'bemerkung' => ['nullable', 'string', 'max:500'],
            'person_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $datum = isset($data['datum']) ? Carbon::parse($data['datum']) : now();

        $user = User::find($data['person_id']);

        $gebaeude->timelines()->create([
            'datum'       => $datum,
            'bemerkung'   => $data['bemerkung'] ?? 'Reinigung durchgeführt',
            'person_id'   => $data['person_id'],
            'person_name' => $user->name,
        ]);

        // Gebäude aktualisieren + Ankündigung zurücksetzen
        $updateData = [
            'letzter_termin'    => $datum,
            'angekuendigt_fuer' => null,
            'angekuendigt_am'   => null,
            'nicht_erreicht_am' => null,   // ⭐ NEU: Status zurücksetzen
            'gemeldet_am'       => null,
        ];

        // rechnung_schreiben = true (nur wenn FatturaPA-Profil vorhanden)
        if ($gebaeude->fattura_profile_id) {
            $updateData['rechnung_schreiben'] = true;
        }

        $gebaeude->update($updateData);

        $this->faelligkeitsService->aktualisiereGebaeude($gebaeude);

        if ($request->expectsJson()) {
            return response()->json([
                'ok'      => true,
                'message' => 'Reinigung wurde eingetragen.',
            ]);
        }

        return back()->with('success', 'Reinigung für ' . ($gebaeude->gebaeude_name ?: $gebaeude->codex) . ' eingetragen.');
    }

    /**
     * Gebäude als angekündigt markieren / Markierung entfernen
     *
     * JSON: { "angekuendigt": 1|0, "termin": "YYYY-MM-DD"|null }
     */
    public function setAngekuendigt(Request $request, int $gebaeude)
    {
        $g = Gebaeude::findOrFail($gebaeude);

        $data = $request->validate([
            'angekuendigt' => ['required', 'boolean'],
            'termin'       => ['nullable', 'date'],
            'quelle'       => ['nullable', 'in:sms,whatsapp,manuell'],
        ]);

        $warAngekuendigt = $g->angekuendigt_am !== null;

        if ($data['angekuendigt']) {
            $g->update([
                'angekuendigt_fuer' => $data['termin'] ?? null,
                'angekuendigt_am'   => now(),
            ]);

            // ⭐ Vermerk im Protokoll
            $wege = ['sms' => 'per SMS', 'whatsapp' => 'per WhatsApp', 'manuell' => 'manuell markiert'];
            $text = 'Reinigung angekündigt – ' . ($wege[$data['quelle'] ?? 'manuell'] ?? 'manuell markiert');
            if (!empty($data['termin'])) {
                $text .= "\nTermin: " . Carbon::parse($data['termin'])->format('d.m.Y');
            }
            $this->protokoll($g, $text);
        } else {
            $g->update([
                'angekuendigt_fuer' => null,
                'angekuendigt_am'   => null,
            ]);

            if ($warAngekuendigt) {
                $this->protokoll($g, 'Ankündigung entfernt.');
            }
        }

        return response()->json([
            'ok'           => true,
            'angekuendigt' => (bool) $data['angekuendigt'],
        ]);
    }

    /**
     * ⭐ Vermerk im Protokoll (Aktivitäten) des Gebäudes.
     * Nutzt dieselbe Notiz-Funktion wie der "Notiz"-Button.
     * Ein Fehler bricht die eigentliche Aktion nicht ab.
     */
    protected function protokoll(Gebaeude $g, string $text): void
    {
        try {
            $g->notizHinzufuegen($text);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Reinigungsplanung: Protokoll-Vermerk fehlgeschlagen', [
                'gebaeude_id' => $g->id,
                'error'       => $e->getMessage(),
            ]);
        }
    }

    /**
     * ⭐ NEU: Neue Tour schnell anlegen (aus der Bulk-Leiste)
     *
     * JSON: { "name": "Tour Leifers" }
     * Existiert bereits eine Tour mit gleichem Namen, wird diese zurückgegeben.
     *
     * Route: POST /reinigungsplanung/tour-neu
     */
    public function tourAnlegen(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
        ], [
            'name.required' => 'Bitte einen Namen für die Tour angeben.',
        ]);

        $name = trim($data['name']);

        // Doppelte Namen vermeiden (Groß-/Kleinschreibung egal)
        $vorhanden = Tour::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
        if ($vorhanden) {
            return response()->json([
                'ok'        => true,
                'id'        => $vorhanden->id,
                'name'      => $vorhanden->name,
                'vorhanden' => true,
            ]);
        }

        $tour = new Tour();
        $tour->name  = $name;
        $tour->aktiv = true;
        $tour->save();

        return response()->json([
            'ok'        => true,
            'id'        => $tour->id,
            'name'      => $tour->name,
            'vorhanden' => false,
        ], 201);
    }

    /**
     * Interne Nr. setzen oder schnell um ±1 korrigieren
     *
     * JSON: { "delta": 1 | -1 }  oder  { "intern": "3a" | null }
     */
    public function setIntern(Request $request, int $gebaeude)
    {
        $g = Gebaeude::findOrFail($gebaeude);

        $data = $request->validate([
            'delta'  => ['nullable', 'integer', 'in:-1,1'],
            'intern' => ['nullable', 'string', 'max:20'],
        ]);

        if (isset($data['delta'])) {
            $neu = $this->internVerschieben($g->intern, (int) $data['delta']);
        } else {
            $neu = isset($data['intern']) ? trim($data['intern']) : null;
        }

        $g->update(['intern' => ($neu === '' ? null : $neu)]);

        return response()->json([
            'ok'     => true,
            'intern' => $g->intern,
        ]);
    }

    /**
     * Zahl in der internen Nr. um $delta verschieben.
     *
     * - leer + "+"  → "1"
     * - "3"  ± 1    → "4" / "2"
     * - "3a" ± 1    → "4a" / "2a"
     * - kleiner als 1 wird nicht unterschritten
     * - ohne Zahl ("A") → unverändert
     */
    protected function internVerschieben(?string $intern, int $delta): ?string
    {
        $intern = trim((string) $intern);

        if ($intern === '') {
            return $delta > 0 ? '1' : null;
        }

        if (preg_match('/^(\D*)(\d+)(.*)$/', $intern, $m)) {
            $zahl = max(1, (int) $m[2] + $delta);
            return $m[1] . $zahl . $m[3];
        }

        return $intern;
    }

    // ═══════════════════════════════════════════════════════════════════════
    // EXPORT
    // ═══════════════════════════════════════════════════════════════════════

    /**
     * Export als CSV (gleiche Filter wie die Liste)
     */
    public function export(Request $request)
    {
        $filters = $this->filtersMitQuery($request);

        $gebaeude = $this->buildQuery($filters)
            ->with(['touren'])
            ->sortByAddress()
            ->get();

        $monate      = $this->monatsNamen();
        $filterMonat = $filters['monat'] ?? '';
        $monatName   = !empty($filterMonat) && isset($monate[(int) $filterMonat]) ? $monate[(int) $filterMonat] : 'Alle';
        $filename    = 'reinigungsplanung_' . $monatName . '_' . now()->year . '.csv';

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        $callback = function () use ($gebaeude) {
            $file = fopen('php://output', 'w');

            // BOM für Excel UTF-8
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($file, ['Codex', 'Gebäude', 'Adresse', 'Intern', 'Tour(en)', 'Letzte Reinigung', 'Nächste Fälligkeit', 'Status', 'Angekündigt für', 'Messung ' . now()->year], ';');

            foreach ($gebaeude as $g) {
                $letzteReinigung     = $g->letzter_termin ? Carbon::parse($g->letzter_termin) : null;
                $naechsteFaelligkeit = $g->datum_faelligkeit ? Carbon::parse($g->datum_faelligkeit) : null;
                $istFaellig          = (bool) $g->faellig;
                $istAngekuendigt     = $istFaellig && $g->angekuendigt_am !== null;

                $status = match (true) {
                    !$istFaellig                 => 'Erledigt',
                    $g->gemeldet_am !== null       => 'Gemeldet',
                    $g->nicht_erreicht_am !== null => 'Nicht erreicht',
                    $istAngekuendigt             => 'Angekündigt',
                    default                      => 'Offen',
                };

                fputcsv($file, [
                    $g->codex,
                    $g->gebaeude_name,
                    trim($g->strasse . ' ' . $g->hausnummer . ', ' . $g->plz . ' ' . $g->wohnort),
                    $g->intern ?? '',
                    $g->touren->pluck('name')->implode(', '),
                    $letzteReinigung ? $letzteReinigung->format('d.m.Y') : '-',
                    $naechsteFaelligkeit ? $naechsteFaelligkeit->format('d.m.Y') : '-',
                    $status,
                    ($istAngekuendigt && $g->angekuendigt_fuer) ? Carbon::parse($g->angekuendigt_fuer)->format('d.m.Y') : '',
                    $this->messungText($g),
                ], ';');
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    // ═══════════════════════════════════════════════════════════════════════
    // DRUCKEN
    // ═══════════════════════════════════════════════════════════════════════

    /**
     * ⭐ Druckliste (gleiche Filter + Sortierung wie die Liste, alle Seiten)
     * mit Platz für Korrekturen von Name, Intern und Handynummer.
     *
     * Route: GET /reinigungsplanung/drucken
     */
    public function drucken(Request $request)
    {
        $filters = $this->filtersMitQuery($request);

        $gebaeude = $this->buildQuery($filters)
            ->with(['touren'])
            ->sortByAddress()
            ->get()
            ->map(fn ($g) => $this->anzeigeAttribute($g));

        $filterText = $this->filterBeschreibung($filters);

        return view('reinigungsplanung.drucken', compact('gebaeude', 'filterText'));
    }

    /**
     * Lesbare Beschreibung der aktiven Filter (für den Kopf der Druckliste)
     */
    protected function filterBeschreibung(array $f): array
    {
        $monate      = $this->monatsNamen();
        $statusNamen = [
            'offen'          => 'Offen',
            'angekuendigt'   => 'Angekündigt',
            'nicht_erreicht' => 'Nicht erreicht',
            'gemeldet'       => 'Gemeldet',
            'erledigt'       => 'Erledigt',
        ];

        $teile = [];
        if (!empty($f['monat']) && isset($monate[(int) $f['monat']])) {
            $teile[] = 'Monat: ' . $monate[(int) $f['monat']];
        }
        if (!empty($f['tour'])) {
            $teile[] = 'Tour: ' . (Tour::find($f['tour'])?->name ?? '?');
        }
        if (!empty($f['status'])) {
            $teile[] = 'Status: ' . ($statusNamen[$f['status']] ?? $f['status']);
        }
        if (!empty($f['datum'])) {
            $teile[] = 'Datum: ' . rescue(fn () => Carbon::parse($f['datum'])->format('d.m.Y'), $f['datum'], false);
        }
        if (!empty($f['person'])) {
            $teile[] = 'Wer: ' . (User::find($f['person'])?->name ?? '?');
        }
        if (!empty($f['codex'])) {
            $teile[] = 'Codex: ' . $f['codex'];
        }
        if (!empty($f['gebaeude'])) {
            $teile[] = 'Suche: ' . $f['gebaeude'];
        }
        if (($f['rechnung'] ?? '') === 'fehlt_aktuell') {
            $j = now()->year;
            $teile[] = 'Rechnung ' . ($j - 2) . '/' . ($j - 1) . ', keine ' . $j;
        } elseif (($f['rechnung'] ?? '') === 'ausgeblendet') {
            $teile[] = 'Aus Rechnungs-Suche ausgeblendet';
        }

        $messung = ['gemacht' => 'gemacht', 'fehlt' => 'fehlt noch', 'negativ' => 'negativ', 'ohne' => 'keine Anlage verknüpft'];
        if (isset($messung[$f['messung'] ?? ''])) {
            $teile[] = 'Messung ' . now()->year . ': ' . $messung[$f['messung']];
        }

        return $teile;
    }

    // ═══════════════════════════════════════════════════════════════════════
    // FILTER-LOGIK (zentral)
    // ═══════════════════════════════════════════════════════════════════════

    /**
     * Filter aus der Session (mit leeren Defaults)
     */
    protected function filtersAusSession(Request $request): array
    {
        $defaults = array_fill_keys(self::FILTER_KEYS, '');
        return array_merge($defaults, (array) $request->session()->get(self::SESSION_KEY, []));
    }

    /**
     * Session-Filter, durch Query-Parameter überschreibbar (Export / Drucken)
     */
    protected function filtersMitQuery(Request $request): array
    {
        $filters = $this->filtersAusSession($request);
        foreach (self::FILTER_KEYS as $key) {
            if ($request->has($key)) {
                $filters[$key] = $request->input($key, '');
            }
        }
        return $filters;
    }

    /**
     * Anzeige-Attribute (Status, Datumswerte, Monate) aus DB-Feldern –
     * KEIN Service-Aufruf. Genutzt von index() und drucken().
     */
    protected function anzeigeAttribute(Gebaeude $g): Gebaeude
    {
        $g->letzte_reinigung_datum = $g->letzter_termin ? Carbon::parse($g->letzter_termin) : null;
        $g->ist_erledigt           = !$g->faellig;
        $g->ist_gemeldet           = !$g->ist_erledigt && $g->gemeldet_am !== null;
        $g->ist_nicht_erreicht     = !$g->ist_erledigt && !$g->ist_gemeldet && $g->nicht_erreicht_am !== null;
        $g->ist_angekuendigt       = !$g->ist_erledigt && !$g->ist_gemeldet && !$g->ist_nicht_erreicht
                                     && $g->angekuendigt_am !== null;
        $g->naechste_faelligkeit   = $g->datum_faelligkeit ? Carbon::parse($g->datum_faelligkeit) : null;
        $g->messung = $this->anlagenZuordnung->statusJeGebaeude()[$g->id] ?? null;   // ⭐ NEU
        // ⭐ Aktive Reinigungsmonate als Liste, z.B. [3, 10]
        $g->monate_aktiv = array_values(array_filter(
            range(1, 12),
            fn ($m) => (bool) $g->{'m' . str_pad((string) $m, 2, '0', STR_PAD_LEFT)}
        ));
        return $g;
    }

    /** Messung heuer als Text für den CSV-Export */
    protected function messungText(Gebaeude $g): string
    {
        $m = $this->anlagenZuordnung->statusJeGebaeude()[$g->id] ?? null;

        return match ($m['zustand'] ?? '') {
            'gemacht'   => $m['datum'] . now()->year . ($m['negativ'] ? ' (negativ)' : ''),
            'teilweise' => $m['gemessen'] . ' von ' . $m['gesamt'] . ($m['negativ'] ? ' (negativ)' : ''),
            'fehlt'     => 'fehlt',
            default     => '',
        };
    }

    /**
     * ⭐ Baut die gefilterte Gebäude-Query (ohne Sortierung/Pagination).
     *
     * Wird von index(), export() und ids() verwendet,
     * damit überall exakt dieselben Gebäude herauskommen.
     */
    protected function buildQuery(array $f)
    {
        $query = Gebaeude::query();

        $datum  = $f['datum'] ?? '';
        $person = $f['person'] ?? '';
        $monat  = $f['monat'] ?? '';
        $codex  = $f['codex'] ?? '';
        $suche  = $f['gebaeude'] ?? '';
        $tour   = $f['tour'] ?? '';
        $status = $f['status'] ?? '';
        $rechnung = $f['rechnung'] ?? '';

        // Datum und/oder Person (über Timeline)
        if (!empty($datum) || !empty($person)) {
            $query->whereHas('timelines', function ($q) use ($datum, $person) {
                if (!empty($datum)) {
                    $q->whereDate('datum', $datum);
                }
                if (!empty($person)) {
                    $q->where('person_id', $person);
                }
            });
        }

        // Monat: nur Gebäude, die in diesem Monat aktiv sind
        if (!empty($monat) && $monat >= 1 && $monat <= 12) {
            $query->where('m' . str_pad((string) $monat, 2, '0', STR_PAD_LEFT), true);
        }

        // Codex
        if (!empty($codex)) {
            $query->where('codex', 'LIKE', '%' . $codex . '%');
        }

        // Gebäude-Name / Straße / Ort
        if (!empty($suche)) {
            $query->where(function ($q) use ($suche) {
                $q->where('gebaeude_name', 'LIKE', '%' . $suche . '%')
                  ->orWhere('strasse', 'LIKE', '%' . $suche . '%')
                  ->orWhere('wohnort', 'LIKE', '%' . $suche . '%');
            });
        }

        // Tour (Tabelle heißt "tour")
        if (!empty($tour)) {
            $query->whereHas('touren', function ($q) use ($tour) {
                $q->where('tour.id', $tour);
            });
        }

        // ⭐ NEU: Rechnung in den 2 Vorjahren, aber (noch) keine im aktuellen Jahr
        if ($rechnung === 'fehlt_aktuell') {
            $this->rechnungFehltAktuell($query);
        } elseif ($rechnung === 'ausgeblendet') {
            $query->where('rechnung_suche_ausblenden', true);
        }

        // ⭐ NEU: Messung heuer (über die verknüpften Anlagen)
        if (in_array($f['messung'] ?? '', ['gemacht', 'fehlt', 'negativ', 'ohne'], true)) {
            $this->anlagenZuordnung->filtereGebaeude($query, $f['messung']);
        }

        // Status
        $this->applyStatusFilter($query, $status);

        return $query;
    }

    /**
     * ⭐ Gebäude mit Rechnung in einem der 2 Vorjahren, aber ohne Rechnung
     * im aktuellen Jahr (2026: Rechnung 2024 oder 2025, keine 2026).
     *
     * Gezählt werden nur echte Rechnungen: keine Gutschriften, keine
     * stornierten. Entwürfe zählen mit. Gelöschte (Papierkorb) nicht.
     */
    protected function rechnungFehltAktuell($query): void
    {
        $jahr = now()->year;

        // ⭐ Manuell ausgeblendete Gebäude nicht anzeigen
        $query->where(fn ($q) => $q->where('rechnung_suche_ausblenden', false)
                                   ->orWhereNull('rechnung_suche_ausblenden'));

        $gueltig = function ($q) {
            $q->where(fn ($x) => $x->whereNull('typ_rechnung')->orWhere('typ_rechnung', '!=', 'gutschrift'))
              ->where(fn ($x) => $x->whereNull('status')->orWhere('status', '!=', 'cancelled'));
        };

        $query->whereHas('rechnungen', function ($q) use ($jahr, $gueltig) {
            $q->whereIn('jahr', [$jahr - 2, $jahr - 1]);
            $gueltig($q);
        })->whereDoesntHave('rechnungen', function ($q) use ($jahr, $gueltig) {
            $q->where('jahr', $jahr);
            $gueltig($q);
        });
    }

    /**
     * Nur Gebäude, bei denen mindestens ein Reinigungsmonat (m01–m12) gesetzt ist.
     */
    protected function mitMindestensEinemMonat($query)
    {
        return $query->where(function ($q) {
            for ($i = 1; $i <= 12; $i++) {
                $q->orWhere('m' . str_pad((string) $i, 2, '0', STR_PAD_LEFT), true);
            }
        });
    }

    /**
     * Status-Filter (offen / angekündigt / erledigt)
     *
     * - offen:          fällig, nicht angekündigt, nicht "nicht erreicht", mind. ein Monat
     * - angekuendigt:   fällig, angekündigt, nicht "nicht erreicht"
     * - nicht_erreicht: fällig, nicht erreicht, noch nicht gemeldet
     * - gemeldet:       fällig, an Gemeinde gemeldet
     * - erledigt:       nicht fällig
     */
    protected function applyStatusFilter($query, ?string $filterStatus): void
    {
        if ($filterStatus === 'offen') {
            $query->where('faellig', true)
                  ->whereNull('angekuendigt_am')
                  ->whereNull('nicht_erreicht_am');
            $this->mitMindestensEinemMonat($query);
        } elseif ($filterStatus === 'angekuendigt') {
            $query->where('faellig', true)
                  ->whereNotNull('angekuendigt_am')
                  ->whereNull('nicht_erreicht_am');
        } elseif ($filterStatus === 'nicht_erreicht') {
            $query->where('faellig', true)
                  ->whereNotNull('nicht_erreicht_am')
                  ->whereNull('gemeldet_am');
        } elseif ($filterStatus === 'gemeldet') {
            $query->where('faellig', true)->whereNotNull('gemeldet_am');
        } elseif ($filterStatus === 'erledigt') {
            $query->where('faellig', false);
        }
    }

    protected function monatsNamen(): array
    {
        return [
            1  => 'Januar',
            2  => 'Februar',
            3  => 'März',
            4  => 'April',
            5  => 'Mai',
            6  => 'Juni',
            7  => 'Juli',
            8  => 'August',
            9  => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Dezember',
        ];
    }
}
