<?php

return new class extends \Illuminate\Database\Migrations\Migration
{
    public function up(): void
    {
        \Illuminate\Support\Facades\Schema::create('dacars_wheel_of_fortunes_translations', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->string('lang_code');
            $table->foreignId('dacars_wheel_of_fortunes_id')->index('wf_translations_wheel_id_idx');
            $table->string('title')->nullable();
            $table->text('description')->nullable();

            $table->primary(
                ['lang_code', 'dacars_wheel_of_fortunes_id'],
                'dacars_wheel_of_fortunes_translations_primary'
            );
        });
    }

    public function down(): void
    {
        \Illuminate\Support\Facades\Schema::dropIfExists('dacars_wheel_of_fortunes_translations');
    }
};
