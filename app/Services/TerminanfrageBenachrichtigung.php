<?php
// PFAD: app/Services/TerminanfrageBenachrichtigung.php

namespace App\Services;

use App\Models\Terminanfrage;
use Illuminate\Support\Facades\Http;

/**
 * Push-Nachricht aufs Handy über ntfy.sh, wenn eine Terminanfrage eingeht oder von Hand eingetragen wird.
 * Zeigt nur Name, Ort, Art und Termin. Nummer, Straße und Notiz stehen nur in uschiWeb.
 */
class TerminanfrageBenachrichtigung
{
    public function senden(Terminanfrage $anfrage): void
    {
        $link = $anfrage->quelle
            ? route('terminanfragen.index', ['anfrage' => $anfrage->id])   // von Hand eingetragen: direkt zum Eintrag
            : route('terminanfragen.index');

        $this->abschicken(fn (string $kanal) => self::nachricht($anfrage, $kanal, $link), $anfrage->id);
    }

    /** Ein Termin für mehrere Gebäude: eine Nachricht für alle */
    public function sendenMehrere(array $anfragen): void
    {
        if (count($anfragen) < 2) {
            foreach ($anfragen as $anfrage) {
                $this->senden($anfrage);
            }
            return;
        }

        $link = route('terminanfragen.index', ['status' => 'termine']);
        $this->abschicken(fn (string $kanal) => [
            'title' => count($anfragen) . ' neue Termine',
        ] + self::nachricht($anfragen[0], $kanal, $link), $anfragen[0]->id);
    }

    private function abschicken(callable $nachricht, int $id): void
    {
        $kanal = (string) config('homepage.ntfy_kanal');
        if ($kanal === '') {
            return;
        }

        try {
            Http::timeout(5)->connectTimeout(3)->post('https://ntfy.sh/', $nachricht($kanal))->throw();
        } catch (\Throwable $e) {
            // Die Anfrage ist gespeichert, eine fehlende Push-Nachricht darf nichts blockieren.
            // Nur der Fehlertyp ins Log, damit der geheime Kanal nicht darin landet.
            logger()->warning('Terminanfrage: Handy-Benachrichtigung nicht gesendet', [
                'anfrage' => $id,
                'fehler'  => $e::class . ' ' . $e->getCode(),
            ]);
        }
    }

    public static function nachricht(Terminanfrage $anfrage, string $kanal, string $link): array
    {
        $text = ($anfrage->quelle === 'telefon' ? 'Anruf: ' : '') . $anfrage->art_text
            . ($anfrage->termin_text ? ", {$anfrage->termin_text}" : '');

        return [
            'topic'    => $kanal,
            // Nur die Nummer bekannt: Sie bleibt in uschiWeb
            'title'    => implode(', ', array_filter([$anfrage->name ?: 'Ohne Namen', $anfrage->ort])),
            'message'  => ($anfrage->dringend ? 'DRINGEND: ' : '') . $text,
            'priority' => $anfrage->dringend ? 5 : 4,
            'tags'     => $anfrage->dringend ? ['rotating_light'] : [],
            'click'    => $link,
        ];
    }
}
