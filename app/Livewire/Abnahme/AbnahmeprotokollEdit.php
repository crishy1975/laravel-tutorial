<?php
// Pfad: app/Livewire/Abnahme/AbnahmeprotokollEdit.php

namespace App\Livewire\Abnahme;

use App\Models\Abnahmeprotokoll;
use App\Models\Adresse;
use App\Models\Gebaeude;
use App\Models\Unternehmensprofil;
use App\Enums\GebaeudeLogTyp;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;

class AbnahmeprotokollEdit extends Component
{
    use WithFileUploads;

    public ?int $protokollId = null;
    public int $gebaeudeId;

    /** Formulardaten (Feldname => Wert) */
    public array $f = [];

    /** Installationsfirma */
    public ?int $installateurId = null;
    public string $sucheInst = '';

    public ?string $meldung = null;
    public ?string $fehler = null;

    /** E-Mail-Versand */
    public bool $zeigeEmail = false;
    public array $emailEmpfaenger = [];   // [['email'=>..., 'name'=>..., 'aktiv'=>bool], ...]
    public string $neueEmail = '';
    public string $emailBetreff = '';
    public string $emailText = '';
    public ?string $emailFehler = null;
    public bool $unsigniertSenden = false;

    /** Digitale Signatur (Upload der signierten Datei) */
    public $signierteDatei = null;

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

        if ($this->protokollId && Abnahmeprotokoll::find($this->protokollId)?->istSigniert()) {
            $this->fehler = 'Das Protokoll ist digital signiert und gesperrt. Zum Bearbeiten zuerst die Signatur entfernen.';
            return;
        }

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

            $this->gebaeudeProtokoll(
                'Abnahmeprotokoll Nr. ' . ($p->pruefung_nr ?: $p->id) . ' angelegt'
                    . ' (Abgasanlage ' . ($p->abgasanlage_nr ?: '1') . '/' . ($p->abgasanlage_von ?: '1') . ')',
                ['aktion' => 'angelegt', 'abnahmeprotokoll_id' => $p->id]
            );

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
        $neu = $alt->replicate([
            'versendet_am', 'versendet_an',
            'signiert_pfad', 'signiert_dateiname', 'signiert_typ', 'signiert_am',
        ]);

        $neu->pruefung_nr    = Abnahmeprotokoll::naechsteNummer();
        $neu->datum          = now('Europe/Rome')->toDateString();
        $neu->user_id        = auth()->id();
        $neu->abgasanlage_nr = is_numeric($alt->abgasanlage_nr) ? (string) ((int) $alt->abgasanlage_nr + 1) : $alt->abgasanlage_nr;
        $neu->save();

        Log::info('Abnahmeprotokoll kopiert', ['von' => $alt->id, 'neu' => $neu->id]);

        $this->gebaeudeProtokoll(
            'Abnahmeprotokoll Nr. ' . ($neu->pruefung_nr ?: $neu->id) . ' angelegt'
                . ' (Kopie von Nr. ' . ($alt->pruefung_nr ?: $alt->id) . ', Abgasanlage ' . $neu->abgasanlage_nr . '/' . $neu->abgasanlage_von . ')',
            ['aktion' => 'angelegt', 'abnahmeprotokoll_id' => $neu->id, 'kopie_von' => $alt->id]
        );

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
    // ✉️ E-MAIL VERSAND
    // ═══════════════════════════════════════════════════════════

    public function emailOeffnen(): void
    {
        if (!$this->protokollId) {
            $this->fehler = 'Bitte das Protokoll zuerst speichern.';
            return;
        }

        // Vorher speichern, damit das PDF aktuell ist (nur wenn noch nicht signiert)
        if (!Abnahmeprotokoll::find($this->protokollId)?->istSigniert()) {
            $this->speichern();
            if ($this->fehler) {
                return;
            }
        }
        $this->unsigniertSenden = false;

        $p = Abnahmeprotokoll::with(['gebaeude.rechnungsempfaenger', 'gebaeude.postadresse', 'installateur'])
            ->findOrFail($this->protokollId);
        $g = $p->gebaeude;

        // Empfänger-Vorschläge sammeln (doppelte E-Mails nur einmal)
        $vorschlaege = [];
        $hinzu = function (?string $email, string $name, bool $aktiv) use (&$vorschlaege) {
            $email = trim((string) $email);
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return;
            }
            $key = mb_strtolower($email);
            if (!isset($vorschlaege[$key])) {
                $vorschlaege[$key] = ['email' => $email, 'name' => $name, 'aktiv' => $aktiv];
            }
        };

        $re = $g?->rechnungsempfaenger;
        $hinzu($re?->email, 'Besitzer · ' . ($re?->name ?? ''), true);
        $hinzu($re?->email_zweit, 'Besitzer (2. E-Mail)', false);
        $hinzu($re?->pec, 'Besitzer (PEC)', false);

        $pa = $g?->postadresse;
        if ($pa && $pa->id !== $re?->id) {
            $hinzu($pa->email, 'Postadresse · ' . $pa->name, false);
        }

        $hinzu($g?->email, 'Gebäude', false);
        $hinzu($p->installateur?->email, 'Installateur · ' . ($p->installateur?->name ?? ''), false);

        $this->emailEmpfaenger = array_values($vorschlaege);
        $this->neueEmail = '';
        $this->emailFehler = null;

        // Betreff + Text
        $nr = $p->pruefung_nr ?: $p->id;
        $ort = trim(($p->st_anschrift ?? '') . ', ' . ($p->st_wohnort ?? ''), ', ');
        $this->emailBetreff = "Abnahmeprotokoll / Verbale di collaudo Nr. {$nr}" . ($ort ? " – {$ort}" : '');

        $profil = Unternehmensprofil::first();
        $ergebnisDe = $p->ergebnis ? explode('/', $p->ergebnis)[0] : '';
        $ergebnisIt = $p->ergebnis ? (explode('/', $p->ergebnis)[1] ?? '') : '';

        $this->emailText =
            "Sehr geehrte Damen und Herren,\n\n"
            . "anbei erhalten Sie das Abnahmeprotokoll (Technischer Bericht) Nr. {$nr}"
            . ($ort ? " für die Abgasanlage in {$ort}" : '') . "."
            . ($ergebnisDe ? "\nErgebnis: {$ergebnisDe}." : '')
            . "\n\nGemäß Art. 47 des D.LH Nr. 27/2009 ist das Protokoll dem Eigentümer und der zuständigen Gemeinde zu übermitteln."
            . "\n\nMit freundlichen Grüßen"
            . "\n\n────────────────\n\n"
            . "Gentili Signore e Signori,\n\n"
            . "in allegato trasmettiamo il verbale di collaudo (relazione tecnica) n. {$nr}"
            . ($ort ? " relativo al sistema di evacuazione fumi in {$ort}" : '') . "."
            . ($ergebnisIt ? "\nRisultato: " . trim($ergebnisIt) . "." : '')
            . "\n\nAi sensi dell'art. 47 del D.P.P. n. 27/2009 il verbale va consegnato al proprietario e al comune competente."
            . "\n\nCordiali saluti"
            . ($profil?->email_signatur ? "\n\n" . $profil->email_signatur : '');

        $this->zeigeEmail = true;
    }

    public function emailSchliessen(): void
    {
        $this->zeigeEmail = false;
        $this->emailFehler = null;
    }

    public function empfaengerHinzufuegen(): void
    {
        $email = trim($this->neueEmail);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->emailFehler = 'Ungültige E-Mail-Adresse: ' . $email;
            return;
        }

        foreach ($this->emailEmpfaenger as $e) {
            if (mb_strtolower($e['email']) === mb_strtolower($email)) {
                $this->emailFehler = 'Adresse ist bereits in der Liste.';
                return;
            }
        }

        $this->emailEmpfaenger[] = ['email' => $email, 'name' => 'manuell', 'aktiv' => true];
        $this->neueEmail = '';
        $this->emailFehler = null;
    }

    public function empfaengerEntfernen(int $index): void
    {
        unset($this->emailEmpfaenger[$index]);
        $this->emailEmpfaenger = array_values($this->emailEmpfaenger);
    }

    public function emailSenden(): void
    {
        $this->emailFehler = null;

        // Noch nicht hinzugefügte Adresse im Eingabefeld mitnehmen
        if (trim($this->neueEmail) !== '') {
            $this->empfaengerHinzufuegen();
            if ($this->emailFehler) {
                return;
            }
        }

        $empfaenger = collect($this->emailEmpfaenger)
            ->filter(fn ($e) => !empty($e['aktiv']))
            ->pluck('email')
            ->values()
            ->all();

        if (empty($empfaenger)) {
            $this->emailFehler = 'Bitte mindestens einen Empfänger auswählen.';
            return;
        }
        if (trim($this->emailBetreff) === '') {
            $this->emailFehler = 'Betreff fehlt.';
            return;
        }

        $profil = Unternehmensprofil::first();
        if (!$profil || !$profil->hatSmtpKonfiguration()) {
            $this->emailFehler = 'SMTP-Konfiguration fehlt im Unternehmensprofil.';
            return;
        }

        try {
            $p = Abnahmeprotokoll::with('gebaeude')->findOrFail($this->protokollId);

            if ($p->istSigniert()) {
                $pdfInhalt = $p->signiertInhalt();
                $dateiname = $p->signiert_dateiname;
                $mime      = $p->signiertMime();
            } elseif ($this->unsigniertSenden) {
                $pdfInhalt = $p->pdf()->output();
                $dateiname = $p->pdfDateiname();
                $mime      = 'application/pdf';
            } else {
                $this->emailFehler = 'Das Protokoll ist noch nicht digital signiert. Bitte zuerst die signierte Datei hochladen – oder „trotzdem unsigniert senden“ anhaken.';
                return;
            }

            $mailerName = 'abnahme_smtp';
            Config::set("mail.mailers.{$mailerName}", [
                'transport'  => 'smtp',
                'host'       => $profil->smtp_host,
                'port'       => $profil->smtp_port,
                'encryption' => $profil->smtp_verschluesselung ?: 'tls',
                'username'   => $profil->smtp_benutzername,
                'password'   => $profil->smtp_passwort,
                'timeout'    => 30,
            ]);

            $absenderEmail = $profil->smtp_benutzername;
            $absenderName  = $profil->smtp_absender_name ?: $profil->firmenname;
            $betreff = $this->emailBetreff;
            $text    = $this->emailText;

            Mail::mailer($mailerName)->send([], [], function ($message) use (
                $empfaenger, $absenderEmail, $absenderName, $betreff, $text, $pdfInhalt, $dateiname, $mime, $profil
            ) {
                $message->to($empfaenger)
                    ->from($absenderEmail, $absenderName)
                    ->subject($betreff)
                    ->text($text)
                    ->attachData($pdfInhalt, $dateiname, ['mime' => $mime]);

                if ($profil->email_cc) {
                    $message->cc($profil->email_cc);
                }
                if ($profil->email_bcc) {
                    $message->bcc($profil->email_bcc);
                }
            });

            $p->update([
                'versendet_am' => now(),
                'versendet_an' => implode(', ', $empfaenger),
            ]);

            Log::info('Abnahmeprotokoll versendet', ['id' => $p->id, 'an' => $empfaenger]);

            $this->gebaeudeProtokoll(
                'Abnahmeprotokoll Nr. ' . ($p->pruefung_nr ?: $p->id)
                    . ($p->istSigniert() ? ' (digital signiert)' : ' (UNSIGNIERT)')
                    . ' per E-Mail versendet an: ' . implode(', ', $empfaenger),
                ['aktion' => 'versendet', 'abnahmeprotokoll_id' => $p->id, 'empfaenger' => $empfaenger, 'betreff' => $betreff, 'signiert' => $p->istSigniert()]
            );

            $this->zeigeEmail = false;
            $this->meldung = 'E-Mail gesendet an ' . implode(', ', $empfaenger);
        } catch (\Throwable $e) {
            Log::error('Abnahmeprotokoll E-Mail fehlgeschlagen', [
                'id'     => $this->protokollId,
                'fehler' => $e->getMessage(),
            ]);
            $this->emailFehler = 'Versand fehlgeschlagen: ' . $e->getMessage();
        }
    }

    // ═══════════════════════════════════════════════════════════
    // ✍️ DIGITALE SIGNATUR (firma digitale)
    // ═══════════════════════════════════════════════════════════

    /** Wird automatisch aufgerufen, sobald eine Datei gewählt wurde */
    public function updatedSignierteDatei(): void
    {
        $this->signaturHochladen();
    }

    public function signaturHochladen(): void
    {
        $this->fehler = null;
        $this->meldung = null;

        if (!$this->protokollId || !$this->signierteDatei) {
            return;
        }

        $this->validate([
            'signierteDatei' => 'required|file|max:20480', // 20 MB
        ], [], ['signierteDatei' => 'Signierte Datei']);

        $original = $this->signierteDatei->getClientOriginalName();
        $endung = mb_strtolower(pathinfo($original, PATHINFO_EXTENSION));

        if (!in_array($endung, ['pdf', 'p7m'], true)) {
            $this->fehler = 'Nur signierte .pdf (PAdES) oder .p7m (CAdES) Dateien sind erlaubt.';
            $this->signierteDatei = null;
            return;
        }

        $inhalt = file_get_contents($this->signierteDatei->getRealPath());
        $typ = Abnahmeprotokoll::erkenneSignatur($inhalt, $original);

        if (!$typ) {
            $this->fehler = 'In der Datei „' . $original . '“ wurde keine digitale Signatur gefunden. Bitte die Datei zuerst mit der Firma-digitale-Software signieren.';
            $this->signierteDatei = null;
            return;
        }

        try {
            $p = Abnahmeprotokoll::with('gebaeude')->findOrFail($this->protokollId);

            // Alte signierte Datei entfernen
            if ($p->signiert_pfad) {
                Storage::disk('local')->delete($p->signiert_pfad);
            }

            $dateiname = $endung === 'p7m'
                ? $p->pdfDateiname() . '.p7m'
                : preg_replace('/\.pdf$/', '', $p->pdfDateiname()) . '_signiert.pdf';

            $pfad = 'abnahmeprotokolle/' . $p->id . '/' . $dateiname;
            Storage::disk('local')->put($pfad, $inhalt);

            $p->update([
                'signiert_pfad'      => $pfad,
                'signiert_dateiname' => $dateiname,
                'signiert_typ'       => $typ,
                'signiert_am'        => now(),
            ]);

            Log::info('Abnahmeprotokoll signiert hochgeladen', ['id' => $p->id, 'typ' => $typ]);

            $this->gebaeudeProtokoll(
                'Abnahmeprotokoll Nr. ' . ($p->pruefung_nr ?: $p->id) . ' digital signiert (' . strtoupper($typ) . ')',
                ['aktion' => 'signiert', 'abnahmeprotokoll_id' => $p->id, 'typ' => $typ, 'datei' => $dateiname]
            );

            $this->meldung = 'Digital signierte Datei gespeichert – Protokoll ist jetzt gesperrt.';
        } catch (\Throwable $e) {
            Log::error('Signierte Datei speichern fehlgeschlagen', ['id' => $this->protokollId, 'fehler' => $e->getMessage()]);
            $this->fehler = 'Fehler beim Speichern der signierten Datei: ' . $e->getMessage();
        }

        $this->signierteDatei = null;
    }

    public function signaturEntfernen(): void
    {
        $p = Abnahmeprotokoll::findOrFail($this->protokollId);

        if ($p->signiert_pfad) {
            Storage::disk('local')->delete($p->signiert_pfad);
        }

        $p->update([
            'signiert_pfad'      => null,
            'signiert_dateiname' => null,
            'signiert_typ'       => null,
            'signiert_am'        => null,
        ]);

        Log::info('Abnahmeprotokoll Signatur entfernt', ['id' => $p->id]);

        $this->gebaeudeProtokoll(
            'Abnahmeprotokoll Nr. ' . ($p->pruefung_nr ?: $p->id) . ': digitale Signatur entfernt (Protokoll wieder bearbeitbar)',
            ['aktion' => 'signatur_entfernt', 'abnahmeprotokoll_id' => $p->id]
        );

        $this->meldung = 'Signatur entfernt – Protokoll ist wieder bearbeitbar.';
    }

    // ═══════════════════════════════════════════════════════════
    // 📝 EINTRAG INS GEBÄUDE-PROTOKOLL
    // ═══════════════════════════════════════════════════════════

    /**
     * Schreibt einen Eintrag in das Protokoll (Log) des Gebäudes.
     * Gibt es im Enum GebaeudeLogTyp einen Typ ABNAHME, wird dieser verwendet,
     * sonst wird der Eintrag als Notiz angelegt.
     * Ein Fehler hier bricht das Speichern/Versenden NICHT ab.
     */
    private function gebaeudeProtokoll(string $text, array $metadata = []): void
    {
        try {
            $gebaeude = Gebaeude::find($this->gebaeudeId);
            if (!$gebaeude) {
                return;
            }

            if (defined(GebaeudeLogTyp::class . '::ABNAHME')) {
                $gebaeude->logEintrag(constant(GebaeudeLogTyp::class . '::ABNAHME'), $text, $metadata);
            } else {
                $gebaeude->notizHinzufuegen($text);
            }
        } catch (\Throwable $e) {
            Log::warning('Gebäude-Protokolleintrag (Abnahme) fehlgeschlagen', [
                'gebaeude_id' => $this->gebaeudeId,
                'fehler'      => $e->getMessage(),
            ]);
        }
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
            'versand'     => $this->protokollId
                ? Abnahmeprotokoll::select('id', 'versendet_am', 'versendet_an', 'signiert_pfad', 'signiert_dateiname', 'signiert_typ', 'signiert_am')
                    ->find($this->protokollId)
                : null,
        ])->extends('layouts.app')->section('content');
    }
}
