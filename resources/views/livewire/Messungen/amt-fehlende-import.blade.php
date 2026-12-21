{{-- resources/views/livewire/messungen/amt-fehlende-import.blade.php --}}
<div class="container-fluid py-2 py-md-4">

    {{-- Header --}}
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h4 mb-0">
                <i class="bi bi-list-check text-danger"></i>
                Amt-Liste: fehlende Messungen
            </h1>
            <p class="text-muted mb-0 small d-none d-md-block">Liste vom Amt einlesen und mit den eigenen Anlagen verknüpfen</p>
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

    {{-- Quelle: Datei ODER Einfügen --}}
    @if(empty($kopf))
        <div class="row g-3 mb-3">
            <div class="col-md-6">
                <div class="card shadow-sm h-100">
                    <div class="card-header bg-light py-2">
                        <h6 class="mb-0"><i class="bi bi-upload"></i> Datei hochladen</h6>
                    </div>
                    <div class="card-body">
                        <input type="file" class="form-control form-control-sm" wire:model="datei" accept=".xls,.xlsx,.csv,.txt,.tsv">
                        <div wire:loading wire:target="datei" class="text-muted small mt-2">
                            <span class="spinner-border spinner-border-sm"></span> Datei wird gelesen …
                        </div>
                        <div class="small text-muted mt-2">XLS, XLSX, CSV oder TXT</div>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card shadow-sm h-100">
                    <div class="card-header bg-light py-2">
                        <h6 class="mb-0"><i class="bi bi-clipboard"></i> … oder Liste einfügen</h6>
                    </div>
                    <div class="card-body">
                        <textarea wire:model="eingefuegt" class="form-control form-control-sm font-monospace" rows="4"
                                  placeholder="Aus Excel oder E-Mail kopieren und hier einfügen (inkl. Überschriften-Zeile)"></textarea>
                        <button type="button" class="btn btn-primary btn-sm mt-2" wire:click="einfuegenLesen">
                            <i class="bi bi-arrow-right-circle"></i> Einlesen
                        </button>
                    </div>
                </div>
            </div>
        </div>
        <div class="small text-muted mb-3">
            <i class="bi bi-info-circle"></i>
            Eine neue Liste <strong>ersetzt</strong> die bisherige Liste desselben Jahres.
            Die Spalten werden automatisch erkannt – bei Unklarheiten wirst du gefragt.
        </div>
    @endif

    @if(!empty($kopf))

        {{-- Quelle + Stand --}}
        <div class="card shadow-sm mb-3">
            <div class="card-body py-2 d-flex flex-wrap gap-3 align-items-end">
                <div>
                    <label class="form-label small mb-0">Quelle</label>
                    <div class="small fw-semibold">{{ $dateiname }} · {{ count($rohZeilen) }} Zeilen</div>
                </div>
                <div>
                    <label class="form-label small mb-0">Stand der Liste</label>
                    <input type="date" wire:model.live="stand" class="form-control form-control-sm">
                </div>
                <div class="form-text small mb-1">Exporte nach diesem Datum gelten als „nachgereicht“.</div>
            </div>
        </div>

        {{-- Spalten-Zuordnung (bei Zweifel automatisch offen) --}}
        <div class="card shadow-sm mb-3 {{ !empty($zweifel) ? 'border-warning' : '' }}">
            <div class="card-header py-2 d-flex justify-content-between align-items-center {{ !empty($zweifel) ? 'bg-warning bg-opacity-25' : 'bg-light' }}"
                 role="button" wire:click="$toggle('zuordnungOffen')">
                <h6 class="mb-0">
                    <i class="bi bi-arrow-left-right"></i> Spalten-Zuordnung
                    @if(!empty($zweifel))
                        <span class="badge bg-warning text-dark ms-1">bitte prüfen</span>
                    @else
                        <span class="badge bg-success ms-1">erkannt</span>
                    @endif
                </h6>
                <i class="bi bi-chevron-{{ $zuordnungOffen ? 'up' : 'down' }}"></i>
            </div>
            @if($zuordnungOffen)
                <div class="card-body py-2">
                    @if(!empty($zweifel))
                        <div class="alert alert-warning py-2 small mb-2">
                            <strong>Rückfrage:</strong>
                            <ul class="mb-0 ps-3">
                                @foreach($zweifel as $z) <li>{{ $z }}</li> @endforeach
                            </ul>
                        </div>
                    @endif
                    <div class="row g-2">
                        @foreach($felder as $feld => $def)
                            <div class="col-6 col-md-3">
                                <label class="form-label small mb-0">
                                    {{ $def['label'] }}
                                    @if($feld === 'anlagencode') <span class="text-danger">*</span> @endif
                                </label>
                                <select wire:model.live="zuordnung.{{ $feld }}"
                                        class="form-select form-select-sm {{ $feld === 'anlagencode' && ($zuordnung['anlagencode'] ?? '') === '' ? 'is-invalid' : '' }}">
                                    <option value="">— nicht in der Liste —</option>
                                    @foreach($kopf as $i => $titel)
                                        <option value="{{ $i }}">{{ $titel !== '' ? $titel : 'Spalte ' . ($i + 1) }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endforeach
                    </div>
                    <div class="small text-muted mt-2">
                        Beispiel 1. Zeile:
                        @foreach($kopf as $i => $titel)
                            <span class="badge bg-light text-dark border me-1">{{ $titel ?: 'Spalte ' . ($i + 1) }}: {{ \Illuminate\Support\Str::limit((string) ($rohZeilen[0][$i] ?? ''), 25) }}</span>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        @if(!empty($hinweise))
            <div class="alert alert-warning py-2 small">
                @foreach($hinweise as $h) <div>{{ $h }}</div> @endforeach
            </div>
        @endif

        @if(!empty($rows))
            {{-- Zusammenfassung / Filter --}}
            @php
                $karten = [
                    'alle'         => ['Alle',                 'secondary', 'bi-list'],
                    'messen'       => ['Noch messen',          'danger',    'bi-exclamation-octagon'],
                    'export'       => ['Exportieren',          'warning',   'bi-envelope-exclamation'],
                    'pruefen'      => ['Prüfen',               'dark',      'bi-question-octagon'],
                    'nachgereicht' => ['Nachgereicht',         'info',      'bi-envelope-check'],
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
                                <div class="fs-4 fw-bold text-{{ $farbe }}">{{ $zaehler[$key] }}</div>
                                <div class="small"><i class="bi {{ $icon }}"></i> {{ $label }}</div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- Vorschau: Spalten wie in der Amt-Liste --}}
            <div class="card shadow-sm mb-3">
                <div class="table-responsive" style="max-height: 520px;">
                    <table class="table table-sm table-hover mb-0 small align-middle">
                        <thead class="table-light sticky-top">
                            <tr>
                                @foreach($spalten as $feld)
                                    <th class="{{ in_array($feld, ['leistung', 'baujahr', 'letzte_messung_amt']) ? 'text-center' : '' }}">
                                        {{ $felder[$feld]['label'] }}
                                    </th>
                                @endforeach
                                <th class="text-center border-start">Messung {{ $jahr }} bei uns</th>
                                <th class="text-center">Exportiert</th>
                                <th>Hinweis</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($sichtbar as $r)
                                @php
                                    [$badgeText, $badgeKlasse] = match($r['_kategorie']) {
                                        'messen'       => ['messen', 'bg-danger'],
                                        'export'       => ['exportieren', 'bg-warning text-dark'],
                                        'pruefen'      => ['prüfen', 'bg-dark'],
                                        'nachgereicht' => ['nachgereicht', 'bg-info text-dark'],
                                        default        => ['Anlage fehlt bei uns', 'bg-secondary'],
                                    };
                                @endphp
                                <tr wire:key="af-{{ $r['anlagencode'] }}">
                                    @foreach($spalten as $feld)
                                        @switch($feld)
                                            @case('anlagencode')
                                                <td class="font-monospace">
                                                    @if($r['feld_a'] ?? null)
                                                        <a href="{{ route('messungen.anlagen.edit', $r['feld_a']) }}" target="_blank">{{ $r['anlagencode'] }}</a>
                                                    @else
                                                        {{ $r['anlagencode'] }}
                                                    @endif
                                                </td>
                                                @break
                                            @case('bezugssubjekt')
                                                <td>{{ \Illuminate\Support\Str::limit((string) $r['bezugssubjekt'], 45) }}</td>
                                                @break
                                            @case('letzte_messung_amt')
                                                <td class="text-center">
                                                    {{ $r['letzte_messung_amt'] ? \Carbon\Carbon::parse($r['letzte_messung_amt'])->format('d.m.Y') : '—' }}
                                                </td>
                                                @break
                                            @default
                                                <td class="{{ in_array($feld, ['leistung', 'baujahr']) ? 'text-center' : '' }}">{{ $r[$feld] ?? '' }}</td>
                                        @endswitch
                                    @endforeach
                                    <td class="text-center border-start">{{ $r['messung_datum'] ?? '—' }}</td>
                                    <td class="text-center">{{ $r['exportiert_am'] ?? '—' }}</td>
                                    <td><span class="badge {{ $badgeKlasse }}">{{ $badgeText }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <div class="d-flex justify-content-between">
            <button type="button" class="btn btn-secondary" wire:click="abbrechen">
                <i class="bi bi-x-circle"></i> Abbrechen
            </button>
            <button type="button" class="btn btn-primary" wire:click="speichern" wire:loading.attr="disabled"
                    @if(empty($rows)) disabled @endif>
                <i class="bi bi-database-down"></i>
                {{ count($rows) }} Einträge als Amt-Liste {{ $jahr }} übernehmen
            </button>
        </div>
    @endif
</div>
