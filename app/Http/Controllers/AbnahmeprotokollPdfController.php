<?php
// Pfad: app/Http/Controllers/AbnahmeprotokollPdfController.php

namespace App\Http\Controllers;

use App\Models\Abnahmeprotokoll;
use Illuminate\Support\Facades\Log;

class AbnahmeprotokollPdfController extends Controller
{
    /**
     * PDF im Browser anzeigen (?download=1 → Download)
     */
    public function show(int $id)
    {
        $p = Abnahmeprotokoll::with('gebaeude')->findOrFail($id);

        try {
            $pdf = $p->pdf();
            $dateiname = $p->pdfDateiname();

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
}
