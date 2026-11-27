{{-- Pfad: resources/views/livewire/abnahme/_ergebnis_badge.blade.php --}}
@if(!$p->ergebnis)
    <span class="badge bg-secondary">offen</span>
@elseif($p->istGeeignet())
    <span class="badge bg-success"><i class="bi bi-check-lg"></i> geeignet</span>
@else
    <span class="badge bg-danger"><i class="bi bi-x-lg"></i> nicht geeignet</span>
@endif
