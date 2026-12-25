<?php
// PFAD: database/migrations/2026_12_25_000003_add_termin_to_terminanfragen.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('terminanfragen', function (Blueprint $table) {
            // Fest vereinbarter Termin (der Vorschlag steht getrennt davon in vorschlag_*)
            $table->date('termin_datum')->nullable()->index();
            $table->string('termin_von', 5)->nullable();
            $table->string('termin_bis', 5)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('terminanfragen', function (Blueprint $table) {
            $table->dropColumn(['termin_datum', 'termin_von', 'termin_bis']);
        });
    }
};
