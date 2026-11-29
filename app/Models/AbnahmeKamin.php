<?php
// Pfad: app/Models/AbnahmeKamin.php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ein Kamin / eine Abgasanlage innerhalb eines Abnahmeprotokolls.
 */
class AbnahmeKamin extends Model
{
    protected $table = 'abnahme_kamine';

    /** Felder pro Kamin (Abschnitte 1, 3.x, 4) */
    public const FELDER = [
        'bezeichnung',
        'ergebnis', 'ergebnis_bemerkung',
        'geraet_anzahl', 'geraet_leistung_kw', 'brennstoff', 'geraet_typ', 'verwendung',
        'kamin_zustand', 'kamin_typ', 'norm', 'laenge_m', 'durchmesser_mm', 'kamin_bemerkung',
        'mat_innen', 'mat_aussen', 'mat_isolierung', 'mat_bemerkung',
        'inst_name',
        'konf_kamin_vorhanden', 'konf_kamin_nr', 'konf_kamin_datum', 'konf_kamin_von',
        'konf_geraet_vorhanden', 'konf_geraet_nr', 'konf_geraet_datum', 'konf_geraet_von',
        'zul_temp_c', 'zul_betriebsweise', 'zul_abstand_mm', 'zul_ausbrandsicher', 'zul_kondensat', 'zul_kennzeichnung',
        'erg_struktur', 'erg_zuluft', 'erg_dichtheit', 'erg_innenbeschau', 'erg_sicherheit_dach', 'erg_bemerkung',
    ];

    public const DATUMSFELDER = ['konf_kamin_datum', 'konf_geraet_datum'];

    protected $fillable = [
        'abnahmeprotokoll_id',
        'reihenfolge',
        'installateur_adresse_id',
        ...self::FELDER,
    ];

    protected $casts = [
        'reihenfolge'       => 'integer',
        'konf_kamin_datum'  => 'date',
        'konf_geraet_datum' => 'date',
    ];

    // ═══════════════════════════════════════════════════════════
    // 🔗 RELATIONSHIPS
    // ═══════════════════════════════════════════════════════════

    public function protokoll(): BelongsTo
    {
        return $this->belongsTo(Abnahmeprotokoll::class, 'abnahmeprotokoll_id');
    }

    public function installateur(): BelongsTo
    {
        return $this->belongsTo(Adresse::class, 'installateur_adresse_id');
    }

    // ═══════════════════════════════════════════════════════════
    // 🧩 HELPER
    // ═══════════════════════════════════════════════════════════

    public function istGeeignet(): bool
    {
        return $this->ergebnis === Abnahmeprotokoll::OPTIONEN['ergebnis'][0];
    }

    /** Anzeigename: "Kamin 2 – Küche" */
    public function titel(?int $nr = null): string
    {
        $nr = $nr ?? $this->reihenfolge;
        return 'Kamin ' . $nr . ($this->bezeichnung ? ' – ' . $this->bezeichnung : '');
    }
}
