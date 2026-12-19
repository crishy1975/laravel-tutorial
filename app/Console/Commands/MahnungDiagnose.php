<?php
// Pfad: app/Console/Commands/MahnungDiagnose.php

namespace App\Console\Commands;

use App\Models\MahnungEinstellung;
use App\Models\Rechnung;
use App\Services\MahnungService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Zeigt, warum eine Rechnung (nicht) gemahnt wird.
 *
 *   php artisan mahnung:diagnose 2026/0054     → eine Rechnung (Nummer oder ID)
 *   php artisan mahnung:diagnose --alle        → alle offenen, überfälligen Rechnungen
 */
class MahnungDiagnose extends Command
{
    protected $signature = 'mahnung:diagnose {rechnung? : Rechnungsnummer (z.B. 2026/0054) oder ID} {--alle : Alle überfälligen Rechnungen prüfen}';

    protected $description = 'Zeigt, warum eine Rechnung im Mahnlauf (nicht) erscheint';

    public function handle(MahnungService $service): int
    {
        if ($this->option('alle')) {
            return $this->pruefeAlle($service);
        }

        $eingabe = $this->argument('rechnung');
        if (!$eingabe) {
            $this->error('Bitte Rechnungsnummer/ID angeben oder --alle verwenden.');
            return self::FAILURE;
        }

        $rechnung = $this->findeRechnung($eingabe);
        if (!$rechnung) {
            $this->error("Rechnung '{$eingabe}' nicht gefunden.");
            return self::FAILURE;
        }

        $ergebnis = $service->diagnose($rechnung);

        $this->info("Rechnung #{$rechnung->id} ({$eingabe})");
        foreach ($ergebnis['pruefungen'] as $pr) {
            $this->line(($pr['ok'] ? '  <fg=green>✔</> ' : '  <fg=red>✘</> ') . $pr['text']);
        }
        $this->newLine();
        $ergebnis['mahnbar']
            ? $this->info('→ Rechnung ist JETZT mahnbar.')
            : $this->warn('→ Rechnung wird derzeit NICHT gemahnt (siehe ✘).');

        return self::SUCCESS;
    }

    /**
     * Alle Rechnungen, die älter als die Zahlungsfrist und nicht bezahlt sind –
     * unabhängig von Status/Typ, damit auch die "verschwundenen" auftauchen.
     */
    protected function pruefeAlle(MahnungService $service): int
    {
        $frist = MahnungEinstellung::getZahlungsfristTage();
        $stichtag = now()->startOfDay()->subDays($frist)->toDateString();

        $rechnungen = Rechnung::whereNotNull('rechnungsdatum')
            ->where('rechnungsdatum', '<', $stichtag)
            ->where(fn($q) => $q->whereNull('status')->orWhereNotIn('status', ['paid', 'draft']))
            ->orderBy('rechnungsdatum')
            ->get();

        $zeilen = [];
        foreach ($rechnungen as $r) {
            $d = $service->diagnose($r);
            if ($d['mahnbar']) {
                continue;
            }
            $grund = collect($d['pruefungen'])->firstWhere('ok', false)['text'] ?? '-';
            $zeilen[] = [
                $r->id,
                $r->volle_rechnungsnummer ?? $r->rechnungsnummer ?? '-',
                $r->rechnungsdatum->format('d.m.Y'),
                $r->status ?? 'NULL',
                $r->typ_rechnung ?? 'NULL',
                mb_strimwidth($grund, 0, 90, '…'),
            ];
        }

        $this->info(count($rechnungen) . ' Rechnungen geprüft (nicht paid/draft, älter als ' . $frist . ' Tage).');
        $this->info(count($zeilen) . ' davon werden derzeit NICHT gemahnt:');
        $this->table(['ID', 'Nummer', 'Datum', 'Status', 'Typ', 'Erster Grund'], $zeilen);

        return self::SUCCESS;
    }

    protected function findeRechnung(string $eingabe): ?Rechnung
    {
        if (ctype_digit($eingabe)) {
            return Rechnung::find((int) $eingabe);
        }

        if (Schema::hasColumn('rechnungen', 'rechnungsnummer')) {
            $r = Rechnung::where('rechnungsnummer', $eingabe)->first();
            if ($r) {
                return $r;
            }
        }

        // Format "2026/0054" → jahr + laufnummer
        if (preg_match('#^(\d{4})/(\d+)$#', $eingabe, $m)
            && Schema::hasColumn('rechnungen', 'jahr')
            && Schema::hasColumn('rechnungen', 'laufnummer')) {
            return Rechnung::where('jahr', (int) $m[1])
                ->where(fn($q) => $q->where('laufnummer', (int) $m[2])->orWhere('laufnummer', $m[2]))
                ->first();
        }

        return null;
    }
}
