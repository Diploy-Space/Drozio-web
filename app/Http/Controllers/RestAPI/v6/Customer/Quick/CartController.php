<?php

namespace App\Http\Controllers\RestAPI\v6\Customer\Quick;

use App\Http\Controllers\RestAPI\v6\BaseApiController;
use App\Http\Requests\Customer\Quick\AddItemRequest;
use App\Http\Requests\Customer\Quick\QuoteRequest;
use App\Http\Requests\Customer\Quick\UpdateItemRequest;
use App\Http\Resources\V6\Customer\Quick\CartResource;
use App\Services\New\QuickDelivery\QuickCartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController extends BaseApiController
{
    public function __construct(private readonly QuickCartService $quickCartService) {}

    public function getCart(Request $request): JsonResponse
    {
        $cart = $this->quickCartService->findBy(['customer_id' => $request->user('api')->id]);

        return $this->responseFormatter(
            config: config('response.data_fetched'),
            content: ['data' => $cart === null ? null : new CartResource($cart)],
        );
    }

    public function addItem(AddItemRequest $request): JsonResponse
    {
        $result = $this->quickCartService->addItem(
            customerId: $request->user('api')->id,
            quickStoreId: $request->integer('store_id'),
            productId: $request->integer('product_id'),
            quantity: $request->integer('quantity'),
        );

        return $this->cartResult($result, 'response.default_store_200');
    }

    public function updateItem(UpdateItemRequest $request, int $itemId): JsonResponse
    {
        $result = $this->quickCartService->updateItem($request->user('api')->id, $itemId, $request->integer('quantity'));

        return $this->cartResult($result, 'response.data_updated');
    }

    public function removeItem(Request $request, int $itemId): JsonResponse
    {
        if (! $this->quickCartService->removeItem($request->user('api')->id, $itemId)) {
            return $this->responseFormatter(config: config('response.not_found_404'));
        }

        return $this->responseFormatter(config: config('response.deleted'));
    }

    public function quote(QuoteRequest $request): JsonResponse
    {
        $cart = $this->quickCartService->findBy(['customer_id' => $request->user('api')->id]);

        if ($cart === null || $cart->items->isEmpty()) {
            return $this->responseFormatter(
                config: config('response.unprocessable_entity_422'),
                errors: [['error_code' => 'quick_cart_empty', 'message' => translate('Your quick cart is empty')]],
            );
        }

        return $this->responseFormatter(
            config: config('response.data_fetched'),
            content: ['data' => $this->quickCartService->quote($cart, (float) $request->input('latitude'), (float) $request->input('longitude'))],
        );
    }

    private function cartResult(array $result, string $successConfig): JsonResponse
    {
        if (! $result['status']) {
            return $this->responseFormatter(
                config: config('response.unprocessable_entity_422'),
                errors: [['error_code' => $result['reason'], 'message' => $this->reasonMessage($result['reason'])]],
            );
        }

        return $this->responseFormatter(
            config: config($successConfig),
            content: ['data' => new CartResource($result['cart'])],
        );
    }

    private function reasonMessage(string $reason): string
    {
        return match ($reason) {
            QuickCartService::REASON_NOT_AVAILABLE => translate('This product is not available at the selected store'),
            QuickCartService::REASON_STOCK_LIMITED => translate('Sorry stock is limited'),
            QuickCartService::REASON_BELOW_MINIMUM_QUANTITY => translate('Quantity is below the minimum order quantity'),
            QuickCartService::REASON_STORE_MISMATCH => translate('Your quick cart has items from another store. Clear it to switch stores'),
            QuickCartService::REASON_VARIANTS_UNSUPPORTED => translate('This product is not available for quick delivery'),
            QuickCartService::REASON_ITEM_NOT_FOUND => translate('Cart item not found'),
            default => translate('Something went wrong'),
        };
    }
}
