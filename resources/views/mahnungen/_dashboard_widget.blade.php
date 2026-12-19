{{-- resources/views/mahnungen/_dashboard_widget.blade.php --}}
{{--
    Mahnwesen-Widget für das Haupt-Dashboard.
    Einbinden: @include('mahnungen._dashboard_widget')

    ⭐ ÜBERARBEITET: Zeigt jede unbezahlte, überfällige Rechnung, die gerade
    nicht automatisch gemahnt wird – immer mit Grund und Aktion.
--}}
@php
    $mahnungService  = app(\App\Services\MahnungService::class);
    $handlungsbedarf = $handlungsbedarf ?? $mahnungService->getHandlungsbedarf();
    $bankAktualitaet = $bankAktualitaet ?? $mahnungService->getBankAktualitaet();
    $z = $handlungsbedarf['zaehler'];
@endphp

@if ($z['offen_gesamt'] > 0 || $z['entwuerfe'] > 0)

    {{-- Bank-Aktualitäts-Warnung --}}
    @if ($bankAktualitaet['warnung'] ?? false)
        <div class="alert alert-warning d-flex align-items-center mb-3">
            <i class="bi bi-bank me-2"></i>
            <div class="flex-grow-1">
                <strong>Bank-Buchungen veraltet!</strong>
                <span class="text-muted">({{ (int) round($bankAktualitaet['tage_alt']) }} Tage alt)</span>
                – bitte vor dem Mahnlauf aktualisieren.
            </div>
            <a href="{{ route('bank.import') }}" class="btn btn-sm btn-warning">
                <i class="bi bi-upload"></i> Importieren
            </a>
        </div>
    @endif

    @include('mahnungen.partials.hinweise', ['handlungsbedarf' => $handlungsbedarf])

@endif
