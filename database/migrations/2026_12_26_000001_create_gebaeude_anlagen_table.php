<?php
// PFAD: database/migrations/2026_12_26_000001_create_gebaeude_anlagen_table.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('gebaeude_anlagen')) {
            return;
        }

        // Eigene Tabelle: Die Anlagen kommen vom Amt (CSV) und bleiben unverändert.
        // Eine Anlage gehört zu höchstens einem Gebäude, ein Gebäude kann mehrere Anlagen haben.
        Schema::create('gebaeude_anlagen', function (Blueprint $table) {
            $table->id();
            $table->string('kodex', 20)->unique();              // impianti.Feld_a
            $table->unsignedBigInteger('gebaeude_id')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gebaeude_anlagen');
    }
};
