<?php
// Pfad: app/Providers/AppServiceProvider.php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();   // 👈 einmal global

        // Langsame Datenbank-Abfragen protokollieren (Diagnose IONOS-Performance)
        // Ein-/Ausschalten über .env: SLOW_QUERY_LOG=true / false
        // Schwelle in Millisekunden: SLOW_QUERY_MS=200
        // (Werte kommen über config/app.php, damit es auch mit config:cache funktioniert)
        if (config('app.slow_query_log')) {
            $schwelle = (int) config('app.slow_query_ms', 200);

            DB::listen(function ($query) use ($schwelle) {
                if ($query->time >= $schwelle) {
                    Log::warning('Langsame Query', [
                        'ms'       => $query->time,
                        'sql'      => $query->sql,
                        'bindings' => $query->bindings,
                        'url'      => app()->runningInConsole() ? 'console' : request()->fullUrl(),
                    ]);
                }
            });

            // Zusätzlich: Seitenaufrufe mit sehr vielen Abfragen erkennen (N+1)
            $anzahl = 0;
            DB::listen(function () use (&$anzahl) {
                $anzahl++;
            });

            app()->terminating(function () use (&$anzahl) {
                if ($anzahl > 50 && ! app()->runningInConsole()) {
                    Log::warning('Viele Queries pro Request', [
                        'anzahl' => $anzahl,
                        'url'    => request()->fullUrl(),
                    ]);
                }
            });
        }
    }
}
