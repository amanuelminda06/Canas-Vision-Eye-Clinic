<?php

declare(strict_types=1);

namespace App\Support\Clinical;

use DateTimeImmutable;

/**
 * Validation for the patient clinical profile (medical history) and the
 * patient-level visit form.
 *
 * The visit form only carries the eye examination and its notes. Patient
 * history (HPN/DM) lives on the profile; prescriptions, glasses and sick leave
 * are separate forms (see PrescriptionFormValidation).
 */
final class ClinicalValidation
{
    public const MAX_HISTORY_CHARS = 5000;

    public const MAX_ALLERGY_CHARS = 2000;

    public const MAX_NOTE_CHARS = 5000;

    public const MAX_COMPLAINT_CHARS = 2000;

    public const MAX_ASSESSMENT_CHARS = 5000;

    public const MAX_DETAILS_CHARS = 2000;

    public const MAX_ACUITY_CHARS = 32;

    public const MAX_REFRACTION_CHARS = 16;

    public const MAX_AXIS_CHARS = 8;

    public const MAX_PD_CHARS = 32;

    public const MAX_SHORT_CHARS = 255;

    /**
     * @param  array{medicalHistory?: string, allergies?: string, hpnYes?: string, hpnDetails?: string, dmYes?: string, dmDetails?: string}  $raw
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

        $hpnYes = self::normalizeYesNo($raw['hpnYes'] ?? '');
        $hpnDetails = trim((string) ($raw['hpnDetails'] ?? ''));
        if ($hpnYes === true && mb_strlen($hpnDetails, 'UTF-8') > self::MAX_DETAILS_CHARS) {
            $fields['hpnDetails'] = 'tooLong';
        }

        $dmYes = self::normalizeYesNo($raw['dmYes'] ?? '');
        $dmDetails = trim((string) ($raw['dmDetails'] ?? ''));
        if ($dmYes === true && mb_strlen($dmDetails, 'UTF-8') > self::MAX_DETAILS_CHARS) {
            $fields['dmDetails'] = 'tooLong';
        }

        return [
            'fields' => $fields,
            'values' => [
                'medicalHistory' => $history === '' ? null : $history,
                'allergies' => $allergies === '' ? null : $allergies,
                'hpnYes' => $hpnYes,
                'hpnDetails' => $hpnYes === true && $hpnDetails !== '' ? $hpnDetails : null,
                'dmYes' => $dmYes,
                'dmDetails' => $dmYes === true && $dmDetails !== '' ? $dmDetails : null,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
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

        $values = [
            'visit_date' => $visitDate,
            'chief_complaint' => self::trimOrNull($raw['chiefComplaint'] ?? '', self::MAX_COMPLAINT_CHARS, 'chiefComplaint', $fields),
        ];

        // Referenced in the printed form's order: VA unaided, lensometer, AR,
        // aided VA, PD, add, IOP, fundus, assessment, visit notes.
        $map = [
            'vaUnaidedOd' => ['va_unaided_od', self::MAX_ACUITY_CHARS],
            'vaUnaidedOs' => ['va_unaided_os', self::MAX_ACUITY_CHARS],
            'lensometerOdSphere' => ['lensometer_od_sphere', self::MAX_REFRACTION_CHARS],
            'lensometerOdCylinder' => ['lensometer_od_cylinder', self::MAX_REFRACTION_CHARS],
            'lensometerOdAxis' => ['lensometer_od_axis', self::MAX_AXIS_CHARS],
            'lensometerOsSphere' => ['lensometer_os_sphere', self::MAX_REFRACTION_CHARS],
            'lensometerOsCylinder' => ['lensometer_os_cylinder', self::MAX_REFRACTION_CHARS],
            'lensometerOsAxis' => ['lensometer_os_axis', self::MAX_AXIS_CHARS],
            'arOdSphere' => ['ar_od_sphere', self::MAX_REFRACTION_CHARS],
            'arOdCylinder' => ['ar_od_cylinder', self::MAX_REFRACTION_CHARS],
            'arOdAxis' => ['ar_od_axis', self::MAX_AXIS_CHARS],
            'arOsSphere' => ['ar_os_sphere', self::MAX_REFRACTION_CHARS],
            'arOsCylinder' => ['ar_os_cylinder', self::MAX_REFRACTION_CHARS],
            'arOsAxis' => ['ar_os_axis', self::MAX_AXIS_CHARS],
            'aidedVaOd' => ['aided_va_od', self::MAX_ACUITY_CHARS],
            'aidedVaOs' => ['aided_va_os', self::MAX_ACUITY_CHARS],
            'pdMm' => ['pd_mm', self::MAX_PD_CHARS],
            'pdNearMm' => ['pd_near_mm', self::MAX_PD_CHARS],
            'addOd' => ['add_od', self::MAX_ACUITY_CHARS],
            'addOs' => ['add_os', self::MAX_ACUITY_CHARS],
            'iopOd' => ['iop_od', self::MAX_REFRACTION_CHARS],
            'iopOs' => ['iop_os', self::MAX_REFRACTION_CHARS],
            'fundusOd' => ['fundus_od', self::MAX_SHORT_CHARS],
            'fundusOs' => ['fundus_os', self::MAX_SHORT_CHARS],
            'extLidsOd' => ['ext_lids_od', self::MAX_SHORT_CHARS],
            'extLidsOs' => ['ext_lids_os', self::MAX_SHORT_CHARS],
            'extConjunctivaOd' => ['ext_conjunctiva_od', self::MAX_SHORT_CHARS],
            'extConjunctivaOs' => ['ext_conjunctiva_os', self::MAX_SHORT_CHARS],
            'extCorneaOd' => ['ext_cornea_od', self::MAX_SHORT_CHARS],
            'extCorneaOs' => ['ext_cornea_os', self::MAX_SHORT_CHARS],
            'extAcOd' => ['ext_ac_od', self::MAX_SHORT_CHARS],
            'extAcOs' => ['ext_ac_os', self::MAX_SHORT_CHARS],
            'extPupilOd' => ['ext_pupil_od', self::MAX_SHORT_CHARS],
            'extPupilOs' => ['ext_pupil_os', self::MAX_SHORT_CHARS],
            'extLensOd' => ['ext_lens_od', self::MAX_SHORT_CHARS],
            'extLensOs' => ['ext_lens_os', self::MAX_SHORT_CHARS],
            'assessment' => ['assessment', self::MAX_ASSESSMENT_CHARS],
            'notes' => ['notes', self::MAX_NOTE_CHARS],
        ];

        foreach ($map as $formKey => [$col, $max]) {
            $val = trim((string) ($raw[$formKey] ?? ''));
            if (mb_strlen($val, 'UTF-8') > $max) {
                $fields[$formKey] = 'tooLong';
            }
            $values[$col] = $val === '' ? null : $val;
        }

        // The original right/left-eye fields are kept for existing records,
        // the Excel importer and callers that still post them. They are only
        // written when actually present in the payload, so saving the new
        // form never wipes legacy data by omission. When a legacy value is
        // the only value supplied it also seeds its new-form counterpart.
        $legacyMap = [
            'rightEyeVisualAcuity' => ['right_eye_visual_acuity', self::MAX_ACUITY_CHARS, 'vaUnaidedOd'],
            'rightEyeSphere' => ['right_eye_sphere', self::MAX_REFRACTION_CHARS, 'arOdSphere'],
            'rightEyeCylinder' => ['right_eye_cylinder', self::MAX_REFRACTION_CHARS, 'arOdCylinder'],
            'rightEyeAxis' => ['right_eye_axis', self::MAX_AXIS_CHARS, 'arOdAxis'],
            'rightEyeIntraocularPressure' => ['right_eye_intraocular_pressure', self::MAX_REFRACTION_CHARS, 'iopOd'],
            'rightEyeFindings' => ['right_eye_findings', self::MAX_NOTE_CHARS, 'fundusOd'],
            'rightEyeDrugs' => ['right_eye_drugs', self::MAX_NOTE_CHARS, null],
            'leftEyeVisualAcuity' => ['left_eye_visual_acuity', self::MAX_ACUITY_CHARS, 'vaUnaidedOs'],
            'leftEyeSphere' => ['left_eye_sphere', self::MAX_REFRACTION_CHARS, 'arOsSphere'],
            'leftEyeCylinder' => ['left_eye_cylinder', self::MAX_REFRACTION_CHARS, 'arOsCylinder'],
            'leftEyeAxis' => ['left_eye_axis', self::MAX_AXIS_CHARS, 'arOsAxis'],
            'leftEyeIntraocularPressure' => ['left_eye_intraocular_pressure', self::MAX_REFRACTION_CHARS, 'iopOs'],
            'leftEyeFindings' => ['left_eye_findings', self::MAX_NOTE_CHARS, 'fundusOs'],
            'leftEyeDrugs' => ['left_eye_drugs', self::MAX_NOTE_CHARS, null],
        ];

        foreach ($legacyMap as $formKey => [$col, $max, $newKey]) {
            if (! array_key_exists($formKey, $raw)) {
                continue;
            }

            $val = trim((string) $raw[$formKey]);
            if (mb_strlen($val, 'UTF-8') > $max) {
                $fields[$formKey] = 'tooLong';
            }
            $value = $val === '' ? null : $val;
            $values[$col] = $value;

            if ($value !== null && $newKey !== null && ! array_key_exists($newKey, $raw)) {
                $values[$map[$newKey][0]] = $value;
            }
        }

        if (array_key_exists('rightEyeDrugs', $raw) || array_key_exists('leftEyeDrugs', $raw)) {
            $parts = [];
            foreach (['rightEyeDrugs' => 'OD', 'leftEyeDrugs' => 'OS'] as $key => $label) {
                if (array_key_exists($key, $raw)) {
                    $drugs = trim((string) $raw[$key]);
                    if ($drugs !== '') {
                        $parts[] = $label.': '.$drugs;
                    }
                }
            }
            if ($parts !== [] && ! array_key_exists('rxDrugs', $raw)) {
                $values['rx_drugs'] = implode("\n", $parts);
            }
        }

        return ['fields' => $fields, 'values' => $values];
    }

    private static function normalizeYesNo(string $v): ?bool
    {
        $v = strtolower(trim($v));
        if ($v === 'yes' || $v === '1' || $v === 'true') {
            return true;
        }
        if ($v === 'no' || $v === '0' || $v === 'false') {
            return false;
        }

        return null;
    }

    private static function trimOrNull(string $v, int $max, string $field, array &$fields): ?string
    {
        $t = trim($v);
        if (mb_strlen($t, 'UTF-8') > $max) {
            $fields[$field] = 'tooLong';
        }

        return $t === '' ? null : $t;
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
