<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('dacars_faq_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('description', 400)->nullable();
            $table->unsignedTinyInteger('order')->default(0);
            $table->string('status', 60)->default('published')->index();
            $table->timestamps();
        });

        Schema::create('dacars_faq_categories_translations', function (Blueprint $table): void {
            $table->string('lang_code');
            $table->foreignId('dacars_faq_categories_id');
            $table->string('name', 120)->nullable();

            $table->primary(['lang_code', 'dacars_faq_categories_id'], 'dacars_faq_categories_translations_primary');
        });

        Schema::create('dacars_faqs', function (Blueprint $table): void {
            $table->id();
            $table->text('question');
            $table->text('answer');
            $table->foreignId('category_id')->constrained('dacars_faq_categories');
            $table->string('status', 60)->default('published')->index();
            $table->timestamps();
        });

        Schema::create('dacars_faqs_translations', function (Blueprint $table): void {
            $table->string('lang_code');
            $table->foreignId('dacars_faqs_id');
            $table->text('question')->nullable();
            $table->text('answer')->nullable();

            $table->primary(['lang_code', 'dacars_faqs_id'], 'dacars_faqs_translations_primary');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dacars_faqs_translations');
        Schema::dropIfExists('dacars_faqs');
        Schema::dropIfExists('dacars_faq_categories_translations');
        Schema::dropIfExists('dacars_faq_categories');
    }
};
