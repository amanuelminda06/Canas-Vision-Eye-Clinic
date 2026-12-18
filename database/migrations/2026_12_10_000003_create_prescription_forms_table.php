<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Printed prescription forms saved to a patient's record, bucketed under the
 * visit they were generated from. The PDF bytes live in `stored_files`
 * (`pdf_key`) so they survive disk wipes and are served only to signed-in
 * users through a gated route.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prescription_forms', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->ulid('patient_id');
            $table->ulid('visit_id')->nullable();
            $table->string('form_type'); // eye_prescription_card | prescription_paper | sick_leave | ocular_motility
            $table->json('form_data')->nullable();
            $table->string('pdf_key')->nullable();   // stored_files.key (null for screen-only forms)
            $table->ulid('prescriber_user_id');
            $table->string('prescriber_name');
            $table->string('prescriber_qualification')->nullable();
            $table->string('prescriber_registration')->nullable();
            $table->dateTimeTz('created_at')->nullable()->useCurrent();
            $table->dateTimeTz('updated_at')->nullable();

            $table->index(['patient_id', 'created_at']);
            $table->index(['visit_id', 'form_type']);
            $table->index('prescriber_user_id');
            $table->foreign('patient_id')->references('id')->on('patients')->cascadeOnDelete();
            $table->foreign('visit_id')->references('id')->on('clinical_visits')->nullOnDelete();
            $table->foreign('prescriber_user_id')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prescription_forms');
    }
};
