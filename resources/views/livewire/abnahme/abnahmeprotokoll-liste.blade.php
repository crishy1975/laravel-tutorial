{{-- Pfad: resources/views/livewire/abnahme/abnahmeprotokoll-liste.blade.php --}}
<div class="container-fluid py-2 py-md-4">

    {{-- Header --}}
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h4 mb-0">
                <i class="bi bi-clipboard-check text-primary"></i>
                Abnahmeprotokolle
            </h1>
            <p class="text-muted mb-0 small d-none d-md-block">
                {{ $protokolle->total() }} Einträge · Neues Protokoll im Gebäude unter Tab „Abnahme“ anlegen
            </p>
        </div>
    </div>

    {{-- Filter --}}
    <div class="card shadow-sm mb-3">
        <div class="card-body py-2">
            <div class="row g-2">
                <div class="col-12 col-md-6">
                    <input type="text" class="form-control form-control-sm"
                           wire:model.live.debounce.300ms="suche"
                           placeholder="Codex, Gebäude, Straße, Besitzer, Nr., Installateur, Kamin…">
                </div>
                <div class="col-6 col-md-3">
                    <select class="form-select form-select-sm" wire:model.live="ergebnis">
                        <option value="">Alle Ergebnisse</option>
                        @foreach($ergebnisOptionen as $opt)
                            <option value="{{ $opt }}">{{ $opt }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <select class="form-select form-select-sm" wire:model.live="jahr">
                        <option value="">Alle Jahre</option>
                        @foreach($jahre as $j)
                            <option value="{{ $j }}">{{ $j }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
    </div>

    @if($protokolle->isEmpty())
        <div class="card">
            <div class="card-body text-center py-5">
                <i class="bi bi-inbox display-4 text-muted"></i>
                <p class="text-muted mt-2 mb-0">Keine Abnahmeprotokolle gefunden.</p>
            </div>
        </div>
    @else
        <div class="card shadow-sm">

            {{-- Desktop: Tabelle --}}
            <div class="table-responsive d-none d-lg-block">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th style="width: 100px;">Datum</th>
                            <th style="width: 100px;">Nr.</th>
                            <th style="width: 100px;">Codex</th>
                            <th>Standort</th>
                            <th>Besitzer</th>
                            <th style="width: 80px;" class="text-center">Kamine</th>
                            <th style="width: 120px;" class="text-center">Ergebnis</th>
                            <th style="width: 130px;" class="text-end">Aktionen</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($protokolle as $p)
                            <tr wire:key="p-{{ $p->id }}">
                                <td>{{ $p->datum?->format('d.m.Y') ?? '-' }}</td>
                                <td>{{ $p->pruefung_nr ?? '-' }}</td>
                                <td>
                                    @if($p->gebaeude)
                                        <a href="{{ route('gebaeude.edit', $p->gebaeude_id) }}" class="fw-bold text-decoration-none">
                                            {{ $p->gebaeude->codex ?: '-' }}
                                        </a>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                <td>
                                    <a href="{{ route('abnahme.edit', $p->id) }}" class="text-decoration-none text-dark">
                                        {{ $p->st_name }}<br>
                                        <small class="text-muted">{{ $p->st_anschrift }}, {{ $p->st_wohnort }}</small>
                                    </a>
                                </td>
                                <td>{{ $p->bes_name }}</td>
                                <td class="text-center"><span class="badge bg-light text-dark border"><i class="bi bi-fire text-danger"></i> {{ $p->kamine->count() }}</span></td>
                                <td class="text-center">
                                    @include('livewire.abnahme._ergebnis_badge', ['p' => $p])
                                </td>
                                <td class="text-end">
                                    <div class="btn-group btn-group-sm">
                                        <a href="{{ route('abnahme.edit', $p->id) }}" class="btn btn-outline-primary" title="Bearbeiten">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                        <a href="{{ route('abnahme.pdf', $p->id) }}" target="_blank" class="btn btn-outline-secondary" title="PDF">
                                            <i class="bi bi-file-earmark-pdf"></i>
                                        </a>
                                        <button type="button" class="btn btn-outline-danger" title="Löschen"
                                                wire:click="loeschen({{ $p->id }})"
                                                wire:confirm="Abnahmeprotokoll wirklich löschen?">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Mobile: Cards --}}
            <div class="d-lg-none">
                @foreach($protokolle as $p)
                    <div class="border-bottom p-2" wire:key="pm-{{ $p->id }}">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <a href="{{ route('abnahme.edit', $p->id) }}" class="text-decoration-none text-dark flex-grow-1" style="min-width:0">
                                <span class="fw-bold text-primary">{{ $p->gebaeude?->codex ?: '-' }}</span>
                                {{ \Illuminate\Support\Str::limit($p->st_name, 30) }}
                                <div class="small text-muted">
                                    <i class="bi bi-geo-alt"></i> {{ $p->st_anschrift }}, {{ $p->st_wohnort }}
                                </div>
                                <div class="small text-muted">
                                    {{ $p->datum?->format('d.m.Y') }} · Nr. {{ $p->pruefung_nr }} · {{ $p->kamine->count() }} {{ $p->kamine->count() === 1 ? 'Kamin' : 'Kamine' }}
                                </div>
                            </a>
                            <div class="text-end flex-shrink-0">
                                @include('livewire.abnahme._ergebnis_badge', ['p' => $p])
                                <div class="btn-group btn-group-sm mt-1">
                                    <a href="{{ route('abnahme.pdf', $p->id) }}" target="_blank" class="btn btn-outline-secondary py-0 px-2">
                                        <i class="bi bi-file-earmark-pdf"></i>
                                    </a>
                                    <button type="button" class="btn btn-outline-danger py-0 px-2"
                                            wire:click="loeschen({{ $p->id }})"
                                            wire:confirm="Löschen?">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            @if($protokolle->hasPages())
                <div class="card-footer bg-light py-2 d-flex justify-content-center">
                    {{ $protokolle->links() }}
                </div>
            @endif
        </div>
    @endif
</div>
