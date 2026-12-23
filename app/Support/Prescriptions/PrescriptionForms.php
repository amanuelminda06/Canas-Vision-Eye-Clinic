<?php

declare(strict_types=1);

namespace App\Support\Prescriptions;

use App\Support\Pdf\PdfWriter;

/**
 * Builds the three printable patient forms (eye prescription card,
 * prescription paper and sick-leave medical certificate) as self-contained
 * PDF byte strings.
 *
 * Signature lines are deliberately left blank: the doctor or the owner signs
 * the printed sheet by hand.
 *
 * The content is fixed by the clinic's printed forms: every label, column,
 * checkbox and protractor is placed on an absolute A4 grid. The look is a
 * branded letterhead (clinic logo on a soft brand panel with an eye motif,
 * Amharic + English clinic name, website, phones and address), small
 * letterspaced labels, hairline field rules and banded tables, closed by a
 * branded footer band carrying the physical address, website and phone
 * numbers on every form. Amharic runs use the embedded Ethiopic font;
 * Latin text uses the standard base fonts.
 */
final class PrescriptionForms
{
    private const PAGE_W = 595.28;

    private const PAGE_H = 841.89;

    /** Quiet page margin — the printed forms sit inside a wide white frame. */
    private const M = 46.0;

    /** Label tone and form-rule tone (black for B/W printing). */
    private const LABEL_GRAY = 0.0;

    private const FIELD_RULE = 0.0;

    private const GRID = 0.0;

    /** Header band fill behind table headings. */
    private const BAND = 0.88;

    /** Print-safe grayscale ramp (kept as brand slots for layout consistency). */
    private const BRAND_50 = [1.0, 1.0, 1.0];

    private const BRAND_500 = [0.2, 0.2, 0.2];

    private const BRAND_600 = [0.0, 0.0, 0.0];

    private const BRAND_800 = [0.15, 0.15, 0.15];

    private const BRAND_950 = [0.0, 0.0, 0.0];

    /** Used when the clinic_address setting is blank (the public-site address). */
    private const FALLBACK_ADDRESS = 'Kality Maseltegna Delta Building, 7th floor, Addis Ababa, Ethiopia';

    /** Used when the clinic_phone setting is blank (the seeded clinic numbers). */
    private const FALLBACK_PHONE = '+251 91 188 5275 / +251 91 187 6744';

    private const LABEL_TRACK = 0.7;

    /** The lens-option checkboxes, three columns of four. */
    public const LENS_OPTIONS = [
        ['Photochromic', 'Plastic', 'Separate'],
        ['Reading Only', 'Progressive', 'Scratch Resistant'],
        ['Bifocal', 'Blue Cut', 'Polarized'],
        ['Glare Free', 'Hi-Index', 'Full Time Wear'],
    ];

    private function fontPath(): string
    {
        return dirname(__DIR__, 3).'/resources/fonts/noto-sans-ethiopic-subset.ttf';
    }

    private function logoPath(): string
    {
        return dirname(__DIR__, 3).'/public/images/logo.png';
    }

    // ------------------------------------------------------------------
    // Form 1 — Eye prescription card
    // ------------------------------------------------------------------

    /** Eye prescription card (single page). */
    public function eyeCard(array $d): string
    {
        $w = PdfWriter::make();
        $w->embedFont($this->fontPath(), 'NotoSansEthiopic');

        $y = $this->letterhead($w, $d);

        // Date and card number sit in the top-right corner, as on the pad.
        $this->field($w, self::right() - 316.0, $y, 'Date', (string) ($d['date'] ?? ''), 150.0);
        $this->field($w, self::right() - 150.0, $y, 'Card No', (string) ($d['cardNo'] ?? ''), 150.0);
        $y -= 24.0;

        $this->field($w, self::left(), $y, 'Name', (string) ($d['name'] ?? ''), 308.0);
        $this->field($w, self::left() + 330.0, $y, 'Age', (string) ($d['age'] ?? ''), 68.0);
        $this->field($w, self::left() + 420.0, $y, 'Sex', (string) ($d['sex'] ?? ''), 79.0);
        $y -= 18.0;

        // ---- Protractors above the two eye columns ----
        $usable = self::usable();
        $labelW = 56.0;
        $colW = ($usable - $labelW) / 10.0;
        $tableX = self::left();
        $rightCx = $tableX + $labelW + 2.5 * $colW;
        $leftCx = $tableX + $labelW + 7.5 * $colW;

        $radius = 74.0;
        $baseY = $y - $radius - 18.0;
        $this->protractor($w, $rightCx, $baseY, $radius);
        $this->protractor($w, $leftCx, $baseY, $radius);

        // ---- Rx grid ----
        $top = $baseY - 16.0;
        $bottom = $this->eyeGrid($w, $tableX, $top, $usable, $labelW, $colW, $d);

        // ---- PD ----
        $y = $bottom - 26.0;
        $this->field($w, self::left(), $y, 'Distance PD', (string) ($d['distancePd'] ?? ''), 160.0, 'mm');
        $this->field($w, self::left() + 250.0, $y, 'Near PD', (string) ($d['nearPd'] ?? ''), 160.0, 'mm');

        // ---- Lens options: three columns of four ----
        $y -= 40.0;
        $box = 8.6;
        $pitch = 40.0;
        $columnX = [self::left(), self::left() + 172.0, self::left() + 344.0];
        $selectedLenses = is_array($d['lensOptions'] ?? null) ? $d['lensOptions'] : [];
        foreach (self::LENS_OPTIONS as $rowIndex => $row) {
            $rowY = $y - $rowIndex * $pitch;
            foreach ($row as $columnIndex => $label) {
                $checked = in_array($label, $selectedLenses, true)
                    || ($label === 'Blue Cut' && in_array('Blue Block Lens', $selectedLenses, true));
                $w->checkbox($columnX[$columnIndex], $rowY - 1.0, $box, $checked, 0.8, 0.0);
                $w->writeTextAt($label, $columnX[$columnIndex] + 14.0, $rowY + 1.6, 8.6, 'F1');
            }
        }

        // ---- Prescribed by / sign ----
        $this->field($w, self::left(), 196.0, 'Prescribed by', (string) ($d['prescribedBy'] ?? ''), 300.0);

        $signY = 130.0;
        $this->label($w, 'Sign', self::left(), $signY);
        $this->rule($w, self::left() + 62.0, $signY - 3.0, self::left() + 320.0, 0.5, self::FIELD_RULE);
        $this->signature($w, $d, self::left() + 66.0, $signY - 1.0, 240.0, 34.0);

        $this->footer($w, $d);

        return $w->output();
    }

    /**
     * The two-group Rx grid: RIGHT EYE / LEFT EYE, one column per measure.
     *
     * @return float the bottom edge of the grid
     */
    private function eyeGrid(PdfWriter $w, float $x, float $top, float $width, float $labelW, float $colW, array $d): float
    {
        $groupH = 20.0;
        $headH = 17.0;
        $rowH = 34.0;
        $rows = [$groupH, $headH, $rowH, $rowH];
        $height = array_sum($rows);
        $bottom = $top - $height;

        // Banded headings.
        $w->fillRect($x, $top - $groupH, $width, $groupH, self::BAND);
        $w->fillRect($x, $top - $groupH - $headH, $width, $headH, self::BAND);

        // Outer frame and horizontal rules.
        $w->rect($x, $bottom, $width, $height, 0.8, 0.0);
        $edge = $top - $groupH;
        $w->line($x, $edge, $x + $width, $edge, 0.7, self::GRID);
        $edge -= $headH;
        $w->line($x, $edge, $x + $width, $edge, 0.4, self::GRID);
        $edge -= $rowH;
        $w->line($x, $edge, $x + $width, $edge, 0.4, self::GRID);

        // Verticals: label column, the group divide, then each measure column.
        $w->line($x + $labelW, $top, $x + $labelW, $bottom, 0.7, self::GRID);
        $groupX = $x + $labelW + 5 * $colW;
        $w->line($groupX, $top, $groupX, $bottom, 0.8, 0.0);
        for ($i = 1; $i < 10; $i++) {
            if ($i === 5) {
                continue;
            }
            $cx = $x + $labelW + $i * $colW;
            $w->line($cx, $top, $cx, $bottom, 0.4, self::GRID);
        }

        // Group titles.
        $groupBaseline = $top - $groupH / 2.0 - 3.0;
        $w->writeTrackedTextAt('RIGHT EYE', $x + $labelW + 2.5 * $colW, $groupBaseline, 8.6, 1.5, 'F3', 'center');
        $w->writeTrackedTextAt('LEFT EYE', $x + $labelW + 7.5 * $colW, $groupBaseline, 8.6, 1.5, 'F3', 'center');

        // Measure labels.
        $headBaseline = $top - $groupH - $headH / 2.0 - 2.4;
        $measures = ['VISION', 'SPH', 'CYL', 'AXIS', 'VA'];
        foreach ([0, 5] as $groupOffset) {
            foreach ($measures as $i => $label) {
                $cx = $x + $labelW + ($groupOffset + $i + 0.5) * $colW;
                $w->writeTrackedTextAt($label, $cx, $headBaseline, 6.6, 0.7, 'F1', 'center');
            }
        }

        // Row labels and values.
        $data = [
            'Distant' => ['odDistantVision', 'odDistantSph', 'odDistantCyl', 'odDistantAxis', 'odDistantVa',
                'osDistantVision', 'osDistantSph', 'osDistantCyl', 'osDistantAxis', 'osDistantVa'],
            'Close' => ['odCloseVision', 'odCloseSph', 'odCloseCyl', 'odCloseAxis', 'odCloseVa',
                'osCloseVision', 'osCloseSph', 'osCloseCyl', 'osCloseAxis', 'osCloseVa'],
        ];

        $rowTop = $top - $groupH - $headH;
        foreach ($data as $label => $keys) {
            $baseline = $rowTop - $rowH / 2.0 - 3.2;
            $w->writeTrackedTextAt(mb_strtoupper($label), $x + 9.0, $baseline, 7.2, self::LABEL_TRACK, 'F1');
            foreach ($keys as $i => $key) {
                $value = trim((string) ($d[$key] ?? ''));
                if ($value === '') {
                    continue;
                }
                $cx = $x + $labelW + ($i + 0.5) * $colW;
                $w->writeTextAt($value, $cx, $baseline, 8.4, 'F1', 'center');
            }
            $rowTop -= $rowH;
        }

        return $bottom;
    }

    // ------------------------------------------------------------------
    // Form 2 — Prescription paper
    // ------------------------------------------------------------------

    /** Prescription paper (single page). */
    public function prescriptionPaper(array $d): string
    {
        $w = PdfWriter::make();
        $w->embedFont($this->fontPath(), 'NotoSansEthiopic');

        $y = $this->letterhead($w, $d);

        // Title with a short accent rule.
        $w->writeTrackedTextAt('PRESCRIPTION PAPER', self::cx(), $y, 14.5, 2.4, 'F3', 'center');
        $y -= 7.0;
        $this->rule($w, self::cx() - 86.0, $y, self::cx() + 86.0, 1.0, 0.0);
        $y -= 32.0;

        // Identity.
        $this->fieldsRow($w, $y, [
            ['Date', (string) ($d['date'] ?? ''), 1.0],
            ['Patient name', (string) ($d['patientName'] ?? ''), 1.75],
            ['Age', (string) ($d['age'] ?? ''), 0.45],
            ['Sex', (string) ($d['sex'] ?? ''), 0.55],
        ]);
        $y -= 24.0;

        // Weight + card number, with the admission checkboxes on the right.
        $this->field($w, self::left(), $y, 'Weight', (string) ($d['weight'] ?? ''), 96.0);
        $this->field($w, self::left() + 116.0, $y, 'Card No', (string) ($d['cardNo'] ?? ''), 120.0);
        $this->checkboxes($w, self::left() + 300.0, $y + 2.0, [
            [['Inpatient', (bool) ($d['inpatient'] ?? false)], ['Outpatient', (bool) ($d['outpatient'] ?? false)]],
            [['Start', (bool) ($d['start'] ?? false)], ['Refill', (bool) ($d['refill'] ?? false)]],
        ]);
        $y -= 24.0;

        // Address block.
        $this->fieldsRow($w, $y, [
            ['Address', (string) ($d['address'] ?? ''), 1.4],
            ['Region', (string) ($d['region'] ?? ''), 0.85],
            ['Town', (string) ($d['town'] ?? ''), 1.0],
        ]);
        $y -= 24.0;
        $this->fieldsRow($w, $y, [
            ['Woreda', (string) ($d['woreda'] ?? ''), 0.9],
            ['Kebele', (string) ($d['kebele'] ?? ''), 0.85],
            ['House No.', (string) ($d['houseNo'] ?? ''), 0.85],
            ['Tel. No.', (string) ($d['telNo'] ?? ''), 1.0],
        ]);
        $y -= 24.0;

        // Diagnosis.
        $this->field($w, self::left(), $y, 'Diagnosis (ICD Code No.)', (string) ($d['diagnosis'] ?? ''), self::usable());
        $y -= 32.0;

        // Treatment grid.
        $tableBottom = $this->treatmentGrid($w, self::left(), $y, self::usable(), $d);

        // Dispenser's line beside the total.
        $dispenserY = $tableBottom - 34.0;
        $this->label($w, "Dispenser's", self::right() - 150.0, $dispenserY);
        $this->rule($w, self::right() - 150.0, $dispenserY - 3.0, self::right(), 0.5, self::FIELD_RULE);

        // Prescriber's block, anchored near the foot of the page.
        $this->rule($w, self::left(), 232.0, self::right(), 0.4, 0.78);
        $this->label($w, "Prescriber's", self::left(), 220.0);
        $this->field($w, self::left(), 196.0, 'Full name', (string) ($d['prescriberName'] ?? ''), 330.0);
        $this->field($w, self::left(), 174.0, 'Qualification', (string) ($d['prescriberQualification'] ?? ''), 330.0);
        $this->field($w, self::left(), 152.0, 'Registration', (string) ($d['prescriberRegistration'] ?? ''), 330.0);

        $this->label($w, 'Signature', self::left(), 118.0);
        $this->rule($w, self::left() + 104.0, 115.0, self::left() + 340.0, 0.5, self::FIELD_RULE);
        $this->signature($w, $d, self::left() + 108.0, 117.0, 220.0, 34.0);

        // Side note, reading up the right edge as on the pad.
        $w->writeRotatedTextAt('see overleaf', self::right() + 9.0, 96.0, 90, 6.6, 'F1');

        $this->footer($w, $d);

        return $w->output();
    }

    // ------------------------------------------------------------------
    // Form 3 — Sick leave / medical certificate
    // ------------------------------------------------------------------

    /**
     * Medical certificate for sick leave (single page).
     *
     * The certificate is free text typed by the doctor. It deliberately does
     * not pull any patient or visit data — the clinic's letterhead, the
     * doctor's own words and the prescriber's signature are all that print.
     */
    public function sickLeave(array $d): string
    {
        $w = PdfWriter::make();
        $w->embedFont($this->fontPath(), 'NotoSansEthiopic');

        $y = $this->letterhead($w, $d);

        // Title with a short accent rule, as on the other two forms.
        $w->writeTrackedTextAt('MEDICAL CERTIFICATE', self::cx(), $y, 15.0, 2.6, 'F3', 'center');
        $y -= 7.0;
        $this->rule($w, self::cx() - 116.0, $y, self::cx() + 116.0, 1.0, 0.0);
        $y -= 15.0;
        $w->writeTrackedTextAt('SICK LEAVE / LEAVE OF ABSENCE', self::cx(), $y, 7.8, 1.5, 'F1', 'center', self::LABEL_GRAY);
        $y -= 28.0;

        $this->field($w, self::left(), $y, 'Date', (string) ($d['date'] ?? ''), 170.0);
        $y -= 22.0;
        $this->field($w, self::left(), $y, 'Patient name', (string) ($d['name'] ?? $d['patientName'] ?? ''), 320.0);
        $this->field($w, self::left() + 340.0, $y, 'Card No.', (string) ($d['cardNo'] ?? ''), 150.0);
        $y -= 22.0;
        $this->field($w, self::left(), $y, 'Age', (string) ($d['age'] ?? ''), 90.0);
        $this->field($w, self::left() + 120.0, $y, 'Sex', (string) ($d['sex'] ?? ''), 120.0);
        $y -= 22.0;
        $this->field($w, self::left(), $y, 'Diagnosis', (string) ($d['diagnosis'] ?? ''), 470.0);
        $y -= 22.0;
        $this->field($w, self::left(), $y, 'From', (string) ($d['fromDate'] ?? ''), 170.0);
        $this->field($w, self::left() + 220.0, $y, 'To', (string) ($d['toDate'] ?? ''), 170.0);
        $y -= 26.0;
        $this->label($w, 'Reason', self::left(), $y);
        $y -= 8.0;

        $reason = trim((string) ($d['reason'] ?? ''));
        $text = trim((string) ($d['text'] ?? ''));
        $body = $reason !== '' ? $reason : $text;
        $this->paragraph($w, $body, self::left(), $y, self::usable(), 10.2, 15.6);

        // Prescriber's block + signature, anchored near the foot of the page.
        $this->rule($w, self::left(), 232.0, self::right(), 0.4, 0.78);
        $this->label($w, 'Certified by', self::left(), 220.0);
        $this->field($w, self::left(), 196.0, 'Full name', (string) ($d['prescriberName'] ?? ''), 330.0);
        $this->field($w, self::left(), 174.0, 'Qualification', (string) ($d['prescriberQualification'] ?? ''), 330.0);
        $this->field($w, self::left(), 152.0, 'Registration', (string) ($d['prescriberRegistration'] ?? ''), 330.0);

        $this->label($w, 'Signature', self::left(), 118.0);
        $this->rule($w, self::left() + 104.0, 115.0, self::left() + 340.0, 0.5, self::FIELD_RULE);
        $this->signature($w, $d, self::left() + 108.0, 117.0, 220.0, 34.0);

        // Clinic stamp box, bottom right.
        $stampX = self::right() - 150.0;
        $w->rect($stampX, 96.0, 150.0, 110.0, 0.5, 0.60);
        $w->writeTrackedTextAt('CLINIC STAMP', $stampX + 75.0, 103.0, 6.2, 0.9, 'F1', 'center', 0.0);

        $this->footer($w, $d);

        return $w->output();
    }

    /**
     * The treatment grid: a wide treatment column and a price column split
     * into a narrow amount sub-column, with a total row across the bottom.
     *
     * Each registered treatment line (drug name, strength, dosage form, dose,
     * duration and quantity) prints on its own row of the treatment column;
     * the remaining rows stay blank for the dispenser's handwriting, as on
     * the pad. Long lines wrap inside their row, and a visit with many lines
     * shrinks the rows to fit above the prescriber's block instead of
     * overflowing the page.
     *
     * @return float the bottom edge of the grid
     */
    private function treatmentGrid(PdfWriter $w, float $x, float $top, float $width, array $d): float
    {
        $headerH = 34.0;
        $amountHeadH = 15.0;
        $rowH = 21.0;
        $blankRowsOnPad = 11;
        $totalH = 22.0;

        $leftW = round($width * 0.655, 2);
        $amountW = round($width * 0.135, 2);
        $priceW = round($width - $leftW - $amountW, 2);

        $xLeft = $x;
        $xPrice = $xLeft + $leftW;
        $xAmount = $xPrice + $priceW;
        $xRight = $x + $width;

        // One printed line per registered treatment.
        $texts = [];
        $treatments = $d['treatments'] ?? [];
        if (is_array($treatments)) {
            foreach ($treatments as $row) {
                $text = is_array($row) ? $this->treatmentText($row) : trim((string) $row);
                if ($text !== '') {
                    $texts[] = $text;
                }
            }
        }
        if ($texts === [] && ! empty($d['rxDrugs']) && is_string($d['rxDrugs'])) {
            foreach (preg_split('/\r\n|\r|\n|;/u', $d['rxDrugs']) ?: [] as $entry) {
                $entry = trim($entry);
                if ($entry !== '') {
                    $texts[] = $entry;
                }
            }
        }

        $fontSize = 8.4;
        $wrapped = array_map(
            fn (string $text): array => $this->wrapText($text, $leftW - 16.0, $fontSize),
            $texts,
        );
        $rowHeights = array_map(
            static fn (array $lines): float => max($rowH, count($lines) * 12.0 + 9.0),
            $wrapped,
        );
        $blankRows = max(0, $blankRowsOnPad - count($texts));
        $blankRowH = $rowH;
        $bodyH = array_sum($rowHeights) + $blankRows * $blankRowH;

        $padBodyH = $blankRowsOnPad * $rowH;
        if ($bodyH < $padBodyH) {
            $extraBlanks = (int) ceil(($padBodyH - $bodyH) / $rowH);
            $blankRows += $extraBlanks;
            $bodyH += $extraBlanks * $rowH;
        }

        // The grid must stop above the prescriber's block (rule at y=232).
        $availableBodyH = $top - $headerH - $amountHeadH - $totalH - 238.0;
        if ($bodyH > $availableBodyH && $texts !== []) {
            $scale = $availableBodyH / $bodyH;
            $scaledMinRowH = ($rowHeights === [] ? $blankRowH : min($rowHeights)) * $scale;

            if ($scaledMinRowH >= 15.0) {
                // Shrink every row proportionally; the text keeps its size.
                $rowHeights = array_map(static fn (float $h): float => $h * $scale, $rowHeights);
                $blankRowH *= $scale;
                $bodyH = $availableBodyH;
            } else {
                // Many lines: one ellipsized line per row at a smaller size.
                $fontSize = 7.2;
                $wrapped = array_map(
                    fn (string $text): array => [$this->ellipsizeLine($text, $leftW - 16.0, $fontSize)],
                    $texts,
                );
                $bodyRows = max($blankRowsOnPad, count($texts));
                $blankRowH = min($rowH, $availableBodyH / $bodyRows);
                $rowHeights = array_fill(0, count($texts), $blankRowH);
                $blankRows = $bodyRows - count($texts);
                $bodyH = $blankRowH * $bodyRows;
                if ($blankRowH < 15.0) {
                    $fontSize = 6.8;
                }
            }
        }

        $bodyTop = $top - $headerH - $amountHeadH;
        $bodyBottom = $bodyTop - $bodyH;
        $bottom = $bodyBottom - $totalH;

        // Headings.
        $w->fillRect($xLeft, $top - $headerH, $width, $headerH, self::BAND);
        $w->fillRect($xPrice, $top - $headerH - $amountHeadH, $priceW + $amountW, $amountHeadH, self::BAND);
        $w->fillRect($xLeft, $bodyBottom - $totalH, $width, $totalH, self::BAND);

        $w->writeTextAt('Treatment given (Drug name, strength, dosage', $xLeft + 8.0, $top - 14.0, 7.6, 'F1');
        $w->writeTextAt('form, dose, duration & quantity)', $xLeft + 8.0, $top - 25.0, 7.6, 'F1');
        $w->writeTextAt('Price of each item', $xPrice + 8.0, $top - 14.0, 7.6, 'F1');
        $w->writeTextAt("(for dispenser's use only)", $xPrice + 8.0, $top - 25.0, 7.6, 'F1');
        $w->writeTrackedTextAt('AMOUNT', $xAmount + $amountW / 2.0, $top - $headerH - 10.4, 6.4, 0.6, 'F1', 'center', self::LABEL_GRAY);

        // Frame + rows.
        $w->rect($xLeft, $bottom, $width, $top - $bottom, 0.8, 0.0);
        $w->line($xLeft, $top - $headerH, $xRight, $top - $headerH, 0.7, self::GRID);
        $w->line($xPrice, $top - $headerH, $xPrice, $bottom, 0.7, 0.0);
        $w->line($xPrice, $top - $headerH - $amountHeadH, $xRight, $top - $headerH - $amountHeadH, 0.4, self::GRID);
        $w->line($xAmount, $top - $headerH, $xAmount, $bodyBottom, 0.5, self::GRID);
        $w->line($xLeft, $bodyBottom, $xRight, $bodyBottom, 0.7, self::GRID);

        $allHeights = array_merge($rowHeights, array_fill(0, $blankRows, $blankRowH));
        $cursor = $bodyTop;
        foreach ($allHeights as $index => $height) {
            if (isset($wrapped[$index])) {
                $lines = $wrapped[$index];
                $baseline = $cursor - $height / 2.0 + (count($lines) - 1) * 6.0 - $fontSize * 0.35;
                foreach ($lines as $line) {
                    $w->writeMixedTextAt($line, $xLeft + 8.0, $baseline, $fontSize, 'F1');
                    $baseline -= 12.0;
                }
            }
            $cursor -= $height;
            if ($index < count($allHeights) - 1) {
                $w->line($xLeft, $cursor, $xRight, $cursor, 0.4, self::GRID);
            }
        }

        // Total row.
        $totalBaseline = $bodyBottom - $totalH / 2.0 - 2.8;
        $w->writeTrackedTextAt('TOTAL', $xPrice - 10.0, $totalBaseline, 7.4, 1.0, 'F3', 'right');
        $w->line($xAmount, $bodyBottom, $xAmount, $bottom, 0.5, self::GRID);

        return $bottom;
    }

    /**
     * One treatment line as printed text: "Timolol 0.5% (eye drops) · 1 drop
     * twice daily · 4 weeks · Qty 1". Empty fields are simply left out.
     *
     * @param  array<string, mixed>  $row
     */
    private function treatmentText(array $row): string
    {
        $part = static fn (string $key): string => trim((string) ($row[$key] ?? ''));

        $head = trim($part('drugName').' '.$part('strength'));
        if ($part('dosageForm') !== '') {
            $head .= ($head === '' ? '' : ' ').'('.$part('dosageForm').')';
        }

        $quantity = $part('quantity');
        $parts = array_values(array_filter([
            $head,
            $part('dose'),
            $part('duration'),
            $quantity === '' ? '' : 'Qty '.$quantity,
        ], static fn (string $value): bool => $value !== ''));

        return implode(' · ', $parts);
    }

    /**
     * Wrap text to a character budget for the given width, hard-splitting
     * words that are longer than a whole line. Returns one string per line.
     *
     * @return list<string>
     */
    private function wrapText(string $text, float $width, float $size): array
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        if ($text === '') {
            return [];
        }

        $maxChars = max(1, (int) floor($width / (0.55 * $size)));
        $lines = [];
        $current = '';

        foreach (preg_split('/\s+/u', $text) ?: [] as $word) {
            $candidate = $current === '' ? $word : $current.' '.$word;

            if (mb_strlen($candidate) <= $maxChars) {
                $current = $candidate;

                continue;
            }

            if ($current !== '') {
                $lines[] = $current;
            }

            while (mb_strlen($word) > $maxChars) {
                $lines[] = mb_substr($word, 0, $maxChars);
                $word = mb_substr($word, $maxChars);
            }

            $current = $word;
        }

        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines;
    }

    /** Shorten text to a single line that fits the width, marked with "...". */
    private function ellipsizeLine(string $text, float $width, float $size): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        $maxChars = max(4, (int) floor($width / (0.55 * $size)));

        return mb_strlen($text) <= $maxChars
            ? $text
            : rtrim(mb_substr($text, 0, $maxChars - 3)).'...';
    }

    // ------------------------------------------------------------------
    // Shared letterhead + field furniture
    // ------------------------------------------------------------------

    /**
     * Branded clinic header shared by the three forms: the clinic logo and
     * an eye motif on a soft brand panel, the Amharic and English names, the
     * website in brand orange, then the phone numbers and physical address.
     */
    private function letterhead(PdfWriter $w, array $d): float
    {
        $panelBottom = 742.0;
        $panelH = 54.0;

        $w->fillRectColor(self::left(), $panelBottom, self::usable(), $panelH, ...self::BRAND_50);

        // Clinic logo at the left of the panel (skipped silently if the
        // asset is unavailable — a missing logo must never block printing).
        $textX = self::left() + 8.0;
        $logoPath = $this->logoPath();
        if (is_file($logoPath)) {
            try {
                $logo = $w->embedImage((string) file_get_contents($logoPath));
                $size = $w->imageSize($logo);
                $logoH = 46.0;
                $logoW = $logoH * $size['width'] / max(1, $size['height']);
                $logoX = self::left() + 8.0;
                $w->drawImage($logo, $logoX, $panelBottom + 4.0, $logoW, $logoH);
                $textX = $logoX + $logoW + 16.0;
            } catch (\Throwable) {
                $textX = self::left() + 8.0;
            }
        }
        $w->writeMixedTextAt(
            (string) ($d['clinicNameAm'] ?? ''),
            $textX,
            779.0,
            14.5,
            'F1',
        );
        $w->writeTrackedTextAt(
            mb_strtoupper((string) ($d['clinicNameEn'] ?? '')),
            $textX,
            758.0,
            12.0,
            2.2,
            'F3',
        );
        $website = trim((string) ($d['clinicWebsite'] ?? ''));
        if ($website !== '') {
            $w->writeTrackedTextAt(
                $website,
                $textX,
                745.0,
                7.6,
                0.8,
                'F3',
                'left',
                0.0,
                self::BRAND_600,
            );
        }

        $this->eyeMotif($w, self::right() - 38.0, 769.0);

        $w->lineColor(self::left(), $panelBottom, self::right(), $panelBottom, 1.6, ...self::BRAND_600);

        $y = $panelBottom - 14.0;
        $w->writeTextAt($this->clinicPhone($d), self::left(), $y, 7.8, 'F1');
        $w->writeMixedTextAt($this->clinicAddress($d), self::right(), $y, 7.8, 'F1', 'right');

        $y -= 8.0;
        $w->line(self::left(), $y, self::right(), $y, 0.5, 0.0);

        return $y - 24.0;
    }

    /**
     * Branded footer band shared by the three forms: the physical address,
     * the website and the phone numbers in white on the deep brand band.
     */
    private function footer(PdfWriter $w, array $d): void
    {
        $bandY = 42.0;
        $bandH = 36.0;

        $w->fillRectColor(self::left(), $bandY, self::usable(), $bandH, ...self::BRAND_800);
        $w->fillRectColor(self::left(), $bandY + $bandH, self::usable(), 2.5, ...self::BRAND_500);

        $items = array_values(array_filter([
            $this->clinicAddress($d),
            trim((string) ($d['clinicWebsite'] ?? '')),
            $this->clinicPhone($d),
        ], static fn (string $item): bool => $item !== ''));

        $size = 7.8;
        $widths = array_map(fn (string $item): float => $w->textWidth($item, $size, 'F1'), $items);
        $total = array_sum($widths);
        $minGap = 14.0;

        if (count($items) === 3 && $total + $minGap * 2.0 > self::usable()) {
            $addressSpace = self::usable() - $widths[1] - $widths[2] - $minGap * 2.0;
            $items[0] = $this->ellipsizeLine($items[0], max(40.0, $addressSpace), $size);
            $widths[0] = $w->textWidth($items[0], $size, 'F1');
            $total = array_sum($widths);
        }

        $gap = max(8.0, (self::usable() - $total) / max(1, count($items) - 1));
        $x = self::left();
        foreach ($items as $index => $item) {
            if ($index === 0) {
                // The address may be Ethiopic; the rest are plain Latin.
                $w->writeMixedTextAt($item, $x, $bandY + 13.0, $size, 'F1', 'left', 1.0);
            } else {
                $w->writeTextAt($item, $x, $bandY + 13.0, $size, 'F1', 'left', 1.0);
            }
            $x += $widths[$index] + $gap;
        }
    }

    /** A simple almond eye with iris, pupil and highlight, in brand tones. */
    private function eyeMotif(PdfWriter $w, float $cx, float $cy): void
    {
        $halfW = 30.0;
        $halfH = 11.0;
        $outline = [];

        for ($i = 0; $i <= 24; $i++) {
            $theta = M_PI - M_PI * $i / 24.0;
            $outline[] = [$cx + $halfW * cos($theta), $cy + $halfH * sin($theta)];
        }
        for ($i = 1; $i < 24; $i++) {
            $theta = M_PI * $i / 24.0;
            $outline[] = [$cx + $halfW * cos($theta), $cy - $halfH * sin($theta)];
        }

        $w->polylineColor($outline, 1.4, ...self::BRAND_600);
        $w->fillPolygonColor(self::circlePoints($cx, $cy, 7.5), ...self::BRAND_500);
        $w->fillPolygonColor(self::circlePoints($cx, $cy, 3.0), ...self::BRAND_950);
        $w->fillPolygonColor(self::circlePoints($cx - 2.5, $cy + 2.5, 1.5), 1.0, 1.0, 1.0);
    }

    /**
     * Points around a circle, for filled discs drawn as polygons.
     *
     * @return list<array{0: float, 1: float}>
     */
    private static function circlePoints(float $cx, float $cy, float $r, int $steps = 28): array
    {
        $points = [];
        for ($i = 0; $i < $steps; $i++) {
            $theta = 2.0 * M_PI * $i / $steps;
            $points[] = [$cx + $r * cos($theta), $cy + $r * sin($theta)];
        }

        return $points;
    }

    /** Phone numbers for the header/footer, with the seeded numbers as fallback. */
    private function clinicPhone(array $d): string
    {
        $phone = trim((string) ($d['clinicPhone'] ?? ''));

        return $phone !== '' ? $phone : self::FALLBACK_PHONE;
    }

    /** Physical address for the header/footer, with the public-site address as fallback. */
    private function clinicAddress(array $d): string
    {
        $address = trim((string) ($d['clinicAddress'] ?? ''));

        return $address !== '' ? $address : self::FALLBACK_ADDRESS;
    }

    /** A designed field: tiny letterspaced label, value, boxed for B/W printing. */
    private function field(
        PdfWriter $w,
        float $x,
        float $y,
        string $label,
        string $value,
        float $width,
        string $suffix = '',
    ): void {
        $this->label($w, $label, $x, $y);

        $labelW = $w->trackedWidth(mb_strtoupper($label), 6.8, self::LABEL_TRACK);
        $fieldX = $x + $labelW + 10.0;
        $fieldEnd = $suffix === '' ? $x + $width : $x + $width - 22.0;
        $boxH = 14.0;
        $boxBottom = $y - 4.5;

        $w->rect($fieldX, $boxBottom, $fieldEnd - $fieldX, $boxH, 0.7, 0.0);

        if ($value !== '') {
            $w->writeTextAt($value, $fieldX + 3.0, $y + 0.4, 8.8, 'F1');
        }
        if ($suffix !== '') {
            $w->writeTextAt($suffix, $x + $width, $y + 0.4, 7.4, 'F1', 'right');
        }
    }

    /** Lay several fields across one line, splitting the width by weight. */
    private function fieldsRow(PdfWriter $w, float $y, array $fields, float $gap = 16.0): void
    {
        $weights = array_map(fn (array $f): float => (float) $f[2], $fields);
        $available = self::usable() - $gap * (count($fields) - 1);
        $total = max(0.001, array_sum($weights));

        $x = self::left();
        foreach ($fields as $field) {
            $width = $available * ((float) $field[2] / $total);
            $this->field($w, $x, $y, (string) $field[0], (string) $field[1], $width);
            $x += $width + $gap;
        }
    }

    /** A small letterspaced caption in the label tone. */
    private function label(PdfWriter $w, string $text, float $x, float $y, float $size = 6.8): void
    {
        $w->writeTrackedTextAt(mb_strtoupper($text), $x, $y, $size, self::LABEL_TRACK, 'F1', 'left', self::LABEL_GRAY);
    }

    private function checkboxes(PdfWriter $w, float $x, float $y, array $rows, float $columnGap = 78.0, float $rowGap = 16.0): void
    {
        $box = 8.4;
        foreach ($rows as $rowIndex => $row) {
            foreach ($row as $columnIndex => $item) {
                $text = is_array($item) ? (string) $item[0] : (string) $item;
                $checked = is_array($item) ? (bool) ($item[1] ?? false) : false;
                $bx = $x + $columnIndex * $columnGap;
                $by = $y - $rowIndex * $rowGap;
                $w->checkbox($bx, $by - 1.0, $box, $checked, 0.8, 0.0);
                $w->writeTextAt($text, $bx + $box + 5.0, $by + 1.6, 8.2, 'F1');
            }
        }
    }

    /**
     * Draw the doctor's uploaded signature above a signature rule. A missing
     * or unreadable image leaves the line blank; it never blocks printing.
     */
    private function signature(PdfWriter $w, array $d, float $x, float $y, float $maxWidth, float $maxHeight): void
    {
        $bytes = $d['signatureImage'] ?? null;
        if (! is_string($bytes) || $bytes === '') {
            return;
        }

        try {
            $name = $w->embedImage($bytes);
            $size = $w->imageSize($name);
            $ratio = $size['height'] > 0 ? $size['width'] / $size['height'] : 1.0;
            $height = min($maxHeight, $maxWidth / max(0.01, $ratio));
            $width = $height * $ratio;
            if ($width > $maxWidth) {
                $width = $maxWidth;
                $height = $width / max(0.01, $ratio);
            }
            $w->drawImage($name, $x, $y, $width, $height);
        } catch (\Throwable) {
            // Fall through without a signature.
        }
    }

    /** Semicircular protractor: 0-180 scale, 90 at the top, numbered every 10 degrees. */
    private function protractor(PdfWriter $w, float $cx, float $baseY, float $r): void
    {
        $hub = $r * 0.40;

        // Arc.
        $arc = [];
        for ($deg = 180; $deg >= 0; $deg--) {
            $arc[] = self::polar($cx, $baseY, $r, $deg);
        }
        $w->polyline($arc, 0.8, 0.0);

        // Hub arc and the baseline either side of it.
        $hubArc = [];
        for ($deg = 180; $deg >= 0; $deg -= 3) {
            $hubArc[] = self::polar($cx, $baseY, $hub, $deg);
        }
        $w->polyline($hubArc, 0.5, 0.0);
        $w->line($cx - $r - 3.0, $baseY, $cx - $hub, $baseY, 0.7, 0.0);
        $w->line($cx + $hub, $baseY, $cx + $r + 3.0, $baseY, 0.7, 0.0);

        // Fan lines every 10 degrees, from the hub out to the number ring.
        for ($deg = 0; $deg <= 180; $deg += 10) {
            [$ix, $iy] = self::polar($cx, $baseY, $hub, $deg);
            [$ox, $oy] = self::polar($cx, $baseY, $r - 26.0, $deg);
            $w->line($ix, $iy, $ox, $oy, 0.4, 0.0);
        }

        // Tick band just inside the arc.
        for ($deg = 0; $deg <= 180; $deg++) {
            $length = $deg % 10 === 0 ? 6.0 : ($deg % 5 === 0 ? 3.8 : 2.2);
            [$ax, $ay] = self::polar($cx, $baseY, $r, $deg);
            [$bx, $by] = self::polar($cx, $baseY, $r - $length, $deg);
            $w->line($ax, $ay, $bx, $by, $deg % 10 === 0 ? 0.45 : 0.3, 0.0);
        }

        // Numbers every 10 degrees, upright so they stay crisp at print size.
        for ($deg = 0; $deg <= 180; $deg += 10) {
            [$nx, $ny] = self::polar($cx, $baseY, $r - 15.0, $deg);
            $ny = max($ny, $baseY + 6.0);
            $w->writeTextAt((string) $deg, $nx, $ny - 1.75, 5.0, 'F1', 'center');
        }
    }

    /** Write a wrapped paragraph, mixed Latin/Ethiopic, and return the next baseline. */
    private function paragraph(PdfWriter $w, string $text, float $x, float $y, float $width, float $size = 9.8, float $lineHeight = 14.0): float
    {
        foreach ($this->wrapText($text, $width, $size) as $line) {
            $w->writeMixedTextAt($line, $x, $y, $size, 'F1');
            $y -= $lineHeight;
        }

        return $y;
    }

    private function rule(PdfWriter $w, float $x1, float $y, float $x2, float $width, float $gray): void
    {
        $w->line($x1, $y, $x2, $y, $width, $gray);
    }

    /** @return array{0: float, 1: float} */
    private static function polar(float $cx, float $baseY, float $r, float $deg): array
    {
        $rad = deg2rad($deg);

        return [$cx + $r * cos($rad), $baseY + $r * sin($rad)];
    }

    private static function usable(): float
    {
        return self::PAGE_W - 2 * self::M;
    }

    private static function left(): float
    {
        return self::M;
    }

    private static function right(): float
    {
        return self::PAGE_W - self::M;
    }

    private static function cx(): float
    {
        return self::PAGE_W / 2.0;
    }
}
