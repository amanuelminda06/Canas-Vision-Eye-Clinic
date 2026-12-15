<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\ClinicalVisit;
use App\Models\MessageTask;
use App\Models\PatientClinicalProfile;
use App\Models\PrescriptionForm;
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
 * Clinical writes: the patient profile (Hx HPN / Hx DM), the current visit
 * form, the same-day lock, the audit trail, and the guarantee that clinical
 * data never leaves the clinical surface through an export, message or the
 * public website.
 *
 * The visit form no longer carries sick leave, Rx drugs, Rx sphere/cylinder/
 * axis or Hx HPN/DM; those fields are asserted absent here. The three patient
 * forms are covered by PrescriptionFormsTest.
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
    private function doctor(array $overrides = []): array
    {
        $staff = Staff::factory()->doctor(false)->create($overrides);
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

    private function assertAppearsInOrder(string $html, array $needles): void
    {
        $last = -1;

        foreach ($needles as $needle) {
            $at = strpos($html, $needle);
            $this->assertNotFalse($at, "Expected to find {$needle}.");
            $this->assertGreaterThan($last, $at, "{$needle} is out of order.");
            $last = $at;
        }
    }

    public function test_a_doctor_records_hpn_and_dm_on_the_patient_profile_and_it_is_audited(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient();

        $this->actingAs($doctor['user'])
            ->post("/patients/{$patient->id}/clinical/profile", [
                'medicalHistory' => 'Asthma since childhood',
                'allergies' => 'Penicillin',
                'hpnYes' => 'yes',
                'hpnDetails' => 'On amlodipine since 2015',
                'dmYes' => 'no',
                'dmDetails' => 'Discarded because the answer is no',
            ])
            ->assertRedirect("/patients/{$patient->id}/clinical");

        $profile = PatientClinicalProfile::sole();
        $this->assertSame('Asthma since childhood', $profile->medical_history);
        $this->assertSame('Penicillin', $profile->allergies);
        $this->assertTrue($profile->hpn_yes);
        $this->assertSame('On amlodipine since 2015', $profile->hpn_details);
        $this->assertFalse($profile->dm_yes);
        $this->assertNull($profile->dm_details);
        $this->assertSame($doctor['user']->id, $profile->created_by);

        $log = AuditLog::where('action', 'CLINICAL_PROFILE_CREATED')->sole();
        $this->assertSame('PatientClinicalProfile', $log->entity);
        $this->assertSame($profile->id, $log->entity_id);
        $this->assertSame($doctor['user']->id, $log->user_id);
        $this->assertTrue($log->new_json['hpnYes']);
        $this->assertSame('On amlodipine since 2015', $log->new_json['hpnDetails']);
        $this->assertFalse($log->new_json['dmYes']);
    }

    public function test_the_owner_cannot_access_or_enter_clinical_data(): void
    {
        $owner = $this->owner();
        $patient = $this->createPatient();

        $this->actingAs($owner)
            ->get("/patients/{$patient->id}/clinical")
            ->assertRedirect('/403');

        $this->actingAs($owner)
            ->post("/patients/{$patient->id}/clinical/profile", [
                'hpnYes' => 'yes',
                'dmYes' => 'no',
            ])
            ->assertForbidden();

        $this->assertSame(0, PatientClinicalProfile::count());
    }

    public function test_a_doctor_can_update_the_profile_even_after_the_visit_day(): void
    {
        $owner = $this->owner();
        $doctor = $this->doctor();
        $patient = $this->createPatient();

        PatientClinicalProfile::factory()->create([
            'patient_id' => $patient->id,
            'medical_history' => 'Asthma',
            'hpn_yes' => true,
            'hpn_details' => 'Amlodipine 5mg',
        ]);

        // A note written two days ago is locked; the profile is not.
        $visit = ClinicalVisit::factory()->create([
            'patient_id' => $patient->id,
            'author_id' => $doctor['user']->id,
            'notes' => 'Original note',
        ]);
        $visit->forceFill(['created_at' => now()->subDays(2)])->save();

        $this->actingAs($doctor['user'])
            ->post("/patients/{$patient->id}/clinical/profile", [
                'medicalHistory' => 'Asthma, eczema',
                'hpnYes' => 'yes',
                'hpnDetails' => 'Amlodipine 10mg',
                'dmYes' => 'yes',
                'dmDetails' => 'Type 2, diet controlled',
            ])
            ->assertRedirect("/patients/{$patient->id}/clinical");

        $profile = PatientClinicalProfile::sole();
        $this->assertSame('Asthma, eczema', $profile->medical_history);
        $this->assertSame('Amlodipine 10mg', $profile->hpn_details);
        $this->assertTrue($profile->dm_yes);
        $this->assertSame('Type 2, diet controlled', $profile->dm_details);
        $this->assertSame($doctor['user']->id, $profile->updated_by);

        $log = AuditLog::where('action', 'CLINICAL_PROFILE_UPDATED')->sole();
        $this->assertSame('Asthma', $log->old_json['medicalHistory']);
        $this->assertSame('Asthma, eczema', $log->new_json['medicalHistory']);
        $this->assertSame('Amlodipine 5mg', $log->old_json['hpnDetails']);
        $this->assertSame('Amlodipine 10mg', $log->new_json['hpnDetails']);

        // The same doctor still cannot rewrite the past visit note.
        $this->actingAs($doctor['user'])
            ->post("/patients/{$patient->id}/clinical/visits/{$visit->id}", [
                'visitDate' => $this->today(),
                'notes' => 'Rewritten later',
            ])
            ->assertForbidden();
    }

    public function test_a_doctor_records_the_current_visit_fields(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient();

        $this->actingAs($doctor['user'])
            ->post("/patients/{$patient->id}/clinical/visits", [
                'visitDate' => $this->today(),
                'chiefComplaint' => 'Blurred distance vision',
                'notes' => 'Review in one year',
                'vaUnaidedOd' => '6/12',
                'vaUnaidedOs' => '6/9',
                'lensometerOdSphere' => '-1.25',
                'lensometerOdCylinder' => '-0.50',
                'lensometerOdAxis' => '180',
                'arOdSphere' => '-1.00',
                'arOdCylinder' => '-0.25',
                'arOdAxis' => '175',
                'aidedVaOd' => '6/6',
                'aidedVaOs' => '6/5',
                'pdMm' => '62',
                'pdNearMm' => '60',
                'addOd' => '+1.50',
                'addOs' => '+1.25',
                'iopOd' => '16',
                'iopOs' => '15',
                'fundusOd' => 'Healthy',
                'fundusOs' => 'Healthy',
                'extLidsOd' => 'Clear',
                'extLidsOs' => 'Clear',
                'extConjunctivaOd' => 'White',
                'extConjunctivaOs' => 'White',
                'extCorneaOd' => 'Clear',
                'extCorneaOs' => 'Clear',
                'extAcOd' => 'Deep',
                'extAcOs' => 'Deep',
                'extPupilOd' => 'Round',
                'extPupilOs' => 'Round',
                'extLensOd' => 'Clear',
                'extLensOs' => 'Clear',
                'assessment' => 'Myopia',
            ])
            ->assertRedirect("/patients/{$patient->id}/clinical");

        $visit = ClinicalVisit::sole();
        $this->assertSame($patient->id, $visit->patient_id);
        $this->assertSame($doctor['user']->id, $visit->author_id);
        $this->assertSame($this->today(), $visit->visit_date->format('Y-m-d'));
        $this->assertSame('6/12', $visit->va_unaided_od);
        $this->assertSame('-1.25', $visit->lensometer_od_sphere);
        $this->assertSame('-1.00', $visit->ar_od_sphere);
        $this->assertSame('6/6', $visit->aided_va_od);
        $this->assertSame('62', $visit->pd_mm);
        $this->assertSame('60', $visit->pd_near_mm);
        $this->assertSame('+1.50', $visit->add_od);
        $this->assertSame('16', $visit->iop_od);
        $this->assertSame('Healthy', $visit->fundus_od);
        $this->assertSame('Clear', $visit->ext_lids_od);
        $this->assertSame('White', $visit->ext_conjunctiva_os);
        $this->assertSame('Myopia', $visit->assessment);
        $this->assertSame('Review in one year', $visit->notes);

        $log = AuditLog::where('action', 'CLINICAL_VISIT_CREATED')->sole();
        $this->assertSame($visit->id, $log->entity_id);
        $this->assertSame('6/12', $log->new_json['vaUnaidedOd']);
        $this->assertSame('62', $log->new_json['pdMm']);
        $this->assertSame('60', $log->new_json['pdNearMm']);
        $this->assertArrayNotHasKey('hpnYes', $log->new_json);
        $this->assertArrayNotHasKey('treatments', $log->new_json);
    }

    public function test_removed_visit_fields_are_never_written_even_when_submitted(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient();

        $this->actingAs($doctor['user'])
            ->post("/patients/{$patient->id}/clinical/visits", [
                'visitDate' => $this->today(),
                'notes' => 'Current note',
                // Stale fields from the old visit form.
                'hpnYes' => 'yes',
                'hpnDetails' => 'Old HPN',
                'dmYes' => 'yes',
                'dmDetails' => 'Old DM',
                'sickLeaveFrom' => '2026-12-01',
                'sickLeaveTo' => '2026-12-03',
                'sickLeaveReason' => 'Old reason',
                'rxDrugs' => 'Old drug',
                'treatments' => [['drugName' => 'Timolol', 'dose' => '1 drop']],
                'rxOdSphere' => '-1.00',
                'rxOdCylinder' => '-0.50',
                'rxOdAxis' => '180',
                'rxOsSphere' => '-1.25',
                'rxOsCylinder' => '-0.75',
                'rxOsAxis' => '170',
            ])
            ->assertRedirect("/patients/{$patient->id}/clinical");

        $visit = ClinicalVisit::sole();
        $this->assertSame('Current note', $visit->notes);

        foreach ([
            'hpn_yes', 'hpn_details', 'dm_yes', 'dm_details',
            'sick_leave_from', 'sick_leave_to', 'sick_leave_reason',
            'rx_drugs', 'treatments',
            'rx_od_sphere', 'rx_od_cylinder', 'rx_od_axis',
            'rx_os_sphere', 'rx_os_cylinder', 'rx_os_axis',
        ] as $column) {
            $this->assertNull($visit->getRawOriginal($column), $column);
        }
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
            'vaUnaidedOd' => '6/6',
        ])->assertRedirect();

        $visit->refresh();
        $this->assertSame('Corrected version', $visit->notes);
        $this->assertSame('6/6', $visit->va_unaided_od);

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
        $author = $this->doctor(['phone' => '+251911000001']);
        $other = $this->doctor(['phone' => '+251911000002']);
        $patient = $this->createPatient();
        $visit = ClinicalVisit::factory()->create([
            'patient_id' => $patient->id,
            'author_id' => $author['user']->id,
            'notes' => 'Another doctor wrote this',
        ]);

        $this->actingAs($other['user'])->post("/patients/{$patient->id}/clinical/visits/{$visit->id}", [
            'visitDate' => $this->today(),
            'notes' => 'Doctor rewrite',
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

    public function test_reception_and_plain_staff_cannot_reach_the_clinical_record(): void
    {
        $patient = $this->createPatient();

        $reception = $this->createUser(['role' => Roles::RECEPTION]);
        $this->actingAs($reception)
            ->get("/patients/{$patient->id}/clinical")
            ->assertRedirect('/403');
        $this->actingAs($reception)
            ->post("/patients/{$patient->id}/clinical/profile", [])
            ->assertForbidden();

        $plainStaff = $this->createUser(['role' => Roles::STAFF]);
        $this->actingAs($plainStaff)
            ->get("/patients/{$patient->id}/clinical")
            ->assertRedirect('/403');
        $this->actingAs($plainStaff)
            ->post("/patients/{$patient->id}/clinical/visits", ['visitDate' => $this->today()])
            ->assertForbidden();
    }

    public function test_the_visit_form_renders_the_required_sections_in_order(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient();

        $html = (string) $this->actingAs($doctor['user'])
            ->get("/patients/{$patient->id}/clinical")
            ->assertOk()
            ->getContent();

        $start = strpos($html, 'id="visit-form"');
        $end = strpos($html, __('clinical.visitsTitle'));
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);
        $visitForm = substr($html, $start, $end - $start);

        // 1. Clinical notes, then 2. Refraction.
        $this->assertAppearsInOrder($visitForm, [
            __('clinical.clinicalNotes'),
            'name="chiefComplaint"',
            // External / anterior rows, OD first then OS.
            '>Lids<', 'name="extLidsOd"', 'name="extLidsOs"',
            '>Conjunctiva<', 'name="extConjunctivaOd"', 'name="extConjunctivaOs"',
            '>Cornea<', 'name="extCorneaOd"', 'name="extCorneaOs"',
            '>AC (anterior chamber)<', 'name="extAcOd"', 'name="extAcOs"',
            '>Pupil<', 'name="extPupilOd"', 'name="extPupilOs"',
            '>Lens<', 'name="extLensOd"', 'name="extLensOs"',
            __('clinical.refraction'),
            // VA unaided, Lensometer, AR, aided VA, PD, add, IOP, fundus.
            'name="vaUnaidedOd"', 'name="vaUnaidedOs"',
            'name="lensometerOdSphere"', 'name="lensometerOdAxis"',
            'name="arOdSphere"', 'name="arOdAxis"',
            'name="aidedVaOd"', 'name="aidedVaOs"',
            'name="pdMm"', 'name="pdNearMm"',
            'name="addOd"', 'name="addOs"',
            'name="iopOd"', 'name="iopOs"',
            'name="fundusOd"', 'name="fundusOs"',
            // Ass, then Visit notes.
            'name="assessment"',
            'name="notes"',
        ]);

        // Both sections start collapsed when the form has no errors.
        $this->assertStringNotContainsString('p-4" open', $visitForm);
        $this->assertStringNotContainsString('p-3" open', $visitForm);
    }

    public function test_the_visit_form_omits_every_removed_field(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient();

        $html = (string) $this->actingAs($doctor['user'])
            ->get("/patients/{$patient->id}/clinical")
            ->assertOk()
            ->getContent();

        $start = strpos($html, 'id="visit-form"');
        $end = strpos($html, __('clinical.visitsTitle'));
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);
        $visitForm = substr($html, $start, $end - $start);

        foreach ([
            // Hx HPN/DM now lives on the profile form, above this section.
            'name="hpnYes"', 'name="hpnDetails"', 'name="dmYes"', 'name="dmDetails"',
            // Sick leave is its own form.
            'name="sickLeaveFrom"', 'name="sickLeaveTo"', 'name="sickLeaveReason"',
            // Rx Drugs treatment lines are on the prescription paper.
            'name="rxDrugs"', 'name="treatments[0][drugName]"',
            // Rx sphere/cylinder/axis were replaced by AR/lensometer fields.
            'name="rxOdSphere"', 'name="rxOdCylinder"', 'name="rxOdAxis"',
            'name="rxOsSphere"', 'name="rxOsCylinder"', 'name="rxOsAxis"',
        ] as $removed) {
            $this->assertStringNotContainsString($removed, $visitForm, $removed);
        }

        // They still live on the profile form above.
        $this->assertStringContainsString('name="hpnYes"', $html);
        $this->assertStringContainsString('name="dmYes"', $html);
    }

    public function test_the_three_form_buttons_are_plain_links_on_the_visit_panel(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient();

        $html = (string) $this->actingAs($doctor['user'])
            ->get("/patients/{$patient->id}/clinical")
            ->assertOk()
            ->getContent();

        foreach (PrescriptionForm::types() as $type) {
            $this->assertStringContainsString("/patients/{$patient->id}/forms/{$type}", $html);
        }

        $this->assertStringContainsString('target="_blank"', $html);
        $this->assertStringContainsString(__('prescription.openFormHint'), $html);
    }

    public function test_non_doctors_do_not_get_the_form_buttons(): void
    {
        $owner = $this->owner();
        $patient = $this->createPatient();

        $this->actingAs($owner)
            ->get("/patients/{$patient->id}/clinical")
            ->assertRedirect('/403');
    }

    public function test_the_clinical_record_renders_the_allergy_banner_and_visit_history(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient();
        PatientClinicalProfile::factory()->withAllergies('Penicillin')->create([
            'patient_id' => $patient->id,
            'medical_history' => 'Asthma',
            'hpn_yes' => true,
            'hpn_details' => 'On amlodipine',
        ]);
        ClinicalVisit::factory()->create([
            'patient_id' => $patient->id,
            'author_id' => $doctor['user']->id,
            'notes' => 'Rendered visit note',
            'assessment' => 'Rendered assessment finding',
        ]);

        $this->actingAs($doctor['user'])
            ->get("/patients/{$patient->id}/clinical")
            ->assertOk()
            ->assertSee(__('clinical.allergyBannerTitle'))
            ->assertSee('Penicillin')
            ->assertSee('Asthma')
            ->assertSee('On amlodipine')
            ->assertSee('Rendered visit note')
            ->assertSee('Rendered assessment finding');
    }

    public function test_clinical_data_never_appears_in_the_patient_export(): void
    {
        $owner = $this->owner();
        $patient = $this->createPatient(['full_name' => 'Export Boundary Patient'], $owner);
        PatientClinicalProfile::factory()->create([
            'patient_id' => $patient->id,
            'medical_history' => 'Export secret history',
            'allergies' => 'Export secret allergy',
            'hpn_yes' => true,
            'hpn_details' => 'Export secret HPN detail',
            'dm_yes' => true,
            'dm_details' => 'Export secret DM detail',
        ]);
        ClinicalVisit::factory()->create([
            'patient_id' => $patient->id,
            'author_id' => $owner->id,
            'chief_complaint' => 'Export secret complaint',
            'notes' => 'Export secret visit note',
            'assessment' => 'Export secret assessment',
            'ext_lids_od' => 'Export secret eye finding',
        ]);

        $body = $this->actingAs($owner)
            ->get('/patients/export?format=csv')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Export Boundary Patient', $body);

        foreach ([
            'Export secret history', 'Export secret allergy',
            'Export secret HPN detail', 'Export secret DM detail',
            'Export secret complaint', 'Export secret visit note',
            'Export secret assessment', 'Export secret eye finding',
        ] as $secret) {
            $this->assertStringNotContainsString($secret, $body);
        }
    }

    public function test_clinical_data_never_appears_on_the_public_website(): void
    {
        $patient = $this->createPatient(['full_name' => 'Public Boundary Patient']);
        PatientClinicalProfile::factory()->create([
            'patient_id' => $patient->id,
            'medical_history' => 'Public secret history',
            'allergies' => 'Public secret allergy',
            'hpn_details' => 'Public secret HPN detail',
        ]);
        ClinicalVisit::factory()->create([
            'patient_id' => $patient->id,
            'chief_complaint' => 'Public secret complaint',
        ]);

        $this->get('/')
            ->assertOk()
            ->assertDontSee('Public secret history')
            ->assertDontSee('Public secret allergy')
            ->assertDontSee('Public secret HPN detail')
            ->assertDontSee('Public secret complaint')
            ->assertDontSee('Public Boundary Patient');
    }

    public function test_a_campaign_cannot_reference_clinical_variables(): void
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
