<?php

namespace App\Events\Quick;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

class RiderLocationUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public readonly int $orderId,
        public readonly float $latitude,
        public readonly float $longitude,
        public readonly string $recordedAt,
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('quick.orders.'.$this->orderId)];
    }

    public function broadcastAs(): string
    {
        return 'rider.location';
    }

    public function broadcastWith(): array
    {
        return ['order_id' => $this->orderId, 'latitude' => $this->latitude, 'longitude' => $this->longitude, 'recorded_at' => $this->recordedAt];
    }
}
