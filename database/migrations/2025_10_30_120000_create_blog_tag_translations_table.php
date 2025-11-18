<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blog_tag_translations', function (Blueprint $table): void {
            $table->string('lang_code');
            $table->foreignId('blog_tag_id')->constrained('blog_tags')->cascadeOnDelete();
            $table->string('name')->nullable();
            $table->text('description')->nullable();

            $table->primary(['lang_code', 'blog_tag_id'], 'blog_tag_translations_primary');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_tag_translations');
    }
};
