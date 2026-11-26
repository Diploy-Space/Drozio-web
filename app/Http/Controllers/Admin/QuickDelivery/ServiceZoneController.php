<?php

namespace App\Http\Controllers\Admin\QuickDelivery;

use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\QuickZone\SaveRequest;
use App\Services\New\Platform\AuditLogService;
use App\Services\New\QuickDelivery\QuickServiceZoneService;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ServiceZoneController extends BaseController
{
    public function __construct(
        private readonly QuickServiceZoneService $zoneService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function index(?Request $request, ?string $type = null): View
    {
        return view('admin-views.quick-delivery.zones', [
            'zones' => $this->zoneService->getList(
                searchValue: $request?->query('searchValue'),
                dataLimit: (int) (getWebConfig(name: 'pagination_limit') ?: 25),
                page: $request?->integer('page') ?: null,
                withCount: ['stores'],
            ),
            'editing' => $request?->integer('edit') ? $this->zoneService->find($request->integer('edit')) : null,
            'searchValue' => $request?->query('searchValue'),
        ]);
    }

    public function save(SaveRequest $request, ?int $id = null): RedirectResponse
    {
        $data = $request->validated();
        $data['is_active'] = $request->boolean('is_active');
        $data['free_delivery_over'] = $request->filled('free_delivery_over') ? $data['free_delivery_over'] : null;
        $data['opens_at'] .= ':00';
        $data['closes_at'] .= ':00';

        $zone = $id === null ? $this->zoneService->create($data) : $this->zoneService->update($id, $data);

        if ($zone === null) {
            ToastMagic::error(translate('Service zone not found'));

            return back();
        }

        $this->auditLogService->record(
            action: $id === null ? 'quick_zone.created' : 'quick_zone.updated',
            actorType: AuditLogService::ACTOR_ADMIN,
            actorId: (int) auth('admin')->id(),
            subject: $zone,
            newValues: $zone->only(['name', 'radius_km', 'opens_at', 'closes_at', 'delivery_target_minutes', 'is_active']),
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        ToastMagic::success(translate('Service zone saved successfully'));

        return redirect()->route('admin.settings.quick-delivery.zones.index');
    }

    public function delete(Request $request, int $id): RedirectResponse
    {
        $zone = $this->zoneService->find($id);

        if ($zone !== null) {
            $this->zoneService->delete($id);
            $this->auditLogService->record(
                action: 'quick_zone.deleted',
                actorType: AuditLogService::ACTOR_ADMIN,
                actorId: (int) auth('admin')->id(),
                subject: $zone,
                oldValues: ['name' => $zone->name],
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
            );
        }

        ToastMagic::success(translate('Service zone deleted successfully'));

        return back();
    }
}
