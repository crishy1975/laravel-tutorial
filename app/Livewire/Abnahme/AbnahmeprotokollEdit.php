<?php
// Pfad: app/Livewire/Abnahme/AbnahmeprotokollEdit.php

namespace App\Livewire\Abnahme;

use App\Models\Abnahmeprotokoll;
use App\Models\Adresse;
use App\Models\Gebaeude;
use Illuminate\Support\Facades\Log;
use Livewire\Component;

class AbnahmeprotokollEdit extends Component
{
    public ?int $protokollId = null;
    public int $gebaeudeId;

    /** Formulardaten (Feldname => Wert) */
    public array $f = [];

    /** Installationsfirma */
    public ?int $installateurId = null;
    public string $sucheInst = '';

    public ?string $meldung = null;
    public ?string $fehler = null;

    // ═══════════════════════════════════════════════════════════
    // 🚀 MOUNT
    // ═══════════════════════════════════════════════════════════

    public function mount(?int $id = null): void
    {
        if ($id) {
            $p = Abnahmeprotokoll::findOrFail($id);
            $this->protokollId     = $p->id;
            $this->gebaeudeId      = $p->gebaeude_id;
            $this->installateurId  = $p->installateur_adresse_id;

            foreach (Abnahmeprotokoll::FELDER as $feld) {
                $wert = $p->{$feld};
                if (in_array($feld, Abnahmeprotokoll::DATUMSFELDER, true)) {
                    $wert = $wert?->format('Y-m-d');
                }
                $this->f[$feld] = $wert ?? '';
            }
            return;
        }

        // Neues Protokoll → Gebäude aus ?gebaeude=ID
        $gebaeude = Gebaeude::with('rechnungsempfaenger')->findOrFail((int) request()->query('gebaeude'));
        $this->gebaeudeId = $gebaeude->id;

        $this->f = array_fill_keys(Abnahmeprotokoll::FELDER, '');
        $this->f = array_merge(
            $this->f,
            [
                'pruefung_nr'     => Abnahmeprotokoll::naechsteNummer(),
                'datum'           => now('Europe/Rome')->format('Y-m-d'),
                'abgasanlage_nr'  => '1',
                'abgasanlage_von' => '1',
                'geraet_anzahl'   => '1',
            ],
            Abnahmeprotokoll::KAMINKEHRER,
            Abnahmeprotokoll::standortAusGebaeude($gebaeude),
            Abnahmeprotokoll::besitzerAusGebaeude($gebaeude),
        );
    }

    // ═══════════════════════════════════════════════════════════
    // 🔄 DATEN NEU LADEN
    // ═══════════════════════════════════════════════════════════

    public function standortNeuLaden(): void
    {
        $g = Gebaeude::findOrFail($this->gebaeudeId);
        $this->f = array_merge($this->f, Abnahmeprotokoll::standortAusGebaeude($g));
    }

    public function besitzerNeuLaden(): void
    {
        $g = Gebaeude::with('rechnungsempfaenger')->findOrFail($this->gebaeudeId);
        $this->f = array_merge($this->f, Abnahmeprotokoll::besitzerAusGebaeude($g));
    }

    public function kaminkehrerNeuLaden(): void
    {
        $this->f = array_merge($this->f, Abnahmeprotokoll::KAMINKEHRER);
    }

    // ═══════════════════════════════════════════════════════════
    // 🔧 INSTALLATIONSFIRMA (aus adressen)
    // ═══════════════════════════════════════════════════════════

    public function waehleInstallateur(int $id): void
    {
        $a = Adresse::find($id);
        if (!$a) {
            return;
        }

        $this->installateurId = $a->id;
        $this->f['inst_name'] = $a->name;

        // "ausgestellt von" vorbelegen, falls noch leer
        if (trim((string) ($this->f['konf_kamin_von'] ?? '')) === '') {
            $this->f['konf_kamin_von'] = $a->name;
        }

        $this->sucheInst = '';
    }

    public function installateurEntfernen(): void
    {
        $this->installateurId = null;
        $this->f['inst_name'] = '';
    }

    // ═══════════════════════════════════════════════════════════
    // 💾 SPEICHERN
    // ═══════════════════════════════════════════════════════════

    public function speichern(): void
    {
        $this->meldung = null;
        $this->fehler  = null;

        $this->validate([
            'f.datum'             => 'nullable|date',
            'f.konf_kamin_datum'  => 'nullable|date',
            'f.konf_geraet_datum' => 'nullable|date',
        ], [], [
            'f.datum'             => 'Datum',
            'f.konf_kamin_datum'  => 'Datum Konformität Kamin',
            'f.konf_geraet_datum' => 'Datum Konformität Feuerstätte',
        ]);

        // Leere Strings → NULL (MySQL Strict Mode)
        $daten = [];
        foreach (Abnahmeprotokoll::FELDER as $feld) {
            $wert = $this->f[$feld] ?? null;
            if (is_string($wert)) {
                $wert = trim($wert);
            }
            $daten[$feld] = ($wert === '' ? null : $wert);
        }
        $daten['gebaeude_id']             = $this->gebaeudeId;
        $daten['installateur_adresse_id'] = $this->installateurId;

        try {
            if ($this->protokollId) {
                Abnahmeprotokoll::findOrFail($this->protokollId)->update($daten);
                $this->meldung = 'Gespeichert.';
                Log::info('Abnahmeprotokoll aktualisiert', ['id' => $this->protokollId]);
                return;
            }

            $daten['user_id'] = auth()->id();
            $p = Abnahmeprotokoll::create($daten);
            Log::info('Abnahmeprotokoll erstellt', ['id' => $p->id, 'gebaeude_id' => $this->gebaeudeId]);

            session()->flash('abnahme_meldung', 'Abnahmeprotokoll angelegt.');
            $this->redirectRoute('abnahme.edit', ['id' => $p->id]);
        } catch (\Throwable $e) {
            Log::error('Abnahmeprotokoll speichern fehlgeschlagen', [
                'id'     => $this->protokollId,
                'fehler' => $e->getMessage(),
            ]);
            $this->fehler = 'Fehler beim Speichern: ' . $e->getMessage();
        }
    }

    // ═══════════════════════════════════════════════════════════
    // 📄 KOPIEREN (nächste Abgasanlage im selben Gebäude)
    // ═══════════════════════════════════════════════════════════

    public function kopieren(): void
    {
        if (!$this->protokollId) {
            return;
        }

        $alt = Abnahmeprotokoll::findOrFail($this->protokollId);
        $neu = $alt->replicate();

        $neu->pruefung_nr    = Abnahmeprotokoll::naechsteNummer();
        $neu->datum          = now('Europe/Rome')->toDateString();
        $neu->user_id        = auth()->id();
        $neu->abgasanlage_nr = is_numeric($alt->abgasanlage_nr) ? (string) ((int) $alt->abgasanlage_nr + 1) : $alt->abgasanlage_nr;
        $neu->save();

        Log::info('Abnahmeprotokoll kopiert', ['von' => $alt->id, 'neu' => $neu->id]);

        session()->flash('abnahme_meldung', 'Kopie angelegt – Abgasanlage ' . $neu->abgasanlage_nr . '.');
        $this->redirectRoute('abnahme.edit', ['id' => $neu->id]);
    }

    // ═══════════════════════════════════════════════════════════
    // 🗑️ LÖSCHEN
    // ═══════════════════════════════════════════════════════════

    public function loeschen(): void
    {
        if (!$this->protokollId) {
            return;
        }

        Abnahmeprotokoll::findOrFail($this->protokollId)->delete();
        Log::info('Abnahmeprotokoll gelöscht', ['id' => $this->protokollId]);

        session()->flash('success', 'Abnahmeprotokoll gelöscht.');
        $this->redirectRoute('gebaeude.edit', ['id' => $this->gebaeudeId]);
    }

    // ═══════════════════════════════════════════════════════════
    // 🖼️ RENDER
    // ═══════════════════════════════════════════════════════════

    public function render()
    {
        $suche = trim($this->sucheInst);
        $instTreffer = mb_strlen($suche) >= 2
            ? Adresse::where('name', 'like', '%' . $suche . '%')
                ->orderBy('name')
                ->limit(10)
                ->get(['id', 'name', 'strasse', 'hausnummer', 'plz', 'wohnort'])
            : collect();

        return view('livewire.abnahme.abnahmeprotokoll-edit', [
            'gebaeude'    => Gebaeude::find($this->gebaeudeId),
            'optionen'    => Abnahmeprotokoll::OPTIONEN,
            'instTreffer' => $instTreffer,
        ])->extends('layouts.app')->section('content');
    }
}
