<?php
// Pfad: app/Models/Abnahmeprotokoll.php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;

class Abnahmeprotokoll extends Model
{
    use SoftDeletes;

    protected $table = 'abnahmeprotokolle';

    // ═══════════════════════════════════════════════════════════
    // 👷 KAMINKEHRER (2.1) – feste Vorbelegung, im Formular änderbar
    // ═══════════════════════════════════════════════════════════
    public const KAMINKEHRER = [
        'kk_name'      => 'Resch Christian',
        'kk_anschrift' => 'Galvanistr. 6 / via Galvani 6',
        'kk_wohnort'   => '39100 Bozen / Bolzano',
    ];

    /** Alle Formularfelder (ohne IDs) */
    public const FELDER = [
        'pruefung_nr', 'datum',
        'ergebnis', 'abgasanlage_nr', 'abgasanlage_von', 'ergebnis_bemerkung',
        'kk_name', 'kk_anschrift', 'kk_wohnort',
        'st_name', 'st_anschrift', 'st_wohnort', 'st_bauparzelle', 'st_baukonzession', 'st_beschreibung',
        'bes_name', 'bes_anschrift', 'bes_wohnort',
        'geraet_anzahl', 'geraet_leistung_kw', 'brennstoff', 'geraet_typ', 'verwendung',
        'kamin_zustand', 'kamin_typ', 'norm', 'laenge_m', 'durchmesser_mm', 'kamin_bemerkung',
        'mat_innen', 'mat_aussen', 'mat_isolierung', 'mat_bemerkung',
        'inst_name',
        'konf_kamin_vorhanden', 'konf_kamin_nr', 'konf_kamin_datum', 'konf_kamin_von',
        'konf_geraet_vorhanden', 'konf_geraet_nr', 'konf_geraet_datum', 'konf_geraet_von',
        'zul_temp_c', 'zul_betriebsweise', 'zul_abstand_mm', 'zul_ausbrandsicher', 'zul_kondensat', 'zul_kennzeichnung',
        'erg_struktur', 'erg_zuluft', 'erg_dichtheit', 'erg_innenbeschau', 'erg_sicherheit_dach', 'erg_bemerkung',
        'anlage_text',
    ];

    public const DATUMSFELDER = ['datum', 'konf_kamin_datum', 'konf_geraet_datum'];

    // ═══════════════════════════════════════════════════════════
    // 📋 AUSWAHLLISTEN (Feldname => Optionen)
    // ═══════════════════════════════════════════════════════════
    private const JA_NEIN = ['ja/si', 'nein/no'];

    private const PRUEFUNG = [
        'positiv/positivo',
        'negativ/negativo',
        'Gerät nicht vorhanden/apparecchio non installato',
        'nicht überprüft/non controllato',
    ];

    public const OPTIONEN = [
        'ergebnis' => [
            'geeignet/idoneo',
            'nicht geeignet/non idoneo',
        ],
        'brennstoff' => [
            'gasförmiger Brennstoff/comb. gassoso',
            'flüssiger Brennstoff/comb. liquido',
            'fester Brennstoff/comb. solido',
            'Gerät nicht installiert/app. non installato',
        ],
        'geraet_typ' => [
            '"A"-Gerät/app. tipo "A"',
            '"B"-Gerät/app. tipo "B"',
            '"C"-Gerät/app. tipo "C"',
            'Gerät nicht installiert/app. non installato',
        ],
        'verwendung' => [
            'Heizung/riscaldamento',
            'Heizung und Warmwasser/riscaldamento e acqua calda',
            'Warmwasser/acqua calda',
            'Raumheizer/stufa',
            'Kochzwecke/uso cucina',
            'Entlüftung/ventilazione',
            'Gerät nicht installiert/app. non installato',
        ],
        'kamin_zustand' => [
            'neuer Kamin/camino nuovo',
            'bestehender Kamin/camino esistente',
        ],
        'kamin_typ' => [
            'Einzelkamin/camino singolo',
            'Sammelkamin/camino collettivo',
            'verzweigter Sammelkamin/camino collettivo ramificato',
            'Rohreinzug/camino intubato',
            'Entlüftung/ventilazione',
            'konzentrische Abgasführung/scarico concentrico',
            'technischer Schacht/condotto tecnico',
        ],
        'norm' => [
            'UNI 7129 (Gas/gas < 35 kW)',
            'UNI 10683 (Holz/legna < 35 kW)',
            'UNI 10845 (Gas Sanierung/gas risanamento)',
            'UNI 11528 (Gas/gas > 35 kW)',
            'D.Lgs. 152/06 (flüssiger/fester Brennstoff - comb. liquido/solido > 35 kW)',
        ],
        'mat_innen' => [
            'Edelstahl/acciaio inox',
            'Kunststoff/plastica',
            'Schamotte/refrattario',
            'Aluminium/alluminio',
            'Glasfaser thermohärtendes Kunstharz/guaina termoindurente',
            'Keramik/ceramica',
            'Ton/argilla',
            'Formstein Leichtbeton/fibrocemento',
        ],
        'mat_aussen' => [
            'Edelstahl/acciaio inox',
            'Kunststoff/plastica',
            'Schamotte/refrattario',
            'Aluminium/alluminio',
            'Mauerwerk/muratura',
            'Formstein Leichtbeton/fibrocemento',
            'Kupfer/rame',
            'Mantelstein mit Wärmedämmung/vibrocompresso con isolante',
        ],
        'mat_isolierung' => [
            'Luft/aria',
            'Mineralwolle/lana di roccia',
            'nicht vorhanden/assente',
        ],
        'konf_kamin_vorhanden'  => self::JA_NEIN,
        'konf_geraet_vorhanden' => self::JA_NEIN,
        'zul_betriebsweise' => [
            'Unterdruck/depressione',
            'Überdruck/pressione',
            'Hochdruck/pressione alta',
        ],
        'zul_ausbrandsicher' => self::JA_NEIN,
        'zul_kondensat' => [
            'Feuchte- und Trockenbetrieb/funzionamento anche a umido',
            'Trockenbetrieb/funzionamento solo a secco',
        ],
        'erg_struktur' => [
            'positiv/positivo',
            'negativ/negativo',
        ],
        'erg_zuluft'    => self::PRUEFUNG,
        'erg_dichtheit' => self::PRUEFUNG,
        'erg_innenbeschau' => [
            'keine sichtbaren Mängel/assenza di difetti visivi',
            'sichtbare Mängel/presenza di difetti visivi',
            'nicht überprüft/non controllato',
        ],
        'erg_sicherheit_dach' => [
            'vorhanden/presente',
            'nicht vorhanden/assente',
            'nicht ausreichend/non sufficiente',
            'für die Reinigung nicht notwendig/non necessario per la pulizia',
        ],
    ];

    protected $fillable = [
        'gebaeude_id',
        'installateur_adresse_id',
        'user_id',
        'versendet_am',
        'versendet_an',
        'signiert_pfad',
        'signiert_dateiname',
        'signiert_typ',
        'signiert_am',
        ...self::FELDER,
    ];

    protected $casts = [
        'datum'             => 'date',
        'konf_kamin_datum'  => 'date',
        'konf_geraet_datum' => 'date',
        'versendet_am'      => 'datetime',
        'signiert_am'       => 'datetime',
    ];

    // ═══════════════════════════════════════════════════════════
    // 🔗 RELATIONSHIPS
    // ═══════════════════════════════════════════════════════════

    public function gebaeude(): BelongsTo
    {
        return $this->belongsTo(Gebaeude::class, 'gebaeude_id');
    }

    public function installateur(): BelongsTo
    {
        return $this->belongsTo(Adresse::class, 'installateur_adresse_id');
    }

    // ═══════════════════════════════════════════════════════════
    // 🧩 HELPER
    // ═══════════════════════════════════════════════════════════

    /** Ist das Ergebnis "geeignet"? */
    public function istGeeignet(): bool
    {
        return $this->ergebnis === self::OPTIONEN['ergebnis'][0];
    }

    /**
     * Bootstrap-Farbe für einen Auswahlwert (für Buttons/Badges)
     * success = gut, danger = schlecht, secondary = neutral
     */
    public static function wertFarbe(?string $wert): string
    {
        if (!$wert) {
            return 'secondary';
        }
        if (preg_match('/^(positiv|ja\/|keine sichtbaren|geeignet|vorhanden\/)/u', $wert)) {
            return 'success';
        }
        if (preg_match('/^(negativ|nein\/|sichtbare|nicht geeignet|nicht ausreichend)/u', $wert)) {
            return 'danger';
        }
        return 'secondary';
    }

    /** Standort-Daten (2.2) aus dem Gebäude */
    public static function standortAusGebaeude(Gebaeude $g): array
    {
        return [
            'st_name'      => $g->gebaeude_name ?: ($g->rechnungsempfaenger?->name ?? ''),
            'st_anschrift' => $g->adresse_kurz,
            'st_wohnort'   => trim(($g->plz ?? '') . ' ' . ($g->wohnort ?? '')),
        ];
    }

    /** Besitzer-Daten (2.3) aus dem Rechnungsempfänger */
    public static function besitzerAusGebaeude(Gebaeude $g): array
    {
        $a = $g->rechnungsempfaenger;

        return [
            'bes_name'      => $a?->name ?? '',
            'bes_anschrift' => $a ? trim(($a->strasse ?? '') . ' ' . ($a->hausnummer ?? '')) : '',
            'bes_wohnort'   => $a ? trim(($a->plz ?? '') . ' ' . ($a->wohnort ?? '')) : '',
        ];
    }

    // ═══════════════════════════════════════════════════════════
    // 📄 PDF (für Anzeige UND E-Mail-Anhang)
    // ═══════════════════════════════════════════════════════════

    /** DomPDF-Instanz */
    public function pdf()
    {
        $this->loadMissing('gebaeude');

        return Pdf::loadView('abnahme.pdf', ['p' => $this])
            ->setPaper('a4', 'portrait')
            ->setOption('defaultFont', 'DejaVu Sans')
            ->setOption('isRemoteEnabled', false);
    }

    /** Dateiname, z.B. abnahme_gam12_007-2026_a1.pdf */
    public function pdfDateiname(): string
    {
        $teile = array_filter([
            'Abnahme',
            $this->gebaeude?->codex,
            $this->pruefung_nr ? str_replace('/', '-', $this->pruefung_nr) : null,
            'A' . ($this->abgasanlage_nr ?: '1'),
        ]);

        return Str::slug(implode('_', $teile), '_') . '.pdf';
    }

    // ═══════════════════════════════════════════════════════════
    // ✍️ DIGITALE SIGNATUR (firma digitale)
    // ═══════════════════════════════════════════════════════════

    public function istSigniert(): bool
    {
        return !empty($this->signiert_pfad)
            && Storage::disk('local')->exists($this->signiert_pfad);
    }

    public function signiertInhalt(): ?string
    {
        return $this->istSigniert() ? Storage::disk('local')->get($this->signiert_pfad) : null;
    }

    public function signiertMime(): string
    {
        return $this->signiert_typ === 'cades' ? 'application/pkcs7-mime' : 'application/pdf';
    }

    /**
     * Prüft, ob eine Datei eine digitale Signatur enthält.
     * Gibt 'pades' (signiertes PDF), 'cades' (.p7m) oder null zurück.
     * Hinweis: prüft nur das Vorhandensein, NICHT die Gültigkeit des Zertifikats.
     */
    public static function erkenneSignatur(string $inhalt, string $dateiname): ?string
    {
        $endung = mb_strtolower(pathinfo($dateiname, PATHINFO_EXTENSION));

        // CAdES (.p7m): PKCS#7 SignedData, binär (DER) oder Base64
        if ($endung === 'p7m') {
            $oidSignedData = "\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x07\x02";
            if (str_contains($inhalt, $oidSignedData)) {
                return 'cades';
            }
            $dekodiert = base64_decode(preg_replace('/-----[^-]+-----|\s+/', '', $inhalt), true);
            if ($dekodiert !== false && str_contains($dekodiert, $oidSignedData)) {
                return 'cades';
            }
            return null;
        }

        // PAdES: PDF mit Signaturfeld
        if ($endung === 'pdf' && str_starts_with($inhalt, '%PDF')) {
            $hatByteRange = str_contains($inhalt, '/ByteRange');
            $hatSignatur  = preg_match('#/SubFilter\s*/(adbe\.pkcs7\.detached|ETSI\.CAdES\.detached|adbe\.pkcs7\.sha1)#', $inhalt)
                         || str_contains($inhalt, '/Type /Sig')
                         || str_contains($inhalt, '/Type/Sig');
            return ($hatByteRange && $hatSignatur) ? 'pades' : null;
        }

        return null;
    }

    /** Nächste Prüfnummer im Jahr, z.B. "007/2026" */
    public static function naechsteNummer(?int $jahr = null): string
    {
        $jahr = $jahr ?? now('Europe/Rome')->year;

        $anzahl = static::withTrashed()
            ->whereYear('created_at', $jahr)
            ->count();

        return str_pad((string) ($anzahl + 1), 3, '0', STR_PAD_LEFT) . '/' . $jahr;
    }
}
