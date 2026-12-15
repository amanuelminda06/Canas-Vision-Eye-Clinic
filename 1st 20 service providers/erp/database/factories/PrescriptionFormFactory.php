<?php

namespace Database\Factories;

use App\Models\Patient;
use App\Models\PrescriptionForm;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PrescriptionForm>
 */
class PrescriptionFormFactory extends Factory
{
    protected $model = PrescriptionForm::class;

    public function definition(): array
    {
        return [
            'patient_id' => Patient::factory(),
            'visit_id' => null,
            'form_type' => fake()->randomElement(PrescriptionForm::types()),
            'form_data' => [],
            'pdf_key' => 'prescription-form-'.Str::uuid().'.pdf',
            'prescriber_user_id' => User::factory(),
            'prescriber_name' => fake()->name(),
            'prescriber_qualification' => fake()->randomElement(['Ophthalmologist', 'Optometrist']),
            'prescriber_registration' => fake()->optional()->numerify('REG####'),
        ];
    }
}
