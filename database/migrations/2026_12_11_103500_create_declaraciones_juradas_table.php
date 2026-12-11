<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('declaraciones_juradas')) {
            Schema::create('declaraciones_juradas', function (Blueprint $table) {
                $table->id('idDeclaracionJurada');
                $table->string('nombre', 100)->unique();
                $table->boolean('estado')->default(true);
                $table->timestamps();
            });
        }

        $now = now();
        $opciones = [
            'DOCUMENTOS (USO PERSONAL)',
            'ROPA (USO PERSONAL)',
            'ELECTRODOMÉSTICOS (USO PERSONAL)',
            'CALZADO (USO PERSONAL)',
            'REPUESTOS (USO PERSONAL)',
            'JUGUETES (USO PERSONAL)',
            'COSMÉTICOS / BISUTERÍA (USO PERSONAL)',
            'HERRAMIENTAS / FERRETERÍA (USO PERSONAL)',
        ];

        foreach ($opciones as $nombre) {
            DB::table('declaraciones_juradas')->insertOrIgnore([
                'nombre' => $nombre,
                'estado' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        Schema::table('envio_provincia_detalles', function (Blueprint $table) {
            if (!Schema::hasColumn('envio_provincia_detalles', 'idDeclaracionJurada')) {
                $table->unsignedBigInteger('idDeclaracionJurada')->nullable()->after('despachado');
                $table->foreign('idDeclaracionJurada', 'fk_epd_declaracion_jurada')
                    ->references('idDeclaracionJurada')
                    ->on('declaraciones_juradas')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('envio_provincia_detalles', function (Blueprint $table) {
            if (Schema::hasColumn('envio_provincia_detalles', 'idDeclaracionJurada')) {
                $table->dropForeign('fk_epd_declaracion_jurada');
                $table->dropColumn('idDeclaracionJurada');
            }
        });

        Schema::dropIfExists('declaraciones_juradas');
    }
};
