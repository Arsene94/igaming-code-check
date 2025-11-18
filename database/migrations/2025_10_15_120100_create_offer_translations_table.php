<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dacars_offers_translations', function (Blueprint $table): void {
            $table->string('lang_code');
            $table->foreignId('dacars_offers_id');
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->string('discount_label')->nullable();
            $table->string('primary_cta_label')->nullable();

            $table->primary(['lang_code', 'dacars_offers_id'], 'dacars_offers_translations_primary');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dacars_offers_translations');
    }
};
