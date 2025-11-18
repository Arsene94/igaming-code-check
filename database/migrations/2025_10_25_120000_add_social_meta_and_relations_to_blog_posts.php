<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('blog_posts', function (Blueprint $table): void {
            $table->string('meta_title', 200)->nullable()->after('title');
            $table->string('meta_description', 500)->nullable()->after('meta_title');
            $table->string('og_type', 100)->nullable()->default('website')->after('meta_description');
            $table->string('og_title', 200)->nullable()->after('og_type');
            $table->string('og_description', 500)->nullable()->after('og_title');
            $table->string('og_image', 2048)->nullable()->after('og_description');
            $table->string('og_url', 2048)->nullable()->after('og_image');
            $table->string('twitter_card', 100)->nullable()->default('summary_large_image')->after('og_url');
            $table->string('twitter_title', 200)->nullable()->after('twitter_card');
            $table->string('twitter_description', 500)->nullable()->after('twitter_title');
            $table->string('twitter_image', 2048)->nullable()->after('twitter_description');
        });

        Schema::table('blog_post_translations', function (Blueprint $table): void {
            $table->string('meta_title', 200)->nullable()->after('title');
            $table->string('meta_description', 500)->nullable()->after('meta_title');
            $table->string('og_title', 200)->nullable()->after('meta_description');
            $table->string('og_description', 500)->nullable()->after('og_title');
            $table->string('twitter_title', 200)->nullable()->after('og_description');
            $table->string('twitter_description', 500)->nullable()->after('twitter_title');
        });

        Schema::create('blog_post_offer', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('blog_post_id')->constrained('blog_posts')->cascadeOnDelete();
            $table->foreignId('offer_id')->constrained('dacars_offers')->cascadeOnDelete();
            $table->unique(['blog_post_id', 'offer_id']);
        });

        Schema::create('blog_post_faq', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('blog_post_id')->constrained('blog_posts')->cascadeOnDelete();
            $table->foreignId('faq_id')->constrained('dacars_faqs')->cascadeOnDelete();
            $table->unique(['blog_post_id', 'faq_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_post_faq');
        Schema::dropIfExists('blog_post_offer');

        Schema::table('blog_post_translations', function (Blueprint $table): void {
            $table->dropColumn([
                'meta_title',
                'meta_description',
                'og_title',
                'og_description',
                'twitter_title',
                'twitter_description',
            ]);
        });

        Schema::table('blog_posts', function (Blueprint $table): void {
            $table->dropColumn([
                'meta_title',
                'meta_description',
                'og_type',
                'og_title',
                'og_description',
                'og_image',
                'og_url',
                'twitter_card',
                'twitter_title',
                'twitter_description',
                'twitter_image',
            ]);
        });
    }
};
