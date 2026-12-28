<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ml_flex_routes', function (Blueprint $table) {
            if (!Schema::hasColumn('ml_flex_routes', 'address_override')) {
                $column = $table->string('address_override', 255)->nullable();
                if (Schema::hasColumn('ml_flex_routes', 'lng_override')) {
                    $column->after('lng_override');
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('ml_flex_routes', function (Blueprint $table) {
            if (Schema::hasColumn('ml_flex_routes', 'address_override')) {
                $table->dropColumn('address_override');
            }
        });
    }
};
