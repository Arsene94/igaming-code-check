<?php

return new class extends \Illuminate\Database\Migrations\Migration
{
    public function up(): void
    {
        \Illuminate\Support\Facades\Schema::create('mail_template_settings_translations', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->string('lang_code');
            $table->unsignedBigInteger('mail_template_setting_id');
            $table->foreign('mail_template_setting_id', 'mt_setting_trans_setting_fk')
                ->references('id')
                ->on('mail_template_settings')
                ->cascadeOnDelete();
            $table->string('title')->nullable();
            $table->string('subject')->nullable();

            $table->primary(
                ['lang_code', 'mail_template_setting_id'],
                'mail_template_settings_translations_primary'
            );
        });
    }

    public function down(): void
    {
        \Illuminate\Support\Facades\Schema::dropIfExists('mail_template_settings_translations');
    }
};
