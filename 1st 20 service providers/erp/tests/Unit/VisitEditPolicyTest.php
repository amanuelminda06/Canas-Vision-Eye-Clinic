<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Clinical\VisitEditPolicy;
use PHPUnit\Framework\TestCase;

/**
 * The same-day edit rule for clinical visit notes: only the author, and only
 * while the clinic-local day the note was created is still today.
 */
class VisitEditPolicyTest extends TestCase
{
    public function test_the_author_can_edit_on_the_same_clinic_day(): void
    {
        $this->assertTrue(VisitEditPolicy::canEdit('user-1', 'user-1', '2026-12-02', '2026-12-02'));
        $this->assertNull(VisitEditPolicy::lockReason('user-1', 'user-1', '2026-12-02', '2026-12-02'));
    }

    public function test_the_author_is_locked_once_the_day_passes(): void
    {
        $this->assertFalse(VisitEditPolicy::canEdit('user-1', 'user-1', '2026-12-01', '2026-12-02'));
        $this->assertSame(
            VisitEditPolicy::DAY_PASSED,
            VisitEditPolicy::lockReason('user-1', 'user-1', '2026-12-01', '2026-12-02'),
        );
    }

    public function test_another_author_is_locked_even_on_the_same_day(): void
    {
        $this->assertFalse(VisitEditPolicy::canEdit('owner', 'doctor', '2026-12-02', '2026-12-02'));
        $this->assertSame(
            VisitEditPolicy::NOT_AUTHOR,
            VisitEditPolicy::lockReason('owner', 'doctor', '2026-12-02', '2026-12-02'),
        );
    }

    public function test_an_empty_actor_is_never_the_author(): void
    {
        $this->assertFalse(VisitEditPolicy::canEdit('', '', '2026-12-02', '2026-12-02'));
        $this->assertSame(
            VisitEditPolicy::NOT_AUTHOR,
            VisitEditPolicy::lockReason('', '', '2026-12-02', '2026-12-02'),
        );
    }
}
