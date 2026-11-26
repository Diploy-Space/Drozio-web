<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('drojio_webhook_events')) {
            return;
        }

        Schema::create('drojio_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 50);
            $table->string('event_id', 150);
            $table->string('event_type', 100)->nullable();
            $table->boolean('signature_valid')->default(false);
            $table->string('status', 20)->default('received');
            $table->longText('payload')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamp('received_at');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'event_id'], 'drojio_webhook_provider_event_unique');
            $table->index(['provider', 'status']);
            $table->index('received_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drojio_webhook_events');
    }
};
