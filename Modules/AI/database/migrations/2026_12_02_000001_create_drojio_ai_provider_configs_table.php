<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('drojio_ai_provider_configs')) {
            return;
        }

        Schema::create('drojio_ai_provider_configs', function (Blueprint $table) {
            $table->id();
            $table->string('capability', 40);
            $table->string('driver', 40);
            $table->string('model', 80)->nullable();
            $table->text('api_key')->nullable();
            $table->boolean('is_active')->default(false);
            $table->json('settings')->nullable();
            $table->decimal('cost_per_job', 10, 4)->default(0);
            $table->char('currency', 3)->default('USD');
            $table->timestamps();

            $table->unique(['capability', 'driver']);
            $table->index(['capability', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drojio_ai_provider_configs');
    }
};
