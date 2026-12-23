<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ClinicalVisit;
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
 * The restructured clinical form: HPN/DM on the profile, the current eye
 * examination on the visit, and the four form links. The old right/left-eye
 * columns are still accepted when explicitly posted so the Excel importer and
 * historical records keep working, but no removed field is written from a
 * new-form payload.
 */
class ClinicalVisitFormTest extends TestCase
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
        $staff = Staff::factory()->doctor(false)->create();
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

    public function test_a_doctor_records_hpn_and_dm_on_the_profile_and_it_is_audited(): void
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
        $this->assertSame($profile->id, $log->entity_id);
        $this->assertSame($doctor['user']->id, $log->user_id);
        $this->assertTrue($log->new_json['hpnYes']);
        $this->assertSame('On amlodipine since 2015', $log->new_json['hpnDetails']);
        $this->assertFalse($log->new_json['dmYes']);
    }

    public function test_a_doctor_can_update_the_profile_after_the_visit_day_but_not_the_note(): void
    {
        $doctor = $this->doctor();
        $patient = $this->createPatient();

        PatientClinicalProfile::factory()->create([
            'patient_id' => $patient->id,
            'medical_history' => 'Asthma',
            'hpn_yes' => true,
            'hpn_details' => 'Amlodipine 5mg',
        ]);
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
        $this->assertSame('Amlodipine 5mg', $log->old_json['hpnDetails']);
        $this->assertSame('Amlodipine 10mg', $log->new_json['hpnDetails']);

        $this->actingAs($doctor['user'])
            ->post("/patients/{$patient->id}/clinical/visits/{$visit->id}", [
                'visitDate' => $this->today(),
                'notes' => 'Rewritten later',
            ])
            ->assertForbidden();

        $this->assertSame('Original note', $visit->fresh()->notes);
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

        $this->assertAppearsInOrder($visitForm, [
            __('clinical.clinicalNotes'),
            'name="chiefComplaint"',
            '>'.__('clinical.extLids').'<', 'name="extLidsOd"', 'name="extLidsOs"',
            '>'.__('clinical.extConjunctiva').'<', 'name="extConjunctivaOd"', 'name="extConjunctivaOs"',
            '>'.__('clinical.extCornea').'<', 'name="extCorneaOd"', 'name="extCorneaOs"',
            '>'.__('clinical.extAc').'<', 'name="extAcOd"', 'name="extAcOs"',
            '>'.__('clinical.extPupil').'<', 'name="extPupilOd"', 'name="extPupilOs"',
            '>'.__('clinical.extLens').'<', 'name="extLensOd"', 'name="extLensOs"',
            __('clinical.refraction'),
            'name="vaUnaidedOd"', 'name="vaUnaidedOs"',
            'name="lensometerOdSphere"', 'name="lensometerOdAxis"',
            'name="arOdSphere"', 'name="arOdAxis"',
            'name="aidedVaOd"', 'name="aidedVaOs"',
            'name="pdMm"', 'name="pdNearMm"',
            'name="addOd"', 'name="addOs"',
            'name="iopOd"', 'name="iopOs"',
            'name="fundusOd"', 'name="fundusOs"',
            'name="assessment"',
            'name="notes"',
        ]);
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
            'name="sickLeaveFrom"', 'name="sickLeaveTo"', 'name="sickLeaveReason"',
            'name="rxDrugs"', 'name="treatments[0][drugName]"',
            'name="rxOdSphere"', 'name="rxOdCylinder"', 'name="rxOdAxis"',
            'name="rxOsSphere"', 'name="rxOsCylinder"', 'name="rxOsAxis"',
            // Legacy per-eye inputs are still accepted by the server, but the
            // new form no longer asks for them.
            'name="rightEyeVisualAcuity"', 'name="leftEyeVisualAcuity"',
        ] as $removed) {
            $this->assertStringNotContainsString($removed, $visitForm, $removed);
        }

        // Hx HPN/DM moved to the profile form above the visit panel.
        $this->assertStringContainsString('name="hpnYes"', $html);
        $this->assertStringContainsString('name="dmYes"', $html);
    }

    public function test_the_form_links_are_plain_tabs_and_doctors_and_owner_see_them(): void
    {
        $doctor = $this->doctor();
        $owner = $this->owner();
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

        $ownerHtml = (string) $this->actingAs($owner)
            ->get("/patients/{$patient->id}/clinical")
            ->assertOk()
            ->getContent();

        foreach (PrescriptionForm::types() as $type) {
            $this->assertStringContainsString("/patients/{$patient->id}/forms/{$type}", $ownerHtml);
        }
    }

    public function test_the_restructured_fields_stay_out_of_exports_and_the_public_site(): void
    {
        $owner = $this->owner();
        $patient = $this->createPatient(['full_name' => 'Boundary Patient'], $owner);

        PatientClinicalProfile::factory()->create([
            'patient_id' => $patient->id,
            'hpn_yes' => true,
            'hpn_details' => 'Boundary secret HPN',
            'dm_details' => 'Boundary secret DM',
        ]);
        ClinicalVisit::factory()->create([
            'patient_id' => $patient->id,
            'author_id' => $owner->id,
            'pd_near_mm' => '59BOUNDARYPD',
            'assessment' => 'Boundary secret assessment',
            'ext_lids_od' => 'Boundary secret lid finding',
        ]);

        $body = (string) $this->actingAs($owner)
            ->get('/patients/export?format=csv')
            ->assertOk()
            ->getContent();

        foreach ([
            'Boundary secret HPN', 'Boundary secret DM',
            'Boundary secret assessment', 'Boundary secret lid finding',
            '59BOUNDARYPD',
        ] as $secret) {
            $this->assertStringNotContainsString($secret, $body);
        }

        $this->get('/')
            ->assertOk()
            ->assertDontSee('Boundary Patient')
            ->assertDontSee('Boundary secret HPN')
            ->assertDontSee('Boundary secret assessment');
    }
}
