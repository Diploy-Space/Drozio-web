<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('drojio_creator_profiles')) {
            Schema::create('drojio_creator_profiles', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->unique();
                $table->string('handle', 30)->unique();
                $table->string('display_name', 80);
                $table->string('bio', 300)->nullable();
                $table->string('status', 20)->default('pending');
                $table->string('rejection_reason', 255)->nullable();
                $table->unsignedInteger('follower_count')->default(0);
                $table->unsignedInteger('reel_count')->default(0);
                $table->unsignedBigInteger('reviewed_by')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();

                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->index('status');
            });
        }

        if (! Schema::hasTable('drojio_creator_follows')) {
            Schema::create('drojio_creator_follows', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('creator_id');
                $table->unsignedBigInteger('user_id');
                $table->timestamp('created_at')->useCurrent();

                $table->foreign('creator_id')->references('id')->on('drojio_creator_profiles')->cascadeOnDelete();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->unique(['creator_id', 'user_id']);
                $table->index('user_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('drojio_creator_follows');
        Schema::dropIfExists('drojio_creator_profiles');
    }
};
