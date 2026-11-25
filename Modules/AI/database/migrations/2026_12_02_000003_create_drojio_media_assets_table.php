<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('drojio_media_assets')) {
            return;
        }

        Schema::create('drojio_media_assets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->unsignedBigInteger('job_id')->nullable();
            $table->string('kind', 20);
            $table->string('disk', 20);
            $table->string('path', 255);
            $table->string('mime', 80);
            $table->unsignedInteger('size_bytes');
            $table->char('checksum', 64);
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('seller_id')->references('id')->on('sellers')->cascadeOnDelete();
            $table->foreign('job_id')->references('id')->on('drojio_ai_jobs')->nullOnDelete();
            $table->index(['seller_id', 'kind']);
            $table->index('job_id');
        });

        Schema::table('drojio_ai_jobs', function (Blueprint $table) {
            $table->foreign('original_asset_id')->references('id')->on('drojio_media_assets')->nullOnDelete();
            $table->foreign('draft_asset_id')->references('id')->on('drojio_media_assets')->nullOnDelete();
            $table->foreign('published_asset_id')->references('id')->on('drojio_media_assets')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('drojio_ai_jobs', function (Blueprint $table) {
            $table->dropForeign(['original_asset_id']);
            $table->dropForeign(['draft_asset_id']);
            $table->dropForeign(['published_asset_id']);
        });

        Schema::dropIfExists('drojio_media_assets');
    }
};
