<?php
// PFAD: config/homepage.php

return [
    // Gemeinsamer Schlüssel mit dem Formular auf resch.bz (termin-schluessel.php)
    'termin_schluessel' => env('TERMIN_SCHLUESSEL', ''),

    // Handy-Benachrichtigung über die App ntfy. Leer = keine Benachrichtigung.
    // Wer den Kanal kennt, kann mitlesen: geheim halten wie ein Passwort.
    'ntfy_kanal' => env('NTFY_KANAL', ''),
];
