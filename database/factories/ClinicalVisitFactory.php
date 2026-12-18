<?php

namespace Database\Factories;

use App\Models\ClinicalVisit;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClinicalVisit>
 */
class ClinicalVisitFactory extends Factory
{
    protected $model = ClinicalVisit::class;

    public function definition(): array
    {
        return [
            'patient_id' => Patient::factory(),
            'author_id' => User::factory(),
            'visit_date' => now()->format('Y-m-d'),
            'chief_complaint' => fake()->optional()->sentence(),
            'notes' => fake()->optional()->paragraph(),
            'va_unaided_od' => null,
            'va_unaided_os' => null,
            'ar_od_sphere' => null,
            'ar_od_cylinder' => null,
            'ar_od_axis' => null,
            'ar_os_sphere' => null,
            'ar_os_cylinder' => null,
            'ar_os_axis' => null,
            'lensometer_od_sphere' => null,
            'lensometer_od_cylinder' => null,
            'lensometer_od_axis' => null,
            'lensometer_os_sphere' => null,
            'lensometer_os_cylinder' => null,
            'lensometer_os_axis' => null,
            'aided_va_od' => null,
            'aided_va_os' => null,
            'pd_mm' => null,
            'pd_near_mm' => null,
            'add_od' => null,
            'add_os' => null,
            'iop_od' => null,
            'iop_os' => null,
            'ext_lids_od' => null,
            'ext_lids_os' => null,
            'ext_conjunctiva_od' => null,
            'ext_conjunctiva_os' => null,
            'ext_cornea_od' => null,
            'ext_cornea_os' => null,
            'ext_ac_od' => null,
            'ext_ac_os' => null,
            'ext_pupil_od' => null,
            'ext_pupil_os' => null,
            'ext_lens_od' => null,
            'ext_lens_os' => null,
            'fundus_od' => null,
            'fundus_os' => null,
            'assessment' => null,
            'right_eye_visual_acuity' => null,
            'right_eye_sphere' => null,
            'right_eye_cylinder' => null,
            'right_eye_axis' => null,
            'right_eye_intraocular_pressure' => null,
            'right_eye_findings' => null,
            'right_eye_drugs' => null,
            'left_eye_visual_acuity' => null,
            'left_eye_sphere' => null,
            'left_eye_cylinder' => null,
            'left_eye_axis' => null,
            'left_eye_intraocular_pressure' => null,
            'left_eye_findings' => null,
            'left_eye_drugs' => null,
        ];
    }
}
