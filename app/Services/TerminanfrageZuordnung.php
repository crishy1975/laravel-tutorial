<?php
// PFAD: app/Services/TerminanfrageZuordnung.php

namespace App\Services;

use App\Enums\GebaeudeLogTyp;
use App\Models\Gebaeude;
use App\Models\GebaeudeDocument;
use App\Models\GebaeudeLog;
use App\Models\StrassenMapping;
use App\Models\Terminanfrage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Terminanfrage <-> Gebäude: Vorschläge suchen, verknüpfen, Verknüpfung lösen.
 */
class TerminanfrageZuordnung
{
    private ?Collection $gebaeude = null;
    private ?array $mappings = null;
    private ?int $neuestesGebaeude = null;

    public function __construct(private TerminanfrageSuche $suche)
    {
    }

    // ═══════════════════════════════════════════════════════════
    // 🔎 VORSCHLÄGE
    // ═══════════════════════════════════════════════════════════

    /** @return array{treffer: array, anzahl: int} (eine Stunde gemerkt, damit die Liste schnell bleibt) */
    public function vorschlaege(Terminanfrage $anfrage): array
    {
        return Cache::remember($this->cacheKey($anfrage->id), now()->addHour(), fn () => $this->suche->finde(
            $anfrage->only(['name', 'telefon', 'email', 'strasse', 'ort']),
            $this->alleGebaeude(),
            $this->mappings ??= StrassenMapping::pluck('sort_key', 'strasse_original')->all(),
        ));
    }

    public function vergessen(int $anfrageId): void
    {
        Cache::forget($this->cacheKey($anfrageId));
    }

    /** Mit der höchsten Gebäude-ID: Ein neu angelegtes Gebäude erscheint sofort als Vorschlag */
    private function cacheKey(int $id): string
    {
        $this->neuestesGebaeude ??= (int) DB::table('gebaeude')->max('id');

        return "terminanfrage-vorschlag-{$id}-{$this->neuestesGebaeude}";
    }

    /** Alle Gebäude mit den Kontaktdaten der Postadresse und des Rechnungsempfängers (eine Abfrage) */
    private function alleGebaeude(): Collection
    {
        return $this->gebaeude ??= DB::table('gebaeude as g')
            ->leftJoin('adressen as p', fn ($j) => $j->on('p.id', '=', 'g.postadresse_id')->whereNull('p.deleted_at'))
            ->leftJoin('adressen as r', fn ($j) => $j->on('r.id', '=', 'g.rechnungsempfaenger_id')->whereNull('r.deleted_at'))
            ->whereNull('g.deleted_at')
            ->get([
                'g.id', 'g.codex', 'g.gebaeude_name', 'g.strasse', 'g.hausnummer', 'g.wohnort',
                'g.telefon', 'g.handy', 'g.email',
                'p.name as p_name', 'p.telefon as p_telefon', 'p.handy as p_handy', 'p.email as p_email', 'p.email_zweit as p_email2',
                'r.name as r_name', 'r.telefon as r_telefon', 'r.handy as r_handy', 'r.email as r_email', 'r.email_zweit as r_email2',
            ])
            ->each(function ($g) {
                $g->telefone = array_filter([$g->telefon, $g->handy, $g->p_telefon, $g->p_handy, $g->r_telefon, $g->r_handy]);
                $g->emails = array_filter([$g->email, $g->p_email, $g->p_email2, $g->r_email, $g->r_email2]);
                $g->namen = array_filter([$g->gebaeude_name, $g->p_name, $g->r_name]);
            });
    }

    // ═══════════════════════════════════════════════════════════
    // 🔗 VERKNÜPFEN / LÖSEN
    // ═══════════════════════════════════════════════════════════

    public function verknuepfen(Terminanfrage $anfrage, Gebaeude $gebaeude): void
    {
        if ($anfrage->gebaeude_id === $gebaeude->id) {
            return;
        }

        $alterPfad = $anfrage->foto_pfad;
        $neuerPfad = null;
        $dateiname = null;

        if ($alterPfad && Storage::disk('local')->exists($alterPfad)) {
            $dateiname = GebaeudeDocument::generateDateiname($alterPfad);
            $neuerPfad = GebaeudeDocument::generatePfad($gebaeude->id, $dateiname);
            $this->kopiere($alterPfad, $neuerPfad);
        }

        try {
            DB::transaction(function () use ($anfrage, $gebaeude, $neuerPfad, $dateiname) {
                if ($neuerPfad) {
                    $dokument = $anfrage->dokument;
                    if ($dokument) {
                        $dokument->update(['gebaeude_id' => $gebaeude->id, 'dateiname' => $dateiname, 'pfad' => $neuerPfad]);
                    } else {
                        $dokument = $this->erstelleDokument($anfrage, $gebaeude, $dateiname, $neuerPfad);
                    }
                    $anfrage->dokument_id = $dokument->id;
                    $anfrage->foto = null;
                }

                $log = $anfrage->log_id ? GebaeudeLog::find($anfrage->log_id) : null;
                if ($log) {
                    $log->update(['gebaeude_id' => $gebaeude->id]);
                } else {
                    $log = $this->erstelleLog($anfrage, $gebaeude);
                }

                $anfrage->log_id = $log->id;
                $anfrage->gebaeude_id = $gebaeude->id;
                $anfrage->save();
            });
        } catch (\Throwable $e) {
            // Datenbank hat nicht gespeichert: Kopie wieder weg, Original bleibt
            if ($neuerPfad) {
                Storage::disk('local')->delete($neuerPfad);
            }
            throw $e;
        }

        if ($neuerPfad) {
            Storage::disk('local')->delete($alterPfad);
        }
        $this->vergessen($anfrage->id);
    }

    public function loesen(Terminanfrage $anfrage): void
    {
        $dokument = $anfrage->dokument;
        $alterPfad = $dokument?->pfad;
        $neuerPfad = null;

        // Foto zurück zur Anfrage holen
        if ($alterPfad && Storage::disk('local')->exists($alterPfad)) {
            $neuerPfad = 'terminanfragen/' . GebaeudeDocument::generateDateiname($alterPfad);
            $this->kopiere($alterPfad, $neuerPfad);
        }

        try {
            DB::transaction(function () use ($anfrage, $dokument, $neuerPfad) {
                $logId = $anfrage->log_id;
                $anfrage->update(['gebaeude_id' => null, 'dokument_id' => null, 'log_id' => null, 'foto' => $neuerPfad ?? $anfrage->foto]);
                $dokument?->delete();
                if ($logId) {
                    GebaeudeLog::whereKey($logId)->delete();
                }
            });
        } catch (\Throwable $e) {
            if ($neuerPfad) {
                Storage::disk('local')->delete($neuerPfad);
            }
            throw $e;
        }

        if ($neuerPfad) {
            Storage::disk('local')->delete($alterPfad);
        }
        $this->vergessen($anfrage->id);
    }

    private function kopiere(string $von, string $nach): void
    {
        if (! Storage::disk('local')->copy($von, $nach)) {
            throw new RuntimeException('Foto konnte nicht kopiert werden.');
        }
    }

    private function erstelleDokument(Terminanfrage $anfrage, Gebaeude $gebaeude, string $dateiname, string $pfad): GebaeudeDocument
    {
        $datum = $anfrage->created_at->timezone('Europe/Rome');
        $endung = pathinfo($dateiname, PATHINFO_EXTENSION);

        return GebaeudeDocument::create([
            'gebaeude_id'     => $gebaeude->id,
            'titel'           => 'Typenschild Pelletofen, ' . $datum->format('d.m.Y'),
            'beschreibung'    => implode("\n", array_filter([
                $anfrage->modell ? "Modell: {$anfrage->modell}" : null,
                $anfrage->seriennummer ? "Seriennummer: {$anfrage->seriennummer}" : null,
                "Vom Kunden über das Terminformular geschickt ({$anfrage->name})",
            ])),
            'kategorie'       => 'foto',
            'dateiname'       => $dateiname,
            'original_name'   => 'Typenschild_' . $datum->format('Y-m-d') . '.' . $endung,
            'dateityp'        => Storage::disk('local')->mimeType($pfad) ?: 'image/jpeg',
            'dateiendung'     => $endung,
            'dateigroesse'    => Storage::disk('local')->size($pfad),
            'pfad'            => $pfad,
            'dokument_datum'  => $datum->toDateString(),
            'tags'            => 'Typenschild, Pelletofen',
            'ist_wichtig'     => false,
            'ist_archiviert'  => false,
            'hochgeladen_von' => Auth::id(),
        ]);
    }

    private function erstelleLog(Terminanfrage $anfrage, Gebaeude $gebaeude): GebaeudeLog
    {
        return GebaeudeLog::create([
            'gebaeude_id'     => $gebaeude->id,
            'typ'             => GebaeudeLogTyp::KUNDENKONTAKT,
            'titel'           => 'Terminanfrage über Homepage',
            'beschreibung'    => implode("\n", array_filter([
                $anfrage->art_text . ' (Anfrage vom ' . $anfrage->created_at->timezone('Europe/Rome')->format('d.m.Y H:i') . ')',
                $anfrage->modell ? "Modell: {$anfrage->modell}" : null,
                $anfrage->seriennummer ? "Seriennummer: {$anfrage->seriennummer}" : null,
                $anfrage->nachricht,
            ])),
            'user_id'         => Auth::id(),
            'kontakt_person'  => $anfrage->name,
            'kontakt_telefon' => $anfrage->telefon,
            'kontakt_email'   => $anfrage->email,
            'prioritaet'      => $anfrage->dringend ? 'hoch' : 'normal',
            'referenz_id'     => $anfrage->id,
            'referenz_typ'    => 'terminanfrage',
        ]);
    }

    // ═══════════════════════════════════════════════════════════
    // 📞 KONTAKTDATEN ÜBERNEHMEN (nur in leere Felder)
    // ═══════════════════════════════════════════════════════════

    /** Feld, in das die Nummer passt, oder null (Nummer schon bekannt oder Feld belegt) */
    public static function freiesTelefonfeld(Terminanfrage $anfrage): ?string
    {
        $g = $anfrage->gebaeude;
        if (! $g || TerminanfrageSuche::nummerEnthalten($anfrage->telefon, [$g->telefon, $g->handy])) {
            return null;
        }
        $feld = TerminanfrageSuche::telefonfeld($anfrage->telefon);

        return $g->{$feld} ? null : $feld;
    }

    public static function emailFrei(Terminanfrage $anfrage): bool
    {
        return $anfrage->email && $anfrage->gebaeude && ! $anfrage->gebaeude->email;
    }

    public function kontaktUebernehmen(Terminanfrage $anfrage): void
    {
        $neu = [];
        if ($feld = self::freiesTelefonfeld($anfrage)) {
            $neu[$feld] = $anfrage->telefon;
        }
        if (self::emailFrei($anfrage)) {
            $neu['email'] = $anfrage->email;
        }
        if ($neu) {
            $anfrage->gebaeude->update($neu);
            GebaeudeLog::geaendert($anfrage->gebaeude_id, $neu);
        }
    }
}
