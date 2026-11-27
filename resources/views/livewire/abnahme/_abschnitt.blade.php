{{-- Pfad: resources/views/livewire/abnahme/_abschnitt.blade.php --}}
{{-- Erwartet: $titel, $felder ([feld, label, typ, breite]), $optionen --}}
<fieldset class="abnahme-abschnitt">
    <legend>{{ $titel }}</legend>
    <div class="row g-2">
        @foreach($felder as [$feld, $label, $typ, $breite])
            <div class="col-12 col-md-{{ $breite }}">
                <label class="form-label small mb-1" for="f-{{ $feld }}">{{ $label }}</label>

                @switch($typ)
                    @case('select')
                        <select id="f-{{ $feld }}" class="form-select form-select-sm" wire:model="f.{{ $feld }}">
                            <option value="">-- bitte wählen / prego scegliere --</option>
                            @foreach($optionen[$feld] ?? [] as $opt)
                                <option value="{{ $opt }}">{{ $opt }}</option>
                            @endforeach
                        </select>
                        @break

                    @case('textarea')
                        <textarea id="f-{{ $feld }}" class="form-control form-control-sm" rows="2" wire:model="f.{{ $feld }}"></textarea>
                        @break

                    @case('date')
                        <input id="f-{{ $feld }}" type="date" class="form-control form-control-sm" wire:model="f.{{ $feld }}">
                        @break

                    @case('number')
                        <input id="f-{{ $feld }}" type="number" min="0" class="form-control form-control-sm" wire:model="f.{{ $feld }}">
                        @break

                    @default
                        <input id="f-{{ $feld }}" type="text" class="form-control form-control-sm" wire:model="f.{{ $feld }}">
                @endswitch
            </div>
        @endforeach
    </div>
</fieldset>
