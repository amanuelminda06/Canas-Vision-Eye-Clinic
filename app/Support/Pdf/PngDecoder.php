<?php

declare(strict_types=1);

namespace App\Support\Pdf;

/**
 * Small PNG decoder for embedding signature images in a PDF without GD
 * (the Plesk host has no GD extension). Handles non-interlaced 8/16-bit
 * grayscale, RGB, palette, gray+alpha and RGBA images and returns raw
 * RGB rows (plus an alpha plane when the image has transparency) ready
 * for a FlateDecode image XObject.
 */
final class PngDecoder
{
    /**
     * @return array{width: int, height: int, rgb: string, alpha: ?string}
     */
    public static function decode(string $bytes): array
    {
        if (strlen($bytes) < 33 || substr($bytes, 0, 8) !== "\x89PNG\r\n\x1a\n") {
            throw new \InvalidArgumentException('Not a PNG image.');
        }

        $pos = 8;
        $width = $height = $bitDepth = $colorType = 0;
        $palette = '';
        $trnsAlpha = [];
        $idat = '';

        while ($pos + 12 <= strlen($bytes)) {
            $length = (ord($bytes[$pos]) << 24) | (ord($bytes[$pos + 1]) << 16) | (ord($bytes[$pos + 2]) << 8) | ord($bytes[$pos + 3]);
            $type = substr($bytes, $pos + 4, 4);
            $data = substr($bytes, $pos + 8, $length);
            $pos += 12 + $length;

            if ($type === 'IHDR') {
                $width = (ord($data[0]) << 24) | (ord($data[1]) << 16) | (ord($data[2]) << 8) | ord($data[3]);
                $height = (ord($data[4]) << 24) | (ord($data[5]) << 16) | (ord($data[6]) << 8) | ord($data[7]);
                $bitDepth = ord($data[8]);
                $colorType = ord($data[9]);
                if (ord($data[11]) !== 0) {
                    throw new \InvalidArgumentException('Interlaced PNG images are not supported.');
                }
            } elseif ($type === 'PLTE') {
                $palette = $data;
            } elseif ($type === 'tRNS') {
                $trnsAlpha = array_values(unpack('C*', $data) ?: []);
            } elseif ($type === 'IDAT') {
                $idat .= $data;
            } elseif ($type === 'IEND') {
                break;
            }
        }

        if ($width < 1 || $height < 1 || $idat === '') {
            throw new \InvalidArgumentException('Corrupt PNG image.');
        }

        $channels = match ($colorType) {
            0 => 1,
            2 => 3,
            3 => 1,
            4 => 2,
            6 => 4,
            default => throw new \InvalidArgumentException('Unsupported PNG colour type.'),
        };
        if (! in_array($bitDepth, [1, 2, 4, 8, 16], true)) {
            throw new \InvalidArgumentException('Unsupported PNG bit depth.');
        }

        $raw = gzuncompress($idat);
        if ($raw === false) {
            throw new \InvalidArgumentException('Corrupt PNG image data.');
        }

        $bitsPerPixel = $channels * $bitDepth;
        $bytesPerPixel = max(1, intdiv($bitsPerPixel + 7, 8));
        $rowBytes = intdiv($width * $bitsPerPixel + 7, 8);

        $rows = [];
        $prevRow = str_repeat("\0", $rowBytes);
        $offset = 0;
        for ($y = 0; $y < $height; $y++) {
            $filter = ord($raw[$offset] ?? "\0");
            $row = substr($raw, $offset + 1, $rowBytes);
            $offset += 1 + $rowBytes;

            $reconstructed = '';
            for ($i = 0; $i < $rowBytes; $i++) {
                $value = ord($row[$i] ?? "\0");
                $left = $i >= $bytesPerPixel ? ord($reconstructed[$i - $bytesPerPixel]) : 0;
                $up = ord($prevRow[$i] ?? "\0");
                $upLeft = $i >= $bytesPerPixel ? ord($prevRow[$i - $bytesPerPixel] ?? "\0") : 0;

                $reconstructed .= chr(match ($filter) {
                    0 => $value,
                    1 => ($value + $left) & 0xFF,
                    2 => ($value + $up) & 0xFF,
                    3 => ($value + intdiv($left + $up, 2)) & 0xFF,
                    4 => ($value + self::paeth($left, $up, $upLeft)) & 0xFF,
                    default => throw new \InvalidArgumentException('Unknown PNG filter.'),
                });
            }
            $rows[] = $reconstructed;
            $prevRow = $reconstructed;
        }

        $maxSample = (1 << $bitDepth) - 1;
        $rgb = '';
        $alpha = '';
        $hasAlpha = false;

        $sample = function (string $row, int $index) use ($bitDepth): int {
            if ($bitDepth === 16) {
                return ord($row[$index * 2] ?? "\0") * 256 + ord($row[$index * 2 + 1] ?? "\0");
            }
            if ($bitDepth === 8) {
                return ord($row[$index] ?? "\0");
            }
            // Sub-byte depths: samples are packed most-significant first.
            $bitPos = $index * $bitDepth;
            $bytePos = intdiv($bitPos, 8);
            $shift = 8 - $bitDepth - ($bitPos % 8);
            $mask = ((1 << $bitDepth) - 1) << $shift;

            return (ord($row[$bytePos] ?? "\0") & $mask) >> $shift;
        };

        $toByte = fn (int $value): int => $bitDepth === 16
            ? intdiv($value, 257)
            : ($maxSample > 0 ? intdiv($value * 255, $maxSample) : 0);

        for ($y = 0; $y < $height; $y++) {
            $row = $rows[$y];
            for ($x = 0; $x < $width; $x++) {
                $base = $x * $channels;
                if ($colorType === 0) {
                    $grey = $toByte($sample($row, $base));
                    $rgb .= chr($grey).chr($grey).chr($grey);
                    $alpha .= "\xFF";
                } elseif ($colorType === 2) {
                    $rgb .= chr($toByte($sample($row, $base))).chr($toByte($sample($row, $base + 1))).chr($toByte($sample($row, $base + 2)));
                    $alpha .= "\xFF";
                } elseif ($colorType === 3) {
                    $index = $sample($row, $base);
                    $r = ord($palette[$index * 3] ?? "\0");
                    $g = ord($palette[$index * 3 + 1] ?? "\0");
                    $b = ord($palette[$index * 3 + 2] ?? "\0");
                    $a = $trnsAlpha[$index] ?? 255;
                    $hasAlpha = $hasAlpha || $a < 255;
                    $rgb .= chr($r).chr($g).chr($b);
                    $alpha .= chr($a);
                } elseif ($colorType === 4) {
                    $grey = $toByte($sample($row, $base));
                    $a = $toByte($sample($row, $base + 1));
                    $hasAlpha = $hasAlpha || $a < 255;
                    $rgb .= chr($grey).chr($grey).chr($grey);
                    $alpha .= chr($a);
                } else {
                    $a = $toByte($sample($row, $base + 3));
                    $hasAlpha = $hasAlpha || $a < 255;
                    $rgb .= chr($toByte($sample($row, $base))).chr($toByte($sample($row, $base + 1))).chr($toByte($sample($row, $base + 2)));
                    $alpha .= chr($a);
                }
            }
        }

        return [
            'width' => $width,
            'height' => $height,
            'rgb' => $rgb,
            'alpha' => $hasAlpha ? $alpha : null,
        ];
    }

    private static function paeth(int $left, int $up, int $upLeft): int
    {
        $p = $left + $up - $upLeft;
        $pa = abs($p - $left);
        $pb = abs($p - $up);
        $pc = abs($p - $upLeft);

        if ($pa <= $pb && $pa <= $pc) {
            return $left;
        }
        if ($pb <= $pc) {
            return $up;
        }

        return $upLeft;
    }
}
