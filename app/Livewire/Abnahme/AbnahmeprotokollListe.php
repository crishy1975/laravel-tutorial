<?php
// Pfad: app/Livewire/Abnahme/AbnahmeprotokollListe.php

namespace App\Livewire\Abnahme;

use App\Models\Abnahmeprotokoll;
use Illuminate\Support\Facades\Log;
use Livewire\Component;
use Livewire\WithPagination;

class AbnahmeprotokollListe extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    public string $suche = '';
    public string $ergebnis = '';
    public string $jahr = '';

    public function updatingSuche(): void    { $this->resetPage(); }
    public function updatingErgebnis(): void { $this->resetPage(); }
    public function updatingJahr(): void     { $this->resetPage(); }

    public function loeschen(int $id): void
    {
        Abnahmeprotokoll::findOrFail($id)->delete();
        Log::info('Abnahmeprotokoll gelöscht (Liste)', ['id' => $id]);
    }

    public function render()
    {
        $suche = trim($this->suche);

        $protokolle = Abnahmeprotokoll::with(['gebaeude', 'kamine'])
            ->when($suche !== '', function ($q) use ($suche) {
                $like = '%' . $suche . '%';
                $q->where(function ($q) use ($like) {
                    $q->where('pruefung_nr', 'like', $like)
                      ->orWhere('st_name', 'like', $like)
                      ->orWhere('st_anschrift', 'like', $like)
                      ->orWhere('bes_name', 'like', $like)
                      ->orWhereHas('kamine', fn ($k) => $k
                          ->where('inst_name', 'like', $like)
                          ->orWhere('bezeichnung', 'like', $like))
                      ->orWhereHas('gebaeude', fn ($g) => $g
                          ->where('codex', 'like', $like)
                          ->orWhere('gebaeude_name', 'like', $like)
                          ->orWhere('strasse', 'like', $like));
                });
            })
            ->when($this->ergebnis === Abnahmeprotokoll::OPTIONEN['ergebnis'][1], fn ($q) => $q
                ->whereHas('kamine', fn ($k) => $k->where('ergebnis', Abnahmeprotokoll::OPTIONEN['ergebnis'][1])))
            ->when($this->ergebnis === Abnahmeprotokoll::OPTIONEN['ergebnis'][0], fn ($q) => $q
                ->whereHas('kamine')
                ->whereDoesntHave('kamine', fn ($k) => $k
                    ->where('ergebnis', '!=', Abnahmeprotokoll::OPTIONEN['ergebnis'][0])
                    ->orWhereNull('ergebnis')))
            ->when($this->jahr !== '', fn ($q) => $q->whereYear('datum', (int) $this->jahr))
            ->orderByDesc('datum')
            ->orderByDesc('id')
            ->paginate(25);

        $jahre = Abnahmeprotokoll::whereNotNull('datum')
            ->selectRaw('DISTINCT YEAR(datum) as j')
            ->orderByDesc('j')
            ->pluck('j');

        return view('livewire.abnahme.abnahmeprotokoll-liste', [
            'protokolle'       => $protokolle,
            'jahre'            => $jahre,
            'ergebnisOptionen' => Abnahmeprotokoll::OPTIONEN['ergebnis'],
        ])->extends('layouts.app')->section('content');
    }
}
