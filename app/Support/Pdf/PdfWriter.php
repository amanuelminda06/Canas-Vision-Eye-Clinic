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

    /** @var array<int, string> pre-allocated object number => body */
    private array $extraObjects = [];

    private int $nextExtraObject = 6;

    /** @var array<string, array{font: TtfFont, pdfName: string, fontFile: int, descriptor: int, cidFont: int, type0: int, toUnicode: int, used: array<int, int>}> */
    private array $embeddedFonts = [];

    /** @var array<string, array{width: int, height: int, object: int}> */
    private array $embeddedImages = [];

    /**
     * Helvetica advance widths (1/1000 em), ASCII range. Using the real table
     * keeps mixed Latin/Ethiopic runs from drifting into each other; the old
     * flat estimate under-measured uppercase letters badly.
     *
     * @var array<string, int>
     */
    private const HELVETICA_WIDTHS = [
        ' ' => 278, '!' => 278, '"' => 355, '#' => 556, '$' => 556, '%' => 889, '&' => 667, "'" => 191,
        '(' => 333, ')' => 333, '*' => 389, '+' => 584, ',' => 278, '-' => 333, '.' => 278, '/' => 278,
        ':' => 278, ';' => 278, '<' => 584, '=' => 584, '>' => 584, '?' => 556, '@' => 1015,
        'A' => 667, 'B' => 667, 'C' => 722, 'D' => 722, 'E' => 667, 'F' => 611, 'G' => 778, 'H' => 722,
        'I' => 278, 'J' => 500, 'K' => 667, 'L' => 556, 'M' => 833, 'N' => 722, 'O' => 778, 'P' => 667,
        'Q' => 778, 'R' => 722, 'S' => 667, 'T' => 611, 'U' => 722, 'V' => 667, 'W' => 944, 'X' => 667,
        'Y' => 667, 'Z' => 611, '[' => 278, '\\' => 278, ']' => 278, '^' => 469, '_' => 556, '`' => 333,
        'a' => 556, 'b' => 556, 'c' => 500, 'd' => 556, 'e' => 556, 'f' => 278, 'g' => 556, 'h' => 556,
        'i' => 222, 'j' => 222, 'k' => 500, 'l' => 222, 'm' => 833, 'n' => 556, 'o' => 556, 'p' => 556,
        'q' => 556, 'r' => 333, 's' => 500, 't' => 278, 'u' => 556, 'v' => 500, 'w' => 722, 'x' => 500,
        'y' => 500, 'z' => 500, '{' => 334, '|' => 260, '}' => 334, '~' => 584,
    ];

    /** @var array<string, int> Helvetica-Bold advance widths (1/1000 em), ASCII range. */
    private const HELVETICA_BOLD_WIDTHS = [
        ' ' => 278, '!' => 333, '"' => 474, '#' => 556, '$' => 556, '%' => 889, '&' => 722, "'" => 238,
        '(' => 333, ')' => 333, '*' => 389, '+' => 584, ',' => 278, '-' => 333, '.' => 278, '/' => 278,
        ':' => 333, ';' => 333, '<' => 584, '=' => 584, '>' => 584, '?' => 611, '@' => 975,
        'A' => 722, 'B' => 722, 'C' => 722, 'D' => 722, 'E' => 667, 'F' => 611, 'G' => 778, 'H' => 722,
        'I' => 278, 'J' => 556, 'K' => 722, 'L' => 611, 'M' => 833, 'N' => 722, 'O' => 778, 'P' => 667,
        'Q' => 778, 'R' => 722, 'S' => 667, 'T' => 611, 'U' => 722, 'V' => 667, 'W' => 944, 'X' => 667,
        'Y' => 667, 'Z' => 611, '[' => 333, '\\' => 278, ']' => 333, '^' => 584, '_' => 556, '`' => 333,
        'a' => 556, 'b' => 611, 'c' => 556, 'd' => 611, 'e' => 556, 'f' => 333, 'g' => 611, 'h' => 611,
        'i' => 278, 'j' => 278, 'k' => 556, 'l' => 278, 'm' => 889, 'n' => 611, 'o' => 611, 'p' => 611,
        'q' => 611, 'r' => 389, 's' => 556, 't' => 333, 'u' => 611, 'v' => 556, 'w' => 778, 'x' => 556,
        'y' => 556, 'z' => 500, '{' => 389, '|' => 280, '}' => 389, '~' => 584,
    ];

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
        return match ($font) {
            'F2' => 0.6 * $size,
            'F3' => 0.56 * $size,
            default => 0.52 * $size,
        };
    }

    /** Advance width of one character for a standard base font. */
    private static function baseCharWidth(string $char, string $font, float $size): float
    {
        if ($font === 'F2') {
            return 0.6 * $size;
        }

        $table = $font === 'F3' ? self::HELVETICA_BOLD_WIDTHS : self::HELVETICA_WIDTHS;

        return ($table[$char] ?? 556) / 1000 * $size;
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

    /**
     * Register a TrueType font file for embedding (CIDFontType2, Identity-H).
     * Returns the PDF resource name to pass as $font to the text methods.
     * Used glyphs are collected as text is written and emitted in the
     * ToUnicode CMap when the document is rendered.
     */
    public function embedFont(string $path, string $pdfFontName = 'NotoSansEthiopic'): string
    {
        $bytes = file_get_contents($path);
        if ($bytes === false) {
            throw new \InvalidArgumentException("Cannot read font file: {$path}");
        }

        // F1-F3 are the standard base fonts; embedded faces start at F4.
        $name = 'F'.(4 + count($this->embeddedFonts));
        $font = TtfFont::parse($bytes);
        $sanitized = preg_replace('/[^A-Za-z0-9+-]/', '', $pdfFontName) ?: 'EmbeddedFont';

        $this->embeddedFonts[$name] = [
            'font' => $font,
            'pdfName' => $sanitized,
            'fontFile' => $this->nextExtraObject++,
            'descriptor' => $this->nextExtraObject++,
            'cidFont' => $this->nextExtraObject++,
            'type0' => $this->nextExtraObject++,
            'toUnicode' => $this->nextExtraObject++,
            'used' => [],
        ];

        return $name;
    }

    /**
     * Register a JPEG or PNG image for placement with drawImage(). JPEGs are
     * passed through as DCTDecode; PNGs are decoded to raw RGB (see
     * PngDecoder) and Flate-compressed, with an SMask when transparent.
     * Returns the PDF resource name.
     */
    public function embedImage(string $bytes): string
    {
        $name = 'Im'.(1 + count($this->embeddedImages));

        if (str_starts_with($bytes, "\xFF\xD8\xFF")) {
            $info = getimagesizefromstring($bytes);
            if ($info === false) {
                throw new \InvalidArgumentException('Corrupt JPEG image.');
            }
            $object = $this->nextExtraObject++;
            $channels = (int) ($info['channels'] ?? 3);
            $colorSpace = $channels === 1 ? 'DeviceGray' : 'DeviceRGB';
            $this->extraObjects[$object] = '<< /Type /XObject /Subtype /Image /Width '.$info[0].' /Height '.$info[1]
                ." /ColorSpace /{$colorSpace} /BitsPerComponent 8 /Filter /DCTDecode /Length ".strlen($bytes)." >>\nstream\n{$bytes}\nendstream";
            $this->embeddedImages[$name] = ['width' => (int) $info[0], 'height' => (int) $info[1], 'object' => $object];

            return $name;
        }

        $decoded = PngDecoder::decode($bytes);
        $compressed = gzcompress($decoded['rgb'], 9);
        $object = $this->nextExtraObject++;
        $maskObject = null;
        if ($decoded['alpha'] !== null) {
            $maskObject = $this->nextExtraObject++;
            $alphaCompressed = gzcompress($decoded['alpha'], 9);
            $this->extraObjects[$maskObject] = '<< /Type /XObject /Subtype /Image /Width '.$decoded['width'].' /Height '.$decoded['height']
                .' /ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode /Length '.strlen($alphaCompressed)." >>\nstream\n{$alphaCompressed}\nendstream";
        }
        $this->extraObjects[$object] = '<< /Type /XObject /Subtype /Image /Width '.$decoded['width'].' /Height '.$decoded['height']
            .' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /FlateDecode /Length '.strlen($compressed)
            .($maskObject !== null ? " /SMask {$maskObject} 0 R" : '')." >>\nstream\n{$compressed}\nendstream";
        $this->embeddedImages[$name] = ['width' => $decoded['width'], 'height' => $decoded['height'], 'object' => $object];

        return $name;
    }

    /** @return array{width: int, height: int} pixel size of an embedded image */
    public function imageSize(string $name): array
    {
        $image = $this->embeddedImages[$name] ?? throw new \InvalidArgumentException("Unknown image: {$name}");

        return ['width' => $image['width'], 'height' => $image['height']];
    }

    /** Place an embedded image with its bottom-left corner at ($x, $y). */
    public function drawImage(string $name, float $x, float $y, float $width, float $height): void
    {
        if (! isset($this->embeddedImages[$name])) {
            throw new \InvalidArgumentException("Unknown image: {$name}");
        }
        $this->pages[array_key_last($this->pages)]['lines'][] = sprintf(
            'q %.2f 0 0 %.2f %.2f %.2f cm /%s Do Q',
            $width,
            $height,
            $x,
            $y,
            $name,
        );
    }

    /**
     * Draw a straight line (absolute points; PDF origin is bottom-left).
     * $gray is the stroke intensity (0 = black, 1 = white).
     */
    public function line(float $x1, float $y1, float $x2, float $y2, float $width = 0.6, float $gray = 0.0): void
    {
        $this->pages[array_key_last($this->pages)]['lines'][] = sprintf(
            '%.3f G %.2f w %.2f %.2f m %.2f %.2f l S 0 G',
            $gray,
            $width,
            $x1,
            $y1,
            $x2,
            $y2,
        );
    }

    /** Draw a rectangle outline; ($x, $y) is the bottom-left corner. */
    public function rect(float $x, float $y, float $width, float $height, float $lineWidth = 0.6, float $gray = 0.0): void
    {
        $this->pages[array_key_last($this->pages)]['lines'][] = sprintf(
            '%.3f G %.2f w %.2f %.2f %.2f %.2f re S 0 G',
            $gray,
            $lineWidth,
            $x,
            $y,
            $width,
            $height,
        );
    }

    /** Fill a rectangle ($x, $y = bottom-left) with a flat gray tone. */
    public function fillRect(float $x, float $y, float $width, float $height, float $gray = 0.94): void
    {
        $this->pages[array_key_last($this->pages)]['lines'][] = sprintf(
            '%.3f g %.2f %.2f %.2f %.2f re f 0 g',
            $gray,
            $x,
            $y,
            $width,
            $height,
        );
    }

    /**
     * Draw a polyline through the given points (for arcs).
     *
     * @param  list<array{0: float, 1: float}>  $points
     */
    public function polyline(array $points, float $width = 0.6, float $gray = 0.0): void
    {
        if (count($points) < 2) {
            return;
        }
        $ops = [sprintf('%.3f G %.2f w', $gray, $width)];
        foreach ($points as $i => [$px, $py]) {
            $ops[] = sprintf('%.2f %.2f %s', $px, $py, $i === 0 ? 'm' : 'l');
        }
        $ops[] = 'S 0 G';
        $this->pages[array_key_last($this->pages)]['lines'][] = implode(' ', $ops);
    }

    /**
     * Fill a rectangle ($x, $y = bottom-left) with an RGB color (0-1 per
     * channel); the fill color is reset to black afterwards.
     */
    public function fillRectColor(float $x, float $y, float $width, float $height, float $r, float $g, float $b): void
    {
        $this->pages[array_key_last($this->pages)]['lines'][] = sprintf(
            '%.3f %.3f %.3f rg %.2f %.2f %.2f %.2f re f 0.000 0.000 0.000 rg',
            $r,
            $g,
            $b,
            $x,
            $y,
            $width,
            $height,
        );
    }

    /** Draw a straight line in an RGB color; the stroke is reset to black. */
    public function lineColor(float $x1, float $y1, float $x2, float $y2, float $width, float $r, float $g, float $b): void
    {
        $this->pages[array_key_last($this->pages)]['lines'][] = sprintf(
            '%.3f %.3f %.3f RG %.2f w %.2f %.2f m %.2f %.2f l S 0.000 0.000 0.000 RG',
            $r,
            $g,
            $b,
            $width,
            $x1,
            $y1,
            $x2,
            $y2,
        );
    }

    /**
     * Draw a polyline through the given points in an RGB color.
     *
     * @param  list<array{0: float, 1: float}>  $points
     */
    public function polylineColor(array $points, float $width, float $r, float $g, float $b): void
    {
        if (count($points) < 2) {
            return;
        }
        $ops = [sprintf('%.3f %.3f %.3f RG %.2f w', $r, $g, $b, $width)];
        foreach ($points as $i => [$px, $py]) {
            $ops[] = sprintf('%.2f %.2f %s', $px, $py, $i === 0 ? 'm' : 'l');
        }
        $ops[] = 'S 0.000 0.000 0.000 RG';
        $this->pages[array_key_last($this->pages)]['lines'][] = implode(' ', $ops);
    }

    /**
     * Fill a closed polygon through the given points with an RGB color.
     *
     * @param  list<array{0: float, 1: float}>  $points
     */
    public function fillPolygonColor(array $points, float $r, float $g, float $b): void
    {
        if (count($points) < 3) {
            return;
        }
        $ops = [sprintf('%.3f %.3f %.3f rg', $r, $g, $b)];
        foreach ($points as $i => [$px, $py]) {
            $ops[] = sprintf('%.2f %.2f %s', $px, $py, $i === 0 ? 'm' : 'l');
        }
        $ops[] = 'h f 0.000 0.000 0.000 rg';
        $this->pages[array_key_last($this->pages)]['lines'][] = implode(' ', $ops);
    }

    /** Draw an empty checkbox square with its bottom-left corner at ($x, $y). */
    public function checkbox(float $x, float $y, float $size = 9.0, bool $checked = false, float $lineWidth = 0.7, float $gray = 0.0): void
    {
        $this->rect($x, $y, $size, $size, $lineWidth, $gray);
        if ($checked) {
            $this->line($x + 1.5, $y + 1.5, $x + $size - 1.5, $y + $size - 1.5, $lineWidth, $gray);
            $this->line($x + 1.5, $y + $size - 1.5, $x + $size - 1.5, $y + 1.5, $lineWidth, $gray);
        }
    }

    /** Rendered width of $text in points for centering/right-alignment. */
    public function textWidth(string $text, float $size, string $font = 'F1'): float
    {
        if (isset($this->embeddedFonts[$font])) {
            return $this->embeddedFonts[$font]['font']->textWidth($text, $size);
        }

        $width = 0.0;
        foreach (mb_str_split($text) as $char) {
            $width += self::baseCharWidth($char, $font, $size);
        }

        return $width;
    }

    /** Width of $text once $tracking points are added between its characters. */
    public function trackedWidth(string $text, float $size, float $tracking, string $font = 'F1'): float
    {
        $length = mb_strlen($text);

        return $this->textWidth($text, $size, $font) + ($length > 1 ? $tracking * ($length - 1) : 0.0);
    }

    /**
     * Write letterspaced text (a PDF TJ array) at an absolute position.
     * $tracking is the extra space in points between characters. $rgb, when
     * given, replaces the $gray fill tone with that color (0-1 per channel).
     *
     * @param  array{0: float, 1: float, 2: float}|null  $rgb
     */
    public function writeTrackedTextAt(string $text, float $x, float $y, float $size = 10.0, float $tracking = 1.0, string $font = 'F1', string $align = 'left', float $gray = 0.0, ?array $rgb = null): void
    {
        if ($text === '') {
            return;
        }

        $startX = match ($align) {
            'center' => $x - $this->trackedWidth($text, $size, $tracking, $font) / 2,
            'right' => $x - $this->trackedWidth($text, $size, $tracking, $font),
            default => $x,
        };

        $colorOp = $rgb === null
            ? sprintf('%.3f g', $gray)
            : sprintf('%.3f %.3f %.3f rg', (float) ($rgb[0] ?? 0.0), (float) ($rgb[1] ?? 0.0), (float) ($rgb[2] ?? 0.0));

        // Character spacing (Tc) keeps the string in one piece, so the text of
        // the finished form stays extractable/searchable.
        $this->pages[array_key_last($this->pages)]['lines'][] = sprintf(
            'BT /%s %.2f Tf %s %.3f Tc 1 0 0 1 %.2f %.2f Tm %s Tj ET 0 g 0 Tc',
            $font,
            $size,
            $colorOp,
            $tracking,
            $startX,
            $y,
            $this->operand($text, $font),
        );
    }

    /**
     * Write text at an absolute position without moving the flow cursor.
     * $align is 'left', 'center' (around $x) or 'right' (ending at $x).
     */
    public function writeTextAt(string $text, float $x, float $y, float $size = 10.0, string $font = 'F1', string $align = 'left', float $gray = 0.0): void
    {
        $startX = match ($align) {
            'center' => $x - $this->textWidth($text, $size, $font) / 2,
            'right' => $x - $this->textWidth($text, $size, $font),
            default => $x,
        };
        $this->pages[array_key_last($this->pages)]['lines'][] = $this->textOp($text, $size, $font, $startX, $y, $gray);
    }

    /**
     * Write text that may mix Latin with Ethiopic script: Ethiopic runs use
     * the first embedded font, Latin runs the given base font. $x/$y is the
     * start (or the alignment anchor), baseline at $y.
     */
    public function writeMixedTextAt(string $text, float $x, float $y, float $size = 10.0, string $font = 'F1', string $align = 'left', float $gray = 0.0): void
    {
        $embeddedName = array_key_first($this->embeddedFonts);
        if ($embeddedName === null) {
            $this->writeTextAt($text, $x, $y, $size, $font, $align, $gray);

            return;
        }

        $embedded = $this->embeddedFonts[$embeddedName]['font'];
        $runs = []; // list of [string, bool $isEmbedded]
        $current = '';
        $currentEmbedded = null;
        foreach (TtfFont::codepoints($text) as $cp) {
            $isEmbedded = $embedded->gidFor($cp) !== null;
            if ($currentEmbedded === null || $isEmbedded === $currentEmbedded) {
                $current .= self::chr($cp);
                $currentEmbedded = $isEmbedded;
            } else {
                $runs[] = [$current, $currentEmbedded];
                $current = self::chr($cp);
                $currentEmbedded = $isEmbedded;
            }
        }
        if ($current !== '') {
            $runs[] = [$current, $currentEmbedded ?? false];
        }

        $widths = array_map(
            fn (array $run): float => $run[1]
                ? $embedded->textWidth($run[0], $size)
                : $this->textWidth($run[0], $size, $font),
            $runs,
        );
        $total = array_sum($widths);
        $cursor = match ($align) {
            'center' => $x - $total / 2,
            'right' => $x - $total,
            default => $x,
        };

        foreach ($runs as $i => [$runText]) {
            $this->writeTextAt($runText, $cursor, $y, $size, $runs[$i][1] ? $embeddedName : $font, 'left', $gray);
            $cursor += $widths[$i];
        }
    }

    /** Write text rotated $angle degrees (counter-clockwise) at ($x, $y). */
    public function writeRotatedTextAt(string $text, float $x, float $y, float $angleDegrees, float $size = 10.0, string $font = 'F1'): void
    {
        $radians = deg2rad($angleDegrees);
        $cos = cos($radians);
        $sin = sin($radians);
        $this->pages[array_key_last($this->pages)]['lines'][] = sprintf(
            'BT /%s %.2f Tf %.3f %.3f %.3f %.3f %.2f %.2f Tm %s Tj ET',
            $font,
            $size,
            $cos,
            $sin,
            -$sin,
            $cos,
            $x,
            $y,
            $this->operand($text, $font),
        );
    }

    private static function chr(int $codepoint): string
    {
        if ($codepoint < 0x80) {
            return chr($codepoint);
        }
        if ($codepoint < 0x800) {
            return chr(0xC0 | ($codepoint >> 6)).chr(0x80 | ($codepoint & 0x3F));
        }
        if ($codepoint < 0x10000) {
            return chr(0xE0 | ($codepoint >> 12)).chr(0x80 | (($codepoint >> 6) & 0x3F)).chr(0x80 | ($codepoint & 0x3F));
        }

        return chr(0xF0 | ($codepoint >> 18)).chr(0x80 | (($codepoint >> 12) & 0x3F))
            .chr(0x80 | (($codepoint >> 6) & 0x3F)).chr(0x80 | ($codepoint & 0x3F));
    }

    /**
     * The literal/hex operand for a Tj, and (for embedded fonts) the used
     * glyphs are recorded for the ToUnicode CMap.
     */
    private function operand(string $text, string $font): string
    {
        if (isset($this->embeddedFonts[$font])) {
            $ttf = $this->embeddedFonts[$font]['font'];
            $hex = '';
            foreach (TtfFont::codepoints($text) as $cp) {
                $gid = $ttf->gidFor($cp) ?? 0;
                if ($gid !== 0) {
                    $this->embeddedFonts[$font]['used'][$cp] = $gid;
                }
                $hex .= sprintf('%04X', $gid);
            }

            return '<'.$hex.'>';
        }

        $winAnsi = iconv('UTF-8', 'WINDOWS-1252//TRANSLIT//IGNORE', $text);

        return '('.$this->escape($winAnsi === false ? $text : $winAnsi).')';
    }

    private function escape(string $text): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }

    private function textOp(string $text, float $size, string $font, float $x, float $y, float $gray = 0.0): string
    {
        return sprintf(
            'BT /%s %.2f Tf %.3f g 1 0 0 1 %.2f %.2f Tm %s Tj ET 0 g',
            $font,
            $size,
            $gray,
            $x,
            $y,
            $this->operand($text, $font),
        );
    }

    /**
     * @return array<int, string> object number => body for every embedded font
     */
    private function embeddedFontObjects(): array
    {
        $objects = [];

        foreach ($this->embeddedFonts as $entry) {
            $ttf = $entry['font'];
            $name = $entry['pdfName'];
            $compressed = gzcompress($ttf->bytes, 9);
            $objects[$entry['fontFile']] = '<< /Length '.strlen($compressed).' /Length1 '.strlen($ttf->bytes)
                ." /Filter /FlateDecode >>\nstream\n{$compressed}\nendstream";

            $scale = 1000 / $ttf->unitsPerEm;
            $bbox = array_map(fn (int $v): int => (int) round($v * $scale), $ttf->bbox);
            $objects[$entry['descriptor']] = "<< /Type /FontDescriptor /FontName /{$name} /Flags 4 /FontBBox ["
                .implode(' ', $bbox).'] /ItalicAngle 0 /Ascent '.(int) round($ttf->ascent * $scale)
                .' /Descent '.(int) round($ttf->descent * $scale)
                ." /CapHeight 700 /StemV 80 /FontFile2 {$entry['fontFile']} 0 R >>";

            $widths = [];
            for ($gid = 0; $gid < $ttf->numGlyphs; $gid++) {
                $widths[] = (int) round(($ttf->widths[$gid] ?? 0) * $scale);
            }
            $objects[$entry['cidFont']] = "<< /Type /Font /Subtype /CIDFontType2 /BaseFont /{$name}"
                .' /CIDSystemInfo << /Registry (Adobe) /Ordering (Identity) /Supplement 0 >>'
                ." /FontDescriptor {$entry['descriptor']} 0 R /DW 1000 /W [0 [".implode(' ', $widths).']] >>';

            $pairs = '';
            $count = 0;
            $used = $entry['used'];
            ksort($used);
            $chunks = array_chunk($used, 100, true);
            foreach ($chunks as $chunk) {
                $pairs .= count($chunk).' beginbfchar'."\n";
                foreach ($chunk as $cp => $gid) {
                    $pairs .= sprintf("<%04X> <%04X>\n", $gid, $cp);
                    $count++;
                }
                $pairs .= "endbfchar\n";
            }
            $cmapStream = "/CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n"
                ."/CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def\n"
                ."/CMapName /Adobe-Identity-UCS def\n/CMapType 2 def\n"
                ."1 begincodespacerange\n<0000> <FFFF>\nendcodespacerange\n"
                .$pairs
                ."endcmap\nCMapName currentdict /CMap defineresource pop\nend\nend";
            $objects[$entry['toUnicode']] = '<< /Length '.strlen($cmapStream)." >>\nstream\n{$cmapStream}\nendstream";

            $objects[$entry['type0']] = "<< /Type /Font /Subtype /Type0 /BaseFont /{$name} /Encoding /Identity-H"
                ." /DescendantFonts [{$entry['cidFont']} 0 R] /ToUnicode {$entry['toUnicode']} 0 R >>";
        }

        return $objects;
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

        // 1 catalog, 2 pages, 3 Helvetica, 4 Courier, 5 Helvetica-Bold.
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>';
        $objects[5] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

        foreach ($this->extraObjects as $num => $body) {
            $objects[$num] = $body;
        }
        foreach ($this->embeddedFontObjects() as $num => $body) {
            $objects[$num] = $body;
        }

        $fontResources = '/F1 3 0 R /F2 4 0 R /F3 5 0 R';
        foreach ($this->embeddedFonts as $name => $entry) {
            $fontResources .= " /{$name} {$entry['type0']} 0 R";
        }
        $xObjectResources = '';
        if ($this->embeddedImages !== []) {
            $xObjectResources = ' /XObject <<';
            foreach ($this->embeddedImages as $name => $image) {
                $xObjectResources .= " /{$name} {$image['object']} 0 R";
            }
            $xObjectResources .= ' >>';
        }

        $pageObjNums = [];
        $nextObj = $this->nextExtraObject;

        foreach ($this->pages as $page) {
            $contentNum = $nextObj++;
            $pageNum = $nextObj++;
            $pageObjNums[] = $pageNum;

            $stream = implode("\n", $page['lines']);
            $objects[$contentNum] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream";
            $objects[$pageNum] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '.self::PAGE_WIDTH.' '.self::PAGE_HEIGHT.'] '
                ."/Resources << /Font << {$fontResources} >>{$xObjectResources} >> /Contents {$contentNum} 0 R >>";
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
