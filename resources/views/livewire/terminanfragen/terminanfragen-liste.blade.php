{{-- PFAD: resources/views/livewire/terminanfragen/terminanfragen-liste.blade.php --}}
<div class="container-fluid py-3" wire:poll.60s>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h4 class="mb-0"><i class="bi bi-telephone-inbound"></i> Terminanfragen</h4>
        <button type="button" class="btn btn-success btn-sm ms-sm-auto" wire:click="neueAnfrage">
            <i class="bi bi-telephone-plus"></i> Neue Anfrage
        </button>
        <button type="button" class="btn btn-outline-success btn-sm" wire:click="neu">
            <i class="bi bi-plus-lg"></i> Neuer Termin
        </button>
        <div class="btn-group">
            <button type="button" wire:click="zeige('offen')"
                    class="btn btn-sm {{ $anfrage === '' && $status === 'offen' ? 'btn-primary' : 'btn-outline-primary' }}">
                Offen ({{ $anzahlOffen }})
            </button>
            <button type="button" wire:click="zeige('termine')"
                    class="btn btn-sm {{ $anfrage === '' && $status === 'termine' ? 'btn-primary' : 'btn-outline-primary' }}">
                Termine ({{ $anzahlTermine }})
            </button>
            <button type="button" wire:click="zeige('erledigt')"
                    class="btn btn-sm {{ $anfrage === '' && $status === 'erledigt' ? 'btn-primary' : 'btn-outline-primary' }}">
                Erledigt
            </button>
        </div>
    </div>

    @if ($fehler)
        <div class="alert alert-danger">{{ $fehler }}</div>
    @endif

    @if ($meldung)
        <div class="alert alert-success">{{ $meldung }}</div>
    @endif

    {{-- ══ FORMULAR: NEU / BEARBEITEN ══ --}}
    @if ($formularOffen)
        <div class="modal d-block" tabindex="-1" role="dialog" aria-modal="true" style="background: rgba(0, 0, 0, .5);" wire:key="formular-{{ $bearbeiteId ?? 'neu' }}">
            <div class="modal-dialog modal-dialog-scrollable modal-fullscreen-sm-down">
                <form class="modal-content" wire:submit="speichern" novalidate>
                    <div class="modal-header py-2">
                        <h5 class="modal-title">{{ $formMehrere ? 'Termin für ' . count($formMehrere) . ' Gebäude' : ($bearbeiteId ? 'Bearbeiten' : ($formAnfrage ? 'Neue Anfrage' : 'Neuer Termin')) }}</h5>
                        <button type="button" class="btn-close" aria-label="Schließen" wire:click="formularSchliessen"></button>
                    </div>
                    <div class="modal-body">
                        @if ($formGebaeudeText !== '')
                            <div class="mb-2"><i class="bi bi-building-check text-success"></i> Gebäude: <strong>{{ $formGebaeudeText }}</strong></div>
                        @endif
                        @if ($formMehrere)
                            <div class="border rounded mb-3" style="max-height: 220px; overflow-y: auto;">
                                @foreach ($formMehrere as $m)
                                    <div class="d-flex justify-content-between align-items-center gap-2 px-2 py-1 border-bottom" wire:key="mehrere-{{ $m['id'] }}">
                                        <div class="small">
                                            {{ $m['text'] }}
                                            @if ($m['hinweis'])
                                                <div class="text-danger">{{ $m['hinweis'] }}</div>
                                            @endif
                                        </div>
                                        <button type="button" class="btn btn-sm btn-link text-muted p-1" title="Aus der Auswahl nehmen" aria-label="Aus der Auswahl nehmen"
                                                wire:click="ausAuswahl({{ $m['id'] }})"><i class="bi bi-x-lg"></i></button>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                        @if ($formHinweis)
                            <div class="alert alert-warning py-2">{{ $formHinweis }}</div>
                        @endif
                        @php $anruf = $formAnfrage && ! $bearbeiteId; @endphp
                        @if ($anruf)
                            <div class="small text-muted mb-2">Name oder Telefonnummer genügt, den Rest kannst du später ergänzen.</div>
                        @endif
                        <div class="row g-2">
                            @if (! $anruf)
                            <div class="col-12 col-sm-6">
                                <label class="form-label small mb-1" for="f-datum">Termin am</label>
                                <input type="date" id="f-datum" class="form-control @error('form.termin_datum') is-invalid @enderror" wire:model="form.termin_datum">
                                @error('form.termin_datum') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-6 col-sm-3">
                                <label class="form-label small mb-1" for="f-von">Von</label>
                                <input type="time" id="f-von" class="form-control @error('form.termin_von') is-invalid @enderror" wire:model="form.termin_von"
                                       x-on:change="const [h, m] = ($event.target.value || '').split(':').map(Number); const e = Math.min(h * 60 + m + 60, 1439); if (e >= 0) $wire.set('form.termin_bis', String(Math.floor(e / 60)).padStart(2, '0') + ':' + String(e % 60).padStart(2, '0'), false)">
                                @error('form.termin_von') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-6 col-sm-3">
                                <label class="form-label small mb-1" for="f-bis">Bis</label>
                                <input type="time" id="f-bis" class="form-control @error('form.termin_bis') is-invalid @enderror" wire:model="form.termin_bis">
                                @error('form.termin_bis') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-12 small text-muted">{{ $formMehrere ? 'Dieselbe Zeit für alle. Einzelne kannst du danach unter „Termine“ verschieben.' : 'Ohne Datum bleibt der Eintrag unter „Offen“.' }}</div>
                            @endif

                            @if (! $formMehrere)
                            <div class="col-12 col-sm-6">
                                <label class="form-label small mb-1" for="f-name">Name{{ $formAnfrage ? '' : ' *' }}</label>
                                <input type="text" id="f-name" class="form-control @error('form.name') is-invalid @enderror" maxlength="100" wire:model="form.name">
                                @error('form.name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-12 col-sm-6">
                                <label class="form-label small mb-1" for="f-telefon">Telefon{{ $formGebaeudeId || $formAnfrage ? '' : ' *' }}</label>
                                <input type="tel" id="f-telefon" class="form-control @error('form.telefon') is-invalid @enderror" maxlength="40" wire:model="form.telefon">
                                @error('form.telefon') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-12 col-sm-7">
                                <label class="form-label small mb-1" for="f-strasse">Straße und Hausnummer</label>
                                <input type="text" id="f-strasse" class="form-control" maxlength="120" wire:model="form.strasse">
                            </div>
                            <div class="col-12 col-sm-5">
                                <label class="form-label small mb-1" for="f-ort">Ort</label>
                                <input type="text" id="f-ort" class="form-control" maxlength="80" wire:model="form.ort">
                            </div>
                            @if (! $anruf)
                            <div class="col-12">
                                <label class="form-label small mb-1" for="f-email">E-Mail</label>
                                <input type="email" id="f-email" class="form-control @error('form.email') is-invalid @enderror" maxlength="150" wire:model="form.email">
                                @error('form.email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            @endif
                            @endif

                            <div class="col-12 col-sm-7">
                                <label class="form-label small mb-1" for="f-art">Worum geht es?</label>
                                <select id="f-art" class="form-select" wire:model.live="form.art">
                                    @foreach (\App\Models\Terminanfrage::ARTEN as $wert => $text)
                                        <option value="{{ $wert }}">{{ $text }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12 col-sm-5">
                                <label class="form-label small mb-1" for="f-sprache">Sprache des Kunden</label>
                                <select id="f-sprache" class="form-select" wire:model.live="form.sprache">
                                    <option value="de">Deutsch</option>
                                    <option value="it">Italienisch</option>
                                </select>
                            </div>

                            @if (! $anruf)
                            {{-- Vorlage: steht danach bei „Termin vorschlagen“ schon drin --}}
                            <div class="col-12" wire:key="f-vorlage-feld">
                                @php
                                    $gewaehlt = $vorlagen->firstWhere('id', (int) ($form['vorlage_id'] ?? 0));
                                    $vorschau = strtr($gewaehlt?->text ?? ($standardText[$form['sprache'] ?? 'de'] ?? $standardText['de']), [
                                        '{'.'{NAME}'.'}' => '[Name]', '{'.'{DATUM}'.'}' => '[Datum]', '{'.'{VON}'.'}' => '[Von]', '{'.'{BIS}'.'}' => '[Bis]', '{'.'{ZEIT}'.'}' => '[Von - Bis]',
                                    ]);
                                @endphp
                                <label class="form-label small mb-1" for="f-vorlage">Vorlage für SMS / WhatsApp</label>
                                <select id="f-vorlage" class="form-select" wire:model.live="form.vorlage_id">
                                    <option value="">Standardtext ({{ ($form['sprache'] ?? 'de') === 'it' ? 'Italienisch' : 'Deutsch' }})</option>
                                    @foreach ($vorlagen as $vorlage)
                                        <option value="{{ $vorlage->id }}">{{ $vorlage->anzeige_name }}</option>
                                    @endforeach
                                </select>
                                <div class="bg-light text-dark rounded p-2 mt-1 small" style="white-space: pre-wrap; overflow-wrap: anywhere;">{{ $vorschau }}</div>
                            </div>
                            @endif

                            @if (! $formMehrere && ($form['art'] ?? '') === 'pellet')
                                <div class="col-12 col-sm-6" wire:key="f-modell-feld">
                                    <label class="form-label small mb-1" for="f-modell">Marke und Modell</label>
                                    <input type="text" id="f-modell" class="form-control" maxlength="100" wire:model="form.modell">
                                </div>
                                <div class="col-12 col-sm-6" wire:key="f-serie-feld">
                                    <label class="form-label small mb-1" for="f-serie">Seriennummer</label>
                                    <input type="text" id="f-serie" class="form-control" maxlength="60" wire:model="form.seriennummer">
                                </div>
                            @endif

                            <div class="col-12" wire:key="f-notiz-feld">
                                <label class="form-label small mb-1" for="f-notiz">Notiz</label>
                                <textarea id="f-notiz" class="form-control" rows="3" maxlength="3000" wire:model="form.nachricht"></textarea>
                            </div>
                            <div class="col-12" wire:key="f-dringend-feld">
                                <div class="form-check">
                                    <input type="checkbox" id="f-dringend" class="form-check-input" wire:model="form.dringend">
                                    <label class="form-check-label" for="f-dringend">Dringend</label>
                                </div>
                            </div>
                        </div>
                        @if ($fehler)
                            <div class="alert alert-danger mt-3 mb-0">{{ $fehler }}</div>
                        @endif
                    </div>
                    <div class="modal-footer py-2">
                        <button type="button" class="btn btn-secondary" wire:click="formularSchliessen">Abbrechen</button>
                        <button type="submit" class="btn btn-success" wire:loading.attr="disabled" wire:target="speichern">Speichern</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <div class="row g-3">
        @forelse ($anfragen as $a)
            <div class="col-12 col-lg-6 col-xxl-4" wire:key="anfrage-{{ $a->id }}">
                <div class="card h-100 {{ $a->dringend && ! $a->erledigt_at ? 'border-danger border-2' : '' }}">
                    <div class="card-body">
                        <div class="d-flex justify-content-between gap-2 mb-2">
                            <div>
                                @if ($a->dringend)
                                    <span class="badge bg-danger">DRINGEND</span>
                                @endif
                                <span class="badge bg-secondary">{{ $a->art_text }}</span>
                                @if ($a->quelle === 'telefon')
                                    <span class="badge bg-primary"><i class="bi bi-telephone-inbound"></i> Anruf</span>
                                @endif
                                @if ($a->sprache === 'it')
                                    <span class="badge bg-info text-dark">Italienisch</span>
                                @endif
                            </div>
                            <small class="text-muted text-nowrap">{{ $a->created_at->timezone('Europe/Rome')->format('d.m.Y H:i') }}</small>
                        </div>

                        <h5 class="mb-1">{{ $a->anzeige_name }}</h5>
                        <div>
                            @if ($a->adresse)
                                <a href="{{ $a->karten_link }}" target="_blank" rel="noopener">{{ $a->adresse }}</a>
                            @endif
                        </div>
                        @if ($a->email)
                            <div><a href="mailto:{{ $a->email }}">{{ $a->email }}</a></div>
                        @endif
                        @if ($a->rueckruf !== 'egal')
                            <div>Rückruf am besten: <strong>{{ ucfirst($a->rueckruf) }}</strong></div>
                        @endif

                        @if ($a->art === 'pellet')
                            <div class="mt-2 p-2 bg-light rounded text-dark">
                                <div>Modell: <strong>{{ $a->modell ?: '–' }}</strong></div>
                                <div>Seriennummer: <strong>{{ $a->seriennummer ?: '–' }}</strong></div>
                                @if ($a->typenschild_unbekannt)
                                    <div class="text-muted">Kunde findet das Typenschild nicht</div>
                                @endif
                                @if ($a->foto_pfad)
                                    <a href="{{ route('terminanfragen.foto', $a) }}" target="_blank">
                                        <img src="{{ route('terminanfragen.foto', $a) }}" alt="Typenschild" loading="lazy"
                                             class="img-fluid rounded mt-2" style="max-height: 220px;">
                                    </a>
                                @endif
                            </div>
                        @endif

                        @if ($a->nachricht)
                            <div class="mt-2" style="white-space: pre-line; overflow-wrap: anywhere;">{{ $a->nachricht }}</div>
                        @endif

                        {{-- ══ TERMIN VORSCHLAGEN ══ --}}
                        @if ($a->termin_text)
                            {{-- Klicks werden kurz gesammelt und dann einmal gespeichert: nur ein Vermerk beim Gebäude --}}
                            <div class="mt-3 p-2 rounded bg-success-subtle text-success-emphasis d-flex flex-wrap align-items-center gap-2"
                                 wire:key="termin-{{ $a->id }}-{{ $a->termin_text }}"
                                 data-von="{{ $a->termin_von }}" data-bis="{{ $a->termin_bis }}"
                                 x-data="{
                                     delta: 0, uhr: null, speichert: false,
                                     min(t) { return parseInt(t.slice(0, 2)) * 60 + parseInt(t.slice(3, 5)); },
                                     zeit(t) { const m = this.min(t) + this.delta; return String(Math.floor(m / 60)).padStart(2, '0') + ':' + String(m % 60).padStart(2, '0'); },
                                     geht(d) { return ! this.speichert && this.min($root.dataset.von) + this.delta + d >= 0 && this.min($root.dataset.bis) + this.delta + d < 1440; },
                                     schieben(d) {
                                         if (! this.geht(d)) return;
                                         this.delta += d;
                                         clearTimeout(this.uhr);
                                         this.uhr = setTimeout(() => this.speichern(), 900);
                                     },
                                     async speichern() {
                                         if (this.delta === 0) return;
                                         this.speichert = true;
                                         try { await $wire.verschieben({{ $a->id }}, this.delta); }
                                         finally { this.delta = 0; this.speichert = false; }
                                     },
                                 }">
                                <span>
                                    <i class="bi bi-calendar-check"></i> Termin:
                                    <strong>{{ $a->termin_datum->format('d.m.Y') }}, <span x-text="zeit($root.dataset.von)">{{ $a->termin_von }}</span> - <span x-text="zeit($root.dataset.bis)">{{ $a->termin_bis }}</span></strong>
                                </span>
                                @if ($a->termin_datum->toDateString() < now('Europe/Rome')->toDateString() && ! $a->erledigt_at)
                                    <span class="badge bg-warning text-dark">vorbei</span>
                                @endif
                                @if (! $a->erledigt_at)
                                    <span class="btn-group btn-group-sm ms-auto" role="group" aria-label="Termin verschieben">
                                        <button type="button" class="btn btn-outline-success px-3" title="15 Minuten früher" aria-label="15 Minuten früher"
                                                @click="schieben(-15)" :disabled="! geht(-15)"><i class="bi bi-dash-lg"></i></button>
                                        <button type="button" class="btn btn-outline-success px-3" title="15 Minuten später" aria-label="15 Minuten später"
                                                @click="schieben(15)" :disabled="! geht(15)"><i class="bi bi-plus-lg"></i></button>
                                    </span>
                                @endif
                            </div>
                        @endif
                        @php $wann = fn ($zeit) => $zeit?->timezone('Europe/Rome')->format('d.m.Y H:i'); @endphp
                        @if ($a->vorschlag_text)
                            <div class="mt-3">
                                <i class="bi bi-calendar-event text-primary"></i> Vorgeschlagen: <strong>{{ $a->vorschlag_text }}</strong>
                            </div>
                        @endif

                        {{-- ══ DREI SCHRITTE: ausgefüllt = noch zu tun, durchsichtig = erledigt, daneben wann ══ --}}
                        @if (! $a->erledigt_at && $a->telefon)
                            <div class="mt-3" wire:ignore wire:key="vorschlag-{{ $a->id }}-{{ $a->updated_at?->timestamp }}"
                                 data-id="{{ $a->id }}" data-name="{{ $a->name }}" data-nummer="{{ $a->telefon_international }}"
                                 data-datum="{{ $vorgaben[$a->id]['datum'] }}" data-von="{{ $vorgaben[$a->id]['von'] }}" data-bis="{{ $vorgaben[$a->id]['bis'] }}" data-text="{{ $standardText[$a->sprache] ?? $standardText['de'] }}"
                                 data-start="{{ $vorlagen->firstWhere('id', $a->vorlage_id)?->text ?? $standardText[$a->sprache] ?? $standardText['de'] }}"
                                 x-data="{
                                     offen: false,
                                     datum: $el.dataset.datum,
                                     von: $el.dataset.von,
                                     bis: $el.dataset.bis,
                                     text: $el.dataset.start,
                                     get nachricht() {
                                         const [j, m, t] = this.datum.split('-');
                                         const werte = {
                                             NAME: this.$root.dataset.name,
                                             DATUM: this.datum ? t + '.' + m + '.' + j : '',
                                             VON: this.von,
                                             BIS: this.bis,
                                             ZEIT: this.von + ' - ' + this.bis,
                                         };
                                         const text = werte.NAME ? this.text : this.text.replace(/\s*\{\{NAME\}\}/g, '');
                                         return text.replace(/\{\{(NAME|DATUM|VON|BIS|ZEIT)\}\}/g, (alles, feld) => werte[feld]);
                                     },
                                     get zeitOk() { return this.datum && this.von && this.bis && this.von < this.bis; },
                                     get bereit() { return this.zeitOk && this.text.trim() !== ''; },
                                     get sms() {
                                         const ios = /iPad|iPhone|iPod/.test(navigator.userAgent);
                                         return 'sms:+' + this.$root.dataset.nummer + (ios ? '&' : '?') + 'body=' + encodeURIComponent(this.nachricht);
                                     },
                                     get whatsapp() { return 'https://wa.me/' + this.$root.dataset.nummer + '?text=' + encodeURIComponent(this.nachricht); },
                                     gesendet(weg) {
                                         this.$wire.vorschlagMerken(Number(this.$root.dataset.id), this.datum, this.von, this.bis, weg);
                                         this.offen = false;
                                     },
                                 }">
                                {{-- Blau = noch nichts vorgeschlagen, durchsichtig = Kunde hat schon einen Vorschlag bekommen --}}
                                <button type="button" class="btn {{ $a->vorschlag_am ? 'btn-outline-primary' : 'btn-primary' }} btn-sm" x-on:click="offen = ! offen">
                                    <i class="bi bi-calendar-plus"></i> Termin vorschlagen
                                </button>
                                @if ($a->vorschlag_am)
                                    <span class="small text-muted ms-1">{{ $wann($a->vorschlag_am) }}{{ $a->vorschlag_weg_text ? ', ' . $a->vorschlag_weg_text : '' }}</span>
                                @endif

                                <div class="border rounded p-2 mt-2" x-show="offen" x-cloak style="display: none;">
                                    <div class="row g-2 mb-2">
                                        <div class="col-12 col-sm-5">
                                            <label class="form-label small mb-1">Datum</label>
                                            <input type="date" class="form-control form-control-sm" x-model="datum">
                                        </div>
                                        <div class="col-6 col-sm">
                                            <label class="form-label small mb-1">Von</label>
                                            {{-- Von geändert: Bis = eine Stunde später --}}
                                            <input type="time" class="form-control form-control-sm" x-model="von"
                                                   x-on:change="const [h, m] = ($event.target.value || '').split(':').map(Number); const e = Math.min(h * 60 + m + 60, 1439); if (e >= 0) bis = String(Math.floor(e / 60)).padStart(2, '0') + ':' + String(e % 60).padStart(2, '0')">
                                        </div>
                                        <div class="col-6 col-sm">
                                            <label class="form-label small mb-1">Bis</label>
                                            <input type="time" class="form-control form-control-sm" x-model="bis">
                                        </div>
                                    </div>

                                    <select class="form-select form-select-sm mb-2" aria-label="Vorlage"
                                            x-on:change="text = $event.target.value || $root.dataset.text">
                                        <option value="">Standardtext ({{ $a->sprache === 'it' ? 'Italienisch' : 'Deutsch' }})</option>
                                        @foreach ($vorlagen as $vorlage)
                                            <option value="{{ $vorlage->text }}" @selected($vorlage->id === $a->vorlage_id)>{{ $vorlage->anzeige_name }}</option>
                                        @endforeach
                                    </select>

                                    <textarea class="form-control form-control-sm mb-2" rows="5" aria-label="Nachricht" x-model="text"></textarea>

                                    <div class="small text-muted">So bekommt es der Kunde:</div>
                                    <div class="bg-light text-dark rounded p-2 mb-2 small" style="white-space: pre-wrap; overflow-wrap: anywhere;" x-text="nachricht"></div>

                                    @if ($a->ist_festnetz)
                                        <div class="small text-danger mb-2">Festnetznummer: SMS und WhatsApp kommen dort meist nicht an. Besser anrufen.</div>
                                    @endif
                                    <div class="small text-danger mb-2" x-show="! bereit">Bitte Datum, Uhrzeit (Von vor Bis) und Text prüfen.</div>

                                    <div x-show="zeitOk">
                                      <div class="d-flex flex-wrap gap-2">
                                        <a class="btn btn-outline-primary btn-sm" x-show="bereit" x-bind:href="sms" x-on:click="gesendet('sms')">
                                            <i class="bi bi-chat-dots"></i> SMS
                                        </a>
                                        <a class="btn btn-success btn-sm" x-show="bereit" target="_blank" rel="noopener" x-bind:href="whatsapp" x-on:click="gesendet('whatsapp')">
                                            <i class="bi bi-whatsapp"></i> WhatsApp
                                        </a>
                                        {{-- Ruft nicht an, hält nur fest: Termin am Telefon vorgeschlagen (braucht keinen Text) --}}
                                        <button type="button" class="btn btn-outline-secondary btn-sm" x-on:click="gesendet('telefon')">
                                            <i class="bi bi-telephone"></i> Telefonisch
                                        </button>
                                        <a class="btn btn-link btn-sm ms-auto" href="{{ route('textvorschlaege.index') }}" target="_blank">Vorlagen verwalten</a>
                                      </div>
                                    </div>
                                </div>
                            </div>
                        @endif

                        @if (! $a->erledigt_at)
                            @if ($a->zugesagt_am)
                                <div class="mt-2">
                                    <span class="btn btn-outline-success btn-sm" style="pointer-events: none;"><i class="bi bi-check2-circle"></i> Kunde hat zugesagt</span>
                                    <span class="small text-muted ms-1">{{ $wann($a->zugesagt_am) }}</span>
                                </div>
                            @elseif ($a->vorschlag_text || $a->termin_text)
                                <div class="mt-2">
                                    <button type="button" class="btn btn-success btn-sm" wire:click="zusagen({{ $a->id }})" wire:loading.attr="disabled">
                                        <i class="bi bi-check2-circle"></i> Kunde hat zugesagt
                                    </button>
                                </div>
                            @endif

                            <div class="mt-2">
                                <a href="{{ $a->google_kalender_link }}" target="_blank" rel="noopener" x-on:click="$wire.kalenderMerken({{ $a->id }})"
                                   class="btn btn-sm {{ ! $a->termin_text ? 'btn-outline-secondary' : ($a->im_kalender ? 'btn-outline-primary' : 'btn-primary') }}">
                                    <i class="bi {{ $a->im_kalender ? 'bi-check-lg' : 'bi-google' }}"></i> {{ $a->im_kalender ? 'Im Google Kalender' : 'In Google Kalender' }}
                                </a>
                                @if ($a->im_kalender && $a->kalender_am)
                                    <span class="small text-muted ms-1">{{ $wann($a->kalender_am) }}</span>
                                @endif
                                @if ($a->termin_text && $a->kalender_termin && ! $a->im_kalender)
                                    <div class="mt-1 small text-danger"><i class="bi bi-exclamation-triangle"></i> Im Google Kalender steht noch: {{ $a->kalender_termin }}. Dort bitte ändern oder löschen.</div>
                                @endif
                            </div>
                        @elseif ($a->vorschlag_am || $a->zugesagt_am || $a->kalender_am)
                            <div class="mt-2 small text-muted">
                                @if ($a->vorschlag_am) <div>Vorgeschlagen: {{ $wann($a->vorschlag_am) }}</div> @endif
                                @if ($a->zugesagt_am) <div>Zugesagt: {{ $wann($a->zugesagt_am) }}</div> @endif
                                @if ($a->kalender_am) <div>In den Kalender: {{ $wann($a->kalender_am) }}</div> @endif
                            </div>
                        @endif

                        {{-- ══ GEBÄUDE ══ --}}
                        <div class="mt-3 pt-3 border-top">
                            @if ($g = $a->gebaeude)
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    <div>
                                        <i class="bi bi-building-check text-success"></i>
                                        @if (Route::has('gebaeude.edit'))
                                            <a href="{{ route('gebaeude.edit', $g->id) }}"><strong>{{ $g->codex }}</strong> {{ $g->gebaeude_name }}</a>
                                        @else
                                            <strong>{{ $g->codex }}</strong> {{ $g->gebaeude_name }}
                                        @endif
                                        <div class="small text-muted">{{ $g->adresse_kurz }}, {{ $g->wohnort }}</div>
                                        <div class="small">
                                            Letzter Termin: {{ $g->letzter_termin?->format('d.m.Y') ?? '–' }}
                                            @if ($g->faellig)
                                                <span class="badge bg-warning text-dark">Fällig</span>
                                            @endif
                                        </div>
                                    </div>
                                    <button type="button" class="btn btn-link btn-sm text-muted p-0" wire:click="loesen({{ $a->id }})"
                                            wire:confirm="Verknüpfung lösen? Foto und Log-Eintrag werden beim Gebäude wieder entfernt.">
                                        Lösen
                                    </button>
                                </div>
                                @php
                                    $neueNummer = $a->telefon ? \App\Services\TerminanfrageZuordnung::freiesTelefonfeld($a) : null;
                                    $neueEmail  = \App\Services\TerminanfrageZuordnung::emailFrei($a);
                                @endphp
                                @if ($neueNummer || $neueEmail)
                                    <button type="button" class="btn btn-outline-secondary btn-sm mt-2" wire:click="kontaktUebernehmen({{ $a->id }})">
                                        <i class="bi bi-person-plus"></i>
                                        {{ implode(' und ', array_filter([$neueNummer ? 'Nummer' : null, $neueEmail ? 'E-Mail' : null])) }} beim Gebäude eintragen
                                    </button>
                                @endif
                            @else
                                @php $v = $vorschlaege[$a->id] ?? null; @endphp
                                @if ($v && $v['treffer'])
                                    <div class="small text-muted mb-1">Gehört vermutlich zu:</div>
                                    @foreach ($v['treffer'] as $t)
                                        @if ($g = $gebaeude->get($t['id']))
                                            <div class="d-flex justify-content-between align-items-center gap-2 py-1" wire:key="v-{{ $a->id }}-{{ $g->id }}">
                                                <div class="small">
                                                    <strong>{{ $g->codex }}</strong> {{ $g->gebaeude_name }}<br>
                                                    {{ $g->adresse_kurz }}, {{ $g->wohnort }}
                                                    <span class="badge {{ $t['punkte'] >= 75 ? 'bg-success' : ($t['punkte'] >= 40 ? 'bg-primary' : 'bg-secondary') }}">{{ implode(' + ', $t['gruende']) }}</span>
                                                </div>
                                                <button type="button" class="btn btn-outline-success btn-sm" wire:click="verknuepfen({{ $a->id }}, {{ $g->id }})" wire:loading.attr="disabled">
                                                    Verknüpfen
                                                </button>
                                            </div>
                                        @endif
                                    @endforeach
                                    @if ($v['anzahl'] > count($v['treffer']))
                                        <div class="small text-muted">und {{ $v['anzahl'] - count($v['treffer']) }} weitere, bitte suchen</div>
                                    @endif
                                @elseif ($v)
                                    <div class="small text-muted">Kein passendes Gebäude gefunden.</div>
                                @endif

                                <a href="{{ route('terminanfragen.gebaeude-neu', $a->id) }}" class="btn btn-outline-primary btn-sm d-table mt-2 mb-1">
                                    <i class="bi bi-building-add"></i> Als neues Gebäude anlegen
                                </a>

                                @if ($sucheFuer === $a->id)
                                    <div class="input-group input-group-sm mt-2">
                                        <input type="search" class="form-control" placeholder="Codex, Name, Straße, Nummer" autofocus
                                               wire:model.live.debounce.400ms="suchtext">
                                        <button type="button" class="btn btn-outline-secondary" wire:click="sucheSchliessen">Schließen</button>
                                    </div>
                                    @foreach ($suchergebnisse as $g)
                                        <div class="d-flex justify-content-between align-items-center gap-2 py-1" wire:key="s-{{ $a->id }}-{{ $g->id }}">
                                            <div class="small"><strong>{{ $g->codex }}</strong> {{ $g->gebaeude_name }}<br>{{ $g->adresse_kurz }}, {{ $g->wohnort }}</div>
                                            <button type="button" class="btn btn-outline-success btn-sm" wire:click="verknuepfen({{ $a->id }}, {{ $g->id }})">Verknüpfen</button>
                                        </div>
                                    @endforeach
                                    @if (mb_strlen(trim($suchtext)) >= 2 && $suchergebnisse->isEmpty())
                                        <div class="small text-muted mt-1">Nichts gefunden.</div>
                                    @endif
                                @else
                                    <button type="button" class="btn btn-link btn-sm p-0 mt-1" wire:click="sucheOeffnen({{ $a->id }})">
                                        <i class="bi bi-search"></i> Gebäude suchen
                                    </button>
                                    @if ($v)
                                        <button type="button" class="btn btn-link btn-sm text-muted p-0 mt-1 ms-3" wire:click="neuSuchen({{ $a->id }})">
                                            Vorschläge erneuern
                                        </button>
                                    @endif
                                @endif
                            @endif
                        </div>
                    </div>

                    <div class="card-footer d-flex flex-wrap gap-2">
                        @if ($a->telefon)
                            <a href="tel:{{ $a->telefon_link }}" class="btn btn-success btn-sm">
                                <i class="bi bi-telephone"></i> {{ $a->telefon }}
                            </a>
                        @endif
                        <button type="button" class="btn btn-outline-primary btn-sm" wire:click="bearbeiten({{ $a->id }})">
                            <i class="bi bi-pencil"></i> Bearbeiten
                        </button>
                        @if ($a->erledigt_at)
                            <button type="button" class="btn btn-outline-secondary btn-sm" wire:click="wiederOeffnen({{ $a->id }})">
                                Wieder öffnen
                            </button>
                        @else
                            <button type="button" class="btn btn-outline-primary btn-sm" wire:click="erledigt({{ $a->id }})">
                                <i class="bi bi-check-lg"></i> Erledigt
                            </button>
                        @endif
                        <button type="button" class="btn btn-outline-danger btn-sm ms-auto" title="Löschen"
                                wire:click="loeschen({{ $a->id }})"
                                wire:confirm="{{ $a->gebaeude_id ? 'Diese Anfrage endgültig löschen? Foto und Log-Eintrag bleiben beim Gebäude.' : 'Diese Anfrage samt Foto endgültig löschen?' }}">
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12">
                <div class="alert alert-light border mb-0">
                    {{ $anfrage !== '' ? 'Diese Anfrage gibt es nicht mehr.' : (['offen' => 'Keine offenen Anfragen.', 'termine' => 'Keine Termine eingetragen.'][$status] ?? 'Noch keine erledigten Anfragen.') }}
                </div>
            </div>
        @endforelse
    </div>

    <div class="mt-3">{{ $anfragen->links() }}</div>
</div>
