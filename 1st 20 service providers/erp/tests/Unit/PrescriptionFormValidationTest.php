<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\PrescriptionForm;
use App\Support\Prescriptions\PrescriptionFormValidation;
use PHPUnit\Framework\TestCase;

/**
 * The three entered patient forms: Rx Drugs (prescription paper), Glasses
 * (eye prescription card) and Sick Leave (free text).
 *
 * These values are what `prescription_forms.form_data` stores and what the
 * printed PDF renders. Nothing here reads the visit form: a stale visit field
 * in the payload is ignored.
 */
class PrescriptionFormValidationTest extends TestCase
{
    public function test_the_paper_normalizes_its_fields_and_checkboxes(): void
    {
        $result = PrescriptionFormValidation::validate(PrescriptionForm::TYPE_PRESCRIPTION_PAPER, [
            'date' => '2026-12-10',
            'patientName' => '  Ada Lovelace ',
            'age' => ' 36 ',
            'sex' => ' Female ',
            'weight' => ' 61 ',
            'cardNo' => ' C-001 ',
            'inpatient' => '1',
            'outpatient' => 'on',
            'start' => 'true',
            'refill' => false,
            'address' => ' Kaliti ',
            'region' => ' Addis Ababa ',
            'town' => ' Addis Ababa ',
            'woreda' => ' W01 ',
            'kebele' => ' K02 ',
            'houseNo' => ' H123 ',
            'telNo' => ' +251911000000 ',
            'diagnosis' => ' Refractive error ',
        ]);

        $this->assertSame([], $result['fields']);
        $this->assertSame('2026-12-10', $result['values']['date']);
        $this->assertSame('Ada Lovelace', $result['values']['patientName']);
        $this->assertSame('36', $result['values']['age']);
        $this->assertSame('Female', $result['values']['sex']);
        $this->assertSame('61', $result['values']['weight']);
        $this->assertSame('C-001', $result['values']['cardNo']);
        $this->assertTrue($result['values']['inpatient']);
        $this->assertTrue($result['values']['outpatient']);
        $this->assertTrue($result['values']['start']);
        $this->assertFalse($result['values']['refill']);
        $this->assertSame('Refractive error', $result['values']['diagnosis']);
        $this->assertNull($result['values']['treatments']);
    }

    public function test_the_paper_requires_a_name_and_a_real_date(): void
    {
        $result = PrescriptionFormValidation::validate(PrescriptionForm::TYPE_PRESCRIPTION_PAPER, [
            'date' => '2026-02-30',
            'patientName' => '   ',
        ]);

        $this->assertSame('invalidDate', $result['fields']['date']);
        $this->assertSame('required', $result['fields']['patientName']);
        $this->assertNull($result['values']);
    }

    public function test_the_paper_drops_blank_rows_and_normalizes_treatment_lines(): void
    {
        $result = PrescriptionFormValidation::validate(PrescriptionForm::TYPE_PRESCRIPTION_PAPER, [
            'date' => '2026-12-10',
            'patientName' => 'Ada Lovelace',
            'treatments' => [
                [
                    'drugName' => '  Timolol ',
                    'strength' => '0.5%',
                    'dosageForm' => 'eye drops',
                    'dose' => '1 drop twice daily',
                    'duration' => '4 weeks',
                    'quantity' => '1 bottle',
                ],
                [
                    'drugName' => '', 'strength' => '', 'dosageForm' => '',
                    'dose' => '', 'duration' => '', 'quantity' => '',
                ],
                7 => ['drugName' => 'Amoxicillin', 'dose' => '500mg three times daily'],
            ],
        ]);

        $this->assertSame([], $result['fields']);
        $this->assertSame([
            [
                'drugName' => 'Timolol',
                'strength' => '0.5%',
                'dosageForm' => 'eye drops',
                'dose' => '1 drop twice daily',
                'duration' => '4 weeks',
                'quantity' => '1 bottle',
            ],
            [
                'drugName' => 'Amoxicillin',
                'strength' => null,
                'dosageForm' => null,
                'dose' => '500mg three times daily',
                'duration' => null,
                'quantity' => null,
            ],
        ], $result['values']['treatments']);
    }

    public function test_a_partly_filled_treatment_line_must_name_the_drug(): void
    {
        $result = PrescriptionFormValidation::validate(PrescriptionForm::TYPE_PRESCRIPTION_PAPER, [
            'date' => '2026-12-10',
            'patientName' => 'Ada Lovelace',
            'treatments' => [
                ['drugName' => '', 'dose' => '1 tablet daily'],
            ],
        ]);

        $this->assertSame('required', $result['fields']['treatments']);
        $this->assertNull($result['values']);
    }

    public function test_the_paper_rejects_too_many_and_overlong_treatment_lines(): void
    {
        $rows = [];
        for ($i = 0; $i < PrescriptionFormValidation::MAX_TREATMENT_LINES + 1; $i++) {
            $rows[] = ['drugName' => 'Drug '.$i];
        }

        $tooMany = PrescriptionFormValidation::validate(PrescriptionForm::TYPE_PRESCRIPTION_PAPER, [
            'date' => '2026-12-10',
            'patientName' => 'Ada Lovelace',
            'treatments' => $rows,
        ]);
        $this->assertSame('tooMany', $tooMany['fields']['treatments']);

        $tooLong = PrescriptionFormValidation::validate(PrescriptionForm::TYPE_PRESCRIPTION_PAPER, [
            'date' => '2026-12-10',
            'patientName' => 'Ada Lovelace',
            'treatments' => [[
                'drugName' => str_repeat('a', PrescriptionFormValidation::MAX_DRUG_NAME_CHARS + 1),
            ]],
        ]);
        $this->assertSame('tooLong', $tooLong['fields']['treatments']);
    }

    public function test_the_paper_reports_overlong_identity_and_diagnosis_fields(): void
    {
        $result = PrescriptionFormValidation::validate(PrescriptionForm::TYPE_PRESCRIPTION_PAPER, [
            'date' => '2026-12-10',
            'patientName' => str_repeat('a', PrescriptionFormValidation::MAX_NAME_CHARS + 1),
            'diagnosis' => str_repeat('a', PrescriptionFormValidation::MAX_DIAGNOSIS_CHARS + 1),
            'address' => str_repeat('a', PrescriptionFormValidation::MAX_FIELD_CHARS + 1),
        ]);

        $this->assertSame('tooLong', $result['fields']['patientName']);
        $this->assertSame('tooLong', $result['fields']['diagnosis']);
        $this->assertSame('tooLong', $result['fields']['address']);
    }

    public function test_the_eye_card_reads_every_eye_measure_and_both_pds(): void
    {
        $raw = [
            'date' => '2026-12-10',
            'cardNo' => ' C-002 ',
            'patientName' => ' Grace Hopper ',
            'age' => ' 45 ',
            'sex' => ' Female ',
            'distancePd' => ' 62 ',
            'nearPd' => ' 60 ',
        ];

        foreach (['Distant', 'Close'] as $row) {
            foreach (['od', 'os'] as $eye) {
                foreach (['Vision', 'Sph', 'Cyl', 'Axis', 'Va'] as $key) {
                    $raw[$eye.$row.$key] = ' 6/6 ';
                }
            }
        }

        $result = PrescriptionFormValidation::validate(PrescriptionForm::TYPE_EYE_PRESCRIPTION_CARD, $raw);

        $this->assertSame([], $result['fields']);
        $this->assertSame('C-002', $result['values']['cardNo']);
        $this->assertSame('Grace Hopper', $result['values']['patientName']);
        $this->assertSame('62', $result['values']['distancePd']);
        $this->assertSame('60', $result['values']['nearPd']);
        $this->assertSame('6/6', $result['values']['odDistantVision']);
        $this->assertSame('6/6', $result['values']['osCloseVa']);
    }

    public function test_the_eye_card_keeps_only_canonical_lens_options(): void
    {
        $result = PrescriptionFormValidation::validate(PrescriptionForm::TYPE_EYE_PRESCRIPTION_CARD, [
            'date' => '2026-12-10',
            'patientName' => 'Grace Hopper',
            'lensOptions' => ['Plastic', 'NotALens', 'Plastic', 'Progressive', 42],
        ]);

        $this->assertSame([], $result['fields']);
        $this->assertSame(['Plastic', 'Progressive'], $result['values']['lensOptions']);
    }

    public function test_the_eye_card_requires_a_name_and_a_real_date(): void
    {
        $result = PrescriptionFormValidation::validate(PrescriptionForm::TYPE_EYE_PRESCRIPTION_CARD, [
            'date' => '10/12/2026',
            'patientName' => '',
        ]);

        $this->assertSame('invalidDate', $result['fields']['date']);
        $this->assertSame('required', $result['fields']['patientName']);
        $this->assertNull($result['values']);
    }

    public function test_sick_leave_requires_structured_fields_and_stores_them(): void
    {
        $missing = PrescriptionFormValidation::validate(PrescriptionForm::TYPE_SICK_LEAVE, [
            'date' => '',
            'diagnosis' => '   ',
            'fromDate' => '',
            'toDate' => '',
            'reason' => '',
        ]);
        $this->assertSame('required', $missing['fields']['date']);
        $this->assertSame('required', $missing['fields']['diagnosis']);
        $this->assertSame('required', $missing['fields']['fromDate']);
        $this->assertSame('required', $missing['fields']['toDate']);
        $this->assertSame('required', $missing['fields']['reason']);
        $this->assertNull($missing['values']);

        $badRange = PrescriptionFormValidation::validate(PrescriptionForm::TYPE_SICK_LEAVE, [
            'date' => '2026-12-10',
            'diagnosis' => 'Conjunctivitis',
            'fromDate' => '2026-12-12',
            'toDate' => '2026-12-10',
            'reason' => 'Rest needed',
        ]);
        $this->assertSame('invalidDateRange', $badRange['fields']['toDate']);

        $ok = PrescriptionFormValidation::validate(PrescriptionForm::TYPE_SICK_LEAVE, [
            'date' => '2026-12-10',
            'patientName' => '  Grace Hopper ',
            'age' => '30',
            'sex' => 'Female',
            'cardNo' => 'CARD-1',
            'diagnosis' => ' Acute conjunctivitis ',
            'fromDate' => '2026-12-10',
            'toDate' => '2026-12-12',
            'reason' => '  Rest for three days. ',
        ]);

        $this->assertSame([], $ok['fields']);
        $this->assertSame('Grace Hopper', $ok['values']['patientName']);
        $this->assertSame('Acute conjunctivitis', $ok['values']['diagnosis']);
        $this->assertSame('2026-12-10', $ok['values']['fromDate']);
        $this->assertSame('2026-12-12', $ok['values']['toDate']);
        $this->assertSame('Rest for three days.', $ok['values']['reason']);
    }

    public function test_an_unknown_form_type_falls_back_to_the_paper(): void
    {
        $result = PrescriptionFormValidation::validate('something_else', [
            'date' => '2026-12-10',
            'patientName' => 'Fallback Patient',
            'diagnosis' => 'Dx',
        ]);

        $this->assertSame([], $result['fields']);
        $this->assertSame('Fallback Patient', $result['values']['patientName']);
        $this->assertArrayHasKey('treatments', $result['values']);
    }
}
