<?php

namespace Database\Factories;

use App\Models\Patient;
use App\Models\PatientClinicalProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PatientClinicalProfile>
 */
class PatientClinicalProfileFactory extends Factory
{
    protected $model = PatientClinicalProfile::class;

    public function definition(): array
    {
        return [
            'patient_id' => Patient::factory(),
            'medical_history' => null,
            'allergies' => null,
            'created_by' => User::factory(),
            'updated_by' => null,
        ];
    }

    /** A profile that triggers the patient-page allergy banner. */
    public function withAllergies(string $allergies = 'Penicillin'): static
    {
        return $this->state(fn (array $attributes) => ['allergies' => $allergies]);
    }
}
