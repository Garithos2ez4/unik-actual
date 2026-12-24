<?php

namespace App\Models\Catalogo;

use Illuminate\Database\Eloquent\Model;

class DetalleProducto extends Model
{
    protected $table = 'DetalleProducto';
    protected $primaryKey = 'idDetalleProducto';

    protected $fillable = [
        'idProducto',
        'mostrarPrecioWeb',
        'precio_pase',
        'solo_venta_online',
        'plazo_entrega_online',
        'teclado_ingles',    // true = teclado en inglés (US), false = español
        // Atributos descriptivos de variante (solo para ficha/selector web)
        'tipo_variante',     // Ej: COLOR, CONFIGURACION
        'valor_variante',    // Ej: Negro / Gris, 16 GB / 1 TB SSD
        'codigo_color_hex',  // Ej: #212529
    ];

    protected $casts = [
        'idDetalleProducto' => 'int',
        'idProducto' => 'int',
        'mostrarPrecioWeb' => 'boolean',
        'precio_pase' => 'float',
        'solo_venta_online' => 'boolean',
        'teclado_ingles' => 'boolean',
    ];

    public function Producto()
    {
        return $this->belongsTo(Producto::class, 'idProducto', 'idProducto');
    }
}
