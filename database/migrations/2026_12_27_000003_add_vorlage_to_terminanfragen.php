<?php
// PFAD: database/migrations/2026_12_27_000003_add_vorlage_to_terminanfragen.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('terminanfragen', 'vorlage_id')) {
            return;
        }

        Schema::table('terminanfragen', function (Blueprint $table) {
            // Vorlage (textvorschlaege.id) für die Nachricht an den Kunden, leer = Standardtext
            $table->unsignedBigInteger('vorlage_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('terminanfragen', function (Blueprint $table) {
            $table->dropColumn('vorlage_id');
        });
    }
};
