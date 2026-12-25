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
    public string $status = 'offen';   // offen | erledigt

    // Nur eine bestimmte Anfrage zeigen (Link aus dem Kalender)
    #[Url(except: '')]
    public string $anfrage = '';

    // Gebäude von Hand suchen: bei welcher Anfrage ist das Suchfeld offen?
    public ?int $sucheFuer = null;
    public string $suchtext = '';

    public ?string $fehler = null;

    public function zeige(string $status): void
    {
        $this->status = $status === 'erledigt' ? 'erledigt' : 'offen';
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
