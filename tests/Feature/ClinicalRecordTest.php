<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\ClinicalVisit;
use App\Models\MessageTask;
use App\Models\PatientClinicalProfile;
use App\Models\Staff;
use App\Models\User;
use App\Support\ClinicTime;
use App\Support\Roles;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesPatients;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

/**
 * Clinical writes: the medical profile, dated visits, the same-day lock, the
 * audit trail, and the guarantee that clinical data never leaves the clinical
 * surface through an export or a message.
 */
class ClinicalRecordTest extends TestCase
{
    use CreatesPatients;
    use CreatesUsers;
    use RefreshDatabase;

    private function owner(): User
    {
        return $this->createUser(['role' => Roles::OWNER]);
    }

    /**
     * @return array{staff: Staff, user: User}
     */
    private function doctor(): array
    {
        $staff = Staff::factory()->doctor(false)->create([
            'full_name' => 'Dr. Test Doctor',
        ]);
        $user = $this->createUser([
            'name' => $staff->full_name,
            'role' => Roles::STAFF,
            'staff_id' => $staff->id,
        ]);

        return ['staff' => $staff, 'user' => $user];
    }

    private function today(): string
    {
        return ClinicTime::clinicDateKey(ClinicTime::nowUtc(), Settings::timezone());
    }

    public function test_a_doctor_creates_the_medical_profile_and_it_is_audited(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient();

        $this->actingAs($doctor['user'])
            ->post("/patients/{$patient->id}/clinical/profile", [
                'medicalHistory' => 'Asthma since childhood',
                'allergies' => 'Penicillin',
            ])
            ->assertRedirect("/patients/{$patient->id}/clinical");

        $profile = PatientClinicalProfile::sole();
        $this->assertSame('Asthma since childhood', $profile->medical_history);
        $this->assertSame('Penicillin', $profile->allergies);
        $this->assertSame($doctor['user']->id, $profile->created_by);

        $log = AuditLog::where('action', 'CLINICAL_PROFILE_CREATED')->sole();
        $this->assertSame('PatientClinicalProfile', $log->entity);
        $this->assertSame($profile->id, $log->entity_id);
        $this->assertSame($doctor['user']->id, $log->user_id);
        $this->assertSame('Penicillin', $log->new_json['allergies']);
    }

    public function test_updating_the_profile_audits_only_the_changed_fields(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient();
        PatientClinicalProfile::factory()->create([
            'patient_id' => $patient->id,
            'medical_history' => 'Asthma',
            'allergies' => 'Penicillin',
        ]);

        $this->actingAs($doctor['user'])
            ->post("/patients/{$patient->id}/clinical/profile", [
                'medicalHistory' => 'Asthma, eczema',
                'allergies' => 'Penicillin',
            ])
            ->assertRedirect();

        $log = AuditLog::where('action', 'CLINICAL_PROFILE_UPDATED')->sole();
        $this->assertSame(['medicalHistory' => 'Asthma'], $log->old_json);
        $this->assertSame(['medicalHistory' => 'Asthma, eczema'], $log->new_json);
    }

    public function test_a_doctor_records_a_dated_visit_with_both_eyes(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient();

        $this->actingAs($doctor['user'])
            ->post("/patients/{$patient->id}/clinical/visits", [
                'visitDate' => $this->today(),
                'chiefComplaint' => 'Blurred distance vision',
                'notes' => 'Refraction updated',
                'rightEyeVisualAcuity' => '6/12',
                'rightEyeSphere' => '-1.25',
                'rightEyeCylinder' => '-0.50',
                'rightEyeAxis' => '180',
                'rightEyeIntraocularPressure' => '16',
                'rightEyeFindings' => 'Clear cornea',
                'leftEyeVisualAcuity' => '6/9',
                'leftEyeSphere' => '-0.75',
                'leftEyeCylinder' => '-0.25',
                'leftEyeAxis' => '175',
                'leftEyeIntraocularPressure' => '15',
                'leftEyeFindings' => 'Mild dry eye',
            ])
            ->assertRedirect("/patients/{$patient->id}/clinical");

        $visit = ClinicalVisit::sole();
        $this->assertSame($patient->id, $visit->patient_id);
        $this->assertSame($doctor['user']->id, $visit->author_id);
        $this->assertSame($this->today(), $visit->visit_date->format('Y-m-d'));
        $this->assertSame('Blurred distance vision', $visit->chief_complaint);
        $this->assertSame('6/12', $visit->right_eye_visual_acuity);
        $this->assertSame('-1.25', $visit->right_eye_sphere);
        $this->assertSame('16', $visit->right_eye_intraocular_pressure);
        $this->assertSame('Clear cornea', $visit->right_eye_findings);
        $this->assertSame('6/9', $visit->left_eye_visual_acuity);
        $this->assertSame('Mild dry eye', $visit->left_eye_findings);

        $log = AuditLog::where('action', 'CLINICAL_VISIT_CREATED')->sole();
        $this->assertSame($visit->id, $log->entity_id);
        $this->assertSame('6/12', $log->new_json['rightEyeVisualAcuity']);
    }

    public function test_the_author_can_edit_their_note_on_the_same_day(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient();

        $this->actingAs($doctor['user'])->post("/patients/{$patient->id}/clinical/visits", [
            'visitDate' => $this->today(),
            'notes' => 'First version',
        ])->assertRedirect();

        $visit = ClinicalVisit::sole();

        $this->actingAs($doctor['user'])->post("/patients/{$patient->id}/clinical/visits/{$visit->id}", [
            'visitDate' => $this->today(),
            'notes' => 'Corrected version',
            'rightEyeVisualAcuity' => '6/6',
        ])->assertRedirect();

        $visit->refresh();
        $this->assertSame('Corrected version', $visit->notes);
        $this->assertSame('6/6', $visit->right_eye_visual_acuity);

        $log = AuditLog::where('action', 'CLINICAL_VISIT_UPDATED')->sole();
        $this->assertSame('First version', $log->old_json['notes']);
        $this->assertSame('Corrected version', $log->new_json['notes']);
    }

    public function test_a_note_is_locked_once_its_clinic_day_has_passed(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient();
        $visit = ClinicalVisit::factory()->create([
            'patient_id' => $patient->id,
            'author_id' => $doctor['user']->id,
            'notes' => 'Original note',
        ]);

        // Backdate the creation instant so the clinic day is over.
        $visit->forceFill(['created_at' => now()->subDays(2)])->save();

        $this->actingAs($doctor['user'])->post("/patients/{$patient->id}/clinical/visits/{$visit->id}", [
            'visitDate' => $this->today(),
            'notes' => 'Rewritten later',
        ])->assertForbidden();

        $this->assertSame('Original note', $visit->fresh()->notes);
        $this->assertSame(0, AuditLog::where('action', 'CLINICAL_VISIT_UPDATED')->count());
    }

    public function test_another_author_cannot_edit_the_note_even_on_the_same_day(): void
    {
        $doctor = $this->doctor();
        $other = $this->doctor();
        $patient = $this->createPatient();
        $visit = ClinicalVisit::factory()->create([
            'patient_id' => $patient->id,
            'author_id' => $other['user']->id,
            'notes' => 'Another doctor wrote this',
        ]);

        $this->actingAs($doctor['user'])->post("/patients/{$patient->id}/clinical/visits/{$visit->id}", [
            'visitDate' => $this->today(),
            'notes' => 'Owner rewrite',
        ])->assertForbidden();

        $this->assertSame('Another doctor wrote this', $visit->fresh()->notes);
    }

    public function test_a_visit_cannot_be_dated_in_the_future(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient();

        $this->actingAs($doctor['user'])
            ->post("/patients/{$patient->id}/clinical/visits", [
                'visitDate' => ClinicTime::dateKeyAdd($this->today(), 1),
                'notes' => 'Tomorrow',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('visitDate');

        $this->assertSame(0, ClinicalVisit::count());
    }

    public function test_the_owner_can_view_but_cannot_fill_clinical_data(): void
    {
        $owner = $this->owner();
        $patient = $this->createPatient();

        $this->actingAs($owner)->get("/patients/{$patient->id}/clinical")->assertOk();

        $this->actingAs($owner)
            ->post("/patients/{$patient->id}/clinical/profile", ['medicalHistory' => 'X', 'allergies' => 'Y'])
            ->assertForbidden();
        $this->assertSame(0, PatientClinicalProfile::count());

        $this->actingAs($owner)
            ->post("/patients/{$patient->id}/clinical/visits", ['visitDate' => $this->today(), 'notes' => 'X'])
            ->assertForbidden();
        $this->assertSame(0, ClinicalVisit::count());
    }

    public function test_the_clinical_record_renders_the_allergy_banner_and_visit_history(): void
    {
        $owner = $this->owner();
        $patient = $this->createPatient();
        PatientClinicalProfile::factory()->withAllergies('Penicillin')->create([
            'patient_id' => $patient->id,
            'medical_history' => 'Asthma',
        ]);
        ClinicalVisit::factory()->create([
            'patient_id' => $patient->id,
            'author_id' => $owner->id,
            'notes' => 'Rendered visit note',
            'left_eye_findings' => 'Rendered left eye finding',
        ]);

        $this->actingAs($owner)
            ->get("/patients/{$patient->id}/clinical")
            ->assertOk()
            ->assertSee(__('clinical.allergyBannerTitle'))
            ->assertSee('Penicillin')
            ->assertSee('Asthma')
            ->assertSee('Rendered visit note')
            ->assertSee('Rendered left eye finding');
    }

    public function test_clinical_data_never_appears_in_the_patient_export(): void
    {
        $owner = $this->owner();
        $patient = $this->createPatient(['full_name' => 'Export Boundary Patient'], $owner);
        PatientClinicalProfile::factory()->create([
            'patient_id' => $patient->id,
            'medical_history' => 'Export secret history',
            'allergies' => 'Export secret allergy',
        ]);
        ClinicalVisit::factory()->create([
            'patient_id' => $patient->id,
            'author_id' => $owner->id,
            'chief_complaint' => 'Export secret complaint',
            'notes' => 'Export secret visit note',
            'right_eye_findings' => 'Export secret eye finding',
        ]);

        $body = $this->actingAs($owner)
            ->get('/patients/export?format=csv')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Export Boundary Patient', $body);
        $this->assertStringNotContainsString('Export secret history', $body);
        $this->assertStringNotContainsString('Export secret allergy', $body);
        $this->assertStringNotContainsString('Export secret complaint', $body);
        $this->assertStringNotContainsString('Export secret visit note', $body);
        $this->assertStringNotContainsString('Export secret eye finding', $body);
    }

    public function test_clinical_data_never_appears_on_the_public_website(): void
    {
        $patient = $this->createPatient(['full_name' => 'Public Boundary Patient']);
        PatientClinicalProfile::factory()->create([
            'patient_id' => $patient->id,
            'medical_history' => 'Public secret history',
            'allergies' => 'Public secret allergy',
        ]);

        $this->get('/')
            ->assertOk()
            ->assertDontSee('Public secret history')
            ->assertDontSee('Public secret allergy')
            ->assertDontSee('Public Boundary Patient');
    }

    public function test_a_campaign_cannot_reference_a_clinical_variable(): void
    {
        $owner = $this->owner();
        $patient = $this->createPatient(['full_name' => 'Campaign Boundary Patient']);
        $patient->forceFill(['system_id' => 'CB0001'])->save();
        PatientClinicalProfile::factory()->create([
            'patient_id' => $patient->id,
            'allergies' => 'Campaign secret allergy',
        ]);

        $this->actingAs($owner)
            ->post('/messages/campaigns', [
                'title' => 'Unsafe campaign',
                'body' => 'Allergy reminder: {allergies}',
                'languageMode' => 'PATIENT',
                'deliveryMode' => 'INDIVIDUAL',
                'handPickedIds' => 'CB0001',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('body');

        $this->assertSame(0, Campaign::count());
        $this->assertSame(0, MessageTask::count());
    }
}
