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
