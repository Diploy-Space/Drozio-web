<?php

namespace Tests\Feature\QuickDelivery;

use App\Models\QuickServiceZone;
use App\Models\QuickStore;
use App\Services\New\QuickDelivery\QuickDistanceService;
use App\Services\New\QuickDelivery\QuickServiceZoneService;
use App\Services\New\QuickDelivery\QuickStoreService;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class QuickStoreRulesTest extends TestCase
{
    private function zoneService(): QuickServiceZoneService
    {
        return new QuickServiceZoneService(new QuickServiceZone());
    }

    private function storeService(): QuickStoreService
    {
        return new QuickStoreService(new QuickStore(), new QuickDistanceService(), $this->zoneService());
    }

    private function store(array $attributes = []): QuickStore
    {
        return new QuickStore(array_merge(['latitude' => 23.0, 'longitude' => 90.0, 'prep_time_minutes' => 10], $attributes));
    }

    public function test_store_is_open_inside_default_hours_and_closed_outside(): void
    {
        config(['app.timezone' => 'UTC', 'quick_delivery.default_opens_at' => '08:00:00', 'quick_delivery.default_closes_at' => '22:00:00']);
        $service = $this->storeService();

        $this->assertTrue($service->isOpenNow($this->store(), Carbon::parse('2026-11-27 12:00:00', 'UTC')));
        $this->assertFalse($service->isOpenNow($this->store(), Carbon::parse('2026-11-27 23:00:00', 'UTC')));
        $this->assertFalse($service->isOpenNow($this->store(), Carbon::parse('2026-11-27 07:59:00', 'UTC')));
    }

    public function test_store_hours_override_zone_hours_and_may_cross_midnight(): void
    {
        config(['app.timezone' => 'UTC']);
        $store = $this->store(['opens_at' => '20:00:00', 'closes_at' => '02:00:00']);
        $service = $this->storeService();

        $this->assertTrue($service->isOpenNow($store, Carbon::parse('2026-11-27 23:30:00', 'UTC')));
        $this->assertTrue($service->isOpenNow($store, Carbon::parse('2026-11-27 01:00:00', 'UTC')));
        $this->assertFalse($service->isOpenNow($store, Carbon::parse('2026-11-27 12:00:00', 'UTC')));
    }

    public function test_estimate_is_calculated_from_prep_travel_and_buffer(): void
    {
        config(['quick_delivery.default_minutes_per_km' => 4, 'quick_delivery.default_rider_buffer_minutes' => 5, 'quick_delivery.default_target_minutes' => 30]);

        $estimate = $this->storeService()->estimateDeliveryMinutes($this->store(), 2.0);

        $this->assertSame(23, $estimate['estimated_minutes']);
        $this->assertSame(30, $estimate['target_minutes']);
        $this->assertTrue($estimate['within_target']);
    }

    public function test_a_far_store_is_reported_as_outside_the_target_rather_than_promised(): void
    {
        config(['quick_delivery.default_minutes_per_km' => 4, 'quick_delivery.default_rider_buffer_minutes' => 5, 'quick_delivery.default_target_minutes' => 30]);

        $estimate = $this->storeService()->estimateDeliveryMinutes($this->store(['prep_time_minutes' => 15]), 5.0);

        $this->assertSame(40, $estimate['estimated_minutes']);
        $this->assertFalse($estimate['within_target']);
    }

    public function test_delivery_fee_is_base_plus_distance_and_free_over_threshold(): void
    {
        $zone = new QuickServiceZone(['base_fee' => '20.00', 'per_km_fee' => '5.00', 'free_delivery_over' => '500.00']);
        $service = $this->zoneService();

        $this->assertSame('30.00', $service->calculateDeliveryFee($zone, 2.0, 100.0));
        $this->assertSame('0.00', $service->calculateDeliveryFee($zone, 2.0, 500.0));
    }

    public function test_default_zone_uses_the_configured_radius(): void
    {
        config(['quick_delivery.default_radius_km' => 5.0]);

        $zone = $this->zoneService()->resolveForStore(null);

        $this->assertSame(5.0, (float) $zone->radius_km);
        $this->assertTrue($zone->is_active);
    }

    public function test_pincodes_are_split_from_a_comma_separated_string(): void
    {
        $method = new \ReflectionMethod(QuickServiceZoneService::class, 'attributes');
        $method->setAccessible(true);

        $result = $method->invoke($this->zoneService(), ['name' => 'Z', 'pincodes' => '1207, 1209 1212']);

        $this->assertSame(['1207', '1209', '1212'], $result['pincodes']);
    }

    public function test_distance_service_validates_coordinates_and_bounds(): void
    {
        $service = new QuickDistanceService();

        $this->assertTrue($service->isValidCoordinate(23.8, 90.4));
        $this->assertFalse($service->isValidCoordinate(0, 0));
        $this->assertFalse($service->isValidCoordinate(91, 10));
        $this->assertFalse($service->isValidCoordinate('x', 10));

        $box = $service->boundingBox(23.0, 90.0, 5.0);
        $this->assertLessThan(23.0, $box['min_latitude']);
        $this->assertGreaterThan(90.0, $box['max_longitude']);
    }
}
