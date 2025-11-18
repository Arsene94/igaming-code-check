<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $tables = [
        'dacars_cars_translations',
        'dacars_car_categories_translations',
        'dacars_services_translations',
    ];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            $this->promoteToText($table);
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            $this->downgradeToVarchar($table);
        }
    }

    private function promoteToText(string $table): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            $temporaryColumn = 'description_tmp';

            Schema::table($table, function (Blueprint $blueprint) use ($temporaryColumn): void {
                $blueprint->text($temporaryColumn)->nullable();
            });

            DB::statement("UPDATE `$table` SET `$temporaryColumn` = `description`");

            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropColumn('description');
            });

            DB::statement("ALTER TABLE `$table` RENAME COLUMN `$temporaryColumn` TO `description`");

            return;
        }

        DB::statement("ALTER TABLE `$table` MODIFY COLUMN `description` TEXT NULL");
    }

    private function downgradeToVarchar(string $table): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            $temporaryColumn = 'description_tmp';

            Schema::table($table, function (Blueprint $blueprint) use ($temporaryColumn): void {
                $blueprint->string($temporaryColumn)->nullable();
            });

            DB::statement("UPDATE `$table` SET `$temporaryColumn` = substr(`description`, 1, 255)");

            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropColumn('description');
            });

            DB::statement("ALTER TABLE `$table` RENAME COLUMN `$temporaryColumn` TO `description`");

            return;
        }

        DB::statement("ALTER TABLE `$table` MODIFY COLUMN `description` VARCHAR(255) NULL");
    }
};
