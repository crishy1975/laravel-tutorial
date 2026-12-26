<?php
// PFAD: app/Livewire/Messungen/AnlagenGebaeude.php

namespace App\Livewire\Messungen;

use App\Models\Adresse;
use App\Models\Gebaeude;
use App\Models\GebaeudeAnlage;
use App\Models\Impianto;
use App\Services\AnlagenZuordnung;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Anlagen mit Gebäuden verknüpfen: Vorschläge bestätigen oder Gebäude selbst suchen */
#[Layout('layouts.app')]
class AnlagenGebaeude extends Component
{
    use WithPagination;

    private const PRO_SEITE = 25;

    protected $paginationTheme = 'bootstrap';

    #[Url(except: 'offen')]
    public string $ansicht = 'offen';       // offen | ohne | verknuepft | alle

    #[Url(except: '')]
    public string $suche = '';

    /** Gewählter Vorschlag je Anlage: k<Kodex> => Gebäude-ID */
    public array $wahl = [];

    /** Anlage, für die gerade ein Gebäude gesucht wird */
    public string $sucheFuer = '';
    public string $gebaeudeSuche = '';

    public function updated($feld): void
    {
        if (in_array($feld, ['ansicht', 'suche'], true)) {
            $this->resetPage();
            $this->sucheFuer = '';
        }
    }

    public function zeige(string $ansicht): void
    {
        $this->ansicht = $ansicht;
        $this->sucheFuer = '';
        $this->resetPage();
    }

    public function verknuepfen(string $kodex, int $gebaeudeId): void
    {
        $ok = app(AnlagenZuordnung::class)->verknuepfen($kodex, $gebaeudeId);

        $ok ? session()->flash('success', "Anlage $kodex verknüpft.")
            : session()->flash('error', "Anlage $kodex ist nicht aktiv, oder es gibt sie oder das Gebäude nicht mehr.");
        $this->sucheFuer = '';
        $this->gebaeudeSuche = '';
        unset($this->wahl["k$kodex"]);
    }

    /** Die Vorschläge der angezeigten Seite übernehmen, mit der jeweils gewählten Auswahl */
    public function seiteUebernehmen(array $kodexe): void
    {
        $zuordnung = app(AnlagenZuordnung::class);
        $n = 0;
        foreach ($this->daten($zuordnung)['zeilen'] as $z) {
            $kodex = (string) $z['anlage']->Feld_a;
            if (! $z['gebaeude'] && $z['treffer'] && in_array($kodex, array_map('strval', $kodexe), true)) {
                $id = (int) ($this->wahl["k$kodex"] ?? 0) ?: $z['treffer'][0]['id'];
                $n += $zuordnung->verknuepfen($kodex, $id) ? 1 : 0;
                unset($this->wahl["k$kodex"]);
            }
        }
        $this->resetPage();
        session()->flash('success', "$n Anlage(n) verknüpft.");
    }

    public function loesen(string $kodex): void
    {
        app(AnlagenZuordnung::class)->loesen($kodex);
        session()->flash('success', "Verknüpfung der Anlage $kodex gelöst.");
    }

    public function sucheOeffnen(string $kodex): void
    {
        $this->sucheFuer = $this->sucheFuer === $kodex ? '' : $kodex;
        $this->gebaeudeSuche = '';
    }

    /** Alle eindeutigen Vorschläge der aktuellen Liste auf einmal */
    public function alleEindeutigen(): void
    {
        $zuordnung = app(AnlagenZuordnung::class);
        $daten = $this->daten($zuordnung);
        $jetzt = now();
        $neu = [];
        foreach ($daten['zeilen'] as $z) {
            if (! $z['gebaeude'] && $z['eindeutig']) {
                $neu[] = [
                    'kodex' => (string) $z['anlage']->Feld_a, 'gebaeude_id' => $z['treffer'][0]['id'],
                    'created_at' => $jetzt, 'updated_at' => $jetzt,
                ];
            }
        }
        foreach (array_chunk($neu, 500) as $teil) {
            GebaeudeAnlage::upsert($teil, ['kodex'], ['gebaeude_id', 'updated_at']);
        }
        $this->resetPage();
        session()->flash('success', count($neu) . ' Anlage(n) verknüpft.');
    }

    /** Alle aktiven Anlagen mit Verknüpfung oder Vorschlägen, gefiltert nach Suche */
    private function daten(AnlagenZuordnung $zuordnung): array
    {
        $gebaeude = Gebaeude::query()->toBase()
            ->get(['id', 'codex', 'gebaeude_name', 'strasse', 'hausnummer', 'intern', 'plz', 'wohnort', 'postadresse_id', 'rechnungsempfaenger_id'])
            ->keyBy('id');
        $adressen = Adresse::query()->toBase()->pluck('name', 'id');
        foreach ($gebaeude as $g) {
            $g->weitere_namen = trim(($adressen[$g->postadresse_id] ?? '') . ' ' . ($adressen[$g->rechnungsempfaenger_id] ?? ''));
        }
        $links = GebaeudeAnlage::query()->toBase()->pluck('gebaeude_id', 'kodex');

        $anlagen = Impianto::query()->toBase()
            ->where('Feld_x', '1')
            ->orderBy('Feld_i')->orderBy('Feld_m')->orderBy('Feld_n')->orderBy('Feld_a')
            ->get(['Feld_a', 'Feld_h', 'Feld_i', 'Feld_l', 'Feld_m', 'Feld_n', 'Feld_o', 'Feld_p', 'Feld_q', 'Feld_t', 'Feld_u', 'Feld_v', 'Feld_w', 'Feld_y']);

        [$verknuepft, $offen] = $anlagen->partition(fn ($a) => $gebaeude->has($links[$a->Feld_a] ?? 0));
        $wieAndere = $verknuepft
            ->mapWithKeys(fn ($a) => [AnlagenZuordnung::namensSchluessel($a) => (int) $links[$a->Feld_a]])->all();
        $vorschlaege = $zuordnung->vorschlaege($offen, $gebaeude, $wieAndere);

        $worte = preg_split('/\s+/', mb_strtolower(trim($this->suche)), -1, PREG_SPLIT_NO_EMPTY);
        $zeilen = [];
        foreach ($anlagen as $a) {
            $g = $gebaeude->get($links[$a->Feld_a] ?? 0);
            $text = mb_strtolower(implode(' ', [
                $a->Feld_a, $a->Feld_w, $a->Feld_o, $a->Feld_m, $a->Feld_l, $a->Feld_n, $a->Feld_i, $a->Feld_h,
                $g?->codex, $g?->gebaeude_name,
            ]));
            foreach ($worte as $wort) {
                if (! str_contains($text, $wort)) {
                    continue 2;
                }
            }
            $v = $vorschlaege[(string) $a->Feld_a] ?? ['treffer' => [], 'eindeutig' => false];
            $zeilen[] = ['anlage' => $a, 'gebaeude' => $g, 'treffer' => $v['treffer'], 'eindeutig' => $v['eindeutig']];
        }

        return ['zeilen' => $zeilen, 'gebaeude' => $gebaeude];
    }

    private function gebaeudeTreffer()
    {
        $worte = preg_split('/\s+/', trim($this->gebaeudeSuche), -1, PREG_SPLIT_NO_EMPTY);
        if ($this->sucheFuer === '' || mb_strlen(implode('', $worte)) < 2) {
            return collect();
        }

        $query = Gebaeude::query();
        foreach ($worte as $wort) {
            $muster = '%' . addcslashes($wort, '%_\\') . '%';
            $query->where(function ($q) use ($muster) {
                foreach (['codex', 'gebaeude_name', 'strasse', 'hausnummer', 'wohnort'] as $feld) {
                    $q->orWhere($feld, 'like', $muster);
                }
            });
        }

        return $query->orderBy('strasse')->orderBy('hausnummer')->limit(15)
            ->get(['id', 'codex', 'gebaeude_name', 'strasse', 'hausnummer', 'intern', 'plz', 'wohnort']);
    }

    public function render()
    {
        $daten = $this->daten(app(AnlagenZuordnung::class));
        $gruppen = [
            'offen'      => array_filter($daten['zeilen'], fn ($z) => ! $z['gebaeude'] && $z['treffer']),
            'ohne'       => array_filter($daten['zeilen'], fn ($z) => ! $z['gebaeude'] && ! $z['treffer']),
            'verknuepft' => array_filter($daten['zeilen'], fn ($z) => (bool) $z['gebaeude']),
            'alle'       => $daten['zeilen'],
        ];
        $liste = array_values($gruppen[$this->ansicht] ?? $gruppen['offen']);
        $seite = min($this->getPage(), max(1, (int) ceil(count($liste) / self::PRO_SEITE)));

        return view('livewire.messungen.anlagen-gebaeude', [
            'zeilen'    => new LengthAwarePaginator(
                array_slice($liste, ($seite - 1) * self::PRO_SEITE, self::PRO_SEITE),
                count($liste), self::PRO_SEITE, $seite, ['path' => request()->url()]
            ),
            'anzahl'    => array_map('count', $gruppen),
            'eindeutig' => count(array_filter($gruppen['offen'], fn ($z) => $z['eindeutig'])),
            'alleGebaeude' => $daten['gebaeude'],
            'gefunden'  => $this->gebaeudeTreffer(),
        ]);
    }
}
