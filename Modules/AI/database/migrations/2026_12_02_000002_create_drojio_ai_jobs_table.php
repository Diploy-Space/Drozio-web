<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('drojio_ai_jobs')) {
            return;
        }

        Schema::create('drojio_ai_jobs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->string('kind', 20);
            $table->string('mode', 30)->nullable();
            $table->string('status', 20)->default('queued');
            $table->unsignedTinyInteger('progress')->default(0);
            $table->unsignedBigInteger('product_id')->nullable();
            $table->json('input')->nullable();
            $table->json('draft')->nullable();
            $table->unsignedBigInteger('original_asset_id')->nullable();
            $table->unsignedBigInteger('draft_asset_id')->nullable();
            $table->unsignedBigInteger('published_asset_id')->nullable();
            $table->unsignedSmallInteger('attempt')->default(1);
            $table->unsignedSmallInteger('regenerate_count')->default(0);
            $table->string('provider', 60)->nullable();
            $table->string('error_code', 60)->nullable();
            $table->text('error_message')->nullable();
            $table->decimal('cost_amount', 12, 4)->default(0);
            $table->unsignedInteger('credits_held')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->foreign('seller_id')->references('id')->on('sellers')->cascadeOnDelete();
            $table->index(['seller_id', 'kind', 'status']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drojio_ai_jobs');
    }
};
