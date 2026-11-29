{{-- Pfad: resources/views/livewire/abnahme/_abschnitt.blade.php --}}
{{--
    Erwartet:
      $nr, $titel, $icon, $felder ([feld, "Label DE / IT", typ, breite]), $optionen
      $prefix  – wire:model-Präfix, z.B. "f" oder "kamine.0"
      $werte   – aktuelle Werte (Array) für Anzeige/Status
      $uid     – eindeutiger Schlüssel (für IDs der Radio-Buttons)
--}}
@php $anker = str_replace('.', '-', $nr); @endphp
<div class="ab-karte" id="abschnitt-{{ $anker }}" data-abschnitt="{{ $anker }}">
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
                    $alsButtons = $typ === 'select'
                        && count($opts) <= 4
                        && max(array_map('mb_strlen', $opts ?: [''])) <= 70;
                    $aktuell = $werte[$feld] ?? '';
                    $model = $prefix . '.' . $feld;
                    $htmlId = 'f-' . $uid . '-' . $feld;
                @endphp

                <div class="col-12 col-md-{{ $breite }}">
                    <label class="ab-label" for="{{ $htmlId }}">
                        {{ $labelDe }}
                        @if($labelIt)<span class="ab-label-it">{{ $labelIt }}</span>@endif
                    </label>

                    @if($alsButtons)
                        <div class="ab-optionen">
                            @foreach($opts as $i => $opt)
                                @php $farbe = \App\Models\Abnahmeprotokoll::wertFarbe($opt); @endphp
                                <input type="radio" class="btn-check" id="{{ $htmlId }}-{{ $i }}"
                                       wire:model.live="{{ $model }}" value="{{ $opt }}" autocomplete="off">
                                <label class="btn btn-sm btn-outline-{{ $farbe }} ab-opt" for="{{ $htmlId }}-{{ $i }}">{{ $opt }}</label>
                            @endforeach
                            @if($aktuell !== '' && $aktuell !== null)
                                <button type="button" class="btn btn-sm btn-link text-muted px-1"
                                        wire:click="$set('{{ $model }}', '')" title="Auswahl entfernen">
                                    <i class="bi bi-x-circle"></i>
                                </button>
                            @endif
                        </div>
                    @else
                        @switch($typ)
                            @case('select')
                                <select id="{{ $htmlId }}"
                                        class="form-select {{ $aktuell ? 'ab-gefuellt' : '' }}"
                                        wire:model.live="{{ $model }}">
                                    <option value="">– bitte wählen / prego scegliere –</option>
                                    @foreach($opts as $opt)
                                        <option value="{{ $opt }}">{{ $opt }}</option>
                                    @endforeach
                                </select>
                                @break

                            @case('textarea')
                                <textarea id="{{ $htmlId }}" class="form-control" rows="2" wire:model="{{ $model }}"></textarea>
                                @break

                            @case('date')
                                <input id="{{ $htmlId }}" type="date" class="form-control" wire:model="{{ $model }}">
                                @break

                            @case('number')
                                <input id="{{ $htmlId }}" type="number" min="0" inputmode="numeric" class="form-control" wire:model="{{ $model }}">
                                @break

                            @default
                                <input id="{{ $htmlId }}" type="text" class="form-control" wire:model="{{ $model }}">
                        @endswitch
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</div>
