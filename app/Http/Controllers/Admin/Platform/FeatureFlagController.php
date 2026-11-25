<?php

namespace App\Http\Controllers\Admin\Platform;

use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\FeatureFlag\UpdateStatusRequest;
use App\Services\New\Platform\AuditLogService;
use App\Services\New\Platform\FeatureFlagService;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FeatureFlagController extends BaseController
{
    public function __construct(
        private readonly FeatureFlagService $featureFlagService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function index(?Request $request, ?string $type = null): View
    {
        return view('admin-views.platform.feature-flags', [
            'flags' => $this->featureFlagService->getList(dataLimit: 'all'),
        ]);
    }

    public function updateStatus(UpdateStatusRequest $request, int $id): RedirectResponse
    {
        $flag = $this->featureFlagService->find($id);

        if ($flag === null) {
            ToastMagic::error(translate('Feature flag not found'));

            return back();
        }

        $status = $request->boolean('status');
        $adminId = (int) auth('admin')->id();

        $this->featureFlagService->updateStatus($id, $status, $adminId);
        $this->auditLogService->record(
            action: 'feature_flag.updated',
            actorType: AuditLogService::ACTOR_ADMIN,
            actorId: $adminId,
            subject: $flag,
            oldValues: ['is_enabled' => $flag->is_enabled],
            newValues: ['is_enabled' => $status],
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        ToastMagic::success(translate('Feature flag updated successfully'));

        return back();
    }
}
