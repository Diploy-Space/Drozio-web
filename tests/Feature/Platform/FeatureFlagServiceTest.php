<?php

namespace Tests\Feature\Platform;

use App\Models\FeatureFlag;
use App\Services\New\Platform\FeatureFlagService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class FeatureFlagServiceTest extends TestCase
{
    use DatabaseTransactions;

    public function test_seeded_flags_start_disabled_and_can_be_enabled(): void
    {
        $service = new FeatureFlagService(new FeatureFlag());
        $flag = $service->findBy(['flag_key' => 'quick_delivery']);

        $this->assertNotNull($flag);
        $this->assertFalse($service->isEnabled('quick_delivery'));

        $service->updateStatus($flag->id, true, 1);

        $this->assertTrue($service->isEnabled('quick_delivery'));
    }

    public function test_an_unknown_flag_is_disabled(): void
    {
        $this->assertFalse((new FeatureFlagService(new FeatureFlag()))->isEnabled('does_not_exist'));
    }
}
