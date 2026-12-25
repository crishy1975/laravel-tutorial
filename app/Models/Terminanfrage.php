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
        'nachricht', 'dringend', 'sprache', 'erledigt_at',
        'gebaeude_id', 'dokument_id', 'log_id',
    ];

    protected $casts = [
        'typenschild_unbekannt' => 'boolean',
        'dringend'              => 'boolean',
        'erledigt_at'           => 'datetime',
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

    public function scopeOffen(Builder $query): Builder
    {
        return $query->whereNull('erledigt_at');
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

    /** Text zum Einfügen in den Terminkalender */
    public function getKalenderTextAttribute(): string
    {
        return implode("\n", array_filter([
            ($this->dringend ? 'DRINGEND: ' : '') . "{$this->art_text}: {$this->name}",
            "{$this->strasse}, {$this->ort}",
            "Tel. {$this->telefon}",
            $this->gebaeude ? "Codex: {$this->gebaeude->codex}" : null,
            $this->modell ? "Modell: {$this->modell}" : null,
            $this->seriennummer ? "Seriennummer: {$this->seriennummer}" : null,
            $this->nachricht,
            $this->uschiweb_link,
        ]));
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
        return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode("{$this->strasse}, {$this->ort}");
    }
}
