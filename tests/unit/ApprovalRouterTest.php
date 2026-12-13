<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\Approval\ApprovalRouter;
use App\Services\RequestService;
use CodeIgniter\Test\CIUnitTestCase;

final class ApprovalRouterTest extends CIUnitTestCase
{
    public function testStaffWithActiveManagerRoutesManagerThenOwner(): void
    {
        $this->assertSame(['MANAGER', 'OWNER'], ApprovalRouter::buildRoute('STAFF', true));
    }

    public function testStaffWithInactiveManagerFallsBackToOwner(): void
    {
        $this->assertSame(['OWNER'], ApprovalRouter::buildRoute('STAFF', false));
    }

    public function testManagerRoutesDirectlyToOwner(): void
    {
        $this->assertSame(['OWNER'], ApprovalRouter::buildRoute('MANAGER', true));
    }

    public function testOwnerAutoApprovesWithEmptyRoute(): void
    {
        $this->assertSame([], ApprovalRouter::buildRoute('OWNER', true));
    }

    public function testAdminNormalizesToStaffRoute(): void
    {
        $this->assertSame(['MANAGER', 'OWNER'], ApprovalRouter::buildRoute('ADMIN', true));
    }

    public function testOvertimeHoursCalculationIncludingMidnight(): void
    {
        $this->assertSame(2.5, RequestService::calculateHours('17:00', '19:30'));
        $this->assertSame(3.0, RequestService::calculateHours('22:00', '01:00'));
    }
}
