<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('Garantia') && Schema::hasColumn('Garantia', 'recepcion')) {
            DB::statement('ALTER TABLE `Garantia` MODIFY `recepcion` TEXT NULL');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('Garantia') && Schema::hasColumn('Garantia', 'recepcion')) {
            DB::statement('ALTER TABLE `Garantia` MODIFY `recepcion` VARCHAR(255) NULL');
        }
    }
};
