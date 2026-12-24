<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('DetalleProducto', function (Blueprint $table) {
            if (!Schema::hasColumn('DetalleProducto', 'teclado_ingles')) {
                $column = $table->boolean('teclado_ingles')->default(false);
                if (Schema::hasColumn('DetalleProducto', 'plazo_entrega_online')) {
                    $column->after('plazo_entrega_online');
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('DetalleProducto', function (Blueprint $table) {
            if (Schema::hasColumn('DetalleProducto', 'teclado_ingles')) {
                $table->dropColumn('teclado_ingles');
            }
        });
    }
};
