<?php
// PFAD: database/migrations/2026_12_25_000002_add_vorschlag_to_terminanfragen.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('terminanfragen', function (Blueprint $table) {
            $table->date('vorschlag_datum')->nullable();
            $table->string('vorschlag_von', 5)->nullable();
            $table->string('vorschlag_bis', 5)->nullable();
            $table->string('vorschlag_weg', 10)->nullable();   // sms | whatsapp
            $table->timestamp('vorschlag_am')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('terminanfragen', function (Blueprint $table) {
            $table->dropColumn(['vorschlag_datum', 'vorschlag_von', 'vorschlag_bis', 'vorschlag_weg', 'vorschlag_am']);
        });
    }
};
