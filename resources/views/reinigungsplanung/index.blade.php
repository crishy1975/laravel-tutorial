{{-- ═══════════════════════════════════════════════════════════════
     ZIEL: resources/views/reinigungsplanung/index.blade.php
     Reinigungsplanung – Übersicht (Status, Intern, Monate, Nicht erreicht)
     ⭐ NEU: Button "Drucken" → Druckliste (route reinigungsplanung.drucken)
     ⭐ NEU: Tour-/Monat-Kombo in der Bulk-Leiste bleibt nach Neuladen erhalten
     ⭐ NEU: Filter "Rechnung" (Vorjahre ja, aktuelles Jahr nein)
     ⭐ NEU: Flag "aus Rechnungs-Suche ausblenden" (einzeln + Bulk)
     ⭐ NEU: F2 = aktuellen Monat bei ausgewählten Gebäuden setzen (Hinweis in der Bulk-Leiste)
     ⭐ NEU: Kalender-Knopf = Termin für dieses Gebäude erstellen (einzeln + Bulk, öffnet „Anfragen“)
     ═══════════════════════════════════════════════════════════════ --}}
@extends('layouts.app')

@section('title', 'Reinigungsplanung')

@section('content')
<style>
    @media (max-width: 575.98px) {
        .container-fluid { padding-left: 0.5rem; padding-right: 0.5rem; }
        .card-body { padding: 0.5rem; }
    }
    @media print { .no-print, .btn, button { display: none !important; } }

    /* ⭐ Status "Angekündigt" = Orange */
    .table-angekuendigt {
        --bs-table-color: #000;
        --bs-table-bg: #ffe0c2;
        --bs-table-border-color: #f0c9a3;
        --bs-table-striped-bg: #fbd7b4;
        --bs-table-striped-color: #000;
        --bs-table-active-bg: #f5cba3;
        --bs-table-active-color: #000;
        --bs-table-hover-bg: #f8d0a8;
        --bs-table-hover-color: #000;
        color: var(--bs-table-color);
        border-color: var(--bs-table-border-color);
    }
    /* Direkt auf die Zellen – unabhängig von Bootstrap-Version / table-striped */
    #reinigungsTable tbody tr.table-angekuendigt > td {
        background-color: #ffe0c2 !important;
        box-shadow: none !important;
        color: #000;
    }
    #reinigungsTable tbody tr.table-angekuendigt:hover > td {
        background-color: #f8d0a8 !important;
    }
    /* ⭐ Monate kompakt */
    .monate-anzeige {
        border: 0; background: transparent; padding: 2px; margin: 0;
        display: inline-flex; align-items: center; gap: 3px; flex-wrap: nowrap;
        border-radius: 6px; cursor: pointer; line-height: 1;
    }
    .monate-anzeige:hover { background: rgba(0,0,0,.05); }
    .monat-chip {
        display: inline-block;
        font-size: .7rem; font-weight: 600;
        padding: 3px 6px; border-radius: 4px;
        background: #e9ecef; color: #495057;
    }
    .monat-chip.jetzt { background: #0d6efd; color: #fff; }
    .monate-leer { color: #adb5bd; padding: 0 4px; }
    .monat-strip { display: inline-flex; gap: 2px; align-items: flex-end; }
    .monat-strip i { display: block; width: 5px; height: 12px; border-radius: 2px; background: #e9ecef; }
    .monat-strip i.on { background: #6c757d; }
    .monat-strip i.jetzt { outline: 1px solid #0d6efd; outline-offset: 1px; }
    .monat-strip i.on.jetzt { background: #0d6efd; }

    /* ⭐ Telefonnummer unter Kontakt-Buttons */
    .kontakt-nr {
        display: block;
        margin-top: 3px;
        font-size: .8rem;
        color: #495057;
        text-decoration: none;
        white-space: nowrap;
        font-variant-numeric: tabular-nums;
    }
    .kontakt-nr i { color: #6c757d; font-size: .75rem; }
    .kontakt-nr:hover { color: #0d6efd; text-decoration: underline; }

    /* ⭐ Adresse */
    .adr-strasse { line-height: 1.25; }
    .adr-ort     { font-size: .8rem; color: #6c757d; line-height: 1.25; }

    /* ⭐ Intern-Stepper  [ − | 3 | + ] */
    .intern-ctrl {
        display: inline-flex;
        align-items: stretch;
        height: 28px;
        border: 1px solid #ced4da;
        border-radius: 999px;
        background: #fff;
        overflow: hidden;
        white-space: nowrap;
        vertical-align: middle;
    }
    .intern-btn {
        border: 0;
        background: transparent;
        width: 28px;
        padding: 0;
        color: #6c757d;
        font-size: .9rem;
        line-height: 1;
        cursor: pointer;
        transition: background-color .12s, color .12s;
    }
    .intern-btn:hover  { background: #e9ecef; color: #212529; }
    .intern-btn:active { background: #dee2e6; }
    .intern-btn:disabled { opacity: .4; cursor: default; }
    .intern-wert {
        min-width: 2.4em;
        padding: 0 .4rem;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 600;
        font-variant-numeric: tabular-nums;
        color: #212529;
        border-left: 1px solid #e9ecef;
        border-right: 1px solid #e9ecef;
        transition: background-color .2s, color .2s;
    }
    .intern-wert.leer { color: #adb5bd; font-weight: 400; }
    .intern-wert.intern-geaendert { background: #fff3e6; color: #e8590c; }  /* geändert – Sortierung nach Neuladen */
    .intern-label { font-size: .75rem; color: #6c757d; }

    /* Auf Touch-Geräten etwas größer */
    @media (pointer: coarse) {
        .intern-ctrl { height: 32px; }
        .intern-btn  { width: 32px; }
    }

    .bg-angekuendigt-light { background-color: rgba(253, 126, 20, 0.15) !important; }
    .bg-orange     { background-color: #fd7e14 !important; color: #fff !important; }

    /* ⭐ Status "Nicht erreicht" (rot) und "Gemeldet" (violett) */
    .bg-nicht-erreicht { background-color: #dc3545 !important; color: #fff !important; }
    .bg-gemeldet       { background-color: #6f42c1 !important; color: #fff !important; }
    .bg-nicht-erreicht-light { background-color: rgba(220, 53, 69, 0.12) !important; }
    .bg-gemeldet-light       { background-color: rgba(111, 66, 193, 0.12) !important; }
    #reinigungsTable tbody tr.table-nicht-erreicht > td { background-color: #f8d7da !important; box-shadow: none !important; color: #000; }
    #reinigungsTable tbody tr.table-nicht-erreicht:hover > td { background-color: #f1c2c7 !important; }
    #reinigungsTable tbody tr.table-gemeldet > td { background-color: #e5dbf5 !important; box-shadow: none !important; color: #000; }
    #reinigungsTable tbody tr.table-gemeldet:hover > td { background-color: #d8c9ef !important; }
    .btn-nicht-erreicht { background: #dc3545; color: #fff; border-color: #dc3545; }
    .btn-nicht-erreicht:hover { background: #bb2d3b; color: #fff; }
    .text-orange   { color: #fd7e14 !important; }
    .border-orange { border-color: #fd7e14 !important; }
</style>
<div class="container-fluid py-2 py-md-4">
    {{-- Header --}}
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h4 h3-md mb-1">
                <i class="bi bi-calendar-check text-primary"></i>
                Reinigungsplanung
            </h1>
            <p class="text-muted mb-0 small">
                @if(!empty($filterDatum))
                    Reinigungen vom {{ \Carbon\Carbon::parse($filterDatum)->format('d.m.Y') }}
                    @if(!empty($filterPerson))
                        ({{ $users->firstWhere('id', $filterPerson)?->name ?? 'Unbekannt' }})
                    @endif
                @elseif(!empty($filterMonat))
                    {{ $monate[$filterMonat] }} {{ now()->year }}
                @else
                    Alle Monate
                @endif
            </p>
        </div>
        {{-- Desktop: Buttons --}}
        <div class="d-none d-md-flex gap-2">
            <button type="button" class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#modalVorlage">
                <i class="bi bi-chat-quote"></i> Nachricht-Vorlage
            </button>
            <a href="{{ route('reinigungsplanung.meldungen') }}" class="btn btn-outline-danger position-relative">
                <i class="bi bi-envelope-exclamation"></i> Meldungen Gemeinde
                @if($meldungenOffen > 0)
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">{{ $meldungenOffen }}</span>
                @endif
            </a>
            <a href="{{ route('reinigungsplanung.export', request()->query()) }}" class="btn btn-outline-secondary">
                <i class="bi bi-file-earmark-excel"></i> CSV
            </a>
            <a href="{{ route('reinigungsplanung.drucken') }}" target="_blank" class="btn btn-outline-secondary"
               title="Druckliste (aktueller Filter, alle Seiten)">
                <i class="bi bi-printer"></i> Drucken
            </a>
        </div>
        {{-- Mobile: Dropdown --}}
        <div class="dropdown d-md-none">
            <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="dropdown">
                <i class="bi bi-three-dots-vertical"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li>
                    <a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#modalVorlage">
                        <i class="bi bi-chat-quote"></i> Nachricht-Vorlage
                    </a>
                </li>
                <li>
                    <a class="dropdown-item" href="{{ route('reinigungsplanung.meldungen') }}">
                        <i class="bi bi-envelope-exclamation text-danger"></i> Meldungen Gemeinde
                        @if($meldungenOffen > 0)<span class="badge bg-danger ms-1">{{ $meldungenOffen }}</span>@endif
                    </a>
                </li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <a class="dropdown-item" href="{{ route('reinigungsplanung.export', request()->query()) }}">
                        <i class="bi bi-file-earmark-excel"></i> CSV Export
                    </a>
                </li>
                <li>
                    <a class="dropdown-item" href="{{ route('reinigungsplanung.drucken') }}" target="_blank">
                        <i class="bi bi-printer"></i> Druckliste
                    </a>
                </li>
            </ul>
        </div>
    </div>

    {{-- ⭐ NEU: Rückgängig nach dem Löschen --}}
    <div id="geloeschtBox" class="alert alert-warning py-2 mb-3 d-none no-print">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="me-auto"><i class="bi bi-trash"></i> <span id="geloeschtText"></span></span>
            <button type="button" class="btn btn-warning btn-sm" id="geloeschtRueckgaengig">
                <i class="bi bi-arrow-counterclockwise"></i> Rückgängig
            </button>
            <a href="{{ route('gebaeude.papierkorb') }}" class="btn btn-outline-secondary btn-sm">Gelöschte Gebäude</a>
        </div>
    </div>

    {{-- Aktive Vorlage Anzeige --}}
    <div id="vorlageAktivBox" class="alert alert-success py-2 mb-3 d-none">
        <div class="d-flex justify-content-between align-items-center">
            <div class="flex-grow-1 me-2">
                <i class="bi bi-lightning-charge"></i>
                <strong>Schnellversand aktiv</strong>
                <span class="d-none d-md-inline">–</span>
                <span id="vorlagePreview" class="small d-block d-md-inline"></span>
            </div>
            <div class="flex-shrink-0">
                <button type="button" class="btn btn-sm btn-outline-success me-1" data-bs-toggle="modal" data-bs-target="#modalVorlage">
                    <i class="bi bi-pencil"></i>
                </button>
                <button type="button" class="btn btn-sm btn-outline-danger" onclick="vorlageLoeschen()">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
        </div>
    </div>

    {{-- Statistik-Karten --}}
    <div class="row g-2 mb-3">
        <div class="col-3">
            <div class="card border-primary h-100">
                <div class="card-body text-center py-2 py-md-3">
                    <h2 class="h3 h2-md fw-bold text-primary mb-0">{{ $stats['gesamt'] }}</h2>
                    <small class="text-muted d-none d-sm-inline">Gesamt</small>
                    <small class="text-muted d-sm-none" style="font-size: 0.7rem;">Ges.</small>
                </div>
            </div>
        </div>
        <div class="col-3">
            <div class="card border-warning h-100">
                <div class="card-body text-center py-2 py-md-3">
                    <h2 class="h3 h2-md fw-bold text-warning mb-0">{{ $stats['offen'] }}</h2>
                    <small class="text-muted" style="font-size: 0.7rem;">Offen</small>
                </div>
            </div>
        </div>
        <div class="col-3">
            <div class="card border-orange h-100">
                <div class="card-body text-center py-2 py-md-3">
                    <h2 class="h3 h2-md fw-bold text-orange mb-0">{{ $stats['angekuendigt'] }}</h2>
                    <small class="text-muted d-none d-sm-inline">Angekündigt</small>
                    <small class="text-muted d-sm-none" style="font-size: 0.7rem;">Angek.</small>
                </div>
            </div>
        </div>
        <div class="col-3">
            <div class="card border-success h-100">
                <div class="card-body text-center py-2 py-md-3">
                    <h2 class="h3 h2-md fw-bold text-success mb-0">{{ $stats['erledigt'] }}</h2>
                    <small class="text-muted d-none d-sm-inline">Erledigt</small>
                    <small class="text-muted d-sm-none" style="font-size: 0.7rem;">Erl.</small>
                </div>
            </div>
        </div>
    </div>

    {{-- Filter-Karte --}}
    <div class="card shadow-sm mb-3">
        <div class="card-header bg-light py-2" 
             data-bs-toggle="collapse" 
             data-bs-target="#filterCollapse" 
             role="button"
             aria-expanded="true">
            <div class="d-flex justify-content-between align-items-center">
                <h6 class="mb-0">
                    <i class="bi bi-funnel"></i> Filter
                    @php
                        $activeFilters = collect([$filterCodex, $filterGebaeude, $filterMonat, $filterTour, $filterStatus, $filterDatum, $filterPerson, $filterRechnung, $filterMessung])->filter()->count();
                    @endphp
                    @if($activeFilters > 0)
                        <span class="badge bg-primary ms-1">{{ $activeFilters }}</span>
                    @endif
                </h6>
                <i class="bi bi-chevron-down d-md-none"></i>
            </div>
        </div>
        <div class="collapse show" id="filterCollapse">
            <div class="card-body py-2 py-md-3">
                <form method="GET" action="{{ route('reinigungsplanung.index') }}" id="filterForm">
                    <div class="row g-2">
                        {{-- Zeile 1: Datum, Person, Monat, Tour --}}
                        <div class="col-6 col-md-2">
                            <label for="datum" class="form-label small mb-1">Datum</label>
                            <input type="date" name="datum" id="datum" class="form-control form-control-sm" 
                                   value="{{ $filterDatum }}" onchange="this.form.submit()">
                        </div>
                        <div class="col-6 col-md-2">
                            <label for="person" class="form-label small mb-1">Wer</label>
                            <select name="person" id="person" class="form-select form-select-sm" onchange="this.form.submit()">
                                <option value="">Alle</option>
                                @foreach($users as $u)
                                    <option value="{{ $u->id }}" @selected($filterPerson == $u->id)>{{ $u->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6 col-md-2">
                            <label for="monat" class="form-label small mb-1">Monat</label>
                            <select name="monat" id="monat" class="form-select form-select-sm" onchange="this.form.submit()">
                                <option value="" @selected(empty($filterMonat))>Alle</option>
                                @foreach($monate as $num => $name)
                                    <option value="{{ $num }}" @selected($filterMonat == $num)>{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6 col-md-2">
                            <label for="tour" class="form-label small mb-1">Tour</label>
                            <select name="tour" id="tour" class="form-select form-select-sm" onchange="this.form.submit()">
                                <option value="">Alle</option>
                                @foreach($touren as $t)
                                    <option value="{{ $t->id }}" @selected($filterTour == $t->id)>{{ $t->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        {{-- Zeile 2: Codex, Gebäude, Status, Buttons --}}
                        <div class="col-6 col-md-1">
                            <label for="codex" class="form-label small mb-1">Codex</label>
                            <input type="text" name="codex" id="codex" class="form-control form-control-sm" 
                                   value="{{ $filterCodex }}" placeholder="z.B. gam">
                        </div>
                        <div class="col-6 col-md-2">
                            <label for="gebaeude" class="form-label small mb-1">Gebäude</label>
                            <input type="text" name="gebaeude" id="gebaeude" class="form-control form-control-sm" 
                                   value="{{ $filterGebaeude }}" placeholder="Name, Ort...">
                        </div>
                        <div class="col-6 col-md-auto">
                            <label for="status" class="form-label small mb-1">Status</label>
                            <select name="status" id="status" class="form-select form-select-sm" onchange="this.form.submit()">
                                <option value="" @selected($filterStatus == '')>Alle</option>
                                <option value="offen" @selected($filterStatus == 'offen')>Offen</option>
                                <option value="angekuendigt" @selected($filterStatus == 'angekuendigt')>Angekündigt</option>
                                <option value="nicht_erreicht" @selected($filterStatus == 'nicht_erreicht')>Nicht erreicht</option>
                                <option value="gemeldet" @selected($filterStatus == 'gemeldet')>Gemeldet</option>
                                <option value="erledigt" @selected($filterStatus == 'erledigt')>Erledigt</option>
                            </select>
                        </div>
                        {{-- ⭐ NEU: Rechnungs-Filter --}}
                        @php $rjahr = now()->year; @endphp
                        <div class="col-6 col-md-auto">
                            <label for="rechnung" class="form-label small mb-1">Rechnung</label>
                            <select name="rechnung" id="rechnung" class="form-select form-select-sm" onchange="this.form.submit()">
                                <option value="" @selected($filterRechnung == '')>Alle</option>
                                <option value="fehlt_aktuell" @selected($filterRechnung == 'fehlt_aktuell')>
                                    {{ $rjahr - 2 }}/{{ $rjahr - 1 }} ja, {{ $rjahr }} nein
                                </option>
                                <option value="ausgeblendet" @selected($filterRechnung == 'ausgeblendet')>
                                    Aus Suche ausgeblendet
                                </option>
                            </select>
                        </div>
                        {{-- ⭐ NEU: Messung heuer (verknüpfte Anlagen) --}}
                        <div class="col-6 col-md-auto">
                            <label for="messung" class="form-label small mb-1">Messung {{ $rjahr }}</label>
                            <select name="messung" id="messung" class="form-select form-select-sm" onchange="this.form.submit()">
                                <option value="" @selected($filterMessung == '')>Alle</option>
                                <option value="gemacht" @selected($filterMessung == 'gemacht')>Gemacht</option>
                                <option value="fehlt" @selected($filterMessung == 'fehlt')>Fehlt noch</option>
                                <option value="negativ" @selected($filterMessung == 'negativ')>Negativ</option>
                                <option value="ohne" @selected($filterMessung == 'ohne')>Keine Anlage verknüpft</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-auto d-flex align-items-end gap-1">
                            <button type="submit" class="btn btn-primary btn-sm flex-grow-1">
                                <i class="bi bi-search"></i>
                            </button>
                            @if($activeFilters > 0)
                                <a href="{{ route('reinigungsplanung.index', ['clear_filter' => 1]) }}" class="btn btn-outline-secondary btn-sm">
                                    <i class="bi bi-x-lg"></i>
                                </a>
                            @endif
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Ergebnis --}}
    <div class="card shadow-sm">
        <div class="card-header bg-light py-2 d-flex justify-content-between align-items-center">
            <h6 class="mb-0 small">
                <i class="bi bi-building"></i>
                {{ $gebaeude->total() }} Gebäude
            </h6>
            <div class="d-flex gap-1 flex-wrap justify-content-end">
                @if($stats['nicht_erreicht'] > 0)
                    <span class="badge bg-nicht-erreicht"><i class="bi bi-person-x"></i> {{ $stats['nicht_erreicht'] }} nicht erreicht</span>
                @endif
                @if($stats['gemeldet'] > 0)
                    <span class="badge bg-gemeldet"><i class="bi bi-envelope-check"></i> {{ $stats['gemeldet'] }} gemeldet</span>
                @endif
                @if($stats['angekuendigt'] > 0)
                    <span class="badge bg-orange"><i class="bi bi-megaphone"></i> {{ $stats['angekuendigt'] }} angekündigt</span>
                @endif
                @if($stats['offen'] > 0)
                    <span class="badge bg-warning text-dark">{{ $stats['offen'] }} offen</span>
                @elseif($stats['angekuendigt'] == 0)
                    <span class="badge bg-success"><i class="bi bi-check"></i> Alle erledigt</span>
                @endif
            </div>
        </div>

        @if($gebaeude->isEmpty())
            <div class="card-body text-center py-5">
                <i class="bi bi-inbox display-4 text-muted"></i>
                <p class="text-muted mt-2 mb-0">Keine Gebäude gefunden.</p>
            </div>
        @else
            {{-- Bulk-Aktionsleiste (erscheint bei Selektion) --}}
            <div id="bulkBar" class="alert alert-primary py-2 mb-2 d-none">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <strong class="small"><span id="bulkCount">0</span> ausgewählt</strong>

                    <div class="vr d-none d-sm-block"></div>

                    {{-- Tour setzen --}}
                    <div class="input-group input-group-sm" style="width: auto; max-width: 200px;">
                        <select id="bulkTourSelect" class="form-select form-select-sm">
                            <option value="">Tour wählen...</option>
                            @foreach($touren as $t)
                                <option value="{{ $t->id }}">{{ $t->name }}</option>
                            @endforeach
                            <option value="__neu__">➕ Neue Tour…</option>
                        </select>
                        <button type="button" class="btn btn-info btn-sm text-white" onclick="bulkAction('tour-set')" title="Tour zuweisen">
                            <i class="bi bi-signpost-2"></i>
                        </button>
                    </div>

                    {{-- Tour entfernen (nur wenn Tour gefiltert) --}}
                    @if($filterTour)
                        <button type="button" class="btn btn-outline-warning btn-sm" onclick="bulkAction('tour-remove')" title="Tour entfernen">
                            <i class="bi bi-signpost"></i>
                            <span class="d-none d-sm-inline">Tour entfernen</span>
                        </button>
                    @endif

                    {{-- Monat setzen/entfernen --}}
                    <div class="input-group input-group-sm" style="width: auto; max-width: 170px;">
                        <select id="bulkMonatSelect" class="form-select form-select-sm">
                            @if($filterMonat)
                                <option value="{{ $filterMonat }}">{{ $filterMonat }} (Filter)</option>
                            @else
                                <option value="">Monat...</option>
                            @endif
                            @for($mi = 1; $mi <= 12; $mi++)
                                @if($mi != $filterMonat)
                                    <option value="{{ $mi }}">{{ $mi }}</option>
                                @endif
                            @endfor
                        </select>
                        <button type="button" class="btn btn-success btn-sm" onclick="bulkAction('month-set')" title="Monat setzen (F2 = aktueller Monat)">
                            <i class="bi bi-calendar-plus"></i>
                        </button>
                        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="bulkAction('month-remove')" title="Monat entfernen">
                            <i class="bi bi-calendar-minus"></i>
                        </button>
                    </div>

                    {{-- ⭐ Hinweis Tastenkürzel --}}
                    <span class="small text-muted d-none d-md-inline" title="Setzt den aktuellen Monat bei allen ausgewählten Gebäuden">
                        <kbd>F2</kbd> = {{ $monate[now()->month] }} setzen
                    </span>

                    <div class="vr d-none d-sm-block"></div>

                    {{-- ⭐ Termin für alle ausgewählten Gebäude --}}
                    <button type="button" class="btn btn-primary btn-sm" onclick="bulkTermin()" title="Termin für die ausgewählten Gebäude erstellen">
                        <i class="bi bi-calendar-plus"></i>
                        <span class="d-none d-sm-inline">Termin</span>
                    </button>

                    {{-- ⭐ Nicht erreicht --}}
                    <div class="btn-group btn-group-sm">
                        <button type="button" class="btn btn-nicht-erreicht btn-sm" onclick="bulkNichtErreicht(true)" title="Als nicht erreicht markieren">
                            <i class="bi bi-person-x"></i>
                            <span class="d-none d-sm-inline">Nicht erreicht</span>
                        </button>
                        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="bulkNichtErreicht(false)" title="Markierung 'nicht erreicht' entfernen">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </button>
                    </div>

                    <div class="vr d-none d-sm-block"></div>

                    {{-- ⭐ Aus Rechnungs-Suche ausblenden (nur bei aktivem Rechnungs-Filter) --}}
                    @if($filterRechnung)
                        <div class="btn-group btn-group-sm">
                            <button type="button" class="btn btn-secondary btn-sm" onclick="bulkRechnungAusblenden(true)" title="Aus Rechnungs-Suche ausblenden">
                                <i class="bi bi-eye-slash"></i>
                                <span class="d-none d-sm-inline">Ausblenden</span>
                            </button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="bulkRechnungAusblenden(false)" title="Wieder in Rechnungs-Suche anzeigen">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>

                        <div class="vr d-none d-sm-block"></div>
                    @endif

                    {{-- Löschen --}}
                    <button type="button" class="btn btn-outline-danger btn-sm" onclick="bulkAction('delete')">
                        <i class="bi bi-trash"></i>
                        <span class="d-none d-sm-inline">Löschen</span>
                    </button>

                    @if($gebaeude->hasPages())
                        {{-- ⭐ Auswahl über alle Seiten --}}
                        <div id="bulkAlleSeitenHinweis" class="w-100 small d-none">
                            <i class="bi bi-info-circle"></i>
                            Alle <strong>{{ $gebaeude->count() }}</strong> Gebäude dieser Seite sind ausgewählt.
                            <a href="#" id="bulkAlleSeitenLink" class="fw-semibold">
                                Alle {{ $gebaeude->total() }} Gebäude auf allen Seiten auswählen
                            </a>
                        </div>
                        <div id="bulkAlleSeitenAktiv" class="w-100 small d-none">
                            <i class="bi bi-check2-all"></i>
                            <strong>Alle <span id="bulkAlleSeitenAnzahl">{{ $gebaeude->total() }}</span> Gebäude auf allen Seiten</strong> sind ausgewählt.
                            <a href="#" id="bulkAuswahlAufheben">Auswahl aufheben</a>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Desktop: Tabelle --}}
            <div class="table-responsive d-none d-lg-block">
                <table class="table table-hover table-striped mb-0" id="reinigungsTable">
                    <thead class="table-dark">
                        <tr>
                            <th style="width: 40px;" class="text-center">
                                <input type="checkbox" class="form-check-input" id="selectAllDesktop" title="Alle auswählen">
                            </th>
                            <th style="width: 90px;">Codex</th>
                            <th>Gebäude</th>
                            <th>Adresse</th>
                            <th style="width: 110px;" class="text-center">Intern</th>
                            <th style="width: 160px;">Kontakt</th>
                            <th style="width: 90px;">Tour</th>
                            <th style="width: 100px;">Monate</th>
                            <th>Bemerkung</th>
                            <th style="width: 100px;">Letzte</th>
                            <th style="width: 100px;">Nächste</th>
                            <th style="width: 90px;" class="text-center">Messung</th>
                            <th style="width: 90px;" class="text-center">Status</th>
                            <th style="width: 70px;"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($gebaeude as $g)
                            @php
                                $handyClean = $g->handy ? preg_replace('/[^0-9+]/', '', $g->handy) : null;
                                $telefonClean = $g->telefon ? preg_replace('/[^0-9+]/', '', $g->telefon) : null;
                                $anrufNr = $telefonClean ?: $handyClean;
                                $smsNr = $handyClean ?: $telefonClean;
                                $adresseEncoded = urlencode(trim("{$g->strasse} {$g->hausnummer}, {$g->plz} {$g->wohnort}"));
                            @endphp
                            <tr class="{{ $g->ist_erledigt ? 'table-success' : ($g->ist_gemeldet ? 'table-gemeldet' : ($g->ist_nicht_erreicht ? 'table-nicht-erreicht' : ($g->ist_angekuendigt ? 'table-angekuendigt' : ''))) }}">
                                <td class="text-center" onclick="event.stopPropagation()">
                                    <input type="checkbox" class="form-check-input bulk-check" value="{{ $g->id }}">
                                </td>
                                <td>
                                    <a href="{{ route('gebaeude.edit', $g->id) }}" class="text-decoration-none fw-bold">
                                        {{ $g->codex ?: '-' }}
                                    </a>
                                </td>
                                <td>{{ $g->gebaeude_name ?: '(kein Name)' }}@if($g->rechnung_suche_ausblenden)<i class="bi bi-eye-slash text-muted ms-1" title="Aus Rechnungs-Suche ausgeblendet"></i>@endif</td>
                                <td>
                                    <div class="adr-strasse">{{ trim($g->strasse . ' ' . $g->hausnummer) }}</div>
                                    @if($g->wohnort || $g->plz)
                                        <div class="adr-ort">{{ trim($g->plz . ' ' . $g->wohnort) }}</div>
                                    @endif
                                </td>
                                <td class="text-center">
                                    <div class="intern-ctrl" data-id="{{ $g->id }}">
                                        <button type="button" class="intern-btn" data-delta="-1" title="Intern −1" aria-label="Intern verringern">
                                            <i class="bi bi-dash"></i>
                                        </button>
                                        <span class="intern-wert {{ $g->intern ? '' : 'leer' }}">{{ $g->intern ?: '–' }}</span>
                                        <button type="button" class="intern-btn" data-delta="1" title="Intern +1" aria-label="Intern erhöhen">
                                            <i class="bi bi-plus"></i>
                                        </button>
                                    </div>
                                </td>
                                <td>
                                    <div class="btn-group btn-group-sm">
                                        @if($anrufNr)
                                            <a href="tel:{{ $anrufNr }}" class="btn btn-outline-primary" title="Anrufen">
                                                <i class="bi bi-telephone"></i>
                                            </a>
                                        @endif
                                        @if($smsNr)
                                            <button type="button" class="btn btn-outline-secondary schnell-sms" 
                                                    data-id="{{ $g->id }}" data-nummer="{{ $smsNr }}" title="SMS senden">
                                                <i class="bi bi-chat-dots"></i>
                                            </button>
                                            <button type="button" class="btn btn-outline-success schnell-whatsapp" 
                                                    data-id="{{ $g->id }}" data-nummer="{{ ltrim($smsNr, '+') }}" title="WhatsApp senden">
                                                <i class="bi bi-whatsapp"></i>
                                            </button>
                                        @endif
                                        @if($adresseEncoded)
                                            <a href="https://maps.google.com/?q={{ $adresseEncoded }}" target="_blank" class="btn btn-outline-dark" title="Maps">
                                                <i class="bi bi-geo-alt"></i>
                                            </a>
                                        @endif
                                        <a href="{{ url('/terminanfragen') }}?gebaeude={{ $g->id }}" class="btn btn-outline-primary" title="Termin erstellen">
                                            <i class="bi bi-calendar-plus"></i>
                                        </a>
                                    </div>
                                    @if($g->handy || $g->telefon)
                                        <a href="tel:{{ $handyClean ?: $telefonClean }}" class="kontakt-nr">
                                            <i class="bi {{ $g->handy ? 'bi-phone' : 'bi-telephone' }}"></i>
                                            {{ $g->handy ?: $g->telefon }}
                                        </a>
                                    @endif
                                </td>
                                <td>
                                    @forelse($g->touren as $tour)
                                        <span class="badge bg-info text-dark">{{ $tour->name }}</span>
                                    @empty
                                        -
                                    @endforelse
                                </td>
                                <td>
                                    @include('reinigungsplanung.partials._monate', ['g' => $g])
                                </td>
                                <td class="small text-muted">{{ Str::limit($g->bemerkung, 40) }}</td>
                                <td>{{ $g->letzte_reinigung_datum?->format('d.m.Y') ?? '-' }}</td>
                                <td>{{ $g->naechste_faelligkeit?->format('d.m.Y') ?? '-' }}</td>
                                <td class="text-center">@include('reinigungsplanung.partials._messung', ['g' => $g])</td>
                                <td class="text-center">
                                    @if($g->ist_erledigt)
                                        <span class="badge bg-success"><i class="bi bi-check-lg"></i></span>
                                    @elseif($g->ist_gemeldet)
                                        <span class="badge bg-gemeldet" title="An Gemeinde gemeldet am {{ $g->gemeldet_am->format('d.m.Y H:i') }}">
                                            <i class="bi bi-envelope-check"></i> {{ $g->gemeldet_am->format('d.m.') }}
                                        </span>
                                    @elseif($g->ist_nicht_erreicht)
                                        <span class="badge bg-nicht-erreicht" title="Nicht erreicht seit {{ $g->nicht_erreicht_am->format('d.m.Y H:i') }}">
                                            <i class="bi bi-person-x"></i> Nicht err.
                                        </span>
                                    @elseif($g->ist_angekuendigt)
                                        <span class="badge bg-orange"
                                              title="Angekündigt am {{ $g->angekuendigt_am->format('d.m.Y H:i') }}">
                                            <i class="bi bi-megaphone"></i>
                                            {{ $g->angekuendigt_fuer?->format('d.m.') ?? 'Angek.' }}
                                        </span>
                                    @else
                                        <span class="badge bg-warning text-dark">Offen</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="d-flex gap-1">
                                        @if(!$g->ist_erledigt)
                                            <button type="button" class="btn btn-success btn-sm" 
                                                    data-bs-toggle="modal" data-bs-target="#modalErledigt{{ $g->id }}">
                                                <i class="bi bi-check-lg"></i>
                                            </button>
                                        @endif
                                        <div class="dropdown">
                                            <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="dropdown">
                                                <i class="bi bi-three-dots-vertical"></i>
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-end">
                                                <li>
                                                    <button type="button" class="dropdown-item btn-monate"
                                                            data-id="{{ $g->id }}"
                                                            data-codex="{{ $g->codex }}"
                                                            data-name="{{ $g->gebaeude_name }}"
                                                            data-bemerkung="{{ $g->bemerkung }}"
                                                data-intern="{{ $g->intern }}"
                                                            @for($mi = 1; $mi <= 12; $mi++) data-m{{ str_pad($mi, 2, '0', STR_PAD_LEFT) }}="{{ $g->{'m'.str_pad($mi, 2, '0', STR_PAD_LEFT)} ?? 0 }}" @endfor>
                                                        <i class="bi bi-pencil-square text-primary"></i> Bearbeiten
                                                    </button>
                                                </li>
                                                @unless($g->ist_erledigt)
                                                <li>
                                                    <button type="button" class="dropdown-item btn-nicht-erreicht-toggle"
                                                            data-id="{{ $g->id }}" data-aktiv="{{ ($g->ist_nicht_erreicht || $g->ist_gemeldet) ? 1 : 0 }}">
                                                        @if($g->ist_nicht_erreicht || $g->ist_gemeldet)
                                                            <i class="bi bi-arrow-counterclockwise text-muted"></i> „Nicht erreicht“ entfernen
                                                        @else
                                                            <i class="bi bi-person-x text-danger"></i> Nicht erreicht
                                                        @endif
                                                    </button>
                                                </li>
                                                <li>
                                                    <button type="button" class="dropdown-item btn-angekuendigt"
                                                            data-id="{{ $g->id }}" data-aktiv="{{ $g->ist_angekuendigt ? 1 : 0 }}">
                                                        @if($g->ist_angekuendigt)
                                                            <i class="bi bi-megaphone text-muted"></i> Ankündigung entfernen
                                                        @else
                                                            <i class="bi bi-megaphone text-orange"></i> Als angekündigt markieren
                                                        @endif
                                                    </button>
                                                </li>
                                                @endunless
                                                <li>
                                                    <button type="button" class="dropdown-item btn-rechnung-ausblenden"
                                                            data-id="{{ $g->id }}" data-aktiv="{{ $g->rechnung_suche_ausblenden ? 1 : 0 }}">
                                                        @if($g->rechnung_suche_ausblenden)
                                                            <i class="bi bi-eye text-muted"></i> In Rechnungs-Suche wieder anzeigen
                                                        @else
                                                            <i class="bi bi-eye-slash text-secondary"></i> Aus Rechnungs-Suche ausblenden
                                                        @endif
                                                    </button>
                                                </li>
                                                <li><hr class="dropdown-divider"></li>
                                                <li>
                                                    <button type="button" class="dropdown-item text-danger btn-loeschen"
                                                            data-id="{{ $g->id }}"
                                                            data-codex="{{ $g->codex }}"
                                                            data-name="{{ $g->gebaeude_name }}">
                                                        <i class="bi bi-trash"></i> Löschen
                                                    </button>
                                                </li>
                                            </ul>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Mobile: Card-Liste --}}
            <div class="d-lg-none">
                @foreach($gebaeude as $g)
                    @php
                        $handyClean = $g->handy ? preg_replace('/[^0-9+]/', '', $g->handy) : null;
                        $telefonClean = $g->telefon ? preg_replace('/[^0-9+]/', '', $g->telefon) : null;
                        $anrufNr = $telefonClean ?: $handyClean;
                        $smsNr = $handyClean ?: $telefonClean;
                        $adresseEncoded = urlencode(trim("{$g->strasse} {$g->hausnummer}, {$g->plz} {$g->wohnort}"));
                    @endphp
                    <div class="border-bottom {{ $g->ist_erledigt ? 'bg-success bg-opacity-10' : ($g->ist_gemeldet ? 'bg-gemeldet-light' : ($g->ist_nicht_erreicht ? 'bg-nicht-erreicht-light' : ($g->ist_angekuendigt ? 'bg-angekuendigt-light' : ''))) }} p-2">
                        <div class="d-flex justify-content-between align-items-start mb-1">
                            <div class="me-2 pt-1">
                                <input type="checkbox" class="form-check-input bulk-check" value="{{ $g->id }}">
                            </div>
                            <div class="flex-grow-1 min-width-0">
                                <a href="{{ route('gebaeude.edit', $g->id) }}" class="text-decoration-none">
                                    <span class="fw-bold text-primary">{{ $g->codex ?: '-' }}</span>
                                    <span class="text-dark">{{ Str::limit($g->gebaeude_name ?: '', 20) }}</span>@if($g->rechnung_suche_ausblenden)<i class="bi bi-eye-slash text-muted ms-1" title="Aus Rechnungs-Suche ausgeblendet"></i>@endif
                                </a>
                            </div>
                            <div class="flex-shrink-0 ms-2">
                                @if($g->ist_erledigt)
                                    <span class="badge bg-success"><i class="bi bi-check-lg"></i></span>
                                @elseif($g->ist_gemeldet)
                                        <span class="badge bg-gemeldet" title="An Gemeinde gemeldet am {{ $g->gemeldet_am->format('d.m.Y H:i') }}">
                                            <i class="bi bi-envelope-check"></i> {{ $g->gemeldet_am->format('d.m.') }}
                                        </span>
                                    @elseif($g->ist_nicht_erreicht)
                                        <span class="badge bg-nicht-erreicht" title="Nicht erreicht seit {{ $g->nicht_erreicht_am->format('d.m.Y H:i') }}">
                                            <i class="bi bi-person-x"></i> Nicht err.
                                        </span>
                                    @elseif($g->ist_angekuendigt)
                                    <span class="badge bg-orange"
                                          title="Angekündigt am {{ $g->angekuendigt_am->format('d.m.Y H:i') }}">
                                        <i class="bi bi-megaphone"></i>
                                        {{ $g->angekuendigt_fuer?->format('d.m.') ?? 'Angek.' }}
                                    </span>
                                @else
                                    <span class="badge bg-warning text-dark">Offen</span>
                                @endif
                            </div>
                        </div>

                        <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                            <div class="min-width-0">
                                <div class="adr-strasse small">{{ trim($g->strasse . ' ' . $g->hausnummer) }}</div>
                                @if($g->wohnort || $g->plz)
                                    <div class="adr-ort">{{ trim($g->plz . ' ' . $g->wohnort) }}</div>
                                @endif
                                @if($g->messung)
                                    <div class="small">Messung @include('reinigungsplanung.partials._messung', ['g' => $g])</div>
                                @endif
                                @if($g->handy || $g->telefon)
                                    <a href="tel:{{ $handyClean ?: $telefonClean }}" class="kontakt-nr">
                                        <i class="bi {{ $g->handy ? 'bi-phone' : 'bi-telephone' }}"></i>
                                        {{ $g->handy ?: $g->telefon }}
                                    </a>
                                @endif
                            </div>
                            <div class="d-flex align-items-center gap-1 flex-shrink-0">
                                <span class="intern-label">Int.</span>
                                <div class="intern-ctrl" data-id="{{ $g->id }}">
                                    <button type="button" class="intern-btn" data-delta="-1" aria-label="Intern verringern">
                                        <i class="bi bi-dash"></i>
                                    </button>
                                    <span class="intern-wert {{ $g->intern ? '' : 'leer' }}">{{ $g->intern ?: '–' }}</span>
                                    <button type="button" class="intern-btn" data-delta="1" aria-label="Intern erhöhen">
                                        <i class="bi bi-plus"></i>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex gap-1 mb-2">
                            @if($anrufNr)
                                <a href="tel:{{ $anrufNr }}" class="btn btn-outline-primary btn-sm py-1 px-2">
                                    <i class="bi bi-telephone"></i>
                                </a>
                            @endif
                            @if($smsNr)
                                <button type="button" class="btn btn-outline-secondary btn-sm py-1 px-2 schnell-sms"
                                        data-id="{{ $g->id }}" data-nummer="{{ $smsNr }}">
                                    <i class="bi bi-chat-dots"></i> SMS
                                </button>
                                <button type="button" class="btn btn-outline-success btn-sm py-1 px-2 schnell-whatsapp"
                                        data-id="{{ $g->id }}" data-nummer="{{ ltrim($smsNr, '+') }}">
                                    <i class="bi bi-whatsapp"></i> WA
                                </button>
                            @endif
                            @if($adresseEncoded)
                                <a href="https://maps.google.com/?q={{ $adresseEncoded }}" target="_blank" 
                                   class="btn btn-outline-dark btn-sm py-1 px-2">
                                    <i class="bi bi-geo-alt"></i>
                                </a>
                            @endif
                            <a href="{{ url('/terminanfragen') }}?gebaeude={{ $g->id }}" title="Termin erstellen" aria-label="Termin erstellen"
                               class="btn btn-outline-primary btn-sm py-1 px-2">
                                <i class="bi bi-calendar-plus"></i>
                            </a>
                            
                            @if(!$g->ist_erledigt)
                                <button type="button" class="btn btn-success btn-sm py-1 px-2 ms-auto"
                                        data-bs-toggle="modal" data-bs-target="#modalErledigt{{ $g->id }}">
                                    <i class="bi bi-check-lg"></i>
                                </button>
                            @endif
                            <div class="dropdown {{ $g->ist_erledigt ? 'ms-auto' : '' }}">
                                <button class="btn btn-outline-secondary btn-sm py-1 px-2" type="button" data-bs-toggle="dropdown">
                                    <i class="bi bi-three-dots-vertical"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end">
                                    <li>
                                        <button type="button" class="dropdown-item btn-monate"
                                                data-id="{{ $g->id }}"
                                                data-codex="{{ $g->codex }}"
                                                data-name="{{ $g->gebaeude_name }}"
                                                data-bemerkung="{{ $g->bemerkung }}"
                                                data-intern="{{ $g->intern }}"
                                                @for($mi = 1; $mi <= 12; $mi++) data-m{{ str_pad($mi, 2, '0', STR_PAD_LEFT) }}="{{ $g->{'m'.str_pad($mi, 2, '0', STR_PAD_LEFT)} ?? 0 }}" @endfor>
                                            <i class="bi bi-pencil-square text-primary"></i> Bearbeiten
                                        </button>
                                    </li>
                                    @unless($g->ist_erledigt)
                                                <li>
                                                    <button type="button" class="dropdown-item btn-nicht-erreicht-toggle"
                                                            data-id="{{ $g->id }}" data-aktiv="{{ ($g->ist_nicht_erreicht || $g->ist_gemeldet) ? 1 : 0 }}">
                                                        @if($g->ist_nicht_erreicht || $g->ist_gemeldet)
                                                            <i class="bi bi-arrow-counterclockwise text-muted"></i> „Nicht erreicht“ entfernen
                                                        @else
                                                            <i class="bi bi-person-x text-danger"></i> Nicht erreicht
                                                        @endif
                                                    </button>
                                                </li>
                                    <li>
                                        <button type="button" class="dropdown-item btn-angekuendigt"
                                                data-id="{{ $g->id }}" data-aktiv="{{ $g->ist_angekuendigt ? 1 : 0 }}">
                                            @if($g->ist_angekuendigt)
                                                <i class="bi bi-megaphone text-muted"></i> Ankündigung entfernen
                                            @else
                                                <i class="bi bi-megaphone text-orange"></i> Als angekündigt markieren
                                            @endif
                                        </button>
                                    </li>
                                    @endunless
                                                <li>
                                                    <button type="button" class="dropdown-item btn-rechnung-ausblenden"
                                                            data-id="{{ $g->id }}" data-aktiv="{{ $g->rechnung_suche_ausblenden ? 1 : 0 }}">
                                                        @if($g->rechnung_suche_ausblenden)
                                                            <i class="bi bi-eye text-muted"></i> In Rechnungs-Suche wieder anzeigen
                                                        @else
                                                            <i class="bi bi-eye-slash text-secondary"></i> Aus Rechnungs-Suche ausblenden
                                                        @endif
                                                    </button>
                                                </li>
                                    <li><hr class="dropdown-divider"></li>
                                    <li>
                                        <button type="button" class="dropdown-item text-danger btn-loeschen"
                                                data-id="{{ $g->id }}"
                                                data-codex="{{ $g->codex }}"
                                                data-name="{{ $g->gebaeude_name }}">
                                            <i class="bi bi-trash"></i> Löschen
                                        </button>
                                    </li>
                                </ul>
                            </div>
                        </div>

                        @if($g->bemerkung)
                            <div class="small text-muted fst-italic mb-1">
                                <i class="bi bi-sticky"></i> {{ Str::limit($g->bemerkung, 80) }}
                            </div>
                        @endif

                        <div class="small text-muted d-flex flex-wrap align-items-center gap-2">
                            <span>
                                Letzte: {{ $g->letzte_reinigung_datum?->format('d.m.Y') ?? '-' }}
                                · Nächste: {{ $g->naechste_faelligkeit?->format('d.m.Y') ?? '-' }}
                            </span>
                            <span class="ms-auto">
                                @include('reinigungsplanung.partials._monate', ['g' => $g])
                            </span>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Pagination --}}
    @if($gebaeude->hasPages())
        <div class="d-flex justify-content-center mt-3">
            {{ $gebaeude->links() }}
        </div>
    @endif
</div>

{{-- Modal: Nachrichten-Vorlage --}}
<div class="modal fade" id="modalVorlage" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-success text-white py-2">
                <h6 class="modal-title">
                    <i class="bi bi-chat-quote"></i> Nachrichten-Vorlage
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body py-3">
                
                {{-- Vorlage aus DB wählen --}}
                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label fw-bold mb-0">Gespeicherte Vorlage laden:</label>
                        <a href="{{ route('textvorschlaege.index') }}" class="small" target="_blank">
                            <i class="bi bi-gear"></i> Vorlagen verwalten
                        </a>
                    </div>
                    <select id="vorlageSelect" class="form-select" onchange="vorlageAusDbLaden()">
                        <option value="">-- Vorlage wählen --</option>
                        @foreach($nachrichtVorschlaege as $v)
                            <option value="{{ $v->id }}" data-text="{{ $v->text }}">
                                {{ $v->anzeige_name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <hr>

                {{-- Datum/Zeit --}}
                <div class="row g-2 mb-3">
                    <div class="col-4">
                        <label class="form-label small">📅 Datum</label>
                        <input type="date" id="vorlageDatum" class="form-control form-control-sm" 
                               value="{{ now()->format('Y-m-d') }}">
                    </div>
                    <div class="col-4">
                        <label class="form-label small">🕐 Von</label>
                        <input type="time" id="vorlageVon" class="form-control form-control-sm" value="09:00">
                    </div>
                    <div class="col-4">
                        <label class="form-label small">🕐 Bis</label>
                        <input type="time" id="vorlageBis" class="form-control form-control-sm" value="12:00">
                    </div>
                </div>

                {{-- Platzhalter einfügen --}}
                <div class="mb-2">
                    <label class="form-label small">Platzhalter einfügen:</label>
                    <div class="btn-group btn-group-sm flex-wrap">
                        <button type="button" class="btn btn-outline-info" onclick="einfuegenPlatzhalter('@{{DATUM}}')">
                            📅 Datum
                        </button>
                        <button type="button" class="btn btn-outline-info" onclick="einfuegenPlatzhalter('@{{VON}}')">
                            Von
                        </button>
                        <button type="button" class="btn btn-outline-info" onclick="einfuegenPlatzhalter('@{{BIS}}')">
                            Bis
                        </button>
                        <button type="button" class="btn btn-outline-info" onclick="einfuegenPlatzhalter('@{{ZEIT}}')">
                            Von-Bis
                        </button>
                    </div>
                </div>

                {{-- Nachricht Text --}}
                <div class="mb-3">
                    <label for="vorlageText" class="form-label fw-bold">Nachricht:</label>
                    <textarea class="form-control" id="vorlageText" rows="5" 
                              placeholder="Text eingeben (DE + IT)..."></textarea>
                </div>

                {{-- Vorschau --}}
                <div class="card bg-light">
                    <div class="card-header py-1">
                        <small class="fw-bold"><i class="bi bi-eye"></i> Vorschau:</small>
                    </div>
                    <div class="card-body py-2">
                        <pre id="vorlageVorschau" class="mb-0 small" style="white-space: pre-wrap; font-family: inherit;"></pre>
                    </div>
                </div>

                {{-- Als neue Vorlage speichern --}}
                <div class="mt-3 p-2 bg-light rounded">
                    <div class="d-flex gap-2 align-items-center">
                        <input type="text" id="vorlageTitel" class="form-control form-control-sm" 
                               placeholder="Titel für neue Vorlage..." style="max-width: 250px;">
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="vorlageInDbSpeichern()">
                            <i class="bi bi-plus-lg"></i> Als Vorlage speichern
                        </button>
                    </div>
                </div>

            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Abbrechen</button>
                <button type="button" class="btn btn-success" onclick="vorlageSpeichern()">
                    <i class="bi bi-lightning-charge"></i> Aktivieren
                </button>
            </div>
        </div>
    </div>
</div>

{{-- Modals: Reinigung erledigt --}}
@foreach($gebaeude->getCollection()->filter(fn($g) => !$g->ist_erledigt) as $g)
    <div class="modal fade" id="modalErledigt{{ $g->id }}" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="{{ route('reinigungsplanung.erledigt', $g->id) }}">
                    @csrf
                    <div class="modal-header bg-success text-white py-2">
                        <h6 class="modal-title">
                            <i class="bi bi-check-circle"></i> Reinigung eintragen
                        </h6>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body py-3">
                        <div class="alert alert-info py-2 mb-3">
                            <strong>{{ $g->codex }}</strong> - {{ $g->gebaeude_name ?: '(kein Name)' }}
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Mitarbeiter <span class="text-danger">*</span></label>
                            <select class="form-select" name="person_id" required>
                                @foreach($users as $user)
                                    <option value="{{ $user->id }}" @selected(Auth::id() == $user->id)>
                                        {{ $user->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Datum</label>
                            <input type="date" class="form-control" name="datum" 
                                   value="{{ now()->format('Y-m-d') }}" max="{{ now()->format('Y-m-d') }}">
                        </div>

                        <div class="mb-0">
                            <label class="form-label">Bemerkung</label>
                            <input type="text" class="form-control" name="bemerkung" maxlength="500">
                        </div>
                    </div>
                    <div class="modal-footer py-2">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Abbrechen</button>
                        <button type="submit" class="btn btn-success">
                            <i class="bi bi-check-lg"></i> Speichern
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endforeach

{{-- Modal: Gebäude bearbeiten (geteilt) --}}
<div class="modal fade" id="modalMonate" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white py-2">
                <h6 class="modal-title">
                    <i class="bi bi-pencil-square"></i> Gebäude bearbeiten
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body py-3">
                <div class="alert alert-info py-2 mb-3 small">
                    <strong id="monateCodex"></strong> – <span id="monateName"></span>
                </div>
                <input type="hidden" id="monateGebaeudeId">

                <label for="monateIntern" class="form-label small fw-bold mb-1">Intern</label>
                <input type="text" id="monateIntern" class="form-control form-control-sm mb-3" maxlength="20" placeholder="z.B. 3">

                <label class="form-label small fw-bold mb-1">Reinigungsmonate</label>
                <div class="row g-2 mb-2">
                    @php
                        $monatNamen = ['Jan','Feb','Mär','Apr','Mai','Jun','Jul','Aug','Sep','Okt','Nov','Dez'];
                    @endphp
                    @for($mi = 1; $mi <= 12; $mi++)
                        @php $mKey = 'm' . str_pad($mi, 2, '0', STR_PAD_LEFT); @endphp
                        <div class="col-4">
                            <div class="form-check">
                                <input class="form-check-input monat-check" type="checkbox" 
                                       id="check_{{ $mKey }}" data-field="{{ $mKey }}">
                                <label class="form-check-label small" for="check_{{ $mKey }}">
                                    {{ $monatNamen[$mi - 1] }}
                                </label>
                            </div>
                        </div>
                    @endfor
                </div>
                <div class="d-flex gap-1 mb-3">
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="monateAlleAn()">Alle</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="monateAlleAus()">Keine</button>
                </div>

                <label for="monateBemerkung" class="form-label small fw-bold mb-1">Bemerkung</label>
                <textarea id="monateBemerkung" class="form-control form-control-sm" rows="3"></textarea>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Abbrechen</button>
                <button type="button" class="btn btn-primary btn-sm" onclick="monateSpeichern()">
                    <i class="bi bi-check-lg"></i> Speichern
                </button>
            </div>
        </div>
    </div>
</div>

{{-- Modal: Löschen bestätigen (geteilt) --}}
<div class="modal fade" id="modalLoeschen" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white py-2">
                <h6 class="modal-title">
                    <i class="bi bi-exclamation-triangle"></i> Gebäude löschen
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body py-3">
                <p class="mb-2">Dieses Gebäude wirklich löschen?</p>
                <div class="alert alert-warning py-2 small">
                    <strong id="loeschenCodex"></strong> – <span id="loeschenName"></span>
                </div>
                <p class="small text-muted mb-0">Unter „Gelöschte Gebäude“ kannst du es wiederherstellen.</p>
                <input type="hidden" id="loeschenGebaeudeId">
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Abbrechen</button>
                <button type="button" class="btn btn-danger btn-sm" onclick="gebaeudeLoeschen()">
                    <i class="bi bi-trash"></i> Löschen
                </button>
            </div>
        </div>
    </div>
</div>

@endsection



@push('scripts')
<script>
const STORAGE_KEY = 'reinigung_nachricht_vorlage';
const CSRF_TOKEN = '{{ csrf_token() }}';

// Beim Laden
document.addEventListener('DOMContentLoaded', function() {
    vorlageAnzeigen();
    vorlageVorschauAktualisieren();
    
    ['vorlageText', 'vorlageDatum', 'vorlageVon', 'vorlageBis'].forEach(id => {
        document.getElementById(id)?.addEventListener('input', vorlageVorschauAktualisieren);
        document.getElementById(id)?.addEventListener('change', vorlageVorschauAktualisieren);
    });
});

// Vorlage aus DB-Dropdown laden
function vorlageAusDbLaden() {
    const select = document.getElementById('vorlageSelect');
    const option = select.options[select.selectedIndex];
    if (option && option.dataset.text) {
        document.getElementById('vorlageText').value = option.dataset.text;
        vorlageVorschauAktualisieren();
    }
}

// Platzhalter einfügen
function einfuegenPlatzhalter(ph) {
    const ta = document.getElementById('vorlageText');
    const start = ta.selectionStart;
    ta.value = ta.value.substring(0, start) + ph + ta.value.substring(ta.selectionEnd);
    ta.focus();
    ta.selectionStart = ta.selectionEnd = start + ph.length;
    vorlageVorschauAktualisieren();
}

// Vorschau aktualisieren
function vorlageVorschauAktualisieren() {
    const text = document.getElementById('vorlageText')?.value || '';
    document.getElementById('vorlageVorschau').textContent = platzhalterErsetzen(text) || '(Noch keine Nachricht)';
}

// Platzhalter ersetzen
function platzhalterErsetzen(text) {
    const datum = document.getElementById('vorlageDatum')?.value;
    const von = document.getElementById('vorlageVon')?.value;
    const bis = document.getElementById('vorlageBis')?.value;
    
    let datumStr = '';
    if (datum) {
        const d = new Date(datum);
        datumStr = d.toLocaleDateString('de-DE', {day: '2-digit', month: '2-digit', year: 'numeric'});
    }
    
    const vonStr = von?.substring(0, 5) || '';
    const bisStr = bis?.substring(0, 5) || '';
    const zeitStr = vonStr && bisStr ? `${vonStr} - ${bisStr}` : '';
    
    return text
        .replace(/\{\{DATUM\}\}/g, datumStr)
        .replace(/\{\{VON\}\}/g, vonStr)
        .replace(/\{\{BIS\}\}/g, bisStr)
        .replace(/\{\{ZEIT\}\}/g, zeitStr);
}

// Vorlage im Browser speichern (aktivieren)
function vorlageSpeichern() {
    const vorlage = {
        text: document.getElementById('vorlageText').value,
        datum: document.getElementById('vorlageDatum').value,
        von: document.getElementById('vorlageVon').value,
        bis: document.getElementById('vorlageBis').value
    };
    
    if (!vorlage.text.trim()) {
        alert('Bitte Nachricht eingeben!');
        return;
    }
    
    localStorage.setItem(STORAGE_KEY, JSON.stringify(vorlage));
    bootstrap.Modal.getInstance(document.getElementById('modalVorlage')).hide();
    vorlageAnzeigen();
}

// Vorlage in DB speichern (neue Vorlage)
function vorlageInDbSpeichern() {
    const text = document.getElementById('vorlageText').value;
    const titel = document.getElementById('vorlageTitel').value;
    
    if (!text.trim()) {
        alert('Bitte zuerst eine Nachricht eingeben!');
        return;
    }
    
    fetch('{{ route("textvorschlaege.api.store") }}', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': CSRF_TOKEN
        },
        body: JSON.stringify({
            kategorie: 'reinigung_nachricht',
            titel: titel || null,
            text: text
        })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            // Zum Dropdown hinzufügen
            const select = document.getElementById('vorlageSelect');
            const option = document.createElement('option');
            option.value = data.id;
            option.dataset.text = text;
            option.textContent = data.titel;
            select.appendChild(option);
            select.value = data.id;
            
            document.getElementById('vorlageTitel').value = '';
            alert('✅ ' + data.message);
        } else {
            alert('Fehler: ' + (data.message || 'Unbekannt'));
        }
    })
    .catch(err => {
        console.error(err);
        alert('Fehler beim Speichern!');
    });
}

// Vorlage anzeigen
function vorlageAnzeigen() {
    const gespeichert = localStorage.getItem(STORAGE_KEY);
    const box = document.getElementById('vorlageAktivBox');
    
    if (gespeichert) {
        const v = JSON.parse(gespeichert);
        const text = getNachrichtFertig(v);
        box.classList.remove('d-none');
        document.getElementById('vorlagePreview').textContent = text.substring(0, 60) + (text.length > 60 ? '...' : '');
        
        if (document.getElementById('vorlageText')) {
            document.getElementById('vorlageText').value = v.text;
            document.getElementById('vorlageDatum').value = v.datum;
            document.getElementById('vorlageVon').value = v.von;
            document.getElementById('vorlageBis').value = v.bis;
            vorlageVorschauAktualisieren();
        }
    } else {
        box.classList.add('d-none');
    }
}

// Fertige Nachricht
function getNachrichtFertig(v) {
    const d = new Date(v.datum);
    const datumStr = d.toLocaleDateString('de-DE', {day: '2-digit', month: '2-digit', year: 'numeric'});
    const vonStr = v.von?.substring(0, 5) || '';
    const bisStr = v.bis?.substring(0, 5) || '';
    const zeitStr = vonStr && bisStr ? `${vonStr} - ${bisStr}` : '';
    
    return v.text
        .replace(/\{\{DATUM\}\}/g, datumStr)
        .replace(/\{\{VON\}\}/g, vonStr)
        .replace(/\{\{BIS\}\}/g, bisStr)
        .replace(/\{\{ZEIT\}\}/g, zeitStr);
}

// Vorlage löschen
function vorlageLoeschen() {
    localStorage.removeItem(STORAGE_KEY);
    vorlageAnzeigen();
}

// Aktuelle Nachricht
function getAktuelleNachricht() {
    const g = localStorage.getItem(STORAGE_KEY);
    return g ? getNachrichtFertig(JSON.parse(g)) : null;
}

// ========== Angekündigt ==========
function getVorlageDatum() {
    try {
        const v = JSON.parse(localStorage.getItem(STORAGE_KEY) || 'null');
        return v?.datum || null;
    } catch (e) {
        return null;
    }
}

function setAngekuendigt(id, aktiv, termin, quelle) {
    return fetch('{{ url('/reinigungsplanung') }}/' + id + '/angekuendigt', {
        method: 'PATCH',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': CSRF_TOKEN,
            'Accept': 'application/json'
        },
        body: JSON.stringify({ angekuendigt: aktiv ? 1 : 0, termin: termin || null, quelle: quelle || 'manuell' }),
        credentials: 'same-origin',
        keepalive: true   // läuft weiter, auch wenn die SMS-App die Seite verlässt
    }).then(r => {
        if (!r.ok) throw new Error('HTTP ' + r.status);
    });
}

// Menüpunkt: Als angekündigt markieren / entfernen
document.querySelectorAll('.btn-angekuendigt').forEach(btn => {
    btn.addEventListener('click', function() {
        const aktiv = this.dataset.aktiv !== '1';
        setAngekuendigt(this.dataset.id, aktiv, aktiv ? getVorlageDatum() : null, 'manuell')
            .then(() => window.location.reload())
            .catch(err => alert('Fehler: ' + err.message));
    });
});

// SMS (markiert automatisch als angekündigt)
document.querySelectorAll('.schnell-sms').forEach(btn => {
    btn.addEventListener('click', function() {
        const nr = this.dataset.nummer;
        const msg = getAktuelleNachricht();
        
        if (!msg) {
            new bootstrap.Modal(document.getElementById('modalVorlage')).show();
            return;
        }

        if (this.dataset.id) {
            setAngekuendigt(this.dataset.id, true, getVorlageDatum(), 'sms').catch(console.error);
        }
        
        const isIOS = /iPad|iPhone|iPod/.test(navigator.userAgent);
        window.location.href = `sms:${nr}${isIOS ? '&' : '?'}body=${encodeURIComponent(msg)}`;
    });
});

// WhatsApp (markiert automatisch als angekündigt)
document.querySelectorAll('.schnell-whatsapp').forEach(btn => {
    btn.addEventListener('click', function() {
        const nr = this.dataset.nummer;
        const msg = getAktuelleNachricht();
        
        if (!msg) {
            new bootstrap.Modal(document.getElementById('modalVorlage')).show();
            return;
        }
        
        window.open(`https://wa.me/${nr}?text=${encodeURIComponent(msg)}`, '_blank');

        if (this.dataset.id) {
            setAngekuendigt(this.dataset.id, true, getVorlageDatum(), 'whatsapp')
                .then(() => window.location.reload())
                .catch(console.error);
        }
    });
});

// ========== ⭐ Nicht erreicht ==========
function setNichtErreicht(ids, aktiv) {
    return fetch('{{ route("reinigungsplanung.nichtErreicht") }}', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': CSRF_TOKEN,
            'Accept': 'application/json'
        },
        body: JSON.stringify({ ids: ids, aktiv: aktiv ? 1 : 0 }),
        credentials: 'same-origin'
    }).then(r => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); });
}

// Menüpunkt je Gebäude
document.querySelectorAll('.btn-nicht-erreicht-toggle').forEach(btn => {
    btn.addEventListener('click', function() {
        const aktiv = this.dataset.aktiv !== '1';
        if (!aktiv && !confirm('Markierung „nicht erreicht“ (und ggf. „gemeldet“) entfernen?')) return;
        setNichtErreicht([this.dataset.id], aktiv)
            .then(() => window.location.reload())
            .catch(err => alert('Fehler: ' + err.message));
    });
});

// Bulk-Leiste
// ========== ⭐ Aus Rechnungs-Suche ausblenden ==========
function setRechnungAusblenden(ids, aktiv) {
    return fetch('{{ route("reinigungsplanung.rechnungAusblenden") }}', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': CSRF_TOKEN,
            'Accept': 'application/json'
        },
        body: JSON.stringify({ ids: ids, aktiv: aktiv ? 1 : 0 }),
        credentials: 'same-origin'
    }).then(r => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); });
}

document.querySelectorAll('.btn-rechnung-ausblenden').forEach(btn => {
    btn.addEventListener('click', function() {
        const aktiv = this.dataset.aktiv !== '1';
        setRechnungAusblenden([this.dataset.id], aktiv)
            .then(() => window.location.reload())
            .catch(err => alert('Fehler: ' + err.message));
    });
});

function bulkRechnungAusblenden(aktiv) {
    var ids = getSelectedIds();
    if (ids.length === 0) return;
    var frage = aktiv
        ? ids.length + ' Gebäude aus der Rechnungs-Suche ausblenden?'
        : ids.length + ' Gebäude wieder in der Rechnungs-Suche anzeigen?';
    if (!confirm(frage)) return;
    setRechnungAusblenden(ids, aktiv)
        .then(() => window.location.reload())
        .catch(err => alert('Fehler: ' + err.message));
}

// ⭐ Ausgewählte Gebäude an das Terminformular übergeben
function bulkTermin() {
    var ids = getSelectedIds();
    if (ids.length === 0) return;
    if (ids.length > 100) {
        alert('Bitte höchstens 100 Gebäude auf einmal auswählen (jetzt ' + ids.length + ').');
        return;
    }
    window.location.href = '{{ url('/terminanfragen') }}?gebaeude=' + ids.join(',');
}

function bulkNichtErreicht(aktiv) {
    var ids = getSelectedIds();
    if (ids.length === 0) return;
    var frage = aktiv
        ? ids.length + ' Gebäude als „nicht erreicht“ markieren?'
        : 'Bei ' + ids.length + ' Gebäuden „nicht erreicht“ (und „gemeldet“) entfernen?';
    if (!confirm(frage)) return;
    setNichtErreicht(ids, aktiv)
        .then(() => window.location.reload())
        .catch(err => alert('Fehler: ' + err.message));
}

// ========== Intern ± schnell korrigieren ==========
document.addEventListener('click', function(ev) {
    const btn = ev.target.closest('.intern-btn');
    if (!btn) return;
    ev.preventDefault();

    const ctrl = btn.closest('.intern-ctrl');
    const id = ctrl?.dataset.id;
    if (!id) return;

    // Alle Buttons dieses Gebäudes kurz sperren (Doppelklick-Schutz)
    const alleBtns = document.querySelectorAll('.intern-ctrl[data-id="' + id + '"] .intern-btn');
    alleBtns.forEach(b => b.disabled = true);

    fetch('{{ url('/reinigungsplanung') }}/' + id + '/intern', {
        method: 'PATCH',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': CSRF_TOKEN,
            'Accept': 'application/json'
        },
        body: JSON.stringify({ delta: parseInt(btn.dataset.delta, 10) }),
        credentials: 'same-origin'
    })
    .then(r => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
    .then(data => {
        // Wert in Desktop + Mobile aktualisieren (ohne Neuladen)
        document.querySelectorAll('.intern-ctrl[data-id="' + id + '"] .intern-wert').forEach(el => {
            el.textContent = data.intern || '–';
            el.classList.toggle('leer', !data.intern);
            el.classList.add('intern-geaendert');
        });
        // Bearbeiten-Modal-Daten mitziehen
        document.querySelectorAll('.btn-monate[data-id="' + id + '"]').forEach(b => b.dataset.intern = data.intern || '');
    })
    .catch(err => alert('Fehler: ' + err.message))
    .finally(() => alleBtns.forEach(b => b.disabled = false));
});

// Filter
document.getElementById('filterForm')?.addEventListener('keypress', e => {
    if (e.key === 'Enter') { e.preventDefault(); e.target.form.submit(); }
});

// ⭐ Klick auf Monats-Anzeige → Bearbeiten-Modal dieses Gebäudes öffnen
document.addEventListener('click', function(ev) {
    var anz = ev.target.closest('.monate-anzeige');
    if (!anz) return;
    ev.preventDefault();
    document.querySelector('.btn-monate[data-id="' + anz.dataset.id + '"]')?.click();
});

// ========== Monate Modal ==========
document.querySelectorAll('.btn-monate').forEach(btn => {
    btn.addEventListener('click', function() {
        document.getElementById('monateGebaeudeId').value = this.dataset.id;
        document.getElementById('monateCodex').textContent = this.dataset.codex || '-';
        document.getElementById('monateName').textContent = this.dataset.name || '';
        document.getElementById('monateBemerkung').value = this.dataset.bemerkung || '';
        document.getElementById('monateIntern').value = this.dataset.intern || '';

        for (var mi = 1; mi <= 12; mi++) {
            var key = 'm' + String(mi).padStart(2, '0');
            var check = document.getElementById('check_' + key);
            if (check) check.checked = this.dataset[key] == '1';
        }

        new bootstrap.Modal(document.getElementById('modalMonate')).show();
    });
});

function monateAlleAn() {
    document.querySelectorAll('.monat-check').forEach(c => c.checked = true);
}

function monateAlleAus() {
    document.querySelectorAll('.monat-check').forEach(c => c.checked = false);
}

function monateSpeichern() {
    var id = document.getElementById('monateGebaeudeId').value;
    var data = {
        bemerkung: document.getElementById('monateBemerkung').value,
        intern: document.getElementById('monateIntern').value.trim() || null
    };
    document.querySelectorAll('.monat-check').forEach(function(c) {
        data[c.dataset.field] = c.checked ? 1 : 0;
    });

    var btn = document.querySelector('#modalMonate .btn-primary');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Speichern...';

    fetch('{{ url('/reinigungsplanung') }}/' + id + '/monate', {
        method: 'PATCH',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': CSRF_TOKEN,
            'Accept': 'application/json'
        },
        body: JSON.stringify(data),
        credentials: 'same-origin'
    }).then(function(response) {
        if (response.ok) {
            bootstrap.Modal.getInstance(document.getElementById('modalMonate')).hide();
            window.location.reload();
        } else {
            response.text().then(function(t) { alert('Fehler: ' + t); });
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-check-lg"></i> Speichern';
        }
    }).catch(function(err) {
        alert('Netzwerkfehler: ' + err.message);
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-check-lg"></i> Speichern';
    });
}

// ========== Löschen Modal ==========
document.querySelectorAll('.btn-loeschen').forEach(btn => {
    btn.addEventListener('click', function() {
        document.getElementById('loeschenCodex').textContent = this.dataset.codex || '-';
        document.getElementById('loeschenName').textContent = this.dataset.name || '';
        document.getElementById('loeschenGebaeudeId').value = this.dataset.id;
        new bootstrap.Modal(document.getElementById('modalLoeschen')).show();
    });
});

function gebaeudeLoeschen() {
    var id = document.getElementById('loeschenGebaeudeId').value;
    var btn = document.querySelector('#modalLoeschen .btn-danger');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Löschen...';

    fetch('{{ url('/gebaeude') }}/' + id, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': CSRF_TOKEN,
            'Accept': 'application/json'
        },
        body: JSON.stringify({_method: 'DELETE'}),
        credentials: 'same-origin'
    }).then(function(response) {
        if (response.ok || response.type === 'opaqueredirect' || response.status === 0) {
            bootstrap.Modal.getInstance(document.getElementById('modalLoeschen')).hide();
            geloeschteMerken([id]);
            window.location.reload();
        } else {
            response.text().then(function(t) { alert('Fehler: ' + t); });
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-trash"></i> Löschen';
        }
    }).catch(function(err) {
        alert('Netzwerkfehler: ' + err.message);
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-trash"></i> Löschen';
    });
}

// ========== Bulk-Selektion ==========
var bulkBar = document.getElementById('bulkBar');
var bulkCount = document.getElementById('bulkCount');
var selectAllDesktop = document.getElementById('selectAllDesktop');

// ⭐ Neue Tour direkt aus der Tour-Auswahl anlegen
document.getElementById('bulkTourSelect')?.addEventListener('change', function() {
    var select = this;
    if (select.value !== '__neu__') return;

    var name = (prompt('Name der neuen Tour:') || '').trim();
    if (!name) {
        select.value = '';
        return;
    }

    fetch('{{ route("reinigungsplanung.tourNeu") }}', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': CSRF_TOKEN,
            'Accept': 'application/json'
        },
        body: JSON.stringify({ name: name }),
        credentials: 'same-origin'
    })
    .then(r => r.json().then(d => { if (!r.ok) throw new Error(d.message || ('HTTP ' + r.status)); return d; }))
    .then(data => {
        var opt = select.querySelector('option[value="' + data.id + '"]');
        if (!opt) {
            opt = document.createElement('option');
            opt.value = data.id;
            opt.textContent = data.name;
            // vor "➕ Neue Tour…" einfügen
            select.insertBefore(opt, select.querySelector('option[value="__neu__"]'));
        }
        select.value = data.id;
        bulkAuswahlSpeichern();   // ⭐ neue Tour merken
        if (data.vorhanden) {
            alert('Tour "' + data.name + '" gibt es bereits – sie wurde ausgewählt.');
        }
    })
    .catch(err => {
        alert('Fehler: ' + err.message);
        select.value = '';
    });
});

// ⭐ Auswahl in den Kombos (Tour / Monat) nach dem Neuladen beibehalten
const BULK_AUSWAHL_KEY = 'reinigung_bulk_auswahl';

function bulkAuswahlSpeichern() {
    try {
        var t = document.getElementById('bulkTourSelect');
        var m = document.getElementById('bulkMonatSelect');
        localStorage.setItem(BULK_AUSWAHL_KEY, JSON.stringify({
            tour:  (t && t.value !== '__neu__') ? t.value : '',
            monat: m ? m.value : ''
        }));
    } catch (e) {}
}

(function bulkAuswahlWiederherstellen() {
    var s = {};
    try { s = JSON.parse(localStorage.getItem(BULK_AUSWAHL_KEY) || '{}') || {}; } catch (e) {}

    [['bulkTourSelect', s.tour], ['bulkMonatSelect', s.monat]].forEach(function (paar) {
        var sel = document.getElementById(paar[0]);
        var wert = paar[1];
        if (!sel || !wert) return;
        // nur setzen, wenn es die Option (noch) gibt – z.B. Tour gelöscht
        if (Array.from(sel.options).some(function (o) { return o.value === String(wert); })) {
            sel.value = wert;
        }
    });

    document.getElementById('bulkTourSelect')?.addEventListener('change', bulkAuswahlSpeichern);
    document.getElementById('bulkMonatSelect')?.addEventListener('change', bulkAuswahlSpeichern);
})();

// ⭐ Tastenkürzel F2: aktuellen Monat bei den ausgewählten Gebäuden setzen
const AKTUELLER_MONAT = {{ now()->month }};

document.addEventListener('keydown', function (e) {
    if (e.key !== 'F2' || e.altKey || e.ctrlKey || e.metaKey || e.shiftKey) return;
    e.preventDefault();

    // nicht, wenn gerade ein Dialog (Modal) offen ist
    if (document.querySelector('.modal.show')) return;

    if (getSelectedIds().length === 0) {
        alert('Bitte zuerst Gebäude auswählen (F2 setzt den aktuellen Monat).');
        return;
    }

    var monatSelect = document.getElementById('bulkMonatSelect');
    if (!monatSelect) return;
    monatSelect.value = String(AKTUELLER_MONAT);
    bulkAction('month-set');
});

// ⭐ Auswahl über alle Seiten: null = nur aktuelle Seite, sonst Array aller IDs
var alleSeitenIds = null;

// Jedes Gebäude hat 2 Checkboxen (Desktop-Tabelle + Mobile-Liste)
// → immer nur eindeutige IDs zählen
function getSelectedIds() {
    if (alleSeitenIds) return alleSeitenIds;
    return getPageSelectedIds();
}

function getPageSelectedIds() {
    return [...new Set(
        Array.from(document.querySelectorAll('.bulk-check:checked')).map(c => c.value)
    )];
}

function getAllIds() {
    return [...new Set(
        Array.from(document.querySelectorAll('.bulk-check')).map(c => c.value)
    )];
}

function updateBulkBar() {
    var count = getSelectedIds().length;
    if (bulkCount) bulkCount.textContent = count;
    if (bulkBar) {
        if (count > 0) {
            bulkBar.classList.remove('d-none');
        } else {
            bulkBar.classList.add('d-none');
        }
    }
    var pageCount = getPageSelectedIds().length;
    var allCount  = getAllIds().length;
    var seiteKomplett = allCount > 0 && pageCount === allCount;

    if (selectAllDesktop) {
        selectAllDesktop.checked = seiteKomplett;
        selectAllDesktop.indeterminate = pageCount > 0 && pageCount < allCount;
    }

    // Hinweis "alle Seiten auswählen" / "alle Seiten ausgewählt"
    var hinweis = document.getElementById('bulkAlleSeitenHinweis');
    var aktiv   = document.getElementById('bulkAlleSeitenAktiv');
    if (hinweis) hinweis.classList.toggle('d-none', !(seiteKomplett && !alleSeitenIds));
    if (aktiv)   aktiv.classList.toggle('d-none', !alleSeitenIds);
}

// Link: alle Gebäude auf allen Seiten auswählen (IDs vom Server holen)
document.getElementById('bulkAlleSeitenLink')?.addEventListener('click', function(e) {
    e.preventDefault();
    var link = this;
    link.classList.add('disabled');
    link.textContent = 'Lade…';

    fetch('{{ route("reinigungsplanung.ids") }}', {
        headers: { 'Accept': 'application/json' },
        credentials: 'same-origin'
    })
    .then(r => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
    .then(data => {
        alleSeitenIds = data.ids || [];
        var anz = document.getElementById('bulkAlleSeitenAnzahl');
        if (anz) anz.textContent = alleSeitenIds.length;
        updateBulkBar();
    })
    .catch(err => alert('Fehler: ' + err.message))
    .finally(() => {
        link.classList.remove('disabled');
        link.textContent = 'Alle {{ $gebaeude->total() }} Gebäude auf allen Seiten auswählen';
    });
});

// Link: Auswahl komplett aufheben
document.getElementById('bulkAuswahlAufheben')?.addEventListener('click', function(e) {
    e.preventDefault();
    alleSeitenIds = null;
    document.querySelectorAll('.bulk-check').forEach(c => c.checked = false);
    updateBulkBar();
});

document.querySelectorAll('.bulk-check').forEach(function(c) {
    c.addEventListener('change', function() {
        alleSeitenIds = null;   // manuelle Änderung → zurück auf Seiten-Auswahl
        // Zwilling (Desktop ↔ Mobile) mitziehen
        document.querySelectorAll('.bulk-check[value="' + this.value + '"]').forEach(function(t) {
            t.checked = c.checked;
        });
        updateBulkBar();
    });
});

if (selectAllDesktop) {
    selectAllDesktop.addEventListener('change', function() {
        alleSeitenIds = null;
        document.querySelectorAll('.bulk-check').forEach(function(c) {
            c.checked = selectAllDesktop.checked;
        });
        updateBulkBar();
    });
}

function bulkAction(action) {
    var ids = getSelectedIds();
    if (ids.length === 0) return;
    bulkAuswahlSpeichern();   // ⭐ Kombo-Auswahl für nach dem Neuladen merken

    var messages = {
        'delete': ids.length + ' Gebäude löschen? Sie lassen sich im Papierkorb wiederherstellen.',
        'tour-remove': 'Tour bei ' + ids.length + ' Gebäuden entfernen?',
        'tour-set': 'Tour bei ' + ids.length + ' Gebäuden setzen?',
        'month-set': 'Monat ' + (document.getElementById('bulkMonatSelect')?.value || '') + ' bei ' + ids.length + ' Gebäuden setzen?',
        'month-remove': 'Monat bei ' + ids.length + ' Gebäuden entfernen?'
    };

    var tourId = null;
    if (action === 'tour-set') {
        tourId = document.getElementById('bulkTourSelect').value;
        if (!tourId || tourId === '__neu__') {
            alert('Bitte eine Tour auswählen.');
            return;
        }
    }

    if (!confirm(messages[action] || 'Aktion ausführen?')) return;

    var body = { ids: ids, action: action };
    if (tourId) body.tour_id = tourId;
    body.filter_tour = '{{ $filterTour ?? "" }}';

    // Monat aus Dropdown lesen
    var monatSelect = document.getElementById('bulkMonatSelect');
    var monat = monatSelect ? monatSelect.value : '';
    body.monat = monat;

    if ((action === 'month-set' || action === 'month-remove') && !monat) {
        alert('Bitte einen Monat auswählen.');
        return;
    }

    fetch('{{ url('/reinigungsplanung/bulk-action') }}', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': CSRF_TOKEN,
            'Accept': 'application/json'
        },
        body: JSON.stringify(body),
        credentials: 'same-origin'
    }).then(function(response) {
        if (response.ok) {
            if (action === 'delete') geloeschteMerken(ids);
            window.location.reload();
        } else {
            response.text().then(function(t) { alert('Fehler: ' + t); });
        }
    }).catch(function(err) {
        alert('Netzwerkfehler: ' + err.message);
    });
}

// ⭐ NEU: Nach dem Löschen (Seite lädt neu) „Rückgängig“ anbieten
function geloeschteMerken(ids) {
    try { sessionStorage.setItem('gebaeude_geloescht', JSON.stringify(ids)); } catch (e) {}
}
(function() {
    var ids = null;
    try {
        ids = JSON.parse(sessionStorage.getItem('gebaeude_geloescht'));
        sessionStorage.removeItem('gebaeude_geloescht');
    } catch (e) {}
    if (!Array.isArray(ids) || ids.length === 0) return;

    var box = document.getElementById('geloeschtBox');
    var knopf = document.getElementById('geloeschtRueckgaengig');
    document.getElementById('geloeschtText').textContent = ids.length === 1 ? '1 Gebäude gelöscht.' : ids.length + ' Gebäude gelöscht.';
    box.classList.remove('d-none');

    knopf.addEventListener('click', function() {
        knopf.disabled = true;
        fetch('{{ route('gebaeude.papierkorb.wiederherstellen') }}', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN, 'Accept': 'application/json' },
            body: JSON.stringify({ ids: ids }),
            credentials: 'same-origin'
        }).then(function(response) {
            if (!response.ok) throw new Error('Status ' + response.status);
            window.location.reload();
        }).catch(function(err) {
            knopf.disabled = false;
            alert('Wiederherstellen fehlgeschlagen: ' + err.message);
        });
    });
})();
</script>
@endpush
