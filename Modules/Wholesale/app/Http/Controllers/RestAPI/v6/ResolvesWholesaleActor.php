<?php

namespace Modules\Wholesale\app\Http\Controllers\RestAPI\v6;

use App\Services\New\Auth\VendorAuthService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Modules\Wholesale\app\Services\New\FulfilmentService;

trait ResolvesWholesaleActor
{
    private function resolveActor(Request $request): ?array
    {
        $segments = explode(' ', (string) $request->header('authorization'));
        $token = count($segments) === 2 && strtolower($segments[0]) === 'bearer' ? $segments[1] : null;

        if ($token === null) {
            return null;
        }

        if (! ctype_alnum($token)) {
            $customerId = auth('api')->id();

            return $customerId === null ? null : ['type' => 'customer', 'id' => (int) $customerId];
        }

        if (strlen($token) < 30) {
            return null;
        }

        $vendorAuthService = app(VendorAuthService::class);
        $seller = $vendorAuthService->findByAccessToken($token);

        return $seller !== null && $vendorAuthService->accountStatusReason($seller) === null ? ['type' => 'seller', 'id' => (int) $seller->id] : null;
    }

    private function findActorOrder(FulfilmentService $fulfilmentService, int $orderId, array $actor): ?Model
    {
        return $actor['type'] === 'seller'
            ? $fulfilmentService->findOrderForSeller($orderId, $actor['id'])
            : $fulfilmentService->findOrderForCustomer($orderId, $actor['id']);
    }
}
