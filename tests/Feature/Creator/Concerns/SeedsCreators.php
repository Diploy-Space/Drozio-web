<?php

namespace Tests\Feature\Creator\Concerns;

use App\Models\CreatorProfile;
use App\Models\Reel;
use App\Models\User;
use App\Services\New\Creator\ReelService;
use App\Services\New\Platform\FeatureFlagService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

trait SeedsCreators
{
    private int $sellerId;

    private string $sellerToken;

    private int $productId;

    private function enableCreatorFlag(): void
    {
        $flags = app(FeatureFlagService::class);
        $flags->updateStatus($flags->findBy(['flag_key' => 'creator_commerce'])->id, true);
    }

    private function seedSellerAndProduct(): void
    {
        $this->sellerToken = str_repeat('c', 40).uniqid();
        $this->sellerId = DB::table('sellers')->insertGetId([
            'f_name' => 'Creator', 'l_name' => 'Vendor', 'phone' => '017'.random_int(10000000, 99999999), 'email' => 'v'.uniqid().'@example.test',
            'password' => 'x', 'status' => 'approved', 'auth_token' => $this->sellerToken, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->productId = $this->seedProduct($this->sellerId);
    }

    private function seedProduct(int $sellerId, float $price = 100): int
    {
        return DB::table('products')->insertGetId([
            'business_module' => 'retail', 'added_by' => 'seller', 'user_id' => $sellerId, 'name' => 'Promo Item '.uniqid(),
            'slug' => 'promo-item-'.uniqid(), 'product_type' => 'physical', 'unit_price' => $price, 'current_stock' => 50,
            'minimum_order_qty' => 1, 'status' => 1, 'request_status' => 1, 'discount' => 0, 'discount_type' => 'flat', 'tax' => 0,
            'category_ids' => '[]', 'thumbnail' => 'def.png', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function seedUser(string $prefix = 'u'): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Test '.$prefix, 'f_name' => 'Test', 'l_name' => $prefix, 'phone' => '017'.random_int(10000000, 99999999),
            'email' => $prefix.uniqid().'@example.test', 'password' => 'x', 'is_active' => 1, 'wallet_balance' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::query()->findOrFail($id);
    }

    private function seedCreator(?User $user = null, string $status = CreatorProfile::STATUS_APPROVED): CreatorProfile
    {
        $user ??= $this->seedUser('creator');

        return CreatorProfile::query()->create([
            'user_id' => $user->id, 'handle' => 'creator_'.uniqid(), 'display_name' => 'Creator '.$user->id, 'status' => $status,
            'approved_at' => $status === CreatorProfile::STATUS_APPROVED ? now() : null,
        ]);
    }

    private function mp4(string $name = 'clip.mp4'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom".str_repeat("\x00", 4096))->mimeType('video/mp4');
    }

    private function approvedReel(CreatorProfile $creator, array $productIds = []): Reel
    {
        $result = app(ReelService::class)->create($creator, $this->mp4(), null, ['caption' => 'Great find', 'duration_seconds' => 20, 'product_ids' => $productIds]);

        return app(ReelService::class)->approve($result['reel']->id, 1);
    }

    private function bearerLike(User $user): array
    {
        $this->actingAsCustomer($user);

        return ['Authorization' => 'Bearer header.payload.signature'];
    }
}
