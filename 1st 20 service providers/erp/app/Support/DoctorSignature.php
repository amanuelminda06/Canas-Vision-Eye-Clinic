<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Staff;

/**
 * Doctor signature files (HR, staff record).
 *
 * The bytes live in the private `stored_files` store under a
 * `doctor-signature-<uuid>.<ext>` key. They are served only through the gated
 * `/staff-signatures/{key}` route (the doctor themself or the OWNER). Every
 * upload and replacement is audited by StaffController.
 */
final class DoctorSignature
{
    public const KEY_PREFIX = 'doctor-signature-';

    public const URL_PREFIX = '/staff-signatures/';

    public const MAX_BYTES = 1024 * 1024;

    /** @var array<string, string> */
    private const EXTENSIONS = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
    ];

    public static function extension(?string $mimeType): ?string
    {
        return $mimeType === null ? null : (self::EXTENSIONS[$mimeType] ?? null);
    }

    public static function urlForKey(string $key): string
    {
        return self::URL_PREFIX.$key;
    }

    public static function keyFromUrl(?string $url): ?string
    {
        if ($url === null || ! str_starts_with($url, self::URL_PREFIX)) {
            return null;
        }

        $key = substr($url, strlen(self::URL_PREFIX));

        return str_starts_with($key, self::KEY_PREFIX) ? $key : null;
    }

    /** The signature bytes for a staff record, or null when none is on file. */
    public static function bytesFor(?Staff $staff): ?string
    {
        $key = self::keyFromUrl($staff?->signature_url);
        if ($key === null) {
            return null;
        }

        try {
            return Storage::get($key);
        } catch (\Throwable) {
            return null;
        }
    }

    /** True when the doctor has a usable signature image on file. */
    public static function hasSignature(?Staff $staff): bool
    {
        return self::bytesFor($staff) !== null;
    }
}
