<?php
// PFAD: app/Services/TerminanfrageBenachrichtigung.php

namespace App\Services;

use App\Models\Terminanfrage;
use Illuminate\Support\Facades\Http;

/**
 * Push-Nachricht aufs Handy über ntfy.sh, wenn eine Terminanfrage eingeht.
 * Enthält bewusst keine Namen, Nummern oder Adressen: Die stehen nur in uschiWeb.
 */
class TerminanfrageBenachrichtigung
{
    public function senden(Terminanfrage $anfrage): void
    {
        $kanal = (string) config('homepage.ntfy_kanal');
        if ($kanal === '') {
            return;
        }

        try {
            Http::timeout(5)->connectTimeout(3)
                ->post('https://ntfy.sh/', self::nachricht($anfrage, $kanal, route('terminanfragen.index')))
                ->throw();
        } catch (\Throwable $e) {
            // Die Anfrage ist gespeichert, eine fehlende Push-Nachricht darf nichts blockieren.
            // Nur der Fehlertyp ins Log, damit der geheime Kanal nicht darin landet.
            logger()->warning('Terminanfrage: Handy-Benachrichtigung nicht gesendet', [
                'anfrage' => $anfrage->id,
                'fehler'  => $e::class . ' ' . $e->getCode(),
            ]);
        }
    }

    public static function nachricht(Terminanfrage $anfrage, string $kanal, string $link): array
    {
        return [
            'topic'    => $kanal,
            'title'    => $anfrage->dringend ? 'DRINGENDE Terminanfrage' : 'Neue Terminanfrage',
            'message'  => $anfrage->art_text . ' - ' . $anfrage->ort,
            'priority' => $anfrage->dringend ? 5 : 4,
            'tags'     => [$anfrage->dringend ? 'rotating_light' : 'telephone_receiver'],
            'click'    => $link,
        ];
    }
}
