<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The three patient forms (Rx Drugs, Glasses, Sick Leave) are entered on
 * screen and saved as one record linked to the visit and the patient. The
 * entered field values live here as JSON, next to the generated PDF, so a
 * saved form can be re-opened, edited and printed from the patient record.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prescription_forms', function (Blueprint $table): void {
            $table->json('form_data')->nullable()->after('form_type');
        });
    }

    public function down(): void
    {
        Schema::table('prescription_forms', function (Blueprint $table): void {
            $table->dropColumn('form_data');
        });
    }
};
