<?php
// PFAD: app/Services/TerminanfrageSuche.php

namespace App\Services;

/**
 * Bewertet, welche Gebäude zu einer Terminanfrage passen könnten.
 * Telefon und Adresse zählen viel, der Name allein ist nur ein schwacher Hinweis.
 * Liefert nur Vorschläge – verknüpft wird erst nach Bestätigung.
 */
class TerminanfrageSuche
{
    private const PUNKTE_TELEFON = 50;
    private const PUNKTE_ADRESSE = 40;
    private const PUNKTE_EMAIL   = 40;
    private const PUNKTE_NAME    = 25;
    private const PUNKTE_NACHNAME = 10;
    private const MINDESTPUNKTE  = 25;

    // Deutsch => Italienisch
    private const ORTE = [
        'bozen' => 'bolzano', 'leifers' => 'laives', 'meran' => 'merano', 'brixen' => 'bressanone',
        'bruneck' => 'brunico', 'sterzing' => 'vipiteno', 'klausen' => 'chiusa', 'eppan' => 'appiano',
        'kaltern' => 'caldaro', 'tramin' => 'termeno', 'neumarkt' => 'egna', 'auer' => 'ora',
        'branzoll' => 'bronzolo', 'pfatten' => 'vadena', 'salurn' => 'salorno', 'terlan' => 'terlano',
        'jenesien' => 'san genesio', 'ritten' => 'renon', 'karneid' => 'cornedo',
        'deutschnofen' => 'nova ponente', 'welschnofen' => 'nova levante', 'kastelruth' => 'castelrotto',
    ];

    private const KEINE_NAMEN = [
        'herr', 'frau', 'familie', 'fam', 'signor', 'signora', 'sig', 'famiglia', 'kondominium', 'condominio',
        'kond', 'cond', 'gmbh', 'srl', 'snc', 'sas', 'spa', 'ohg', 'haus', 'casa', 'und', 'des', 'der', 'von', 'del', 'della',
    ];

    public function __construct(private StrassenNormalizer $normalizer)
    {
    }

    /**
     * @param array    $anfrage  name, telefon, email, strasse, ort
     * @param iterable $gebaeude Objekte mit id, codex, gebaeude_name, strasse, hausnummer, wohnort sowie
     *                           telefone[], emails[], namen[] (Gebäude + Postadresse + Rechnungsempfänger)
     * @param array    $mappings strasse_original => sort_key
     * @return array{treffer: array<int, array{id:int, punkte:int, gruende:string[]}>, anzahl:int}
     */
    public function finde(array $anfrage, iterable $gebaeude, array $mappings = [], int $max = 5): array
    {
        [$strasse, $nummer, $zusatz] = self::teileStrasse($anfrage['strasse'] ?? '');
        $schluessel = $this->strassenSchluessel($strasse);
        $ort = self::ort($anfrage['ort'] ?? '');
        $namen = self::namensTeile($anfrage['name'] ?? '');
        $email = mb_strtolower(trim((string) ($anfrage['email'] ?? '')));

        // "Romstr." und "Via Roma" haben denselben Codex-Prefix: So finden sich beide Sprachen.
        $prefixe = isset($mappings[$strasse]) ? [mb_strtoupper($mappings[$strasse]) => true] : [];
        $liste = [];
        foreach ($gebaeude as $g) {
            $g->suche_schluessel = $this->strassenSchluessel((string) $g->strasse);
            $g->suche_prefix = $this->normalizer->extractCodexPrefix($g->codex);
            if ($schluessel !== '' && $g->suche_prefix !== '' && $g->suche_schluessel === $schluessel) {
                $prefixe[$g->suche_prefix] = true;
            }
            $liste[] = $g;
        }

        $treffer = [];
        $schwach = [];
        foreach ($liste as $g) {
            $punkte = 0;
            $gruende = [];

            if (self::nummerEnthalten($anfrage['telefon'] ?? '', $g->telefone)) {
                $punkte += self::PUNKTE_TELEFON;
                $gruende[] = 'Telefon';
            }

            if ($nummer !== '') {
                [$gNummer, $gZusatz] = self::teileHausnummer((string) $g->hausnummer);
                $gleicheStrasse = ($schluessel !== '' && $g->suche_schluessel === $schluessel)
                    || ($g->suche_prefix !== '' && isset($prefixe[$g->suche_prefix]));
                $gOrt = self::ort((string) $g->wohnort);
                $andererOrt = $ort !== null && $gOrt !== null && $ort !== $gOrt;

                if ($gleicheStrasse && $gNummer === $nummer && ! $andererOrt) {
                    // 12 und 12/A sind ähnlich, aber nicht gleich
                    $punkte += self::PUNKTE_ADRESSE - ($gZusatz === $zusatz ? 0 : 10);
                    $gruende[] = 'Adresse';
                }
            }

            if ($email !== '' && in_array($email, array_map(fn ($e) => mb_strtolower(trim((string) $e)), $g->emails), true)) {
                $punkte += self::PUNKTE_EMAIL;
                $gruende[] = 'E-Mail';
            }

            $besterName = 0;
            $worte = [];
            foreach ($g->namen as $name) {
                $gemeinsam = array_intersect($namen, self::namensTeile((string) $name));
                $worte = count($gemeinsam) > count($worte) ? $gemeinsam : $worte;
                if (count($namen) >= 2 && count($gemeinsam) === count($namen)) {
                    $besterName = self::PUNKTE_NAME;
                } elseif ($gemeinsam && max(array_map('strlen', $gemeinsam)) >= 4) {
                    $besterName = max($besterName, self::PUNKTE_NACHNAME);
                }
            }
            if ($besterName > 0) {
                $punkte += $besterName;
                $gruende[] = $besterName === self::PUNKTE_NAME ? 'Name' : 'Name teilweise';
            }

            if ($punkte >= self::MINDESTPUNKTE) {
                $treffer[] = ['id' => (int) $g->id, 'punkte' => $punkte, 'gruende' => $gruende];
            } elseif ($worte) {
                $schwach[] = [
                    'id'      => (int) $g->id,
                    'worte'   => $worte,
                    'strasse' => $schluessel !== '' && $g->suche_schluessel === $schluessel,
                ];
            }
        }

        // Anruf mit wenig Daten (keine Hausnummer): Dann reicht auch ein Nachname für einen Vorschlag
        if (! $treffer && $nummer === '') {
            $treffer = self::nurNachName($schwach, count($namen));
        }

        usort($treffer, fn ($a, $b) => $b['punkte'] <=> $a['punkte'] ?: $a['id'] <=> $b['id']);

        return ['treffer' => array_slice($treffer, 0, $max), 'anzahl' => count($treffer)];
    }

    /** Schwache Treffer: seltene Namen zuerst, "Pisoni" sagt mehr als "Maria" */
    private static function nurNachName(array $schwach, int $anzahlNamen): array
    {
        $haeufig = array_count_values(array_merge([], ...array_map(fn ($s) => array_values($s['worte']), $schwach)));

        return array_map(function ($s) use ($haeufig, $anzahlNamen) {
            $selten = min(array_map(fn ($wort) => $haeufig[$wort], $s['worte']));
            return [
                'id'      => $s['id'],
                'punkte'  => ($s['strasse'] ? 15 : 0) + max(1, 11 - $selten),
                'gruende' => array_values(array_filter([
                    count($s['worte']) === $anzahlNamen ? 'Name' : 'Name teilweise',
                    $s['strasse'] ? 'Straße' : null,
                ])),
            ];
        }, $schwach);
    }

    /** Steht die Nummer in einem der Felder? +39, Leerzeichen und mehrere Nummern pro Feld sind egal. */
    public static function nummerEnthalten(?string $nummer, array $felder): bool
    {
        $gesucht = self::nurZiffern($nummer);
        if (strlen($gesucht) < 6) {
            return false;
        }
        foreach ($felder as $feld) {
            $ziffern = self::nurZiffern($feld);
            if ($ziffern === $gesucht || (strlen($gesucht) >= 8 && str_contains($ziffern, $gesucht))) {
                return true;
            }
        }
        return false;
    }

    private static function nurZiffern(?string $nummer): string
    {
        $nummer = preg_replace('/[^0-9+]/', '', (string) $nummer);
        $nummer = preg_replace('/^(\+39|0039)/', '', $nummer);
        $ziffern = str_replace('+', '', $nummer);

        // "39 338 1234567" ohne Plus. Kurze Nummern nicht kürzen: 39x ist auch eine Handy-Vorwahl.
        return strlen($ziffern) >= 12 && str_starts_with($ziffern, '39') ? substr($ziffern, 2) : $ziffern;
    }

    /** "Via Roma 12/A int. 3" => ["Via Roma", "12", "A"] */
    public static function teileStrasse(string $text): array
    {
        $text = trim(preg_replace('/[\s,]+(int|interno|scala|sc|wohnung|whg|app|apt)\b.*$/iu', '', trim($text)));

        if (preg_match('/^(.*?\D)\s*(\d+)(?:\s*[\/-]\s*(\w+)|\s*([a-z]))?$/iu', $text, $m)) {
            return [trim($m[1], " ,\t"), ltrim($m[2], '0'), mb_strtoupper(($m[3] ?? '') ?: ($m[4] ?? ''))];
        }
        return [$text, '', ''];
    }

    public static function teileHausnummer(string $text): array
    {
        if (preg_match('/^\s*(\d+)\s*[\/-]?\s*(\w*)/u', $text, $m)) {
            return [ltrim($m[1], '0'), mb_strtoupper($m[2])];
        }
        return ['', ''];
    }

    /** Kundendaten so aufgeteilt, wie sie das Formular "Gebäude anlegen" erwartet */
    public static function gebaeudeDaten(array $anfrage): array
    {
        [$strasse, $nummer, $zusatz] = self::teileStrasse($anfrage['strasse'] ?? '');
        preg_match('/\b(?:int|interno)\b\.?\s*(\w+)/iu', $anfrage['strasse'] ?? '', $intern);
        preg_match('/\b\d{5}\b/', $anfrage['ort'] ?? '', $plz);
        $ort = trim(preg_replace('/\b\d{5}\b/', '', $anfrage['ort'] ?? ''), " ,-\t");

        return array_filter([
            'gebaeude_name' => $anfrage['name'] ?? '',
            'strasse'       => $strasse,
            'hausnummer'    => $nummer . ($zusatz !== '' ? '/' . $zusatz : ''),
            'intern'        => $intern[1] ?? '',
            'plz'           => $plz[0] ?? '',
            'wohnort'       => $ort,
            self::telefonfeld($anfrage['telefon'] ?? '') => $anfrage['telefon'] ?? '',
            'email'         => $anfrage['email'] ?? '',
        ], fn ($wert) => $wert !== '' && $wert !== null);
    }

    /** Italienische Handynummern beginnen mit 3, Festnetz mit 0 */
    public static function telefonfeld(string $nummer): string
    {
        return str_starts_with(self::nurZiffern($nummer), '3') ? 'handy' : 'telefon';
    }

    /** Letztes Wort des normalisierten Namens: "Via Luigi Galvani" und "Galvanistr." => GALVANI */
    public function strassenSchluessel(string $strasse): string
    {
        $name = $this->normalizer->normalize($strasse);
        $worte = explode(' ', $name);
        $letztes = end($worte);

        return mb_strlen($letztes) >= 4 ? $letztes : $name;
    }

    /** Einheitlicher Ortsname oder null, wenn der Ort nicht in der Liste steht */
    public static function ort(string $ort): ?string
    {
        $ort = mb_strtolower($ort);
        foreach (self::ORTE as $de => $it) {
            if (preg_match('/\b(' . $de . '|' . $it . ')\b/u', $ort)) {
                return $de;
            }
        }
        return null;
    }

    public static function namensTeile(string $name): array
    {
        $name = strtr(mb_strtolower($name), [
            'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss',
            'à' => 'a', 'á' => 'a', 'è' => 'e', 'é' => 'e', 'ì' => 'i', 'ò' => 'o', 'ó' => 'o', 'ù' => 'u',
        ]);
        $teile = preg_split('/[^a-z]+/', str_replace(["'", '’'], '', $name), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique(array_filter(
            $teile,
            fn ($t) => strlen($t) >= 3 && ! in_array($t, self::KEINE_NAMEN, true)
        )));
    }
}
