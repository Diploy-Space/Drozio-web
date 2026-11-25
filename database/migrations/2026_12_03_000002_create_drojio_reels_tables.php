<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('drojio_reels')) {
            Schema::create('drojio_reels', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('creator_id');
                $table->string('caption', 500)->nullable();
                $table->string('status', 20)->default('pending');
                $table->string('private_video_path', 255);
                $table->string('private_thumbnail_path', 255)->nullable();
                $table->string('public_video_path', 255)->nullable();
                $table->string('public_thumbnail_path', 255)->nullable();
                $table->string('video_mime', 40);
                $table->unsignedInteger('video_size_bytes');
                $table->unsignedSmallInteger('duration_seconds');
                $table->string('rejection_reason', 255)->nullable();
                $table->unsignedBigInteger('reviewed_by')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamp('published_at')->nullable();
                $table->unsignedInteger('view_count')->default(0);
                $table->unsignedInteger('like_count')->default(0);
                $table->unsignedInteger('share_count')->default(0);
                $table->unsignedInteger('comment_count')->default(0);
                $table->unsignedInteger('click_count')->default(0);
                $table->timestamps();

                $table->foreign('creator_id')->references('id')->on('drojio_creator_profiles')->cascadeOnDelete();
                $table->index(['status', 'published_at']);
                $table->index(['creator_id', 'status']);
            });
        }

        if (! Schema::hasTable('drojio_reel_products')) {
            Schema::create('drojio_reel_products', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('reel_id');
                $table->unsignedBigInteger('product_id');
                $table->timestamp('created_at')->useCurrent();

                $table->foreign('reel_id')->references('id')->on('drojio_reels')->cascadeOnDelete();
                $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
                $table->unique(['reel_id', 'product_id']);
                $table->index('product_id');
            });
        }

        if (! Schema::hasTable('drojio_reel_likes')) {
            Schema::create('drojio_reel_likes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('reel_id');
                $table->unsignedBigInteger('user_id');
                $table->timestamp('created_at')->useCurrent();

                $table->foreign('reel_id')->references('id')->on('drojio_reels')->cascadeOnDelete();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->unique(['reel_id', 'user_id']);
            });
        }

        if (! Schema::hasTable('drojio_reel_comments')) {
            Schema::create('drojio_reel_comments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('reel_id');
                $table->unsignedBigInteger('user_id');
                $table->string('body', 300);
                $table->string('status', 20)->default('visible');
                $table->timestamps();

                $table->foreign('reel_id')->references('id')->on('drojio_reels')->cascadeOnDelete();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->index(['reel_id', 'status']);
            });
        }

        if (! Schema::hasTable('drojio_reel_events')) {
            Schema::create('drojio_reel_events', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('reel_id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('actor_key', 64)->nullable();
                $table->string('event_type', 20);
                $table->unsignedBigInteger('product_id')->nullable();
                $table->char('dedupe_key', 40)->nullable()->unique();
                $table->timestamp('created_at')->useCurrent();

                $table->foreign('reel_id')->references('id')->on('drojio_reels')->cascadeOnDelete();
                $table->index(['reel_id', 'event_type', 'created_at']);
                $table->index(['user_id', 'event_type']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('drojio_reel_events');
        Schema::dropIfExists('drojio_reel_comments');
        Schema::dropIfExists('drojio_reel_likes');
        Schema::dropIfExists('drojio_reel_products');
        Schema::dropIfExists('drojio_reels');
    }
};
