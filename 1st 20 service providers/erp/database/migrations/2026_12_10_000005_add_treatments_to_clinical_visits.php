<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Treatment given on a clinical visit, registered line by line: one entry per
 * medicine with drug name, strength, dosage form, dose, duration and quantity.
 * Stored as a JSON list on the visit (`{drugName, strength, dosageForm, dose,
 * duration, quantity}` per line) because the lines are only ever read and
 * printed together with their visit; each line prints on its own row of the
 * prescription paper.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clinical_visits', function (Blueprint $table): void {
            $table->json('treatments')->nullable()->after('rx_drugs');
        });
    }

    public function down(): void
    {
        Schema::table('clinical_visits', function (Blueprint $table): void {
            $table->dropColumn('treatments');
        });
    }
};
