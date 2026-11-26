<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('drojio_affiliate_settings')) {
            Schema::create('drojio_affiliate_settings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('product_id')->unique();
                $table->unsignedBigInteger('seller_id');
                $table->boolean('is_enabled')->default(false);
                $table->decimal('rate_percent', 5, 2)->default(0);
                $table->timestamps();

                $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
                $table->index('seller_id');
            });
        }

        if (! Schema::hasTable('drojio_creator_campaigns')) {
            Schema::create('drojio_creator_campaigns', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('description', 500)->nullable();
                $table->decimal('bonus_rate_percent', 5, 2)->default(0);
                $table->timestamp('starts_at');
                $table->timestamp('ends_at');
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['is_active', 'starts_at', 'ends_at']);
            });
        }

        if (! Schema::hasTable('drojio_creator_attributions')) {
            Schema::create('drojio_creator_attributions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('creator_id');
                $table->unsignedBigInteger('reel_id');
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('campaign_id')->nullable();
                $table->decimal('rate_percent', 5, 2);
                $table->timestamp('clicked_at');
                $table->timestamp('expires_at');
                $table->timestamp('created_at')->useCurrent();

                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->foreign('creator_id')->references('id')->on('drojio_creator_profiles')->cascadeOnDelete();
                $table->foreign('reel_id')->references('id')->on('drojio_reels')->cascadeOnDelete();
                $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
                $table->foreign('campaign_id')->references('id')->on('drojio_creator_campaigns')->nullOnDelete();
                $table->index(['user_id', 'product_id', 'expires_at'], 'drojio_attribution_lookup');
                $table->index('creator_id');
            });
        }

        if (! Schema::hasTable('drojio_creator_commissions')) {
            Schema::create('drojio_creator_commissions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('creator_id');
                $table->unsignedBigInteger('attribution_id')->nullable();
                $table->unsignedBigInteger('order_id');
                $table->unsignedBigInteger('order_detail_id')->unique();
                $table->unsignedBigInteger('product_id');
                $table->string('customer_id', 20);
                $table->decimal('base_amount', 12, 2);
                $table->decimal('rate_percent', 5, 2);
                $table->decimal('amount', 12, 2);
                $table->string('status', 20)->default('accrued');
                $table->string('void_reason', 40)->nullable();
                $table->string('reversal_reason', 40)->nullable();
                $table->timestamp('delivered_at');
                $table->timestamp('available_at');
                $table->timestamp('reversed_at')->nullable();
                $table->timestamps();

                $table->foreign('creator_id')->references('id')->on('drojio_creator_profiles')->cascadeOnDelete();
                $table->foreign('attribution_id')->references('id')->on('drojio_creator_attributions')->nullOnDelete();
                $table->index(['creator_id', 'status']);
                $table->index(['status', 'available_at']);
                $table->index('order_id');
            });
        }

        if (! Schema::hasTable('drojio_creator_payouts')) {
            Schema::create('drojio_creator_payouts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('creator_id');
                $table->decimal('amount', 12, 2);
                $table->string('method', 20);
                $table->text('details')->nullable();
                $table->string('status', 20)->default('requested');
                $table->string('reference', 120)->nullable();
                $table->string('rejection_reason', 255)->nullable();
                $table->unsignedBigInteger('reviewed_by')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->timestamps();

                $table->foreign('creator_id')->references('id')->on('drojio_creator_profiles')->cascadeOnDelete();
                $table->index(['creator_id', 'status']);
                $table->index('status');
            });
        }

        if (! Schema::hasTable('drojio_creator_ledger')) {
            Schema::create('drojio_creator_ledger', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('creator_id');
                $table->string('entry_type', 30);
                $table->decimal('amount', 12, 2);
                $table->timestamp('available_at');
                $table->unsignedBigInteger('commission_id')->nullable();
                $table->unsignedBigInteger('payout_id')->nullable();
                $table->string('note', 255)->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->foreign('creator_id')->references('id')->on('drojio_creator_profiles')->cascadeOnDelete();
                $table->foreign('commission_id')->references('id')->on('drojio_creator_commissions')->nullOnDelete();
                $table->foreign('payout_id')->references('id')->on('drojio_creator_payouts')->nullOnDelete();
                $table->index(['creator_id', 'available_at']);
                $table->index('entry_type');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('drojio_creator_ledger');
        Schema::dropIfExists('drojio_creator_payouts');
        Schema::dropIfExists('drojio_creator_commissions');
        Schema::dropIfExists('drojio_creator_attributions');
        Schema::dropIfExists('drojio_creator_campaigns');
        Schema::dropIfExists('drojio_affiliate_settings');
    }
};
