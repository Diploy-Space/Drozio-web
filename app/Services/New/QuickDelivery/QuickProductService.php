<?php

namespace App\Services\New\QuickDelivery;

use App\Enums\BusinessModule;
use App\Models\Category;
use App\Models\Product;
use App\Models\QuickInventory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class QuickProductService
{
    public function getAvailableProductIds(array $shopIds): array
    {
        if ($shopIds === []) {
            return [];
        }

        return QuickInventory::query()
            ->where('is_active', true)
            ->whereColumn('stock_quantity', '>', 'reserved_quantity')
            ->whereHas('quickStore', fn (Builder $store) => $store->where('is_enabled', true)->whereIn('shop_id', array_map('intval', $shopIds)))
            ->whereHas('product', fn (Builder $product) => $product->active()->businessModule(BusinessModule::RETAIL))
            ->limit((int) config('quick_delivery.max_product_ids', 10000))
            ->distinct()
            ->pluck('product_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function getAvailableCategories(array $productIds): Collection
    {
        if ($productIds === []) {
            return new Collection();
        }

        $byCategory = Product::query()
            ->whereIn('id', $productIds)
            ->whereNotNull('category_id')
            ->get()
            ->groupBy('category_id');

        $categories = Category::query()->whereIn('id', $byCategory->keys()->all())->get();

        foreach ($categories as $category) {
            $category->setRelation('product', new Collection($byCategory->get($category->id, collect())->all()));
        }

        return $categories;
    }
}
