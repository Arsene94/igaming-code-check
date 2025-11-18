<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dacars_activities', function (Blueprint $table): void {
            if (! Schema::hasColumn('dacars_activities', 'created_by')) {
                $table->foreignId('created_by')
                    ->nullable()
                    ->after('type')
                    ->constrained('users')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('dacars_activities', function (Blueprint $table): void {
            if (Schema::hasColumn('dacars_activities', 'created_by')) {
                $table->dropConstrainedForeignId('created_by');
            }
        });
    }
};
