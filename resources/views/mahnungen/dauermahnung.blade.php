{{-- resources/views/mahnungen/dauermahnung.blade.php --}}
{{-- ⭐ NEU: Rechnungen in Stufe 3 – werden wiederholt gemahnt --}}
@extends('layouts.app')

@section('content')
@php
    $heute = now()->startOfDay();
    $summe = $rechnungen->sum('offener_betrag');
@endphp

<div class="container py-3">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="mb-0"><i class="bi bi-exclamation-octagon text-danger"></i> Stufe 3 – Dauermahnung / Sollecito ripetuto</h4>
            <small class="text-muted">Höchste Mahnstufe erreicht – wird bis zur Zahlung wiederholt</small>
        </div>
        <div class="btn-group">
            <a href="{{ route('mahnungen.mahnlauf') }}" class="btn btn-outline-primary">
                <i class="bi bi-play-circle"></i> Mahnlauf
            </a>
            <a href="{{ route('mahnungen.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Zurück
            </a>
        </div>
    </div>

    @foreach (['success', 'warning', 'error'] as $typ)
        @if (session($typ))
            <div class="alert alert-{{ $typ === 'error' ? 'danger' : $typ }}">{{ session($typ) }}</div>
        @endif
    @endforeach

    <div class="alert alert-info small">
        <i class="bi bi-info-circle"></i>
        Diese Rechnungen haben die höchste Mahnstufe erreicht. Sie werden <strong>alle {{ $wartezeit }} Tage
        erneut mit Stufe 3 gemahnt</strong>, bis sie bezahlt oder bewusst ausgeschlossen sind.
        Bei mehrfacher Wiederholung: Telefonat, Inkasso oder Anwalt erwägen.
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-3">
            <div class="card text-center"><div class="card-body">
                <div class="fs-3 fw-bold">{{ $rechnungen->count() }}</div>
                <div class="text-muted small">Rechnungen</div>
            </div></div>
        </div>
        <div class="col-md-3">
            <div class="card text-center"><div class="card-body">
                <div class="fs-3 fw-bold text-danger">{{ number_format($summe, 2, ',', '.') }} €</div>
                <div class="text-muted small">offen</div>
            </div></div>
        </div>
        <div class="col-md-3">
            <div class="card text-center"><div class="card-body">
                <div class="fs-3 fw-bold">{{ $rechnungen->filter(fn($r) => $r->naechste_moeglich && $r->naechste_moeglich->lte($heute) && !$r->hat_offenen_entwurf)->count() }}</div>
                <div class="text-muted small">jetzt wieder fällig</div>
            </div></div>
        </div>
        <div class="col-md-3">
            <div class="card text-center"><div class="card-body">
                <div class="fs-3 fw-bold">{{ $rechnungen->filter(fn($r) => $r->anzahl_hoechste_stufe >= 3)->count() }}</div>
                <div class="text-muted small">≥ 3× Stufe 3</div>
            </div></div>
        </div>
    </div>

    @if ($rechnungen->isEmpty())
        <div class="alert alert-success"><i class="bi bi-check-circle"></i> Keine Rechnungen in Stufe 3.</div>
    @else
        <div class="card">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Rechnung</th>
                            <th>Kunde / Gebäude</th>
                            <th class="text-end">Offen</th>
                            <th>Stufe 3 seit</th>
                            <th class="text-center">× Stufe 3</th>
                            <th>Letzte Mahnung</th>
                            <th>Nächste Mahnung</th>
                            <th>Hinweis</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rechnungen as $r)
                            @php
                                $faellig = $r->naechste_moeglich && $r->naechste_moeglich->lte($heute);
                            @endphp
                            <tr class="{{ $r->anzahl_hoechste_stufe >= 3 ? 'table-danger' : '' }}">
                                <td>
                                    <a href="{{ route('rechnung.edit', $r->id) }}">{{ \App\Services\MahnungService::rechnungsnummer($r) }}</a>
                                    <div class="small text-muted">{{ $r->rechnungsdatum?->format('d.m.Y') }}</div>
                                </td>
                                <td>
                                    {{ $r->rechnungsempfaenger?->name ?? '-' }}
                                    @if ($r->gebaeude?->postadresse && $r->gebaeude->postadresse->id !== $r->rechnungsempfaenger_id)
                                        <div class="small text-muted">Post: {{ $r->gebaeude->postadresse->name }}</div>
                                    @endif
                                </td>
                                <td class="text-end fw-bold">{{ number_format($r->offener_betrag, 2, ',', '.') }} €</td>
                                <td>{{ $r->erste_hoechste_stufe?->format('d.m.Y') ?? '-' }}</td>
                                <td class="text-center">
                                    <span class="badge {{ $r->anzahl_hoechste_stufe >= 3 ? 'bg-danger' : 'bg-secondary' }}">
                                        {{ $r->anzahl_hoechste_stufe }}×
                                    </span>
                                </td>
                                <td>
                                    {{ $r->letzte_mahnung?->mahndatum?->format('d.m.Y') ?? '-' }}
                                    <div class="small text-muted">{{ $r->letzte_mahnung?->versandart }}</div>
                                </td>
                                <td>
                                    @if ($r->hat_offenen_entwurf)
                                        <a href="{{ route('mahnungen.entwuerfe') }}" class="badge bg-warning text-dark text-decoration-none">Entwurf offen</a>
                                    @elseif ($faellig)
                                        <span class="badge bg-danger">jetzt fällig</span>
                                    @else
                                        {{ $r->naechste_moeglich?->format('d.m.Y') ?? '-' }}
                                    @endif
                                </td>
                                <td class="small">
                                    @if ($r->hat_offenen_entwurf)
                                        Entwurf versenden
                                    @elseif ($faellig)
                                        Im Mahnlauf erneut mahnen
                                    @elseif ($r->anzahl_hoechste_stufe >= 3)
                                        Inkasso / Anwalt erwägen
                                    @else
                                        Wartezeit läuft
                                    @endif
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
