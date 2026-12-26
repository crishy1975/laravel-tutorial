<?php
// PFAD: app/Services/AnlagenZuordnung.php

namespace App\Services;

use App\Models\Gebaeude;
use App\Models\GebaeudeAnlage;
use App\Models\Impianto;
use App\Models\Messung;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;

/**
 * Verbindet Anlagen (vom Amt) mit Gebäuden und sagt, wo heuer schon gemessen wurde.
 * Nur aktive Anlagen (Feld_x = 1) werden verknüpft. Wird eine später stillgelegt, zählt sie nicht mehr.
 * Vorschläge kommen aus Straße + Hausnummer + Ort + Name. Passt keine Adresse, zählt der Name allein. Verknüpft wird nur auf Klick.
 */
class AnlagenZuordnung
{
    /** Wörter, die in vielen Namen stehen und nichts über das Gebäude sagen */
    private const ALLGEMEIN = [
        'alto', 'adige', 'suedtirol', 'suedtiroler', 'bozen', 'bolzano', 'leifers', 'laives', 'italia', 'heizraum',
        'centro', 'zentrum', 'service', 'immobilien', 'immobiliare', 'residence', 'wohnhaus', 'wohnung', 'kessel',
        'societa', 'azienda', 'betrieb', 'coop', 'cooperativa', 'genossenschaft', 'verwaltung', 'amministrazione',
        'degli', 'delle', 'dello', 'fratelli',
    ];

    /** Ein gleicher Vorname allein ist kein Hinweis, zusammen mit dem Nachnamen schon */
    private const VORNAMEN = [
        'alessandro', 'alexander', 'alfred', 'andrea', 'andreas', 'angelo', 'anna', 'anton', 'antonio', 'barbara', 'bruno',
        'carlo', 'christian', 'christine', 'claudia', 'claudio', 'daniel', 'daniela', 'david', 'elisabeth', 'elena', 'erich',
        'ernst', 'fabio', 'florian', 'francesca', 'francesco', 'franco', 'franz', 'friedrich', 'georg', 'gerhard', 'giorgio',
        'giovanni', 'giuseppe', 'guenther', 'hans', 'heinrich', 'helmut', 'herbert', 'hubert', 'jakob', 'johann', 'johannes',
        'josef', 'karin', 'karl', 'kurt', 'laura', 'lorenzo', 'luca', 'luigi', 'manfred', 'marco', 'maria', 'mario', 'markus',
        'martha', 'martin', 'matteo', 'matthias', 'michael', 'monika', 'norbert', 'oswald', 'othmar', 'paolo', 'paul', 'peter',
        'petra', 'pietro', 'reinhard', 'renate', 'richard', 'robert', 'roberto', 'roland', 'rosa', 'rudolf', 'sandra',
        'silvia', 'simon', 'stefan', 'stefano', 'thomas', 'ulrich', 'walter', 'werner', 'wilhelm', 'wolfgang',
    ];

    /** @var array<int, array<int, array>> Jahr => Gebäude-ID => Status */
    private array $status = [];

    private array $schluessel = [];

    public function __construct(private TerminanfrageSuche $suche)
    {
    }

    // ───────────────────────── Verknüpfen ─────────────────────────

    public function verknuepfen(string $kodex, int $gebaeudeId): bool
    {
        if (! Impianto::where('Feld_a', $kodex)->where('Feld_x', '1')->exists() || ! Gebaeude::whereKey($gebaeudeId)->exists()) {
            return false;
        }
        GebaeudeAnlage::updateOrCreate(['kodex' => $kodex], ['gebaeude_id' => $gebaeudeId]);
        $this->status = [];

        return true;
    }

    public function loesen(string $kodex): void
    {
        GebaeudeAnlage::where('kodex', $kodex)->delete();
        $this->status = [];
    }

    /**
     * Verknüpfte Gebäude. Gelöschte Gebäude und stillgelegte Anlagen zählen nicht.
     *
     * @return array<string, Gebaeude> Kodex => Gebäude
     */
    public function gebaeudeJeKodex(?array $kodexe = null): array
    {
        try {
            $aktiv = Impianto::where('Feld_x', '1')
                ->when($kodexe !== null, fn ($q) => $q->whereIn('Feld_a', $kodexe))
                ->pluck('Feld_a')->map(fn ($k) => trim((string) $k))->flip();

            return GebaeudeAnlage::query()
                ->when($kodexe !== null, fn ($q) => $q->whereIn('kodex', $kodexe))
                ->with('gebaeude:id,codex,gebaeude_name,strasse,hausnummer,intern,plz,wohnort')
                ->get()
                ->filter(fn ($v) => $v->gebaeude !== null && $aktiv->has(trim((string) $v->kodex)))
                ->mapWithKeys(fn ($v) => [$v->kodex => $v->gebaeude])
                ->all();
        } catch (QueryException $e) {
            report($e); // Tabelle fehlt noch (Migration): Listen sollen trotzdem laufen

            return [];
        }
    }

    // ───────────────────────── Messung je Gebäude ─────────────────────────

    /**
     * Zustand: gemacht | teilweise | fehlt. Eine stillgelegte Anlage zählt nur, wenn sie heuer noch gemessen wurde.
     *
     * @return array<int, array{zustand:string, gesamt:int, gemessen:int, negativ:bool, datum:?string, text:string, kodexe:string[]}>
     */
    public function statusJeGebaeude(?int $jahr = null): array
    {
        $jahr ??= (int) now()->year;
        if (isset($this->status[$jahr])) {
            return $this->status[$jahr];
        }

        try {
            $links = GebaeudeAnlage::get(['kodex', 'gebaeude_id'])->groupBy('gebaeude_id');
        } catch (QueryException $e) {
            report($e);

            return $this->status[$jahr] = [];
        }
        if ($links->isEmpty()) {
            return $this->status[$jahr] = [];
        }

        $anlagen = Impianto::query()->toBase()->get(['Feld_a', 'Feld_w', 'Feld_x'])
            ->keyBy(fn ($a) => trim((string) $a->Feld_a));

        // Letzte Messung im Jahr je Anlage
        $letzte = [];
        Messung::query()->toBase()
            ->whereRaw('RIGHT(cMIS_DATA, 4) = ?', [(string) $jahr])
            ->get(['id', 'cIM_CODICE', 'cMIS_DATA', 'cMIS_ORA', 'strEsito'])
            ->each(function ($m) use (&$letzte) {
                $d = str_pad((string) $m->cMIS_DATA, 8, '0', STR_PAD_LEFT);
                $m->tag = substr($d, 0, 2) . '.' . substr($d, 2, 2) . '.';
                $m->rang = substr($d, 2, 2) . substr($d, 0, 2) . ' ' . $m->cMIS_ORA . ' ' . str_pad((string) $m->id, 10, '0', STR_PAD_LEFT);
                $k = trim((string) $m->cIM_CODICE);
                if (! isset($letzte[$k]) || $m->rang > $letzte[$k]->rang) {
                    $letzte[$k] = $m;
                }
            });

        $ergebnis = [];
        foreach ($links as $gebaeudeId => $verknuepfungen) {
            $gesamt = $gemessen = 0;
            $negativ = false;
            $neueste = null;
            $zeilen = [];
            $kodexe = [];

            foreach ($verknuepfungen as $v) {
                $kodex = trim((string) $v->kodex);
                $anlage = $anlagen->get($kodex);
                $m = $letzte[$kodex] ?? null;
                if (! $anlage || (! $m && (string) $anlage->Feld_x !== '1')) {
                    continue;
                }
                $kodexe[] = $kodex;
                $gesamt++;
                $name = $kodex . ($anlage->Feld_w ? ' ' . $anlage->Feld_w : '');

                if ($m) {
                    $gemessen++;
                    $istNegativ = (string) $m->strEsito === '0';
                    $negativ = $negativ || $istNegativ;
                    $neueste = ! $neueste || $m->rang > $neueste->rang ? $m : $neueste;
                    $zeilen[] = "$name: gemessen am {$m->tag}$jahr" . ($istNegativ ? ' (negativ)' : '');
                } else {
                    $zeilen[] = "$name: keine Messung $jahr";
                }
            }

            if ($kodexe === []) {
                continue;
            }
            $ergebnis[(int) $gebaeudeId] = [
                'zustand'  => match (true) {
                    $gemessen === $gesamt  => 'gemacht',
                    $gemessen > 0          => 'teilweise',
                    default                => 'fehlt',
                },
                'gesamt'   => $gesamt,
                'gemessen' => $gemessen,
                'negativ'  => $negativ,
                'datum'    => $neueste?->tag,
                'text'     => implode("\n", $zeilen),
                'kodexe'   => $kodexe,
            ];
        }

        return $this->status[$jahr] = $ergebnis;
    }

    /** Filter der Reinigungsliste: gemacht | fehlt | negativ | ohne */
    public function filtereGebaeude($query, string $filter): void
    {
        $status = $this->statusJeGebaeude();

        if ($filter === 'ohne') {
            $query->whereNotIn('id', array_keys($status));

            return;
        }

        $query->whereIn('id', array_keys(array_filter($status, fn ($s) => match ($filter) {
            'gemacht' => $s['zustand'] === 'gemacht',
            'fehlt'   => in_array($s['zustand'], ['fehlt', 'teilweise'], true),
            'negativ' => $s['negativ'],
            default   => true,
        })));
    }

    // ───────────────────────── Vorschläge ─────────────────────────

    /**
     * @param iterable $anlagen  Feld_a, Feld_h, Feld_i, Feld_l bis Feld_q, Feld_t bis Feld_w
     * @param iterable $gebaeude id, codex, gebaeude_name, strasse, hausnummer, intern, wohnort,
     *                           weitere_namen (Postadresse + Rechnungsempfänger, optional)
     * @param array<string, int> $wieAndere Name der Anlage (siehe namensSchluessel) => Gebäude-ID bereits verknüpfter Anlagen
     * @return array<string, array{treffer: array<int, array{id:int, punkte:int, gruende:string[]}>, eindeutig:bool}>
     */
    public function vorschlaege(iterable $anlagen, iterable $gebaeude, array $wieAndere = []): array
    {
        $gebaeude = collect($gebaeude);
        $namensIndex = null;

        // Gebäude nach Straße + Hausnummer ablegen
        $index = [];
        foreach ($gebaeude as $g) {
            [$strasse, $nummer, $zusatz] = $this->adresse((string) $g->strasse, (string) $g->hausnummer);
            $key = $this->schluessel($strasse);
            if ($key !== '' && $nummer !== '') {
                $index[$key][$nummer][] = [$g, $zusatz, TerminanfrageSuche::namensTeile((string) $g->gebaeude_name)];
            }
        }

        $ergebnis = [];
        foreach ($anlagen as $a) {
            $namen = array_unique(array_merge(
                TerminanfrageSuche::namensTeile((string) $a->Feld_w),
                TerminanfrageSuche::namensTeile((string) $a->Feld_o)
            ));

            // Deutsche und italienische Straße versuchen
            $kandidaten = [];
            foreach (array_unique([(string) $a->Feld_m, (string) $a->Feld_l]) as $text) {
                [$strasse, $nummer, $zusatz] = $this->adresse($text, (string) $a->Feld_n);
                foreach ($index[$this->schluessel($strasse)][$nummer] ?? [] as [$g, $gZusatz, $gNamen]) {
                    $kandidaten[$g->id] ??= [$g, $gZusatz === $zusatz, $gNamen];
                }
            }

            $treffer = [];
            foreach ($kandidaten as [$g, $gleicherZusatz, $gNamen]) {
                $ort = self::gleicherOrt([(string) $a->Feld_i, (string) $a->Feld_h], (string) $g->wohnort);
                if ($ort === false) {
                    continue; // gleiche Straße in einer anderen Gemeinde
                }
                $gemeinsam = array_filter(array_intersect($namen, $gNamen), fn ($n) => strlen($n) >= 4);
                $alleNamen = $gemeinsam && count(array_intersect($gNamen, $namen)) === count($gNamen);
                $haus = (bool) preg_match('/\b(kond|cond)/iu', (string) $g->gebaeude_name) || $gNamen === [];

                $treffer[] = [
                    'id'       => (int) $g->id,
                    'punkte'   => 40 + ($gleicherZusatz ? 10 : 0) + ($ort ? 5 : 0) + ($alleNamen ? 20 : ($gemeinsam ? 10 : 0)),
                    'gruende'  => array_values(array_filter([
                        $gleicherZusatz ? 'Adresse' : 'Adresse, anderer Zusatz',
                        $gemeinsam ? 'Name' : null,
                    ])),
                    // Bei einer Wohnung oder einem anderen Namen muss jemand draufschauen
                    'sicher'   => $gleicherZusatz && $ort === true
                        && ($gemeinsam || ($haus && trim((string) $g->intern) === '')),
                ];
            }

            // Keine passende Adresse: über Namen, Adresse des Betreibers und bereits verknüpfte Anlagen suchen
            if ($treffer === []) {
                $namensIndex ??= $this->namensIndex($gebaeude);
                $treffer = $this->ohneAdresse($a, $namen, $index, $namensIndex, $wieAndere[self::namensSchluessel($a)] ?? null);
            }

            usort($treffer, fn ($x, $y) => $y['punkte'] <=> $x['punkte'] ?: $x['id'] <=> $y['id']);
            $eindeutig = $treffer !== [] && $treffer[0]['sicher']
                && (count($treffer) === 1 || $treffer[0]['punkte'] - $treffer[1]['punkte'] >= 10);

            $ergebnis[(string) $a->Feld_a] = [
                'treffer'   => array_map(fn ($t) => array_diff_key($t, ['sicher' => 1]), array_slice($treffer, 0, 8)),
                'eindeutig' => $eindeutig,
            ];
        }

        return $ergebnis;
    }

    /** Gleicher Name und gleiche Adressangabe = vermutlich dasselbe Gebäude */
    public static function namensSchluessel(object $a): string
    {
        return mb_strtolower(implode('|', array_map(
            fn ($feld) => trim((string) ($a->$feld ?? '')), ['Feld_w', 'Feld_m', 'Feld_l', 'Feld_n', 'Feld_i']
        )));
    }

    /** @return array{gebaeude: array<int, object>, worte: array<string, array<int, bool>>} Wort => Gebäude-ID => steht im Gebäudenamen */
    private function namensIndex(Collection $gebaeude): array
    {
        $worte = [];
        $liste = [];
        foreach ($gebaeude as $g) {
            $liste[$g->id] = $g;
            foreach (self::namensWorte((string) ($g->weitere_namen ?? '')) as $wort) {
                $worte[$wort][$g->id] = false;
            }
            foreach (self::namensWorte((string) $g->gebaeude_name) as $wort) {
                $worte[$wort][$g->id] = true;
            }
        }

        return ['gebaeude' => $liste, 'worte' => $worte];
    }

    private static function namensWorte(string $name): array
    {
        return array_values(array_filter(
            TerminanfrageSuche::namensTeile($name),
            fn ($w) => strlen($w) >= 4 && ! in_array($w, self::ALLGEMEIN, true)
        ));
    }

    /** Schwächere Vorschläge. Sie gelten nie als eindeutig, jemand muss sie bestätigen. */
    private function ohneAdresse(object $a, array $namen, array $index, array $namensIndex, ?int $wieAndere): array
    {
        $punkte = [];
        $gruende = [];
        $worteJe = [];

        // Seltene Namen sagen viel ("Sportler"), häufige wenig ("Huber")
        $worte = array_values(array_filter($namen, fn ($w) => strlen($w) >= 4 && ! in_array($w, self::ALLGEMEIN, true)));
        foreach ($worte as $wort) {
            $gleich = isset($namensIndex['worte'][$wort]) ? [$wort] : $this->aehnlicheWorte($wort, array_keys($namensIndex['worte']));
            foreach ($gleich as $w) {
                $ids = $namensIndex['worte'][$w];
                $wert = match (true) {
                    in_array($wort, self::VORNAMEN, true) => 4,
                    count($ids) <= 3  => 20,
                    count($ids) <= 6  => 14,
                    count($ids) <= 15 => 8,
                    default           => 4,
                };
                foreach ($ids as $id => $imGebaeudenamen) {
                    $punkte[$id] = ($punkte[$id] ?? 0) + $wert * ($w === $wort ? 1 : 0.8) * ($imGebaeudenamen ? 1 : 0.8);
                    $worteJe[$id][$wort] = true;
                    $gruende[$id][$w !== $wort ? 'Name ähnlich' : ($imGebaeudenamen ? 'Name' : 'Name in Post-/Rechnungsadresse')] = true;
                }
            }
        }
        // Ein einzelner häufiger Name reicht nicht
        $punkte = array_filter($punkte, fn ($p, $id) => $p >= 11 || count($worteJe[$id]) >= 2, ARRAY_FILTER_USE_BOTH);

        // Adresse des Betreibers, wenn beim Aufstellungsort keine vollständige steht
        foreach (array_unique([(string) ($a->Feld_u ?? ''), (string) ($a->Feld_t ?? '')]) as $text) {
            [$strasse, $nummer] = $this->adresse($text, (string) ($a->Feld_v ?? ''));
            foreach ($index[$this->schluessel($strasse)][$nummer] ?? [] as [$g]) {
                if (! isset($gruende[$g->id]['Adresse Betreiber'])
                    && self::gleicherOrt([(string) ($a->Feld_q ?? ''), (string) ($a->Feld_p ?? '')], (string) $g->wohnort) !== false) {
                    $punkte[$g->id] = ($punkte[$g->id] ?? 0) + 18;
                    $gruende[$g->id]['Adresse Betreiber'] = true;
                }
            }
        }

        if ($wieAndere !== null && isset($namensIndex['gebaeude'][$wieAndere])) {
            $punkte[$wieAndere] = ($punkte[$wieAndere] ?? 0) + 30;
            $gruende[$wieAndere]['wie andere Anlage'] = true;
        }

        $strassen = array_filter([$this->schluessel((string) $a->Feld_m), $this->schluessel((string) $a->Feld_l)]);
        $treffer = [];
        foreach ($punkte as $id => $p) {
            $g = $namensIndex['gebaeude'][$id];
            $ort = self::gleicherOrt([(string) $a->Feld_i, (string) $a->Feld_h], (string) $g->wohnort);
            if ($ort === false) {
                // Beim Amt steht manchmal die Nachbargemeinde: nur ein seltener Name rechtfertigt das
                if ($p < 20) {
                    continue;
                }
                $p -= 12;
                $gruende[$id]['anderer Ort'] = true;
            }
            [$strasse] = $this->adresse((string) $g->strasse, (string) $g->hausnummer);
            $gleicheStrasse = in_array($this->schluessel($strasse), $strassen, true);
            $treffer[] = [
                'id'      => (int) $id,
                'punkte'  => (int) round(min($p, 60) + ($ort ? 5 : 0) + ($gleicheStrasse ? 12 : 0)),
                'gruende' => array_merge(array_keys($gruende[$id]), $gleicheStrasse ? ['Straße'] : []),
                'sicher'  => false,
            ];
        }

        return $treffer;
    }

    /** Ein Tippfehler oder ein Wort im anderen: "Grafus"/"Graphus", "Raiffeisen"/"Raiffeisenkasse" */
    private function aehnlicheWorte(string $wort, array $alle): array
    {
        $laenge = strlen($wort);
        if ($laenge < 6) {
            return [];
        }

        return array_values(array_filter($alle, function ($w) use ($wort, $laenge) {
            $l = strlen($w = (string) $w);
            if ($l < 6) {
                return false;
            }

            return str_starts_with($w, $wort) || str_starts_with($wort, $w)
                || (abs($l - $laenge) <= 1 && $w[0] === $wort[0] && levenshtein($w, $wort) <= ($laenge >= 7 ? 2 : 1));
        }));
    }

    /** Hausnummer steht im eigenen Feld oder hinten an der Straße */
    private function adresse(string $strasse, string $hausnummer): array
    {
        [$nummer, $zusatz] = TerminanfrageSuche::teileHausnummer($hausnummer);
        if ($nummer !== '') {
            return [trim($strasse), $nummer, $zusatz];
        }

        return TerminanfrageSuche::teileStrasse($strasse);
    }

    private function schluessel(string $strasse): string
    {
        return $this->schluessel[$strasse] ??= $this->suche->strassenSchluessel($strasse);
    }

    /** true = gleich, false = anderer Ort, null = nicht feststellbar */
    private static function gleicherOrt(array $orteAnlage, string $wohnort): ?bool
    {
        $orteAnlage = array_filter(array_map(fn ($o) => mb_strtolower(trim($o)), $orteAnlage));
        $wohnort = mb_strtolower(trim($wohnort));
        if ($orteAnlage === [] || $wohnort === '') {
            return null;
        }

        $b = TerminanfrageSuche::ort($wohnort);
        $bekannt = false;
        foreach ($orteAnlage as $ort) {
            if (str_contains($wohnort, $ort) || str_contains($ort, $wohnort)) {
                return true;
            }
            $a = TerminanfrageSuche::ort($ort);
            if ($a !== null && $a === $b) {
                return true;
            }
            $bekannt = $bekannt || $a !== null;
        }

        return $bekannt && $b !== null ? false : null;
    }
}
