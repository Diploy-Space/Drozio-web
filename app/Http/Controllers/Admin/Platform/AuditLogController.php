<?php

namespace App\Http\Controllers\Admin\Platform;

use App\Http\Controllers\BaseController;
use App\Services\New\Platform\AuditLogService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class AuditLogController extends BaseController
{
    public function __construct(private readonly AuditLogService $auditLogService) {}

    public function index(?Request $request, ?string $type = null): View
    {
        $filters = array_filter([
            'action' => $request?->query('action'),
            'actor_type' => $request?->query('actor_type'),
        ]);

        return view('admin-views.platform.audit-logs', [
            'logs' => $this->auditLogService->getList(
                searchValue: $request?->query('searchValue'),
                dataLimit: (int) (getWebConfig(name: 'pagination_limit') ?: 25),
                page: $request?->integer('page') ?: null,
                filters: $filters,
            ),
            'actions' => $this->auditLogService->getActionList(),
            'filters' => $filters,
            'searchValue' => $request?->query('searchValue'),
        ]);
    }
}
