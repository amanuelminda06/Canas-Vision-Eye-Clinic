<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clinical data management: one medical history/allergy profile per patient
 * plus dated clinical visits with right/left eye examination fields.
 *
 * These tables are deliberately separate from `patients` so clinical data can
 * never ride along on a patient list, export, message or public projection.
 * Records are never hard-deleted; the profile is updated in place and visits
 * are append-only once their same-day edit window closes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_clinical_profiles', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('patient_id')->unique();
            $table->text('medical_history')->nullable();
            $table->text('allergies')->nullable();
            $table->ulid('created_by');
            $table->ulid('updated_by')->nullable();
            $table->dateTimeTz('created_at')->nullable()->useCurrent();
            $table->dateTimeTz('updated_at')->nullable();

            $table->foreign('patient_id')->references('id')->on('patients')->cascadeOnDelete();
            $table->foreign('created_by')->references('id')->on('users');
            $table->foreign('updated_by')->references('id')->on('users');
        });

        Schema::create('clinical_visits', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('patient_id');
            $table->ulid('author_id');
            $table->date('visit_date');

            $table->text('chief_complaint')->nullable();
            $table->text('notes')->nullable();

            // Right eye examination.
            $table->string('right_eye_visual_acuity', 32)->nullable();
            $table->string('right_eye_sphere', 16)->nullable();
            $table->string('right_eye_cylinder', 16)->nullable();
            $table->string('right_eye_axis', 8)->nullable();
            $table->string('right_eye_intraocular_pressure', 16)->nullable();
            $table->text('right_eye_findings')->nullable();

            // Left eye examination.
            $table->string('left_eye_visual_acuity', 32)->nullable();
            $table->string('left_eye_sphere', 16)->nullable();
            $table->string('left_eye_cylinder', 16)->nullable();
            $table->string('left_eye_axis', 8)->nullable();
            $table->string('left_eye_intraocular_pressure', 16)->nullable();
            $table->text('left_eye_findings')->nullable();

            $table->dateTimeTz('created_at')->nullable()->useCurrent();
            $table->dateTimeTz('updated_at')->nullable();

            $table->index(['patient_id', 'visit_date']);
            $table->foreign('patient_id')->references('id')->on('patients')->cascadeOnDelete();
            $table->foreign('author_id')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical_visits');
        Schema::dropIfExists('patient_clinical_profiles');
    }
};
