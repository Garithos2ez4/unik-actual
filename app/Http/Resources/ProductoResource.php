<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductoResource extends JsonResource
{
    /**
     * Transforma el recurso Producto en un arreglo seguro para respuestas JSON de API o vistas.
     * Filtra columnas internas como costos, configuraciones de TC fijas o márgenes sensibles.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'idProducto' => $this->idProducto,
            'codigoProducto' => $this->codigoProducto,
            'nombreProducto' => $this->nombreProducto,
            'partNumber' => $this->partNumber,
            'modelo' => $this->modelo,
            'idMarca' => $this->idMarca,
            'marca' => $this->whenLoaded('MarcaProducto', fn() => $this->MarcaProducto?->nombreMarca),
            'idGrupo' => $this->idGrupo,
            'grupo' => $this->whenLoaded('GrupoProducto', fn() => $this->GrupoProducto?->nombreGrupo),
            'precioDolar' => (float) $this->precioDolar,
            'precioSoles' => $this->when(isset($this->precioSoles), $this->precioSoles),
            'estadoProductoWeb' => $this->estadoProductoWeb,
            'solo_venta_online' => (bool) ($this->DetalleProducto?->solo_venta_online ?? false),
            'plazo_entrega_online' => $this->DetalleProducto?->plazo_entrega_online,
            'teclado_ingles' => (bool) ($this->DetalleProducto?->teclado_ingles ?? false),
            'garantia' => $this->garantia,
            'descripcionProducto' => $this->descripcionProducto,
            'imagenes' => array_values(array_filter([
                $this->imagenProducto1,
                $this->imagenProducto2,
                $this->imagenProducto3,
                $this->imagenProducto4,
            ])),
            'slugProducto' => $this->slugProducto,
            'es_padre' => (bool) $this->es_padre,
            'idProductoPadre' => $this->idProductoPadre,
            'tipo_variante' => $this->DetalleProducto?->tipo_variante,
            'valor_variante' => $this->DetalleProducto?->valor_variante,
            'codigo_color_hex' => $this->DetalleProducto?->codigo_color_hex,
            'variante_ram' => $this->VarianteConfig?->ram,
            'variante_almacenamiento' => $this->VarianteConfig?->almacenamiento,
        ];
    }
}
