<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ProductoVarianteConfig')) {
            Schema::create('ProductoVarianteConfig', function (Blueprint $table) {
                $table->increments('idVarianteConfig');
                $table->integer('idProducto')->unique();
                $table->string('ram', 40);
                $table->string('almacenamiento', 40);
                $table->timestamps();

                $table->index(['ram', 'almacenamiento'], 'idx_pvc_ram_alm');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ProductoVarianteConfig');
    }
};
