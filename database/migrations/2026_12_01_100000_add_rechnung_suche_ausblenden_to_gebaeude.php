<?php
// Pfad: database/migrations/2026_12_01_100000_add_rechnung_suche_ausblenden_to_gebaeude.php
//
// ⭐ Flag: Gebäude aus der Suche "Rechnung Vorjahre, keine im aktuellen Jahr" ausblenden

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gebaeude', function (Blueprint $table) {
            $table->boolean('rechnung_suche_ausblenden')->default(false)->after('rechnung_schreiben');
        });
    }

    public function down(): void
    {
        Schema::table('gebaeude', function (Blueprint $table) {
            $table->dropColumn('rechnung_suche_ausblenden');
        });
    }
};
