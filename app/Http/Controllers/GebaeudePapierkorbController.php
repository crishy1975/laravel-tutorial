<?php
// PFAD: app/Http/Controllers/GebaeudePapierkorbController.php

namespace App\Http\Controllers;

use App\Models\Gebaeude;
use App\Services\FaelligkeitsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** Gelöschte Gebäude anzeigen und wiederherstellen (gelöscht = nur ausgeblendet, deleted_at) */
class GebaeudePapierkorbController extends Controller
{
    public function __construct(protected FaelligkeitsService $faelligkeitsService)
    {
    }

    /** Route: GET /gebaeude-papierkorb */
    public function index(Request $request)
    {
        $suche = trim((string) $request->input('suche', ''));

        $query = Gebaeude::onlyTrashed()->withCount(['timelines', 'rechnungen', 'alleDokumente as dokumente_anzahl']);
        foreach (preg_split('/\s+/', $suche, -1, PREG_SPLIT_NO_EMPTY) as $wort) {
            $muster = '%' . addcslashes($wort, '%_\\') . '%';
            $query->where(function ($q) use ($muster) {
                foreach (['codex', 'gebaeude_name', 'strasse', 'hausnummer', 'wohnort'] as $feld) {
                    $q->orWhere($feld, 'like', $muster);
                }
            });
        }
        $gebaeude = $query->orderByDesc('deleted_at')->orderByDesc('id')->paginate(50)->withQueryString();

        // Codex, den inzwischen ein anderes Gebäude trägt
        $vergeben = Gebaeude::whereIn('codex', $gebaeude->getCollection()->pluck('codex')->filter()->unique())
            ->get(['id', 'codex', 'gebaeude_name'])
            ->keyBy(fn ($g) => mb_strtolower((string) $g->codex));

        return view('gebaeude.papierkorb', compact('gebaeude', 'suche', 'vergeben'));
    }

    /** Route: POST /gebaeude-papierkorb/wiederherstellen   { "ids": [1,2,3] } */
    public function wiederherstellen(Request $request)
    {
        $data = $request->validate([
            'ids'   => ['required', 'array', 'min:1', 'max:5000'],
            'ids.*' => ['integer'],
        ], ['ids.required' => 'Bitte mindestens ein Gebäude auswählen.']);

        $anzahl = 0;
        foreach (Gebaeude::onlyTrashed()->whereIn('id', $data['ids'])->get() as $g) {
            $geloeschtAm = $g->deleted_at?->format('d.m.Y');
            if (! $g->restore()) {
                continue;
            }
            $anzahl++;

            // Beides ist Beiwerk: Ein Fehler hier darf das Wiederherstellen nicht abbrechen
            try {
                $this->faelligkeitsService->aktualisiereGebaeude($g);
                $g->notizHinzufuegen("Gebäude wiederhergestellt (gelöscht am $geloeschtAm).");
            } catch (\Throwable $e) {
                Log::warning('Gebäude-Papierkorb: Nacharbeit fehlgeschlagen', ['gebaeude_id' => $g->id, 'error' => $e->getMessage()]);
            }
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'anzahl' => $anzahl]);
        }

        return back()->with('success', $anzahl === 1 ? '1 Gebäude wiederhergestellt.' : "$anzahl Gebäude wiederhergestellt.");
    }
}
