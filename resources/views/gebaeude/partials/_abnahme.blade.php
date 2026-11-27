{{-- Pfad: resources/views/gebaeude/partials/_abnahme.blade.php --}}
{{-- Achtung: liegt INNERHALB des Gebäude-<form> → nur Links, keine Formulare! --}}

@if(empty($gebaeude?->id))
    <div class="alert alert-info py-2 mb-0">
        <i class="bi bi-info-circle"></i> Abnahmeprotokolle können erst nach dem Anlegen des Gebäudes erstellt werden.
    </div>
@else
    @php $abnahmen = $gebaeude->abnahmeprotokolle; @endphp

    <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="mb-0">
            <i class="bi bi-clipboard-check"></i> Abnahmeprotokolle
            <span class="badge bg-secondary">{{ $abnahmen->count() }}</span>
        </h6>
        <a href="{{ route('abnahme.neu', ['gebaeude' => $gebaeude->id]) }}" class="btn btn-primary btn-sm">
            <i class="bi bi-plus-lg"></i> Neues Protokoll
        </a>
    </div>

    @if($abnahmen->isEmpty())
        <p class="text-muted small mb-0">Noch keine Abnahmeprotokolle für dieses Gebäude.</p>
    @else
        <div class="list-group">
            @foreach($abnahmen as $p)
                <div class="list-group-item py-2">
                    <div class="d-flex justify-content-between align-items-center gap-2">
                        <a href="{{ route('abnahme.edit', $p->id) }}" class="text-decoration-none text-dark flex-grow-1" style="min-width:0">
                            <strong>{{ $p->datum?->format('d.m.Y') ?? '-' }}</strong>
                            <span class="text-muted">· Nr. {{ $p->pruefung_nr ?? '-' }}</span>
                            <span class="text-muted">· Anlage {{ $p->abgasanlage_nr }}/{{ $p->abgasanlage_von }}</span>
                            @if($p->kamin_typ)
                                <div class="small text-muted text-truncate">{{ $p->kamin_typ }}{{ $p->brennstoff ? ' · ' . $p->brennstoff : '' }}</div>
                            @endif
                        </a>
                        <div class="d-flex align-items-center gap-2 flex-shrink-0">
                            @include('livewire.abnahme._ergebnis_badge', ['p' => $p])
                            <div class="btn-group btn-group-sm">
                                <a href="{{ route('abnahme.edit', $p->id) }}" class="btn btn-outline-primary" title="Bearbeiten">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <a href="{{ route('abnahme.pdf', $p->id) }}" target="_blank" class="btn btn-outline-secondary" title="PDF">
                                    <i class="bi bi-file-earmark-pdf"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
@endif
