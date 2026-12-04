<?php

declare(strict_types=1);

namespace App\Support\Clinical;

use DateTimeImmutable;

/**
 * Validation for the clinical profile and visit forms.
 *
 * Every rule carries an i18n KEY (e.g. 'required', 'tooLong', 'afterToday').
 * The controller renders it through `validation.<key>`.
 */
final class ClinicalValidation
{
    public const MAX_HISTORY_CHARS = 5000;

    public const MAX_ALLERGY_CHARS = 2000;

    public const MAX_NOTE_CHARS = 5000;

    public const MAX_COMPLAINT_CHARS = 2000;

    public const MAX_FINDINGS_CHARS = 2000;

    public const MAX_ACUITY_CHARS = 32;

    public const MAX_REFRACTION_CHARS = 16;

    public const MAX_AXIS_CHARS = 8;

    public const MAX_DRUGS_CHARS = 2000;

    /**
     * Visit form field → database column. The validation errors keep the form
     * field names; the persisted values use the model's snake_case columns.
     *
     * @var array<string, string>
     */
    private const VISIT_COLUMNS = [
        'chiefComplaint' => 'chief_complaint',
        'notes' => 'notes',
        'rightEyeFindings' => 'right_eye_findings',
        'leftEyeFindings' => 'left_eye_findings',
        'rightEyeDrugs' => 'right_eye_drugs',
        'leftEyeDrugs' => 'left_eye_drugs',
        'rightEyeVisualAcuity' => 'right_eye_visual_acuity',
        'leftEyeVisualAcuity' => 'left_eye_visual_acuity',
        'rightEyeSphere' => 'right_eye_sphere',
        'leftEyeSphere' => 'left_eye_sphere',
        'rightEyeCylinder' => 'right_eye_cylinder',
        'leftEyeCylinder' => 'left_eye_cylinder',
        'rightEyeAxis' => 'right_eye_axis',
        'leftEyeAxis' => 'left_eye_axis',
        'rightEyeIntraocularPressure' => 'right_eye_intraocular_pressure',
        'leftEyeIntraocularPressure' => 'left_eye_intraocular_pressure',
    ];

    /**
     * @param  array{medicalHistory?: string, allergies?: string}  $raw
     * @return array{fields: array<string, string>, values: array<string, mixed>}
     */
    public static function profile(array $raw): array
    {
        $fields = [];

        $history = trim((string) ($raw['medicalHistory'] ?? ''));
        if (mb_strlen($history, 'UTF-8') > self::MAX_HISTORY_CHARS) {
            $fields['medicalHistory'] = 'tooLong';
        }

        $allergies = trim((string) ($raw['allergies'] ?? ''));
        if (mb_strlen($allergies, 'UTF-8') > self::MAX_ALLERGY_CHARS) {
            $fields['allergies'] = 'tooLong';
        }

        return [
            'fields' => $fields,
            'values' => [
                'medicalHistory' => $history === '' ? null : $history,
                'allergies' => $allergies === '' ? null : $allergies,
            ],
        ];
    }

    /**
     * @param  array<string, string>  $raw
     * @return array{fields: array<string, string>, values: array<string, mixed>}
     */
    public static function visit(array $raw, string $todayIso): array
    {
        $fields = [];

        $visitDate = trim((string) ($raw['visitDate'] ?? ''));
        if (! self::isValidDate($visitDate)) {
            $fields['visitDate'] = 'invalidDate';
        } elseif ($visitDate > $todayIso) {
            $fields['visitDate'] = 'afterToday';
        }

        $textRules = [
            'chiefComplaint' => self::MAX_COMPLAINT_CHARS,
            'notes' => self::MAX_NOTE_CHARS,
            'rightEyeFindings' => self::MAX_FINDINGS_CHARS,
            'leftEyeFindings' => self::MAX_FINDINGS_CHARS,
            'rightEyeDrugs' => self::MAX_DRUGS_CHARS,
            'leftEyeDrugs' => self::MAX_DRUGS_CHARS,
            'rightEyeVisualAcuity' => self::MAX_ACUITY_CHARS,
            'leftEyeVisualAcuity' => self::MAX_ACUITY_CHARS,
            'rightEyeSphere' => self::MAX_REFRACTION_CHARS,
            'leftEyeSphere' => self::MAX_REFRACTION_CHARS,
            'rightEyeCylinder' => self::MAX_REFRACTION_CHARS,
            'leftEyeCylinder' => self::MAX_REFRACTION_CHARS,
            'rightEyeAxis' => self::MAX_AXIS_CHARS,
            'leftEyeAxis' => self::MAX_AXIS_CHARS,
            'rightEyeIntraocularPressure' => self::MAX_REFRACTION_CHARS,
            'leftEyeIntraocularPressure' => self::MAX_REFRACTION_CHARS,
        ];

        $values = ['visit_date' => $visitDate];

        foreach ($textRules as $key => $max) {
            $value = trim((string) ($raw[$key] ?? ''));
            if (mb_strlen($value, 'UTF-8') > $max) {
                $fields[$key] = 'tooLong';
            }
            $values[self::VISIT_COLUMNS[$key]] = $value === '' ? null : $value;
        }

        return ['fields' => $fields, 'values' => $values];
    }

    private static function isValidDate(string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return false;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
