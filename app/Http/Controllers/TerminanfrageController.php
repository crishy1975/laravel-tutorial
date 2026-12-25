<?php
// PFAD: app/Http/Controllers/TerminanfrageController.php

namespace App\Http\Controllers;

use App\Models\Terminanfrage;
use App\Services\TerminanfrageBenachrichtigung;
use App\Services\TerminanfrageSuche;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class TerminanfrageController extends Controller
{
    /** Nimmt Anfragen vom Formular auf resch.bz entgegen (ohne Login, mit Schlüssel). */
    public function empfang(Request $request)
    {
        $schluessel = (string) config('homepage.termin_schluessel');

        if ($schluessel === '' || ! hash_equals($schluessel, (string) $request->header('X-Termin-Schluessel'))) {
            abort(403);
        }

        $daten = $request->validate([
            'art'                   => 'required|in:reinigung,pellet,anderes',
            'name'                  => 'required|string|max:100',
            'telefon'               => 'required|string|max:40',
            'strasse'               => 'required|string|max:120',
            'ort'                   => 'required|string|max:80',
            'email'                 => 'nullable|string|max:150',
            'rueckruf'              => 'required|in:egal,vormittag,nachmittag',
            'modell'                => 'nullable|string|max:100',
            'seriennummer'          => 'nullable|string|max:60',
            'typenschild_unbekannt' => 'required|boolean',
            'nachricht'             => 'nullable|string|max:3000',
            'dringend'              => 'required|boolean',
            'sprache'               => 'required|in:de,it',
            'foto'                  => 'nullable|file|mimetypes:image/jpeg,image/png,image/webp|max:8192',
        ]);

        // Leere Felder als NULL speichern
        $daten = array_map(fn ($wert) => $wert === '' ? null : $wert, $daten);

        unset($daten['foto']);
        if ($request->hasFile('foto')) {
            $pfad = $request->file('foto')->store('terminanfragen', 'local');
            abort_if($pfad === false, 500, 'Foto konnte nicht gespeichert werden.');
            $daten['foto'] = $pfad;
        }

        $anfrage = Terminanfrage::create($daten);

        // Handy-Nachricht erst nach der Antwort senden, damit der Kunde nicht wartet
        app()->terminating(fn () => app(TerminanfrageBenachrichtigung::class)->senden($anfrage));

        return response()->json(['id' => $anfrage->id], 201);
    }

    /** Formular "Gebäude anlegen" öffnen, mit den Daten des Kunden vorausgefüllt. */
    public function gebaeudeNeu(Terminanfrage $anfrage)
    {
        return redirect()->route('gebaeude.create')->withInput(TerminanfrageSuche::gebaeudeDaten(
            $anfrage->only(['name', 'telefon', 'email', 'strasse', 'ort'])
        ));
    }

    /** Foto vom Typenschild anzeigen (nur Admin, siehe Route). */
    public function foto(Terminanfrage $anfrage)
    {
        abort_unless($anfrage->foto_pfad && Storage::disk('local')->exists($anfrage->foto_pfad), 404);

        return Storage::disk('local')->response($anfrage->foto_pfad, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, no-store',
        ]);
    }
}
