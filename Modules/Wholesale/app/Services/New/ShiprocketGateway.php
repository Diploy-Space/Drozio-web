<?php

namespace Modules\Wholesale\app\Services\New;

use App\Services\New\OrderDetailService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Modules\Courier\app\DataTransferObjects\Requests\ItemData;
use Modules\Courier\app\DataTransferObjects\Requests\OrderData;
use Modules\Courier\app\DataTransferObjects\Requests\QuoteData;
use Modules\Courier\app\DataTransferObjects\Requests\RecipientData;
use Modules\Courier\app\Exceptions\CourierException;
use Modules\Courier\app\Services\New\CourierService;
use Modules\Courier\app\Services\New\ProviderRegistry;
use Throwable;

class ShiprocketGateway
{
    public const PROVIDER = 'shiprocket';

    public const TRACKING_URL = 'https://shiprocket.co/tracking/';

    public function __construct(private readonly OrderDetailService $orderDetailService) {}

    public function isAvailable(): bool
    {
        if (! class_exists(CourierService::class) || ! app()->bound(ProviderRegistry::class)) {
            return false;
        }

        try {
            return app(ProviderRegistry::class)->isProviderEnabled(self::PROVIDER);
        } catch (Throwable) {
            return false;
        }
    }

    public function quote(Model $order, array $input): ?array
    {
        $address = $this->address($order);

        try {
            $quote = app(CourierService::class)->estimate(new QuoteData(
                weight: (float) $input['weight_kg'],
                codAmount: 0.0,
                toCountryCode: $address['country'] ?? 'IN',
                toPostalCode: (string) ($address['zip'] ?? ''),
                toCityName: $address['city'] ?? null,
            ), self::PROVIDER);
        } catch (CourierException $exception) {
            Log::warning('Wholesale Shiprocket quote failed', ['order_id' => $order->id, 'message' => $exception->getMessage()]);

            return null;
        }

        return $quote === null ? null : ['total_cost' => $quote->totalCost, 'currency' => $quote->currency ?: 'INR'];
    }

    public function book(Model $order, array $input): ?array
    {
        $address = $this->address($order);

        try {
            $result = app(CourierService::class)->ship(new OrderData(
                hostOrderReference: (string) $order->id,
                recipient: new RecipientData(
                    name: (string) ($address['contact_person_name'] ?? 'Customer'),
                    phone: (string) ($address['phone'] ?? ''),
                    address: (string) ($address['address'] ?? ''),
                    countryCode: $address['country'] ?? 'IN',
                    postalCode: (string) ($address['zip'] ?? ''),
                    cityName: $address['city'] ?? null,
                    stateProvince: $address['state'] ?? null,
                    meta: array_filter(['email' => $address['email'] ?? null]),
                ),
                codAmount: 0.0,
                weight: (float) $input['weight_kg'],
                items: $this->items($order),
                note: $input['note'] ?? null,
                meta: array_filter([
                    'length' => $input['length_cm'] ?? null,
                    'breadth' => $input['breadth_cm'] ?? null,
                    'height' => $input['height_cm'] ?? null,
                    'value' => (float) $order->order_amount,
                ]),
            ), self::PROVIDER);
        } catch (CourierException $exception) {
            Log::warning('Wholesale Shiprocket booking failed', ['order_id' => $order->id, 'message' => $exception->getMessage()]);

            return null;
        }

        return [
            'awb' => $result->trackingCode ?: $result->consignmentId,
            'consignment_id' => $result->consignmentId,
            'fee' => $result->deliveryFee,
            'courier_name' => $result->raw['courier_name'] ?? null,
        ];
    }

    private function address(Model $order): array
    {
        $raw = $order->shipping_address_data;
        $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function items(Model $order): array
    {
        return $this->orderDetailService->getList(dataLimit: 'all', filters: ['order_id' => $order->id])
            ->map(function ($line): ItemData {
                $details = json_decode((string) $line->product_details, true);

                return new ItemData(
                    name: (string) ($details['name'] ?? 'Item '.$line->product_id),
                    quantity: max(1, (int) $line->qty),
                    price: (float) $line->price,
                    sku: (string) $line->product_id,
                );
            })->all();
    }
}
