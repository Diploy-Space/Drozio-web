<?php

namespace App\Services\New\Creator;

use App\Models\AffiliateSetting;
use App\Models\CreatorCampaign;
use App\Models\Product;
use App\Services\BaseService;
use Illuminate\Database\Eloquent\Model;

class AffiliateSettingService extends BaseService
{
    public const REASON_PRODUCT_NOT_FOUND = 'product_not_found';

    public const REASON_RATE_ABOVE_LIMIT = 'rate_above_platform_limit';

    public function __construct(AffiliateSetting $affiliateSetting, private readonly CreatorSettingsService $settings)
    {
        parent::__construct($affiliateSetting);
    }

    public function findForProduct(int $productId): ?Model
    {
        return $this->query()->where('product_id', $productId)->first();
    }

    public function findForSeller(int $productId, int $sellerId): ?Model
    {
        return $this->query()->where('product_id', $productId)->where('seller_id', $sellerId)->first();
    }

    public function save(int $sellerId, int $productId, bool $enabled, float $ratePercent): array
    {
        if (! Product::query()->where('id', $productId)->where('user_id', $sellerId)->where('added_by', 'seller')->exists()) {
            return ['status' => false, 'reason' => self::REASON_PRODUCT_NOT_FOUND];
        }

        if ($ratePercent > $this->maxRate()) {
            return ['status' => false, 'reason' => self::REASON_RATE_ABOVE_LIMIT, 'max_rate' => $this->maxRate()];
        }

        return ['status' => true, 'setting' => $this->query()->updateOrCreate(
            ['product_id' => $productId],
            ['seller_id' => $sellerId, 'is_enabled' => $enabled, 'rate_percent' => $ratePercent],
        )];
    }

    public function maxRate(): float
    {
        return (float) $this->settings->value('max_affiliate_rate');
    }

    public function activeCampaign(): ?Model
    {
        return CreatorCampaign::query()
            ->where('is_active', true)
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>=', now())
            ->orderByDesc('bonus_rate_percent')
            ->first();
    }

    public function effectiveRate(AffiliateSetting $setting, ?CreatorCampaign $campaign): float
    {
        return min($this->maxRate(), (float) $setting->rate_percent + (float) ($campaign?->bonus_rate_percent ?? 0));
    }
}
