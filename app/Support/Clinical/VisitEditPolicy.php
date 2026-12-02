<?php

declare(strict_types=1);

namespace App\Support\Clinical;

/**
 * Pure same-day edit rule for clinical visit notes.
 *
 * The author may edit their own note only while the clinic-local calendar day
 * it was written is still today. After midnight it is locked for everyone,
 * including the OWNER: the record is a contemporaneous note, not a draft.
 */
final class VisitEditPolicy
{
    public const NOT_AUTHOR = 'notAuthor';

    public const DAY_PASSED = 'dayPassed';

    public static function canEdit(
        string $actorId,
        string $authorId,
        string $createdOnClinicDate,
        string $todayClinicDate,
    ): bool {
        return self::lockReason($actorId, $authorId, $createdOnClinicDate, $todayClinicDate) === null;
    }

    /** The i18n key suffix for why editing is locked, or null when allowed. */
    public static function lockReason(
        string $actorId,
        string $authorId,
        string $createdOnClinicDate,
        string $todayClinicDate,
    ): ?string {
        if ($actorId === '' || $actorId !== $authorId) {
            return self::NOT_AUTHOR;
        }

        if ($createdOnClinicDate !== $todayClinicDate) {
            return self::DAY_PASSED;
        }

        return null;
    }
}
