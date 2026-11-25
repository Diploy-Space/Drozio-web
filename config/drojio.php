<?php

return [
    'idempotency_ttl_hours' => (int) env('DROJIO_IDEMPOTENCY_TTL_HOURS', 24),

    'providers' => [
        'shiprocket' => 'Shiprocket',
        'sandbox_kyc' => 'Sandbox KYC',
        'whatsapp' => 'WhatsApp',
        'voice' => 'AI voice call',
        'ai' => 'AI provider',
    ],
];
