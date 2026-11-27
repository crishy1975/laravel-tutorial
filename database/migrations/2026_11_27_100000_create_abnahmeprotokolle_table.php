<?php
// Pfad: database/migrations/2026_11_27_100000_create_abnahmeprotokolle_table.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('abnahmeprotokolle', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('gebaeude_id')->index();
            $table->unsignedBigInteger('installateur_adresse_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();

            // Kopf
            $table->string('pruefung_nr', 50)->nullable();
            $table->date('datum')->nullable();

            // 1. Ergebnis der Abgasanlage
            $table->string('ergebnis', 150)->nullable();
            $table->string('abgasanlage_nr', 20)->nullable();
            $table->string('abgasanlage_von', 20)->nullable();
            $table->text('ergebnis_bemerkung')->nullable();

            // 2.1 Kaminkehrer (Vorbelegung aus Abnahmeprotokoll::KAMINKEHRER)
            $table->string('kk_name')->nullable();
            $table->string('kk_anschrift')->nullable();
            $table->string('kk_wohnort')->nullable();

            // 2.2 Standort (Snapshot aus Gebäude)
            $table->string('st_name')->nullable();
            $table->string('st_anschrift')->nullable();
            $table->string('st_wohnort')->nullable();
            $table->text('st_bauparzelle')->nullable();
            $table->text('st_baukonzession')->nullable();
            $table->text('st_beschreibung')->nullable();

            // 2.3 Besitzer (Snapshot aus Rechnungsempfänger)
            $table->string('bes_name')->nullable();
            $table->string('bes_anschrift')->nullable();
            $table->string('bes_wohnort')->nullable();

            // 3.1 Gerät
            $table->string('geraet_anzahl', 20)->nullable();
            $table->string('geraet_leistung_kw', 30)->nullable();
            $table->string('brennstoff', 150)->nullable();
            $table->string('geraet_typ', 150)->nullable();
            $table->string('verwendung', 150)->nullable();

            // 3.2 Abgasanlage
            $table->string('kamin_zustand', 150)->nullable();
            $table->string('kamin_typ', 150)->nullable();
            $table->string('norm', 150)->nullable();
            $table->string('laenge_m', 20)->nullable();
            $table->string('durchmesser_mm', 20)->nullable();
            $table->text('kamin_bemerkung')->nullable();

            // 3.3 Material
            $table->string('mat_innen', 150)->nullable();
            $table->string('mat_aussen', 150)->nullable();
            $table->string('mat_isolierung', 150)->nullable();
            $table->text('mat_bemerkung')->nullable();

            // 3.4 Installationsfirma (Snapshot aus adressen)
            $table->string('inst_name')->nullable();

            // 3.5 Konformitätserklärung Kamin
            $table->string('konf_kamin_vorhanden', 20)->nullable();
            $table->string('konf_kamin_nr', 50)->nullable();
            $table->date('konf_kamin_datum')->nullable();
            $table->string('konf_kamin_von')->nullable();

            // 3.6 Konformitätserklärung Feuerstätte
            $table->string('konf_geraet_vorhanden', 20)->nullable();
            $table->string('konf_geraet_nr', 50)->nullable();
            $table->date('konf_geraet_datum')->nullable();
            $table->string('konf_geraet_von')->nullable();

            // 3.7 Zulassung
            $table->string('zul_temp_c', 20)->nullable();
            $table->string('zul_betriebsweise', 150)->nullable();
            $table->string('zul_abstand_mm', 20)->nullable();
            $table->string('zul_ausbrandsicher', 20)->nullable();
            $table->string('zul_kondensat', 150)->nullable();
            $table->string('zul_kennzeichnung')->nullable();

            // 4.1 Ergebnisse der Überprüfung
            $table->string('erg_struktur', 150)->nullable();
            $table->string('erg_zuluft', 150)->nullable();
            $table->string('erg_dichtheit', 150)->nullable();
            $table->string('erg_innenbeschau', 150)->nullable();
            $table->string('erg_sicherheit_dach', 150)->nullable();
            $table->text('erg_bemerkung')->nullable();

            // 6. Anlage
            $table->text('anlage_text')->nullable();

            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('abnahmeprotokolle');
    }
};
