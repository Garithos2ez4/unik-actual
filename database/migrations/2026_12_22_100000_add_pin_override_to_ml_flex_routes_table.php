<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ml_flex_routes', function (Blueprint $table) {
            if (!Schema::hasColumn('ml_flex_routes', 'lat_override')) {
                $table->decimal('lat_override', 10, 7)->nullable()->after('distancia_km');
            }
            if (!Schema::hasColumn('ml_flex_routes', 'lng_override')) {
                $table->decimal('lng_override', 10, 7)->nullable()->after('lat_override');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ml_flex_routes', function (Blueprint $table) {
            if (Schema::hasColumn('ml_flex_routes', 'lng_override')) {
                $table->dropColumn('lng_override');
            }
            if (Schema::hasColumn('ml_flex_routes', 'lat_override')) {
                $table->dropColumn('lat_override');
            }
        });
    }
};
