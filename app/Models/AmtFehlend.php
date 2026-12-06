<?php
// app/Models/AmtFehlend.php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Ein Eintrag aus der Amt-Liste "fehlende Messungen".
 */
class AmtFehlend extends Model
{
    protected $table = 'amt_fehlende';

    protected $fillable = [
        'jahr',
        'anlagencode',
        'bezugssubjekt',
        'adresse',
        'hersteller',
        'brennstoff',
        'baujahr',
        'leistung',
        'letzte_messung_amt',
        'listen_stand',
        'datei',
    ];

    protected $casts = [
        'jahr'               => 'integer',
        'letzte_messung_amt' => 'date',
        'listen_stand'       => 'date',
    ];

    /**
     * Anlagencode vergleichbar machen: Leerzeichen und führende Nullen weg.
     * "033263" → "33263", " 164175 " → "164175"
     */
    public static function normalisiereCode($code): string
    {
        $c = trim((string) $code);
        if ($c === '') {
            return '';
        }
        $n = ltrim($c, '0');
        return $n === '' ? '0' : $n;
    }

    /**
     * SQL-Ausdruck für den normalisierten Kodex einer Spalte (für whereIn).
     */
    public static function sqlNormalisiert(string $spalte): string
    {
        return "TRIM(LEADING '0' FROM TRIM({$spalte}))";
    }

    /**
     * Alle Einträge eines Jahres, Key = normalisierter Anlagencode.
     */
    public static function mapFuerJahr(int $jahr): Collection
    {
        return self::where('jahr', $jahr)->get()->keyBy('anlagencode');
    }

    /**
     * Infos zur aktuell geladenen Liste eines Jahres (oder null).
     */
    public static function listenInfo(int $jahr): ?array
    {
        $erster = self::where('jahr', $jahr)->orderBy('id')->first();
        if (!$erster) {
            return null;
        }
        return [
            'anzahl'      => self::where('jahr', $jahr)->count(),
            'stand'       => $erster->listen_stand,
            'datei'       => $erster->datei,
            'importiert'  => $erster->created_at,
        ];
    }

    /**
     * Hinweis für die Anlagenliste.
     *
     * @param  self|null    $eintrag            Eintrag aus der Amt-Liste (null = nicht auf der Liste)
     * @param  Messung|null $letzteMessung      letzte eigene Messung im Jahr
     * @param  Messung|null $letzteExportierte  zuletzt exportierte eigene Messung im Jahr
     * @return array|null   ['typ','kurz','text','klasse','icon']
     */
    public static function hinweis(?self $eintrag, $letzteMessung, $letzteExportierte): ?array
    {
        if (!$eintrag) {
            return null;
        }

        $amtLetzte = $eintrag->letzte_messung_amt ? $eintrag->letzte_messung_amt->format('d.m.Y') : '—';
        $stand     = $eintrag->listen_stand;
        $standText = $stand ? $stand->format('d.m.Y') : '—';
        $basis     = "Laut Amt-Liste (Stand {$standText}) fehlt die Messung {$eintrag->jahr}. Letzte Messung beim Amt: {$amtLetzte}.";

        // 1) Bei uns keine Messung im Jahr → messen
        if (!$letzteMessung) {
            return [
                'typ'    => 'messen',
                'kurz'   => 'messen',
                'text'   => $basis . ' Bei uns ist noch keine Messung erfasst.',
                'klasse' => 'bg-danger',
                'icon'   => 'bi-exclamation-octagon',
            ];
        }

        // 2) Gemessen, aber nichts exportiert → exportieren
        if (!$letzteExportierte) {
            return [
                'typ'    => 'export',
                'kurz'   => 'exportieren',
                'text'   => $basis . " Gemessen am {$letzteMessung->cMIS_DATA2}, aber noch nicht ans Amt exportiert.",
                'klasse' => 'bg-warning text-dark',
                'icon'   => 'bi-envelope-exclamation',
            ];
        }

        $exportiertAm = Carbon::parse($letzteExportierte->exported_at);

        // 3) Nach Erstellung der Liste exportiert → nachgereicht
        if (!$stand || $exportiertAm->copy()->startOfDay()->gt($stand)) {
            return [
                'typ'    => 'nachgereicht',
                'kurz'   => 'nachgereicht',
                'text'   => $basis . ' Am ' . $exportiertAm->format('d.m.Y') . ' exportiert (nach Erstellung der Liste) – sollte erledigt sein.',
                'klasse' => 'bg-info text-dark',
                'icon'   => 'bi-envelope-check',
            ];
        }

        // 4) Vor Erstellung der Liste exportiert, trotzdem fehlend → prüfen
        return [
            'typ'    => 'pruefen',
            'kurz'   => 'prüfen',
            'text'   => $basis . ' Bereits am ' . $exportiertAm->format('d.m.Y') . ' exportiert, vom Amt aber nicht übernommen – bitte prüfen (z. B. Stadio, Kodex, Fehler beim Einlesen).',
            'klasse' => 'bg-dark',
            'icon'   => 'bi-question-octagon',
        ];
    }
}
