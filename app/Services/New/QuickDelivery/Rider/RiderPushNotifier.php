<?php

namespace App\Services\New\QuickDelivery\Rider;

use App\Traits\PushNotificationTrait;
use Illuminate\Support\Facades\Log;
use Throwable;

class RiderPushNotifier
{
    use PushNotificationTrait;

    public function notify(?string $fcmToken, string $title, string $body, int $orderId): bool
    {
        if (blank($fcmToken)) {
            return false;
        }

        try {
            $this->sendPushNotificationToDevice($fcmToken, [
                'title' => $title,
                'description' => $body,
                'order_id' => $orderId,
                'image' => '',
                'type' => 'quick_delivery',
            ]);

            return true;
        } catch (Throwable $exception) {
            Log::warning('Quick: rider push failed', ['type' => $exception::class]);

            return false;
        }
    }
}
