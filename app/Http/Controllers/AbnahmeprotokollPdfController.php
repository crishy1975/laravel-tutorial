<?php
// Pfad: app/Http/Controllers/AbnahmeprotokollPdfController.php

namespace App\Http\Controllers;

use App\Models\Abnahmeprotokoll;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;

class AbnahmeprotokollPdfController extends Controller
{
    /**
     * PDF im Browser anzeigen (?download=1 → Download)
     */
    public function show(int $id)
    {
        $p = Abnahmeprotokoll::with('gebaeude')->findOrFail($id);

        $pdf = Pdf::loadView('abnahme.pdf', ['p' => $p])
            ->setPaper('a4', 'portrait')
            ->setOption('defaultFont', 'DejaVu Sans');

        $dateiname = $this->dateiname($p);

        return request()->boolean('download')
            ? $pdf->download($dateiname)
            : $pdf->stream($dateiname);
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
