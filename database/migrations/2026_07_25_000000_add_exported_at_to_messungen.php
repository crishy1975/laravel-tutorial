<?php
// PFAD: database/migrations/2026_07_25_000000_add_exported_at_to_messungen.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bei der KG legt schon die Migration vom 18.04. diese Spalte an
        if (Schema::hasColumn('messungen', 'exported_at')) {
            return;
        }

        Schema::table('messungen', function (Blueprint $table) {
            $table->timestamp('exported_at')->nullable()->after('updated_at');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('messungen', 'exported_at')) {
            return;
        }

        Schema::table('messungen', function (Blueprint $table) {
            $table->dropColumn('exported_at');
        });
    }
};
