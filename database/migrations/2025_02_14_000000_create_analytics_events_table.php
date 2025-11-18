<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dacars_analytics_events', function (Blueprint $table) {
            $table->id();
            $table->uuid('visitor_uuid');
            $table->uuid('session_uuid')->nullable();
            $table->string('event_type', 100);
            $table->string('page_url', 2048);
            $table->string('referrer_url', 2048)->nullable();
            $table->string('user_agent', 1000)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->json('metadata')->nullable();
            $table->json('device')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index('visitor_uuid');
            $table->index('session_uuid');
            $table->index('event_type');
            $table->index('occurred_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dacars_analytics_events');
    }
};
