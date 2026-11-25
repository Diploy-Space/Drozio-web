<?php

namespace App\Http\Controllers\Admin\QuickDelivery;

use App\Http\Controllers\BaseController;
use App\Models\RiderAssignment;
use App\Services\New\Platform\AuditLogService;
use App\Services\New\QuickDelivery\Rider\RiderAssignmentService;
use App\Services\New\QuickDelivery\Rider\RiderLocationService;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DispatchBoardController extends BaseController
{
    private const STATUSES = [
        RiderAssignment::STATUS_OFFERED,
        RiderAssignment::STATUS_ACCEPTED,
        RiderAssignment::STATUS_PICKED_UP,
        RiderAssignment::STATUS_COMPLETED,
        RiderAssignment::STATUS_REJECTED,
        RiderAssignment::STATUS_EXPIRED,
        RiderAssignment::STATUS_CANCELLED,
        RiderAssignment::STATUS_FAILED,
    ];

    public function __construct(
        private readonly RiderAssignmentService $assignmentService,
        private readonly RiderLocationService $locationService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function index(?Request $request, ?string $type = null): View
    {
        $status = in_array($request?->query('status'), self::STATUSES, true) ? $request->query('status') : null;

        $assignments = $this->assignmentService->getList(
            searchValue: $request?->query('searchValue'),
            dataLimit: (int) (getWebConfig(name: 'pagination_limit') ?: 25),
            page: $request?->integer('page') ?: null,
            relations: ['rider', 'orderMeta.quickStore.shop'],
            filters: $status === null ? [] : ['status' => $status],
        );

        return view('admin-views.quick-delivery.dispatch-board', [
            'assignments' => $assignments,
            'locations' => collect($assignments->items())
                ->filter(fn ($assignment) => $assignment->isActive())
                ->mapWithKeys(fn ($assignment) => [$assignment->id => $this->locationService->findLatestForOrder($assignment->order_id, $assignment->rider_id)]),
            'statuses' => self::STATUSES,
            'status' => $status,
            'searchValue' => $request?->query('searchValue'),
        ]);
    }

    public function release(Request $request, int $id): RedirectResponse
    {
        $released = $this->assignmentService->release($id);

        if ($released === null) {
            ToastMagic::error(translate('This assignment can no longer be released'));

            return back();
        }

        $this->auditLogService->record(
            action: 'quick_dispatch.rider_released',
            actorType: AuditLogService::ACTOR_ADMIN,
            actorId: (int) auth('admin')->id(),
            subject: $released,
            newValues: ['order_id' => $released->order_id, 'rider_id' => $released->rider_id],
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        ToastMagic::success(translate('Rider released. The order will be offered to the next rider'));

        return back();
    }
}
