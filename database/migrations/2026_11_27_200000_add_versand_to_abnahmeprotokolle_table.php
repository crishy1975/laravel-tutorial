<?php
// Pfad: database/migrations/2026_11_27_200000_add_versand_to_abnahmeprotokolle_table.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('abnahmeprotokolle', function (Blueprint $table) {
            $table->dateTime('versendet_am')->nullable()->after('anlage_text');
            $table->text('versendet_an')->nullable()->after('versendet_am');
        });
    }

    public function down(): void
    {
        Schema::table('abnahmeprotokolle', function (Blueprint $table) {
            $table->dropColumn(['versendet_am', 'versendet_an']);
        });
    }
};
