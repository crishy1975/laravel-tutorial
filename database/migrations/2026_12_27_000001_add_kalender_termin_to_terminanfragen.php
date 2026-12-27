<?php
// PFAD: database/migrations/2026_12_27_000001_add_kalender_termin_to_terminanfragen.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('terminanfragen', 'kalender_termin')) {
            return;
        }

        Schema::table('terminanfragen', function (Blueprint $table) {
            // Mit welcher Zeit der Termin in den Google Kalender ging, z.B. "28.12.2026, 07:30 - 08:30"
            $table->string('kalender_termin', 60)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('terminanfragen', function (Blueprint $table) {
            $table->dropColumn('kalender_termin');
        });
    }
};
