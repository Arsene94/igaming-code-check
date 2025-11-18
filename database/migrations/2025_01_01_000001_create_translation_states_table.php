<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('translation_states', function (Blueprint $table) {
            $table->id();
            $table->string('translatable_type');
            $table->unsignedBigInteger('translatable_id');
            $table->string('language', 8);
            $table->json('fields')->nullable();
            $table->boolean('is_manual')->default(false);
            $table->text('last_error')->nullable();
            $table->timestamp('translated_at')->nullable();
            $table->timestamps();

            $table->unique(['translatable_type', 'translatable_id', 'language'], 'translation_states_unique');
            $table->index('language');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('translation_states');
    }
};
