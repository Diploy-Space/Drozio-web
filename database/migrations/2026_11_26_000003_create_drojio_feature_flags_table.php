<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const FLAGS = [
        'quick_delivery' => 'Quick Delivery',
        'quick_escalation' => 'Quick order escalation',
        'rider_assignment' => 'Rider assignment and live tracking',
        'wholesale_fulfilment' => 'Wholesale fulfilment',
        'wholesale_grn' => 'Wholesale GRN',
        'wholesale_payment_verification' => 'Wholesale manual payment verification',
        'creator_commerce' => 'Creator commerce and reels',
        'ai_image_enhancement' => 'AI product image enhancement',
        'ai_smart_catalogue' => 'AI smart catalogue',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('drojio_feature_flags')) {
            Schema::create('drojio_feature_flags', function (Blueprint $table) {
                $table->id();
                $table->string('flag_key', 100)->unique();
                $table->string('label', 150);
                $table->text('description')->nullable();
                $table->boolean('is_enabled')->default(false);
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        $now = now();

        foreach (self::FLAGS as $key => $label) {
            DB::table('drojio_feature_flags')->insertOrIgnore([
                'flag_key' => $key,
                'label' => $label,
                'is_enabled' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('drojio_feature_flags');
    }
};
