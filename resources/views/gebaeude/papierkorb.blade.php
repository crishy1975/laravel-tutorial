{{-- PFAD: resources/views/gebaeude/papierkorb.blade.php --}}
@extends('layouts.app')

@section('title', 'Gelöschte Gebäude')

@section('content')
<div class="container-fluid py-2 py-md-4">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h4 h3-md mb-0"><i class="bi bi-trash text-danger"></i> Gelöschte Gebäude</h1>
            <p class="text-muted mb-0 small">{{ $gebaeude->total() }} Gebäude. Beim Wiederherstellen kommen Reinigungen, Rechnungen und Dokumente mit zurück.</p>
        </div>
        <a href="{{ url('/gebaeude') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> <span class="d-none d-sm-inline">Gebäude</span>
        </a>
    </div>

    @if(session('success'))
        <div class="alert alert-success py-2"><i class="bi bi-check-circle"></i> {{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger py-2"><i class="bi bi-exclamation-triangle"></i> {{ $errors->first() }}</div>
    @endif

    <form method="GET" action="{{ route('gebaeude.papierkorb') }}" class="d-flex gap-2 mb-3" style="max-width: 420px">
        <input type="search" name="suche" value="{{ $suche }}" class="form-control form-control-sm" placeholder="Codex, Name, Straße, Ort" aria-label="Suche">
        <button class="btn btn-primary btn-sm" aria-label="Suchen"><i class="bi bi-search"></i></button>
        @if($suche !== '')
            <a href="{{ route('gebaeude.papierkorb') }}" class="btn btn-outline-secondary btn-sm" aria-label="Suche löschen"><i class="bi bi-x-lg"></i></a>
        @endif
    </form>

    @if($gebaeude->isEmpty())
        <div class="card"><div class="card-body text-center text-muted py-5">
            <i class="bi bi-inbox display-4"></i>
            <p class="mt-2 mb-0">{{ $suche !== '' ? 'Kein gelöschtes Gebäude gefunden.' : 'Es gibt keine gelöschten Gebäude.' }}</p>
        </div></div>
    @else
        <form method="POST" action="{{ route('gebaeude.papierkorb.wiederherstellen') }}" id="papierkorbForm">
            @csrf
            <div class="card shadow-sm">
                <div class="card-header bg-light py-2 d-flex justify-content-between align-items-center">
                    <div class="form-check mb-0">
                        <input type="checkbox" class="form-check-input" id="alle">
                        <label class="form-check-label small" for="alle">Alle auf dieser Seite</label>
                    </div>
                    <button type="submit" class="btn btn-success btn-sm" id="auswahlKnopf" disabled>
                        <i class="bi bi-arrow-counterclockwise"></i> Ausgewählte wiederherstellen <span id="auswahlZahl"></span>
                    </button>
                </div>
                <div class="list-group list-group-flush">
                    @foreach($gebaeude as $g)
                        @php $anderes = $g->codex ? $vergeben->get(mb_strtolower($g->codex)) : null; @endphp
                        <div class="list-group-item py-2 d-flex align-items-center gap-3">
                            <input type="checkbox" class="form-check-input flex-shrink-0 mt-0 papierkorb-check" name="ids[]" value="{{ $g->id }}"
                                   aria-label="{{ $g->codex }} {{ $g->gebaeude_name }} auswählen">
                            <div class="flex-grow-1" style="min-width: 0">
                                <span class="fw-bold">{{ $g->codex ?: '-' }}</span> {{ $g->gebaeude_name ?: '(kein Name)' }}
                                <div class="small text-muted">
                                    {{ trim(trim($g->strasse . ' ' . $g->hausnummer) . ($g->intern ? ' int. ' . $g->intern : '') . ', ' . trim($g->plz . ' ' . $g->wohnort), ' ,') }}
                                </div>
                                <div class="small text-muted">
                                    Gelöscht am {{ $g->deleted_at->format('d.m.Y H:i') }}
                                    · {{ $g->timelines_count }} Reinigungen · {{ $g->rechnungen_count }} Rechnungen · {{ $g->dokumente_anzahl }} Dokumente
                                </div>
                                @if($anderes)
                                    <div class="small text-danger">
                                        <i class="bi bi-exclamation-triangle"></i> Den Codex {{ $anderes->codex }} hat inzwischen auch
                                        <a href="{{ route('gebaeude.edit', $anderes->id) }}">{{ $anderes->gebaeude_name ?: 'ein anderes Gebäude' }}</a>.
                                    </div>
                                @endif
                            </div>
                            <button type="submit" class="btn btn-outline-success btn-sm flex-shrink-0 einzeln" data-id="{{ $g->id }}" title="Wiederherstellen">
                                <i class="bi bi-arrow-counterclockwise"></i> <span class="d-none d-md-inline">Wiederherstellen</span>
                            </button>
                        </div>
                    @endforeach
                </div>
                @if($gebaeude->hasPages())
                    <div class="card-footer bg-light py-2 d-flex justify-content-center">{{ $gebaeude->links('pagination::bootstrap-5') }}</div>
                @endif
            </div>
        </form>
    @endif
</div>
@endsection

@push('scripts')
<script>
(function () {
    const checks = document.querySelectorAll('.papierkorb-check');
    const alle = document.getElementById('alle');
    const knopf = document.getElementById('auswahlKnopf');
    if (!knopf) return;

    function zaehlen() {
        const n = document.querySelectorAll('.papierkorb-check:checked').length;
        knopf.disabled = n === 0;
        document.getElementById('auswahlZahl').textContent = n ? '(' + n + ')' : '';
        alle.checked = n === checks.length;
    }
    alle.addEventListener('change', () => { checks.forEach(c => c.checked = alle.checked); zaehlen(); });
    checks.forEach(c => c.addEventListener('change', zaehlen));

    // Knopf in der Zeile: nur dieses Gebäude, egal was sonst angekreuzt ist
    document.querySelectorAll('.einzeln').forEach(b => b.addEventListener('click', () => {
        checks.forEach(c => c.checked = c.value === b.dataset.id);
    }));
    zaehlen();
})();
</script>
@endpush
