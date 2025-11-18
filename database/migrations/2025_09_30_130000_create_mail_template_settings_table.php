<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_template_settings', function (Blueprint $table) {
            $table->id();
            $table->string('template')->unique();
            $table->string('title')->nullable();
            $table->string('subject')->nullable();
            $table->json('attachments')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_template_settings');
    }
};
