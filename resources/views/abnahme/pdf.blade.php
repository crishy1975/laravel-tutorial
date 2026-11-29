{{-- Pfad: resources/views/abnahme/pdf.blade.php --}}
@php
    $v = fn ($wert) => ($wert === null || $wert === '') ? '' : (string) $wert;
    $d = fn ($datum) => $datum ? $datum->format('d.m.Y') : '';
    $nl = fn ($wert) => nl2br(e((string) ($wert ?? '')));
    $einheit = fn ($wert, $e) => ($wert === null || $wert === '') ? '' : $wert . ' ' . $e;
    $farbe = function ($wert) {
        if (!$wert) return '';
        if (preg_match('/^(positiv|ja\/|keine sichtbaren|geeignet|vorhanden\/)/u', $wert)) return 'pos';
        if (preg_match('/^(negativ|nein\/|sichtbare|nicht geeignet|nicht ausreichend)/u', $wert)) return 'neg';
        return '';
    };

    $kamine = $p->kamine;
    $anzahl = $kamine->count();
    $gesamt = $p->gesamtErgebnis();
    $geeignet = $gesamt ? $p->istGeeignet() : null;
@endphp
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<title>Technischer Bericht / Relazione tecnica descrittiva</title>
<style>
    @@page { margin: 11mm 11mm 15mm 11mm; }
    * { box-sizing: border-box; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 7.5pt; color: #1d2733; line-height: 1.25; margin: 0; }

    /* ── Kopf ── */
    .kopf { width: 100%; border-collapse: collapse; margin-bottom: 6pt; }
    .kopf td { vertical-align: middle; padding: 0; }
    .kopf .titel-zelle { background: #1f3b63; color: #fff; padding: 7pt 9pt; }
    .kopf .titel { font-size: 12.5pt; font-weight: bold; letter-spacing: .2pt; }
    .kopf .untertitel { font-size: 6.6pt; color: #c9d6e8; margin-top: 2pt; }
    .kopf .nr-zelle { width: 27%; border: 1pt solid #1f3b63; padding: 5pt 8pt; text-align: right; }
    .kopf .nr-label { font-size: 6.4pt; color: #5b6b7f; }
    .kopf .nr { font-size: 12pt; font-weight: bold; color: #1f3b63; }

    /* ── Ergebnis-Banner ── */
    .banner { width: 100%; border-collapse: collapse; margin-bottom: 6pt; }
    .banner td { padding: 6pt 9pt; vertical-align: middle; }
    .banner .status { font-size: 12pt; font-weight: bold; color: #fff; }
    .banner .status-ok { background: #1e7d3c; }
    .banner .status-nok { background: #b3261e; }
    .banner .status-offen { background: #8a96a3; }
    .banner .info { background: #f1f4f8; border: .6pt solid #d5dce5; font-size: 7.2pt; width: 42%; }

    /* ── Abschnitte ── */
    .titel-abschnitt { margin-top: 7pt; margin-bottom: 0; font-size: 8.2pt; font-weight: bold; color: #1f3b63; border-bottom: 1.2pt solid #1f3b63; padding-bottom: 1.5pt; }
    .titel-abschnitt .num { display: inline-block; background: #1f3b63; color: #fff; padding: 0 4pt; margin-right: 3pt; }
    .sub { font-weight: bold; font-size: 7pt; color: #1f3b63; background: #e9eef5; padding: 2pt 5pt; }

    table.felder { width: 100%; border-collapse: collapse; }
    table.felder td { border-bottom: .5pt solid #d5dce5; padding: 2.2pt 5pt; vertical-align: top; }
    td.l  { width: 24%; color: #5b6b7f; font-size: 6.6pt; }
    td.l2 { width: 19%; color: #5b6b7f; font-size: 6.6pt; }
    td.w  { font-weight: bold; }
    td.text { font-weight: normal; }

    .pos { color: #1e7d3c; }
    .neg { color: #b3261e; }

    .rechtstext { font-size: 5.7pt; line-height: 1.22; text-align: justify; color: #3a4654; }

    .unterschrift { width: 100%; margin-top: 26pt; border-collapse: collapse; page-break-inside: avoid; }
    .unterschrift td { width: 42%; text-align: center; font-size: 6.8pt; color: #3a4654; padding-top: 3pt; border-top: .8pt solid #1d2733; }
    .unterschrift td.leer { width: 16%; border-top: none; }

    /* ── Kamine ── */
    .uebersicht { width: 100%; border-collapse: collapse; margin-bottom: 4pt; }
    .uebersicht th { background: #e9eef5; color: #1f3b63; font-size: 6.6pt; text-align: left; padding: 2pt 5pt; border-bottom: .8pt solid #1f3b63; }
    .uebersicht td { font-size: 7pt; padding: 2pt 5pt; border-bottom: .5pt solid #d5dce5; }
    .kamin-kopf { margin-top: 10pt; background: #1f3b63; color: #fff; padding: 4pt 7pt; font-size: 9pt; font-weight: bold; page-break-after: avoid; }
    .kamin-kopf .erg { float: right; font-size: 8pt; padding: 0 5pt; }
    .kamin-kopf .erg-ok { background: #1e7d3c; }
    .kamin-kopf .erg-nok { background: #b3261e; }
    .kamin-kopf .erg-offen { background: #8a96a3; }
    .kamin-rahmen { border-left: 2pt solid #1f3b63; padding-left: 5pt; }

    .fuss { position: fixed; bottom: -9mm; left: 0; right: 0; font-size: 6pt; color: #8a96a3; border-top: .5pt solid #d5dce5; padding-top: 2pt; }
</style>
</head>
<body>

<div class="fuss">
    Technischer Bericht / Relazione tecnica · Nr. {{ $v($p->pruefung_nr) }} · {{ $anzahl }} {{ $anzahl === 1 ? 'Abgasanlage / sistema' : 'Abgasanlagen / sistemi' }}{{ $p->gebaeude?->codex ? ' · ' . $p->gebaeude->codex : '' }}
</div>

{{-- ═══ KOPF ═══ --}}
<table class="kopf">
    <tr>
        <td class="titel-zelle">
            <div class="titel">Technischer Bericht / Relazione tecnica descrittiva</div>
            <div class="untertitel">
                über die durchgeführten Arbeiten und Kontrollen der Abgasanlagen · dei lavori e controlli effettuati sul sistema di evacuazione fumi<br>
                D.LH vom 19. Mai 2009, Nr. 27, Art. 47 · D.P.P. 19 maggio 2009, n. 27, art. 47
            </div>
        </td>
        <td class="nr-zelle">
            <div class="nr-label">Überprüfung / Verifica Nr.</div>
            <div class="nr">{{ $v($p->pruefung_nr) }}</div>
            <div class="nr-label">Datum / data: <strong>{{ $d($p->datum) }}</strong></div>
        </td>
    </tr>
</table>

{{-- ═══ 1. GESAMTERGEBNIS + ÜBERSICHT ═══ --}}
<div class="titel-abschnitt"><span class="num">1</span> Ergebnis der Abgasanlagen / Risultato dei sistemi di evacuazione fumi</div>
<table class="banner">
    <tr>
        <td class="status {{ $geeignet === null ? 'status-offen' : ($geeignet ? 'status-ok' : 'status-nok') }}">
            {{ $geeignet === null ? '—' : ($geeignet ? '✔ ' : '✘ ') . $gesamt }}
        </td>
        <td class="info">
            Gesamtergebnis / risultato complessivo<br>
            Anzahl Abgasanlagen / n. sistemi: <strong>{{ $anzahl }}</strong>
        </td>
    </tr>
</table>
@if($anzahl > 1)
<table class="uebersicht">
    <tr>
        <th style="width:26%">Abgasanlage / sistema</th>
        <th>Typ / tipo</th>
        <th>Brennstoff / combustibile</th>
        <th style="width:20%">Ergebnis / risultato</th>
    </tr>
    @foreach($kamine as $i => $k)
    <tr>
        <td><strong>{{ $i + 1 }}</strong>{{ $k->bezeichnung ? ' – ' . $k->bezeichnung : '' }}</td>
        <td>{{ $v($k->kamin_typ) }}</td>
        <td>{{ $v($k->brennstoff) }}</td>
        <td class="{{ $farbe($k->ergebnis) }}"><strong>{{ $v($k->ergebnis) }}</strong></td>
    </tr>
    @endforeach
</table>
@endif

{{-- ═══ 2. ERKENNUNGSDATEN ═══ --}}
<div class="titel-abschnitt"><span class="num">2</span> Allgemeine Erkennungsdaten / Dati identificativi di carattere generale</div>
<table class="felder">
    <tr><td colspan="4" class="sub">2.1 Kaminkehrer / Spazzacamino che ha eseguito l'intervento</td></tr>
    <tr>
        <td class="l">Name / Nome</td><td class="w">{{ $v($p->kk_name) }}</td>
        <td class="l2">Anschrift / Indirizzo</td><td class="w">{{ $v($p->kk_anschrift) }}, {{ $v($p->kk_wohnort) }}</td>
    </tr>

    <tr><td colspan="4" class="sub">2.2 Standort / Ubicazione dell'intervento</td></tr>
    <tr>
        <td class="l">Name / Nome</td><td class="w">{{ $v($p->st_name) }}</td>
        <td class="l2">Anschrift / Indirizzo</td><td class="w">{{ $v($p->st_anschrift) }}, {{ $v($p->st_wohnort) }}</td>
    </tr>
    <tr>
        <td class="l">Bauparzelle / p.ed.</td><td class="w">{!! $nl($p->st_bauparzelle) !!}</td>
        <td class="l2">Baukonzession / conc. edilizia</td><td class="w">{!! $nl($p->st_baukonzession) !!}</td>
    </tr>
    @if($p->st_beschreibung)
    <tr><td class="l">Beschreibung / descrizione</td><td colspan="3" class="text">{!! $nl($p->st_beschreibung) !!}</td></tr>
    @endif

    <tr><td colspan="4" class="sub">2.3 Besitzer / Proprietario dell'impianto</td></tr>
    <tr>
        <td class="l">Name / Nome</td><td class="w">{{ $v($p->bes_name) }}</td>
        <td class="l2">Anschrift / Indirizzo</td><td class="w">{{ $v($p->bes_anschrift) }}, {{ $v($p->bes_wohnort) }}</td>
    </tr>
</table>

{{-- ═══ PRO KAMIN: 1 · 3 · 4 ═══ --}}
@foreach($kamine as $i => $k)
    @php $kGeeignet = $k->ergebnis ? $k->istGeeignet() : null; @endphp

    <div class="kamin-kopf">
        <span class="erg {{ $kGeeignet === null ? 'erg-offen' : ($kGeeignet ? 'erg-ok' : 'erg-nok') }}">
            {{ $kGeeignet === null ? 'offen / aperto' : $k->ergebnis }}
        </span>
        Abgasanlage / sistema {{ $i + 1 }} von / di {{ $anzahl }}{{ $k->bezeichnung ? ' – ' . $k->bezeichnung : '' }}
    </div>

    <div class="kamin-rahmen">
    <table class="felder">
        @if($k->ergebnis_bemerkung)
        <tr><td class="l">1.1 Bemerkung zum Ergebnis / descrizione</td><td colspan="3" class="text">{!! $nl($k->ergebnis_bemerkung) !!}</td></tr>
        @endif

        <tr><td colspan="4" class="sub">3.1 Angeschlossenes Gerät / Apparecchio raccordato</td></tr>
        <tr>
            <td class="l">Anzahl Geräte / n. apparecchi</td><td class="w">{{ $v($k->geraet_anzahl) }}</td>
            <td class="l2">Leistung / potenzialità</td><td class="w">{{ $einheit($k->geraet_leistung_kw, 'kW') }}</td>
        </tr>
        <tr>
            <td class="l">Brennstoff / combustibile</td><td class="w">{{ $v($k->brennstoff) }}</td>
            <td class="l2">Typ / tipo</td><td class="w">{{ $v($k->geraet_typ) }}</td>
        </tr>
        <tr><td class="l">Verwendung / utilizzo</td><td class="w" colspan="3">{{ $v($k->verwendung) }}</td></tr>

        <tr><td colspan="4" class="sub">3.2 Abgasanlage / Sistema di evacuazione fumi</td></tr>
        <tr>
            <td class="l">Zustand / stato</td><td class="w">{{ $v($k->kamin_zustand) }}</td>
            <td class="l2">Typ / tipo</td><td class="w">{{ $v($k->kamin_typ) }}</td>
        </tr>
        <tr><td class="l">Angewandte Norm / normativa</td><td class="w" colspan="3">{{ $v($k->norm) }}</td></tr>
        <tr>
            <td class="l">Länge / lunghezza</td><td class="w">{{ $einheit($k->laenge_m, 'm') }}</td>
            <td class="l2">Durchmesser / diametro</td><td class="w">{{ $einheit($k->durchmesser_mm, 'mm') }}</td>
        </tr>
        @if($k->kamin_bemerkung)
        <tr><td class="l">Bemerkung / annotazione</td><td colspan="3" class="text">{!! $nl($k->kamin_bemerkung) !!}</td></tr>
        @endif

        <tr><td colspan="4" class="sub">3.3 Material / Materiale del camino</td></tr>
        <tr>
            <td class="l">Innere Schicht / parete interna</td><td class="w">{{ $v($k->mat_innen) }}</td>
            <td class="l2">Äußere Schicht / parete esterna</td><td class="w">{{ $v($k->mat_aussen) }}</td>
        </tr>
        <tr><td class="l">Isolierung / isolamento</td><td class="w" colspan="3">{{ $v($k->mat_isolierung) }}</td></tr>
        @if($k->mat_bemerkung)
        <tr><td class="l">Bemerkung / annotazione</td><td colspan="3" class="text">{!! $nl($k->mat_bemerkung) !!}</td></tr>
        @endif

        <tr><td colspan="4" class="sub">3.4 Installationsfirma / Installatore del camino</td></tr>
        <tr><td class="l">Name / Nome</td><td class="w" colspan="3">{{ $v($k->inst_name) }}</td></tr>

        <tr><td colspan="4" class="sub">3.5 Konformitätserklärung Kamin / Dichiarazione di conformità camino</td></tr>
        <tr>
            <td class="l">Vorhanden / presente</td><td class="w {{ $farbe($k->konf_kamin_vorhanden) }}">{{ $v($k->konf_kamin_vorhanden) }}</td>
            <td class="l2">Nr. / n. · Datum / data</td><td class="w">{{ $v($k->konf_kamin_nr) }}{{ $k->konf_kamin_nr && $k->konf_kamin_datum ? ' · ' : '' }}{{ $d($k->konf_kamin_datum) }}</td>
        </tr>
        <tr><td class="l">ausgestellt von / rilasciata da</td><td class="w" colspan="3">{{ $v($k->konf_kamin_von) }}</td></tr>

        <tr><td colspan="4" class="sub">3.6 Konformitätserklärung Feuerstätte / Dichiarazione di conformità impianto</td></tr>
        <tr>
            <td class="l">Vorhanden / presente</td><td class="w {{ $farbe($k->konf_geraet_vorhanden) }}">{{ $v($k->konf_geraet_vorhanden) }}</td>
            <td class="l2">Nr. / n. · Datum / data</td><td class="w">{{ $v($k->konf_geraet_nr) }}{{ $k->konf_geraet_nr && $k->konf_geraet_datum ? ' · ' : '' }}{{ $d($k->konf_geraet_datum) }}</td>
        </tr>
        <tr><td class="l">ausgestellt von / rilasciata da</td><td class="w" colspan="3">{{ $v($k->konf_geraet_von) }}</td></tr>

        <tr><td colspan="4" class="sub">3.7 Zulassung / Caratteristiche della certificazione</td></tr>
        <tr>
            <td class="l">max. Durchschnittstemp. / temp. media mass.</td><td class="w">{{ $einheit($k->zul_temp_c, '°C') }}</td>
            <td class="l2">Betriebsweise / funzione</td><td class="w">{{ $v($k->zul_betriebsweise) }}</td>
        </tr>
        <tr>
            <td class="l">Abstand brennb. Material / distanza mat. comb.</td><td class="w">{{ $einheit($k->zul_abstand_mm, 'mm') }}</td>
            <td class="l2">Ausbrandsicher / resist. al fuoco</td><td class="w {{ $farbe($k->zul_ausbrandsicher) }}">{{ $v($k->zul_ausbrandsicher) }}</td>
        </tr>
        <tr>
            <td class="l">Kondensatbeständig / resist. all'umido</td><td class="w">{{ $v($k->zul_kondensat) }}</td>
            <td class="l2">Kennzeichnung / designazione</td><td class="w">{{ $v($k->zul_kennzeichnung) }}</td>
        </tr>

        <tr><td colspan="4" class="sub">4.1 Ergebnisse der Überprüfung / Risultati del controllo</td></tr>
        <tr>
            <td class="l">Strukturelle Eigenschaften / caratt. strutturali</td><td class="w {{ $farbe($k->erg_struktur) }}">{{ $v($k->erg_struktur) }}</td>
            <td class="l2">Zuluft / aerazione</td><td class="w {{ $farbe($k->erg_zuluft) }}">{{ $v($k->erg_zuluft) }}</td>
        </tr>
        <tr>
            <td class="l">Dichtheit / tenuta</td><td class="w {{ $farbe($k->erg_dichtheit) }}">{{ $v($k->erg_dichtheit) }}</td>
            <td class="l2">Innenbeschau / videoispezione</td><td class="w {{ $farbe($k->erg_innenbeschau) }}">{{ $v($k->erg_innenbeschau) }}</td>
        </tr>
        <tr>
            <td class="l">Absturzsicherung Dach / dispositivi anticaduta</td><td class="w {{ $farbe($k->erg_sicherheit_dach) }}" colspan="3">{{ $v($k->erg_sicherheit_dach) }}</td>
        </tr>
        @if($k->erg_bemerkung)
        <tr><td class="l">Bemerkung / note</td><td colspan="3" class="text">{!! $nl($k->erg_bemerkung) !!}</td></tr>
        @endif
    </table>
    </div>
@endforeach

{{-- ═══ 5. PFLICHTEN ═══ --}}
<div class="titel-abschnitt"><span class="num">5</span> Pflichten des Eigentümers / Obblighi del proprietario</div>
<table class="felder">
    <tr>
        <td class="rechtstext" style="width:50%; border-right:.5pt solid #d5dce5;">
            <strong>LG vom 25. Februar 2008, Nr. 1 – Art. 41.</strong> Jeder Gebäudeeigentümer, Mieter oder Hausverwalter ist verpflichtet, die Kehrobjekte regelmäßig von einem befähigten Kaminkehrunternehmen reinigen und überprüfen zu lassen.
            <strong>D.LH vom 19. Mai 2009, Nr. 27 – Art. 13</strong> (Pflichten des Auftraggebers bzw. des Eigentümers): Der Eigentümer der Anlage sorgt für alle Maßnahmen zur Erhaltung der von den einschlägigen Rechtsvorschriften vorgeschriebenen Sicherheitsmerkmale und hält sich an die Gebrauchs- und Wartungsanweisungen des Installationsunternehmens und der Hersteller der Anlagenkomponenten. Liefer- oder Vertriebsunternehmen haften für die von ihnen installierten oder verwalteten Anlagenteile bzw. Komponenten.
            <strong>Art. 47</strong> (Abnahme der Abgasanlage): Alle neu gebauten, umgebauten, sanierten und noch nicht benutzten Abgas- und Zuluftanlagen müssen vom Kaminkehrer oder von der Kaminkehrerin vor der Benützung auf ihre Tauglichkeit überprüft werden. Das entsprechende Abnahmeprotokoll muss dem Eigentümer der Anlage und der zuständigen Gemeinde übermittelt werden. Dasselbe gilt für Abgasanlagen, an welche Feuerstätten angeschlossen werden, deren Brennstoff geändert wird und die eine andere, über 20 Prozent höhere oder niedrigere Feuerleistung aufweisen oder durch die die Funktionsweise der Anlagen geändert wird.
        </td>
        <td class="rechtstext" style="width:50%">
            <strong>L.P. 25 febbraio 2008, n. 1 – Art. 41.</strong> Ogni proprietario di edificio, inquilino o amministratore è obbligato a fare pulire e controllare a intervalli regolari gli impianti di combustione da un'impresa di spazzacamino abilitata.
            <strong>D.P.P. 19 maggio 2009, n. 27 – Art. 13</strong> (Obblighi del committente o del proprietario): Il proprietario dell'impianto adotta le misure necessarie per conservarne le caratteristiche di sicurezza previste dalla normativa vigente in materia, tenendo conto delle istruzioni per l'uso e la manutenzione predisposte dall'impresa installatrice dell'impianto e dai fabbricanti delle apparecchiature installate. Resta ferma la responsabilità delle aziende fornitrici o distributrici, per le parti dell'impianto e delle relative componenti tecniche da loro installate o gestite.
            <strong>Art. 47</strong> (Collaudo del camino): Tutti i nuovi camini e prese d'aria per la combustione, quelli sottoposti a modifiche, quelli risanati e quelli non ancora utilizzati vanno controllati circa la loro idoneità dallo o dalla spazzacamino prima di essere messi in funzione. Il verbale di collaudo va consegnato al proprietario dell'impianto e al comune competente. Lo stesso vale per i camini collegati a generatori di calore per i quali viene utilizzato un combustibile differente e che presentano un cambio di potenzialità al focolare superiore o inferiore al 20 per cento o modificano la funzionalità dell'impianto.
        </td>
    </tr>
</table>

{{-- ═══ 6. ANLAGE ═══ --}}
@if($p->anlage_text)
<div class="titel-abschnitt"><span class="num">6</span> Anlage / Allegato</div>
<table class="felder">
    <tr><td class="text">{!! $nl($p->anlage_text) !!}</td></tr>
</table>
@endif

{{-- ═══ UNTERSCHRIFTEN ═══ --}}
<table class="unterschrift">
    <tr>
        <td>Kaminkehrer / Spazzacamino<br>{{ $v($p->kk_name) }} · {{ $d($p->datum) }}</td>
        <td class="leer"></td>
        <td>Unterschrift Betreiber<br>Firma responsabile dell'impianto</td>
    </tr>
</table>

</body>
</html>
