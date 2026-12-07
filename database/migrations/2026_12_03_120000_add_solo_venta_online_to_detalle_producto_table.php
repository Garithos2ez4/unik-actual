<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('DetalleProducto', function (Blueprint $table) {
            if (!Schema::hasColumn('DetalleProducto', 'solo_venta_online')) {
                $table->boolean('solo_venta_online')->default(false)->after('precio_pase');
            }
            if (!Schema::hasColumn('DetalleProducto', 'plazo_entrega_online')) {
                $table->string('plazo_entrega_online', 80)->nullable()->after('solo_venta_online');
            }
        });
    }

    public function down(): void
    {
        Schema::table('DetalleProducto', function (Blueprint $table) {
            if (Schema::hasColumn('DetalleProducto', 'plazo_entrega_online')) {
                $table->dropColumn('plazo_entrega_online');
            }
            if (Schema::hasColumn('DetalleProducto', 'solo_venta_online')) {
                $table->dropColumn('solo_venta_online');
            }
        });
    }
};
