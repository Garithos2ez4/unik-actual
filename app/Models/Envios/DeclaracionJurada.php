<?php

namespace App\Models\Envios;

use Illuminate\Database\Eloquent\Model;

class DeclaracionJurada extends Model
{
    protected $table = 'declaraciones_juradas';

    protected $primaryKey = 'idDeclaracionJurada';

    protected $fillable = [
        'nombre',
        'estado',
    ];

    protected $casts = [
        'idDeclaracionJurada' => 'int',
        'estado' => 'boolean',
    ];

    public function scopeActivas($query)
    {
        return $query->where('estado', 1);
    }

    public function EnvioDetalles()
    {
        return $this->hasMany(EnvioProvinciaDetalle::class, 'idDeclaracionJurada', 'idDeclaracionJurada');
    }
}
