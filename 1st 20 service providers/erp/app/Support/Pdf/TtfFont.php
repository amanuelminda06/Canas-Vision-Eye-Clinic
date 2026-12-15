<?php

declare(strict_types=1);

namespace App\Support\Pdf;

/**
 * Minimal TrueType reader: cmap (format 4 + 12), unitsPerEm, bounding box,
 * ascent/descent and horizontal advances. Just enough to embed a subset
 * Ethiopic font into a PDF as a CIDFontType2 with Identity-H encoding,
 * where the content stream addresses glyphs by GID.
 */
final class TtfFont
{
    /** @var array<int, int> codepoint => glyph id */
    public array $cmap = [];

    /** @var array<int, int> glyph id => advance width (font units) */
    public array $widths = [];

    public int $unitsPerEm = 1000;

    public int $numGlyphs = 0;

    /** @var array{0: int, 1: int, 2: int, 3: int} */
    public array $bbox = [0, 0, 0, 0];

    public int $ascent = 800;

    public int $descent = -200;

    public function __construct(public string $bytes) {}

    public static function parse(string $bytes): self
    {
        $font = new self($bytes);

        $numTables = self::u16($bytes, 4);
        $tables = [];
        for ($i = 0; $i < $numTables; $i++) {
            $record = 12 + $i * 16;
            $tag = substr($bytes, $record, 4);
            $tables[$tag] = [
                self::u32($bytes, $record + 8),   // offset
                self::u32($bytes, $record + 12),  // length
            ];
        }

        foreach (['cmap', 'head', 'maxp', 'hhea', 'hmtx'] as $required) {
            if (! isset($tables[$required])) {
                throw new \InvalidArgumentException("TTF is missing the {$required} table.");
            }
        }

        [$headOff] = $tables['head'];
        $font->unitsPerEm = max(1, self::u16($bytes, $headOff + 18));
        $font->bbox = [
            self::i16($bytes, $headOff + 36),
            self::i16($bytes, $headOff + 38),
            self::i16($bytes, $headOff + 40),
            self::i16($bytes, $headOff + 42),
        ];

        [$maxpOff] = $tables['maxp'];
        $font->numGlyphs = self::u16($bytes, $maxpOff + 4);

        [$hheaOff] = $tables['hhea'];
        $font->ascent = self::i16($bytes, $hheaOff + 4);
        $font->descent = self::i16($bytes, $hheaOff + 6);
        $numHMetrics = self::u16($bytes, $hheaOff + 34);

        [$hmtxOff] = $tables['hmtx'];
        $lastWidth = 0;
        for ($gid = 0; $gid < $font->numGlyphs; $gid++) {
            if ($gid < $numHMetrics) {
                $lastWidth = self::u16($bytes, $hmtxOff + $gid * 4);
            }
            $font->widths[$gid] = $lastWidth;
        }

        [$cmapOff, $cmapLen] = $tables['cmap'];
        $font->cmap = self::parseCmap($bytes, $cmapOff, $cmapLen);

        return $font;
    }

    public function gidFor(int $codepoint): ?int
    {
        return $this->cmap[$codepoint] ?? null;
    }

    /** Total advance of the text in font units (missing glyphs count as .notdef). */
    public function textAdvance(string $text): int
    {
        $total = 0;
        foreach (self::codepoints($text) as $cp) {
            $gid = $this->cmap[$cp] ?? 0;
            $total += $this->widths[$gid] ?? 0;
        }

        return $total;
    }

    public function textWidth(string $text, float $size): float
    {
        return $this->textAdvance($text) * $size / $this->unitsPerEm;
    }

    /** @return list<int> */
    public static function codepoints(string $text): array
    {
        $codepoints = [];
        $length = strlen($text);
        $i = 0;
        while ($i < $length) {
            $byte = ord($text[$i]);
            if ($byte < 0x80) {
                $codepoints[] = $byte;
                $i++;
            } elseif ($byte >= 0xF0 && $i + 3 < $length) {
                $codepoints[] = (($byte & 0x07) << 18) | ((ord($text[$i + 1]) & 0x3F) << 12)
                    | ((ord($text[$i + 2]) & 0x3F) << 6) | (ord($text[$i + 3]) & 0x3F);
                $i += 4;
            } elseif ($byte >= 0xE0 && $i + 2 < $length) {
                $codepoints[] = (($byte & 0x0F) << 12) | ((ord($text[$i + 1]) & 0x3F) << 6) | (ord($text[$i + 2]) & 0x3F);
                $i += 3;
            } elseif ($byte >= 0xC0 && $i + 1 < $length) {
                $codepoints[] = (($byte & 0x1F) << 6) | (ord($text[$i + 1]) & 0x3F);
                $i += 2;
            } else {
                $i++;
            }
        }

        return $codepoints;
    }

    /**
     * @return array<int, int>
     */
    private static function parseCmap(string $bytes, int $offset, int $length): array
    {
        $numTables = self::u16($bytes, $offset + 2);
        $subtables = [];
        for ($i = 0; $i < $numTables; $i++) {
            $record = $offset + 4 + $i * 8;
            $platform = self::u16($bytes, $record);
            $encoding = self::u16($bytes, $record + 2);
            $subOffset = $offset + self::u32($bytes, $record + 4);
            $format = self::u16($bytes, $subOffset);
            $subtables[] = [$platform, $encoding, $format, $subOffset];
        }

        // Prefer a Unicode format-12, then format-4, subtable.
        foreach ([12, 4] as $wantFormat) {
            foreach ($subtables as [, , $format, $subOffset]) {
                if ($format === $wantFormat) {
                    return $wantFormat === 12
                        ? self::parseCmap12($bytes, $subOffset)
                        : self::parseCmap4($bytes, $subOffset);
                }
            }
        }

        return [];
    }

    /**
     * @return array<int, int>
     */
    private static function parseCmap4(string $bytes, int $off): array
    {
        $segCount = self::u16($bytes, $off + 6) >> 1;
        $endOff = $off + 14;
        $startOff = $endOff + 2 * $segCount + 2;
        $deltaOff = $startOff + 2 * $segCount;
        $rangeOff = $deltaOff + 2 * $segCount;

        $cmap = [];
        for ($s = 0; $s < $segCount; $s++) {
            $end = self::u16($bytes, $endOff + $s * 2);
            $start = self::u16($bytes, $startOff + $s * 2);
            $delta = self::i16($bytes, $deltaOff + $s * 2);
            $rangeOffset = self::u16($bytes, $rangeOff + $s * 2);

            for ($cp = $start; $cp <= $end; $cp++) {
                if ($rangeOffset === 0) {
                    $gid = ($cp + $delta) % 65536;
                } else {
                    $glyphIndexOff = $rangeOff + $s * 2 + $rangeOffset + ($cp - $start) * 2;
                    $gid = self::u16($bytes, $glyphIndexOff);
                    if ($gid !== 0) {
                        $gid = ($gid + $delta) % 65536;
                    }
                }
                if ($gid !== 0) {
                    $cmap[$cp] = $gid;
                }
            }
        }

        return $cmap;
    }

    /**
     * @return array<int, int>
     */
    private static function parseCmap12(string $bytes, int $off): array
    {
        $numGroups = (int) self::u32($bytes, $off + 12);
        $cmap = [];
        for ($g = 0; $g < $numGroups; $g++) {
            $group = $off + 16 + $g * 12;
            $startChar = (int) self::u32($bytes, $group);
            $endChar = (int) self::u32($bytes, $group + 4);
            $startGlyph = (int) self::u32($bytes, $group + 8);
            for ($cp = $startChar; $cp <= $endChar; $cp++) {
                $cmap[$cp] = $startGlyph + ($cp - $startChar);
            }
        }

        return $cmap;
    }

    private static function u16(string $bytes, int $off): int
    {
        return (ord($bytes[$off] ?? "\0") << 8) | ord($bytes[$off + 1] ?? "\0");
    }

    private static function i16(string $bytes, int $off): int
    {
        $value = self::u16($bytes, $off);

        return $value >= 0x8000 ? $value - 0x10000 : $value;
    }

    private static function u32(string $bytes, int $off): int
    {
        return (ord($bytes[$off] ?? "\0") << 24) | (ord($bytes[$off + 1] ?? "\0") << 16)
            | (ord($bytes[$off + 2] ?? "\0") << 8) | ord($bytes[$off + 3] ?? "\0");
    }
}
