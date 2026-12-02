<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\PatientClinicalProfile;
use App\Models\Staff;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesPatients;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

/**
 * Access control for the clinical surface: OWNER + doctor STAFF only.
 * RECEPTION is denied every clinical route but still sees the allergy banner
 * on the ordinary patient page.
 */
class ClinicalAccessTest extends TestCase
{
    use CreatesPatients;
    use CreatesUsers;
    use RefreshDatabase;

    private function doctor(): User
    {
        $staff = Staff::factory()->doctor(published: false)->create();

        return $this->createUser(['role' => Roles::STAFF, 'staff_id' => $staff->id]);
    }

    public function test_anonymous_visitors_are_sent_to_the_secret_login(): void
    {
        $patient = $this->createPatient();

        $this->get('/clinical')->assertRedirect(login_path());
        $this->get("/patients/{$patient->id}/clinical")->assertRedirect(login_path());
        $this->post("/patients/{$patient->id}/clinical/profile")->assertRedirect(login_path());
    }

    public function test_the_owner_can_open_the_clinical_surface(): void
    {
        $patient = $this->createPatient();

        $this->actingAs($this->createUser(['role' => Roles::OWNER]))
            ->get('/clinical')
            ->assertOk()
            ->assertSee(__('clinical.title'));

        $this->actingAs($this->createUser(['role' => Roles::OWNER]))
            ->get("/patients/{$patient->id}/clinical")
            ->assertOk()
            ->assertSee(__('clinical.recordTitle'));
    }

    public function test_a_doctor_staff_account_can_open_the_clinical_surface(): void
    {
        $patient = $this->createPatient();

        $this->actingAs($this->doctor())
            ->get('/clinical')
            ->assertOk();

        $this->actingAs($this->doctor())
            ->get("/patients/{$patient->id}/clinical")
            ->assertOk();
    }

    public function test_plain_staff_is_blocked_softly_on_read_and_hard_on_write(): void
    {
        $patient = $this->createPatient();
        $staff = $this->createUser(['role' => Roles::STAFF]);

        $this->actingAs($staff)->get('/clinical')->assertRedirect('/403');
        $this->actingAs($staff)->get("/patients/{$patient->id}/clinical")->assertRedirect('/403');
        $this->actingAs($staff)
            ->post("/patients/{$patient->id}/clinical/profile", ['allergies' => 'Penicillin'])
            ->assertForbidden();
    }

    public function test_reception_is_blocked_from_the_clinical_surface(): void
    {
        $patient = $this->createPatient();
        $reception = $this->createUser(['role' => Roles::RECEPTION]);

        $this->actingAs($reception)->get('/clinical')->assertRedirect('/403');
        $this->actingAs($reception)->get("/patients/{$patient->id}/clinical")->assertRedirect('/403');
        $this->actingAs($reception)
            ->post("/patients/{$patient->id}/clinical/visits", ['visitDate' => '2026-12-02'])
            ->assertForbidden();
    }

    public function test_forced_password_change_runs_before_the_clinical_gate(): void
    {
        $staff = Staff::factory()->doctor(published: false)->create();
        $user = $this->createUser([
            'role' => Roles::STAFF,
            'staff_id' => $staff->id,
            'must_change_password' => true,
        ]);

        $this->actingAs($user)
            ->get('/clinical')
            ->assertRedirect('/change-password');
    }

    public function test_reception_sees_the_allergy_banner_but_not_the_clinical_record(): void
    {
        $patient = $this->createPatient(['full_name' => 'Allergy Patient']);
        PatientClinicalProfile::factory()->create([
            'patient_id' => $patient->id,
            'medical_history' => 'History secret value',
            'allergies' => 'Penicillin',
        ]);

        $reception = $this->createUser(['role' => Roles::RECEPTION]);

        $this->actingAs($reception)
            ->get("/patients/{$patient->id}")
            ->assertOk()
            ->assertSee(__('clinical.allergyBannerTitle'))
            ->assertSee('Penicillin')
            ->assertDontSee('History secret value')
            ->assertDontSee(__('clinical.openRecord'));
    }

    public function test_the_owner_sees_the_allergy_banner_and_the_clinical_link(): void
    {
        $patient = $this->createPatient();
        PatientClinicalProfile::factory()->withAllergies('Latex')->create([
            'patient_id' => $patient->id,
            'medical_history' => 'History secret value',
        ]);

        $this->actingAs($this->createUser(['role' => Roles::OWNER]))
            ->get("/patients/{$patient->id}")
            ->assertOk()
            ->assertSee('Latex')
            ->assertSee(__('clinical.openRecord'))
            ->assertDontSee('History secret value');
    }

    public function test_a_patient_without_allergies_has_no_banner_and_no_banner_audit(): void
    {
        $patient = $this->createPatient();

        $this->actingAs($this->createUser(['role' => Roles::RECEPTION]))
            ->get("/patients/{$patient->id}")
            ->assertOk()
            ->assertDontSee(__('clinical.allergyBannerTitle'));

        $this->assertSame(
            0,
            AuditLog::where('action', 'CLINICAL_ALLERGY_BANNER_VIEW')->count(),
        );
    }

    public function test_viewing_the_allergy_banner_is_audited(): void
    {
        $patient = $this->createPatient();
        PatientClinicalProfile::factory()->withAllergies('Penicillin')->create([
            'patient_id' => $patient->id,
        ]);

        $reception = $this->createUser(['role' => Roles::RECEPTION]);

        $this->actingAs($reception)->get("/patients/{$patient->id}")->assertOk();

        $log = AuditLog::where('action', 'CLINICAL_ALLERGY_BANNER_VIEW')->sole();
        $this->assertSame($patient->id, $log->entity_id);
        $this->assertSame($reception->id, $log->user_id);
    }

    public function test_opening_the_clinical_list_is_audited_every_time(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);

        // Clinical view actions are distinct from the generic VIEW, so the
        // minute dedupe never swallows the second open.
        $this->actingAs($owner)->get('/clinical')->assertOk();
        $this->actingAs($owner)->get('/clinical')->assertOk();

        $this->assertSame(
            2,
            AuditLog::where('action', 'CLINICAL_PATIENT_LIST_VIEW')->count(),
        );
    }

    public function test_opening_a_clinical_record_is_audited(): void
    {
        $patient = $this->createPatient();
        $owner = $this->createUser(['role' => Roles::OWNER]);

        $this->actingAs($owner)->get("/patients/{$patient->id}/clinical")->assertOk();

        $log = AuditLog::where('action', 'CLINICAL_RECORD_VIEW')->sole();
        $this->assertSame($patient->id, $log->entity_id);
        $this->assertSame($owner->id, $log->user_id);
    }
}
