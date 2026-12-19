{{-- resources/views/mahnungen/entwuerfe.blade.php --}}
{{-- ⭐ NEU: Wo steckt welcher Entwurf – und was ist zu tun? --}}
@extends('layouts.app')

@section('content')
<div class="container py-3">

    {{-- Kopfzeile --}}
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="mb-0"><i class="bi bi-hourglass-split"></i> Offene Entwürfe / Bozze aperte</h4>
            <small class="text-muted">Jeder Entwurf blockiert die Rechnung, bis er versendet oder gelöscht ist</small>
        </div>
        <div class="btn-group">
            <a href="{{ route('mahnungen.versand') }}" class="btn btn-outline-primary">
                <i class="bi bi-send"></i> Sammelversand
            </a>
            <a href="{{ route('mahnungen.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Zurück
            </a>
        </div>
    </div>

    @foreach (['success' => 'check-circle', 'warning' => 'exclamation-triangle', 'error' => 'x-circle'] as $typ => $icon)
        @if (session($typ))
            <div class="alert alert-{{ $typ === 'error' ? 'danger' : $typ }} alert-dismissible fade show">
                <i class="bi bi-{{ $icon }}"></i> {{ session($typ) }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif
    @endforeach

    @if ($entwuerfe->isEmpty())
        <div class="alert alert-success">
            <i class="bi bi-check-circle"></i> <strong>Keine offenen Entwürfe.</strong>
        </div>
    @else
        {{-- Zusammenfassung --}}
        @php
            $karten = [
                ['farbe' => 'danger',    'label' => 'Versandfehler / alt', 'anzahl' => $entwuerfe->where('schwere', 'danger')->count()],
                ['farbe' => 'warning',   'label' => 'Postversand nötig',   'anzahl' => $entwuerfe->where('schwere', 'warning')->count()],
                ['farbe' => 'secondary', 'label' => 'Bereit zum Versand',  'anzahl' => $entwuerfe->where('schwere', 'secondary')->count()],
                ['farbe' => 'success',   'label' => 'Rechnung bezahlt',    'anzahl' => $entwuerfe->where('schwere', 'success')->count()],
            ];
        @endphp
        <div class="row mb-4">
            @foreach ($karten as $k)
                <div class="col-md-3">
                    <div class="card border-{{ $k['farbe'] }}">
                        <div class="card-body text-center py-2">
                            <h3 class="mb-0 text-{{ $k['farbe'] }}">{{ $k['anzahl'] }}</h3>
                            <small>{{ $k['label'] }}</small>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="card">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Rechnung</th>
                            <th>Kunde</th>
                            <th>Stufe</th>
                            <th class="text-end">Gesamt</th>
                            <th>Erstellt</th>
                            <th>Wo steckt es?</th>
                            <th>Was tun?</th>
                            <th class="text-end" style="width: 160px;">Aktion</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($entwuerfe as $m)
                            <tr class="{{ $m->schwere === 'danger' ? 'table-danger' : ($m->schwere === 'warning' ? 'table-warning' : '') }}">
                                <td>
                                    @if ($m->rechnung)
                                        <a href="{{ route('rechnung.edit', $m->rechnung_id) }}" target="_blank">{{ \App\Services\MahnungService::rechnungsnummer($m->rechnung) }}</a>
                                        <small class="text-muted d-block">{{ $m->rechnung->rechnungsdatum?->format('d.m.Y') }}</small>
                                    @else
                                        <span class="text-muted">Gelöscht</span>
                                    @endif
                                </td>
                                <td>
                                    {{ Str::limit($m->rechnung?->rechnungsempfaenger?->name ?? '-', 25) }}
                                    <small class="text-muted d-block">
                                        @if ($m->email_ziel)
                                            <i class="bi bi-envelope"></i> {{ Str::limit($m->email_ziel, 28) }}
                                        @else
                                            <i class="bi bi-mailbox"></i> keine E-Mail
                                        @endif
                                    </small>
                                </td>
                                <td>
                                    <span class="badge {{ $m->stufe?->badge_class ?? 'bg-secondary' }}">
                                        <i class="bi {{ $m->stufe?->icon ?? 'bi-envelope' }}"></i> {{ $m->mahnstufe }}
                                    </span>
                                </td>
                                <td class="text-end fw-bold">{{ $m->gesamtbetrag_formatiert }}</td>
                                <td>
                                    {{ $m->created_at?->format('d.m.Y') }}
                                    <small class="d-block {{ $m->alter_tage >= 3 ? 'text-danger fw-bold' : 'text-muted' }}">
                                        seit {{ $m->alter_tage }} Tag(en)
                                    </small>
                                </td>
                                <td>
                                    <span class="badge bg-{{ $m->schwere }} {{ $m->schwere === 'warning' ? 'text-dark' : '' }} text-wrap text-start" style="max-width: 220px;">
                                        {{ Str::limit($m->hinweis, 90) }}
                                    </span>
                                </td>
                                <td><small>{{ $m->aktion }}</small></td>
                                <td class="text-end">
                                    <div class="btn-group btn-group-sm">
                                        {{-- PDF --}}
                                        <a href="{{ route('mahnungen.pdf', ['mahnung' => $m->id, 'preview' => 1]) }}" target="_blank"
                                           class="btn btn-outline-secondary" title="PDF ansehen / drucken">
                                            <i class="bi bi-file-earmark-pdf"></i>
                                        </a>

                                        @if ($m->rechnung && $m->rechnung->status !== 'paid')
                                            {{-- E-Mail --}}
                                            @if ($m->email_ziel)
                                                <form method="POST" action="{{ route('mahnungen.entwurf.versenden', $m->id) }}" class="d-inline">
                                                    @csrf
                                                    <button type="submit" class="btn btn-primary" title="Per E-Mail versenden"
                                                            onclick="return confirm('Mahnung jetzt per E-Mail senden?')">
                                                        <i class="bi bi-send"></i>
                                                    </button>
                                                </form>
                                            @endif
                                            {{-- Post --}}
                                            <form method="POST" action="{{ route('mahnungen.als-post-versendet', $m->id) }}" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-warning" title="Als per Post versendet markieren"
                                                        onclick="return confirm('Wurde die Mahnung per Post versendet?')">
                                                    <i class="bi bi-mailbox"></i>
                                                </button>
                                            </form>
                                        @endif

                                        {{-- Löschen --}}
                                        <form method="POST" action="{{ route('mahnungen.destroy', $m->id) }}" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger" title="Entwurf löschen"
                                                    onclick="return confirm('Entwurf löschen? Die Rechnung erscheint dann wieder im Mahnlauf.')">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

</div>
@endsection
