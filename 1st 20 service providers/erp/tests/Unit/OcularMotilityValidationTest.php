<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\PrescriptionForm;
use App\Support\Prescriptions\PrescriptionFormValidation;
use PHPUnit\Framework\TestCase;

class OcularMotilityValidationTest extends TestCase
{
    public function test_minimal_payload_is_valid_and_fields_are_in_form_order(): void
    {
        $result = PrescriptionFormValidation::validate(PrescriptionForm::TYPE_OCULAR_MOTILITY, [
            'date' => '2026-12-10',
            'cc' => 'Eye turning',
            'rapd' => 'RE',
            'pattern' => 'A',
            'timeC1' => '1',
        ]);

        $this->assertSame([], $result['fields']);
        $values = $result['values'];
        $this->assertNotNull($values);
        $this->assertSame('2026-12-10', $values['date']);
        $this->assertSame('Eye turning', $values['cc']);
        $this->assertSame('RE', $values['rapd']);
        $this->assertTrue($values['timeC1']);
        $this->assertFalse($values['timeM1']);

        $keys = array_keys($values);
        $ordered = [
            'date', 'cc', 'hpi', 'bwTerm', 'allergies', 'meds', 'amblyopiaTx', 'md',
            'ccSecond', 'hpiSecond', 'age', 'rosHa', 'rosNv', 'rosPlusMinus',
            'rosSeeHpPaper', 'rosDated', 'ctMri', 'pmh', 'sh', 'fh', 'refPcp',
        ];
        $this->assertSame($ordered, array_slice($keys, 0, count($ordered)));
        $this->assertContains('impression', $keys);
        $this->assertContains('scribedBy', $keys);
        $this->assertLessThan(
            array_search('impression', $keys, true),
            array_search('examPrismLeDegrees', $keys, true),
        );
        $this->assertLessThan(
            array_search('scribedBy', $keys, true),
            array_search('impression', $keys, true),
        );
    }

    public function test_invalid_date_is_rejected(): void
    {
        $result = PrescriptionFormValidation::validate(PrescriptionForm::TYPE_OCULAR_MOTILITY, [
            'date' => '10/12/2026',
        ]);

        $this->assertSame('invalidDate', $result['fields']['date']);
        $this->assertNull($result['values']);
    }

    public function test_invalid_choices_are_rejected(): void
    {
        $result = PrescriptionFormValidation::validate(PrescriptionForm::TYPE_OCULAR_MOTILITY, [
            'date' => '2026-12-10',
            'rapd' => 'MAYBE',
            'stereoFly' => 'x',
            'fixFollowRe' => 'EXCELLENT',
        ]);

        $this->assertSame('invalid', $result['fields']['rapd']);
        $this->assertSame('invalid', $result['fields']['stereoFly']);
        $this->assertSame('invalid', $result['fields']['fixFollowRe']);
        $this->assertNull($result['values']);
    }

    public function test_overlong_text_is_rejected(): void
    {
        $result = PrescriptionFormValidation::validate(PrescriptionForm::TYPE_OCULAR_MOTILITY, [
            'date' => '2026-12-10',
            'cc' => str_repeat('a', 2001),
        ]);

        $this->assertSame('tooLong', $result['fields']['cc']);
        $this->assertNull($result['values']);
    }
}
