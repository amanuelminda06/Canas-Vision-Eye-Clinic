<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-eye Rx drugs text columns on clinical_visits, placed after the findings
 * columns so the column order mirrors the three-column exam table
 * (Label | Left eye (OS) | Right eye (OD)).
 *
 * Clinical data never rides along on patients, exports, messages or the public
 * site; these columns live only on `clinical_visits` behind the clinical gate.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clinical_visits', function (Blueprint $table) {
            $table->text('right_eye_drugs')->nullable();
            $table->text('left_eye_drugs')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('clinical_visits', function (Blueprint $table) {
            $table->dropColumn(['right_eye_drugs', 'left_eye_drugs']);
        });
    }
};
