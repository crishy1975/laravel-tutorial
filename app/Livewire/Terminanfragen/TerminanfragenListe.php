<?php
// PFAD: app/Livewire/Terminanfragen/TerminanfragenListe.php

namespace App\Livewire\Terminanfragen;

use App\Models\Gebaeude;
use App\Models\Terminanfrage;
use App\Models\Textvorschlag;
use App\Services\TerminanfrageBenachrichtigung;
use App\Services\TerminanfrageZuordnung;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Terminanfragen')]
class TerminanfragenListe extends Component
{
    use WithPagination;

    /** Standardtext für den Terminvorschlag, in der Sprache der Anfrage */
    private const VORSCHLAG_TEXT = [
        'de' => "Guten Tag {{NAME}}, hier ist der Kaminkehrer Resch. Wir können am {{DATUM}} zwischen {{VON}} und {{BIS}} Uhr zu Ihnen kommen. Passt Ihnen das? Bitte antworten Sie kurz auf diese Nachricht. Danke, Resch GmbH",
        'it' => "Buongiorno {{NAME}}, qui lo spazzacamino Resch. Possiamo venire da voi il {{DATUM}} tra le {{VON}} e le {{BIS}}. Va bene? Vi preghiamo di rispondere brevemente a questo messaggio. Grazie, Resch S.r.l.",
    ];

    /** Vorgabe für neue Termine und Vorschläge: ab 7:30, Dauer 1 Stunde */
    private const VON = '07:30';
    private const BIS = '08:30';

    protected string $paginationTheme = 'bootstrap';

    #[Url]
    public string $status = 'offen';   // offen | termine | erledigt

    // Nur eine bestimmte Anfrage zeigen (Link aus dem Kalender)
    #[Url(except: '')]
    public string $anfrage = '';

    // Gebäude von Hand suchen: bei welcher Anfrage ist das Suchfeld offen?
    public ?int $sucheFuer = null;
    public string $suchtext = '';

    public ?string $fehler = null;
    public ?string $meldung = null;

    // Formular "Neuer Termin" / "Bearbeiten"
    public bool $formularOffen = false;
    public ?int $bearbeiteId = null;   // null = neu
    public array $form = [];
    public bool $formAnfrage = false;  // Anruf: Name ODER Nummer genügt

    // Termin aus der Reinigungsplanung: wird beim Speichern mit diesem Gebäude verknüpft
    public ?int $formGebaeudeId = null;
    public string $formGebaeudeText = '';
    public ?string $formHinweis = null;

    // Mehrere Gebäude auf einmal: [['id' => 1, 'text' => 'rom12 …', 'hinweis' => ?string], …]
    public array $formMehrere = [];

    private const HOECHSTENS = 100;

    /** Aufruf aus der Reinigungsplanung: /terminanfragen?gebaeude=1 oder ?gebaeude=1,2,3 */
    public function mount(): void
    {
        $werte = request()->query('gebaeude');
        $ids = is_string($werte) ? array_filter(array_map('intval', explode(',', $werte)), fn ($id) => $id > 0) : [];
        if (! $ids) {
            return;
        }

        $gebaeude = $this->holeGebaeude(array_slice(array_unique($ids), 0, self::HOECHSTENS));
        if (count($gebaeude) === 1) {
            $this->neuFuerGebaeude($gebaeude->first());
        } elseif (count($gebaeude) > 1) {
            $this->neuFuerMehrere($gebaeude);
        }
    }

    /** Gebäude mit Kontaktadressen, sortiert wie in der Reinigungsplanung */
    private function holeGebaeude(array $ids)
    {
        return Gebaeude::with(['postadresse', 'rechnungsempfaenger'])->whereIn('id', $ids)->sortByAddress()->get();
    }

    public function zeige(string $status): void
    {
        $this->status = in_array($status, ['termine', 'erledigt'], true) ? $status : 'offen';
        $this->meldung = null;
        $this->anfrage = '';
        $this->sucheSchliessen();
        $this->resetPage();
    }

    public function erledigt(int $id): void
    {
        Terminanfrage::whereKey($id)->update(['erledigt_at' => now()]);
    }

    public function wiederOeffnen(int $id): void
    {
        Terminanfrage::whereKey($id)->update(['erledigt_at' => null]);
    }

    public function loeschen(int $id): void
    {
        Terminanfrage::find($id)?->delete();
    }

    // ── Termin eintragen und bearbeiten ────────────────────────────

    public function neu(): void
    {
        $this->bearbeiteId = null;
        $this->formAnfrage = false;
        $this->gebaeudeAusFormular(null);
        $this->form = [
            'art' => 'reinigung', 'name' => '', 'telefon' => '', 'strasse' => '', 'ort' => '', 'email' => '',
            'modell' => '', 'seriennummer' => '', 'nachricht' => '', 'dringend' => false, 'sprache' => 'de', 'vorlage_id' => '',
            'termin_datum' => '', 'termin_von' => self::VON, 'termin_bis' => self::BIS,
        ];
        $this->formularZeigen();
    }

    /** Jemand hat angerufen: Erinnerung mit dem, was gerade bekannt ist */
    public function neueAnfrage(): void
    {
        $this->neu();
        $this->formAnfrage = true;
    }

    private function neuFuerGebaeude(Gebaeude $g): void
    {
        $this->neu();
        $this->gebaeudeAusFormular($g);
        $this->form = array_merge($this->form, TerminanfrageZuordnung::kundendaten($g));
        $this->formHinweis = $this->schonTermin([$g->id])[$g->id] ?? null;
    }

    private function neuFuerMehrere($gebaeude): void
    {
        $this->neu();
        $hinweise = $this->schonTermin($gebaeude->pluck('id')->all());
        foreach ($gebaeude as $g) {
            $this->formMehrere[] = [
                'id'      => $g->id,
                'text'    => trim("{$g->codex} {$g->gebaeude_name}") . ', ' . $g->adresse_kurz,
                'hinweis' => $hinweise[$g->id] ?? null,
            ];
        }
    }

    /** Ein Gebäude aus der Mehrfachauswahl nehmen */
    public function ausAuswahl(int $gebaeudeId): void
    {
        $this->formMehrere = array_values(array_filter($this->formMehrere, fn ($m) => $m['id'] !== $gebaeudeId));
        if (! $this->formMehrere) {
            $this->formularSchliessen();
        }
    }

    /** Doppelte Termine vermeiden: Hinweis je Gebäude, das schon einen offenen Termin hat */
    private function schonTermin(array $ids): array
    {
        $hinweise = [];
        foreach (Terminanfrage::mitTermin()->whereIn('gebaeude_id', $ids)->orderByDesc('termin_datum')->get() as $t) {
            $hinweise[$t->gebaeude_id] = "Hat schon einen Termin: {$t->termin_text}";
        }
        return $hinweise;
    }

    private function gebaeudeAusFormular(?Gebaeude $g): void
    {
        $this->formGebaeudeId = $g?->id;
        $this->formGebaeudeText = $g ? trim("{$g->codex} {$g->gebaeude_name}") : '';
        $this->formHinweis = null;
        $this->formMehrere = [];
    }

    public function bearbeiten(int $id): void
    {
        $a = Terminanfrage::with('gebaeude')->findOrFail($id);
        $this->bearbeiteId = $a->id;
        $this->formAnfrage = $a->quelle === 'telefon';
        $this->gebaeudeAusFormular($a->gebaeude);
        $this->form = array_map(fn ($wert) => $wert ?? '', $a->only([
            'art', 'name', 'telefon', 'strasse', 'ort', 'email', 'modell', 'seriennummer', 'nachricht', 'dringend', 'sprache', 'vorlage_id',
        ])) + [
            // Noch kein Termin: Vorschlag als Vorgabe für die Uhrzeit, Datum bleibt leer
            'termin_datum' => $a->termin_datum?->format('Y-m-d') ?? '',
            'termin_von'   => $a->termin_von ?? $a->vorschlag_von ?? self::VON,
            'termin_bis'   => $a->termin_bis ?? $a->vorschlag_bis ?? self::BIS,
        ];
        $this->formularZeigen();
    }

    private function formularZeigen(): void
    {
        $this->resetErrorBag();
        $this->fehler = null;
        $this->meldung = null;
        $this->formularOffen = true;
    }

    public function formularSchliessen(): void
    {
        $this->formularOffen = false;
        $this->bearbeiteId = null;
        $this->gebaeudeAusFormular(null);
        // ?gebaeude=… aus der Adresse nehmen, sonst öffnet Neuladen das Formular wieder
        $this->js("const u = new URL(location); if (u.searchParams.has('gebaeude')) { u.searchParams.delete('gebaeude'); history.replaceState(history.state, '', u); }");
        $this->resetErrorBag();
    }

    public function speichern(TerminanfrageZuordnung $zuordnung): void
    {
        if ($this->formMehrere) {
            $this->mehrereSpeichern();
            return;
        }

        $daten = $this->validate([
            'form.art'          => 'required|in:reinigung,pellet,anderes',
            'form.name'         => ($this->formAnfrage ? 'required_without:form.telefon' : 'required') . '|string|max:100',
            // Bei verknüpftem Gebäude geht es auch ohne Nummer
            'form.telefon'      => [$this->formGebaeudeId ? 'nullable' : ($this->formAnfrage ? 'required_without:form.name' : 'required'), 'string', 'max:40', 'regex:/\d.*\d.*\d.*\d.*\d.*\d/'],
            'form.strasse'      => 'nullable|string|max:120',
            'form.ort'          => 'nullable|string|max:80',
            'form.email'        => 'nullable|email|max:150',
            'form.modell'       => 'nullable|string|max:100',
            'form.seriennummer' => 'nullable|string|max:60',
            'form.nachricht'    => 'nullable|string|max:3000',
            'form.dringend'     => 'boolean',
            'form.sprache'      => 'required|in:de,it',
            'form.vorlage_id'   => 'nullable|integer',
            'form.termin_datum' => 'nullable|date_format:Y-m-d',
            'form.termin_von'   => 'exclude_without:form.termin_datum|required|date_format:H:i',
            'form.termin_bis'   => 'exclude_without:form.termin_datum|required|date_format:H:i|after:form.termin_von',
        ], [
            'form.name.required'       => 'Bitte den Namen eintragen.',
            'form.name.required_without'    => 'Bitte Name oder Telefonnummer eintragen.',
            'form.telefon.required_without' => 'Bitte Name oder Telefonnummer eintragen.',
            'form.telefon.*'           => 'Bitte eine gültige Telefonnummer eintragen.',
            'form.email.email'         => 'Diese E-Mail-Adresse stimmt nicht.',
            'form.termin_datum.*'      => 'Dieses Datum stimmt nicht.',
            'form.termin_von.*'        => 'Bitte die Uhrzeit eintragen.',
            'form.termin_bis.after'    => '„Bis“ muss nach „Von“ liegen.',
            'form.termin_bis.*'        => 'Bitte die Uhrzeit eintragen.',
        ])['form'];

        // Name, Telefon, Straße und Ort dürfen in der Tabelle nicht NULL sein, der Rest schon
        foreach ($daten as $feld => $wert) {
            $daten[$feld] = is_string($wert) ? trim($wert) : $wert;
            if (in_array($feld, ['name', 'telefon', 'strasse', 'ort'], true)) {
                $daten[$feld] = (string) $daten[$feld];
            } elseif ($daten[$feld] === '') {
                $daten[$feld] = null;
            }
        }
        if (empty($daten['termin_datum'])) {
            $daten['termin_datum'] = $daten['termin_von'] = $daten['termin_bis'] = null;
        }

        $this->versuche(function () use ($daten, $zuordnung) {
            $anfrage = $this->bearbeiteId
                ? Terminanfrage::with('gebaeude')->findOrFail($this->bearbeiteId)
                : new Terminanfrage(['rueckruf' => 'egal', 'gebaeude_id' => $this->formGebaeudeId, 'quelle' => $this->formAnfrage ? 'telefon' : 'termin']);
            DB::transaction(fn () => $this->terminSpeichern($anfrage, $daten));
            $zuordnung->vergessen($anfrage->id);   // Name oder Nummer geändert: neu suchen
            if (! $this->bearbeiteId) {
                // Erst nach der Antwort senden, damit das Speichern nicht wartet
                app()->terminating(fn () => app(TerminanfrageBenachrichtigung::class)->senden($anfrage));
            }

            $this->meldung = ($this->bearbeiteId ? 'Änderungen gespeichert' : 'Eingetragen') . ": {$anfrage->anzeige_name}"
                . ($anfrage->termin_text ? ", {$anfrage->termin_text}" : '');

            // Neuer Anruf: gleich nur diesen Eintrag zeigen, mit den Vorschlägen zum Verknüpfen
            if ($this->formAnfrage && ! $this->bearbeiteId) {
                $this->anfrage = (string) $anfrage->id;
                $this->resetPage();
                $this->meldung .= '. Alle anderen siehst du wieder unter „Offen“.';
            }

            // Dorthin wechseln, wo der Eintrag jetzt steht
            if ($this->anfrage === '') {
                $this->status = $anfrage->erledigt_at ? 'erledigt' : ($anfrage->termin_datum ? 'termine' : 'offen');
                $this->resetPage();
            }
        });

        if (! $this->fehler) {
            $this->formularSchliessen();
        }
    }

    /** Derselbe Termin für alle ausgewählten Gebäude: ein Eintrag je Gebäude, alles oder nichts */
    private function mehrereSpeichern(): void
    {
        $daten = $this->validate([
            'form.art'          => 'required|in:reinigung,pellet,anderes',
            'form.nachricht'    => 'nullable|string|max:3000',
            'form.dringend'     => 'boolean',
            'form.sprache'      => 'required|in:de,it',
            'form.vorlage_id'   => 'nullable|integer',
            'form.termin_datum' => 'required|date_format:Y-m-d',
            'form.termin_von'   => 'required|date_format:H:i',
            'form.termin_bis'   => 'required|date_format:H:i|after:form.termin_von',
        ], [
            'form.termin_datum.*'   => 'Bitte ein Datum wählen.',
            'form.termin_von.*'     => 'Bitte die Uhrzeit eintragen.',
            'form.termin_bis.after' => '„Bis“ muss nach „Von“ liegen.',
            'form.termin_bis.*'     => 'Bitte die Uhrzeit eintragen.',
        ])['form'];
        $daten['nachricht'] = trim((string) ($daten['nachricht'] ?? '')) ?: null;
        $daten['vorlage_id'] = ($daten['vorlage_id'] ?? null) ?: null;

        $this->versuche(function () use ($daten) {
            $gebaeude = $this->holeGebaeude(array_column($this->formMehrere, 'id'));
            $anfragen = [];

            DB::transaction(function () use ($gebaeude, $daten, &$anfragen) {
                foreach ($gebaeude as $g) {
                    $kunde = TerminanfrageZuordnung::kundendaten($g);
                    $kunde['email'] = $kunde['email'] ?: null;
                    $anfrage = new Terminanfrage(['rueckruf' => 'egal', 'gebaeude_id' => $g->id, 'quelle' => 'termin']);
                    $this->terminSpeichern($anfrage, $kunde + $daten);
                    $anfragen[] = $anfrage;
                }
            });
            // Eine Nachricht für alle, nicht eine je Gebäude
            app()->terminating(fn () => app(TerminanfrageBenachrichtigung::class)->sendenMehrere($anfragen));

            $this->meldung = count($gebaeude) . ' Termine eingetragen: '
                . Carbon::parse($daten['termin_datum'])->format('d.m.Y') . ", {$daten['termin_von']} - {$daten['termin_bis']}";
            $this->anfrage = '';
            $this->status = 'termine';
            $this->resetPage();
        });

        if (! $this->fehler) {
            $this->formularSchliessen();
        }
    }

    /** Kunde hat zugesagt: Vorschlag wird zum festen Termin, ein eingetragener Termin ist damit bestätigt */
    public function zusagen(int $id): void
    {
        $this->versuche(function () use ($id) {
            $a = Terminanfrage::with('gebaeude')->findOrFail($id);
            if (! $a->vorschlag_datum && ! $a->termin_datum) {
                return;
            }
            DB::transaction(function () use ($a) {
                $vorher = $a->termin_text;
                if ($a->vorschlag_datum) {
                    $gesendet = $a->only(['vorschlag_weg', 'vorschlag_am']);
                    $this->terminSpeichern($a, [
                        'termin_datum' => $a->vorschlag_datum,
                        'termin_von'   => $a->vorschlag_von,
                        'termin_bis'   => $a->vorschlag_bis,
                    ]);
                    // Vorschlag ist erledigt. vorschlag_am bleibt: Der Kunde kennt diesen Termin.
                    $a->fill($gesendet + ['vorschlag_datum' => null, 'vorschlag_von' => null, 'vorschlag_bis' => null]);
                }
                $a->fill(['zugesagt_am' => now()])->save();
                if ($vorher === $a->termin_text) {
                    $a->gebaeude?->notizHinzufuegen("Kunde hat Termin zugesagt: {$a->termin_text}");
                }
            });
            $this->meldung = "Termin steht: {$a->anzeige_name}, {$a->termin_text}. Du findest ihn jetzt unter „Termine“.";
        });
    }

    /** Klick auf „In Google Kalender“: merken, mit welcher Zeit der Termin dort steht */
    public function kalenderMerken(int $id): void
    {
        $this->versuche(function () use ($id) {
            $a = Terminanfrage::findOrFail($id);
            if ($a->termin_text) {
                // updated_at bleibt: sonst würde ein offener Terminvorschlag zugeklappt
                Terminanfrage::whereKey($id)->toBase()->update(['kalender_termin' => $a->termin_text, 'kalender_am' => now()]);
            }
        });
    }

    /** Termin in 15-Minuten-Schritten früher (-) oder später (+), die Dauer bleibt gleich */
    public function verschieben(int $id, int $minuten): void
    {
        if ($minuten === 0 || $minuten % 15 !== 0) {
            return;
        }

        $this->meldung = null;
        $this->versuche(function () use ($id, $minuten) {
            $a = Terminanfrage::with('gebaeude')->findOrFail($id);
            if (! $a->termin_datum || $a->erledigt_at) {
                return;
            }

            $neu = [];
            foreach (['termin_von', 'termin_bis'] as $feld) {
                [$stunde, $minute] = array_map('intval', explode(':', $a->{$feld}));
                $zeit = $stunde * 60 + $minute + $minuten;
                if ($zeit < 0 || $zeit >= 24 * 60) {
                    return;   // bleibt am selben Tag
                }
                $neu[$feld] = sprintf('%02d:%02d', intdiv($zeit, 60), $zeit % 60);
            }
            DB::transaction(fn () => $this->terminSpeichern($a, $neu));
        });
    }

    /** Speichert und vermerkt beim verknüpften Gebäude, wenn sich der Termin geändert hat */
    private function terminSpeichern(Terminanfrage $anfrage, array $daten): void
    {
        $vorher = $anfrage->termin_text;
        $vorherDatum = $anfrage->termin_datum?->toDateString();
        $anfrage->fill($daten);
        $nachher = $anfrage->termin_text;
        if ($vorher !== $nachher) {
            // Der alte Vorschlag und die Zusage sind damit hinfällig
            $anfrage->fill(array_fill_keys(['vorschlag_datum', 'vorschlag_von', 'vorschlag_bis', 'vorschlag_weg', 'vorschlag_am', 'zugesagt_am'], null));
        }
        $anfrage->save();

        if ($vorher !== $nachher) {
            $anfrage->gebaeude?->notizHinzufuegen(match (true) {
                $nachher === null => "Termin abgesagt: {$vorher}",
                $vorher === null  => "Termin vereinbart: {$nachher}",
                default           => "Termin verschoben: {$vorher} → {$nachher}",
            });
            $this->reinigungAnkuendigen($anfrage, $vorherDatum);
        }
    }

    /** Reinigungsplanung mitziehen: Termin vereinbart = "Angekündigt", abgesagt = wieder "Offen" */
    private function reinigungAnkuendigen(Terminanfrage $anfrage, ?string $vorherDatum): void
    {
        $g = $anfrage->gebaeude;
        if (! $g || $anfrage->art !== 'reinigung' || ! $g->faellig) {
            return;
        }

        if ($anfrage->termin_datum) {
            $g->update(['angekuendigt_fuer' => $anfrage->termin_datum->toDateString(), 'angekuendigt_am' => now()]);
        } elseif ($vorherDatum && $g->angekuendigt_fuer?->toDateString() === $vorherDatum) {
            $g->update(['angekuendigt_fuer' => null, 'angekuendigt_am' => null]);
        }
    }

    // ── Gebäude zuordnen ───────────────────────────────────────────

    public function verknuepfen(int $id, int $gebaeudeId, TerminanfrageZuordnung $zuordnung): void
    {
        $this->versuche(fn () => $zuordnung->verknuepfen(
            Terminanfrage::findOrFail($id),
            Gebaeude::findOrFail($gebaeudeId)
        ));
        $this->sucheSchliessen();
    }

    public function loesen(int $id, TerminanfrageZuordnung $zuordnung): void
    {
        $this->versuche(fn () => $zuordnung->loesen(Terminanfrage::findOrFail($id)));
    }

    public function kontaktUebernehmen(int $id, TerminanfrageZuordnung $zuordnung): void
    {
        $this->versuche(fn () => $zuordnung->kontaktUebernehmen(Terminanfrage::with('gebaeude')->findOrFail($id)));
    }

    public function neuSuchen(int $id, TerminanfrageZuordnung $zuordnung): void
    {
        $zuordnung->vergessen($id);
    }

    public function sucheOeffnen(int $id): void
    {
        $this->sucheFuer = $id;
        $this->suchtext = '';
    }

    public function sucheSchliessen(): void
    {
        $this->sucheFuer = null;
        $this->suchtext = '';
    }

    private function versuche(callable $aktion): void
    {
        $this->fehler = null;
        try {
            $aktion();
        } catch (\Throwable $e) {
            report($e);
            $this->fehler = 'Das hat nicht geklappt, es wurde nichts geändert. Details stehen im Laravel-Log.';
        }
    }

    // ── Termin vorschlagen ─────────────────────────────────────────

    /** Merkt sich, welcher Termin dem Kunden per SMS, WhatsApp oder am Telefon vorgeschlagen wurde */
    public function vorschlagMerken(int $id, string $datum, string $von, string $bis, string $weg): void
    {
        $uhrzeit = '/^([01]\d|2[0-3]):[0-5]\d$/';
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $datum) || ! preg_match($uhrzeit, $von) || ! preg_match($uhrzeit, $bis)
            || ! in_array($weg, ['sms', 'whatsapp', 'telefon'], true)) {
            $this->fehler = 'Der Terminvorschlag wurde nicht gespeichert: Datum oder Uhrzeit fehlt.';
            return;
        }

        $this->versuche(function () use ($id, $datum, $von, $bis, $weg) {
            $anfrage = Terminanfrage::with('gebaeude')->findOrFail($id);
            $anfrage->fill([
                'vorschlag_datum' => Carbon::parse($datum),
                'vorschlag_von'   => $von,
                'vorschlag_bis'   => $bis,
                'vorschlag_weg'   => $weg,
            ]);
            $neu = $anfrage->isDirty();   // zweimal derselbe Vorschlag: nur ein Vermerk
            $anfrage->vorschlag_am = now();
            $anfrage->zugesagt_am = null;   // neuer Vorschlag: die Antwort steht noch aus
            $anfrage->save();

            if ($neu) {
                $anfrage->gebaeude?->notizHinzufuegen(
                    "Termin vorgeschlagen: {$anfrage->vorschlag_text}, " . ($weg === 'telefon'
                        ? "telefonisch mit {$anfrage->anzeige_name}"
                        : "per {$anfrage->vorschlag_weg_text} an {$anfrage->anzeige_name}")
                );
            }
        });
    }

    // ── Anzeige ────────────────────────────────────────────────────

    public function render(TerminanfrageZuordnung $zuordnung)
    {
        $abfrage = match (true) {
            $this->anfrage !== ''        => Terminanfrage::whereKey((int) $this->anfrage),
            $this->status === 'termine'  => Terminanfrage::mitTermin()->orderBy('termin_datum')->orderBy('termin_von')->orderBy('id'),
            $this->status === 'erledigt' => Terminanfrage::whereNotNull('erledigt_at')->orderByDesc('erledigt_at'),
            default                      => Terminanfrage::offen()->orderByDesc('dringend')->orderBy('created_at'),
        };

        $anfragen = $abfrage->with(['gebaeude', 'dokument'])->paginate(20);

        // Vorschläge nur für offene Anfragen ohne Gebäude
        $vorschlaege = [];
        foreach ($anfragen as $anfrage) {
            if (! $anfrage->gebaeude && ! $anfrage->erledigt_at) {
                $vorschlaege[$anfrage->id] = $zuordnung->vorschlaege($anfrage);
            }
        }
        $ids = collect($vorschlaege)->flatMap(fn ($v) => array_column($v['treffer'], 'id'))->unique();

        return view('livewire.terminanfragen.terminanfragen-liste', [
            'anfragen'         => $anfragen,
            'anzahlOffen'      => Terminanfrage::offen()->count(),
            'anzahlTermine'    => Terminanfrage::mitTermin()->count(),
            'vorschlaege'      => $vorschlaege,
            'gebaeude'         => $ids->isEmpty() ? collect() : Gebaeude::findMany($ids)->keyBy('id'),
            'suchergebnisse'   => $this->sucheGebaeude(),
            'vorlagen'         => Textvorschlag::aktiv()
                ->whereIn('kategorie', ['termin_vorschlag', 'reinigung_nachricht'])
                ->orderByDesc('kategorie')->orderBy('titel')->get(),
            'standardText'     => self::VORSCHLAG_TEXT,
            'vorgaben'         => $anfragen->getCollection()->mapWithKeys(fn ($a) => [$a->id => $this->vorgabe($a)])->all(),
        ]);
    }

    /** Womit „Termin vorschlagen“ beginnt: eingetragener Termin, sonst letzter Vorschlag, sonst nächster Werktag 7:30 */
    private function vorgabe(Terminanfrage $a): array
    {
        $datum = $a->termin_datum ?? $a->vorschlag_datum;
        $heute = now('Europe/Rome')->toDateString();

        return [
            'datum' => $datum && $datum->toDateString() >= $heute
                ? $datum->toDateString()
                : now('Europe/Rome')->addWeekday()->toDateString(),
            'von'   => $a->termin_von ?? $a->vorschlag_von ?? self::VON,
            'bis'   => $a->termin_bis ?? $a->vorschlag_bis ?? self::BIS,
        ];
    }

    private function sucheGebaeude()
    {
        $worte = preg_split('/\s+/', trim($this->suchtext), -1, PREG_SPLIT_NO_EMPTY);
        if (! $this->sucheFuer || mb_strlen(trim($this->suchtext)) < 2) {
            return collect();
        }

        $abfrage = Gebaeude::query();
        foreach (array_slice($worte, 0, 5) as $wort) {
            $like = '%' . addcslashes($wort, '%_\\') . '%';
            $abfrage->where(fn ($q) => $q
                ->where('codex', 'like', $like)
                ->orWhere('gebaeude_name', 'like', $like)
                ->orWhere('strasse', 'like', $like)
                ->orWhere('hausnummer', 'like', $like)
                ->orWhere('wohnort', 'like', $like));
        }

        return $abfrage->sortByAddress()->limit(10)->get();
    }
}
