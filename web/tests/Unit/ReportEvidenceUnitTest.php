<?php

namespace Tests\Unit;

use App\Services\ReportEvidence;
use PHPUnit\Framework\TestCase;

class ReportEvidenceUnitTest extends TestCase
{
    private const MB = 1048576;

    public function test_large_server_limits_do_not_override_report_limits(): void
    {
        $limits = ReportEvidence::limitsFor(64 * self::MB, 128 * self::MB, 20, true);
        $this->assertSame(3, $limits['count']);
        $this->assertSame(5 * self::MB, $limits['photo']);
        $this->assertSame(20 * self::MB, $limits['video']);
        $this->assertSame(25 * self::MB, $limits['total']);
    }

    public function test_lower_php_limits_apply_and_leave_space_for_form_fields(): void
    {
        $limits = ReportEvidence::limitsFor(2 * self::MB, 8 * self::MB, 2, true);
        $this->assertSame(2, $limits['count']);
        $this->assertSame(2 * self::MB, $limits['photo']);
        $this->assertSame(2 * self::MB, $limits['video']);
        $this->assertSame(7 * self::MB, $limits['total']);
        $this->assertSame(3 * self::MB, ReportEvidence::limitsFor(8 * self::MB, 4 * self::MB, 5, true)['video']);
    }

    public function test_unavailable_uploads_allow_no_files(): void
    {
        $this->assertSame(0, ReportEvidence::limitsFor(2 * self::MB, 8 * self::MB, 10, false)['count']);
        $this->assertSame(0, ReportEvidence::limitsFor(2 * self::MB, self::MB, 10, true)['count']);
        $this->assertSame(0, ReportEvidence::limitsFor(2 * self::MB, 8 * self::MB, 0, true)['count']);
    }
}
