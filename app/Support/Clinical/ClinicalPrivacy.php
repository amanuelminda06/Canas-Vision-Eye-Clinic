<?php

declare(strict_types=1);

namespace App\Support\Clinical;

/**
 * Single source of truth for the clinical field names and words that must
 * never appear in an export, a message/campaign payload or a public website
 * projection.
 *
 * The clinical tables are separate from `patients`, so these names only leak if
 * a future mapper starts joining them; the scanners below make that a failing
 * test instead of a privacy incident.
 */
final class ClinicalPrivacy
{
    /**
     * Database columns / camelCase API fields that carry clinical data.
     *
     * @var list<string>
     */
    public const FORBIDDEN_KEYS = [
        'medicalHistory', 'medical_history',
        'allergies', 'allergy', 'allergyAlert', 'allergy_alert',
        'clinicalNotes', 'clinical_notes', 'clinicalRecord', 'clinical_record',
        'clinicalVisits', 'clinical_visits',
        'chiefComplaint', 'chief_complaint',
        'visitNotes', 'visit_notes', 'visitDate', 'visit_date',
        'eyeExam', 'eye_exam', 'rightEye', 'right_eye', 'leftEye', 'left_eye',
        'rightEyeVisualAcuity', 'right_eye_visual_acuity',
        'leftEyeVisualAcuity', 'left_eye_visual_acuity',
        'rightEyeSphere', 'right_eye_sphere',
        'leftEyeSphere', 'left_eye_sphere',
        'rightEyeCylinder', 'right_eye_cylinder',
        'leftEyeCylinder', 'left_eye_cylinder',
        'rightEyeAxis', 'right_eye_axis',
        'leftEyeAxis', 'left_eye_axis',
        'rightEyeIntraocularPressure', 'right_eye_intraocular_pressure',
        'leftEyeIntraocularPressure', 'left_eye_intraocular_pressure',
        'rightEyeFindings', 'right_eye_findings',
        'leftEyeFindings', 'left_eye_findings',
        'rightEyeDrugs', 'right_eye_drugs',
        'leftEyeDrugs', 'left_eye_drugs',
    ];

    /**
     * Clinical words that make an SMS template/campaign body unsafe.
     *
     * @var list<string>
     */
    public const SENSITIVE_TERMS = [
        'allergy', 'allergies', 'medical history', 'clinical note',
        'clinical record', 'chief complaint', 'visual acuity',
        'intraocular pressure', 'eye examination', 'eye exam',
        'right eye', 'left eye', 'diagnosis', 'diagnosed', 'treatment',
        'prescription', 'medicine', 'medication', 'surgery', 'cataract',
        'glaucoma',
    ];

    /**
     * Keys found anywhere in a nested payload.
     *
     * @return list<string>
     */
    public static function findForbiddenFields(mixed $value): array
    {
        $found = [];

        self::walk($value, $found);

        return array_values(array_unique($found));
    }

    /** Clinical terms present in free text (empty means clean). */
    public static function findSensitiveTerms(string $text): array
    {
        $lower = mb_strtolower($text);
        $hits = [];

        foreach (self::SENSITIVE_TERMS as $term) {
            if (str_contains($lower, $term)) {
                $hits[] = $term;
            }
        }

        return $hits;
    }

    /**
     * @param  list<string>  $found
     */
    private static function walk(mixed $value, array &$found): void
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                if (is_string($key) && in_array($key, self::FORBIDDEN_KEYS, true)) {
                    $found[] = $key;
                }

                self::walk($item, $found);
            }

            return;
        }

        if (is_object($value)) {
            self::walk((array) $value, $found);
        }
    }
}
