<?php
// Pfad: app/Http/Controllers/AbnahmeprotokollPdfController.php

namespace App\Http\Controllers;

use App\Models\Abnahmeprotokoll;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AbnahmeprotokollPdfController extends Controller
{
    /**
     * PDF im Browser anzeigen (?download=1 → Download)
     */
    public function show(int $id)
    {
        $p = Abnahmeprotokoll::with('gebaeude')->findOrFail($id);

        try {
            $pdf = Pdf::loadView('abnahme.pdf', ['p' => $p])
                ->setPaper('a4', 'portrait')
                ->setOption('defaultFont', 'DejaVu Sans')
                ->setOption('isRemoteEnabled', false);

            $dateiname = $this->dateiname($p);

            return request()->boolean('download')
                ? $pdf->download($dateiname)
                : $pdf->stream($dateiname);
        } catch (\Throwable $e) {
            Log::error('Abnahmeprotokoll PDF fehlgeschlagen', [
                'id'     => $id,
                'fehler' => $e->getMessage(),
                'datei'  => $e->getFile() . ':' . $e->getLine(),
            ]);

            return response(
                '<h3>PDF konnte nicht erstellt werden</h3>'
                . '<p><strong>Fehler:</strong> ' . e($e->getMessage()) . '</p>'
                . '<p><small>' . e($e->getFile()) . ':' . $e->getLine() . '</small></p>',
                500
            );
        }
    }

    private function dateiname(Abnahmeprotokoll $p): string
    {
        $teile = array_filter([
            'Abnahme',
            $p->gebaeude?->codex,
            $p->pruefung_nr ? str_replace('/', '-', $p->pruefung_nr) : null,
            'A' . ($p->abgasanlage_nr ?: '1'),
        ]);

        return Str::slug(implode('_', $teile), '_') . '.pdf';
    }
}
