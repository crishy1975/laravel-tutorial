{{-- PFAD: resources/views/livewire/messungen/anlagen-gebaeude.blade.php --}}
@php
    $zeigeGebaeude = fn ($g) => trim(($g->codex ?: '-') . ' · ' . ($g->gebaeude_name ?: '(kein Name)')
        . ' · ' . trim($g->strasse . ' ' . $g->hausnummer) . ($g->intern ? ' int. ' . $g->intern : '') . ', ' . $g->wohnort, ' ,·');
@endphp
<div class="container-fluid py-2 py-md-4">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h4 h3-md mb-0"><i class="bi bi-link-45deg text-primary"></i> Anlagen und Gebäude</h1>
            <p class="text-muted mb-0 small">Nur aktive Anlagen. Verknüpfte zeigen in der Reinigungsplanung, wo schon gemessen wurde.</p>
        </div>
        <a href="{{ route('messungen.anlagen.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> <span class="d-none d-sm-inline">Anlagen</span>
        </a>
    </div>

    @if(session('success'))
        <div class="alert alert-success py-2"><i class="bi bi-check-circle"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger py-2"><i class="bi bi-exclamation-triangle"></i> {{ session('error') }}</div>
    @endif

    {{-- Auswahl --}}
    <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
        <div class="btn-group btn-group-sm flex-wrap">
            @foreach(['offen' => 'Mit Vorschlag', 'ohne' => 'Ohne Vorschlag', 'verknuepft' => 'Verknüpft', 'alle' => 'Alle'] as $key => $name)
                <button type="button" wire:click="zeige('{{ $key }}')"
                        class="btn {{ $ansicht === $key ? 'btn-primary' : 'btn-outline-primary' }}">
                    {{ $name }} <span class="badge {{ $ansicht === $key ? 'bg-light text-dark' : 'bg-secondary' }}">{{ $anzahl[$key] }}</span>
                </button>
            @endforeach
        </div>
        <input type="search" wire:model.live.debounce.400ms="suche" class="form-control form-control-sm" style="max-width: 260px"
               placeholder="Kodex, Name, Straße, Codex..." aria-label="Suche">
        <span wire:loading class="spinner-border spinner-border-sm text-primary"></span>

        @if($ansicht === 'offen' && count($zeilen) > 1)
            <button type="button" class="btn btn-outline-success btn-sm ms-md-auto" wire:loading.attr="disabled"
                    wire:click="seiteUebernehmen(@js(collect($zeilen->items())->map(fn ($z) => (string) $z['anlage']->Feld_a)->all()))"
                    wire:confirm="Alle {{ count($zeilen) }} Vorschläge dieser Seite so übernehmen, wie sie ausgewählt sind?">
                <i class="bi bi-check2"></i> Diese Seite übernehmen ({{ count($zeilen) }})
            </button>
        @endif
        @if($ansicht === 'offen' && $eindeutig > 0)
            <button type="button" class="btn btn-success btn-sm" wire:click="alleEindeutigen" wire:loading.attr="disabled"
                    wire:confirm="{{ $eindeutig }} eindeutige Vorschläge verknüpfen? Einzelne lassen sich danach wieder lösen.">
                <i class="bi bi-check2-all"></i> Alle {{ $eindeutig }} eindeutigen verknüpfen
            </button>
        @endif
    </div>

    <div class="card shadow-sm">
        <div class="list-group list-group-flush">
            @forelse($zeilen as $z)
                @php
                    $a = $z['anlage'];
                    $kodex = (string) $a->Feld_a;
                    $erster = $z['treffer'][0]['id'] ?? null;
                    $gewaehlt = (int) ($wahl["k$kodex"] ?? $erster);
                @endphp
                <div class="list-group-item py-2" wire:key="anlage-{{ $kodex }}">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-lg-5">
                            <a href="{{ route('messungen.anlagen.edit', $kodex) }}" class="fw-bold font-monospace text-decoration-none">{{ $kodex }}</a>
                            <span class="fw-semibold">{{ $a->Feld_w ?: '(ohne Name)' }}</span>
                            <div class="small text-muted">
                                <i class="bi bi-geo-alt"></i> {{ trim(($a->Feld_m ?: $a->Feld_l) . ' ' . $a->Feld_n . ', ' . ($a->Feld_i ?: $a->Feld_h), ' ,') }}
                                @if($a->Feld_o && $a->Feld_o !== $a->Feld_w) · {{ $a->Feld_o }} @endif
                                @if($a->Feld_y) · {{ $a->Feld_y }} @endif
                            </div>
                        </div>

                        <div class="col-12 col-lg-7">
                            @if($z['gebaeude'])
                                <div class="d-flex flex-wrap gap-2 align-items-center">
                                    <span class="badge bg-success"><i class="bi bi-link-45deg"></i> verknüpft</span>
                                    <a href="{{ route('gebaeude.edit', $z['gebaeude']->id) }}" class="small flex-grow-1">{{ $zeigeGebaeude($z['gebaeude']) }}</a>
                                    <button type="button" class="btn btn-outline-secondary btn-sm" wire:click="sucheOeffnen('{{ $kodex }}')">Ändern</button>
                                    <button type="button" class="btn btn-outline-danger btn-sm" wire:click="loesen('{{ $kodex }}')"
                                            wire:confirm="Verknüpfung der Anlage {{ $kodex }} lösen?">Lösen</button>
                                </div>
                            @else
                                <div class="d-flex flex-wrap flex-md-nowrap gap-2 align-items-center">
                                    @if($z['treffer'])
                                        <select class="form-select form-select-sm" wire:model.live="wahl.k{{ $kodex }}" aria-label="Gebäude für {{ $kodex }}">
                                            @foreach($z['treffer'] as $i => $t)
                                                <option value="{{ $i === 0 ? '' : $t['id'] }}">{{ $zeigeGebaeude($alleGebaeude[$t['id']]) }} ({{ implode(' + ', $t['gruende']) }})</option>
                                            @endforeach
                                        </select>
                                        @if($z['eindeutig'])<span class="badge bg-success">eindeutig</span>@endif
                                        <button type="button" class="btn btn-success btn-sm text-nowrap"
                                                wire:click="verknuepfen('{{ $kodex }}', {{ $gewaehlt ?: $erster }})">
                                            <i class="bi bi-link-45deg"></i> Verknüpfen
                                        </button>
                                    @else
                                        <span class="small text-muted flex-grow-1">Kein passendes Gebäude gefunden</span>
                                    @endif
                                    <button type="button" class="btn btn-outline-secondary btn-sm text-nowrap" wire:click="sucheOeffnen('{{ $kodex }}')">
                                        <i class="bi bi-search"></i> Suchen
                                    </button>
                                </div>
                            @endif
                        </div>

                        @if($sucheFuer === $kodex)
                            <div class="col-12">
                                <div class="border rounded p-2 bg-light">
                                    <input type="search" class="form-control form-control-sm" wire:model.live.debounce.300ms="gebaeudeSuche"
                                           placeholder="Gebäude suchen: Codex, Name, Straße, Ort" aria-label="Gebäude suchen">
                                    @foreach($gefunden as $g)
                                        <button type="button" class="btn btn-link btn-sm d-block text-start text-decoration-none" wire:key="g-{{ $kodex }}-{{ $g->id }}"
                                                wire:click="verknuepfen('{{ $kodex }}', {{ $g->id }})">
                                            <i class="bi bi-link-45deg"></i> {{ $zeigeGebaeude($g) }}
                                        </button>
                                    @endforeach
                                    @if($gefunden->isEmpty() && mb_strlen(trim($gebaeudeSuche)) >= 2)
                                        <div class="small text-muted mt-1">Nichts gefunden.</div>
                                    @endif
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            @empty
                <div class="list-group-item text-center text-muted py-4">Keine Anlagen in dieser Ansicht.</div>
            @endforelse
        </div>
        @if($zeilen->hasPages())
            <div class="card-footer bg-light py-2 d-flex justify-content-center">{{ $zeilen->links() }}</div>
        @endif
    </div>
</div>
