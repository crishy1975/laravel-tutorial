<?php
// database/migrations/2026_12_06_000003_add_bemerkung_to_impianti.php

use App\Models\Impianto;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kurz-Bemerkung (max. 5 Zeichen) pro Anlage, z. B. "ok", "5", "4", "ge".
 * Dient zum Sortieren und Filtern der Anlagenliste.
 */
return new class extends Migration
{
    public function up(): void
    {
        $tabelle = (new Impianto)->getTable();

        if (!Schema::hasColumn($tabelle, 'bemerkung')) {
            Schema::table($tabelle, function (Blueprint $table) {
                $table->string('bemerkung', 5)->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        $tabelle = (new Impianto)->getTable();

        if (Schema::hasColumn($tabelle, 'bemerkung')) {
            Schema::table($tabelle, function (Blueprint $table) {
                $table->dropIndex(['bemerkung']);
                $table->dropColumn('bemerkung');
            });
        }
    }
};
