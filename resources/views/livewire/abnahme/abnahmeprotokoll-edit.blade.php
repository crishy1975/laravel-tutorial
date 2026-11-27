{{-- Pfad: resources/views/livewire/abnahme/abnahmeprotokoll-edit.blade.php --}}
@php
    /**
     * Feld-Definitionen: [feld, Label DE/IT, typ, spaltenbreite md]
     * typ: text | number | textarea | select | date
     */
    $abschnitte = [
        '1. Ergebnis der Abgasanlage / Risultato del sistema di evacuazione' => [
            ['ergebnis',           'Ergebnis / Risultato',              'select', 4],
            ['abgasanlage_nr',     'Nummer Abgasanlage / n. sistema',   'number', 2],
            ['abgasanlage_von',    'von / di',                          'number', 2],
            ['ergebnis_bemerkung', 'Bemerkung / descrizione',           'textarea', 12],
        ],
        '3.1 Gerät / Apparecchio' => [
            ['geraet_anzahl',      'Anzahl Geräte / n. apparecchi',     'number', 2],
            ['geraet_leistung_kw', 'Leistung kW / potenzialità kW',     'text', 2],
            ['brennstoff',         'Brennstoff / combustibile',         'select', 4],
            ['geraet_typ',         'Typ / tipo',                        'select', 4],
            ['verwendung',         'Verwendung / utilizzo',             'select', 4],
        ],
        '3.2 Abgasanlage / Sistema di evacuazione fumi' => [
            ['kamin_zustand',   'Zustand / stato',                    'select', 4],
            ['kamin_typ',       'Typ / tipo',                         'select', 4],
            ['norm',            'Angewandte Norm / Normativa applicata', 'select', 4],
            ['laenge_m',        'Länge m / lunghezza m',              'text', 2],
            ['durchmesser_mm',  'Durchmesser mm / diametro mm',       'text', 2],
            ['kamin_bemerkung', 'Bemerkung / annotazione',            'textarea', 8],
        ],
        '3.3 Material / Materiale' => [
            ['mat_innen',      'Innere Schicht / parete interna',                     'select', 4],
            ['mat_aussen',     'Äußere Schicht / parete esterna',                     'select', 4],
            ['mat_isolierung', 'Isolierung, mittlere Schicht / isolamento, strato intermedio', 'select', 4],
            ['mat_bemerkung',  'Bemerkung / annotazione',                             'textarea', 12],
        ],
    ];

    $abschnitte2 = [
        '3.5 Konformitätserklärung Kamin / Dichiarazione di conformità camino' => [
            ['konf_kamin_vorhanden', 'Vorhanden / presente',             'select', 2],
            ['konf_kamin_nr',        'Nr. / n.',                         'text', 2],
            ['konf_kamin_datum',     'Datum / data',                     'date', 3],
            ['konf_kamin_von',       'ausgestellt von / rilasciata da',  'text', 5],
        ],
        '3.6 Konformitätserklärung Feuerstätte / Dichiarazione di conformità impianto' => [
            ['konf_geraet_vorhanden', 'Vorhanden / presente',            'select', 2],
            ['konf_geraet_nr',        'Nr. / n.',                        'text', 2],
            ['konf_geraet_datum',     'Datum / data',                    'date', 3],
            ['konf_geraet_von',       'ausgestellt von / rilasciata da', 'text', 5],
        ],
        '3.7 Zulassung / Certificazione' => [
            ['zul_temp_c',         'max. Durchschnittstemp. °C / temp. media mass. °C',  'text', 3],
            ['zul_betriebsweise',  'Betriebsweise / funzione',                           'select', 3],
            ['zul_abstand_mm',     'Abstand brennb. Mat. mm / distanza mat. comb. mm',   'text', 3],
            ['zul_ausbrandsicher', 'Ausbrandsicher / resistente al fuoco',               'select', 3],
            ['zul_kondensat',      'Kondensatbeständig / resistente all\'umido',         'select', 6],
            ['zul_kennzeichnung',  'Kennzeichnung / designazione',                       'text', 6],
        ],
        '4.1 Ergebnisse der Überprüfung / Risultati del controllo' => [
            ['erg_struktur',        'Strukturelle Eigenschaften / caratteristiche strutturali', 'select', 4],
            ['erg_zuluft',          'Zuluft / aerazione',                                       'select', 4],
            ['erg_dichtheit',       'Dichtheit / tenuta',                                       'select', 4],
            ['erg_innenbeschau',    'Innenbeschau / videoispezione',                            'select', 4],
            ['erg_sicherheit_dach', 'Sicherheitsvorrichtung Dach / dispositivi anticaduta',     'select', 4],
            ['datum',               'Datum / data',                                             'date', 4],
            ['erg_bemerkung',       'Bemerkung / note',                                         'textarea', 12],
        ],
        '6. Anlage / Allegato' => [
            ['anlage_text', 'Anlage / allegato', 'textarea', 12],
        ],
    ];
@endphp

<div class="container-fluid px-2 px-md-3">
    <div class="card shadow-sm border-0">

        {{-- Header --}}
        <div class="card-header bg-white py-2 py-md-3">
            <div class="d-flex justify-content-between align-items-center gap-2">
                <div class="min-width-0">
                    <h4 class="mb-0 fs-5">
                        <i class="bi bi-clipboard-check"></i>
                        <span class="d-none d-sm-inline">Technischer Bericht / Relazione tecnica</span>
                        <span class="d-sm-none">Abnahme</span>
                        @if($protokollId)
                            <small class="text-muted">#{{ $protokollId }}</small>
                        @endif
                    </h4>
                    @if($gebaeude)
                        <a href="{{ route('gebaeude.edit', $gebaeude->id) }}" class="small text-decoration-none">
                            <i class="bi bi-building"></i>
                            {{ $gebaeude->codex }} – {{ $gebaeude->gebaeude_name }} · {{ $gebaeude->adresse_kurz }}
                        </a>
                    @endif
                </div>
                <a href="{{ route('abnahme.index') }}" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-list-ul"></i>
                    <span class="d-none d-sm-inline">Liste</span>
                </a>
            </div>
        </div>

        {{-- Meldungen --}}
        @if(session('abnahme_meldung'))
            <div class="alert alert-success py-2 mt-2 mx-2 mx-md-3 mb-0">
                <i class="bi bi-check-circle-fill me-1"></i> {{ session('abnahme_meldung') }}
            </div>
        @endif
        @if($meldung)
            <div class="alert alert-success py-2 mt-2 mx-2 mx-md-3 mb-0" wire:key="meldung-{{ now()->timestamp }}">
                <i class="bi bi-check-circle-fill me-1"></i> {{ $meldung }}
            </div>
        @endif
        @if($fehler)
            <div class="alert alert-danger py-2 mt-2 mx-2 mx-md-3 mb-0">
                <i class="bi bi-x-circle-fill me-1"></i> {{ $fehler }}
            </div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger py-2 mt-2 mx-2 mx-md-3 mb-0">
                @foreach($errors->all() as $e)
                    <div class="small">{{ $e }}</div>
                @endforeach
            </div>
        @endif

        <form wire:submit="speichern" class="p-2 p-md-3">

            {{-- Kopf --}}
            <div class="row g-2 mb-3">
                <div class="col-6 col-md-3">
                    <label class="form-label small mb-1">Überprüfung Nr. / Verifica n.</label>
                    <input type="text" class="form-control form-control-sm" wire:model="f.pruefung_nr">
                </div>
            </div>

            {{-- Abschnitt 1 --}}
            @foreach(array_slice($abschnitte, 0, 1, true) as $titel => $felder)
                @include('livewire.abnahme._abschnitt', compact('titel', 'felder', 'optionen'))
            @endforeach

            {{-- Abschnitt 2: Erkennungsdaten --}}
            <fieldset class="abnahme-abschnitt">
                <legend>2. Allgemeine Erkennungsdaten / Dati identificativi</legend>

                {{-- 2.1 Kaminkehrer --}}
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="fw-semibold small">2.1 Kaminkehrer / Spazzacamino</span>
                    <button type="button" class="btn btn-link btn-sm p-0" wire:click="kaminkehrerNeuLaden" title="Standardwerte laden">
                        <i class="bi bi-arrow-repeat"></i>
                    </button>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-4"><input type="text" class="form-control form-control-sm" wire:model="f.kk_name" placeholder="Name / Nome"></div>
                    <div class="col-md-4"><input type="text" class="form-control form-control-sm" wire:model="f.kk_anschrift" placeholder="Anschrift / Indirizzo"></div>
                    <div class="col-md-4"><input type="text" class="form-control form-control-sm" wire:model="f.kk_wohnort" placeholder="Wohnort / Residenza"></div>
                </div>

                {{-- 2.2 Standort --}}
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="fw-semibold small">2.2 Standort / Ubicazione dell'intervento</span>
                    <button type="button" class="btn btn-link btn-sm p-0" wire:click="standortNeuLaden" title="Aus Gebäude neu laden">
                        <i class="bi bi-arrow-repeat"></i> <span class="d-none d-sm-inline small">aus Gebäude</span>
                    </button>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-md-4"><input type="text" class="form-control form-control-sm" wire:model="f.st_name" placeholder="Name / Nome"></div>
                    <div class="col-md-4"><input type="text" class="form-control form-control-sm" wire:model="f.st_anschrift" placeholder="Anschrift / Indirizzo"></div>
                    <div class="col-md-4"><input type="text" class="form-control form-control-sm" wire:model="f.st_wohnort" placeholder="Wohnort / Residenza"></div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-4">
                        <label class="form-label small mb-1">Bauparzelle / particella edificiale</label>
                        <textarea class="form-control form-control-sm" rows="2" wire:model="f.st_bauparzelle"></textarea>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small mb-1">Baukonzession / concessione edilizia</label>
                        <textarea class="form-control form-control-sm" rows="2" wire:model="f.st_baukonzession"></textarea>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small mb-1">Beschreibung / descrizione</label>
                        <textarea class="form-control form-control-sm" rows="2" wire:model="f.st_beschreibung"></textarea>
                    </div>
                </div>

                {{-- 2.3 Besitzer --}}
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="fw-semibold small">2.3 Besitzer / Proprietario dell'impianto</span>
                    <button type="button" class="btn btn-link btn-sm p-0" wire:click="besitzerNeuLaden" title="Aus Rechnungsempfänger neu laden">
                        <i class="bi bi-arrow-repeat"></i> <span class="d-none d-sm-inline small">aus Rechnungsempfänger</span>
                    </button>
                </div>
                <div class="row g-2">
                    <div class="col-md-4"><input type="text" class="form-control form-control-sm" wire:model="f.bes_name" placeholder="Name / Nome"></div>
                    <div class="col-md-4"><input type="text" class="form-control form-control-sm" wire:model="f.bes_anschrift" placeholder="Anschrift / Indirizzo"></div>
                    <div class="col-md-4"><input type="text" class="form-control form-control-sm" wire:model="f.bes_wohnort" placeholder="Wohnort / Residenza"></div>
                </div>
            </fieldset>

            {{-- Abschnitte 3.1 – 3.3 --}}
            @foreach(array_slice($abschnitte, 1, null, true) as $titel => $felder)
                @include('livewire.abnahme._abschnitt', compact('titel', 'felder', 'optionen'))
            @endforeach

            {{-- 3.4 Installationsfirma --}}
            <fieldset class="abnahme-abschnitt">
                <legend>3.4 Installationsfirma / Installatore del camino</legend>
                <div class="row g-2">
                    <div class="col-md-6 position-relative">
                        <label class="form-label small mb-1">Aus Adressen suchen / cerca</label>
                        <input type="text" class="form-control form-control-sm"
                               wire:model.live.debounce.300ms="sucheInst"
                               placeholder="mind. 2 Zeichen…" autocomplete="off">
                        @if($instTreffer->isNotEmpty())
                            <div class="list-group position-absolute w-100 shadow-sm abnahme-dropdown">
                                @foreach($instTreffer as $a)
                                    <button type="button" class="list-group-item list-group-item-action py-1 small"
                                            wire:click="waehleInstallateur({{ $a->id }})"
                                            wire:key="inst-{{ $a->id }}">
                                        <strong>{{ $a->name }}</strong>
                                        <span class="text-muted">· {{ trim($a->strasse . ' ' . $a->hausnummer) }}, {{ trim($a->plz . ' ' . $a->wohnort) }}</span>
                                    </button>
                                @endforeach
                            </div>
                        @elseif(mb_strlen(trim($sucheInst)) >= 2)
                            <div class="small text-muted mt-1">Keine Treffer</div>
                        @endif
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small mb-1">Name / Nome</label>
                        <div class="input-group input-group-sm">
                            <input type="text" class="form-control" wire:model="f.inst_name">
                            @if($installateurId)
                                <span class="input-group-text text-success" title="Mit Adresse verknüpft"><i class="bi bi-link-45deg"></i></span>
                                <button type="button" class="btn btn-outline-secondary" wire:click="installateurEntfernen" title="Verknüpfung entfernen">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            @endif
                        </div>
                    </div>
                </div>
            </fieldset>

            {{-- Abschnitte 3.5 – 6 --}}
            @foreach($abschnitte2 as $titel => $felder)
                @include('livewire.abnahme._abschnitt', compact('titel', 'felder', 'optionen'))
            @endforeach

            {{-- Footer --}}
            <div class="card-footer bg-white sticky-bottom-mobile py-2 px-0 mt-3">
                <div class="d-flex flex-wrap gap-2 justify-content-end">
                    @if($protokollId)
                        <button type="button" class="btn btn-outline-danger me-auto"
                                wire:click="loeschen"
                                wire:confirm="Abnahmeprotokoll wirklich löschen?">
                            <i class="bi bi-trash"></i>
                            <span class="d-none d-sm-inline">Löschen</span>
                        </button>
                        <button type="button" class="btn btn-outline-secondary"
                                wire:click="kopieren"
                                wire:confirm="Kopie für die nächste Abgasanlage anlegen? (Vorher speichern!)">
                            <i class="bi bi-copy"></i>
                            <span class="d-none d-sm-inline">Kopieren</span>
                        </button>
                        <a href="{{ route('abnahme.pdf', $protokollId) }}" target="_blank" class="btn btn-outline-primary">
                            <i class="bi bi-file-earmark-pdf"></i>
                            <span class="d-none d-sm-inline">PDF</span>
                        </a>
                    @endif
                    <button type="submit" class="btn btn-primary">
                        <span wire:loading.remove wire:target="speichern"><i class="bi bi-save"></i></span>
                        <span wire:loading wire:target="speichern" class="spinner-border spinner-border-sm"></span>
                        Speichern
                    </button>
                </div>
            </div>
        </form>
    </div>

    <style>
        .abnahme-abschnitt {
            border: 1px solid #dee2e6;
            border-radius: .375rem;
            padding: .5rem .75rem .75rem;
            margin-bottom: .75rem;
        }
        .abnahme-abschnitt legend {
            float: none;
            width: auto;
            font-size: .9rem;
            font-weight: 600;
            padding: 0 .35rem;
            margin-bottom: .25rem;
            color: #0d6efd;
        }
        .abnahme-dropdown {
            z-index: 1050;
            max-height: 260px;
            overflow-y: auto;
        }
        .min-width-0 { min-width: 0; }
        @media (max-width: 575.98px) {
            .sticky-bottom-mobile {
                position: sticky;
                bottom: 0;
                z-index: 100;
                box-shadow: 0 -2px 10px rgba(0,0,0,.1);
            }
        }
        @media (max-width: 767.98px) {
            .abnahme-abschnitt .form-control,
            .abnahme-abschnitt .form-select {
                min-height: 44px;
                font-size: 16px !important;
            }
        }
    </style>
</div>
