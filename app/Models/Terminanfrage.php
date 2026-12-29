<?php
// PFAD: app/Models/Terminanfrage.php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class Terminanfrage extends Model
{
    protected $table = 'terminanfragen';

    public const ARTEN = [
        'reinigung' => 'Reinigung und Kontrolle',
        'pellet'    => 'Service am Pelletofen',
        'anderes'   => 'Andere Anfrage',
    ];

    protected $fillable = [
        'art', 'name', 'telefon', 'strasse', 'ort', 'email', 'rueckruf',
        'modell', 'seriennummer', 'typenschild_unbekannt', 'foto',
        'nachricht', 'dringend', 'sprache', 'vorlage_id', 'erledigt_at', 'quelle', 'ergaenzt',
        'gebaeude_id', 'dokument_id', 'log_id',
        'vorschlag_datum', 'vorschlag_von', 'vorschlag_bis', 'vorschlag_weg', 'vorschlag_am',
        'termin_datum', 'termin_von', 'termin_bis', 'zugesagt_am', 'kalender_termin', 'kalender_am',
    ];

    protected $casts = [
        'typenschild_unbekannt' => 'boolean',
        'dringend'              => 'boolean',
        'erledigt_at'           => 'datetime',
        'vorschlag_datum'       => 'date',
        'vorschlag_am'          => 'datetime',
        'termin_datum'          => 'date',
        'zugesagt_am'           => 'datetime',
        'kalender_am'           => 'datetime',
    ];

    protected static function booted(): void
    {
        // Nicht zugeordnetes Foto mitlöschen. Nach dem Verknüpfen gehört es dem Gebäude und bleibt.
        static::deleted(function (Terminanfrage $anfrage) {
            if ($anfrage->foto) {
                Storage::disk('local')->delete($anfrage->foto);
            }
        });
    }

    public function gebaeude(): BelongsTo
    {
        return $this->belongsTo(Gebaeude::class, 'gebaeude_id');
    }

    public function dokument(): BelongsTo
    {
        return $this->belongsTo(GebaeudeDocument::class, 'dokument_id');
    }

    /** Wo das Foto gerade liegt: bei der Anfrage oder bei den Gebäude-Dokumenten */
    public function getFotoPfadAttribute(): ?string
    {
        return $this->foto ?: $this->dokument?->pfad;
    }

    /** Noch zu bearbeiten: nicht erledigt und noch kein fester Termin */
    public function scopeOffen(Builder $query): Builder
    {
        return $query->whereNull('erledigt_at')->whereNull('termin_datum');
    }

    /** Termin steht fest, Arbeit noch nicht erledigt */
    public function scopeMitTermin(Builder $query): Builder
    {
        return $query->whereNull('erledigt_at')->whereNotNull('termin_datum');
    }

    /** Name, sonst Gebäude, sonst Nummer: Bei einem Anruf ist oft nur eines davon bekannt */
    public function getAnzeigeNameAttribute(): string
    {
        return $this->name ?: ($this->gebaeude?->gebaeude_name ?: ($this->telefon ?: 'Ohne Namen'));
    }

    public function getAdresseAttribute(): string
    {
        return implode(', ', array_filter([$this->strasse, $this->ort]));
    }

    /** "28.12.2026, 09:00 - 12:00" oder null */
    public function getTerminTextAttribute(): ?string
    {
        return $this->termin_datum
            ? $this->termin_datum->format('d.m.Y') . ", {$this->termin_von} - {$this->termin_bis}"
            : null;
    }

    /** Wie der Termin vorgeschlagen wurde */
    public function getVorschlagWegTextAttribute(): ?string
    {
        return match ($this->vorschlag_weg) {
            'sms'      => 'SMS',
            'whatsapp' => 'WhatsApp',
            'telefon'  => 'telefonisch',
            default    => null,
        };
    }

    /** Steht der Termin mit genau dieser Zeit im Google Kalender? */
    public function getImKalenderAttribute(): bool
    {
        return $this->termin_text !== null && $this->kalender_termin === $this->termin_text;
    }

    public function getArtTextAttribute(): string
    {
        return self::ARTEN[$this->art] ?? $this->art;
    }

    /** Nummer für tel:-Links */
    public function getTelefonLinkAttribute(): string
    {
        return preg_replace('/[^0-9+]/', '', $this->telefon);
    }

    /** Nummer mit Landesvorwahl, nur Ziffern (für WhatsApp und SMS) */
    public function getTelefonInternationalAttribute(): string
    {
        $nummer = $this->telefon_link;
        $ziffern = str_replace('+', '', $nummer);

        if (str_starts_with($nummer, '+')) {
            return $ziffern;
        }
        if (str_starts_with($ziffern, '00')) {
            return substr($ziffern, 2);
        }
        // "39 338 1234567" ohne Plus. Kurze Nummern mit 39x sind italienische Handynummern.
        return strlen($ziffern) >= 12 && str_starts_with($ziffern, '39') ? $ziffern : '39' . $ziffern;
    }

    /** Italienische Festnetznummer: kann keine SMS empfangen */
    public function getIstFestnetzAttribute(): bool
    {
        return str_starts_with($this->telefon_international, '390');
    }

    /** "28.12.2026, 09:00 - 12:00" oder null */
    public function getVorschlagTextAttribute(): ?string
    {
        return $this->vorschlag_datum
            ? $this->vorschlag_datum->format('d.m.Y') . ", {$this->vorschlag_von} - {$this->vorschlag_bis}"
            : null;
    }

    /** Text zum Einfügen in den Terminkalender */
    public function getKalenderTextAttribute(): string
    {
        return implode("\n", array_filter([
            ($this->dringend ? 'DRINGEND: ' : '') . "{$this->art_text}: {$this->anzeige_name}",
            $this->adresse,
            $this->telefon ? "Tel. {$this->telefon}" : null,
            $this->termin_text
                ? "Termin: {$this->termin_text}"
                : ($this->vorschlag_text ? "Vorgeschlagen: {$this->vorschlag_text}" : null),
            $this->gebaeude ? "Codex: {$this->gebaeude->codex}" : null,
            $this->modell ? "Modell: {$this->modell}" : null,
            $this->seriennummer ? "Seriennummer: {$this->seriennummer}" : null,
            $this->nachricht,
            $this->uschiweb_link,
        ]));
    }

    /** Neuer Termin im Google Kalender, ausgefüllt mit dem Termin (oder dem Vorschlag). Speichern muss man dort selbst. */
    public function getGoogleKalenderLinkAttribute(): string
    {
        [$titel, $beschreibung] = explode("\n", $this->kalender_text, 2);

        $daten = [
            'action'   => 'TEMPLATE',
            'text'     => $titel,
            'details'  => preg_replace('/^(Termin|Vorgeschlagen): \d.*\n/m', '', $beschreibung, 1),
            'location' => $this->adresse,
        ];

        $art = $this->termin_datum ? 'termin' : 'vorschlag';
        if ($datum = $this->{"{$art}_datum"}) {
            $tag = $datum->format('Ymd');
            $zeit = fn (string $uhr) => $tag . 'T' . str_replace(':', '', $uhr) . '00';
            $daten['dates'] = $zeit($this->{"{$art}_von"}) . '/' . $zeit($this->{"{$art}_bis"});
            $daten['ctz'] = 'Europe/Rome';
        }

        return 'https://calendar.google.com/calendar/render?' . http_build_query($daten, '', '&', PHP_QUERY_RFC3986);
    }

    /** Verknüpft: Reinigungsplanung, gefiltert auf das Gebäude. Sonst: direkt zu dieser Anfrage. */
    public function getUschiwebLinkAttribute(): string
    {
        $g = $this->gebaeude;

        if (! $g) {
            return route('terminanfragen.index', ['anfrage' => $this->id]);
        }

        return route('reinigungsplanung.index', $g->codex
            ? ['codex' => $g->codex]
            : ['gebaeude' => $g->gebaeude_name ?: $g->strasse]);
    }

    public function getKartenLinkAttribute(): string
    {
        return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($this->adresse);
    }
}
