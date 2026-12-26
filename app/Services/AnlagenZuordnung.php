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
 * Vorschläge kommen aus Straße + Hausnummer + Ort + Name, verknüpft wird nur auf Klick.
 */
class AnlagenZuordnung
{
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
     * @param iterable $anlagen  Feld_a, Feld_h, Feld_i, Feld_l, Feld_m, Feld_n, Feld_o, Feld_w
     * @param iterable $gebaeude id, codex, gebaeude_name, strasse, hausnummer, intern, wohnort
     * @return array<string, array{treffer: array<int, array{id:int, punkte:int, gruende:string[]}>, eindeutig:bool}>
     */
    public function vorschlaege(iterable $anlagen, iterable $gebaeude): array
    {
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
