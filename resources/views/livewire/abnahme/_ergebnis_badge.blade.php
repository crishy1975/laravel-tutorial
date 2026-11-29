{{-- Pfad: resources/views/livewire/abnahme/_ergebnis_badge.blade.php --}}
{{-- Erwartet: $p (Abnahmeprotokoll, idealerweise mit geladenen kamine) --}}
@php $erg = $p->gesamtErgebnis(); @endphp
@if(!$erg)
    <span class="badge bg-secondary">offen</span>
@elseif($p->istGeeignet())
    <span class="badge bg-success"><i class="bi bi-check-lg"></i> geeignet</span>
@else
    <span class="badge bg-danger"><i class="bi bi-x-lg"></i> nicht geeignet</span>
@endif
@if($p->signiert_am)
    <i class="bi bi-patch-check-fill text-primary ms-1" title="digital signiert {{ $p->signiert_am->format('d.m.Y H:i') }}"></i>
@endif
@if($p->versendet_am)
    <i class="bi bi-envelope-check text-success ms-1" title="versendet {{ $p->versendet_am->format('d.m.Y H:i') }} an {{ $p->versendet_an }}"></i>
@endif
