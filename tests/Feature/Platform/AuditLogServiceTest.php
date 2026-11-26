<?php

namespace Tests\Feature\Platform;

use App\Models\AuditLog;
use App\Services\New\Platform\AuditLogService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use LogicException;
use Tests\TestCase;

class AuditLogServiceTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_record_stores_actor_action_and_changes(): void
    {
        $log = (new AuditLogService(new AuditLog()))->record(
            action: 'vendor_kyc.approve',
            actorType: AuditLogService::ACTOR_ADMIN,
            actorId: 7,
            oldValues: ['status' => 'pending'],
            newValues: ['status' => 'approved'],
            ipAddress: '10.0.0.1',
        );

        $this->assertSame('vendor_kyc.approve', $log->action);
        $this->assertSame(7, (int) $log->actor_id);
        $this->assertSame(['status' => 'approved'], $log->new_values);
    }

    public function test_audit_logs_cannot_be_updated(): void
    {
        $log = (new AuditLogService(new AuditLog()))->record('a.b', AuditLogService::ACTOR_SYSTEM, null);

        $this->expectException(LogicException::class);
        $log->update(['action' => 'changed']);
    }

    public function test_audit_logs_cannot_be_deleted(): void
    {
        $log = (new AuditLogService(new AuditLog()))->record('a.b', AuditLogService::ACTOR_SYSTEM, null);

        $this->expectException(LogicException::class);
        $log->delete();
    }
}
