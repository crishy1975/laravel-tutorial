<?php
// Pfad: database/migrations/2026_11_29_100000_umbau_abnahme_mehrere_kamine.php
//
// ACHTUNG: Löscht alle bisherigen Abnahmeprotokolle (nur Testdaten) und baut
// die Struktur neu auf: 1 Protokoll (Dokument) → n Kamine.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('abnahme_kamine');
        Schema::dropIfExists('abnahmeprotokolle');

        // ═══ PROTOKOLL (Dokument) ═══
        Schema::create('abnahmeprotokolle', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('gebaeude_id')->index();
            $table->unsignedBigInteger('user_id')->nullable();

            $table->string('pruefung_nr', 50)->nullable();
            $table->date('datum')->nullable();

            // 2.1 Kaminkehrer
            $table->string('kk_name')->nullable();
            $table->string('kk_anschrift')->nullable();
            $table->string('kk_wohnort')->nullable();

            // 2.2 Standort
            $table->string('st_name')->nullable();
            $table->string('st_anschrift')->nullable();
            $table->string('st_wohnort')->nullable();
            $table->text('st_bauparzelle')->nullable();
            $table->text('st_baukonzession')->nullable();
            $table->text('st_beschreibung')->nullable();

            // 2.3 Besitzer
            $table->string('bes_name')->nullable();
            $table->string('bes_anschrift')->nullable();
            $table->string('bes_wohnort')->nullable();

            // 6. Anlage
            $table->text('anlage_text')->nullable();

            // Versand
            $table->dateTime('versendet_am')->nullable();
            $table->text('versendet_an')->nullable();

            // Digitale Signatur
            $table->string('signiert_pfad')->nullable();
            $table->string('signiert_dateiname')->nullable();
            $table->string('signiert_typ', 10)->nullable();
            $table->dateTime('signiert_am')->nullable();

            $table->timestamps();
            $table->softDeletes();
        });

        // ═══ KAMINE (Abgasanlagen) ═══
        Schema::create('abnahme_kamine', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('abnahmeprotokoll_id')->index();
            $table->unsignedInteger('reihenfolge')->default(1);
            $table->string('bezeichnung')->nullable();
            $table->unsignedBigInteger('installateur_adresse_id')->nullable();

            // 1. Ergebnis
            $table->string('ergebnis', 150)->nullable();
            $table->text('ergebnis_bemerkung')->nullable();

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

            // 3.4 Installationsfirma
            $table->string('inst_name')->nullable();

            // 3.5 Konformität Kamin
            $table->string('konf_kamin_vorhanden', 20)->nullable();
            $table->string('konf_kamin_nr', 50)->nullable();
            $table->date('konf_kamin_datum')->nullable();
            $table->string('konf_kamin_von')->nullable();

            // 3.6 Konformität Feuerstätte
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

            // 4.1 Prüfergebnisse
            $table->string('erg_struktur', 150)->nullable();
            $table->string('erg_zuluft', 150)->nullable();
            $table->string('erg_dichtheit', 150)->nullable();
            $table->string('erg_innenbeschau', 150)->nullable();
            $table->string('erg_sicherheit_dach', 150)->nullable();
            $table->text('erg_bemerkung')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('abnahme_kamine');
        Schema::dropIfExists('abnahmeprotokolle');
    }
};
