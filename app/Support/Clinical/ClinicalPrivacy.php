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
        'hpnYes', 'hpn_yes', 'hpnDetails', 'hpn_details',
        'dmYes', 'dm_yes', 'dmDetails', 'dm_details',
        'vaUnaidedOd', 'va_unaided_od', 'vaUnaidedOs', 'va_unaided_os',
        'arOdSphere', 'ar_od_sphere', 'arOdCylinder', 'ar_od_cylinder', 'arOdAxis', 'ar_od_axis',
        'arOsSphere', 'ar_os_sphere', 'arOsCylinder', 'ar_os_cylinder', 'arOsAxis', 'ar_os_axis',
        'lensometerOdSphere', 'lensometer_od_sphere', 'lensometerOdCylinder', 'lensometer_od_cylinder', 'lensometerOdAxis', 'lensometer_od_axis',
        'lensometerOsSphere', 'lensometer_os_sphere', 'lensometerOsCylinder', 'lensometer_os_cylinder', 'lensometerOsAxis', 'lensometer_os_axis',
        'aidedVaOd', 'aided_va_od', 'aidedVaOs', 'aided_va_os',
        'pdMm', 'pd_mm', 'pdNearMm', 'pd_near_mm',
        'iopOd', 'iop_od', 'iopOs', 'iop_os',
        'extLidsOd', 'ext_lids_od', 'extLidsOs', 'ext_lids_os',
        'extConjunctivaOd', 'ext_conjunctiva_od', 'extConjunctivaOs', 'ext_conjunctiva_os',
        'extCorneaOd', 'ext_cornea_od', 'extCorneaOs', 'ext_cornea_os',
        'extAcOd', 'ext_ac_od', 'extAcOs', 'ext_ac_os',
        'extPupilOd', 'ext_pupil_od', 'extPupilOs', 'ext_pupil_os',
        'extLensOd', 'ext_lens_od', 'extLensOs', 'ext_lens_os',
        'fundusOd', 'fundus_od', 'fundusOs', 'fundus_os',
        'assessment', 'addOd', 'add_od', 'addOs', 'add_os',
        'rxOdSphere', 'rx_od_sphere', 'rxOdCylinder', 'rx_od_cylinder', 'rxOdAxis', 'rx_od_axis',
        'rxOsSphere', 'rx_os_sphere', 'rxOsCylinder', 'rx_os_cylinder', 'rxOsAxis', 'rx_os_axis',
        'rxDrugs', 'rx_drugs', 'treatments',
        'sickLeaveFrom', 'sick_leave_from', 'sickLeaveTo', 'sick_leave_to', 'sickLeaveReason', 'sick_leave_reason',
        'prescriptionForm', 'prescriptionForms', 'prescription_form', 'prescription_forms',
        'formData', 'form_data',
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
