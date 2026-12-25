<?php
// PFAD: routes/terminanfragen.php
// Wird in routes/web.php eingebunden:  require __DIR__ . '/terminanfragen.php';

use App\Http\Controllers\TerminanfrageController;
use App\Livewire\Terminanfragen\TerminanfragenListe;
use Illuminate\Support\Facades\Route;

// Empfang vom Formular auf resch.bz: kein Login, keine Session, dafür Schlüssel
Route::post('/terminanfragen/empfang', [TerminanfrageController::class, 'empfang'])
    ->withoutMiddleware('web')
    ->middleware('throttle:60,1')
    ->name('terminanfragen.empfang');

Route::middleware(['auth', 'admin'])->prefix('terminanfragen')->name('terminanfragen.')->group(function () {
    Route::get('/', TerminanfragenListe::class)->name('index');
    Route::get('/{anfrage}/foto', [TerminanfrageController::class, 'foto'])->whereNumber('anfrage')->name('foto');
    Route::get('/{anfrage}/gebaeude-neu', [TerminanfrageController::class, 'gebaeudeNeu'])->whereNumber('anfrage')->name('gebaeude-neu');
});
