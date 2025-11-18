<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_template_translations', function (Blueprint $table): void {
            $table->id();
            $table->string('template');
            $table->string('lang_code', 12);
            $table->longText('contents');
            $table->timestamps();

            $table->unique(['template', 'lang_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_template_translations');
    }
};
