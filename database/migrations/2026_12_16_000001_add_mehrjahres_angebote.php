<?php
// database/migrations/2026_12_16_000001_add_mehrjahres_angebote.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('angebote', function (Blueprint $table) {
            // Laufzeit in Jahren (1 = normales Angebot wie bisher)
            $table->unsignedTinyInteger('laufzeit_jahre')->default(1)->after('gueltig_bis');
            // Erstes Leistungsjahr (nur bei Mehrjahres-Angeboten gesetzt)
            $table->unsignedSmallInteger('start_jahr')->nullable()->after('laufzeit_jahre');
            // Jaehrliche Erhoehung in % ab dem 2. Jahr (kumulativ)
            $table->decimal('jaehrliche_erhoehung', 5, 2)->default(0)->after('start_jahr');
        });

        Schema::table('angebot_positionen', function (Blueprint $table) {
            // Leistungsjahr der Position (NULL = einjaehriges Angebot)
            $table->unsignedSmallInteger('leistungsjahr')->nullable()->after('position');
            $table->index(['angebot_id', 'leistungsjahr']);
        });
    }

    public function down(): void
    {
        Schema::table('angebot_positionen', function (Blueprint $table) {
            $table->dropIndex(['angebot_id', 'leistungsjahr']);
            $table->dropColumn('leistungsjahr');
        });

        Schema::table('angebote', function (Blueprint $table) {
            $table->dropColumn(['laufzeit_jahre', 'start_jahr', 'jaehrliche_erhoehung']);
        });
    }
};
