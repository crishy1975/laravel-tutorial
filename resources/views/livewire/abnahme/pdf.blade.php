{{-- Pfad: resources/views/abnahme/pdf.blade.php --}}
@php
    $v = fn ($wert) => ($wert === null || $wert === '') ? '' : (string) $wert;
    $d = fn ($datum) => $datum ? $datum->format('d.m.Y') : '';
@endphp
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<title>Technischer Bericht / Relazione tecnica descrittiva</title>
<style>
    @page { margin: 12mm 12mm 14mm 12mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 7.6pt; color: #111; line-height: 1.25; }

    .kopf { width: 100%; border-bottom: 1.2pt solid #000; margin-bottom: 4pt; }
    .kopf td { vertical-align: bottom; padding: 0; }
    .titel { font-size: 12pt; font-weight: bold; }
    .untertitel { font-size: 7pt; color: #333; }
    .nr { text-align: right; font-size: 8.5pt; }
    .nr strong { font-size: 10pt; }

    .abschnitt { margin-top: 5pt; page-break-inside: avoid; }
    .abschnitt-titel {
        background: #e6e6e6; font-weight: bold; font-size: 8pt;
        padding: 2pt 4pt; border: .6pt solid #999; border-bottom: none;
    }
    table.felder { width: 100%; border-collapse: collapse; }
    table.felder td { border: .6pt solid #999; padding: 2pt 4pt; vertical-align: top; }
    td.l { width: 28%; color: #444; font-size: 7pt; background: #fafafa; }
    td.l2 { width: 18%; color: #444; font-size: 7pt; background: #fafafa; }
    td.w { font-weight: bold; }
    .sub { font-weight: bold; font-size: 7.4pt; padding: 2pt 4pt; background: #f2f2f2; }

    .ergebnis-box { font-size: 10pt; font-weight: bold; padding: 3pt 4pt; }
    .ok { color: #11632d; }
    .nok { color: #a3140b; }

    .rechtstext { font-size: 5.9pt; line-height: 1.2; text-align: justify; color: #222; }

    .unterschrift { width: 100%; margin-top: 22pt; page-break-inside: avoid; }
    .unterschrift td { width: 42%; text-align: center; font-size: 7pt; padding-top: 2pt; border-top: .8pt solid #000; }
    .unterschrift td.leer { width: 16%; border-top: none; }

    .fuss { position: fixed; bottom: -8mm; left: 0; right: 0; font-size: 6pt; color: #777; text-align: center; }
</style>
</head>
<body>

<div class="fuss">
    Technischer Bericht / Relazione tecnica – Nr. {{ $p->pruefung_nr }} – Abgasanlage {{ $p->abgasanlage_nr }}/{{ $p->abgasanlage_von }}
    @if($p->gebaeude?->codex) – {{ $p->gebaeude->codex }} @endif
</div>

{{-- ═══ KOPF ═══ --}}
<table class="kopf">
    <tr>
        <td>
            <div class="titel">Technischer Bericht / Relazione tecnica descrittiva</div>
            <div class="untertitel">
                über die durchgeführten Arbeiten und Kontrollen der Abgasanlagen –
                dei lavori e controlli effettuati sul sistema di evacuazione fumi<br>
                Dekret des LH vom 19. Mai 2009, Nr. 27, Art. 47 – D.P.P. 19 maggio 2009, n. 27, art. 47
            </div>
        </td>
        <td class="nr">
            Überprüfung / Verifica Nr.<br>
            <strong>{{ $v($p->pruefung_nr) }}</strong><br>
            Datum / data: {{ $d($p->datum) }}
        </td>
    </tr>
</table>

{{-- ═══ 1. ERGEBNIS ═══ --}}
<div class="abschnitt">
    <div class="abschnitt-titel">1. Ergebnis der Abgasanlage / Risultato del sistema di evacuazione fumi</div>
    <table class="felder">
        <tr>
            <td class="l">1.1 Ergebnis / Risultato</td>
            <td class="ergebnis-box {{ $p->ergebnis ? ($p->istGeeignet() ? 'ok' : 'nok') : '' }}">{{ $v($p->ergebnis) }}</td>
            <td class="l2">Abgasanlage / sistema</td>
            <td class="w" style="width:14%">{{ $v($p->abgasanlage_nr) }} von/di {{ $v($p->abgasanlage_von) }}</td>
        </tr>
        @if($p->ergebnis_bemerkung)
        <tr>
            <td class="l">Bemerkung / descrizione</td>
            <td colspan="3">{!! nl2br(e($v($p->ergebnis_bemerkung))) !!}</td>
        </tr>
        @endif
    </table>
</div>

{{-- ═══ 2. ERKENNUNGSDATEN ═══ --}}
<div class="abschnitt">
    <div class="abschnitt-titel">2. Allgemeine Erkennungsdaten / Dati identificativi di carattere generale</div>
    <table class="felder">
        <tr><td colspan="4" class="sub">2.1 Kaminkehrer, welcher den Eingriff durchgeführt hat / Spazzacamino che ha eseguito l'intervento</td></tr>
        <tr>
            <td class="l">Name / Nome</td>
            <td class="w" colspan="3">{{ $v($p->kk_name) }}</td>
        </tr>
        <tr>
            <td class="l">Anschrift / Indirizzo</td>
            <td class="w">{{ $v($p->kk_anschrift) }}</td>
            <td class="l2">Wohnort / Residenza</td>
            <td class="w">{{ $v($p->kk_wohnort) }}</td>
        </tr>

        <tr><td colspan="4" class="sub">2.2 Standort der technischen Tätigkeit / Ubicazione dell'intervento</td></tr>
        <tr>
            <td class="l">Name / Nome</td>
            <td class="w" colspan="3">{{ $v($p->st_name) }}</td>
        </tr>
        <tr>
            <td class="l">Anschrift / Indirizzo</td>
            <td class="w">{{ $v($p->st_anschrift) }}</td>
            <td class="l2">Wohnort / Residenza</td>
            <td class="w">{{ $v($p->st_wohnort) }}</td>
        </tr>
        <tr>
            <td class="l">Bauparzelle / particella edificiale</td>
            <td class="w">{!! nl2br(e($v($p->st_bauparzelle))) !!}</td>
            <td class="l2">Baukonzession / concessione edilizia</td>
            <td class="w">{!! nl2br(e($v($p->st_baukonzession))) !!}</td>
        </tr>
        @if($p->st_beschreibung)
        <tr>
            <td class="l">Beschreibung / descrizione</td>
            <td colspan="3">{!! nl2br(e($v($p->st_beschreibung))) !!}</td>
        </tr>
        @endif

        <tr><td colspan="4" class="sub">2.3 Besitzer / Proprietario dell'impianto</td></tr>
        <tr>
            <td class="l">Name / Nome</td>
            <td class="w" colspan="3">{{ $v($p->bes_name) }}</td>
        </tr>
        <tr>
            <td class="l">Anschrift / Indirizzo</td>
            <td class="w">{{ $v($p->bes_anschrift) }}</td>
            <td class="l2">Wohnort / Residenza</td>
            <td class="w">{{ $v($p->bes_wohnort) }}</td>
        </tr>
    </table>
</div>

{{-- ═══ 3. EIGENSCHAFTEN ═══ --}}
<div class="abschnitt">
    <div class="abschnitt-titel">3. Eigenschaften / Caratteristiche</div>
    <table class="felder">
        <tr><td colspan="4" class="sub">3.1 Angeschlossenes Gerät / Apparecchio raccordato al sistema di evacuazione fumi</td></tr>
        <tr>
            <td class="l">Anzahl Geräte / n. apparecchi collegati</td>
            <td class="w">{{ $v($p->geraet_anzahl) }}</td>
            <td class="l2">Leistung / potenzialità</td>
            <td class="w">{{ $p->geraet_leistung_kw ? $p->geraet_leistung_kw . ' kW' : '' }}</td>
        </tr>
        <tr>
            <td class="l">Brennstoff / combustibile</td>
            <td class="w">{{ $v($p->brennstoff) }}</td>
            <td class="l2">Typ / tipo</td>
            <td class="w">{{ $v($p->geraet_typ) }}</td>
        </tr>
        <tr>
            <td class="l">Verwendung / utilizzo</td>
            <td class="w" colspan="3">{{ $v($p->verwendung) }}</td>
        </tr>

        <tr><td colspan="4" class="sub">3.2 Abgasanlage / Sistema di evacuazione fumi</td></tr>
        <tr>
            <td class="l">Zustand / stato</td>
            <td class="w">{{ $v($p->kamin_zustand) }}</td>
            <td class="l2">Typ / tipo</td>
            <td class="w">{{ $v($p->kamin_typ) }}</td>
        </tr>
        <tr>
            <td class="l">Angewandte Norm / normativa applicata</td>
            <td class="w" colspan="3">{{ $v($p->norm) }}</td>
        </tr>
        <tr>
            <td class="l">Länge / lunghezza</td>
            <td class="w">{{ $p->laenge_m ? $p->laenge_m . ' m' : '' }}</td>
            <td class="l2">Durchmesser / diametro</td>
            <td class="w">{{ $p->durchmesser_mm ? $p->durchmesser_mm . ' mm' : '' }}</td>
        </tr>
        @if($p->kamin_bemerkung)
        <tr>
            <td class="l">Bemerkung / annotazione</td>
            <td colspan="3">{!! nl2br(e($v($p->kamin_bemerkung))) !!}</td>
        </tr>
        @endif

        <tr><td colspan="4" class="sub">3.3 Material / Materiale di cui è costituito il camino</td></tr>
        <tr>
            <td class="l">Innere Schicht / parete interna</td>
            <td class="w">{{ $v($p->mat_innen) }}</td>
            <td class="l2">Äußere Schicht / parete esterna</td>
            <td class="w">{{ $v($p->mat_aussen) }}</td>
        </tr>
        <tr>
            <td class="l">Isolierung, mittlere Schicht / isolamento, strato intermedio</td>
            <td class="w" colspan="3">{{ $v($p->mat_isolierung) }}</td>
        </tr>
        @if($p->mat_bemerkung)
        <tr>
            <td class="l">Bemerkung / annotazione</td>
            <td colspan="3">{!! nl2br(e($v($p->mat_bemerkung))) !!}</td>
        </tr>
        @endif

        <tr><td colspan="4" class="sub">3.4 Installationsfirma / Installatore del camino</td></tr>
        <tr>
            <td class="l">Name / Nome</td>
            <td class="w" colspan="3">{{ $v($p->inst_name) }}</td>
        </tr>

        <tr><td colspan="4" class="sub">3.5 Konformitätserklärung Kamin / Dichiarazione di conformità camino</td></tr>
        <tr>
            <td class="l">Vorhanden / presente</td>
            <td class="w">{{ $v($p->konf_kamin_vorhanden) }}</td>
            <td class="l2">Nr. / n. – Datum / data</td>
            <td class="w">{{ $v($p->konf_kamin_nr) }}{{ $p->konf_kamin_nr && $p->konf_kamin_datum ? ' – ' : '' }}{{ $d($p->konf_kamin_datum) }}</td>
        </tr>
        <tr>
            <td class="l">ausgestellt von / rilasciata da</td>
            <td class="w" colspan="3">{{ $v($p->konf_kamin_von) }}</td>
        </tr>

        <tr><td colspan="4" class="sub">3.6 Konformitätserklärung Feuerstätte / Dichiarazione di conformità impianto</td></tr>
        <tr>
            <td class="l">Vorhanden / presente</td>
            <td class="w">{{ $v($p->konf_geraet_vorhanden) }}</td>
            <td class="l2">Nr. / n. – Datum / data</td>
            <td class="w">{{ $v($p->konf_geraet_nr) }}{{ $p->konf_geraet_nr && $p->konf_geraet_datum ? ' – ' : '' }}{{ $d($p->konf_geraet_datum) }}</td>
        </tr>
        <tr>
            <td class="l">ausgestellt von / rilasciata da</td>
            <td class="w" colspan="3">{{ $v($p->konf_geraet_von) }}</td>
        </tr>

        <tr><td colspan="4" class="sub">3.7 Eigenschaften der Zulassung / Caratteristiche della certificazione</td></tr>
        <tr>
            <td class="l">max. Durchschnittstemperatur / temperatura media mass.</td>
            <td class="w">{{ $p->zul_temp_c ? $p->zul_temp_c . ' °C' : '' }}</td>
            <td class="l2">Betriebsweise / funzione</td>
            <td class="w">{{ $v($p->zul_betriebsweise) }}</td>
        </tr>
        <tr>
            <td class="l">Abstand zu brennbaren Materialien / distanza da materiale combustibile</td>
            <td class="w">{{ $p->zul_abstand_mm ? $p->zul_abstand_mm . ' mm' : '' }}</td>
            <td class="l2">Ausbrandsicher / resistente al fuoco</td>
            <td class="w">{{ $v($p->zul_ausbrandsicher) }}</td>
        </tr>
        <tr>
            <td class="l">Kondensatbeständig / resistente all'umido</td>
            <td class="w">{{ $v($p->zul_kondensat) }}</td>
            <td class="l2">Kennzeichnung / designazione</td>
            <td class="w">{{ $v($p->zul_kennzeichnung) }}</td>
        </tr>
    </table>
</div>

{{-- ═══ 4. ERGEBNIS ═══ --}}
<div class="abschnitt">
    <div class="abschnitt-titel">4. Ergebnis / Risultato – 4.1 Ergebnisse der Überprüfung / Risultati del controllo</div>
    <table class="felder">
        <tr>
            <td class="l">Strukturelle Eigenschaften / caratteristiche strutturali</td>
            <td class="w">{{ $v($p->erg_struktur) }}</td>
            <td class="l2">Zuluft / aerazione</td>
            <td class="w">{{ $v($p->erg_zuluft) }}</td>
        </tr>
        <tr>
            <td class="l">Dichtheit / tenuta</td>
            <td class="w">{{ $v($p->erg_dichtheit) }}</td>
            <td class="l2">Innenbeschau / videoispezione</td>
            <td class="w">{{ $v($p->erg_innenbeschau) }}</td>
        </tr>
        <tr>
            <td class="l">Sicherheitsvorrichtung am Dach / dispositivi anticaduta sul tetto</td>
            <td class="w">{{ $v($p->erg_sicherheit_dach) }}</td>
            <td class="l2">Datum / data</td>
            <td class="w">{{ $d($p->datum) }}</td>
        </tr>
        @if($p->erg_bemerkung)
        <tr>
            <td class="l">Bemerkung / note</td>
            <td colspan="3">{!! nl2br(e($v($p->erg_bemerkung))) !!}</td>
        </tr>
        @endif
    </table>
</div>

{{-- ═══ 5. PFLICHTEN ═══ --}}
<div class="abschnitt">
    <div class="abschnitt-titel">5. Pflichten des Auftraggebers bzw. Eigentümers / Obblighi del committente o del proprietario</div>
    <table class="felder">
        <tr>
            <td class="rechtstext" style="width:50%">
                <strong>Landesgesetz vom 25. Februar 2008, Nr. 1 – Art. 41.</strong> Jeder Gebäudeeigentümer, Mieter oder Hausverwalter ist verpflichtet, die Kehrobjekte regelmäßig von einem befähigten Kaminkehrunternehmen reinigen und überprüfen zu lassen.
                <strong>Dekret des Landeshauptmanns vom 19. Mai 2009, Nr. 27 – Art. 13</strong> (Pflichten des Auftraggebers bzw. des Eigentümers): Der Eigentümer der Anlage sorgt für alle Maßnahmen zur Erhaltung der von den einschlägigen Rechtsvorschriften vorgeschriebenen Sicherheitsmerkmale und hält sich an die Gebrauchs- und Wartungsanweisungen des Installationsunternehmens und der Hersteller der Anlagenkomponenten. Liefer- oder Vertriebsunternehmen haften für die von ihnen installierten oder verwalteten Anlagenteile bzw. Komponenten.
                <strong>Art. 47</strong> (Abnahme der Abgasanlage): Alle neu gebauten, umgebauten, sanierten und noch nicht benutzten Abgas- und Zuluftanlagen müssen vom Kaminkehrer oder von der Kaminkehrerin vor der Benützung auf ihre Tauglichkeit überprüft werden. Das entsprechende Abnahmeprotokoll muss dem Eigentümer der Anlage und der zuständigen Gemeinde übermittelt werden. Dasselbe gilt für Abgasanlagen, an welche Feuerstätten angeschlossen werden, deren Brennstoff geändert wird und die eine andere, über 20 Prozent höhere oder niedrigere Feuerleistung aufweisen oder durch die die Funktionsweise der Anlagen geändert wird.
            </td>
            <td class="rechtstext" style="width:50%">
                <strong>Legge provinciale 25 febbraio 2008, n. 1 – Art. 41.</strong> Ogni proprietario di edificio, inquilino o amministratore è obbligato a fare pulire e controllare a intervalli regolari gli impianti di combustione da un'impresa di spazzacamino abilitata.
                <strong>Decreto del Presidente della Provincia 19 maggio 2009, n. 27 – Art. 13</strong> (Obblighi del committente o del proprietario): Il proprietario dell'impianto adotta le misure necessarie per conservarne le caratteristiche di sicurezza previste dalla normativa vigente in materia, tenendo conto delle istruzioni per l'uso e la manutenzione predisposte dall'impresa installatrice dell'impianto e dai fabbricanti delle apparecchiature installate. Resta ferma la responsabilità delle aziende fornitrici o distributrici, per le parti dell'impianto e delle relative componenti tecniche da loro installate o gestite.
                <strong>Art. 47</strong> (Collaudo del camino): Tutti i nuovi camini e prese d'aria per la combustione, quelli sottoposti a modifiche, quelli risanati e quelli non ancora utilizzati vanno controllati circa la loro idoneità dallo o dalla spazzacamino prima di essere messi in funzione. Il verbale di collaudo va consegnato al proprietario dell'impianto e al comune competente. Lo stesso vale per i camini collegati a generatori di calore per i quali viene utilizzato un combustibile differente e che presentano un cambio di potenzialità al focolare superiore o inferiore al 20 per cento o modificano la funzionalità dell'impianto.
            </td>
        </tr>
    </table>
</div>

{{-- ═══ 6. ANLAGE ═══ --}}
@if($p->anlage_text)
<div class="abschnitt">
    <div class="abschnitt-titel">6. Anlage / Allegato</div>
    <table class="felder">
        <tr><td>{!! nl2br(e($v($p->anlage_text))) !!}</td></tr>
    </table>
</div>
@endif

{{-- ═══ UNTERSCHRIFTEN ═══ --}}
<table class="unterschrift">
    <tr>
        <td>Unterschrift Kaminkehrer<br>Firma spazzacamino</td>
        <td class="leer"></td>
        <td>Unterschrift Betreiber<br>Firma responsabile dell'impianto</td>
    </tr>
</table>

</body>
</html>
