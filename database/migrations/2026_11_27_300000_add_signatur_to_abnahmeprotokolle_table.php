<?php
// Pfad: database/migrations/2026_11_27_300000_add_signatur_to_abnahmeprotokolle_table.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('abnahmeprotokolle', function (Blueprint $table) {
            $table->string('signiert_pfad')->nullable()->after('versendet_an');
            $table->string('signiert_dateiname')->nullable()->after('signiert_pfad');
            $table->string('signiert_typ', 10)->nullable()->after('signiert_dateiname'); // pades | cades
            $table->dateTime('signiert_am')->nullable()->after('signiert_typ');
        });
    }

    public function down(): void
    {
        Schema::table('abnahmeprotokolle', function (Blueprint $table) {
            $table->dropColumn(['signiert_pfad', 'signiert_dateiname', 'signiert_typ', 'signiert_am']);
        });
    }
};
