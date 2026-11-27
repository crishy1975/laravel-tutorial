{{-- Pfad: resources/views/livewire/abnahme/_abschnitt.blade.php --}}
{{-- Erwartet: $nr, $titel, $icon, $felder ([feld, label, typ, breite]), $optionen, $f --}}
<div class="ab-karte" id="abschnitt-{{ str_replace('.', '-', $nr) }}" data-abschnitt="{{ str_replace('.', '-', $nr) }}">
    <div class="ab-kopf">
        <span class="ab-nr">{{ $nr }}</span>
        <i class="bi {{ $icon }} ab-icon"></i>
        @php [$titelDe, $titelIt] = array_pad(explode(' / ', $titel, 2), 2, ''); @endphp
        <span class="ab-titel">{{ $titelDe }}</span>
        @if($titelIt)<span class="ab-titel-it">{{ $titelIt }}</span>@endif
    </div>

    <div class="ab-body">
        <div class="row g-3">
            @foreach($felder as [$feld, $label, $typ, $breite])
                @php
                    [$labelDe, $labelIt] = array_pad(explode(' / ', $label, 2), 2, '');
                    $opts = $optionen[$feld] ?? [];
                    // Wenige, kurze Optionen → Buttons statt Dropdown
                    $alsButtons = $typ === 'select'
                        && count($opts) <= 4
                        && max(array_map('mb_strlen', $opts ?: [''])) <= 70;
                    $aktuell = $f[$feld] ?? '';
                @endphp

                <div class="col-12 col-md-{{ $breite }}">
                    <label class="ab-label" for="f-{{ $feld }}">
                        {{ $labelDe }}
                        @if($labelIt)<span class="ab-label-it">{{ $labelIt }}</span>@endif
                    </label>

                    @if($alsButtons)
                        <div class="ab-optionen">
                            @foreach($opts as $i => $opt)
                                @php
                                    $farbe = \App\Models\Abnahmeprotokoll::wertFarbe($opt);
                                    $id = 'f-' . $feld . '-' . $i;
                                @endphp
                                <input type="radio" class="btn-check" id="{{ $id }}"
                                       wire:model.live="f.{{ $feld }}" value="{{ $opt }}" autocomplete="off">
                                <label class="btn btn-sm btn-outline-{{ $farbe }} ab-opt" for="{{ $id }}">{{ $opt }}</label>
                            @endforeach
                            @if($aktuell !== '' && $aktuell !== null)
                                <button type="button" class="btn btn-sm btn-link text-muted px-1"
                                        wire:click="$set('f.{{ $feld }}', '')" title="Auswahl entfernen">
                                    <i class="bi bi-x-circle"></i>
                                </button>
                            @endif
                        </div>
                    @else
                        @switch($typ)
                            @case('select')
                                <select id="f-{{ $feld }}"
                                        class="form-select {{ $aktuell ? 'ab-gefuellt' : '' }}"
                                        wire:model.live="f.{{ $feld }}">
                                    <option value="">– bitte wählen / prego scegliere –</option>
                                    @foreach($opts as $opt)
                                        <option value="{{ $opt }}">{{ $opt }}</option>
                                    @endforeach
                                </select>
                                @break

                            @case('textarea')
                                <textarea id="f-{{ $feld }}" class="form-control" rows="2" wire:model="f.{{ $feld }}"></textarea>
                                @break

                            @case('date')
                                <input id="f-{{ $feld }}" type="date" class="form-control" wire:model="f.{{ $feld }}">
                                @break

                            @case('number')
                                <input id="f-{{ $feld }}" type="number" min="0" inputmode="numeric" class="form-control" wire:model="f.{{ $feld }}">
                                @break

                            @default
                                <input id="f-{{ $feld }}" type="text" class="form-control" wire:model="f.{{ $feld }}">
                        @endswitch
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</div>
