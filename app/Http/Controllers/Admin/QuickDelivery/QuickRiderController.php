<?php

namespace App\Http\Controllers\Admin\QuickDelivery;

use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\QuickRider\SaveRequest;
use App\Services\New\DeliveryManService;
use App\Services\New\Platform\AuditLogService;
use App\Services\New\QuickDelivery\Rider\RiderAssignmentService;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class QuickRiderController extends BaseController
{
    public function __construct(
        private readonly DeliveryManService $deliveryManService,
        private readonly RiderAssignmentService $assignmentService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function index(?Request $request, ?string $type = null): View
    {
        $riders = $this->deliveryManService->getList(
            searchValue: $request?->query('searchValue'),
            dataLimit: (int) (getWebConfig(name: 'pagination_limit') ?: 25),
            page: $request?->integer('page') ?: null,
            filters: ['is_active' => 1, 'seller_id' => DeliveryManService::SELLER_ADMIN],
        );

        return view('admin-views.quick-delivery.riders', [
            'riders' => $riders,
            'activeCounts' => collect($riders->items())->mapWithKeys(fn ($rider) => [$rider->id => $this->assignmentService->countActiveForRider($rider->id)]),
            'searchValue' => $request?->query('searchValue'),
        ]);
    }

    public function save(SaveRequest $request, int $id): RedirectResponse
    {
        $updated = $this->deliveryManService->updateWhere(['id' => $id], [
            'quick_enabled' => $request->boolean('quick_enabled') ? 1 : 0,
            'quick_capacity' => $request->integer('quick_capacity'),
        ]);

        if ($updated === 0 && $this->deliveryManService->find($id) === null) {
            ToastMagic::error(translate('Delivery man not found'));

            return back();
        }

        $this->auditLogService->record(
            action: 'quick_rider.updated',
            actorType: AuditLogService::ACTOR_ADMIN,
            actorId: (int) auth('admin')->id(),
            newValues: ['rider_id' => $id, 'quick_enabled' => $request->boolean('quick_enabled'), 'quick_capacity' => $request->integer('quick_capacity')],
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        ToastMagic::success(translate('Rider settings saved successfully'));

        return back();
    }
}
