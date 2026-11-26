<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('drojio_order_escalations')) {
            return;
        }

        Schema::create('drojio_order_escalations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('step_id')->nullable();
            $table->string('channel', 20);
            $table->unsignedTinyInteger('attempt')->default(1);
            $table->string('status', 20)->default('queued');
            $table->string('provider', 40)->nullable();
            $table->string('provider_reference', 191)->nullable();
            $table->json('provider_response')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('scheduled_at');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->foreign('order_id')->references('id')->on('orders')->cascadeOnDelete();
            $table->foreign('step_id')->references('id')->on('drojio_escalation_steps')->nullOnDelete();
            $table->unique(['order_id', 'step_id', 'attempt'], 'drojio_escalation_order_step_attempt_unique');
            $table->index(['status', 'scheduled_at']);
            $table->index('order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drojio_order_escalations');
    }
};
