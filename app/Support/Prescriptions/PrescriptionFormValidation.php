<?php

declare(strict_types=1);

namespace App\Support\Prescriptions;

use App\Models\PrescriptionForm;
use DateTimeImmutable;

/**
 * Validation for the patient forms entered on screen:
 *
 * - Rx Drugs   (prescription paper)
 * - Glasses    (eye prescription card)
 * - Sick Leave (free text)
 * - Ocular Motility Examination (screen-only, never printed)
 *
 * The returned values are exactly what is stored in `form_data` and used to
 * render the printable PDF. Nothing here reads the visit form: the doctor's
 * entries are the source of truth for the form.
 */
final class PrescriptionFormValidation
{
    public const MAX_TEXT_CHARS = 10000;

    public const MAX_DIAGNOSIS_CHARS = 2000;

    public const MAX_NAME_CHARS = 255;

    public const MAX_SHORT_CHARS = 64;

    public const MAX_FIELD_CHARS = 255;

    public const MAX_TREATMENT_LINES = 20;

    public const MAX_DRUG_NAME_CHARS = 120;

    public const MAX_STRENGTH_CHARS = 32;

    public const MAX_DOSAGE_FORM_CHARS = 32;

    public const MAX_DOSE_CHARS = 60;

    public const MAX_DURATION_CHARS = 60;

    public const MAX_QUANTITY_CHARS = 32;

    /** The lens options, in the printed card's three-column order. */
    public const LENS_OPTIONS = [
        'Photochromic', 'Reading Only', 'Bifocal', 'Glare Free',
        'Plastic', 'Progressive', 'Blue Cut', 'Hi-Index',
        'Separate', 'Scratch Resistant', 'Polarized', 'Full Time Wear',
    ];

    /** @var list<string> */
    private const LEGACY_LENS_OPTIONS = [
        'Blue Block Lens',
    ];

    /**
     * The six fields of one treatment line, in form/print order.
     *
     * @var array<string, int>
     */
    public const TREATMENT_FIELDS = [
        'drugName' => self::MAX_DRUG_NAME_CHARS,
        'strength' => self::MAX_STRENGTH_CHARS,
        'dosageForm' => self::MAX_DOSAGE_FORM_CHARS,
        'dose' => self::MAX_DOSE_CHARS,
        'duration' => self::MAX_DURATION_CHARS,
        'quantity' => self::MAX_QUANTITY_CHARS,
    ];

    /**
     * @param  array<string, mixed>  $raw
     * @return array{fields: array<string, string>, values: array<string, mixed>|null}
     */
    public static function validate(string $formType, array $raw): array
    {
        return match ($formType) {
            PrescriptionForm::TYPE_EYE_PRESCRIPTION_CARD => self::eyeCard($raw),
            PrescriptionForm::TYPE_SICK_LEAVE => self::sickLeave($raw),
            PrescriptionForm::TYPE_OCULAR_MOTILITY => self::ocularMotility($raw),
            default => self::prescriptionPaper($raw),
        };
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{fields: array<string, string>, values: array<string, mixed>|null}
     */
    private static function prescriptionPaper(array $raw): array
    {
        $fields = [];

        $date = trim((string) ($raw['date'] ?? ''));
        if (! self::isValidDate($date)) {
            $fields['date'] = 'invalidDate';
        }

        $values = [
            'date' => $date,
            'patientName' => self::text($raw['patientName'] ?? '', self::MAX_NAME_CHARS, 'patientName', $fields, true),
            'age' => self::text($raw['age'] ?? '', self::MAX_SHORT_CHARS, 'age', $fields),
            'sex' => self::text($raw['sex'] ?? '', 16, 'sex', $fields),
            'weight' => self::text($raw['weight'] ?? '', self::MAX_SHORT_CHARS, 'weight', $fields),
            'cardNo' => self::text($raw['cardNo'] ?? '', self::MAX_SHORT_CHARS, 'cardNo', $fields),
            'inpatient' => self::flag($raw['inpatient'] ?? false),
            'outpatient' => self::flag($raw['outpatient'] ?? false),
            'start' => self::flag($raw['start'] ?? false),
            'refill' => self::flag($raw['refill'] ?? false),
            'address' => self::text($raw['address'] ?? '', self::MAX_FIELD_CHARS, 'address', $fields),
            'region' => self::text($raw['region'] ?? '', self::MAX_FIELD_CHARS, 'region', $fields),
            'town' => self::text($raw['town'] ?? '', self::MAX_FIELD_CHARS, 'town', $fields),
            'woreda' => self::text($raw['woreda'] ?? '', self::MAX_FIELD_CHARS, 'woreda', $fields),
            'kebele' => self::text($raw['kebele'] ?? '', self::MAX_FIELD_CHARS, 'kebele', $fields),
            'houseNo' => self::text($raw['houseNo'] ?? '', self::MAX_FIELD_CHARS, 'houseNo', $fields),
            'telNo' => self::text($raw['telNo'] ?? '', self::MAX_FIELD_CHARS, 'telNo', $fields),
            'diagnosis' => self::text($raw['diagnosis'] ?? '', self::MAX_DIAGNOSIS_CHARS, 'diagnosis', $fields),
            'treatments' => self::treatments($raw['treatments'] ?? [], $fields),
        ];

        return ['fields' => $fields, 'values' => $fields === [] ? $values : null];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{fields: array<string, string>, values: array<string, mixed>|null}
     */
    private static function eyeCard(array $raw): array
    {
        $fields = [];

        $date = trim((string) ($raw['date'] ?? ''));
        if (! self::isValidDate($date)) {
            $fields['date'] = 'invalidDate';
        }

        $values = [
            'date' => $date,
            'cardNo' => self::text($raw['cardNo'] ?? '', self::MAX_SHORT_CHARS, 'cardNo', $fields),
            'patientName' => self::text($raw['patientName'] ?? '', self::MAX_NAME_CHARS, 'patientName', $fields, true),
            'age' => self::text($raw['age'] ?? '', self::MAX_SHORT_CHARS, 'age', $fields),
            'sex' => self::text($raw['sex'] ?? '', 16, 'sex', $fields),
        ];

        $rowKeys = ['Vision', 'Sph', 'Cyl', 'Axis', 'Va'];
        foreach (['Distant', 'Close'] as $row) {
            foreach (['od', 'os'] as $eye) {
                foreach ($rowKeys as $key) {
                    $name = $eye.$row.$key;
                    $values[$name] = self::text($raw[$name] ?? '', $key === 'Vision' ? 32 : 16, $name, $fields);
                }
            }
        }

        $values['distancePd'] = self::text($raw['distancePd'] ?? '', self::MAX_SHORT_CHARS, 'distancePd', $fields);
        $values['nearPd'] = self::text($raw['nearPd'] ?? '', self::MAX_SHORT_CHARS, 'nearPd', $fields);

        $selected = $raw['lensOptions'] ?? [];
        $options = [];
        if (is_array($selected)) {
            foreach ($selected as $option) {
                if (! is_string($option)) {
                    continue;
                }
                if ($option === 'Blue Block Lens') {
                    $option = 'Blue Cut';
                }
                if (in_array($option, self::LENS_OPTIONS, true)) {
                    $options[] = $option;
                }
            }
        }
        $values['lensOptions'] = array_values(array_unique($options));

        return ['fields' => $fields, 'values' => $fields === [] ? $values : null];
    }

    /**
     * The Ocular Motility Examination (pediatric/strabismus form). Screen-only:
     * the values are stored in `form_data` and shown on the visit; no PDF is
     * ever rendered from them. Field order follows the printed form.
     *
     * @param  array<string, mixed>  $raw
     * @return array{fields: array<string, string>, values: array<string, mixed>|null}
     */
    private static function ocularMotility(array $raw): array
    {
        $fields = [];

        $date = trim((string) ($raw['date'] ?? ''));
        if (! self::isValidDate($date)) {
            $fields['date'] = 'invalidDate';
        }

        $t = static function (string $key, int $max) use ($raw, &$fields): ?string {
            return self::text($raw[$key] ?? '', $max, $key, $fields);
        };
        $f = static function (string $key) use ($raw): bool {
            return self::flag($raw[$key] ?? false);
        };
        $choice = static function (string $key, array $allowed) use ($raw, &$fields): ?string {
            return self::choice($raw[$key] ?? '', $allowed, $key, $fields);
        };

        $values = [
            'date' => $date,
            'cc' => $t('cc', self::MAX_DIAGNOSIS_CHARS),
            'hpi' => $t('hpi', self::MAX_DIAGNOSIS_CHARS),
            'bwTerm' => $t('bwTerm', self::MAX_FIELD_CHARS),
            'allergies' => $t('allergies', self::MAX_DIAGNOSIS_CHARS),
            'meds' => $t('meds', self::MAX_DIAGNOSIS_CHARS),
            'amblyopiaTx' => $t('amblyopiaTx', self::MAX_DIAGNOSIS_CHARS),
            'md' => $t('md', self::MAX_FIELD_CHARS),
            'ccSecond' => $t('ccSecond', self::MAX_DIAGNOSIS_CHARS),
            'hpiSecond' => $t('hpiSecond', self::MAX_DIAGNOSIS_CHARS),
            'age' => $t('age', self::MAX_SHORT_CHARS),
            'rosHa' => $f('rosHa'),
            'rosNv' => $f('rosNv'),
            'rosPlusMinus' => $f('rosPlusMinus'),
            'rosSeeHpPaper' => $f('rosSeeHpPaper'),
            'rosDated' => $t('rosDated', self::MAX_SHORT_CHARS),
            'ctMri' => $t('ctMri', self::MAX_FIELD_CHARS),
            'pmh' => $t('pmh', self::MAX_DIAGNOSIS_CHARS),
            'sh' => $t('sh', self::MAX_DIAGNOSIS_CHARS),
            'fh' => $t('fh', self::MAX_DIAGNOSIS_CHARS),
            'refPcp' => $t('refPcp', self::MAX_FIELD_CHARS),
            'readReSphere' => $t('readReSphere', 16),
            'readReCylinder' => $t('readReCylinder', 16),
            'readReAxis' => $t('readReAxis', 8),
            'readLeSphere' => $t('readLeSphere', 16),
            'readLeCylinder' => $t('readLeCylinder', 16),
            'readLeAxis' => $t('readLeAxis', 8),
            'glassesAdd' => $t('glassesAdd', self::MAX_STRENGTH_CHARS),
            'copiedRe' => $t('copiedRe', self::MAX_SHORT_CHARS),
            'copiedLe' => $t('copiedLe', self::MAX_SHORT_CHARS),
            'prismRe' => $t('prismRe', self::MAX_SHORT_CHARS),
            'prismLe' => $t('prismLe', self::MAX_SHORT_CHARS),
            'visionSnellenRe' => $t('visionSnellenRe', self::MAX_STRENGTH_CHARS),
            'visionSnellenLe' => $t('visionSnellenLe', self::MAX_STRENGTH_CHARS),
            'visionCrowdedRe' => $t('visionCrowdedRe', self::MAX_STRENGTH_CHARS),
            'visionCrowdedLe' => $t('visionCrowdedLe', self::MAX_STRENGTH_CHARS),
            'visionScHotvRe' => $t('visionScHotvRe', self::MAX_STRENGTH_CHARS),
            'visionScHotvLe' => $t('visionScHotvLe', self::MAX_STRENGTH_CHARS),
            'visionScHotvBe' => $t('visionScHotvBe', self::MAX_STRENGTH_CHARS),
            'visionScAllenRe' => $t('visionScAllenRe', self::MAX_STRENGTH_CHARS),
            'visionScAllenLe' => $t('visionScAllenLe', self::MAX_STRENGTH_CHARS),
            'visionScAllenBe' => $t('visionScAllenBe', self::MAX_STRENGTH_CHARS),
            'visionCcRe' => $t('visionCcRe', self::MAX_STRENGTH_CHARS),
            'visionCcLe' => $t('visionCcLe', self::MAX_STRENGTH_CHARS),
            'visionCcBe' => $t('visionCcBe', self::MAX_STRENGTH_CHARS),
            'visionNearRe' => $t('visionNearRe', self::MAX_STRENGTH_CHARS),
            'visionNearLe' => $t('visionNearLe', self::MAX_STRENGTH_CHARS),
            'visionNearBe' => $t('visionNearBe', self::MAX_STRENGTH_CHARS),
            'fixFollowRe' => $choice('fixFollowRe', ['GOOD', 'FAIR', 'NO']),
            'fixFollowLe' => $choice('fixFollowLe', ['GOOD', 'FAIR', 'NO']),
            'stereoFly' => $choice('stereoFly', ['+', '-']),
            'stereoAnim' => $t('stereoAnim', self::MAX_STRENGTH_CHARS),
            'stereoDots' => $t('stereoDots', self::MAX_STRENGTH_CHARS),
            'w4dColorPlatesRe' => $t('w4dColorPlatesRe', self::MAX_FIELD_CHARS),
            'w4dColorPlatesLe' => $t('w4dColorPlatesLe', self::MAX_FIELD_CHARS),
            'fixationBoth' => $f('fixationBoth'),
            'fixationRe' => $f('fixationRe'),
            'fixationLe' => $f('fixationLe'),
            'fixationAlt' => $f('fixationAlt'),
            'headPosition' => $t('headPosition', self::MAX_FIELD_CHARS),
            'iopTonoApplRe' => $t('iopTonoApplRe', self::MAX_STRENGTH_CHARS),
            'iopTonoApplLe' => $t('iopTonoApplLe', self::MAX_STRENGTH_CHARS),
            'iopICareRe' => $t('iopICareRe', self::MAX_STRENGTH_CHARS),
            'iopICareLe' => $t('iopICareLe', self::MAX_STRENGTH_CHARS),
            'pupilsApplRe' => $t('pupilsApplRe', self::MAX_STRENGTH_CHARS),
            'pupilsApplLe' => $t('pupilsApplLe', self::MAX_STRENGTH_CHARS),
            'pupilsSizeRe' => $t('pupilsSizeRe', self::MAX_STRENGTH_CHARS),
            'pupilsSizeLe' => $t('pupilsSizeLe', self::MAX_STRENGTH_CHARS),
            'pupilsDk' => $t('pupilsDk', self::MAX_STRENGTH_CHARS),
            'rapd' => $choice('rapd', ['NO', 'RE', 'LE']),
            'nystagmus' => $choice('nystagmus', ['Y', 'N']),
            'jerk' => $t('jerk', self::MAX_FIELD_CHARS),
            'searching' => $t('searching', self::MAX_FIELD_CHARS),
            'pendular' => $t('pendular', self::MAX_FIELD_CHARS),
            'aox3' => $choice('aox3', ['Y', 'N']),
            'mood' => $t('mood', self::MAX_FIELD_CHARS),
            'sleLlRe' => $t('sleLlRe', self::MAX_FIELD_CHARS),
            'sleLlLe' => $t('sleLlLe', self::MAX_FIELD_CHARS),
            'sleCRe' => $t('sleCRe', self::MAX_FIELD_CHARS),
            'sleCLe' => $t('sleCLe', self::MAX_FIELD_CHARS),
            'sleKRe' => $t('sleKRe', self::MAX_FIELD_CHARS),
            'sleKLe' => $t('sleKLe', self::MAX_FIELD_CHARS),
            'sleAcRe' => $t('sleAcRe', self::MAX_FIELD_CHARS),
            'sleAcLe' => $t('sleAcLe', self::MAX_FIELD_CHARS),
            'sleIRe' => $t('sleIRe', self::MAX_FIELD_CHARS),
            'sleILe' => $t('sleILe', self::MAX_FIELD_CHARS),
            'sleLRe' => $t('sleLRe', self::MAX_FIELD_CHARS),
            'sleLLe' => $t('sleLLe', self::MAX_FIELD_CHARS),
            'externalRe' => $t('externalRe', self::MAX_FIELD_CHARS),
            'externalLe' => $t('externalLe', self::MAX_FIELD_CHARS),
            'versionsRe' => $t('versionsRe', self::MAX_FIELD_CHARS),
            'versionsLe' => $t('versionsLe', self::MAX_FIELD_CHARS),
            'versionsDiagram' => self::diagram($raw['versionsDiagram'] ?? '', 'versionsDiagram', $fields),
            'motilityDistCc' => $t('motilityDistCc', self::MAX_FIELD_CHARS),
            'motilityDistSc' => $t('motilityDistSc', self::MAX_FIELD_CHARS),
            'motilityNearCc' => $t('motilityNearCc', self::MAX_FIELD_CHARS),
            'motilityNearSc' => $t('motilityNearSc', self::MAX_FIELD_CHARS),
            'motilityNearCcAdd' => $t('motilityNearCcAdd', self::MAX_FIELD_CHARS),
            'motilityDiagram' => self::diagram($raw['motilityDiagram'] ?? '', 'motilityDiagram', $fields),
            'npa' => $t('npa', self::MAX_SHORT_CHARS),
            'npc' => $t('npc', self::MAX_SHORT_CHARS),
            'convergDist' => $t('convergDist', self::MAX_SHORT_CHARS),
            'dmr' => $t('dmr', self::MAX_SHORT_CHARS),
            'sensorimotor' => $f('sensorimotor'),
            'near' => $t('near', self::MAX_SHORT_CHARS),
            'pattern' => $choice('pattern', ['A', 'V', 'X']),
            'nearExamUnremarkable' => $f('nearExamUnremarkable'),
            'onRe' => $t('onRe', self::MAX_FIELD_CHARS),
            'onLe' => $t('onLe', self::MAX_FIELD_CHARS),
            'retinaRe' => $t('retinaRe', self::MAX_FIELD_CHARS),
            'retinaLe' => $t('retinaLe', self::MAX_FIELD_CHARS),
            'cdRe' => $t('cdRe', self::MAX_STRENGTH_CHARS),
            'cdLe' => $t('cdLe', self::MAX_STRENGTH_CHARS),
            'fundusReDiagram' => self::diagram($raw['fundusReDiagram'] ?? '', 'fundusReDiagram', $fields),
            'fundusLeDiagram' => self::diagram($raw['fundusLeDiagram'] ?? '', 'fundusLeDiagram', $fields),
            'timeC1' => $f('timeC1'),
            'timeM1' => $f('timeM1'),
            'timeN25' => $f('timeN25'),
            'timeCm' => $f('timeCm'),
            'examPrismRePlus' => $t('examPrismRePlus', 16),
            'examPrismReX' => $t('examPrismReX', 16),
            'examPrismReDegrees' => $t('examPrismReDegrees', 16),
            'examPrismLePlus' => $t('examPrismLePlus', 16),
            'examPrismLeX' => $t('examPrismLeX', 16),
            'examPrismLeDegrees' => $t('examPrismLeDegrees', 16),
            'impression' => $t('impression', 5000),
            'plan' => $t('plan', 5000),
            'cvf' => $t('cvf', self::MAX_FIELD_CHARS),
            'fu' => $t('fu', self::MAX_FIELD_CHARS),
            'photos' => $f('photos'),
            'oct' => $f('oct'),
            'vf' => $f('vf'),
            'scribedBy' => $t('scribedBy', self::MAX_FIELD_CHARS),
            'scribedForDr' => $t('scribedForDr', self::MAX_FIELD_CHARS),
            'examinedDr' => $t('examinedDr', self::MAX_FIELD_CHARS),
            'impressionByDr' => $t('impressionByDr', self::MAX_FIELD_CHARS),
        ];

        return ['fields' => $fields, 'values' => $fields === [] ? $values : null];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{fields: array<string, string>, values: array<string, mixed>|null}
     */
    private static function sickLeave(array $raw): array
    {
        $fields = [];

        $date = trim((string) ($raw['date'] ?? ''));
        if ($date === '' || ! self::isValidDate($date)) {
            $fields['date'] = $date === '' ? 'required' : 'invalidDate';
        }

        $fromDate = trim((string) ($raw['fromDate'] ?? ''));
        if ($fromDate === '' || ! self::isValidDate($fromDate)) {
            $fields['fromDate'] = $fromDate === '' ? 'required' : 'invalidDate';
        }

        $toDate = trim((string) ($raw['toDate'] ?? ''));
        if ($toDate === '' || ! self::isValidDate($toDate)) {
            $fields['toDate'] = $toDate === '' ? 'required' : 'invalidDate';
        }

        $diagnosis = self::text($raw['diagnosis'] ?? '', self::MAX_DIAGNOSIS_CHARS, 'diagnosis', $fields, true);
        $reason = self::text($raw['reason'] ?? '', self::MAX_TEXT_CHARS, 'reason', $fields, true);

        $patientName = self::text($raw['patientName'] ?? '', self::MAX_NAME_CHARS, 'patientName', $fields);
        $age = self::text($raw['age'] ?? '', self::MAX_SHORT_CHARS, 'age', $fields);
        $sex = self::text($raw['sex'] ?? '', 16, 'sex', $fields);
        $cardNo = self::text($raw['cardNo'] ?? '', self::MAX_SHORT_CHARS, 'cardNo', $fields);
        $text = self::text($raw['text'] ?? '', self::MAX_TEXT_CHARS, 'text', $fields);

        if ($fromDate !== '' && $toDate !== '' && self::isValidDate($fromDate) && self::isValidDate($toDate) && strcmp($toDate, $fromDate) < 0) {
            $fields['toDate'] = 'invalidDateRange';
        }

        return [
            'fields' => $fields,
            'values' => $fields === [] ? [
                'date' => $date,
                'patientName' => $patientName,
                'age' => $age,
                'sex' => $sex,
                'cardNo' => $cardNo,
                'diagnosis' => $diagnosis,
                'fromDate' => $fromDate,
                'toDate' => $toDate,
                'reason' => $reason,
                'text' => $text,
            ] : null,
        ];
    }

    /**
     * Normalize submitted treatment rows to a list of lines, or null when
     * there are none. Blank template rows are dropped; a partly filled line
     * must name the drug.
     *
     * @return list<array<string, string|null>>|null
     */
    private static function treatments(mixed $raw, array &$fields): ?array
    {
        if ($raw === null || $raw === '' || $raw === []) {
            return null;
        }

        if (! is_array($raw)) {
            $fields['treatments'] = 'required';

            return null;
        }

        $lines = [];

        foreach ($raw as $row) {
            if (! is_array($row)) {
                $fields['treatments'] = 'required';

                continue;
            }

            $line = [];
            $isEmpty = true;

            foreach (self::TREATMENT_FIELDS as $key => $max) {
                $value = $row[$key] ?? '';
                $value = is_scalar($value) ? trim((string) $value) : '';

                if (mb_strlen($value, 'UTF-8') > $max && ! isset($fields['treatments'])) {
                    $fields['treatments'] = 'tooLong';
                }

                $line[$key] = $value === '' ? null : $value;
                $isEmpty = $isEmpty && $value === '';
            }

            if ($isEmpty) {
                continue;
            }

            if ($line['drugName'] === null && ! isset($fields['treatments'])) {
                $fields['treatments'] = 'required';
            }

            $lines[] = $line;
        }

        if (count($lines) > self::MAX_TREATMENT_LINES && ! isset($fields['treatments'])) {
            $fields['treatments'] = 'tooMany';
        }

        return $lines === [] ? null : $lines;
    }

    private static function text(mixed $raw, int $max, string $field, array &$fields, bool $required = false): ?string
    {
        $value = is_scalar($raw) ? trim((string) $raw) : '';

        if ($required && $value === '') {
            $fields[$field] = 'required';
        }

        if (mb_strlen($value, 'UTF-8') > $max) {
            $fields[$field] = 'tooLong';
        }

        return $value === '' ? null : $value;
    }

    /**
     * A diagram's marks, stored as a JSON string (an array of point objects).
     * Empty means no marks; invalid JSON is rejected so a broken submission
     * never corrupts the saved drawing.
     */
    private static function diagram(mixed $raw, string $field, array &$fields): ?string
    {
        $value = is_scalar($raw) ? trim((string) $raw) : '';

        if ($value === '') {
            return null;
        }

        if (mb_strlen($value, 'UTF-8') > 10000) {
            $fields[$field] = 'tooLong';

            return null;
        }

        $decoded = json_decode($value, true);
        if (! is_array($decoded)) {
            $fields[$field] = 'invalid';

            return null;
        }

        return $value;
    }

    private static function flag(mixed $raw): bool
    {
        return $raw === true || $raw === '1' || $raw === 'true' || $raw === 'on';
    }

    /**
     * @param  list<string>  $allowed
     */
    private static function choice(mixed $raw, array $allowed, string $field, array &$fields): ?string
    {
        $value = is_scalar($raw) ? trim((string) $raw) : '';

        if ($value === '') {
            return null;
        }

        if (! in_array($value, $allowed, true)) {
            $fields[$field] = 'invalid';

            return null;
        }

        return $value;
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
