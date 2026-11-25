<?php

namespace App\Services\New\QuickDelivery\Escalation;

interface EscalationChannel
{
    public function send(array $context): array;
}
