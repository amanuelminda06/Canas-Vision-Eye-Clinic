<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Add prescribed ophthalmic drugs (per eye) to the clinical visit eye
 * examination so the Rx drugs row of the three-column eye examination record
 * can be populated and audited.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clinical_visits', function (Blueprint $table): void {
            $table->text('right_eye_drugs')->nullable()
                ->after('right_eye_findings');
            $table->text('left_eye_drugs')->nullable()
                ->after('left_eye_findings');
        });
    }

    public function down(): void
    {
        Schema::table('clinical_visits', function (Blueprint $table): void {
            $table->dropColumn(['right_eye_drugs', 'left_eye_drugs']);
        });
    }
};
