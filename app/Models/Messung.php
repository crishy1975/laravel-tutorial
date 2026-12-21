<?php
// app/Models/Messung.php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Carbon\Carbon;
use App\Services\GrenzwertService;

class Messung extends Model
{
    protected $table = 'messungen';

    protected $fillable = [
        'cIM_CODICE',
        'cIM_NAME',
        'cMIS_TIPO',
        'cMIS_STADIO',
        'cMIS_DATA',
        'cMIS_DATA2',
        'cMIS_ORA',
        'strEsito',
        'cMIS_COMBUSTIBILE',
        'cMIS_COMBUSTIBILE_N',
        'cMIS_COMBUSTIBILE_P',
        'cMIS_T_GAS_COMB',
        'cMIS_T_ARIA_COMB',
        'cMIS_T_LIQ_CONV',
        'cMIS_OSSIGENO',
        'cMIS_ANIDRIDE_CARBONICA',
        'cMIS_MONOSSSIDO',
        'cMIS_BIOSSIDO_AZOTO',
        'cMIS_PERD_FUMI',
        'cMIS_IND_OPACITA',
        'cMIS_TRACCE_OLEO',
        'boilerYear',
        'boilerPower',
        'cMIS_CONSUMO',
        'codeInImpianti',
    ];

    /**
     * Felder, deren Änderung KEINEN erneuten Amt-Export auslöst.
     */
    public const EXPORT_IRRELEVANTE_FELDER = [
        'exported_at',
        'exported_to_email',
        'exported_kontrolleur_id',
        'codeInImpianti',
        'created_at',
        'updated_at',
    ];

    /**
     * Wird beim Speichern gesetzt, wenn eine bereits exportierte Messung
     * geändert wurde und daher erneut ans Amt muss. (Kein DB-Feld.)
     */
    public bool $exportZurueckgesetzt = false;

    /**
     * Wird beim Speichern gesetzt, wenn Stadio 0/leer auf 1 korrigiert wurde. (Kein DB-Feld.)
     */
    public bool $stadioKorrigiert = false;

    protected static function booted(): void
    {
        static::saving(function (Messung $m) {
            // 0) Datum immer vollständig: cMIS_DATA = ddmmyyyy, cMIS_DATA2 = dd.mm.yyyy
            //    (z.B. "12.02.26" oder "12.2.2026" → "12022026" / "12.02.2026")
            $datum = self::normalisiereDatum($m->cMIS_DATA2, $m->cMIS_DATA);
            if ($datum) {
                [$dmy, $formatiert] = $datum;
                if ($m->cMIS_DATA !== $dmy) {
                    $m->cMIS_DATA = $dmy;
                }
                if ($m->cMIS_DATA2 !== $formatiert) {
                    $m->cMIS_DATA2 = $formatiert;
                }
            }

            // 0b) Brennstoff nie leer: aus ID, Nummer oder Text ermitteln
            //     und Nummer + Text immer passend zur ID setzen.
            $fuel = self::ermittleBrennstoffId($m->cMIS_COMBUSTIBILE, $m->cMIS_COMBUSTIBILE_N, $m->cMIS_COMBUSTIBILE_P);
            if ($fuel) {
                if ((string) $m->cMIS_COMBUSTIBILE !== $fuel) {
                    $m->cMIS_COMBUSTIBILE = $fuel;
                }
                if ((string) $m->cMIS_COMBUSTIBILE_N !== (string) self::BRENNSTOFFE[$fuel]['nr']) {
                    $m->cMIS_COMBUSTIBILE_N = self::BRENNSTOFFE[$fuel]['nr'];
                }
                if ((string) $m->cMIS_COMBUSTIBILE_P !== self::BRENNSTOFFE[$fuel]['text']) {
                    $m->cMIS_COMBUSTIBILE_P = self::BRENNSTOFFE[$fuel]['text'];
                }
            }

            // 0c) Ölderivate: leer → nein ('1'); bei Gas/Flüssiggas/Pellets/Holz immer nein.
            //     (DB: '0' = ja, '1' = nein)
            $oel = trim((string) $m->cMIS_TRACCE_OLEO);
            if ($oel !== '0' && $oel !== '1') {
                $m->cMIS_TRACCE_OLEO = '1';
            } elseif ($oel === '0' && $fuel && !in_array($fuel, self::OEL_BRENNSTOFFE, true)) {
                $m->cMIS_TRACCE_OLEO = '1';
            }

            // 1) Stadio 0 gibt es nicht – das Land liest solche Messungen nicht.
            [$stadio, $korrigiert] = self::normalisiereStadio($m->cMIS_STADIO);
            if ($korrigiert) {
                $m->cMIS_STADIO = $stadio;
                $m->stadioKorrigiert = true;
            }

            // 2) Bereits exportierte Messung geändert → muss erneut ans Amt.
            if ($m->exists && !empty($m->getOriginal('exported_at')) && $m->hatExportRelevanteAenderung()) {
                $m->exported_at = null;
                $m->exported_to_email = null;
                $m->exported_kontrolleur_id = null;
                $m->exportZurueckgesetzt = true;
            }
        });
    }

    /**
     * Datum in beide DB-Formate bringen.
     * Akzeptiert cMIS_DATA2 als "d.m.yy", "d.m.yyyy" (auch / oder -) oder "yyyy-mm-dd",
     * ersatzweise cMIS_DATA als "ddmmyyyy" oder "ddmmyy".
     * Zweistelliges Jahr → 20yy.
     *
     * @return array{0: string, 1: string}|null  [ddmmyyyy, dd.mm.yyyy] oder null wenn nicht lesbar
     */
    public static function normalisiereDatum($data2, $data = null): ?array
    {
        $kandidaten = [];

        $s = trim((string) $data2);
        if (preg_match('/^(\d{1,2})[.\/-](\d{1,2})[.\/-](\d{2}|\d{4})$/', $s, $m)) {
            $kandidaten[] = [(int) $m[1], (int) $m[2], $m[3]];
        } elseif (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m)) {
            $kandidaten[] = [(int) $m[3], (int) $m[2], $m[1]];
        }

        $d = preg_replace('/\D/', '', (string) $data);
        if (strlen($d) === 8) {
            $kandidaten[] = [(int) substr($d, 0, 2), (int) substr($d, 2, 2), substr($d, 4, 4)];
        } elseif (strlen($d) === 6) {
            $kandidaten[] = [(int) substr($d, 0, 2), (int) substr($d, 2, 2), substr($d, 4, 2)];
        }

        foreach ($kandidaten as [$tag, $monat, $jahr]) {
            $jahr = strlen($jahr) === 2 ? 2000 + (int) $jahr : (int) $jahr;
            if ($jahr >= 2000 && $jahr <= 2099 && checkdate($monat, $tag, $jahr)) {
                return [
                    sprintf('%02d%02d%04d', $tag, $monat, $jahr),
                    sprintf('%02d.%02d.%04d', $tag, $monat, $jahr),
                ];
            }
        }
        return null;
    }

    /**
     * Stadio auf gültigen Wert (>= 1) bringen.
     *
     * @return array{0: string, 1: bool} [Wert, wurde korrigiert]
     */
    public static function normalisiereStadio($wert): array
    {
        $s = trim((string) $wert);
        if ($s === '' || !ctype_digit($s) || (int) $s < 1) {
            return ['1', true];
        }
        return [(string) (int) $s, false];
    }

    /**
     * Gibt es für Kodex + Datum + Typ bereits eine ANDERE Messung mit Stadio 1?
     * (Amt-Schlüssel = Kodex + Datum + Stadio + Typ → wäre doppelt.)
     */
    public static function hatStadio1Konflikt(?string $kodex, ?string $datumDmy, ?string $tipo, ?int $ausserId = null): bool
    {
        return self::query()
            ->when($ausserId, fn($q) => $q->where('id', '!=', $ausserId))
            ->where('cIM_CODICE', $kodex)
            ->where('cMIS_DATA', $datumDmy)
            ->where('cMIS_TIPO', $tipo)
            ->where('cMIS_STADIO', '1')
            ->exists();
    }

    /**
     * Gibt es eine inhaltliche Änderung gegenüber dem DB-Stand?
     * Reine Formatunterschiede ("8.3" vs "008.3", "60" vs "060") zählen nicht.
     */
    public function hatExportRelevanteAenderung(): bool
    {
        foreach ($this->getDirty() as $feld => $neu) {
            if (in_array($feld, self::EXPORT_IRRELEVANTE_FELDER, true)) {
                continue;
            }

            $alt = trim((string) $this->getOriginal($feld));
            $neu = trim((string) $neu);

            if ($alt === $neu) {
                continue;
            }

            $altNum = str_replace(',', '.', $alt);
            $neuNum = str_replace(',', '.', $neu);
            if (is_numeric($altNum) && is_numeric($neuNum) && (float) $altNum === (float) $neuNum) {
                continue;
            }

            return true;
        }
        return false;
    }

    /**
     * Ist die Messung aktuell als ans Amt exportiert markiert?
     */
    public function getIstExportiertAttribute(): bool
    {
        return !empty($this->exported_at);
    }

    /**
     * Standard-Hinweistext nach dem Speichern (leer, wenn nichts zu melden).
     */
    public function speicherHinweis(): string
    {
        $hinweise = [];
        // Stadio 0 → 1 nur melden, wenn es dadurch eine Doppelung gibt
        if ($this->stadioKorrigiert
            && self::hatStadio1Konflikt($this->cIM_CODICE, $this->cMIS_DATA, $this->cMIS_TIPO, $this->id)) {
            $hinweise[] = 'ACHTUNG: Stadio 0 wurde auf 1 gesetzt, am selben Tag gibt es aber bereits eine Messung mit Stadio 1 – bitte prüfen!';
        }
        if ($this->exportZurueckgesetzt) {
            $hinweise[] = 'Die Messung war bereits ans Amt exportiert und wird beim nächsten Export erneut übermittelt.';
        }
        return implode(' ', $hinweise);
    }

    /**
     * Brennstoffe, bei denen Ölderivate überhaupt vorkommen können.
     * Bei allen anderen (Gas, Flüssiggas, Pellets, Holz) ist Ölderivate immer "nein".
     */
    public const OEL_BRENNSTOFFE = ['FUEL_LIGHT_OIL', 'FUEL_HEAVY_OIL'];

    /**
     * Brennstoff-ID sicher ermitteln – aus der ID selbst, sonst aus dem Text,
     * sonst aus der Nummer. Liefert null, wenn nichts davon passt.
     * (Alte Importe haben z.B. ID = NULL, aber Nr. 3 / "Erdgas/metano".)
     */
    public static function ermittleBrennstoffId($id, $nr = null, $text = null): ?string
    {
        $id = strtoupper(trim((string) $id));
        if (isset(self::BRENNSTOFFE[$id])) {
            return $id;
        }

        $t = mb_strtolower(trim((string) $text));
        if ($t !== '') {
            if (str_contains($t, 'holz') || str_contains($t, 'legna')) return 'FUEL_WOOD';
            if (str_contains($t, 'pellet'))                              return 'FUEL_PELLETS';
            if (str_contains($t, 'erdgas') || str_contains($t, 'metan')) return 'FUEL_NAT_GAS';
            if (str_contains($t, 'flüssig') || str_contains($t, 'liquido') || str_contains($t, 'gpl') || str_contains($t, 'propan')) return 'FUEL_PROPANE';
            if (str_contains($t, 'heiz') || str_contains($t, 'gasolio'))  return 'FUEL_LIGHT_OIL';
        }

        return match ((int) $nr) {
            1 => 'FUEL_LIGHT_OIL',
            3 => 'FUEL_NAT_GAS',
            6 => 'FUEL_PROPANE',
            4, 7 => 'FUEL_PELLETS',   // 4 = alte Pellets-Nummer aus den Formularen
            5 => 'FUEL_WOOD',         // 5 = alte Holz-Nummer aus den Formularen
            default => null,
        };
    }

    /**
     * Amt-Code (1 Ziffer) dieser Messung; 0 = unbekannt (darf nicht exportiert werden).
     */
    public function getBrennstoffAmtCodeAttribute(): int
    {
        $fuel = self::ermittleBrennstoffId($this->cMIS_COMBUSTIBILE, $this->cMIS_COMBUSTIBILE_N, $this->cMIS_COMBUSTIBILE_P);
        return $fuel ? (int) self::BRENNSTOFFE[$fuel]['nr'] : 0;
    }

    /**
     * Brennstoff-Mapping (einzige Quelle für Nummer + Text)
     */
    public const BRENNSTOFFE = [
        'FUEL_LIGHT_OIL' => ['nr' => 1, 'text' => 'Heizöl/gasolio'],
        'FUEL_HEAVY_OIL' => ['nr' => 1, 'text' => 'Heizöl/gasolio'],
        'FUEL_NAT_GAS'   => ['nr' => 3, 'text' => 'Erdgas/metano'],
        'FUEL_PROPANE'   => ['nr' => 6, 'text' => 'Flüssiggas/gas liquido'],
        'FUEL_BUTANE'    => ['nr' => 6, 'text' => 'Flüssiggas/gas liquido'],
        'FUEL_PELLETS'   => ['nr' => 7, 'text' => 'Pellet'],
        'FUEL_WOOD'      => ['nr' => 7, 'text' => 'Holz/legna'],
    ];

    /**
     * Beziehung: Messung gehört zu einer Anlage
     */
    public function impianto(): BelongsTo
    {
        return $this->belongsTo(Impianto::class, 'cIM_CODICE', 'Feld_a');
    }

    /**
     * Datum als Carbon-Objekt
     */
    public function getDatumAttribute(): ?Carbon
    {
        $datum = self::normalisiereDatum($this->cMIS_DATA2, $this->cMIS_DATA);
        if (!$datum) {
            return null;
        }
        return Carbon::createFromFormat('!dmY', $datum[0]);
    }

    /**
     * Datum formatiert
     */
    public function getDatumFormatiertAttribute(): string
    {
        return $this->cMIS_DATA2 ?? '';
    }

    /**
     * Ergebnis als Boolean
     */
    public function getIstPositivAttribute(): bool
    {
        return $this->strEsito === '1';
    }

    /**
     * Ergebnis als Text
     */
    public function getErgebnisTextAttribute(): string
    {
        return $this->istPositiv ? 'positiv' : 'negativ';
    }

    /**
     * Accessors für Messwerte (als Float)
     */
    public function getO2Attribute(): ?float
    {
        return $this->cMIS_OSSIGENO ? (float) $this->cMIS_OSSIGENO : null;
    }

    public function getCo2Attribute(): ?float
    {
        return $this->cMIS_ANIDRIDE_CARBONICA ? (float) $this->cMIS_ANIDRIDE_CARBONICA : null;
    }

    public function getCoAttribute(): ?int
    {
        return $this->cMIS_MONOSSSIDO ? (int) $this->cMIS_MONOSSSIDO : null;
    }

    public function getNoxAttribute(): ?int
    {
        return $this->cMIS_BIOSSIDO_AZOTO ? (int) $this->cMIS_BIOSSIDO_AZOTO : null;
    }

    public function getAbgastemperaturAttribute(): ?int
    {
        return $this->cMIS_T_GAS_COMB ? (int) $this->cMIS_T_GAS_COMB : null;
    }

    public function getLufttemperaturAttribute(): ?int
    {
        return $this->cMIS_T_ARIA_COMB ? (int) $this->cMIS_T_ARIA_COMB : null;
    }

    public function getAbgasverlustAttribute(): ?float
    {
        return $this->cMIS_PERD_FUMI ? (float) $this->cMIS_PERD_FUMI : null;
    }

    public function getWirkungsgradAttribute(): ?float
    {
        if ($this->abgasverlust === null) {
            return null;
        }
        return 100 - $this->abgasverlust;
    }

    /**
     * Scope: Messungen eines bestimmten Jahres
     */
    public function scopeImJahr($query, int $jahr)
    {
        return $query->whereRaw("YEAR(STR_TO_DATE(cMIS_DATA, '%d%m%Y')) = ?", [$jahr]);
    }

    /**
     * Scope: Messungen des aktuellen Jahres
     */
    public function scopeHeuer($query)
    {
        return $query->imJahr(date('Y'));
    }

    /**
     * Scope: Positive Messungen
     */
    public function scopePositiv($query)
    {
        return $query->where('strEsito', '1');
    }

    /**
     * Scope: Negative Messungen
     */
    public function scopeNegativ($query)
    {
        return $query->where('strEsito', '0');
    }

    /**
     * Setze Brennstoff basierend auf FuelId
     */
    public function setBrennstoffFromFuelId(string $fuelId): void
    {
        $mapping = self::BRENNSTOFFE[$fuelId] ?? ['nr' => 0, 'text' => 'Unbekannt'];
        
        $this->cMIS_COMBUSTIBILE = $fuelId;
        $this->cMIS_COMBUSTIBILE_N = $mapping['nr'];
        $this->cMIS_COMBUSTIBILE_P = $mapping['text'];
    }

    /**
     * Formatiere Wert für DB (wie im Original-PHP)
     */
    public static function formatForDb(string $field, $value): string
    {
        return match ($field) {
            'cIM_CODICE' => sprintf('%06d', (int) $value),
            'cMIS_TIPO' => sprintf('%03d', (int) $value),
            'cMIS_STADIO' => sprintf('%01d', (int) $value),
            'cMIS_T_GAS_COMB' => sprintf('%03d', (int) $value),
            'cMIS_T_ARIA_COMB' => sprintf('%02d', (int) $value),
            'cMIS_T_LIQ_CONV' => sprintf('%03d', (int) $value),
            'cMIS_OSSIGENO', 'cMIS_ANIDRIDE_CARBONICA', 'cMIS_PERD_FUMI' => sprintf('%04.1f', (float) $value),
            'cMIS_MONOSSSIDO', 'cMIS_BIOSSIDO_AZOTO' => sprintf('%04d', (int) $value),
            'cMIS_IND_OPACITA', 'cMIS_TRACCE_OLEO', 'strEsito' => sprintf('%01d', (int) $value),
            'boilerYear' => sprintf('%04d', (int) $value),
            'boilerPower' => sprintf('%04d', (int) $value),
            'cMIS_CONSUMO' => sprintf('%08d', (int) $value),
            default => (string) $value,
        };
    }

    /**
     * Berechnet das Ergebnis (positiv/negativ) basierend auf Grenzwerten
     */
    public function berechneErgebnis(): int
    {
        $baujahr = (int) ($this->boilerYear ?: 2000);
        $leistung = (int) ($this->boilerPower ?: 0);
        $russWert = (int) ($this->cMIS_IND_OPACITA ?: 0);
        // Achtung: In DB ist 0=ja, 1=nein (invertiert!)
        $oelspuren = $this->cMIS_TRACCE_OLEO === '0';

        return GrenzwertService::check(
            $this->cMIS_COMBUSTIBILE ?? 'FUEL_NAT_GAS',
            $baujahr,
            $leistung,
            $this->co ?? 0,
            $this->nox ?? 0,
            $russWert,
            $oelspuren
        );
    }

    /**
     * Setzt das Ergebnis automatisch basierend auf Grenzwerten
     */
    public function setzeErgebnisAutomatisch(): self
    {
        $this->strEsito = (string) $this->berechneErgebnis();
        return $this;
    }

    /**
     * Prüft ob Anlage in impianti existiert und setzt codeInImpianti
     */
    public function pruefeAnlageExistiert(): self
    {
        $count = Impianto::where('Feld_a', $this->cIM_CODICE)->count();
        $this->codeInImpianti = $count;
        return $this;
    }

    /**
     * Gibt detaillierte Grenzwert-Info zurück
     */
    public function getGrenzwertDetails(): array
    {
        $service = new GrenzwertService();
        
        $baujahr = (int) ($this->boilerYear ?: 2000);
        $leistung = (int) ($this->boilerPower ?: 0);
        $russWert = (int) ($this->cMIS_IND_OPACITA ?: 0);
        $oelspuren = $this->cMIS_TRACCE_OLEO === '0';

        $service->pruefeGrenzwerte(
            $this->cMIS_COMBUSTIBILE ?? 'FUEL_NAT_GAS',
            $baujahr,
            $leistung,
            $this->co ?? 0,
            $this->nox ?? 0,
            $russWert,
            $oelspuren
        );

        return $service->getResult();
    }

    /**
     * Hat die Anlage eine gültige Verknüpfung?
     */
    public function getHatAnlageAttribute(): bool
    {
        return $this->codeInImpianti > 0;
    }
}
