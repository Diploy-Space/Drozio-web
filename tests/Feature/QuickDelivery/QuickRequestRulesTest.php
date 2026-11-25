<?php

namespace Tests\Feature\QuickDelivery;

use App\Http\Requests\Customer\Quick\LocationRequest;
use App\Http\Requests\Vendor\Quick\RejectRequest;
use App\Http\Requests\Vendor\Quick\SettingsRequest;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class QuickRequestRulesTest extends TestCase
{
    private function passes(string $request, array $data): bool
    {
        return Validator::make($data, (new $request())->rules())->passes();
    }

    public function test_location_needs_coordinates_or_a_pincode(): void
    {
        $this->assertTrue($this->passes(LocationRequest::class, ['latitude' => 23.8, 'longitude' => 90.4]));
        $this->assertTrue($this->passes(LocationRequest::class, ['pincode' => '1207']));
        $this->assertFalse($this->passes(LocationRequest::class, []));
    }

    public function test_location_rejects_half_a_coordinate_and_out_of_range_values(): void
    {
        $this->assertFalse($this->passes(LocationRequest::class, ['latitude' => 23.8]));
        $this->assertFalse($this->passes(LocationRequest::class, ['latitude' => 123, 'longitude' => 90]));
        $this->assertFalse($this->passes(LocationRequest::class, ['pincode' => '12<script>']));
    }

    public function test_vendor_settings_accept_partial_updates_within_limits(): void
    {
        $this->assertTrue($this->passes(SettingsRequest::class, ['is_accepting_orders' => false]));
        $this->assertTrue($this->passes(SettingsRequest::class, ['opens_at' => '09:00', 'closes_at' => '21:30', 'prep_time_minutes' => 15]));
        $this->assertFalse($this->passes(SettingsRequest::class, ['prep_time_minutes' => 0]));
        $this->assertFalse($this->passes(SettingsRequest::class, ['prep_time_minutes' => 500]));
        $this->assertFalse($this->passes(SettingsRequest::class, ['opens_at' => '25:00']));
    }

    public function test_vendor_settings_cannot_carry_admin_controlled_fields(): void
    {
        $rules = (new SettingsRequest())->rules();

        foreach (['is_enabled', 'latitude', 'longitude', 'service_zone_id', 'radius_km', 'shop_id'] as $adminField) {
            $this->assertArrayNotHasKey($adminField, $rules);
        }
    }

    public function test_rejecting_an_order_needs_a_reason(): void
    {
        $this->assertFalse($this->passes(RejectRequest::class, []));
        $this->assertFalse($this->passes(RejectRequest::class, ['reason' => 'x']));
        $this->assertTrue($this->passes(RejectRequest::class, ['reason' => 'Out of stock']));
    }
}
