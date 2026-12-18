<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Clinical\ClinicalValidation;
use PHPUnit\Framework\TestCase;

/**
 * The clinical profile (HPN/DM) and the patient-level visit form.
 *
 * The visit form only carries the eye examination and its notes. Patient
 * history lives on the profile; prescriptions, glasses and sick leave are
 * separate forms (see PrescriptionFormValidationTest). The removed visit
 * fields (sick leave, Rx drugs, Rx sphere/cylinder/axis, Hx HPN/DM) must be
 * ignored when a stale client submits them.
 */
class ClinicalValidationTest extends TestCase
{
    public function test_the_profile_records_hpn_and_dm_yes_with_details(): void
    {
        $result = ClinicalValidation::profile([
            'medicalHistory' => '  Asthma since childhood ',
            'allergies' => ' Penicillin ',
            'hpnYes' => 'yes',
            'hpnDetails' => ' Since 2015, on amlodipine ',
            'dmYes' => 'YES',
            'dmDetails' => ' Type 2, diet controlled ',
        ]);

        $this->assertSame([], $result['fields']);
        $this->assertSame('Asthma since childhood', $result['values']['medicalHistory']);
        $this->assertSame('Penicillin', $result['values']['allergies']);
        $this->assertTrue($result['values']['hpnYes']);
        $this->assertSame('Since 2015, on amlodipine', $result['values']['hpnDetails']);
        $this->assertTrue($result['values']['dmYes']);
        $this->assertSame('Type 2, diet controlled', $result['values']['dmDetails']);
    }

    public function test_the_profile_clears_details_when_the_answer_is_no_or_missing(): void
    {
        $result = ClinicalValidation::profile([
            'hpnYes' => 'no',
            'hpnDetails' => 'Discarded because the answer is no',
            'dmYes' => 'maybe',
            'dmDetails' => 'Discarded because the answer is unknown',
        ]);

        $this->assertSame([], $result['fields']);
        $this->assertFalse($result['values']['hpnYes']);
        $this->assertNull($result['values']['hpnDetails']);
        $this->assertNull($result['values']['dmYes']);
        $this->assertNull($result['values']['dmDetails']);
    }

    public function test_the_profile_accepts_blank_history_and_allergies(): void
    {
        $result = ClinicalValidation::profile([]);

        $this->assertSame([], $result['fields']);
        $this->assertNull($result['values']['medicalHistory']);
        $this->assertNull($result['values']['allergies']);
        $this->assertNull($result['values']['hpnYes']);
        $this->assertNull($result['values']['dmYes']);
    }

    public function test_the_profile_rejects_overlong_history_allergies_and_yes_details(): void
    {
        $result = ClinicalValidation::profile([
            'medicalHistory' => str_repeat('a', ClinicalValidation::MAX_HISTORY_CHARS + 1),
            'allergies' => str_repeat('a', ClinicalValidation::MAX_ALLERGY_CHARS + 1),
            'hpnYes' => 'yes',
            'hpnDetails' => str_repeat('a', ClinicalValidation::MAX_DETAILS_CHARS + 1),
            'dmYes' => 'yes',
            'dmDetails' => str_repeat('a', ClinicalValidation::MAX_DETAILS_CHARS + 1),
        ]);

        $this->assertSame('tooLong', $result['fields']['medicalHistory']);
        $this->assertSame('tooLong', $result['fields']['allergies']);
        $this->assertSame('tooLong', $result['fields']['hpnDetails']);
        $this->assertSame('tooLong', $result['fields']['dmDetails']);
    }

    public function test_details_are_not_length_checked_when_the_answer_is_no(): void
    {
        $result = ClinicalValidation::profile([
            'hpnYes' => 'no',
            'hpnDetails' => str_repeat('a', ClinicalValidation::MAX_DETAILS_CHARS + 1),
        ]);

        $this->assertSame([], $result['fields']);
        $this->assertNull($result['values']['hpnDetails']);
    }

    public function test_the_visit_normalizes_the_current_fields(): void
    {
        $result = ClinicalValidation::visit([
            'visitDate' => '2026-12-10',
            'chiefComplaint' => '  Blurred distance vision ',
            'vaUnaidedOd' => ' 6/12 ',
            'vaUnaidedOs' => '6/9',
            'lensometerOdSphere' => '-1.00',
            'arOdCylinder' => '-0.50',
            'aidedVaOd' => '6/6',
            'pdMm' => ' 62 ',
            'pdNearMm' => ' 60 ',
            'addOd' => '+1.50',
            'iopOd' => '16',
            'fundusOd' => ' Healthy ',
            'extLidsOd' => ' Clear ',
            'assessment' => ' Myopia ',
            'notes' => ' Review in one year ',
        ], '2026-12-10');

        $this->assertSame([], $result['fields']);
        $this->assertSame('2026-12-10', $result['values']['visit_date']);
        $this->assertSame('Blurred distance vision', $result['values']['chief_complaint']);
        $this->assertSame('6/12', $result['values']['va_unaided_od']);
        $this->assertSame('-1.00', $result['values']['lensometer_od_sphere']);
        $this->assertSame('-0.50', $result['values']['ar_od_cylinder']);
        $this->assertSame('6/6', $result['values']['aided_va_od']);
        $this->assertSame('62', $result['values']['pd_mm']);
        $this->assertSame('60', $result['values']['pd_near_mm']);
        $this->assertSame('+1.50', $result['values']['add_od']);
        $this->assertSame('16', $result['values']['iop_od']);
        $this->assertSame('Healthy', $result['values']['fundus_od']);
        $this->assertSame('Clear', $result['values']['ext_lids_od']);
        $this->assertSame('Myopia', $result['values']['assessment']);
        $this->assertSame('Review in one year', $result['values']['notes']);
    }

    public function test_the_visit_ignores_removed_legacy_fields(): void
    {
        $result = ClinicalValidation::visit([
            'visitDate' => '2026-12-10',
            // Removed from the visit form, still sent by an old client.
            'hpnYes' => 'yes',
            'hpnDetails' => 'Old visit HPN',
            'dmYes' => 'yes',
            'dmDetails' => 'Old visit DM',
            'sickLeaveFrom' => '2026-12-10',
            'sickLeaveTo' => '2026-12-12',
            'sickLeaveReason' => 'Old sick leave reason',
            'rxDrugs' => 'Old rx drugs',
            'treatments' => [['drugName' => 'Timolol']],
            'rxOdSphere' => '-1.00',
            'rxOdCylinder' => '-0.50',
            'rxOdAxis' => '180',
            'rxOsSphere' => '-1.25',
            'rxOsCylinder' => '-0.75',
            'rxOsAxis' => '170',
        ], '2026-12-10');

        $this->assertSame([], $result['fields']);

        foreach ([
            'hpn_yes', 'hpn_details', 'dm_yes', 'dm_details',
            'sick_leave_from', 'sick_leave_to', 'sick_leave_reason',
            'rx_drugs', 'treatments',
            'rx_od_sphere', 'rx_od_cylinder', 'rx_od_axis',
            'rx_os_sphere', 'rx_os_cylinder', 'rx_os_axis',
        ] as $removed) {
            $this->assertArrayNotHasKey($removed, $result['values']);
        }
    }

    public function test_the_visit_rejects_a_future_date(): void
    {
        $result = ClinicalValidation::visit([
            'visitDate' => '2026-12-11',
        ], '2026-12-10');

        $this->assertSame('afterToday', $result['fields']['visitDate']);
    }

    public function test_the_visit_rejects_an_invalid_date(): void
    {
        $result = ClinicalValidation::visit([
            'visitDate' => '2026-02-30',
        ], '2026-12-10');

        $this->assertSame('invalidDate', $result['fields']['visitDate']);
    }

    public function test_the_visit_reports_overlong_current_fields(): void
    {
        $result = ClinicalValidation::visit([
            'visitDate' => '2026-12-10',
            'chiefComplaint' => str_repeat('a', ClinicalValidation::MAX_COMPLAINT_CHARS + 1),
            'vaUnaidedOd' => str_repeat('a', ClinicalValidation::MAX_ACUITY_CHARS + 1),
            'lensometerOdSphere' => str_repeat('a', ClinicalValidation::MAX_REFRACTION_CHARS + 1),
            'lensometerOdAxis' => str_repeat('a', ClinicalValidation::MAX_AXIS_CHARS + 1),
            'pdMm' => str_repeat('a', ClinicalValidation::MAX_PD_CHARS + 1),
            'pdNearMm' => str_repeat('a', ClinicalValidation::MAX_PD_CHARS + 1),
            'fundusOd' => str_repeat('a', ClinicalValidation::MAX_SHORT_CHARS + 1),
            'extLidsOd' => str_repeat('a', ClinicalValidation::MAX_SHORT_CHARS + 1),
            'assessment' => str_repeat('a', ClinicalValidation::MAX_ASSESSMENT_CHARS + 1),
            'notes' => str_repeat('a', ClinicalValidation::MAX_NOTE_CHARS + 1),
        ], '2026-12-10');

        foreach ([
            'chiefComplaint', 'vaUnaidedOd', 'lensometerOdSphere',
            'lensometerOdAxis', 'pdMm', 'pdNearMm', 'fundusOd',
            'extLidsOd', 'assessment', 'notes',
        ] as $field) {
            $this->assertSame('tooLong', $result['fields'][$field], $field);
        }
    }

    public function test_blank_visit_fields_become_null(): void
    {
        $result = ClinicalValidation::visit([
            'visitDate' => '2026-12-10',
            'chiefComplaint' => '   ',
            'vaUnaidedOd' => '',
            'notes' => '',
        ], '2026-12-10');

        $this->assertSame([], $result['fields']);
        $this->assertNull($result['values']['chief_complaint']);
        $this->assertNull($result['values']['va_unaided_od']);
        $this->assertNull($result['values']['notes']);
    }
}
