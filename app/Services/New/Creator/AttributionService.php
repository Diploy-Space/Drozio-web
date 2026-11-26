<?php

namespace App\Services\New\Creator;

use App\Models\CreatorAttribution;
use App\Models\CreatorProfile;
use App\Models\Reel;
use App\Services\BaseService;
use Illuminate\Database\Eloquent\Model;

class AttributionService extends BaseService
{
    public function __construct(
        CreatorAttribution $creatorAttribution,
        private readonly AffiliateSettingService $affiliateSettingService,
        private readonly CreatorSettingsService $settings,
    ) {
        parent::__construct($creatorAttribution);
    }

    public function find(mixed $id): ?Model
    {
        return $this->query()->find($id);
    }

    public function recordClick(Reel $reel, int $productId, int $userId): ?Model
    {
        $creator = $reel->creator ?? CreatorProfile::query()->find($reel->creator_id);

        if ($creator === null || ! $creator->isApproved() || (int) $creator->user_id === $userId) {
            return null;
        }

        $setting = $this->affiliateSettingService->findForProduct($productId);

        if ($setting === null || ! $setting->is_enabled || (float) $setting->rate_percent <= 0) {
            return null;
        }

        $campaign = $this->affiliateSettingService->activeCampaign();

        return $this->query()->create([
            'user_id' => $userId,
            'creator_id' => $creator->id,
            'reel_id' => $reel->id,
            'product_id' => $productId,
            'campaign_id' => $campaign?->id,
            'rate_percent' => $this->affiliateSettingService->effectiveRate($setting, $campaign),
            'clicked_at' => now(),
            'expires_at' => now()->addDays((int) $this->settings->value('attribution_window_days')),
        ]);
    }
}
