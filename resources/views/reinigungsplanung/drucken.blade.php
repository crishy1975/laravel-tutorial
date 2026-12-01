{{-- ═══════════════════════════════════════════════════════════════
     ZIEL: resources/views/reinigungsplanung/drucken.blade.php  (NEU)
     Reinigungsplanung – Druckliste (aktueller Filter + Sortierung)
     mit Platz für Korrekturen: Name, Intern, Handynummer
     ═══════════════════════════════════════════════════════════════ --}}
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Reinigungsplanung – Druckliste {{ now()->format('d.m.Y') }}</title>
<style>
    @page {
        size: A4 landscape;
        margin: 9mm 8mm 11mm 8mm;
        @bottom-left  { content: "Reinigungsplanung – gedruckt {{ now()->format('d.m.Y H:i') }}"; font: 7pt Arial, sans-serif; color: #777; }
        @bottom-right { content: "Seite " counter(page) " / " counter(pages); font: 7pt Arial, sans-serif; color: #777; }
    }

    * { box-sizing: border-box; }
    html, body { margin: 0; padding: 0; }
    body {
        font-family: Arial, Helvetica, sans-serif;
        font-size: 8.5pt;
        color: #000;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    /* ── Bildschirm: Werkzeugleiste + Papier-Optik ── */
    .toolbar {
        position: sticky; top: 0; z-index: 10;
        display: flex; gap: 8px; align-items: center; flex-wrap: wrap;
        padding: 8px 12px; background: #212529; color: #fff; font-size: 13px;
    }
    .toolbar button, .toolbar a {
        font: inherit; padding: 6px 14px; border-radius: 4px; border: 0;
        cursor: pointer; text-decoration: none;
    }
    .toolbar .btn-druck  { background: #0d6efd; color: #fff; }
    .toolbar .btn-zurueck { background: #6c757d; color: #fff; }
    .toolbar .info { margin-left: auto; opacity: .8; }
    @media screen {
        body { background: #e9ecef; }
        .blatt { background: #fff; max-width: 297mm; margin: 12px auto; padding: 8mm; box-shadow: 0 0 6px rgba(0,0,0,.2); }
    }
    @media print {
        .toolbar { display: none !important; }
    }

    /* ── Kopf ── */
    .kopf { display: flex; justify-content: space-between; align-items: flex-end;
            border-bottom: 1.2pt solid #000; padding-bottom: 2mm; margin-bottom: 2mm; }
    .kopf h1 { font-size: 13pt; margin: 0 0 1mm; }
    .kopf .filter { font-size: 8pt; }
    .kopf .filter span { display: inline-block; background: #eee; border: .5pt solid #bbb;
                         border-radius: 2px; padding: 0 1.5mm; margin-right: 1mm; }
    .kopf .rechts { text-align: right; font-size: 8pt; }
    .hinweis { font-size: 7.5pt; color: #555; margin-bottom: 2mm; }

    /* ── Tabelle ── */
    table { width: 100%; border-collapse: collapse; table-layout: fixed; }
    thead { display: table-header-group; }   /* Kopfzeile auf jeder Seite */
    tr    { break-inside: avoid; page-break-inside: avoid; }
    th {
        background: #e5e5e5; text-align: left; font-size: 7.5pt;
        text-transform: uppercase; letter-spacing: .02em;
        border: .6pt solid #888; padding: 1.2mm 1.5mm;
    }
    td { border: .6pt solid #999; padding: 1.2mm 1.5mm; vertical-align: top; overflow-wrap: anywhere; }
    tbody tr:nth-child(even) td { background: #fafafa; }

    .nr     { text-align: right; color: #777; }
    .fett   { font-weight: bold; }
    .klein  { font-size: 7.5pt; color: #444; }
    .leer   { color: #999; font-style: italic; }
    .mitte  { text-align: center; }

    /* Korrektur-Felder */
    .korr {
        margin-top: 1.5mm; height: 5mm;
        border-bottom: .7pt dotted #666;
        font-size: 6pt; color: #999; line-height: 5mm;
    }
    .korr-box {
        margin: 1.5mm auto 0; width: 12mm; height: 6mm;
        border: .7pt solid #666; border-radius: 1mm; background: #fff;
    }
    .bemerkung { white-space: pre-line; font-size: 7.5pt; }

    /* Status */
    .st { display: inline-block; font-size: 7.5pt; font-weight: bold;
          padding: .3mm 1.2mm; border-radius: 1mm; border: .6pt solid #000; white-space: nowrap; }
    .st-offen    { background: #fff3cd; }
    .st-angek    { background: #ffe0c2; }
    .st-nicht    { background: #f8d7da; }
    .st-gemeldet { background: #e5dbf5; }
    .st-erledigt { background: #d1e7dd; }

    .fuss { margin-top: 5mm; display: flex; gap: 15mm; font-size: 8pt; }
    .fuss div { flex: 1; border-top: .7pt solid #000; padding-top: 1mm; }
</style>
</head>
<body>

<div class="toolbar">
    <button type="button" class="btn-druck" onclick="window.print()">🖨 Drucken</button>
    <a href="{{ route('reinigungsplanung.index') }}" class="btn-zurueck">← Zurück</a>
    <span class="info">{{ $gebaeude->count() }} Gebäude · A4 quer</span>
</div>

<div class="blatt">
    <div class="kopf">
        <div>
            <h1>Reinigungsplanung – Liste</h1>
            <div class="filter">
                @forelse($filterText as $t)
                    <span>{{ $t }}</span>
                @empty
                    Alle Gebäude (kein Filter)
                @endforelse
            </div>
        </div>
        <div class="rechts">
            <strong>{{ $gebaeude->count() }}</strong> Gebäude<br>
            Stand: {{ now()->format('d.m.Y H:i') }}
        </div>
    </div>

    <div class="hinweis">
        Korrekturen bitte in die gepunkteten Linien (Name, Handy) bzw. in das Kästchen (Intern) eintragen.
    </div>

    @if($gebaeude->isEmpty())
        <p class="leer">Keine Gebäude gefunden.</p>
    @else
    <table>
        <colgroup>
            <col style="width: 7mm">    {{-- Nr --}}
            <col style="width: 19mm">   {{-- Codex --}}
            <col style="width: 45mm">   {{-- Gebäude --}}
            <col style="width: 45mm">   {{-- Adresse --}}
            <col style="width: 16mm">   {{-- Intern --}}
            <col style="width: 42mm">   {{-- Kontakt --}}
            <col>                       {{-- Bemerkung --}}
            <col style="width: 18mm">   {{-- Letzte --}}
            <col style="width: 22mm">   {{-- Status --}}
        </colgroup>
        <thead>
            <tr>
                <th class="nr">#</th>
                <th>Codex</th>
                <th>Gebäude</th>
                <th>Adresse</th>
                <th class="mitte">Intern</th>
                <th>Kontakt</th>
                <th>Bemerkung</th>
                <th>Letzte</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @foreach($gebaeude as $i => $g)
                @php
                    if ($g->ist_erledigt) {
                        $stKlasse = 'st-erledigt'; $stText = 'Erledigt';
                    } elseif ($g->ist_gemeldet) {
                        $stKlasse = 'st-gemeldet'; $stText = 'Gemeldet ' . $g->gemeldet_am?->format('d.m.');
                    } elseif ($g->ist_nicht_erreicht) {
                        $stKlasse = 'st-nicht'; $stText = 'Nicht erreicht';
                    } elseif ($g->ist_angekuendigt) {
                        $stKlasse = 'st-angek'; $stText = 'Angek. ' . ($g->angekuendigt_fuer?->format('d.m.') ?? '');
                    } else {
                        $stKlasse = 'st-offen'; $stText = 'Offen';
                    }
                @endphp
                <tr>
                    <td class="nr">{{ $i + 1 }}</td>
                    <td class="fett">{{ $g->codex ?: '–' }}</td>
                    <td>
                        <div class="fett">{{ $g->gebaeude_name ?: '(kein Name)' }}</div>
                        <div class="korr">neu:</div>
                    </td>
                    <td>
                        <div>{{ trim($g->strasse . ' ' . $g->hausnummer) ?: '–' }}</div>
                        @if($g->plz || $g->wohnort)
                            <div class="klein">{{ trim($g->plz . ' ' . $g->wohnort) }}</div>
                        @endif
                    </td>
                    <td class="mitte">
                        <div class="fett">{{ $g->intern ?: '–' }}</div>
                        <div class="korr-box"></div>
                    </td>
                    <td>
                        @if($g->handy)
                            <div>Handy: <strong>{{ $g->handy }}</strong></div>
                        @endif
                        @if($g->telefon)
                            <div class="klein">Tel.: {{ $g->telefon }}</div>
                        @endif
                        @if(!$g->handy && !$g->telefon)
                            <div class="leer">keine Nummer</div>
                        @endif
                        <div class="korr">Handy neu:</div>
                    </td>
                    <td class="bemerkung">{{ $g->bemerkung }}</td>
                    <td>{{ $g->letzte_reinigung_datum?->format('d.m.Y') ?? '–' }}</td>
                    <td><span class="st {{ $stKlasse }}">{{ $stText }}</span></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="fuss">
        <div>Kontrolliert von</div>
        <div>Datum</div>
        <div>Korrekturen übertragen am / von</div>
    </div>
    @endif
</div>

</body>
</html>
