<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dacars_faq_categories', function (Blueprint $table): void {
            $table->boolean('show_on_site')->default(true)->after('status');
        });

        Schema::table('dacars_offers', function (Blueprint $table): void {
            $table->boolean('show_on_site')->default(true)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('dacars_faq_categories', function (Blueprint $table): void {
            $table->dropColumn('show_on_site');
        });

        Schema::table('dacars_offers', function (Blueprint $table): void {
            $table->dropColumn('show_on_site');
        });
    }
};
