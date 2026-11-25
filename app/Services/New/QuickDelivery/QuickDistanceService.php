<?php

namespace App\Services\New\QuickDelivery;

class QuickDistanceService
{
    private const EARTH_RADIUS_KM = 6371.0088;

    public function kilometres(float $fromLatitude, float $fromLongitude, float $toLatitude, float $toLongitude): float
    {
        $deltaLatitude = deg2rad($toLatitude - $fromLatitude);
        $deltaLongitude = deg2rad($toLongitude - $fromLongitude);
        $haversine = sin($deltaLatitude / 2) ** 2
            + cos(deg2rad($fromLatitude)) * cos(deg2rad($toLatitude)) * sin($deltaLongitude / 2) ** 2;

        return self::EARTH_RADIUS_KM * 2 * asin(min(1.0, sqrt(max(0.0, $haversine))));
    }

    public function boundingBox(float $latitude, float $longitude, float $radiusKm): array
    {
        $latitudeDelta = rad2deg($radiusKm / self::EARTH_RADIUS_KM);
        $longitudeDelta = rad2deg($radiusKm / (self::EARTH_RADIUS_KM * max(0.01, cos(deg2rad($latitude)))));

        return [
            'min_latitude' => $latitude - $latitudeDelta,
            'max_latitude' => $latitude + $latitudeDelta,
            'min_longitude' => $longitude - $longitudeDelta,
            'max_longitude' => $longitude + $longitudeDelta,
        ];
    }

    public function isValidCoordinate(mixed $latitude, mixed $longitude): bool
    {
        if (! is_numeric($latitude) || ! is_numeric($longitude)) {
            return false;
        }

        $latitude = (float) $latitude;
        $longitude = (float) $longitude;

        return abs($latitude) <= 90 && abs($longitude) <= 180 && ! ($latitude === 0.0 && $longitude === 0.0);
    }
}
