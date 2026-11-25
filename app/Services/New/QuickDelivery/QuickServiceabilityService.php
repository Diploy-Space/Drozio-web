<?php

namespace App\Services\New\QuickDelivery;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class QuickServiceabilityService
{
    public function __construct(
        private readonly QuickStoreService $quickStoreService,
        private readonly QuickDistanceService $distanceService,
    ) {}

    public function check(?float $latitude, ?float $longitude, ?string $pincode): array
    {
        $stores = $this->quickStoreService->getServiceable($latitude, $longitude, $pincode);

        return [
            'serviceable' => $stores->isNotEmpty(),
            'stores' => $stores,
            'nearest_store' => $stores->first(),
        ];
    }

    public function getEligibleStores(array $customerAddress): Collection
    {
        $coordinates = $this->resolveCoordinates($customerAddress);

        if ($coordinates === null) {
            return new Collection();
        }

        return $this->quickStoreService
            ->getServiceable($coordinates['latitude'], $coordinates['longitude'], null)
            ->map(function ($store) {
                $shop = $store->shop;
                $shop->setAttribute('quick_distance_km', $store->distance_km);
                $shop->setAttribute('quick_store_id', $store->id);

                return $shop;
            })
            ->values()
            ->pipe(fn ($shops) => new Collection($shops->all()));
    }

    private function resolveCoordinates(array $customerAddress): ?array
    {
        $latitude = $customerAddress['latitude'] ?? null;
        $longitude = $customerAddress['longitude'] ?? null;

        if ($this->distanceService->isValidCoordinate($latitude, $longitude)) {
            return ['latitude' => (float) $latitude, 'longitude' => (float) $longitude];
        }

        $addressText = trim((string) ($customerAddress['address'] ?? ''));

        return $addressText === '' ? null : $this->geocode($addressText);
    }

    private function geocode(string $address): ?array
    {
        if (config('quick_delivery.geocoding.driver', 'none') !== 'photon') {
            return null;
        }

        $query = $address;
        $suffix = trim((string) config('quick_delivery.geocoding.address_suffix', ''));

        if ($suffix !== '' && stripos($query, $suffix) === false) {
            $query .= ', '.$suffix;
        }

        $cacheKey = 'quick:customer:geocode:'.hash('sha256', mb_strtolower($query));
        $cached = Cache::get($cacheKey);

        if (is_array($cached)) {
            return ($cached['found'] ?? false) ? $cached['coordinates'] : null;
        }

        try {
            $response = Http::acceptJson()
                ->withHeaders(['User-Agent' => (string) config('quick_delivery.geocoding.user_agent', 'DROJIO-Quick/1.0')])
                ->connectTimeout(3)
                ->timeout(8)
                ->get((string) config('quick_delivery.geocoding.endpoint'), [
                    'q' => $query,
                    'countrycode' => config('quick_delivery.geocoding.country_code'),
                    'limit' => 5,
                    'lang' => 'en',
                ]);

            if (! $response->successful()) {
                Log::warning('Quick: geocoder HTTP failure', ['status' => $response->status()]);

                return null;
            }

            foreach ((array) $response->json('features', []) as $feature) {
                $type = strtolower((string) ($feature['properties']['osm_value'] ?? $feature['properties']['type'] ?? ''));

                if (in_array($type, ['country', 'state', 'county', 'city', 'town'], true)) {
                    continue;
                }

                $longitude = $feature['geometry']['coordinates'][0] ?? null;
                $latitude = $feature['geometry']['coordinates'][1] ?? null;

                if ($this->distanceService->isValidCoordinate($latitude, $longitude)) {
                    $coordinates = ['latitude' => (float) $latitude, 'longitude' => (float) $longitude];
                    Cache::put($cacheKey, ['found' => true, 'coordinates' => $coordinates], now()->addDays(30));

                    return $coordinates;
                }
            }

            Cache::put($cacheKey, ['found' => false], now()->addMinutes(3));

            return null;
        } catch (Throwable $exception) {
            Log::warning('Quick: geocoder request failed', ['type' => $exception::class]);

            return null;
        }
    }
}
