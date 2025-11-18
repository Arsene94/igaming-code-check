<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dacars_analytics_events', function (Blueprint $table) {
            $table->string('country', 100)->nullable()->after('ip_address');
            $table->index('country');
        });
    }

    public function down(): void
    {
        Schema::table('dacars_analytics_events', function (Blueprint $table) {
            $table->dropIndex(['country']);
            $table->dropColumn('country');
        });
    }
};
