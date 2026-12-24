<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('PedidoWeb', function (Blueprint $table) {
            if (!Schema::hasColumn('PedidoWeb', 'nota_entrega')) {
                $column = $table->string('nota_entrega', 255)->nullable();
                if (Schema::hasColumn('PedidoWeb', 'costo_envio')) {
                    $column->after('costo_envio');
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('PedidoWeb', function (Blueprint $table) {
            if (Schema::hasColumn('PedidoWeb', 'nota_entrega')) {
                $table->dropColumn('nota_entrega');
            }
        });
    }
};
