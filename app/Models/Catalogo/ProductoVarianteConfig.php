<?php

namespace App\Models\Catalogo;

use Illuminate\Database\Eloquent\Model;

class ProductoVarianteConfig extends Model
{
    protected $table = 'ProductoVarianteConfig';

    protected $primaryKey = 'idVarianteConfig';

    protected $fillable = [
        'idProducto',
        'ram',
        'almacenamiento',
    ];

    protected $casts = [
        'idVarianteConfig' => 'int',
        'idProducto' => 'int',
    ];

    public function Producto()
    {
        return $this->belongsTo(Producto::class, 'idProducto', 'idProducto');
    }
}
