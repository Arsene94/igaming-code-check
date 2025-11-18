<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blog_category_translations', function (Blueprint $table) {
            $table->string('lang_code');
            $table->foreignId('blog_category_id')->constrained('blog_categories')->cascadeOnDelete();
            $table->string('name')->nullable();
            $table->text('description')->nullable();

            $table->primary(['lang_code', 'blog_category_id'], 'blog_category_translations_primary');
        });

        Schema::create('blog_post_translations', function (Blueprint $table) {
            $table->string('lang_code');
            $table->foreignId('blog_post_id')->constrained('blog_posts')->cascadeOnDelete();
            $table->string('title')->nullable();
            $table->string('excerpt', 500)->nullable();
            $table->longText('content')->nullable();

            $table->primary(['lang_code', 'blog_post_id'], 'blog_post_translations_primary');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_post_translations');
        Schema::dropIfExists('blog_category_translations');
    }
};
