<?php
// PFAD: app/Livewire/Terminanfragen/TerminanfragenListe.php

namespace App\Livewire\Terminanfragen;

use App\Models\Gebaeude;
use App\Models\Terminanfrage;
use App\Models\Textvorschlag;
use App\Services\TerminanfrageZuordnung;
use Illuminate\Support\Carbon;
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
        $this->form = [
            'art' => 'reinigung', 'name' => '', 'telefon' => '', 'strasse' => '', 'ort' => '', 'email' => '',
            'modell' => '', 'seriennummer' => '', 'nachricht' => '', 'dringend' => false, 'sprache' => 'de',
            'termin_datum' => '', 'termin_von' => '09:00', 'termin_bis' => '12:00',
        ];
        $this->formularZeigen();
    }

    public function bearbeiten(int $id): void
    {
        $a = Terminanfrage::findOrFail($id);
        $this->bearbeiteId = $a->id;
        $this->form = array_map(fn ($wert) => $wert ?? '', $a->only([
            'art', 'name', 'telefon', 'strasse', 'ort', 'email', 'modell', 'seriennummer', 'nachricht', 'dringend', 'sprache',
        ])) + [
            // Noch kein Termin: Vorschlag als Vorgabe für die Uhrzeit, Datum bleibt leer
            'termin_datum' => $a->termin_datum?->format('Y-m-d') ?? '',
            'termin_von'   => $a->termin_von ?? $a->vorschlag_von ?? '09:00',
            'termin_bis'   => $a->termin_bis ?? $a->vorschlag_bis ?? '12:00',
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
        $this->resetErrorBag();
    }

    public function speichern(TerminanfrageZuordnung $zuordnung): void
    {
        $daten = $this->validate([
            'form.art'          => 'required|in:reinigung,pellet,anderes',
            'form.name'         => 'required|string|max:100',
            'form.telefon'      => ['required', 'string', 'max:40', 'regex:/\d.*\d.*\d.*\d.*\d.*\d/'],
            'form.strasse'      => 'nullable|string|max:120',
            'form.ort'          => 'nullable|string|max:80',
            'form.email'        => 'nullable|email|max:150',
            'form.modell'       => 'nullable|string|max:100',
            'form.seriennummer' => 'nullable|string|max:60',
            'form.nachricht'    => 'nullable|string|max:3000',
            'form.dringend'     => 'boolean',
            'form.sprache'      => 'required|in:de,it',
            'form.termin_datum' => 'nullable|date_format:Y-m-d',
            'form.termin_von'   => 'exclude_without:form.termin_datum|required|date_format:H:i',
            'form.termin_bis'   => 'exclude_without:form.termin_datum|required|date_format:H:i|after:form.termin_von',
        ], [
            'form.name.required'       => 'Bitte den Namen eintragen.',
            'form.telefon.*'           => 'Bitte eine gültige Telefonnummer eintragen.',
            'form.email.email'         => 'Diese E-Mail-Adresse stimmt nicht.',
            'form.termin_datum.*'      => 'Dieses Datum stimmt nicht.',
            'form.termin_von.*'        => 'Bitte die Uhrzeit eintragen.',
            'form.termin_bis.after'    => '„Bis“ muss nach „Von“ liegen.',
            'form.termin_bis.*'        => 'Bitte die Uhrzeit eintragen.',
        ])['form'];

        // Straße und Ort dürfen in der Tabelle nicht NULL sein, der Rest schon
        foreach ($daten as $feld => $wert) {
            $daten[$feld] = is_string($wert) ? trim($wert) : $wert;
            if (in_array($feld, ['strasse', 'ort'], true)) {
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
                : new Terminanfrage(['rueckruf' => 'egal']);
            $this->terminSpeichern($anfrage, $daten);
            $zuordnung->vergessen($anfrage->id);   // Name oder Nummer geändert: neu suchen

            $this->meldung = ($this->bearbeiteId ? 'Änderungen gespeichert' : 'Eingetragen') . ": {$anfrage->name}"
                . ($anfrage->termin_text ? ", {$anfrage->termin_text}" : '');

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

    /** Kunde hat den Vorschlag angenommen: Vorschlag wird zum festen Termin */
    public function zusagen(int $id): void
    {
        $this->versuche(function () use ($id) {
            $a = Terminanfrage::with('gebaeude')->findOrFail($id);
            if (! $a->vorschlag_datum) {
                return;
            }
            $this->terminSpeichern($a, [
                'termin_datum' => $a->vorschlag_datum,
                'termin_von'   => $a->vorschlag_von,
                'termin_bis'   => $a->vorschlag_bis,
            ]);
            $this->meldung = "Termin steht: {$a->name}, {$a->termin_text}. Du findest ihn jetzt unter „Termine“.";
        });
    }

    /** Speichert und vermerkt beim verknüpften Gebäude, wenn sich der Termin geändert hat */
    private function terminSpeichern(Terminanfrage $anfrage, array $daten): void
    {
        $vorher = $anfrage->termin_text;
        $anfrage->fill($daten);
        $nachher = $anfrage->termin_text;
        if ($vorher !== $nachher) {
            // Der alte Vorschlag ist damit hinfällig
            $anfrage->fill(array_fill_keys(['vorschlag_datum', 'vorschlag_von', 'vorschlag_bis', 'vorschlag_weg', 'vorschlag_am'], null));
        }
        $anfrage->save();

        if ($vorher !== $nachher) {
            $anfrage->gebaeude?->notizHinzufuegen(match (true) {
                $nachher === null => "Termin abgesagt: {$vorher}",
                $vorher === null  => "Termin vereinbart: {$nachher}",
                default           => "Termin verschoben: {$vorher} → {$nachher}",
            });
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

    /** Merkt sich, welcher Termin dem Kunden per SMS oder WhatsApp vorgeschlagen wurde */
    public function vorschlagMerken(int $id, string $datum, string $von, string $bis, string $weg): void
    {
        $uhrzeit = '/^([01]\d|2[0-3]):[0-5]\d$/';
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $datum) || ! preg_match($uhrzeit, $von) || ! preg_match($uhrzeit, $bis)
            || ! in_array($weg, ['sms', 'whatsapp'], true)) {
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
            $anfrage->save();

            if ($neu) {
                $anfrage->gebaeude?->notizHinzufuegen(
                    "Termin vorgeschlagen: {$anfrage->vorschlag_text}, per " . ($weg === 'sms' ? 'SMS' : 'WhatsApp') . " an {$anfrage->name}"
                );
            }
        });
    }

    // ── Anzeige ────────────────────────────────────────────────────

    public function render(TerminanfrageZuordnung $zuordnung)
    {
        $abfrage = match (true) {
            $this->anfrage !== ''        => Terminanfrage::whereKey((int) $this->anfrage),
            $this->status === 'termine'  => Terminanfrage::mitTermin()->orderBy('termin_datum')->orderBy('termin_von'),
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
            'naechsterTag'     => now('Europe/Rome')->addWeekday()->format('Y-m-d'),
        ]);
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
