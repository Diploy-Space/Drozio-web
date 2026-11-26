<?php

namespace Tests\Feature\Wholesale\Fulfilment\Concerns;

use Illuminate\Database\Eloquent\Model;
use Modules\Wholesale\app\Services\New\ShiprocketGateway;

class FakeShiprocketGateway extends ShiprocketGateway
{
    public bool $available = true;

    public ?array $quoteResult = ['total_cost' => 640.0, 'currency' => 'INR'];

    public ?array $bookResult = ['awb' => 'AWB1234567', 'consignment_id' => 'AWB1234567', 'fee' => 612.5, 'courier_name' => 'Blue Dart'];

    public array $bookCalls = [];

    public function isAvailable(): bool
    {
        return $this->available;
    }

    public function quote(Model $order, array $input): ?array
    {
        return $this->quoteResult;
    }

    public function book(Model $order, array $input): ?array
    {
        $this->bookCalls[] = [$order->id, $input];

        return $this->bookResult;
    }
}
