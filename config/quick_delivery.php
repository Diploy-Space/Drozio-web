<?php

return [
    'default_radius_km' => (float) env('QUICK_DEFAULT_RADIUS_KM', 5),
    'default_opens_at' => env('QUICK_DEFAULT_OPENS_AT', '08:00:00'),
    'default_closes_at' => env('QUICK_DEFAULT_CLOSES_AT', '22:00:00'),
    'default_target_minutes' => (int) env('QUICK_DEFAULT_TARGET_MINUTES', 30),
    'default_minutes_per_km' => (int) env('QUICK_DEFAULT_MINUTES_PER_KM', 4),
    'default_rider_buffer_minutes' => (int) env('QUICK_DEFAULT_RIDER_BUFFER_MINUTES', 5),
    'default_calling_code' => env('QUICK_DEFAULT_CALLING_CODE', ''),
    'vendor_accept_seconds' => (int) env('QUICK_VENDOR_ACCEPT_SECONDS', 180),
    'rider_offer_ttl_seconds' => (int) env('QUICK_RIDER_OFFER_TTL_SECONDS', 45),
    'rider_max_offers_per_order' => (int) env('QUICK_RIDER_MAX_OFFERS', 5),
    'rider_search_radius_km' => (float) env('QUICK_RIDER_SEARCH_RADIUS_KM', 5),
    'rider_location_fresh_seconds' => (int) env('QUICK_RIDER_LOCATION_FRESH_SECONDS', 300),
    'rider_location_retention_days' => (int) env('QUICK_RIDER_LOCATION_RETENTION_DAYS', 7),
    'reservation_ttl_minutes' => (int) env('QUICK_RESERVATION_TTL_MINUTES', 10),
    'max_product_ids' => max(1, (int) env('QUICK_MAX_PRODUCT_IDS', 10000)),
    'geocoding' => [
        'driver' => env('QUICK_GEOCODING_DRIVER', 'photon'),
        'endpoint' => env('QUICK_GEOCODING_ENDPOINT', 'https://photon.komoot.io/api/'),
        'country_code' => env('QUICK_GEOCODING_COUNTRY_CODE', 'BD'),
        'address_suffix' => env('QUICK_GEOCODING_ADDRESS_SUFFIX', 'Bangladesh'),
        'user_agent' => env('QUICK_GEOCODING_USER_AGENT', 'DROJIO-Quick/1.0'),
    ],
];
