{{-- resources/views/livewire/messungen/amt-fehlende-import.blade.php --}}
<div class="container-fluid py-2 py-md-4">

    {{-- Header --}}
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h4 mb-0">
                <i class="bi bi-list-check text-danger"></i>
                Amt-Liste: fehlende Messungen
            </h1>
            <p class="text-muted mb-0 small d-none d-md-block">XLS-Datei vom Amt einlesen und mit den eigenen Anlagen verknüpfen</p>
        </div>
        <a href="{{ route('messungen.anlagen.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i>
            <span class="d-none d-sm-inline">Zurück</span>
        </a>
    </div>

    @if($erfolg)
        <div class="alert alert-success py-2">
            <i class="bi bi-check-circle"></i> {{ $erfolg }}
            <a href="{{ route('messungen.anlagen.index', ['filterAmt' => 'fehlt', 'filterJahr' => $jahr, 'filterStatus' => '']) }}" class="alert-link ms-2">
                → In der Anlagenliste anzeigen
            </a>
        </div>
    @endif

    @if($errorMessage)
        <div class="alert alert-danger py-2">
            <i class="bi bi-exclamation-triangle"></i> {{ $errorMessage }}
        </div>
    @endif

    {{-- Aktuell geladene Liste --}}
    <div class="card shadow-sm mb-3">
        <div class="card-body py-2 d-flex flex-wrap align-items-center gap-3">
            <div>
                <label class="form-label small mb-0">Jahr</label>
                <input type="number" wire:model.live.debounce.500ms="jahr" class="form-control form-control-sm" style="width: 100px;" min="2000" max="2100">
            </div>
            <div class="small flex-grow-1">
                @if($listenInfo)
                    <i class="bi bi-database-check text-success"></i>
                    Geladen: <strong>{{ $listenInfo['anzahl'] }}</strong> fehlende Anlagen
                    · Stand {{ $listenInfo['stand']?->format('d.m.Y') ?? '—' }}
                    · {{ $listenInfo['datei'] }}
                    · importiert {{ $listenInfo['importiert']?->format('d.m.Y H:i') }}
                @else
                    <i class="bi bi-database-x text-muted"></i>
                    Für {{ $jahr }} ist noch keine Amt-Liste geladen.
                @endif
            </div>
            @if($listenInfo && empty($rows))
                <button type="button" class="btn btn-outline-danger btn-sm"
                        wire:click="listeLoeschen"
                        wire:confirm="Amt-Liste {{ $jahr }} wirklich löschen?">
                    <i class="bi bi-trash"></i> Liste löschen
                </button>
            @endif
        </div>
    </div>

    {{-- Upload --}}
    <div class="card shadow-sm mb-3">
        <div class="card-header bg-light py-2">
            <h6 class="mb-0"><i class="bi bi-upload"></i> Neue Liste hochladen</h6>
        </div>
        <div class="card-body">
            <input type="file" class="form-control form-control-sm" wire:model="datei" accept=".xls,.xlsx,.csv">
            <div wire:loading wire:target="datei" class="text-muted small mt-2">
                <span class="spinner-border spinner-border-sm"></span> Datei wird gelesen …
            </div>
            <div class="small text-muted mt-2">
                Eine neue Liste <strong>ersetzt</strong> die bisherige Liste desselben Jahres.
            </div>
        </div>
    </div>

    @if(!empty($rows))

        {{-- Einstellungen --}}
        <div class="card shadow-sm mb-3">
            <div class="card-body py-2 d-flex flex-wrap gap-3 align-items-end">
                <div>
                    <label class="form-label small mb-0">Datei</label>
                    <div class="small fw-semibold">{{ $dateiname }}</div>
                </div>
                <div>
                    <label class="form-label small mb-0">Stand der Liste</label>
                    <input type="date" wire:model.live="stand" class="form-control form-control-sm">
                    <div class="form-text small mt-0">aus der Datei gelesen – Exporte danach gelten als „nachgereicht“</div>
                </div>
            </div>
        </div>

        @if(!empty($hinweise))
            <div class="alert alert-warning py-2 small">
                @foreach($hinweise as $h) <div>{{ $h }}</div> @endforeach
            </div>
        @endif

        {{-- Zusammenfassung / Filter --}}
        @php
            $karten = [
                'alle'         => ['Alle',             'secondary', 'bi-list'],
                'messen'       => ['Noch messen',      'danger',    'bi-exclamation-octagon'],
                'export'       => ['Exportieren',      'warning',   'bi-envelope-exclamation'],
                'pruefen'      => ['Prüfen',           'dark',      'bi-question-octagon'],
                'nachgereicht' => ['Nachgereicht',     'info',      'bi-envelope-check'],
                'ohne_anlage'  => ['Anlage fehlt bei uns', 'secondary', 'bi-building-x'],
            ];
        @endphp
        <div class="row g-2 mb-3">
            @foreach($karten as $key => [$label, $farbe, $icon])
                <div class="col-6 col-md-2">
                    <div class="card h-100 border-{{ $farbe }} {{ $ansicht === $key ? 'shadow' : '' }}"
                         role="button" wire:click="$set('ansicht', '{{ $key }}')"
                         style="{{ $ansicht === $key ? 'border-width: 2px;' : '' }}">
                        <div class="card-body py-2 text-center">
                            <div class="fs-4 fw-bold text-{{ $farbe === 'warning' ? 'warning' : $farbe }}">{{ $zaehler[$key] }}</div>
                            <div class="small"><i class="bi {{ $icon }}"></i> {{ $label }}</div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Vorschau --}}
        <div class="card shadow-sm mb-3">
            <div class="table-responsive" style="max-height: 520px;">
                <table class="table table-sm table-hover mb-0 small align-middle">
                    <thead class="table-light sticky-top">
                        <tr>
                            <th>Code</th>
                            <th>Bezugssubjekt / Adresse (Amt)</th>
                            <th>Brennstoff</th>
                            <th class="text-center">Letzte beim Amt</th>
                            <th class="text-center">Messung {{ $jahr }} bei uns</th>
                            <th class="text-center">Exportiert</th>
                            <th>Hinweis</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($sichtbar as $r)
                            @php
                                $k = $r['_kategorie'];
                                [$badgeText, $badgeKlasse] = match($k) {
                                    'messen'       => ['messen', 'bg-danger'],
                                    'export'       => ['exportieren', 'bg-warning text-dark'],
                                    'pruefen'      => ['prüfen', 'bg-dark'],
                                    'nachgereicht' => ['nachgereicht', 'bg-info text-dark'],
                                    default        => ['Anlage fehlt', 'bg-secondary'],
                                };
                            @endphp
                            <tr wire:key="af-{{ $r['anlagencode'] }}">
                                <td class="font-monospace">
                                    @if($r['feld_a'])
                                        <a href="{{ route('messungen.anlagen.edit', $r['feld_a']) }}" target="_blank">{{ $r['anlagencode'] }}</a>
                                    @else
                                        {{ $r['anlagencode'] }}
                                    @endif
                                </td>
                                <td>
                                    <div class="fw-semibold">{{ \Illuminate\Support\Str::limit($r['bezugssubjekt'], 50) }}</div>
                                    <div class="text-muted">{{ $r['adresse'] }}</div>
                                </td>
                                <td>{{ $r['brennstoff'] }}</td>
                                <td class="text-center">
                                    {{ $r['letzte_messung_amt'] ? \Carbon\Carbon::parse($r['letzte_messung_amt'])->format('d.m.Y') : '—' }}
                                </td>
                                <td class="text-center">{{ $r['messung_datum'] ?? '—' }}</td>
                                <td class="text-center">{{ $r['exportiert_am'] ?? '—' }}</td>
                                <td><span class="badge {{ $badgeKlasse }}">{{ $badgeText }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="d-flex justify-content-between">
            <button type="button" class="btn btn-secondary" wire:click="abbrechen">
                <i class="bi bi-x-circle"></i> Abbrechen
            </button>
            <button type="button" class="btn btn-primary" wire:click="speichern" wire:loading.attr="disabled">
                <i class="bi bi-database-down"></i>
                {{ count($rows) }} Einträge als Amt-Liste {{ $jahr }} übernehmen
            </button>
        </div>
    @endif
</div>
