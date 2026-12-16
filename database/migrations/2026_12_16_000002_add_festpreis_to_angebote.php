<?php
// database/migrations/2026_12_16_000002_add_festpreis_to_angebote.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('angebote', function (Blueprint $table) {
            // Mehrjahres-Angebot: gleicher Betrag in jedem Jahr (Durchschnitt inkl. Erhoehung)
            $table->boolean('festpreis')->default(false)->after('jaehrliche_erhoehung');
        });
    }

    public function down(): void
    {
        Schema::table('angebote', function (Blueprint $table) {
            $table->dropColumn('festpreis');
        });
    }
};
