<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Patient-level medical history (Hx of HPN / Hx of DM). This belongs on the
 * patient's clinical profile, not on every visit, so the same history is
 * carried across all visits. Editable by the OWNER and doctors; every save is
 * audited by ClinicalRecordController::saveProfile().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_clinical_profiles', function (Blueprint $table): void {
            $table->boolean('hpn_yes')->nullable();
            $table->text('hpn_details')->nullable();
            $table->boolean('dm_yes')->nullable();
            $table->text('dm_details')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('patient_clinical_profiles', function (Blueprint $table): void {
            $table->dropColumn(['hpn_yes', 'hpn_details', 'dm_yes', 'dm_details']);
        });
    }
};
