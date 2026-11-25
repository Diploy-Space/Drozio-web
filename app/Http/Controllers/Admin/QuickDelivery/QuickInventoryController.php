<?php

namespace App\Http\Controllers\Admin\QuickDelivery;

use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\QuickInventory\SaveRequest;
use App\Services\New\Platform\AuditLogService;
use App\Services\New\QuickDelivery\QuickInventoryService;
use App\Services\New\QuickDelivery\QuickStoreService;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class QuickInventoryController extends BaseController
{
    public function __construct(
        private readonly QuickInventoryService $inventoryService,
        private readonly QuickStoreService $quickStoreService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function index(Request $request, int $storeId): View|RedirectResponse
    {
        $store = $this->quickStoreService->find($storeId);

        if ($store === null) {
            ToastMagic::error(translate('Quick store not found'));

            return redirect()->route('admin.settings.quick-delivery.stores.index');
        }

        return view('admin-views.quick-delivery.inventory', [
            'store' => $store,
            'items' => $this->inventoryService->getList(
                searchValue: $request->query('searchValue'),
                dataLimit: (int) (getWebConfig(name: 'pagination_limit') ?: 25),
                page: $request->integer('page') ?: null,
                relations: ['product'],
                filters: ['quick_store_id' => $storeId],
            ),
            'searchValue' => $request->query('searchValue'),
        ]);
    }

    public function save(SaveRequest $request, int $storeId): RedirectResponse
    {
        if ($this->quickStoreService->find($storeId) === null) {
            ToastMagic::error(translate('Quick store not found'));

            return back();
        }

        $inventory = $this->inventoryService->create([
            'quick_store_id' => $storeId,
            'product_id' => $request->integer('product_id'),
            'stock_quantity' => $request->integer('stock_quantity'),
            'is_active' => $request->boolean('is_active'),
        ]);

        $this->auditLogService->record(
            action: 'quick_inventory.saved',
            actorType: AuditLogService::ACTOR_ADMIN,
            actorId: (int) auth('admin')->id(),
            subject: $inventory,
            newValues: $inventory->only(['quick_store_id', 'product_id', 'stock_quantity', 'is_active']),
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        ToastMagic::success(translate('Quick inventory saved successfully'));

        return back();
    }

    public function delete(int $storeId, int $id): RedirectResponse
    {
        $inventory = $this->inventoryService->findBy(['id' => $id, 'quick_store_id' => $storeId]);

        if ($inventory === null) {
            ToastMagic::error(translate('Inventory item not found'));

            return back();
        }

        $this->inventoryService->delete($id)
            ? ToastMagic::success(translate('Inventory item removed successfully'))
            : ToastMagic::error(translate('Stock is reserved for open orders and cannot be removed'));

        return back();
    }
}
