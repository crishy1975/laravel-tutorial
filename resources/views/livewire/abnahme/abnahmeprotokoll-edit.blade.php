{{-- Pfad: resources/views/livewire/abnahme/abnahmeprotokoll-edit.blade.php --}}
@php
    /**
     * Feld-Definitionen pro Kamin: [feld, "Label DE / Label IT", typ, spaltenbreite md]
     * Selects mit ≤ 4 kurzen Optionen werden automatisch als Buttons dargestellt.
     */
    $teil3a = [
        ['3.1', '3.1 Gerät / Apparecchio raccordato', 'bi-fire', [
            ['geraet_anzahl',      'Anzahl Geräte / n. apparecchi',     'number', 3],
            ['geraet_leistung_kw', 'Leistung kW / potenzialità kW',     'text', 3],
            ['brennstoff',         'Brennstoff / combustibile',         'select', 6],
            ['geraet_typ',         'Typ / tipo',                        'select', 6],
            ['verwendung',         'Verwendung / utilizzo',             'select', 6],
        ]],
        ['3.2', '3.2 Abgasanlage / Sistema di evacuazione fumi', 'bi-bricks', [
            ['kamin_zustand',   'Zustand / stato',                       'select', 12],
            ['kamin_typ',       'Typ / tipo',                            'select', 6],
            ['norm',            'Angewandte Norm / normativa applicata', 'select', 6],
            ['laenge_m',        'Länge m / lunghezza m',                 'text', 3],
            ['durchmesser_mm',  'Durchmesser mm / diametro mm',          'text', 3],
            ['kamin_bemerkung', 'Bemerkung / annotazione',               'textarea', 6],
        ]],
        ['3.3', '3.3 Material / Materiale del camino', 'bi-layers', [
            ['mat_innen',      'Innere Schicht / parete interna',            'select', 4],
            ['mat_aussen',     'Äußere Schicht / parete esterna',            'select', 4],
            ['mat_isolierung', 'Isolierung / isolamento, strato intermedio', 'select', 4],
            ['mat_bemerkung',  'Bemerkung / annotazione',                    'textarea', 12],
        ]],
    ];

    $teil3b = [
        ['3.5', '3.5 Konformität Kamin / Dichiarazione di conformità camino', 'bi-patch-check', [
            ['konf_kamin_vorhanden', 'Vorhanden / presente',            'select', 4],
            ['konf_kamin_nr',        'Nr. / n.',                        'text', 2],
            ['konf_kamin_datum',     'Datum / data',                    'date', 2],
            ['konf_kamin_von',       'ausgestellt von / rilasciata da', 'text', 4],
        ]],
        ['3.6', '3.6 Konformität Feuerstätte / Dichiarazione di conformità impianto', 'bi-patch-check', [
            ['konf_geraet_vorhanden', 'Vorhanden / presente',            'select', 4],
            ['konf_geraet_nr',        'Nr. / n.',                        'text', 2],
            ['konf_geraet_datum',     'Datum / data',                    'date', 2],
            ['konf_geraet_von',       'ausgestellt von / rilasciata da', 'text', 4],
        ]],
        ['3.7', '3.7 Zulassung / Certificazione', 'bi-award', [
            ['zul_temp_c',         'max. Durchschnittstemp. °C / temp. media mass. °C',    'text', 3],
            ['zul_abstand_mm',     'Abstand brennb. Material mm / distanza mat. comb. mm', 'text', 3],
            ['zul_kennzeichnung',  'Kennzeichnung / designazione',                         'text', 6],
            ['zul_betriebsweise',  'Betriebsweise / funzione',                             'select', 6],
            ['zul_ausbrandsicher', 'Ausbrandsicher / resistente al fuoco',                 'select', 6],
            ['zul_kondensat',      'Kondensatbeständig / resistente all\'umido',           'select', 12],
        ]],
        ['4', '4. Ergebnisse der Überprüfung / Risultati del controllo', 'bi-clipboard2-pulse', [
            ['erg_struktur',        'Strukturelle Eigenschaften / caratteristiche strutturali', 'select', 12],
            ['erg_zuluft',          'Zuluft / aerazione',                                       'select', 12],
            ['erg_dichtheit',       'Dichtheit / tenuta',                                       'select', 12],
            ['erg_innenbeschau',    'Innenbeschau / videoispezione',                            'select', 12],
            ['erg_sicherheit_dach', 'Absturzsicherung Dach / dispositivi anticaduta sul tetto', 'select', 12],
            ['erg_bemerkung',       'Bemerkung / note',                                         'textarea', 12],
        ]],
    ];

    $teil6 = ['6', '6. Anlage / Allegato', 'bi-paperclip', [
        ['anlage_text', 'Anlage / allegato', 'textarea', 12],
    ]];

    // Aktiver Kamin
    $k      = $kamine[$aktiv] ?? [];
    $kUid   = $k['uid'] ?? 'x';
    $kPref  = 'kamine.' . $aktiv;
    $anzahlKamine = count($kamine);

    // Fortschritt über alle Kamine
    $auswahlFelder = array_keys($optionen);
    $gesamtFelder = count($auswahlFelder) * max(1, $anzahlKamine);
    $gefuellt = 0;
    foreach ($kamine as $km) {
        foreach ($auswahlFelder as $af) {
            if (($km[$af] ?? '') !== '') $gefuellt++;
        }
    }
    $prozent = $gesamtFelder ? round($gefuellt / $gesamtFelder * 100) : 0;

    $gesamtFarbe = \App\Models\Abnahmeprotokoll::wertFarbe($gesamt);
    $istSigniert = (bool) $versand?->istSigniert();

    $navi = [
        ['2', '2', 'Personen'], ['kamine', '🔥', 'Kamine'], ['1', '1', 'Ergebnis'],
        ['3-1', '3.1', 'Gerät'], ['3-2', '3.2', 'Kamin'], ['3-3', '3.3', 'Material'], ['3-4', '3.4', 'Installateur'],
        ['3-5', '3.5', 'Konformität'], ['3-7', '3.7', 'Zulassung'], ['4', '4', 'Prüfung'], ['6', '6', 'Anlage'],
    ];
@endphp

<div class="container-fluid px-2 px-md-3 pb-5 abnahme">

    {{-- ═══ HERO ═══ --}}
    <div class="ab-hero mb-3">
        <div class="d-flex justify-content-between align-items-start gap-3">
            <div class="min-width-0">
                <div class="ab-hero-label">
                    <i class="bi bi-clipboard-check"></i> Technischer Bericht · Relazione tecnica
                    @if($protokollId) <span class="opacity-75">#{{ $protokollId }}</span> @endif
                </div>
                @if($gebaeude)
                    <h1 class="ab-hero-titel text-truncate">
                        {{ $gebaeude->gebaeude_name ?: $gebaeude->adresse_kurz }}
                    </h1>
                    <a href="{{ route('gebaeude.edit', $gebaeude->id) }}" class="ab-hero-link">
                        <i class="bi bi-building"></i>
                        <strong>{{ $gebaeude->codex }}</strong> · {{ $gebaeude->adresse_kurz }}, {{ trim($gebaeude->plz . ' ' . $gebaeude->wohnort) }}
                    </a>
                @endif
            </div>
            <div class="d-flex flex-column align-items-end gap-2 flex-shrink-0">
                <a href="{{ route('abnahme.index') }}" class="btn btn-light btn-sm">
                    <i class="bi bi-list-ul"></i><span class="d-none d-sm-inline ms-1">Liste</span>
                </a>
                <span class="badge rounded-pill fs-6 bg-{{ $gesamt ? $gesamtFarbe : 'light text-dark' }}" title="Gesamtergebnis aller Kamine">
                    @if(!$gesamt) offen
                    @elseif($gesamtFarbe === 'success') <i class="bi bi-check-circle"></i> geeignet
                    @else <i class="bi bi-x-circle"></i> nicht geeignet
                    @endif
                </span>
                @if($istSigniert)
                    <span class="badge rounded-pill bg-light text-primary"><i class="bi bi-patch-check-fill"></i> digital signiert</span>
                @endif
                @if($versand?->versendet_am)
                    <span class="small text-white-50 text-end" title="{{ $versand->versendet_an }}">
                        <i class="bi bi-envelope-check"></i> versendet {{ $versand->versendet_am->format('d.m.Y H:i') }}
                    </span>
                @endif
            </div>
        </div>

        <fieldset @disabled($istSigniert) class="ab-sperre">
            <div class="row g-2 mt-2 align-items-end">
                <div class="col-6 col-md-3">
                    <label class="ab-hero-feld-label">Überprüfung Nr. · Verifica n.</label>
                    <input type="text" class="form-control form-control-sm ab-hero-input" wire:model="f.pruefung_nr">
                </div>
                <div class="col-6 col-md-3">
                    <label class="ab-hero-feld-label">Datum · data</label>
                    <input type="date" class="form-control form-control-sm ab-hero-input" wire:model="f.datum">
                </div>
                <div class="col-12 col-md-6">
                    <div class="d-flex justify-content-between ab-hero-feld-label">
                        <span>Ausgefüllt · {{ $anzahlKamine }} {{ $anzahlKamine === 1 ? 'Kamin' : 'Kamine' }}</span><span>{{ $gefuellt }} / {{ $gesamtFelder }}</span>
                    </div>
                    <div class="progress ab-progress">
                        <div class="progress-bar bg-{{ $prozent == 100 ? 'success' : 'info' }}" style="width: {{ $prozent }}%"></div>
                    </div>
                </div>
            </div>
        </fieldset>
    </div>

    {{-- ═══ SCHNELLNAVIGATION ═══ --}}
    <nav class="ab-navi mb-3">
        @foreach($navi as [$anker, $nrLabel, $text])
            <button type="button" class="ab-navi-link"
                    onclick="document.querySelector('[data-abschnitt=&quot;{{ $anker }}&quot;]')?.scrollIntoView({ behavior: 'smooth', block: 'start' })">
                <span class="ab-navi-nr">{{ $nrLabel }}</span> {{ $text }}
            </button>
        @endforeach
    </nav>

    {{-- ═══ MELDUNGEN ═══ --}}
    @if(session('abnahme_meldung'))
        <div class="alert alert-success py-2 shadow-sm"><i class="bi bi-check-circle-fill me-1"></i> {{ session('abnahme_meldung') }}</div>
    @endif
    @if($fehler)
        <div class="alert alert-danger py-2 shadow-sm"><i class="bi bi-x-circle-fill me-1"></i> {{ $fehler }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger py-2 shadow-sm">
            @foreach($errors->all() as $e)<div class="small">{{ $e }}</div>@endforeach
        </div>
    @endif

    {{-- ═══ DIGITALE SIGNATUR ═══ --}}
    @if($protokollId)
        @if($istSigniert)
            <div class="ab-signatur ab-signatur-ok mb-3" data-abschnitt="signatur">
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <i class="bi bi-patch-check-fill ab-signatur-icon text-success"></i>
                    <div class="flex-grow-1 min-width-0">
                        <div class="fw-bold">Digital signiert · firmato digitalmente</div>
                        <div class="small text-muted text-truncate">
                            {{ $versand->signiert_dateiname }} · {{ strtoupper($versand->signiert_typ) }} · {{ $versand->signiert_am?->format('d.m.Y H:i') }}
                        </div>
                        <div class="small text-muted"><i class="bi bi-lock-fill"></i> Protokoll gesperrt – per E-Mail wird die signierte Datei versendet.</div>
                    </div>
                    <div class="d-flex gap-2">
                        <a href="{{ route('abnahme.signiert', $protokollId) }}" target="_blank" class="btn btn-success btn-sm">
                            <i class="bi bi-download"></i> Signierte Datei
                        </a>
                        <button type="button" class="btn btn-outline-danger btn-sm" wire:click="signaturEntfernen"
                                wire:confirm="Signatur wirklich entfernen? Das Protokoll wird wieder bearbeitbar und muss neu signiert werden.">
                            <i class="bi bi-unlock"></i><span class="d-none d-sm-inline ms-1">Signatur entfernen</span>
                        </button>
                    </div>
                </div>
            </div>
        @else
            <div class="ab-signatur ab-signatur-offen mb-3" data-abschnitt="signatur">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <i class="bi bi-pen ab-signatur-icon text-warning"></i>
                    <div>
                        <div class="fw-bold">Digitale Signatur fehlt · firma digitale mancante</div>
                        <div class="small text-muted">Das Protokoll muss vor dem Versand qualifiziert signiert werden.</div>
                    </div>
                </div>
                <div class="row g-2">
                    <div class="col-12 col-md-4">
                        <div class="ab-schritt">
                            <span class="ab-schritt-nr">1</span>
                            <div class="flex-grow-1">
                                <div class="small fw-semibold">PDF herunterladen</div>
                                <a href="{{ route('abnahme.pdf', ['id' => $protokollId, 'download' => 1]) }}" class="btn btn-sm btn-outline-primary mt-1">
                                    <i class="bi bi-download"></i> PDF
                                </a>
                                <div class="ab-schritt-hinweis">vorher speichern!</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-md-4">
                        <div class="ab-schritt">
                            <span class="ab-schritt-nr">2</span>
                            <div class="flex-grow-1">
                                <div class="small fw-semibold">Mit Firma-digitale-Software signieren</div>
                                <div class="ab-schritt-hinweis">z. B. ArubaSign, Dike, FirmaCerta – als PAdES (.pdf) oder CAdES (.p7m)</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-md-4">
                        <div class="ab-schritt">
                            <span class="ab-schritt-nr">3</span>
                            <div class="flex-grow-1 min-width-0">
                                <div class="small fw-semibold">Signierte Datei hochladen</div>
                                <label class="btn btn-sm btn-warning mt-1 mb-0">
                                    <span wire:loading.remove wire:target="signierteDatei"><i class="bi bi-upload"></i> Datei wählen</span>
                                    <span wire:loading wire:target="signierteDatei"><span class="spinner-border spinner-border-sm"></span> wird geprüft…</span>
                                    <input type="file" class="d-none" accept=".pdf,.p7m" wire:model="signierteDatei">
                                </label>
                                <div class="ab-schritt-hinweis">.pdf oder .p7m, max. 20 MB</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    @endif

    <form wire:submit="speichern">

        {{-- ═══ 2. PERSONEN (einmal pro Protokoll) ═══ --}}
        <fieldset @disabled($istSigniert) class="ab-sperre">
        <div class="ab-karte" id="abschnitt-2" data-abschnitt="2">
            <div class="ab-kopf">
                <span class="ab-nr">2</span>
                <i class="bi bi-people ab-icon"></i>
                <span class="ab-titel">Allgemeine Erkennungsdaten</span>
                <span class="ab-titel-it">Dati identificativi</span>
            </div>
            <div class="ab-body">
                <div class="row g-3">
                    <div class="col-12 col-lg-4">
                        <div class="ab-person">
                            <div class="ab-person-kopf">
                                <span><i class="bi bi-person-badge"></i> 2.1 Kaminkehrer <span class="ab-label-it">spazzacamino</span></span>
                                <button type="button" class="btn btn-sm btn-link p-0" wire:click="kaminkehrerNeuLaden" title="Standardwerte laden">
                                    <i class="bi bi-arrow-repeat"></i>
                                </button>
                            </div>
                            <input type="text" class="form-control form-control-sm mb-2" wire:model="f.kk_name" placeholder="Name / Nome">
                            <input type="text" class="form-control form-control-sm mb-2" wire:model="f.kk_anschrift" placeholder="Anschrift / Indirizzo">
                            <input type="text" class="form-control form-control-sm" wire:model="f.kk_wohnort" placeholder="Wohnort / Residenza">
                        </div>
                    </div>
                    <div class="col-12 col-lg-4">
                        <div class="ab-person">
                            <div class="ab-person-kopf">
                                <span><i class="bi bi-geo-alt"></i> 2.2 Standort <span class="ab-label-it">ubicazione</span></span>
                                <button type="button" class="btn btn-sm btn-link p-0" wire:click="standortNeuLaden" title="Aus Gebäude neu laden">
                                    <i class="bi bi-arrow-repeat"></i>
                                </button>
                            </div>
                            <input type="text" class="form-control form-control-sm mb-2" wire:model="f.st_name" placeholder="Name / Nome">
                            <input type="text" class="form-control form-control-sm mb-2" wire:model="f.st_anschrift" placeholder="Anschrift / Indirizzo">
                            <input type="text" class="form-control form-control-sm" wire:model="f.st_wohnort" placeholder="Wohnort / Residenza">
                        </div>
                    </div>
                    <div class="col-12 col-lg-4">
                        <div class="ab-person">
                            <div class="ab-person-kopf">
                                <span><i class="bi bi-person-vcard"></i> 2.3 Besitzer <span class="ab-label-it">proprietario</span></span>
                                <button type="button" class="btn btn-sm btn-link p-0" wire:click="besitzerNeuLaden" title="Aus Rechnungsempfänger neu laden">
                                    <i class="bi bi-arrow-repeat"></i>
                                </button>
                            </div>
                            <input type="text" class="form-control form-control-sm mb-2" wire:model="f.bes_name" placeholder="Name / Nome">
                            <input type="text" class="form-control form-control-sm mb-2" wire:model="f.bes_anschrift" placeholder="Anschrift / Indirizzo">
                            <input type="text" class="form-control form-control-sm" wire:model="f.bes_wohnort" placeholder="Wohnort / Residenza">
                        </div>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="ab-label">Bauparzelle <span class="ab-label-it">particella edificiale</span></label>
                        <textarea class="form-control" rows="2" wire:model="f.st_bauparzelle"></textarea>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="ab-label">Baukonzession <span class="ab-label-it">concessione edilizia</span></label>
                        <textarea class="form-control" rows="2" wire:model="f.st_baukonzession"></textarea>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="ab-label">Beschreibung <span class="ab-label-it">descrizione</span></label>
                        <textarea class="form-control" rows="2" wire:model="f.st_beschreibung"></textarea>
                    </div>
                </div>
            </div>
        </div>
        </fieldset>

        {{-- ═══ KAMINE: Auswahl + Verwaltung ═══ --}}
        <div class="ab-kamine mb-3" data-abschnitt="kamine">
            <div class="d-flex align-items-center gap-2 mb-2">
                <i class="bi bi-fire text-danger"></i>
                <span class="fw-bold">Kamine / Abgasanlagen</span>
                <span class="badge bg-secondary">{{ $anzahlKamine }}</span>
                <small class="text-muted d-none d-md-inline">· Abschnitte 1, 3 und 4 gelten pro Kamin</small>
            </div>

            <div class="ab-kamin-tabs">
                @foreach($kamine as $i => $km)
                    @php
                        $kmFarbe = \App\Models\Abnahmeprotokoll::wertFarbe($km['ergebnis'] ?? '');
                        $kmIcon = ($km['ergebnis'] ?? '') === '' ? 'bi-circle' : ($kmFarbe === 'success' ? 'bi-check-circle-fill' : 'bi-x-circle-fill');
                    @endphp
                    <button type="button" wire:key="tab-{{ $km['uid'] }}"
                            class="ab-kamin-tab {{ $i === $aktiv ? 'aktiv' : '' }}"
                            wire:click="kaminWaehlen({{ $i }})">
                        <i class="bi {{ $kmIcon }} text-{{ ($km['ergebnis'] ?? '') === '' ? 'muted' : $kmFarbe }}"></i>
                        <span class="fw-semibold">Kamin {{ $i + 1 }}</span>
                        @if(!empty($km['bezeichnung']))
                            <span class="ab-kamin-tab-bez">{{ \Illuminate\Support\Str::limit($km['bezeichnung'], 18) }}</span>
                        @endif
                    </button>
                @endforeach
                <button type="button" class="ab-kamin-tab ab-kamin-neu" wire:click="kaminHinzufuegen" @disabled($istSigniert)>
                    <i class="bi bi-plus-lg"></i> Kamin
                </button>
            </div>

            {{-- Werkzeugleiste für den aktiven Kamin --}}
            <div class="ab-kamin-werkzeug" wire:key="werkzeug-{{ $kUid }}">
                <div class="flex-grow-1 min-width-0">
                    <label class="ab-label mb-1">Bezeichnung Kamin {{ $aktiv + 1 }} <span class="ab-label-it">denominazione</span></label>
                    <input type="text" class="form-control form-control-sm" wire:key="bez-{{ $kUid }}" wire:model.blur="kamine.{{ $aktiv }}.bezeichnung"
                           placeholder="z. B. Heizraum Keller, Küche, Ofen Wohnzimmer…" @disabled($istSigniert)>
                </div>
                <div class="d-flex gap-1 align-self-end flex-wrap">
                    <button type="button" class="btn btn-sm btn-outline-secondary" title="Nach links"
                            wire:click="kaminVerschieben({{ $aktiv }}, -1)" @disabled($istSigniert || $aktiv === 0)>
                        <i class="bi bi-arrow-left"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" title="Nach rechts"
                            wire:click="kaminVerschieben({{ $aktiv }}, 1)" @disabled($istSigniert || $aktiv === $anzahlKamine - 1)>
                        <i class="bi bi-arrow-right"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-primary" wire:click="kaminDuplizieren" @disabled($istSigniert)
                            title="Diesen Kamin als Vorlage für einen neuen Kamin verwenden">
                        <i class="bi bi-copy"></i><span class="d-none d-sm-inline ms-1">Duplizieren</span>
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-danger" @disabled($istSigniert || $anzahlKamine <= 1)
                            wire:click="kaminEntfernen({{ $aktiv }})"
                            wire:confirm="Kamin {{ $aktiv + 1 }} wirklich entfernen? (Wird beim Speichern gelöscht)">
                        <i class="bi bi-trash"></i><span class="d-none d-sm-inline ms-1">Entfernen</span>
                    </button>
                </div>
            </div>
        </div>

        {{-- ═══ ABSCHNITTE DES AKTIVEN KAMINS ═══ --}}
        <fieldset @disabled($istSigniert) class="ab-sperre">
        <div wire:key="kamin-{{ $kUid }}" class="ab-kamin-bereich">

            <div class="ab-kamin-hinweis">
                <i class="bi bi-fire"></i> Kamin {{ $aktiv + 1 }} von {{ $anzahlKamine }}
                @if(!empty($k['bezeichnung'])) – <strong>{{ $k['bezeichnung'] }}</strong>@endif
            </div>

            {{-- 1. ERGEBNIS --}}
            <div class="ab-karte" id="abschnitt-1" data-abschnitt="1">
                <div class="ab-kopf">
                    <span class="ab-nr">1</span>
                    <i class="bi bi-check2-square ab-icon"></i>
                    <span class="ab-titel">Ergebnis der Abgasanlage</span>
                    <span class="ab-titel-it">Risultato del sistema di evacuazione</span>
                </div>
                <div class="ab-body">
                    <div class="row g-3">
                        <div class="col-12 col-md-7">
                            <div class="ab-ergebnis">
                                @foreach($optionen['ergebnis'] as $i => $opt)
                                    @php
                                        $farbe = \App\Models\Abnahmeprotokoll::wertFarbe($opt);
                                        [$de, $it] = explode('/', $opt, 2);
                                    @endphp
                                    <input type="radio" class="btn-check" id="erg-{{ $kUid }}-{{ $i }}"
                                           wire:model.live="{{ $kPref }}.ergebnis" value="{{ $opt }}" autocomplete="off">
                                    <label class="btn btn-outline-{{ $farbe }} ab-ergebnis-btn" for="erg-{{ $kUid }}-{{ $i }}">
                                        <i class="bi {{ $farbe === 'success' ? 'bi-check-circle' : 'bi-x-octagon' }}"></i>
                                        <span class="d-block fw-bold">{{ $de }}</span>
                                        <small class="d-block opacity-75">{{ $it }}</small>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                        <div class="col-12 col-md-5">
                            <label class="ab-label">Bemerkung <span class="ab-label-it">descrizione</span></label>
                            <textarea class="form-control" rows="3" wire:model="{{ $kPref }}.ergebnis_bemerkung"></textarea>
                        </div>
                    </div>
                </div>
            </div>

            {{-- 3.1 – 3.3 --}}
            @foreach($teil3a as [$nr, $titel, $icon, $felder])
                @include('livewire.abnahme._abschnitt', [
                    'nr' => $nr, 'titel' => $titel, 'icon' => $icon, 'felder' => $felder,
                    'optionen' => $optionen, 'prefix' => $kPref, 'werte' => $k, 'uid' => $kUid,
                ])
            @endforeach

            {{-- 3.4 INSTALLATIONSFIRMA --}}
            <div class="ab-karte" id="abschnitt-3-4" data-abschnitt="3-4">
                <div class="ab-kopf">
                    <span class="ab-nr">3.4</span>
                    <i class="bi bi-tools ab-icon"></i>
                    <span class="ab-titel">Installationsfirma</span>
                    <span class="ab-titel-it">Installatore del camino</span>
                </div>
                <div class="ab-body">
                    @if(!empty($k['installateur_id']) && !empty($k['inst_name']))
                        <div class="ab-gewaehlt">
                            <i class="bi bi-building-check fs-4 text-success"></i>
                            <div class="flex-grow-1 min-width-0">
                                <input type="text" class="form-control form-control-sm fw-semibold" wire:model="{{ $kPref }}.inst_name">
                                <small class="text-muted"><i class="bi bi-link-45deg"></i> mit Adresse verknüpft</small>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="installateurEntfernen" title="Andere Firma wählen">
                                <i class="bi bi-arrow-left-right"></i><span class="d-none d-sm-inline ms-1">Ändern</span>
                            </button>
                        </div>
                    @else
                        <div class="row g-3">
                            <div class="col-12 col-md-6 position-relative">
                                <label class="ab-label">In Adressen suchen <span class="ab-label-it">cerca negli indirizzi</span></label>
                                <div class="input-group">
                                    <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                                    <input type="text" class="form-control"
                                           wire:model.live.debounce.300ms="sucheInst"
                                           placeholder="Firmenname, mind. 2 Zeichen…" autocomplete="off">
                                </div>
                                @if($instTreffer->isNotEmpty())
                                    <div class="list-group position-absolute w-100 shadow ab-dropdown">
                                        @foreach($instTreffer as $a)
                                            <button type="button" class="list-group-item list-group-item-action py-2"
                                                    wire:click="waehleInstallateur({{ $a->id }})" wire:key="inst-{{ $a->id }}">
                                                <div class="fw-semibold">{{ $a->name }}</div>
                                                <small class="text-muted">{{ trim($a->strasse . ' ' . $a->hausnummer) }}, {{ trim($a->plz . ' ' . $a->wohnort) }}</small>
                                            </button>
                                        @endforeach
                                    </div>
                                @elseif(mb_strlen(trim($sucheInst)) >= 2)
                                    <small class="text-muted">Keine Treffer – Name rechts frei eintragen.</small>
                                @endif
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="ab-label">oder frei eintragen <span class="ab-label-it">nome</span></label>
                                <input type="text" class="form-control" wire:model="{{ $kPref }}.inst_name">
                            </div>
                        </div>
                    @endif
                </div>
            </div>

            {{-- 3.5 – 4 --}}
            @foreach($teil3b as [$nr, $titel, $icon, $felder])
                @include('livewire.abnahme._abschnitt', [
                    'nr' => $nr, 'titel' => $titel, 'icon' => $icon, 'felder' => $felder,
                    'optionen' => $optionen, 'prefix' => $kPref, 'werte' => $k, 'uid' => $kUid,
                ])
            @endforeach

            {{-- Weiter zum nächsten Kamin --}}
            @if($anzahlKamine > 1)
                <div class="d-flex justify-content-between mb-3">
                    <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="kaminWaehlen({{ $aktiv - 1 }})"
                            onclick="document.querySelector('[data-abschnitt=&quot;kamine&quot;]')?.scrollIntoView({ behavior: 'smooth' })"
                            @disabled($aktiv === 0)>
                        <i class="bi bi-chevron-left"></i> Kamin {{ $aktiv }}
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="kaminWaehlen({{ $aktiv + 1 }})"
                            onclick="document.querySelector('[data-abschnitt=&quot;kamine&quot;]')?.scrollIntoView({ behavior: 'smooth' })"
                            @disabled($aktiv >= $anzahlKamine - 1)>
                        Kamin {{ $aktiv + 2 }} <i class="bi bi-chevron-right"></i>
                    </button>
                </div>
            @endif
        </div>

        {{-- 6. ANLAGE (einmal pro Protokoll) --}}
        @include('livewire.abnahme._abschnitt', [
            'nr' => $teil6[0], 'titel' => $teil6[1], 'icon' => $teil6[2], 'felder' => $teil6[3],
            'optionen' => $optionen, 'prefix' => 'f', 'werte' => $f, 'uid' => 'dok',
        ])
        </fieldset>

        {{-- ═══ AKTIONSLEISTE ═══ --}}
        <div class="ab-aktionen">
            <div class="d-flex flex-wrap gap-2 align-items-center">
                @if($protokollId)
                    <button type="button" class="btn btn-outline-danger" @disabled($istSigniert)
                            wire:click="loeschen" wire:confirm="Ganzes Abnahmeprotokoll (alle Kamine) wirklich löschen?">
                        <i class="bi bi-trash"></i><span class="d-none d-md-inline ms-1">Löschen</span>
                    </button>
                @endif

                <div class="ms-auto d-flex flex-wrap gap-2 align-items-center">
                    @if($meldung)
                        <span class="text-success small fw-semibold ab-gespeichert" wire:key="ok-{{ microtime(true) }}">
                            <i class="bi bi-check-circle-fill"></i> {{ $meldung }}
                        </span>
                    @endif
                    @if($protokollId)
                        <button type="button" class="btn btn-outline-success" wire:click="emailOeffnen" wire:loading.attr="disabled" wire:target="emailOeffnen">
                            <span wire:loading.remove wire:target="emailOeffnen"><i class="bi bi-envelope"></i></span>
                            <span wire:loading wire:target="emailOeffnen" class="spinner-border spinner-border-sm"></span>
                            <span class="d-none d-md-inline ms-1">E-Mail</span>
                        </button>
                        <a href="{{ route('abnahme.pdf', $protokollId) }}" target="_blank" class="btn btn-outline-primary">
                            <i class="bi bi-file-earmark-pdf"></i><span class="d-none d-md-inline ms-1">PDF</span>
                        </a>
                    @endif
                    <button type="submit" class="btn btn-primary px-4" wire:loading.attr="disabled" wire:target="speichern" @disabled($istSigniert)>
                        <span wire:loading.remove wire:target="speichern"><i class="bi bi-save"></i></span>
                        <span wire:loading wire:target="speichern" class="spinner-border spinner-border-sm"></span>
                        <span class="ms-1">Speichern</span>
                    </button>
                </div>
            </div>
        </div>
    </form>

    {{-- ═══ E-MAIL MODAL ═══ --}}
    @if($zeigeEmail)
        <div class="modal d-block" tabindex="-1" style="background: rgba(15,30,50,.55);" wire:keydown.escape="emailSchliessen">
            <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable modal-fullscreen-sm-down">
                <div class="modal-content border-0 shadow-lg">
                    <div class="modal-header ab-modal-kopf">
                        <h5 class="modal-title"><i class="bi bi-envelope-paper"></i> Protokoll per E-Mail senden</h5>
                        <button type="button" class="btn-close btn-close-white" wire:click="emailSchliessen"></button>
                    </div>

                    <div class="modal-body">
                        @if($emailFehler)
                            <div class="alert alert-danger py-2"><i class="bi bi-exclamation-triangle"></i> {{ $emailFehler }}</div>
                        @endif

                        {{-- Empfänger --}}
                        <label class="ab-label">Empfänger <span class="ab-label-it">destinatari</span></label>
                        <div class="ab-empfaenger mb-2">
                            @forelse($emailEmpfaenger as $i => $e)
                                <div class="ab-empfaenger-zeile" wire:key="emp-{{ $i }}-{{ $e['email'] }}">
                                    <div class="form-check form-switch mb-0">
                                        <input class="form-check-input" type="checkbox" role="switch" id="emp-{{ $i }}"
                                               wire:model.live="emailEmpfaenger.{{ $i }}.aktiv">
                                    </div>
                                    <label for="emp-{{ $i }}" class="flex-grow-1 min-width-0 mb-0">
                                        <div class="fw-semibold text-truncate">{{ $e['email'] }}</div>
                                        <small class="text-muted">{{ $e['name'] }}</small>
                                    </label>
                                    <button type="button" class="btn btn-sm btn-link text-danger" wire:click="empfaengerEntfernen({{ $i }})" title="Entfernen">
                                        <i class="bi bi-x-lg"></i>
                                    </button>
                                </div>
                            @empty
                                <div class="text-muted small p-2">Keine E-Mail-Adressen hinterlegt – bitte unten eintragen.</div>
                            @endforelse
                        </div>
                        <div class="input-group mb-1">
                            <span class="input-group-text bg-white"><i class="bi bi-plus-lg"></i></span>
                            <input type="email" class="form-control" placeholder="weitere E-Mail, z. B. Gemeinde…"
                                   wire:model="neueEmail" wire:keydown.enter.prevent="empfaengerHinzufuegen">
                            <button type="button" class="btn btn-outline-primary" wire:click="empfaengerHinzufuegen">Hinzufügen</button>
                        </div>
                        <small class="text-muted d-block mb-3">
                            <i class="bi bi-info-circle"></i> Art. 47: Protokoll an Eigentümer <strong>und</strong> zuständige Gemeinde senden.
                        </small>

                        {{-- Betreff + Text --}}
                        <label class="ab-label">Betreff <span class="ab-label-it">oggetto</span></label>
                        <input type="text" class="form-control mb-3" wire:model="emailBetreff">

                        <label class="ab-label">Nachricht <span class="ab-label-it">messaggio</span></label>
                        <textarea class="form-control" rows="12" wire:model="emailText" style="font-size: .9rem;"></textarea>

                        @if($protokollId)
                            @if($istSigniert)
                                <div class="ab-anhang ab-anhang-ok mt-3">
                                    <i class="bi bi-patch-check-fill text-success fs-4"></i>
                                    <div class="flex-grow-1 min-width-0">
                                        <div class="fw-semibold small">Anhang: digital signiert ({{ strtoupper($versand->signiert_typ) }})</div>
                                        <small class="text-muted text-truncate d-block">{{ $versand->signiert_dateiname }}</small>
                                    </div>
                                    <a href="{{ route('abnahme.signiert', $protokollId) }}" target="_blank" class="btn btn-sm btn-outline-secondary">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                </div>
                            @else
                                <div class="ab-anhang ab-anhang-warn mt-3">
                                    <i class="bi bi-exclamation-triangle-fill text-warning fs-4"></i>
                                    <div class="flex-grow-1">
                                        <div class="fw-semibold small">Protokoll ist NICHT digital signiert</div>
                                        <div class="form-check mb-0 mt-1">
                                            <input class="form-check-input" type="checkbox" id="unsigniert" wire:model.live="unsigniertSenden">
                                            <label class="form-check-label small" for="unsigniert">trotzdem unsigniert senden (z. B. Kopie an Kunden)</label>
                                        </div>
                                    </div>
                                    <a href="{{ route('abnahme.pdf', $protokollId) }}" target="_blank" class="btn btn-sm btn-outline-secondary">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                </div>
                            @endif
                        @endif
                    </div>

                    <div class="modal-footer">
                        @php $anzahlAktiv = collect($emailEmpfaenger)->where('aktiv', true)->count(); @endphp
                        <button type="button" class="btn btn-outline-secondary" wire:click="emailSchliessen">Abbrechen</button>
                        <button type="button" class="btn btn-success px-4" wire:click="emailSenden"
                                wire:loading.attr="disabled" wire:target="emailSenden" @disabled($anzahlAktiv === 0 || (!$istSigniert && !$unsigniertSenden))>
                            <span wire:loading.remove wire:target="emailSenden"><i class="bi bi-send"></i></span>
                            <span wire:loading wire:target="emailSenden" class="spinner-border spinner-border-sm"></span>
                            <span class="ms-1">Senden{{ $anzahlAktiv ? ' an ' . $anzahlAktiv : '' }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <style>
        .abnahme { --ab-blau: #1f3b63; --ab-blau-hell: #e9eef5; }
        .abnahme .min-width-0 { min-width: 0; }

        /* Hero */
        .ab-hero {
            background: linear-gradient(135deg, #1f3b63 0%, #2d5a8f 100%);
            color: #fff; border-radius: .75rem; padding: 1rem 1.25rem;
            box-shadow: 0 4px 14px rgba(31,59,99,.25);
        }
        .ab-hero-label { font-size: .75rem; text-transform: uppercase; letter-spacing: .5px; opacity: .85; }
        .ab-hero-titel { font-size: 1.35rem; font-weight: 700; margin: .15rem 0; }
        .ab-hero-link { color: #d4e2f4; text-decoration: none; font-size: .85rem; }
        .ab-hero-link:hover { color: #fff; }
        .ab-hero-feld-label { font-size: .7rem; text-transform: uppercase; letter-spacing: .4px; opacity: .85; margin-bottom: .2rem; display: block; }
        .ab-hero-input { background: rgba(255,255,255,.95); border: none; font-weight: 600; }
        .ab-progress { height: 8px; background: rgba(255,255,255,.25); border-radius: 4px; }

        /* Navigation */
        .ab-navi {
            display: flex; gap: .4rem; overflow-x: auto; padding: .4rem;
            background: #fff; border-radius: .6rem; box-shadow: 0 1px 4px rgba(0,0,0,.08);
            position: sticky; top: 0; z-index: 20; scrollbar-width: none;
        }
        .ab-navi::-webkit-scrollbar { display: none; }
        .ab-navi-link {
            white-space: nowrap; text-decoration: none; color: #495057; font-size: .8rem;
            padding: .3rem .65rem; border-radius: 2rem; background: #f1f3f5; transition: all .15s;
            border: none; cursor: pointer;
        }
        .ab-navi-link:hover { background: var(--ab-blau); color: #fff; }
        .ab-navi-nr { font-weight: 700; color: var(--ab-blau); }
        .ab-navi-link:hover .ab-navi-nr { color: #fff; }

        /* Karten */
        .ab-karte {
            background: #fff; border-radius: .75rem; margin-bottom: 1rem;
            box-shadow: 0 1px 4px rgba(0,0,0,.08); border: 1px solid #e9ecef;
            scroll-margin-top: 70px; overflow: visible;
        }
        .ab-kopf {
            display: flex; align-items: center; gap: .55rem; flex-wrap: wrap;
            padding: .7rem 1rem; border-bottom: 1px solid #edf0f3;
            background: linear-gradient(to right, var(--ab-blau-hell), #fff);
            border-radius: .75rem .75rem 0 0;
        }
        .ab-nr {
            background: var(--ab-blau); color: #fff; font-weight: 700; font-size: .78rem;
            min-width: 2rem; height: 1.7rem; padding: 0 .45rem; border-radius: .45rem;
            display: inline-flex; align-items: center; justify-content: center;
        }
        .ab-icon { color: var(--ab-blau); font-size: 1.1rem; }
        .ab-titel { font-weight: 700; color: #1d2733; }
        .ab-titel-it { color: #8a96a3; font-size: .85rem; font-style: italic; }
        .ab-body { padding: 1rem; }

        /* Labels */
        .ab-label { font-size: .8rem; font-weight: 600; color: #3a4654; margin-bottom: .3rem; display: block; }
        .ab-label-it { font-weight: 400; color: #8a96a3; font-style: italic; margin-left: .2rem; }
        .ab-label-it::before { content: "· "; }

        /* Option-Buttons */
        .ab-optionen { display: flex; flex-wrap: wrap; gap: .4rem; align-items: center; }
        .ab-opt { border-radius: 2rem !important; padding: .35rem .85rem; font-size: .82rem; }
        .btn-check:checked + .ab-opt { box-shadow: 0 2px 6px rgba(0,0,0,.15); font-weight: 600; }
        .btn-check:checked + .btn-outline-secondary.ab-opt { background: var(--ab-blau); border-color: var(--ab-blau); color: #fff; }
        .ab-gefuellt { border-color: var(--ab-blau); background-color: #f6f9fc; font-weight: 500; }

        /* Ergebnis */
        .ab-ergebnis { display: grid; grid-template-columns: 1fr 1fr; gap: .6rem; }
        .ab-ergebnis-btn { padding: .8rem .5rem; border-width: 2px; border-radius: .6rem; text-align: center; }
        .ab-ergebnis-btn i { font-size: 1.6rem; display: block; margin-bottom: .2rem; }
        .btn-check:checked + .ab-ergebnis-btn { box-shadow: 0 4px 12px rgba(0,0,0,.18); transform: translateY(-1px); }

        /* Personen */
        .ab-person { background: #f8f9fb; border: 1px solid #e9ecef; border-radius: .6rem; padding: .75rem; height: 100%; }
        .ab-person-kopf { display: flex; justify-content: space-between; align-items: center; font-weight: 600; font-size: .85rem; margin-bottom: .55rem; color: var(--ab-blau); }

        /* Installateur */
        .ab-gewaehlt { display: flex; align-items: center; gap: .75rem; background: #f0f9f3; border: 1px solid #cde9d6; border-radius: .6rem; padding: .6rem .8rem; }
        .ab-dropdown { z-index: 1050; max-height: 280px; overflow-y: auto; top: 100%; }

        /* Aktionsleiste */
        .ab-aktionen {
            position: sticky; bottom: 0; z-index: 30;
            background: rgba(255,255,255,.96); backdrop-filter: blur(6px);
            border-top: 1px solid #dee2e6; box-shadow: 0 -3px 12px rgba(0,0,0,.08);
            padding: .65rem 1rem; margin: 0 -.5rem; border-radius: .75rem .75rem 0 0;
        }
        .ab-gespeichert { animation: abFade 3s forwards; }
        @keyframes abFade { 0%,70% { opacity: 1; } 100% { opacity: 0; } }

        /* Signatur */
        .ab-signatur { border-radius: .75rem; padding: .9rem 1rem; box-shadow: 0 1px 4px rgba(0,0,0,.08); scroll-margin-top: 70px; }
        .ab-signatur-offen { background: #fff8e6; border: 1px solid #ffe08a; }
        .ab-signatur-ok { background: #effaf2; border: 1px solid #b8e4c5; }
        .ab-signatur-icon { font-size: 1.9rem; }
        .ab-schritt { display: flex; gap: .6rem; background: #fff; border-radius: .6rem; padding: .6rem .7rem; height: 100%; border: 1px solid #f1e3b6; }
        .ab-schritt-nr { background: #f0ad00; color: #fff; font-weight: 700; width: 1.6rem; height: 1.6rem; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; font-size: .8rem; }
        .ab-schritt-hinweis { font-size: .72rem; color: #8a96a3; margin-top: .2rem; }
        .ab-sperre:disabled { opacity: .7; }
        .ab-sperre { border: 0; padding: 0; margin: 0; min-width: 0; }
        .ab-anhang-ok { background: #effaf2; border-color: #b8e4c5; border-style: solid; }
        .ab-anhang-warn { background: #fff8e6; border-color: #ffe08a; border-style: solid; }

        /* E-Mail Modal */
        .ab-modal-kopf { background: linear-gradient(135deg, #1f3b63 0%, #2d5a8f 100%); color: #fff; }
        .ab-empfaenger { border: 1px solid #e9ecef; border-radius: .6rem; overflow: hidden; }
        .ab-empfaenger-zeile { display: flex; align-items: center; gap: .6rem; padding: .5rem .75rem; border-bottom: 1px solid #f1f3f5; }
        .ab-empfaenger-zeile:last-child { border-bottom: none; }
        .ab-empfaenger-zeile:hover { background: #f8f9fb; }
        .ab-empfaenger-zeile .form-check-input { width: 2.4em; height: 1.3em; cursor: pointer; }
        .ab-anhang { display: flex; align-items: center; gap: .75rem; background: #f8f9fb; border: 1px dashed #ced4da; border-radius: .6rem; padding: .6rem .8rem; }

        /* Kamine */
        .ab-kamine { background: #fff; border-radius: .75rem; padding: .8rem 1rem; box-shadow: 0 1px 4px rgba(0,0,0,.08); border: 1px solid #e9ecef; scroll-margin-top: 70px; }
        .ab-kamin-tabs { display: flex; gap: .4rem; overflow-x: auto; padding-bottom: .5rem; scrollbar-width: thin; }
        .ab-kamin-tab {
            display: inline-flex; align-items: center; gap: .35rem; white-space: nowrap;
            border: 2px solid #e1e6ec; background: #f8f9fb; color: #3a4654;
            border-radius: .6rem; padding: .45rem .8rem; font-size: .85rem; cursor: pointer; transition: all .15s;
        }
        .ab-kamin-tab:hover { border-color: #b9c6d6; }
        .ab-kamin-tab.aktiv { border-color: var(--ab-blau); background: var(--ab-blau); color: #fff; box-shadow: 0 3px 10px rgba(31,59,99,.25); }
        .ab-kamin-tab.aktiv i { color: #fff !important; }
        .ab-kamin-tab-bez { font-size: .75rem; opacity: .8; }
        .ab-kamin-neu { border-style: dashed; background: #fff; color: var(--ab-blau); }
        .ab-kamin-neu:hover { background: var(--ab-blau-hell); }
        .ab-kamin-werkzeug { display: flex; gap: .75rem; align-items: flex-end; flex-wrap: wrap; border-top: 1px solid #edf0f3; padding-top: .6rem; }
        .ab-kamin-bereich { border-left: 4px solid var(--ab-blau); padding-left: .6rem; margin-left: -.2rem; }
        .ab-kamin-hinweis { font-size: .8rem; color: var(--ab-blau); font-weight: 600; margin-bottom: .5rem; text-transform: uppercase; letter-spacing: .4px; }

        /* Mobile */
        @media (max-width: 767.98px) {
            .ab-hero { border-radius: .5rem; padding: .85rem; }
            .ab-hero-titel { font-size: 1.1rem; }
            .ab-body { padding: .75rem; }
            .abnahme .form-control, .abnahme .form-select { min-height: 44px; font-size: 16px !important; }
            .ab-opt { padding: .5rem .9rem; font-size: .9rem; }
            .ab-aktionen .btn { min-height: 44px; }
        }
    </style>
</div>
