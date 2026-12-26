{{-- PFAD: resources/views/reinigungsplanung/partials/_messung.blade.php --}}
{{-- Messung heuer für das Gebäude. Erwartet $g->messung aus AnlagenZuordnung::statusJeGebaeude() --}}
@if($m = $g->messung)
    @php
        [$klasse, $symbol, $text] = match (true) {
            $m['negativ']                  => ['bg-danger', 'bi-x-lg', $m['datum']],
            $m['zustand'] === 'gemacht'    => ['bg-success', 'bi-check-lg', $m['datum']],
            $m['zustand'] === 'teilweise'  => ['bg-warning text-dark', 'bi-hourglass-split', $m['gemessen'] . '/' . $m['gesamt']],
            default                        => ['bg-secondary', 'bi-speedometer2', 'fehlt'],
        };
        $ziel = count($m['kodexe']) === 1
            ? route('messungen.anlagen.edit', $m['kodexe'][0])
            : route('messungen.anlagen.gebaeude', ['ansicht' => 'verknuepft', 'suche' => $g->codex]);
    @endphp
    <a href="{{ $ziel }}" class="badge {{ $klasse }} text-decoration-none" title="{{ $m['text'] }}">
        <i class="bi {{ $symbol }}"></i> {{ $text }}</a>
@else
    <span class="text-muted small" title="Keine aktive Anlage verknüpft">–</span>
@endif
