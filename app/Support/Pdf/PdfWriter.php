<?php

declare(strict_types=1);

namespace App\Support\Pdf;

/**
 * A tiny, dependency-free PDF writer.
 *
 * It produces a valid PDF 1.4 document using only the standard 14 fonts
 * (Helvetica for prose, Courier for tabular rows so columns line up). It is
 * deliberately small: no images, no Unicode embedding — callers pass text that
 * the base fonts can render (Latin-1). This keeps the clinic's PDF exports
 * working on the Plesk host with no Composer/Node dependency and no native
 * extension beyond ext-pdo_mysql.
 *
 * The class is pure string/array logic and is unit-tested without a database.
 */
final class PdfWriter
{
    private const PAGE_WIDTH = 595.28;

    private const PAGE_HEIGHT = 841.89;

    private const MARGIN = 40.0;

    /** @var list<array{lines: list<string>}> */
    private array $pages = [];

    private float $y = 0.0;

    private function __construct()
    {
        $this->addPage();
    }

    public static function make(): self
    {
        return new self;
    }

    public function addPage(): void
    {
        $this->pages[] = ['lines' => []];
        $this->y = self::PAGE_HEIGHT - self::MARGIN;
    }

    private function usableWidth(): float
    {
        return self::PAGE_WIDTH - 2 * self::MARGIN;
    }

    /** Approximate advance width of a single glyph for the base fonts. */
    private static function charWidth(string $font, float $size): float
    {
        return $font === 'F2' ? 0.6 * $size : 0.52 * $size;
    }

    /** Hard-wrap a single logical line to a character budget. */
    private function wrap(string $text, string $font, float $size, float $width): array
    {
        $maxChars = max(1, (int) floor($width / self::charWidth($font, $size)));

        if (mb_strlen($text) <= $maxChars) {
            return [$text];
        }

        $words = preg_split('/\s+/', trim($text)) ?: [];
        $lines = [];
        $current = '';

        foreach ($words as $word) {
            $candidate = $current === '' ? $word : $current.' '.$word;

            if (mb_strlen($candidate) <= $maxChars) {
                $current = $candidate;

                continue;
            }

            if ($current !== '') {
                $lines[] = $current;
                $current = '';
            }

            // A single word longer than the budget is hard-split.
            while (mb_strlen($word) > $maxChars) {
                $lines[] = mb_substr($word, 0, $maxChars);
                $word = mb_substr($word, $maxChars);
            }

            $current = $word;
        }

        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines === [] ? [''] : $lines;
    }

    /**
     * Write a wrapped paragraph, advancing the cursor and breaking pages.
     */
    public function writeText(string $text, float $size = 10.0, string $font = 'F1', float $gap = 4.0): void
    {
        $lineHeight = $size * 1.35;

        foreach ($this->wrap($text, $font, $size, $this->usableWidth()) as $line) {
            if ($this->y - $lineHeight < self::MARGIN) {
                $this->addPage();
            }

            $this->pages[array_key_last($this->pages)]['lines'][] = $this->textOp($line, $size, $font, self::MARGIN, $this->y);
            $this->y -= $lineHeight;
        }

        $this->y -= $gap;
    }

    public function writeHeading(string $text, float $size = 15.0): void
    {
        $this->y -= 6.0;
        $this->writeText($text, $size, 'F1', 6.0);
    }

    public function writeSpacer(float $height = 8.0): void
    {
        $this->y -= $height;

        if ($this->y < self::MARGIN) {
            $this->addPage();
        }
    }

    /**
     * Render a table. `$weights` are relative column widths (default equal).
     *
     * @param  list<string>  $columns
     * @param  list<list<string>>  $rows
     * @param  list<int>|null  $weights
     */
    public function writeTable(array $columns, array $rows, ?array $weights = null, float $size = 8.5): void
    {
        $count = count($columns);
        $weights ??= array_fill(0, $count, 1);

        $totalWeight = max(1, array_sum($weights));
        $usable = $this->usableWidth();
        $colWidths = [];

        foreach ($weights as $i => $weight) {
            $colWidths[$i] = $usable * ($weight / $totalWeight);
        }

        $lineHeight = $size * 1.35;

        $renderRow = function (array $cells, bool $header) use ($colWidths, $size, $lineHeight, &$renderRow): void {
            $wrapped = [];

            foreach ($cells as $i => $cell) {
                $wrapped[$i] = $this->wrap((string) $cell, 'F2', $size, $colWidths[$i] - 4.0);
            }

            $rowLines = max(array_map('count', $wrapped));
            $rowHeight = $rowLines * $lineHeight;

            if ($this->y - $rowHeight < self::MARGIN) {
                $this->addPage();
            }

            for ($line = 0; $line < $rowLines; $line++) {
                $x = self::MARGIN;

                foreach ($wrapped as $i => $cellLines) {
                    $font = $header ? 'F1' : 'F2';
                    $text = $cellLines[$line] ?? '';
                    $this->pages[array_key_last($this->pages)]['lines'][] = $this->textOp($text, $size, $font, $x + 2.0, $this->y);
                    $x += $colWidths[$i];
                }

                $this->y -= $lineHeight;
            }

            if ($header) {
                $this->pages[array_key_last($this->pages)]['lines'][] = $this->ruleOp($this->y + $lineHeight / 2.0 - 2.0);
                $this->y -= 2.0;
            }
        };

        $renderRow($columns, true);

        foreach ($rows as $row) {
            $renderRow(array_values($row), false);
        }

        $this->y -= 6.0;
    }

    private function escape(string $text): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }

    private function textOp(string $text, float $size, string $font, float $x, float $y): string
    {
        return sprintf(
            'BT /%s %.2f Tf 1 0 0 1 %.2f %.2f Tm (%s) Tj ET',
            $font,
            $size,
            $x,
            $y,
            $this->escape($text),
        );
    }

    private function ruleOp(float $y): string
    {
        return sprintf(
            '%.2f %.2f m %.2f %.2f l S',
            self::MARGIN,
            $y,
            self::PAGE_WIDTH - self::MARGIN,
            $y,
        );
    }

    /** Render the whole document to a PDF byte string. */
    public function output(): string
    {
        $objects = [];

        // 1 catalog, 2 pages, 3 Helvetica, 4 Courier.
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>';

        $pageObjNums = [];
        $nextObj = 5;

        foreach ($this->pages as $page) {
            $contentNum = $nextObj++;
            $pageNum = $nextObj++;
            $pageObjNums[] = $pageNum;

            $stream = implode("\n", $page['lines']);
            $objects[$contentNum] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream";
            $objects[$pageNum] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '.self::PAGE_WIDTH.' '.self::PAGE_HEIGHT.'] '
                ."/Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents {$contentNum} 0 R >>";
        }

        $kids = implode(' ', array_map(fn (int $n): string => "{$n} 0 R", $pageObjNums));
        $objects[2] = "<< /Type /Pages /Kids [{$kids}] /Count ".count($pageObjNums).' >>';

        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $num => $body) {
            $offsets[$num] = strlen($pdf);
            $pdf .= "{$num} 0 obj\n{$body}\nendobj\n";
        }

        $xrefPos = strlen($pdf);
        $maxObj = max(array_keys($objects));
        $pdf .= "xref\n0 ".($maxObj + 1)."\n";
        $pdf .= "0000000000 65535 f \n";

        for ($i = 1; $i <= $maxObj; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }

        $pdf .= "trailer\n<< /Size ".($maxObj + 1)." /Root 1 0 R >>\n";
        $pdf .= "startxref\n{$xrefPos}\n%%EOF";

        return $pdf;
    }
}
