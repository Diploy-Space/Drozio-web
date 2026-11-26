<?php

namespace App\Http\Controllers\RestAPI\v6\Customer\Quick;

use App\Http\Controllers\RestAPI\v6\BaseApiController;
use App\Http\Requests\Customer\Quick\LocationRequest;
use App\Http\Resources\V6\Customer\Quick\ProductResource;
use App\Http\Resources\V6\Customer\Quick\StoreResource;
use App\Models\QuickStore;
use App\Services\New\QuickDelivery\QuickDistanceService;
use App\Services\New\QuickDelivery\QuickInventoryService;
use App\Services\New\QuickDelivery\QuickServiceabilityService;
use App\Services\New\QuickDelivery\QuickStoreService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StoreController extends BaseApiController
{
    public function __construct(
        private readonly QuickServiceabilityService $serviceabilityService,
        private readonly QuickStoreService $quickStoreService,
        private readonly QuickInventoryService $quickInventoryService,
        private readonly QuickDistanceService $quickDistanceService,
    ) {}

    public function checkServiceability(LocationRequest $request): JsonResponse
    {
        $result = $this->serviceabilityService->check(
            $request->filled('latitude') ? (float) $request->input('latitude') : null,
            $request->filled('longitude') ? (float) $request->input('longitude') : null,
            $request->input('pincode'),
        );

        $nearest = $result['nearest_store'];

        return $this->responseFormatter(
            config: config('response.data_fetched'),
            content: ['data' => [
                'serviceable' => $result['serviceable'],
                'store_count' => $result['stores']->count(),
                'nearest_store' => $nearest === null ? null : new StoreResource($nearest),
                'message' => $result['serviceable']
                    ? translate('Quick delivery is available at your location')
                    : translate('Quick delivery is not available at your location'),
            ]],
        );
    }

    public function getList(LocationRequest $request): JsonResponse
    {
        $limit = (int) $request->input('limit', 20);
        $offset = max(1, (int) $request->input('offset', 1));

        $stores = $this->quickStoreService->getServiceable(
            $request->filled('latitude') ? (float) $request->input('latitude') : null,
            $request->filled('longitude') ? (float) $request->input('longitude') : null,
            $request->input('pincode'),
            $limit * $offset,
        )->slice(($offset - 1) * $limit, $limit)->values();

        return $this->responseFormatter(
            config: config('response.data_fetched'),
            content: [
                'data' => StoreResource::collection($stores),
                'params' => $this->paramsFormatter($request->only(['latitude', 'longitude', 'pincode'])),
            ],
        );
    }

    public function find(Request $request, int $storeId): JsonResponse
    {
        $store = $this->findStore($request, $storeId);

        if ($store === null) {
            return $this->responseFormatter(config: config('response.not_found_404'));
        }

        return $this->responseFormatter(
            config: config('response.data_fetched'),
            content: ['data' => new StoreResource($store)],
        );
    }

    public function getProducts(Request $request, int $storeId): JsonResponse
    {
        $store = $this->findStore($request, $storeId);

        if ($store === null) {
            return $this->responseFormatter(config: config('response.not_found_404'));
        }

        $args = $this->listArgs($request, maxLimit: 50);

        $products = $this->quickInventoryService->getAvailableList(
            quickStoreId: $store->id,
            searchValue: $request->query('search'),
            dataLimit: $args['limit'],
            page: $args['offset'],
            categoryId: $request->integer('category_id') ?: null,
        );

        return $this->responseFormatter(
            config: config('response.data_fetched'),
            content: [
                'data' => ProductResource::collection($products),
                'params' => $this->paramsFormatter($request->only(['search', 'category_id'])),
                'pagination' => $this->paginateFormatter($products),
            ],
        );
    }

    public function findProduct(Request $request, int $productId): JsonResponse
    {
        $storeId = $request->integer('store_id') ?: null;

        $inventory = $this->quickInventoryService->findAvailable($productId, $storeId);

        if ($inventory === null || ! $inventory->quickStore->is_enabled) {
            return $this->responseFormatter(config: config('response.not_found_404'));
        }

        return $this->responseFormatter(
            config: config('response.data_fetched'),
            content: ['data' => new ProductResource($inventory)],
        );
    }

    private function findStore(Request $request, int $storeId): ?QuickStore
    {
        $store = $this->quickStoreService->findBy(['id' => $storeId, 'is_enabled' => true]);

        if ($store === null) {
            return null;
        }

        $latitude = $request->query('latitude');
        $longitude = $request->query('longitude');

        if ($this->quickDistanceService->isValidCoordinate($latitude, $longitude)) {
            $store->setAttribute('distance_km', round($this->quickDistanceService->kilometres((float) $latitude, (float) $longitude, $store->latitude, $store->longitude), 2));
        }

        return $store;
    }
}
