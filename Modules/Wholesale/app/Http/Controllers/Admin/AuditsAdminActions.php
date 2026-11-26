<?php

namespace Modules\Wholesale\app\Http\Controllers\Admin;

use App\Services\New\Platform\AuditLogService;
use Illuminate\Http\Request;

trait AuditsAdminActions
{
    private function record(Request $request, string $action, array $values): void
    {
        $this->auditLogService->record(
            action: $action,
            actorType: AuditLogService::ACTOR_ADMIN,
            actorId: (int) auth('admin')->id(),
            newValues: $values,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );
    }
}
