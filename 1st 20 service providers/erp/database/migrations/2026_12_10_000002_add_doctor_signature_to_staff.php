<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Doctor signature (HR) and the registration number used on prescriptions.
 *
 * - `registration` is the doctor's professional registration number; it is
 *   snapshotted onto every prescribed form together with the name and
 *   qualification (job title).
 * - `signature_url` points at a privately stored signature image
 *   (`/uploads/doctor-signature-<uuid>.png|jpg`) served through a gated route.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff', function (Blueprint $table): void {
            $table->string('registration', 64)->nullable()->after('specialty');
            $table->string('signature_url')->nullable()->after('photo_url');
        });
    }

    public function down(): void
    {
        Schema::table('staff', function (Blueprint $table): void {
            $table->dropColumn(['registration', 'signature_url']);
        });
    }
};
