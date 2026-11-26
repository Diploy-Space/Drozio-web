<?php

namespace App\Http\Controllers\Admin\QuickDelivery;

use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\QuickStore\SaveRequest;
use App\Services\New\Platform\AuditLogService;
use App\Services\New\QuickDelivery\QuickServiceZoneService;
use App\Services\New\QuickDelivery\QuickStoreService;
use App\Services\New\ShopService;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class QuickStoreController extends BaseController
{
    public function __construct(
        private readonly QuickStoreService $quickStoreService,
        private readonly QuickServiceZoneService $zoneService,
        private readonly ShopService $shopService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function index(?Request $request, ?string $type = null): View
    {
        $filters = array_filter(['is_enabled' => $request?->query('is_enabled')], static fn ($value) => $value !== null && $value !== '');

        return view('admin-views.quick-delivery.stores', [
            'stores' => $this->quickStoreService->getList(
                searchValue: $request?->query('searchValue'),
                dataLimit: (int) (getWebConfig(name: 'pagination_limit') ?: 25),
                page: $request?->integer('page') ?: null,
                relations: ['shop', 'serviceZone'],
                withCount: ['inventory'],
                filters: $filters,
            ),
            'searchValue' => $request?->query('searchValue'),
            'filters' => $filters,
        ]);
    }

    public function form(?int $id = null): View|RedirectResponse
    {
        $store = $id === null ? null : $this->quickStoreService->find($id);

        if ($id !== null && $store === null) {
            ToastMagic::error(translate('Quick store not found'));

            return redirect()->route('admin.settings.quick-delivery.stores.index');
        }

        return view('admin-views.quick-delivery.store-form', [
            'store' => $store,
            'zones' => $this->zoneService->getList(dataLimit: 'all'),
            'shops' => $this->shopService->getList(dataLimit: 'all', filters: ['author_type' => ShopService::AUTHOR_TYPE_VENDOR, ShopService::FILTER_SELLER_APPROVED => true]),
        ]);
    }

    public function save(SaveRequest $request, ?int $id = null): RedirectResponse
    {
        $data = $request->validated();
        $data['is_enabled'] = $request->boolean('is_enabled');
        $data['is_accepting_orders'] = $request->boolean('is_accepting_orders');
        $data['opens_at'] = $request->filled('opens_at') ? $data['opens_at'].':00' : null;
        $data['closes_at'] = $request->filled('closes_at') ? $data['closes_at'].':00' : null;

        $store = $id === null ? $this->quickStoreService->create($data) : $this->quickStoreService->update($id, $data);

        if ($store === null) {
            ToastMagic::error(translate('Quick store not found'));

            return back();
        }

        $this->auditLogService->record(
            action: $id === null ? 'quick_store.created' : 'quick_store.updated',
            actorType: AuditLogService::ACTOR_ADMIN,
            actorId: (int) auth('admin')->id(),
            subject: $store,
            newValues: $store->only(['shop_id', 'service_zone_id', 'latitude', 'longitude', 'is_enabled', 'is_accepting_orders']),
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        ToastMagic::success(translate('Quick store saved successfully'));

        return redirect()->route('admin.settings.quick-delivery.stores.index');
    }

    public function updateStatus(Request $request, int $id): RedirectResponse
    {
        $status = $request->boolean('status');

        $this->quickStoreService->updateStatus($id, $status);
        $this->auditLogService->record(
            action: 'quick_store.status_changed',
            actorType: AuditLogService::ACTOR_ADMIN,
            actorId: (int) auth('admin')->id(),
            newValues: ['quick_store_id' => $id, 'is_enabled' => $status],
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        ToastMagic::success(translate('Quick store updated successfully'));

        return back();
    }
}
