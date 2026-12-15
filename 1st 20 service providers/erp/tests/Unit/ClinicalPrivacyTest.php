<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Clinical\ClinicalPrivacy;
use App\Support\Clinical\ClinicalValidation;
use App\Support\Messaging\Templates;
use App\Support\PublicSite\Projection;
use PHPUnit\Framework\TestCase;

/**
 * The three leak boundaries around clinical data: the public-site projection,
 * the message/template scanner, and the form validation that keeps a visit in
 * the past.
 */
class ClinicalPrivacyTest extends TestCase
{
    public function test_the_public_scanner_catches_every_clinical_column(): void
    {
        $payload = [
            'patient' => [
                'id' => 'p1',
                'fullName' => 'Visible',
                'medicalHistory' => 'secret history',
                'allergies' => 'Penicillin',
            ],
            'visits' => [[
                'id' => 'v1',
                'rightEyeVisualAcuity' => '6/6',
                'right_eye_findings' => 'secret finding',
                'leftEyeVisualAcuity' => '6/9',
            ]],
        ];

        $found = Projection::findForbiddenFields($payload);

        $this->assertContains('medicalHistory', $found);
        $this->assertContains('allergies', $found);
        $this->assertContains('rightEyeVisualAcuity', $found);
        $this->assertContains('right_eye_findings', $found);
    }

    public function test_every_declared_clinical_key_is_forbidden_by_the_public_scanner(): void
    {
        foreach (ClinicalPrivacy::FORBIDDEN_KEYS as $key) {
            $this->assertSame([$key], Projection::findForbiddenFields([$key => 'x']), $key);
            $this->assertSame([$key], ClinicalPrivacy::findForbiddenFields([$key => 'x']), $key);
        }
    }

    public function test_a_clinical_word_is_flagged_in_a_message_body(): void
    {
        $this->assertSame([], Templates::scanSensitiveContent('Please come for a check-up.'));

        foreach (['The patient has an allergy.', 'Take the medication daily.', 'Right eye review.'] as $body) {
            $this->assertNotSame([], Templates::scanSensitiveContent($body), $body);
        }
    }

    public function test_clinical_placeholders_are_not_valid_template_variables(): void
    {
        // A template can only reference the allow-listed, non-clinical variables.
        $this->assertSame(['allergies'], Templates::unknownVariables('Allergy: {allergies}'));
        $this->assertSame(['medicalHistory'], Templates::unknownVariables('{medicalHistory}'));
        $this->assertSame([], Templates::unknownVariables('Dear {name}, your visit is on {date}.'));
    }

    public function test_a_visit_cannot_be_dated_in_the_future(): void
    {
        $result = ClinicalValidation::visit([
            'visitDate' => '2026-12-03',
        ], '2026-12-02');

        $this->assertSame('afterToday', $result['fields']['visitDate']);
    }

    public function test_a_visit_date_must_be_a_real_calendar_date(): void
    {
        $result = ClinicalValidation::visit([
            'visitDate' => '2026-02-30',
        ], '2026-12-02');

        $this->assertSame('invalidDate', $result['fields']['visitDate']);
    }

    public function test_the_profile_trims_and_keeps_blank_values_null(): void
    {
        $result = ClinicalValidation::profile([
            'medicalHistory' => '  asthma  ',
            'allergies' => '   ',
        ]);

        $this->assertSame([], $result['fields']);
        $this->assertSame('asthma', $result['values']['medicalHistory']);
        $this->assertNull($result['values']['allergies']);
    }
}
