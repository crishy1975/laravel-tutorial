<?php
// Pfad: app/Livewire/Abnahme/AbnahmeprotokollEdit.php

namespace App\Livewire\Abnahme;

use App\Enums\GebaeudeLogTyp;
use App\Models\AbnahmeKamin;
use App\Models\Abnahmeprotokoll;
use App\Models\Adresse;
use App\Models\Gebaeude;
use App\Models\Unternehmensprofil;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithFileUploads;

class AbnahmeprotokollEdit extends Component
{
    use WithFileUploads;

    public ?int $protokollId = null;
    public int $gebaeudeId;

    /** Dokument-Felder (Kopf, Personen, Anlage) */
    public array $f = [];

    /** Kamine: [['uid'=>..., 'id'=>?int, 'installateur_id'=>?int, ...Felder], ...] */
    public array $kamine = [];
    public int $aktiv = 0;
    public array $geloeschteKamine = [];

    /** Installateur-Suche (gilt für den aktiven Kamin) */
    public string $sucheInst = '';

    public ?string $meldung = null;
    public ?string $fehler = null;

    /** E-Mail-Versand */
    public bool $zeigeEmail = false;
    public array $emailEmpfaenger = [];
    public string $neueEmail = '';
    public string $emailBetreff = '';
    public string $emailText = '';
    public ?string $emailFehler = null;
    public bool $unsigniertSenden = false;

    /** Digitale Signatur (Upload) */
    public $signierteDatei = null;

    // ═══════════════════════════════════════════════════════════
    // 🚀 MOUNT
    // ═══════════════════════════════════════════════════════════

    public function mount(?int $id = null): void
    {
        if ($id) {
            $p = Abnahmeprotokoll::with('kamine')->findOrFail($id);
            $this->protokollId = $p->id;
            $this->gebaeudeId  = $p->gebaeude_id;

            foreach (Abnahmeprotokoll::FELDER as $feld) {
                $wert = $p->{$feld};
                if (in_array($feld, Abnahmeprotokoll::DATUMSFELDER, true)) {
                    $wert = $wert?->format('Y-m-d');
                }
                $this->f[$feld] = $wert ?? '';
            }

            $this->kamine = $p->kamine->map(fn ($k) => $this->kaminZuArray($k))->values()->all();
            if (empty($this->kamine)) {
                $this->kamine[] = $this->leererKamin();
            }
            return;
        }

        // Neues Protokoll → Gebäude aus ?gebaeude=ID
        $gebaeude = Gebaeude::with('rechnungsempfaenger')->findOrFail((int) request()->query('gebaeude'));
        $this->gebaeudeId = $gebaeude->id;

        $this->f = array_merge(
            array_fill_keys(Abnahmeprotokoll::FELDER, ''),
            [
                'pruefung_nr' => Abnahmeprotokoll::naechsteNummer(),
                'datum'       => now('Europe/Rome')->format('Y-m-d'),
            ],
            Abnahmeprotokoll::KAMINKEHRER,
            Abnahmeprotokoll::standortAusGebaeude($gebaeude),
            Abnahmeprotokoll::besitzerAusGebaeude($gebaeude),
        );

        $this->kamine = [$this->leererKamin()];
    }

    private function leererKamin(): array
    {
        return array_merge(
            ['uid' => Str::random(8), 'id' => null, 'installateur_id' => null],
            array_fill_keys(AbnahmeKamin::FELDER, ''),
            ['geraet_anzahl' => '1'],
        );
    }

    private function kaminZuArray(AbnahmeKamin $k): array
    {
        $daten = ['uid' => Str::random(8), 'id' => $k->id, 'installateur_id' => $k->installateur_adresse_id];

        foreach (AbnahmeKamin::FELDER as $feld) {
            $wert = $k->{$feld};
            if (in_array($feld, AbnahmeKamin::DATUMSFELDER, true)) {
                $wert = $wert?->format('Y-m-d');
            }
            $daten[$feld] = $wert ?? '';
        }

        return $daten;
    }

    private function istGesperrt(): bool
    {
        return $this->protokollId && (bool) Abnahmeprotokoll::find($this->protokollId)?->istSigniert();
    }

    // ═══════════════════════════════════════════════════════════
    // 🔥 KAMINE VERWALTEN
    // ═══════════════════════════════════════════════════════════

    public function kaminWaehlen(int $index): void
    {
        if (isset($this->kamine[$index])) {
            $this->aktiv = $index;
            $this->sucheInst = '';
        }
    }

    public function kaminHinzufuegen(): void
    {
        if ($this->istGesperrt()) {
            return;
        }
        $this->kamine[] = $this->leererKamin();
        $this->aktiv = count($this->kamine) - 1;
        $this->sucheInst = '';
    }

    /** Aktiven Kamin als Vorlage für einen neuen Kamin verwenden */
    public function kaminDuplizieren(): void
    {
        if ($this->istGesperrt() || !isset($this->kamine[$this->aktiv])) {
            return;
        }
        $kopie = $this->kamine[$this->aktiv];
        $kopie['uid'] = Str::random(8);
        $kopie['id'] = null;
        $kopie['bezeichnung'] = '';

        $this->kamine[] = $kopie;
        $this->aktiv = count($this->kamine) - 1;
        $this->sucheInst = '';
    }

    public function kaminEntfernen(int $index): void
    {
        if ($this->istGesperrt() || !isset($this->kamine[$index])) {
            return;
        }
        if (count($this->kamine) <= 1) {
            $this->fehler = 'Ein Protokoll braucht mindestens einen Kamin.';
            return;
        }

        if (!empty($this->kamine[$index]['id'])) {
            $this->geloeschteKamine[] = (int) $this->kamine[$index]['id'];
        }

        unset($this->kamine[$index]);
        $this->kamine = array_values($this->kamine);
        $this->aktiv = max(0, min($this->aktiv, count($this->kamine) - 1));
    }

    public function kaminVerschieben(int $index, int $richtung): void
    {
        $ziel = $index + $richtung;
        if ($this->istGesperrt() || !isset($this->kamine[$index], $this->kamine[$ziel])) {
            return;
        }
        [$this->kamine[$index], $this->kamine[$ziel]] = [$this->kamine[$ziel], $this->kamine[$index]];
        $this->aktiv = $ziel;
    }

    // ═══════════════════════════════════════════════════════════
    // 🔄 DATEN NEU LADEN
    // ═══════════════════════════════════════════════════════════

    public function standortNeuLaden(): void
    {
        $g = Gebaeude::with('rechnungsempfaenger')->findOrFail($this->gebaeudeId);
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
    // 🔧 INSTALLATIONSFIRMA (aus adressen, pro Kamin)
    // ═══════════════════════════════════════════════════════════

    public function waehleInstallateur(int $id): void
    {
        $a = Adresse::find($id);
        if (!$a || !isset($this->kamine[$this->aktiv])) {
            return;
        }

        $this->kamine[$this->aktiv]['installateur_id'] = $a->id;
        $this->kamine[$this->aktiv]['inst_name'] = $a->name;

        if (trim((string) ($this->kamine[$this->aktiv]['konf_kamin_von'] ?? '')) === '') {
            $this->kamine[$this->aktiv]['konf_kamin_von'] = $a->name;
        }

        $this->sucheInst = '';
    }

    public function installateurEntfernen(): void
    {
        if (isset($this->kamine[$this->aktiv])) {
            $this->kamine[$this->aktiv]['installateur_id'] = null;
            $this->kamine[$this->aktiv]['inst_name'] = '';
        }
    }

    // ═══════════════════════════════════════════════════════════
    // 💾 SPEICHERN (Dokument + alle Kamine)
    // ═══════════════════════════════════════════════════════════

    private static function leerZuNull(mixed $wert): mixed
    {
        if (is_string($wert)) {
            $wert = trim($wert);
        }
        return $wert === '' ? null : $wert;
    }

    public function speichern(): void
    {
        $this->meldung = null;
        $this->fehler  = null;

        if ($this->istGesperrt()) {
            $this->fehler = 'Das Protokoll ist digital signiert und gesperrt. Zum Bearbeiten zuerst die Signatur entfernen.';
            return;
        }

        $this->validate([
            'f.datum'                     => 'nullable|date',
            'kamine.*.konf_kamin_datum'   => 'nullable|date',
            'kamine.*.konf_geraet_datum'  => 'nullable|date',
        ], [], [
            'f.datum'                    => 'Datum',
            'kamine.*.konf_kamin_datum'  => 'Datum Konformität Kamin',
            'kamine.*.konf_geraet_datum' => 'Datum Konformität Feuerstätte',
        ]);

        $dok = [];
        foreach (Abnahmeprotokoll::FELDER as $feld) {
            $dok[$feld] = self::leerZuNull($this->f[$feld] ?? null);
        }
        $dok['gebaeude_id'] = $this->gebaeudeId;

        $neu = !$this->protokollId;

        try {
            $p = DB::transaction(function () use ($dok, $neu) {
                if ($neu) {
                    $dok['user_id'] = auth()->id();
                    $p = Abnahmeprotokoll::create($dok);
                } else {
                    $p = Abnahmeprotokoll::findOrFail($this->protokollId);
                    $p->update($dok);
                }

                // Entfernte Kamine löschen
                if (!empty($this->geloeschteKamine)) {
                    AbnahmeKamin::where('abnahmeprotokoll_id', $p->id)
                        ->whereIn('id', $this->geloeschteKamine)
                        ->delete();
                }

                // Kamine anlegen / aktualisieren
                foreach ($this->kamine as $i => $k) {
                    $daten = [
                        'abnahmeprotokoll_id'     => $p->id,
                        'reihenfolge'             => $i + 1,
                        'installateur_adresse_id' => $k['installateur_id'] ?? null,
                    ];
                    foreach (AbnahmeKamin::FELDER as $feld) {
                        $daten[$feld] = self::leerZuNull($k[$feld] ?? null);
                    }

                    $kamin = !empty($k['id'])
                        ? AbnahmeKamin::where('abnahmeprotokoll_id', $p->id)->find($k['id'])
                        : null;

                    if ($kamin) {
                        $kamin->update($daten);
                    } else {
                        $kamin = AbnahmeKamin::create($daten);
                        $this->kamine[$i]['id'] = $kamin->id;
                    }
                }

                return $p;
            });

            $this->geloeschteKamine = [];

            if ($neu) {
                Log::info('Abnahmeprotokoll erstellt', ['id' => $p->id, 'gebaeude_id' => $this->gebaeudeId]);

                $anzahl = count($this->kamine);
                $this->gebaeudeProtokoll(
                    'Abnahmeprotokoll Nr. ' . ($p->pruefung_nr ?: $p->id) . ' angelegt (' . $anzahl . ' ' . ($anzahl === 1 ? 'Kamin' : 'Kamine') . ')',
                    ['aktion' => 'angelegt', 'abnahmeprotokoll_id' => $p->id, 'kamine' => $anzahl]
                );

                session()->flash('abnahme_meldung', 'Abnahmeprotokoll angelegt.');
                $this->redirectRoute('abnahme.edit', ['id' => $p->id]);
                return;
            }

            Log::info('Abnahmeprotokoll aktualisiert', ['id' => $p->id]);
            $this->meldung = 'Gespeichert.';
        } catch (\Throwable $e) {
            Log::error('Abnahmeprotokoll speichern fehlgeschlagen', [
                'id'     => $this->protokollId,
                'fehler' => $e->getMessage(),
            ]);
            $this->fehler = 'Fehler beim Speichern: ' . $e->getMessage();
        }
    }

    // ═══════════════════════════════════════════════════════════
    // 🗑️ LÖSCHEN
    // ═══════════════════════════════════════════════════════════

    public function loeschen(): void
    {
        if (!$this->protokollId || $this->istGesperrt()) {
            return;
        }

        $p = Abnahmeprotokoll::findOrFail($this->protokollId);
        $p->delete();
        Log::info('Abnahmeprotokoll gelöscht', ['id' => $p->id]);

        $this->gebaeudeProtokoll(
            'Abnahmeprotokoll Nr. ' . ($p->pruefung_nr ?: $p->id) . ' gelöscht',
            ['aktion' => 'geloescht', 'abnahmeprotokoll_id' => $p->id]
        );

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

        if (!$this->istGesperrt()) {
            $this->speichern();
            if ($this->fehler) {
                return;
            }
        }
        $this->unsigniertSenden = false;

        $p = Abnahmeprotokoll::with(['gebaeude.rechnungsempfaenger', 'gebaeude.postadresse', 'kamine.installateur'])
            ->findOrFail($this->protokollId);
        $g = $p->gebaeude;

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

        foreach ($p->kamine as $k) {
            if ($k->installateur) {
                $hinzu($k->installateur->email, 'Installateur · ' . $k->installateur->name, false);
            }
        }

        $this->emailEmpfaenger = array_values($vorschlaege);
        $this->neueEmail = '';
        $this->emailFehler = null;

        // Betreff + Text
        $nr = $p->pruefung_nr ?: $p->id;
        $ort = trim(($p->st_anschrift ?? '') . ', ' . ($p->st_wohnort ?? ''), ', ');
        $anzahl = $p->kamine->count();
        $this->emailBetreff = "Abnahmeprotokoll / Verbale di collaudo Nr. {$nr}" . ($ort ? " – {$ort}" : '');

        $gesamt = $p->gesamtErgebnis();
        $ergebnisDe = $gesamt ? trim(explode('/', $gesamt)[0]) : '';
        $ergebnisIt = $gesamt ? trim(explode('/', $gesamt)[1] ?? '') : '';

        $profil = Unternehmensprofil::first();

        $this->emailText =
            "Sehr geehrte Damen und Herren,\n\n"
            . "anbei erhalten Sie das Abnahmeprotokoll (Technischer Bericht) Nr. {$nr}"
            . ($ort ? " für {$ort}" : '')
            . " mit " . $anzahl . ($anzahl === 1 ? ' Abgasanlage' : ' Abgasanlagen') . "."
            . ($ergebnisDe ? "\nGesamtergebnis: {$ergebnisDe}." : '')
            . "\n\nGemäß Art. 47 des D.LH Nr. 27/2009 ist das Protokoll dem Eigentümer und der zuständigen Gemeinde zu übermitteln."
            . "\n\nMit freundlichen Grüßen"
            . "\n\n────────────────\n\n"
            . "Gentili Signore e Signori,\n\n"
            . "in allegato trasmettiamo il verbale di collaudo (relazione tecnica) n. {$nr}"
            . ($ort ? " relativo a {$ort}" : '')
            . " con " . $anzahl . ($anzahl === 1 ? ' sistema di evacuazione fumi' : ' sistemi di evacuazione fumi') . "."
            . ($ergebnisIt ? "\nRisultato complessivo: {$ergebnisIt}." : '')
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
            $p = Abnahmeprotokoll::with(['gebaeude', 'kamine'])->findOrFail($this->protokollId);

            if ($p->istSigniert()) {
                $anhang    = $p->signiertInhalt();
                $dateiname = $p->signiert_dateiname;
                $mime      = $p->signiertMime();
            } elseif ($this->unsigniertSenden) {
                $anhang    = $p->pdf()->output();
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
                $empfaenger, $absenderEmail, $absenderName, $betreff, $text, $anhang, $dateiname, $mime, $profil
            ) {
                $message->to($empfaenger)
                    ->from($absenderEmail, $absenderName)
                    ->subject($betreff)
                    ->text($text)
                    ->attachData($anhang, $dateiname, ['mime' => $mime]);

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
            'signierteDatei' => 'required|file|max:20480',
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
     * sonst wird der Eintrag als Notiz angelegt. Fehler brechen nichts ab.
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

        $this->aktiv = max(0, min($this->aktiv, count($this->kamine) - 1));

        return view('livewire.abnahme.abnahmeprotokoll-edit', [
            'gebaeude'    => Gebaeude::find($this->gebaeudeId),
            'optionen'    => Abnahmeprotokoll::OPTIONEN,
            'instTreffer' => $instTreffer,
            'versand'     => $this->protokollId
                ? Abnahmeprotokoll::select('id', 'versendet_am', 'versendet_an', 'signiert_pfad', 'signiert_dateiname', 'signiert_typ', 'signiert_am')
                    ->find($this->protokollId)
                : null,
            'gesamt'      => Abnahmeprotokoll::berechneGesamt(array_column($this->kamine, 'ergebnis')),
        ])->extends('layouts.app')->section('content');
    }
}
