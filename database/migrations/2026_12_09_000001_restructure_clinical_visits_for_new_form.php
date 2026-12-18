<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clinical_visits', function (Blueprint $table): void {
            // Section 2: History extras
            $table->boolean('hpn_yes')->nullable();
            $table->text('hpn_details')->nullable();
            $table->boolean('dm_yes')->nullable();
            $table->text('dm_details')->nullable();

            // Section 3: Visual acuity unaided
            $table->string('va_unaided_od', 32)->nullable();
            $table->string('va_unaided_os', 32)->nullable();

            // Section 4: Refraction - AR
            $table->string('ar_od_sphere', 16)->nullable();
            $table->string('ar_od_cylinder', 16)->nullable();
            $table->string('ar_od_axis', 8)->nullable();
            $table->string('ar_os_sphere', 16)->nullable();
            $table->string('ar_os_cylinder', 16)->nullable();
            $table->string('ar_os_axis', 8)->nullable();

            // Section 4: Refraction - Lensometer
            $table->string('lensometer_od_sphere', 16)->nullable();
            $table->string('lensometer_od_cylinder', 16)->nullable();
            $table->string('lensometer_od_axis', 8)->nullable();
            $table->string('lensometer_os_sphere', 16)->nullable();
            $table->string('lensometer_os_cylinder', 16)->nullable();
            $table->string('lensometer_os_axis', 8)->nullable();

            // Section 4: Aided VA
            $table->string('aided_va_od', 32)->nullable();
            $table->string('aided_va_os', 32)->nullable();

            // Section 4: PD
            $table->string('pd_mm', 32)->nullable();

            // Section 5: Eye pressure (TOD/TOS)
            $table->string('iop_od', 16)->nullable();
            $table->string('iop_os', 16)->nullable();

            // Section 6: External and anterior examination
            $table->string('ext_lids_od', 255)->nullable();
            $table->string('ext_lids_os', 255)->nullable();
            $table->string('ext_conjunctiva_od', 255)->nullable();
            $table->string('ext_conjunctiva_os', 255)->nullable();
            $table->string('ext_cornea_od', 255)->nullable();
            $table->string('ext_cornea_os', 255)->nullable();
            $table->string('ext_ac_od', 255)->nullable();
            $table->string('ext_ac_os', 255)->nullable();
            $table->string('ext_pupil_od', 255)->nullable();
            $table->string('ext_pupil_os', 255)->nullable();
            $table->string('ext_lens_od', 255)->nullable();
            $table->string('ext_lens_os', 255)->nullable();

            // Section 7: Back of the eye
            $table->string('fundus_od', 255)->nullable();
            $table->string('fundus_os', 255)->nullable();

            // Section 8: Assessment & Prescription
            $table->text('assessment')->nullable();
            $table->string('add_od', 32)->nullable();
            $table->string('add_os', 32)->nullable();
            $table->string('rx_od_sphere', 16)->nullable();
            $table->string('rx_od_cylinder', 16)->nullable();
            $table->string('rx_od_axis', 8)->nullable();
            $table->string('rx_os_sphere', 16)->nullable();
            $table->string('rx_os_cylinder', 16)->nullable();
            $table->string('rx_os_axis', 8)->nullable();
            $table->text('rx_drugs')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('clinical_visits', function (Blueprint $table): void {
            $table->dropColumn([
                'hpn_yes', 'hpn_details', 'dm_yes', 'dm_details',
                'va_unaided_od', 'va_unaided_os',
                'ar_od_sphere', 'ar_od_cylinder', 'ar_od_axis', 'ar_os_sphere', 'ar_os_cylinder', 'ar_os_axis',
                'lensometer_od_sphere', 'lensometer_od_cylinder', 'lensometer_od_axis', 'lensometer_os_sphere', 'lensometer_os_cylinder', 'lensometer_os_axis',
                'aided_va_od', 'aided_va_os', 'pd_mm',
                'iop_od', 'iop_os',
                'ext_lids_od', 'ext_lids_os', 'ext_conjunctiva_od', 'ext_conjunctiva_os', 'ext_cornea_od', 'ext_cornea_os', 'ext_ac_od', 'ext_ac_os', 'ext_pupil_od', 'ext_pupil_os', 'ext_lens_od', 'ext_lens_os',
                'fundus_od', 'fundus_os',
                'assessment', 'add_od', 'add_os',
                'rx_od_sphere', 'rx_od_cylinder', 'rx_od_axis', 'rx_os_sphere', 'rx_os_cylinder', 'rx_os_axis',
                'rx_drugs',
            ]);
        });
    }
};
