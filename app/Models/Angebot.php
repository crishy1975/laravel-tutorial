<?php
// app/Models/Angebot.php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;

class Angebot extends Model
{
    use SoftDeletes;

    protected $table = 'angebote';

    protected $fillable = [
        'jahr',
        'laufnummer',
        'gebaeude_id',
        'adresse_id',
        'fattura_profile_id',
        'empfaenger_name',
        'empfaenger_strasse',
        'empfaenger_hausnummer',
        'empfaenger_plz',
        'empfaenger_ort',
        'empfaenger_land',
        'empfaenger_email',
        'empfaenger_steuernummer',
        'empfaenger_codice_fiscale',
        'empfaenger_pec',
        'empfaenger_codice_destinatario',
        'geb_codex',
        'geb_name',
        'geb_strasse',
        'geb_plz',
        'geb_ort',
        'titel',
        'datum',
        'gueltig_bis',
        'laufzeit_jahre',
        'start_jahr',
        'jaehrliche_erhoehung',
        'festpreis',
        'netto_summe',
        'mwst_satz',
        'mwst_betrag',
        'brutto_summe',
        'einleitung',
        'bemerkung_kunde',
        'bemerkung_intern',
        'status',
        'versendet_am',
        'versendet_an_email',
        'rechnung_id',
        'umgewandelt_am',
        'pdf_pfad',
    ];

    protected $casts = [
        'datum'           => 'date',
        'gueltig_bis'     => 'date',
        'versendet_am'    => 'datetime',
        'umgewandelt_am'  => 'datetime',
        'netto_summe'     => 'decimal:2',
        'mwst_satz'       => 'decimal:2',
        'mwst_betrag'     => 'decimal:2',
        'brutto_summe'    => 'decimal:2',
        'laufzeit_jahre'  => 'integer',
        'start_jahr'      => 'integer',
        'jaehrliche_erhoehung' => 'decimal:2',
        'festpreis'       => 'boolean',
    ];

    protected $appends = ['angebotsnummer', 'status_badge'];

    // ═══════════════════════════════════════════════════════════
    // RELATIONSHIPS
    // ═══════════════════════════════════════════════════════════

    public function gebaeude(): BelongsTo
    {
        return $this->belongsTo(Gebaeude::class);
    }

    public function adresse(): BelongsTo
    {
        return $this->belongsTo(Adresse::class);
    }

    public function fatturaProfile(): BelongsTo
    {
        return $this->belongsTo(FatturaProfile::class, 'fattura_profile_id');
    }

    public function rechnung(): BelongsTo
    {
        return $this->belongsTo(Rechnung::class);
    }

    public function positionen(): HasMany
    {
        return $this->hasMany(AngebotPosition::class)->orderBy('position');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(AngebotLog::class)->orderByDesc('created_at');
    }

    // ═══════════════════════════════════════════════════════════
    // ACCESSORS
    // ═══════════════════════════════════════════════════════════

    /**
     * Formatierte Angebotsnummer: A2025/0001
     */
    public function getAngebotsnummerAttribute(): string
    {
        return sprintf('A%d/%04d', $this->jahr, $this->laufnummer);
    }

    /**
     * Status als Badge fuer UI
     */
    public function getStatusBadgeAttribute(): string
    {
        return match($this->status) {
            'entwurf'    => '<span class="badge bg-secondary">Entwurf</span>',
            'versendet'  => '<span class="badge bg-primary">Versendet</span>',
            'angenommen' => '<span class="badge bg-success">Angenommen</span>',
            'abgelehnt'  => '<span class="badge bg-danger">Abgelehnt</span>',
            'abgelaufen' => '<span class="badge bg-warning text-dark">Abgelaufen</span>',
            'rechnung'   => '<span class="badge bg-info">Rechnung</span>',
            default      => '<span class="badge bg-secondary">' . $this->status . '</span>',
        };
    }

    /**
     * Status-Text (deutsch)
     */
    public function getStatusTextAttribute(): string
    {
        return match($this->status) {
            'entwurf'    => 'Entwurf',
            'versendet'  => 'Versendet',
            'angenommen' => 'Angenommen',
            'abgelehnt'  => 'Abgelehnt',
            'abgelaufen' => 'Abgelaufen',
            'rechnung'   => 'In Rechnung umgewandelt',
            default      => $this->status,
        };
    }

    /**
     * Ist abgelaufen?
     */
    public function getIstAbgelaufenAttribute(): bool
    {
        if (!$this->gueltig_bis) {
            return false;
        }
        return $this->gueltig_bis->isPast() && !in_array($this->status, ['angenommen', 'rechnung']);
    }

    /**
     * Netto formatiert
     */
    public function getNettoFormatiertAttribute(): string
    {
        return number_format($this->netto_summe, 2, ',', '.') . ' EUR';
    }

    /**
     * Brutto formatiert
     */
    public function getBruttoFormatiertAttribute(): string
    {
        return number_format($this->brutto_summe, 2, ',', '.') . ' EUR';
    }

    /**
     * Empfaenger-Adresse als mehrzeiligen String
     */
    public function getEmpfaengerAdresseAttribute(): string
    {
        $lines = [];
        
        if ($this->empfaenger_name) {
            $lines[] = $this->empfaenger_name;
        }
        
        $strasse = trim(($this->empfaenger_strasse ?? '') . ' ' . ($this->empfaenger_hausnummer ?? ''));
        if ($strasse) {
            $lines[] = $strasse;
        }
        
        $ort = trim(($this->empfaenger_plz ?? '') . ' ' . ($this->empfaenger_ort ?? ''));
        if ($ort) {
            $lines[] = $ort;
        }
        
        if ($this->empfaenger_land && strtoupper($this->empfaenger_land) !== 'IT') {
            $lines[] = $this->empfaenger_land;
        }
        
        return implode("\n", $lines);
    }

    // ═══════════════════════════════════════════════════════════
    // MEHRJAHRES-ANGEBOT
    // ═══════════════════════════════════════════════════════════

    /**
     * Laeuft das Angebot ueber mehr als ein Jahr?
     */
    public function getIstMehrjaehrigAttribute(): bool
    {
        return ($this->laufzeit_jahre ?? 1) > 1 && $this->start_jahr;
    }

    /**
     * Liste der Leistungsjahre, z.B. [2027, 2028, 2029]
     */
    public function getLeistungsjahreAttribute(): array
    {
        if (!$this->ist_mehrjaehrig) {
            return [];
        }
        return range($this->start_jahr, $this->start_jahr + $this->laufzeit_jahre - 1);
    }

    /**
     * Zeitraum als Text, z.B. "2027-2029"
     */
    public function getLaufzeitTextAttribute(): string
    {
        if (!$this->ist_mehrjaehrig) {
            return '';
        }
        return $this->start_jahr . '-' . ($this->start_jahr + $this->laufzeit_jahre - 1);
    }

    /**
     * Positionen gruppiert nach Leistungsjahr.
     * Positionen ohne Jahr landen unter dem Schluessel '' (allgemein).
     */
    public function positionenNachJahr()
    {
        return $this->positionen
            ->sortBy([['leistungsjahr', 'asc'], ['position', 'asc']])
            ->groupBy(fn ($p) => $p->leistungsjahr ?? '');
    }

    /**
     * Netto-Summe eines Leistungsjahres
     */
    public function summeJahr(?int $jahr): float
    {
        return (float) $this->positionen
            ->filter(fn ($p) => (int) $p->leistungsjahr === (int) $jahr)
            ->sum('gesamtpreis');
    }

    /**
     * Standard-Leistungsjahr fuer die Umwandlung in eine Rechnung:
     * aktuelles Jahr, falls in der Laufzeit, sonst das erste Jahr.
     */
    public function standardLeistungsjahr(): ?int
    {
        if (!$this->ist_mehrjaehrig) {
            return null;
        }
        $jetzt = now()->year;
        return in_array($jetzt, $this->leistungsjahre) ? $jetzt : $this->start_jahr;
    }

    // ═══════════════════════════════════════════════════════════
    // NUMMERNVERGABE
    // ═══════════════════════════════════════════════════════════

    /**
     * Naechste freie Angebotsnummer fuer ein Jahr
     */
    public static function naechsteLaufnummer(int $jahr): int
    {
        $max = static::withTrashed()
            ->where('jahr', $jahr)
            ->max('laufnummer');

        return ($max ?? 0) + 1;
    }

    // ═══════════════════════════════════════════════════════════
    // FACTORY METHODS
    // ═══════════════════════════════════════════════════════════

    /**
     * Erstellt ein Angebot aus einem Gebaeude
     * 
     * WICHTIG: E-Mail wird aus der POSTADRESSE geholt!
     * 
     * @param Gebaeude $gebaeude
     * @param array $overrides  Optionen:
     *   - titel: Angebots-Titel
     *   - datum: Angebotsdatum
     *   - gueltig_bis: Gültigkeitsdatum
     *   - mit_aufschlag: bool (Standard: true) - Preisaufschlag anwenden?
     *   - laufzeit_jahre: int (Standard: 1) - Angebot ueber X Jahre
     *   - start_jahr: int (Standard: aktuelles Jahr) - erstes Leistungsjahr
     *   - jaehrliche_erhoehung: float % (Standard: 0) - Erhoehung ab dem 2. Jahr, kumulativ
     *   - einleitung, bemerkung_kunde, bemerkung_intern: Texte
     */
    public static function createFromGebaeude(Gebaeude $gebaeude, array $overrides = []): self
    {
        return DB::transaction(function () use ($gebaeude, $overrides) {
            return static::erstelleAusGebaeude($gebaeude, $overrides);
        });
    }

    protected static function erstelleAusGebaeude(Gebaeude $gebaeude, array $overrides): self
    {
        $gebaeude->load(['rechnungsempfaenger', 'postadresse', 'aktiveArtikel', 'fatturaProfile']);
        
        $empfaenger = $gebaeude->rechnungsempfaenger;
        $postadresse = $gebaeude->postadresse;
        $jahr = now()->year;
        
        // Aufschlag-Option auslesen (Standard: true = mit Aufschlag)
        $mitAufschlag = $overrides['mit_aufschlag'] ?? true;

        // Mehrjahres-Optionen
        $laufzeit = max(1, min(10, (int) ($overrides['laufzeit_jahre'] ?? 1)));
        $startJahr = (int) ($overrides['start_jahr'] ?? $jahr) ?: $jahr;
        $erhoehung = max(0, (float) ($overrides['jaehrliche_erhoehung'] ?? 0));
        $mehrjaehrig = $laufzeit > 1;
        // Gleicher Betrag in jedem Jahr (Standard: ja)
        $festpreis = $mehrjaehrig && ($overrides['festpreis'] ?? true);
        $endJahr = $startJahr + $laufzeit - 1;

        // Angebot erstellen
        $angebot = new static();
        $angebot->jahr = $jahr;
        $angebot->laufnummer = static::naechsteLaufnummer($jahr);
        $angebot->gebaeude_id = $gebaeude->id;
        $angebot->adresse_id = $empfaenger?->id;
        $angebot->fattura_profile_id = $gebaeude->fattura_profile_id;

        $angebot->laufzeit_jahre = $laufzeit;
        $angebot->start_jahr = $mehrjaehrig ? $startJahr : null;
        $angebot->jaehrliche_erhoehung = $mehrjaehrig ? $erhoehung : 0;
        $angebot->festpreis = $festpreis;
        
        // Datum
        $angebot->datum = $overrides['datum'] ?? now();
        $angebot->gueltig_bis = $overrides['gueltig_bis'] ?? now()->addDays(30);
        
        // Titel
        $standardTitel = 'Angebot fuer ' . ($gebaeude->gebaeude_name ?: $gebaeude->codex);
        if ($mehrjaehrig) {
            $standardTitel .= ' (' . $startJahr . '-' . $endJahr . ')';
        }
        $angebot->titel = $overrides['titel'] ?? $standardTitel;
        
        // MwSt aus Fattura-Profil
        $mwstSatz = $gebaeude->fatturaProfile?->mwst_satz ?? 22.00;
        $angebot->mwst_satz = $mwstSatz;
        
        // Empfaenger-Snapshot (Adressdaten vom Rechnungsempfaenger)
        if ($empfaenger) {
            $angebot->empfaenger_name = $empfaenger->name;
            $angebot->empfaenger_strasse = $empfaenger->strasse;
            $angebot->empfaenger_hausnummer = $empfaenger->hausnummer;
            $angebot->empfaenger_plz = $empfaenger->plz;
            $angebot->empfaenger_ort = $empfaenger->wohnort;
            $angebot->empfaenger_land = $empfaenger->land ?? 'IT';
            $angebot->empfaenger_steuernummer = $empfaenger->steuernummer;
            $angebot->empfaenger_codice_fiscale = $empfaenger->codice_fiscale;
            $angebot->empfaenger_pec = $empfaenger->pec;
            $angebot->empfaenger_codice_destinatario = $empfaenger->codice_destinatario;
        }
        
        // E-Mail aus POSTADRESSE holen (Fallback: Rechnungsempfaenger)
        $angebot->empfaenger_email = $postadresse?->email ?? $empfaenger?->email;
        
        // Gebaeude-Snapshot
        $angebot->geb_codex = $gebaeude->codex;
        $angebot->geb_name = $gebaeude->gebaeude_name;
        $angebot->geb_strasse = trim(($gebaeude->strasse ?? '') . ' ' . ($gebaeude->hausnummer ?? ''));
        $angebot->geb_plz = $gebaeude->plz;
        $angebot->geb_ort = $gebaeude->wohnort;
        
        // Overrides anwenden
        foreach (['einleitung', 'bemerkung_kunde', 'bemerkung_intern'] as $field) {
            if (isset($overrides[$field])) {
                $angebot->$field = $overrides[$field];
            }
        }
        
        $angebot->status = 'entwurf';
        $angebot->save();
        
        // 1) Preise fuer das erste Leistungsjahr berechnen (wie bisher)
        $preisJahr = $startJahr;
        $aufschlagAngewendet = false;
        $basisPositionen = [];
        
        foreach ($gebaeude->aktiveArtikel as $artikel) {
            $basisPreis = (float) $artikel->einzelpreis;
            
            if ($mitAufschlag) {
                // Falls preis_gueltig_ab existiert: kumulative Berechnung
                // Sonst: einfacher Aufschlag für das Jahr
                if (!empty($artikel->preis_gueltig_ab)) {
                    $einzelpreis = $gebaeude->berechnePreisMitKumulativerErhoehung(
                        $basisPreis,
                        $artikel->preis_gueltig_ab,
                        $preisJahr
                    );
                } else {
                    $einzelpreis = $gebaeude->berechnePreisMitAufschlag($basisPreis, $preisJahr);
                }
                
                if ($einzelpreis != $basisPreis) {
                    $aufschlagAngewendet = true;
                }
            } else {
                // OHNE Aufschlag: Originalpreis verwenden
                $einzelpreis = $basisPreis;
            }

            $basisPositionen[] = [
                'artikel'     => $artikel,
                'einzelpreis' => (float) $einzelpreis,
                'anzahl'      => (float) $artikel->anzahl,
            ];
        }

        // Faktoren je Jahr: Jahr 1 = 1.0, danach kumulativ +x%
        $faktoren = [];
        for ($i = 0; $i < $laufzeit; $i++) {
            $faktoren[$i] = pow(1 + $erhoehung / 100, $i);
        }
        // Festpreis: Durchschnitt aller Jahresfaktoren -> jedes Jahr gleicher Betrag,
        // Gesamtsumme entspricht der Summe mit jaehrlicher Erhoehung
        $durchschnittsFaktor = array_sum($faktoren) / count($faktoren);

        // 2) Positionen je Leistungsjahr anlegen
        $position = 1;
        for ($i = 0; $i < $laufzeit; $i++) {
            $leistungsjahr = $startJahr + $i;
            $faktor = $festpreis ? $durchschnittsFaktor : $faktoren[$i];

            foreach ($basisPositionen as $bp) {
                $einzelpreis = round($bp['einzelpreis'] * $faktor, 2);
                $gesamtpreis = round($einzelpreis * $bp['anzahl'], 2);

                $angebot->positionen()->create([
                    'artikel_gebaeude_id' => $bp['artikel']->id,
                    'position'            => $position++,
                    'leistungsjahr'       => $mehrjaehrig ? $leistungsjahr : null,
                    'beschreibung'        => $bp['artikel']->beschreibung,
                    'anzahl'              => $bp['anzahl'],
                    'einheit'             => 'Stueck',
                    'einzelpreis'         => $einzelpreis,
                    'gesamtpreis'         => $gesamtpreis,
                ]);
            }
        }
        
        // Betraege berechnen
        $angebot->berechneBetraege();
        
        // Log erstellen
        if ($mitAufschlag && $aufschlagAngewendet) {
            $aufschlagInfo = ' (Preisaufschlag ' . $gebaeude->getAufschlagProzent($preisJahr) . '% angewendet)';
        } elseif (!$mitAufschlag) {
            $aufschlagInfo = ' (ohne Preisaufschlag)';
        } else {
            $aufschlagInfo = '';
        }

        if ($mehrjaehrig) {
            $aufschlagInfo .= ' | Laufzeit ' . $laufzeit . ' Jahre (' . $startJahr . '-' . $endJahr . ')'
                . ($erhoehung > 0 ? ', +' . number_format($erhoehung, 2, ',', '.') . '% pro Jahr' : '')
                . ($festpreis ? ', gleicher Betrag jedes Jahr (Durchschnitt)' : '');
        }
        
        AngebotLog::log(
            $angebot->id,
            'erstellt',
            'Angebot erstellt',
            'Angebot aus Gebaeude ' . ($gebaeude->codex ?: $gebaeude->id) . ' erstellt' . $aufschlagInfo
        );
        
        return $angebot;
    }

    // ═══════════════════════════════════════════════════════════
    // BERECHNUNGEN
    // ═══════════════════════════════════════════════════════════

    /**
     * Berechnet Netto, MwSt und Brutto aus Positionen
     */
    public function berechneBetraege(): void
    {
        $netto = $this->positionen()->sum('gesamtpreis');
        $mwst = round($netto * ($this->mwst_satz / 100), 2);
        $brutto = round($netto + $mwst, 2);
        
        $this->update([
            'netto_summe'  => $netto,
            'mwst_betrag'  => $mwst,
            'brutto_summe' => $brutto,
        ]);
    }

    // ═══════════════════════════════════════════════════════════
    // KONVERTIERUNG ZU RECHNUNG
    // ═══════════════════════════════════════════════════════════

    /**
     * Wandelt Angebot in Rechnung um
     */
    public function zuRechnung(array $overrides = []): Rechnung
    {
        if ($this->rechnung_id) {
            throw new \Exception('Angebot wurde bereits in Rechnung umgewandelt.');
        }
        
        $this->load(['positionen', 'gebaeude']);

        // Mehrjahres-Angebot: nur Positionen EINES Leistungsjahres uebernehmen
        $positionen = $this->positionen;
        $leistungsjahr = null;
        if ($this->ist_mehrjaehrig) {
            $leistungsjahr = (int) ($overrides['leistungsjahr'] ?? $this->standardLeistungsjahr());
            if (!in_array($leistungsjahr, $this->leistungsjahre)) {
                throw new \Exception('Leistungsjahr ' . $leistungsjahr . ' liegt nicht in der Laufzeit ' . $this->laufzeit_text . '.');
            }
            $positionen = $positionen->filter(fn ($p) => (int) $p->leistungsjahr === $leistungsjahr);
        }

        if ($positionen->isEmpty()) {
            throw new \Exception('Keine Positionen zum Uebernehmen vorhanden.');
        }

        // Rechnung erstellen
        $rechnung = new Rechnung();
        $rechnung->jahr = now()->year;
        $rechnung->laufnummer = Rechnung::naechsteLaufnummer($rechnung->jahr);
        $rechnung->gebaeude_id = $this->gebaeude_id;
        $rechnung->fattura_profile_id = $this->fattura_profile_id;
        $rechnung->datum = $overrides['datum'] ?? now();
        $rechnung->status = 'draft';
        
        // Empfaenger uebernehmen
        $rechnung->re_name = $this->empfaenger_name;
        $rechnung->re_strasse = $this->empfaenger_strasse;
        $rechnung->re_hausnummer = $this->empfaenger_hausnummer;
        $rechnung->re_plz = $this->empfaenger_plz;
        $rechnung->re_wohnort = $this->empfaenger_ort;
        $rechnung->re_land = $this->empfaenger_land;
        $rechnung->re_steuernummer = $this->empfaenger_steuernummer;
        $rechnung->re_codice_fiscale = $this->empfaenger_codice_fiscale;
        $rechnung->re_pec = $this->empfaenger_pec;
        $rechnung->re_codice_destinatario = $this->empfaenger_codice_destinatario;
        
        // Gebaeude uebernehmen
        $rechnung->geb_codex = $this->geb_codex;
        $rechnung->geb_name = $this->geb_name;
        $rechnung->geb_strasse = $this->geb_strasse;
        $rechnung->geb_plz = $this->geb_plz;
        $rechnung->geb_wohnort = $this->geb_ort;
        
        // MwSt uebernehmen
        $rechnung->mwst_satz = $this->mwst_satz;
        
        // Bemerkung
        $bemerkungen = [];
        if ($leistungsjahr) {
            $bemerkungen[] = 'Leistungsjahr ' . $leistungsjahr . ' / Anno ' . $leistungsjahr
                . ' (Angebot ' . $this->angebotsnummer . ', Laufzeit ' . $this->laufzeit_text . ')';
        }
        if ($this->bemerkung_kunde) {
            $bemerkungen[] = $this->bemerkung_kunde;
        }
        if ($bemerkungen) {
            $rechnung->bemerkung = implode("\n", $bemerkungen);
        }
        
        // Referenz zum Angebot
        $rechnung->angebot_referenz = $this->angebotsnummer;
        
        $rechnung->save();
        
        // Positionen uebernehmen
        foreach ($positionen as $pos) {
            $rechnung->positionen()->create([
                'artikel_gebaeude_id' => $pos->artikel_gebaeude_id,
                'beschreibung'        => $pos->beschreibung,
                'anzahl'              => $pos->anzahl,
                'einzelpreis'         => $pos->einzelpreis,
                'gesamtpreis'         => $pos->gesamtpreis,
            ]);
        }
        
        // Rechnung berechnen
        $rechnung->berechneBetraege();
        
        // Angebot aktualisieren
        $this->update([
            'status'         => 'rechnung',
            'rechnung_id'    => $rechnung->id,
            'umgewandelt_am' => now(),
        ]);
        
        // Logs
        AngebotLog::log(
            $this->id,
            'umgewandelt',
            'In Rechnung umgewandelt',
            'Rechnung ' . $rechnung->volle_rechnungsnummer . ' erstellt'
                . ($leistungsjahr ? ' (Leistungsjahr ' . $leistungsjahr . ')' : '')
        );
        
        return $rechnung;
    }

    // ═══════════════════════════════════════════════════════════
    // VERSAND
    // ═══════════════════════════════════════════════════════════

    /**
     * Markiert als versendet
     */
    public function markiereAlsVersendet(?string $email = null): void
    {
        $this->update([
            'status'            => 'versendet',
            'versendet_am'      => now(),
            'versendet_an_email' => $email ?? $this->empfaenger_email,
        ]);
        
        AngebotLog::log(
            $this->id,
            'versendet',
            'Angebot versendet',
            'Per E-Mail an ' . ($email ?? $this->empfaenger_email)
        );
    }

    /**
     * Status aendern
     */
    public function setStatus(string $status, ?string $bemerkung = null): void
    {
        $alterStatus = $this->status;
        
        $this->update(['status' => $status]);
        
        AngebotLog::log(
            $this->id,
            'status_geaendert',
            'Status geaendert: ' . $alterStatus . ' -> ' . $status,
            $bemerkung
        );
    }

    // ═══════════════════════════════════════════════════════════
    // SCOPES
    // ═══════════════════════════════════════════════════════════

    public function scopeEntwurf($query)
    {
        return $query->where('status', 'entwurf');
    }

    public function scopeVersendet($query)
    {
        return $query->where('status', 'versendet');
    }

    public function scopeOffen($query)
    {
        return $query->whereIn('status', ['entwurf', 'versendet']);
    }

    public function scopeAbgeschlossen($query)
    {
        return $query->whereIn('status', ['angenommen', 'abgelehnt', 'abgelaufen', 'rechnung']);
    }

    public function scopeJahr($query, int $jahr)
    {
        return $query->where('jahr', $jahr);
    }
}
