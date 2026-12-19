{{-- resources/views/mahnungen/partials/hinweise.blade.php --}}
{{--
    Hinweis-Block Mahnwesen: Jede unbezahlte, überfällige Rechnung, die gerade
    NICHT automatisch gemahnt wird, erscheint hier mit Grund + Aktion.

    Einbinden (Mahn-Dashboard UND Haupt-Dashboard):
        @include('mahnungen.partials.hinweise')
--}}
@php
    $hb = $handlungsbedarf ?? app(\App\Services\MahnungService::class)->getHandlungsbedarf();
    $z  = $hb['zaehler'];
    $offen = $z['mahnbar'] + $z['entwuerfe'] + $z['unklar'] + $z['ohne_grund'];

    // ⭐ Rechnungsempfänger + Gebäude (Name + Codex) für die Listen
    $wer = function ($rechnung) {
        $g = $rechnung?->gebaeude;
        $attr  = $g ? $g->getAttributes() : [];   // robust, auch wenn eine Spalte nicht existiert
        $codex = $attr['codex'] ?? $attr['kodex'] ?? null;
        $gebaeude = $g ? trim(($attr['gebaeude_name'] ?? '') . ($codex ? " ({$codex})" : '')) : '';
        return [
            'kunde'    => $rechnung?->rechnungsempfaenger?->name ?: '–',
            'gebaeude' => $gebaeude ?: null,
        ];
    };
@endphp

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-bell"></i> <strong>Mahnwesen – Handlungsbedarf</strong></span>
        <span class="text-muted small">{{ $z['offen_gesamt'] }} unbezahlte überfällige Rechnungen</span>
    </div>
    <div class="card-body">

        @if ($offen === 0)
            <div class="alert alert-success mb-3">
                <i class="bi bi-check-circle"></i> Kein offener Handlungsbedarf – alle Mahnungen sind auf dem aktuellen Stand.
            </div>
        @endif

        {{-- 1. Mahnbar --}}
        @if ($z['mahnbar'] > 0)
            <div class="alert alert-warning d-flex justify-content-between align-items-center">
                <div>
                    <i class="bi bi-exclamation-circle"></i>
                    <strong>{{ $z['mahnbar'] }} Rechnung(en) sind jetzt mahnbar.</strong>
                </div>
                <a href="{{ route('mahnungen.mahnlauf') }}" class="btn btn-sm btn-warning">
                    <i class="bi bi-play-fill"></i> Mahnlauf starten
                </a>
            </div>
        @endif

        {{-- 2. Hängende Entwürfe --}}
        @if ($z['entwuerfe'] > 0)
            <div class="alert alert-{{ $z['entwuerfe_alt'] > 0 ? 'danger' : 'info' }}">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <i class="bi bi-hourglass-split"></i>
                        <strong>{{ $z['entwuerfe'] }} Mahnungs-Entwurf/Entwürfe nicht versendet</strong>
                        @if ($z['entwuerfe_alt'] > 0)
                            – davon {{ $z['entwuerfe_alt'] }} älter als 3 Tage. Diese Rechnungen werden blockiert!
                        @endif
                    </div>
                    <a href="{{ route('mahnungen.entwuerfe') }}" class="btn btn-sm btn-outline-dark">
                        <i class="bi bi-list-check"></i> Entwürfe prüfen
                    </a>
                </div>
                <ul class="mb-0 mt-2 small">
                    @foreach ($hb['entwuerfe']->take(5) as $m)
                        @php $w = $wer($m->rechnung); @endphp
                        <li class="mb-1">
                            <a href="{{ $m->rechnung ? route('rechnung.edit', $m->rechnung_id) : '#' }}">{{ \App\Services\MahnungService::rechnungsnummer($m->rechnung) }}</a>
                            – <strong>{{ $w['kunde'] }}</strong>
                            @if ($w['gebaeude'])
                                · <i class="bi bi-building"></i> {{ $w['gebaeude'] }}
                            @endif
                            <br>
                            <span class="text-muted">Stufe {{ $m->mahnstufe }}, seit {{ $m->alter_tage }} Tag(en):</span> {{ $m->hinweis }}
                        </li>
                    @endforeach
                    @if ($hb['entwuerfe']->count() > 5)
                        <li>… und {{ $hb['entwuerfe']->count() - 5 }} weitere</li>
                    @endif
                </ul>
            </div>
        @endif

        {{-- 3. Unklar: würden nie gemahnt --}}
        @if ($z['unklar'] > 0)
            <div class="alert alert-danger">
                <i class="bi bi-question-octagon"></i>
                <strong>{{ $z['unklar'] }} unbezahlte Rechnung(en) werden vom Mahnlauf nicht erfasst – bitte korrigieren:</strong>
                <ul class="mb-0 mt-2 small">
                    @foreach ($hb['unklar'] as $r)
                        @php $w = $wer($r); @endphp
                        <li class="mb-1">
                            <a href="{{ route('rechnung.edit', $r->id) }}">{{ \App\Services\MahnungService::rechnungsnummer($r) }}</a>
                            vom {{ $r->rechnungsdatum?->format('d.m.Y') }}
                            – <strong>{{ $w['kunde'] }}</strong>
                            @if ($w['gebaeude'])
                                · <i class="bi bi-building"></i> {{ $w['gebaeude'] }}
                            @endif
                            <br>
                            <span class="text-muted">{{ $r->hinweis }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- 4. Ausgeschlossen --}}
        @if ($z['ausgeschlossen'] > 0)
            <div class="alert alert-{{ $z['ohne_grund'] > 0 ? 'warning' : 'secondary' }}">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <i class="bi bi-slash-circle"></i>
                        <strong>{{ $z['ausgeschlossen'] }} unbezahlte Rechnung(en) bewusst vom Mahnlauf ausgeschlossen</strong>
                        @if ($z['ohne_grund'] > 0)
                            – {{ $z['ohne_grund'] }} ohne Grund: bitte Grund nachtragen oder Ausschluss aufheben!
                        @endif
                    </div>
                    <a href="{{ route('mahnungen.ausschluesse') }}" class="btn btn-sm btn-outline-dark">
                        <i class="bi bi-gear"></i> Ausschlüsse
                    </a>
                </div>
                <ul class="mb-0 mt-2 small">
                    @foreach ($hb['ausgeschlossen'] as $r)
                        @php $w = $wer($r); @endphp
                        <li class="mb-1">
                            <a href="{{ route('rechnung.edit', $r->id) }}">{{ \App\Services\MahnungService::rechnungsnummer($r) }}</a>
                            vom {{ $r->rechnungsdatum?->format('d.m.Y') }}
                            – <strong>{{ $w['kunde'] }}</strong>
                            @if ($w['gebaeude'])
                                · <i class="bi bi-building"></i> {{ $w['gebaeude'] }}
                            @endif
                            <br>
                            <span class="text-muted">{{ $r->hinweis }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- 5. Dauermahnung (Stufe 3) --}}
        @if ($z['dauermahnung'] > 0)
            <div class="alert alert-light border d-flex justify-content-between align-items-center mb-0">
                <div>
                    <i class="bi bi-exclamation-octagon text-danger"></i>
                    <strong>{{ $z['dauermahnung'] }} Rechnung(en) in Stufe 3</strong>
                    – werden weiter gemahnt. Inkasso/Anwalt erwägen.
                </div>
                <a href="{{ route('mahnungen.dauermahnung') }}" class="btn btn-sm btn-outline-danger">
                    <i class="bi bi-list-ul"></i> Liste Stufe 3
                </a>
            </div>
        @endif

    </div>
</div>
