<?php

namespace App\Repositories;

use Illuminate\Support\Facades\DB;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use App\Models\Catalogo\Producto;
use App\Models\Catalogo\MarcaProducto;

class ProductoRepository implements ProductoRepositoryInterface
{
    /**
     * Columnas válidas para búsquedas.
     * ANTES: Se usaba getFillable() que mezcla columnas con columnas de búsqueda.
     * AHORA: Lista explícita de columnas realmente usables en filtros/búsquedas.
     */
    protected $searchableColumns = [
        'idProducto',
        'idMarca',
        'idGrupo',
        'nombreProducto',
        'codigoProducto',
        'UPC',
        'partNumber',
        'modelo',
        'estadoProductoWeb',
        'slugProducto',
    ];

    //Devuelve todos los productos
    public function all()
    {
        return Producto::all();
    }

    //Devuelve un producto por columna y dato
    public function getOne($column, $data)
    {
        $this->validateColumn($column);
        return Producto::query()->where($column, '=', $data)->first();
    }

    //Devuelve el producto mas recientemente creado (Id mas alto)
    public function getLast()
    {
        return Producto::select('idProducto')->orderBy('idProducto', 'desc')->first();
    }

    //Devuelve todos los productos por columna y dato
    public function getAllByColumn($column, $data)
    {
        $this->validateColumn($column);
        return Producto::query()->where($column, '=', $data)->get();
    }

    /**
     * ANTES: paginateAllByColumn($column, $data, $cant, $querys)
     * AHORA: paginateAllByColumn($column, $data, $perPage, $filtros)
     * 
     * CAMBIO: $cant → $perPage, $querys → $filtros para consistencia semántica.
     * EXTRACCIÓN: Filtros delegados a applyFilters().
     */
    public function paginateAllByColumn($column, $data, $perPage, $filtros)
    {
        $this->validateColumn($column);

        $query = Producto::query();
        $query->where($column, '=', $data);

        $this->applyFilters($query, $filtros);

        return $query->paginate($perPage);
    }

    /**
     * ANTES: searchPaginateList($column, $cont, $data, $filtros = null)
     * AHORA: searchPaginateList($column, $perPage, $data, $filtros = null)
     * 
     * CAMBIO: $cont → $perPage. Orden ajustado: $perPage antes de $data.
     * EXTRACCIÓN: Filtros delegados a applyFilters().
     */
    public function searchPaginateList($column, $perPage, $data, $filtros = null)
    {
        $this->validateColumn($column);

        // Si la columna es nombreProducto, usamos la lógica de búsqueda intensiva/flexible
        if ($column === 'nombreProducto') {
            return $this->searchIntensiveProducts($data, $perPage, $filtros);
        }

        $query = Producto::query()->where($column, 'LIKE', '%' . $data . '%');

        $this->applyFilters($query, $filtros);

        return $query->paginate($perPage);
    }

    //Devuelve el primer producto donde la columna contiene el termino de la busqueda.
    public function searchOne($column, $data)
    {
        $this->validateColumn($column);
        return Producto::query()->where($column, 'LIKE', '%' . $data . '%')->first();
    }

    //Devuelve todos los productos donde la columna contiene el termino de la busqueda.
    public function searchList($column, $data)
    {
        $this->validateColumn($column);
        return Producto::query()->where($column, 'LIKE', '%' . $data . '%')->get();
    }

    //Devuelve los primeros 'cont' productos donde la columna contiene el termino de la busqueda.
    public function searchTakeList($column, $data, $cont)
    {
        $this->validateColumn($column);
        return Producto::query()->where($column, 'LIKE', '%' . $data . '%', 'and')->take($cont)->get();
    }

    //Devuelve IDs de marcas distintas para productos que coinciden con un filtro de columna y dato
    public function getMarcasByColumn($column, $data)
    {
        $this->validateColumn($column);
        return Producto::query()->select('idMarca')->distinct()
            ->where($column, '=', $data, 'and')->get();
    }

    //Devuelve marcas asociadas a productos que coinciden con un termino de busqueda
    public function getMarcasBySearchTerm($query)
    {
        $cleanId = ltrim(trim((string) $query), '#');
        return MarcaProducto::query()->whereIn('idMarca', function ($subquery) use ($query, $cleanId) {
            $subquery->select('idMarca')
                ->from('Producto')
                ->where('nombreProducto', 'LIKE', '%' . $query . '%', 'and')
                ->orWhere('modelo', 'LIKE', '%' . $query . '%', 'and')
                ->orWhere('codigoProducto', 'LIKE', '%' . $query . '%', 'and')
                ->orWhere('partNumber', 'LIKE', '%' . $query . '%', 'and');

            if ($cleanId !== '' && ctype_digit($cleanId)) {
                $subquery->orWhere('idProducto', '=', (int) $cleanId);
            }
        }, 'and', false)->get()->sortBy('nombreMarca');
    }

    //Devuelve estados distintos para productos que coinciden con un filtro de columna y dato
    public function getEstadosByColumn($column, $data)
    {
        $this->validateColumn($column);
        return Producto::query()->select('estadoProductoWeb')->distinct()
            ->where($column, '=', $data, 'and')->get();
    }

    public function getProductsCodes()
    {
        return Producto::select(['idGrupo', DB::raw('MAX(codigoProducto) as codigoProducto')])
            ->groupBy('idGrupo')->get();
    }

    //Devuelve el total de productos disponibles
    public function total()
    {
        return Producto::query()->where('estadoProductoWeb', '=', 'DISPONIBLE', 'and')->count();
    }


    public function getStockMinProducts()
    {
        return Producto::query()
            ->where('estadoProductoWeb', '=', 'DISPONIBLE')
            ->select('Producto.*')

            // 1. Calculamos el stock TOTAL sumando absolutamente todos los almacenes
            ->selectRaw("COALESCE((SELECT SUM(stock) FROM Inventario WHERE Inventario.idProducto = Producto.idProducto), 0) as stock_total")

            // 2. Filtramos: Que el stock total sea menor o igual al Stock Mínimo del producto, 
            // y que sea mayor a 0 (para que los que están en 0 se vayan a una lista de "Agotados").
            ->havingRaw('stock_total <= Producto.stockMin AND stock_total > 0')

            // 3. Ordenamos para ver primero los que tienen menos stock
            ->orderBy('stock_total', 'asc')

            ->paginate(50);
    }


    public function getProductsWithStock()
    {
        return Producto::query()->where('estadoProductoWeb', '=', 'DISPONIBLE', 'and')
            ->whereHas('Inventario', function ($query) {
                $query->where('stock', '>', 0, 'and');
            }, '>=', 1)
            ->with(['Inventario' => function ($query) {
                $query->where('stock', '>', 0, 'and');
            }])
            ->paginate(50);
    }

    public function getMostSoldProducts($limit = 5)
    {
        return Producto::query()->join('DetalleComprobante', 'DetalleComprobante.idProducto', '=', 'Producto.idProducto', 'inner', false)
            ->join('RegistroProducto', 'RegistroProducto.idDetalleComprobante', '=', 'DetalleComprobante.idDetalleComprobante', 'inner', false)
            ->join('EgresoProducto', 'EgresoProducto.idRegistro', '=', 'RegistroProducto.idRegistro', 'inner', false)
            ->select('Producto.*', DB::raw('COUNT(EgresoProducto.idEgreso) as total_ventas'))
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('devoluciones')
                    ->whereRaw('devoluciones.idEgreso = EgresoProducto.idEgreso');
            })
            ->groupBy('Producto.idProducto')
            ->orderBy('total_ventas', 'desc')
            ->take($limit)
            ->get();
    }


    //Valida si un producto tiene un numero de serie registrado
    public function validateSerial($id, $serial)
    {
        return Producto::join('DetalleComprobante', 'DetalleComprobante.idProducto', '=', 'Producto.idProducto', 'inner', false)
            ->join('RegistroProducto', 'DetalleComprobante.idDetalleComprobante', '=', 'RegistroProducto.idDetalleComprobante')
            ->where('RegistroProducto.estado', '<>', 'INVALIDO')
            ->where('Producto.idProducto', '=', $id)
            ->where('RegistroProducto.numeroSerie', '=', $serial)
            ->first();
    }

    /**
     * $query → $searchTerm (evita confusión con query builder),
     * $cant → $perPage. EXTRACCIÓN: Filtros delegados a applyFilters().
     */
    public function searchIntensiveProducts($searchTerm, $perPage, $filtros)
    {
        $query = Producto::query()
            ->leftJoin('MarcaProducto', 'Producto.idMarca', '=', 'MarcaProducto.idMarca')
            ->select('Producto.*');

        // Limpiar el término y separar por espacios
        $trimmedTerm = trim((string) $searchTerm);
        $words = array_filter(explode(' ', $trimmedTerm));

        if (empty($words)) {
            $this->applyFilters($query, $filtros);
            return $query->paginate($perPage);
        }

        $query->where(function ($q) use ($words) {
            foreach ($words as $word) {
                $cleanId = ltrim($word, '#');
                $q->where(function ($sq) use ($word, $cleanId) {
                    $sq->where('Producto.nombreProducto', 'LIKE', '%' . $word . '%')
                        ->orWhere('Producto.modelo', 'LIKE', '%' . $word . '%')
                        ->orWhere('Producto.codigoProducto', 'LIKE', '%' . $word . '%')
                        ->orWhere('Producto.partNumber', 'LIKE', '%' . $word . '%')
                        ->orWhere('Producto.UPC', 'LIKE', '%' . $word . '%')
                        ->orWhere('MarcaProducto.nombreMarca', 'LIKE', '%' . $word . '%');

                    if ($cleanId !== '' && ctype_digit($cleanId)) {
                        $sq->orWhere('Producto.idProducto', '=', (int) $cleanId);
                    }
                });
            }
        });

        $cleanFullId = ltrim($trimmedTerm, '#');
        if ($cleanFullId !== '' && ctype_digit($cleanFullId)) {
            $query->orderByRaw('CASE WHEN Producto.idProducto = ? THEN 0 ELSE 1 END', [(int) $cleanFullId]);
        }

        $this->applyFilters($query, $filtros);

        return $query->paginate($perPage);
    }

    public function getEmptyPagination($perPage = 10)
    {
        return new LengthAwarePaginator(
            new Collection(),
            0,
            $perPage,
            1,
            ['path' => request()->url(), 'query' => request()->query()]
        );
    }

    // Verifica si ya existe un producto con el mismo modelo (case-insensitive)
    // $excludeId permite excluir un producto al editar (para que no se compare consigo mismo)
    public function existsByModelo(string $modelo, $excludeId = null): bool
    {
        if (empty($modelo)) {
            return false;
        }

        $query = Producto::query()->whereRaw('LOWER(modelo) = ?', [strtolower($modelo)], 'and');

        if ($excludeId) {
            $query->where('idProducto', '!=', $excludeId, 'and');
        }

        return $query->exists();
    }

    //Crea un nuevo producto
    public function create(array $productoData)
    {
        return Producto::create($productoData);
    }

    //Actualiza un producto
    public function update($idProducto, array $productoData)
    {
        $producto = Producto::findOrFail($idProducto);
        $producto->update($productoData);
        return $producto;
    }

    /**
     * Método privado centralizado para aplicar filtros de marca, estado y almacén.
     * ANTES: Esta lógica se repetía en paginateAllByColumn, searchPaginateList y
     * searchIntensiveProducts (3 duplicaciones).
     * Un solo punto de mantenimiento.
     */
    private function applyFilters($query, $filtros)
    {
        if (!isset($filtros)) {
            return;
        }

        if (isset($filtros['marca'])) {
            $query->where('Producto.idMarca', '=', $filtros['marca']);
        }

        if (isset($filtros['estado'])) {
            if ($filtros['estado'] === 'ACTIVO') {
                // Activos: productos con al menos 1 unidad en stock (cualquier almacén)
                $query->whereHas('Inventario', function ($q) {
                    $q->where('stock', '>', 0);
                });
            } elseif ($filtros['estado'] === 'INACTIVO') {
                // Inactivos: agotados o descontinuados
                $query->whereIn('Producto.estadoProductoWeb', ['AGOTADO', 'DESCONTINUADO']);
            } else {
                $query->where('Producto.estadoProductoWeb', '=', $filtros['estado']);
            }
        }

        if (isset($filtros['estado_serie']) && $filtros['estado_serie'] !== '') {
            $estadoSerie = $filtros['estado_serie'];
            $query->whereExists(function ($subQuery) use ($estadoSerie, $filtros) {
                $subQuery->select(\DB::raw(1))
                    ->from('RegistroProducto')
                    ->join('DetalleComprobante', 'RegistroProducto.idDetalleComprobante', '=', 'DetalleComprobante.idDetalleComprobante')
                    ->whereColumn('DetalleComprobante.idProducto', 'Producto.idProducto')
                    ->where('RegistroProducto.estado', '!=', 'ENTREGADO');

                if ($estadoSerie === 'TODOS_INCIDENCIA') {
                    $subQuery->whereIn('RegistroProducto.estado', ['GARANTIA', 'ABIERTO', 'DEFECTUOSO', 'DEVOLUCION']);
                } else {
                    $subQuery->where('RegistroProducto.estado', '=', $estadoSerie);
                }

                if (isset($filtros['almacen']) && $filtros['almacen'] !== '') {
                    $subQuery->where('RegistroProducto.idAlmacen', '=', $filtros['almacen']);
                }
            });
        }

        if (isset($filtros['almacen']) && $filtros['almacen'] !== '') {
            $query->whereHas('Inventario', function ($q) use ($filtros) {
                $q->where('idAlmacen', $filtros['almacen'])
                    ->where('stock', '>', 0);

                if (isset($filtros['rack']) && $filtros['rack'] !== '') {
                    $q->where(function ($subQ) use ($filtros) {
                        $subQ->where('idUbicacionExacta', $filtros['rack'])
                            ->orWhereExists(function ($query) use ($filtros) {
                                $query->select(\DB::raw(1))
                                    ->from('RegistroProducto')
                                    ->join('DetalleComprobante', 'RegistroProducto.idDetalleComprobante', '=', 'DetalleComprobante.idDetalleComprobante')
                                    ->whereColumn('DetalleComprobante.idProducto', 'Inventario.idProducto')
                                    ->whereColumn('RegistroProducto.idAlmacen', 'Inventario.idAlmacen')
                                    ->whereNotIn('RegistroProducto.estado', ['ENTREGADO', 'INVALIDO'])
                                    ->where('RegistroProducto.ubicacion_especifica', $filtros['rack']);
                            });
                    });
                }
            });
        }
    }

    /**
     * CAMBIO: Son conceptos distintos. fillable ≠ columnas de búsqueda.
     */
    private function validateColumn($column)
    {
        if (!in_array($column, $this->searchableColumns)) {
            throw new \InvalidArgumentException("La columna '$column' no es válida para búsquedas.");
        }
    }

    public function getFechaUltimoIngreso(int $idProducto): ?\Carbon\Carbon
    {
        $ultimoIngreso = DB::table('DetalleComprobante as dc')
            ->join('RegistroProducto as rp', 'rp.idDetalleComprobante', '=', 'dc.idDetalleComprobante')
            ->join('IngresoProducto as ip', 'ip.idRegistro', '=', 'rp.idRegistro')
            ->where('dc.idProducto', $idProducto)
            ->max('ip.fechaIngreso');

        return $ultimoIngreso ? \Carbon\Carbon::parse($ultimoIngreso) : null;
    }

    public function getFechaUltimaVenta(int $idProducto): ?\Carbon\Carbon
    {
        $ultimoEgreso = DB::table('DetalleComprobante as dc')
            ->join('RegistroProducto as rp', 'rp.idDetalleComprobante', '=', 'dc.idDetalleComprobante')
            ->join('EgresoProducto as ep', 'ep.idRegistro', '=', 'rp.idRegistro')
            ->where('dc.idProducto', $idProducto)
            ->whereNotExists(function ($qDev) {
                $qDev->select(DB::raw(1))
                    ->from('devoluciones as dev')
                    ->whereColumn('dev.idEgreso', 'ep.idEgreso');
            })
            ->selectRaw('MAX(COALESCE(ep.fechaCompra, ep.fechaDespacho, ep.created_at)) as max_fecha')
            ->value('max_fecha');

        $ultimaVentaDirecta = DB::table('DetalleVenta as dv')
            ->leftJoin('Venta as v', 'v.idVenta', '=', 'dv.idVenta')
            ->where('dv.idProducto', $idProducto)
            ->where('dv.estado', 'COMPLETADO')
            ->selectRaw('MAX(COALESCE(v.fechaVenta, dv.created_at)) as max_fecha')
            ->value('max_fecha');

        $fechas = array_filter([
            $ultimoEgreso ? \Carbon\Carbon::parse($ultimoEgreso) : null,
            $ultimaVentaDirecta ? \Carbon\Carbon::parse($ultimaVentaDirecta) : null,
        ]);

        if (empty($fechas)) {
            return null;
        }

        usort($fechas, fn($a, $b) => $b->timestamp <=> $a->timestamp);
        return $fechas[0];
    }

    public function tieneIngresos(int $idProducto): bool
    {
        return DB::table('DetalleComprobante as dc')
            ->join('RegistroProducto as rp', 'rp.idDetalleComprobante', '=', 'dc.idDetalleComprobante')
            ->join('IngresoProducto as ip', 'ip.idRegistro', '=', 'rp.idRegistro')
            ->where('dc.idProducto', $idProducto)
            ->exists();
    }

    public function tieneVentaConGarantiaVigente(int $idProducto, int $mesesGarantia = 12): bool
    {
        $ultimaVenta = $this->getFechaUltimaVenta($idProducto);
        if (!$ultimaVenta) {
            return false;
        }

        return $ultimaVenta->copy()->addMonths(max(1, $mesesGarantia))->isFuture();
    }

    public function queryReemplazables(int $mesesGarantiaLaptop = 12)
    {
        $fechaLimite = now()->subMonths($mesesGarantiaLaptop)->format('Y-m-d');

        return Producto::where('Producto.es_padre', 0)
            // Candado global: ningún producto con una venta cuya garantía siga vigente puede ser reemplazado
            ->whereNotExists(function ($qVentaEgreso) use ($fechaLimite) {
                $qVentaEgreso->select(DB::raw(1))
                    ->from('DetalleComprobante as dc')
                    ->join('RegistroProducto as rp', 'rp.idDetalleComprobante', '=', 'dc.idDetalleComprobante')
                    ->join('EgresoProducto as ep', 'ep.idRegistro', '=', 'rp.idRegistro')
                    ->whereColumn('dc.idProducto', 'Producto.idProducto')
                    ->whereNotExists(function ($qDev) {
                        $qDev->select(DB::raw(1))
                            ->from('devoluciones as dev')
                            ->whereColumn('dev.idEgreso', 'ep.idEgreso');
                    })
                    ->whereRaw('COALESCE(ep.fechaCompra, ep.fechaDespacho, ep.created_at) >= ?', [$fechaLimite]);
            })
            ->whereNotExists(function ($qVentaDirecta) use ($fechaLimite) {
                $qVentaDirecta->select(DB::raw(1))
                    ->from('DetalleVenta as dv')
                    ->leftJoin('Venta as v', 'v.idVenta', '=', 'dv.idVenta')
                    ->whereColumn('dv.idProducto', 'Producto.idProducto')
                    ->where('dv.estado', 'COMPLETADO')
                    ->whereRaw('COALESCE(v.fechaVenta, dv.created_at) >= ?', [$fechaLimite]);
            })
            // Candado estructural: NUNCA permitir reemplazar un producto cuyas publicaciones activas tengan ventas históricas (evita violaciones de FK y preserva trazabilidad)
            ->whereNotExists(function ($qPubEgreso) {
                $qPubEgreso->select(DB::raw(1))
                    ->from('Publicacion as pub')
                    ->join('EgresoProducto as ep', 'ep.idPublicacion', '=', 'pub.idPublicacion')
                    ->whereColumn('pub.idProducto', 'Producto.idProducto')
                    ->where('pub.estado', 1);
            })
            ->whereNotExists(function ($qPubVenta) {
                $qPubVenta->select(DB::raw(1))
                    ->from('Publicacion as pub')
                    ->join('DetalleVenta as dv', 'dv.idPublicacion', '=', 'pub.idPublicacion')
                    ->whereColumn('pub.idProducto', 'Producto.idProducto')
                    ->where('pub.estado', 1);
            })
            ->where(function ($sub) use ($fechaLimite) {
                // Caso 1: Nunca tuvo ningún ingreso en IngresoProducto
                $sub->whereNotExists(function ($q) {
                    $q->select(DB::raw(1))
                        ->from('DetalleComprobante as dc')
                        ->join('RegistroProducto as rp', 'rp.idDetalleComprobante', '=', 'dc.idDetalleComprobante')
                        ->join('IngresoProducto as ip', 'ip.idRegistro', '=', 'rp.idRegistro')
                        ->whereColumn('dc.idProducto', 'Producto.idProducto');
                })
                // Caso 2: Laptops con garantía comercial vencida (> 12 meses de último ingreso y de última venta) y sin stock físico
                ->orWhere(function ($qLaptop) use ($fechaLimite) {
                    $qLaptop->whereIn('Producto.idGrupo', [1, 2, 3])
                        ->whereNotExists(function ($qStock) {
                            $qStock->select(DB::raw(1))
                                ->from('Inventario as inv')
                                ->whereColumn('inv.idProducto', 'Producto.idProducto')
                                ->where('inv.stock', '>', 0);
                        })
                        ->whereNotExists(function ($qReciente) use ($fechaLimite) {
                            $qReciente->select(DB::raw(1))
                                ->from('DetalleComprobante as dc')
                                ->join('RegistroProducto as rp', 'rp.idDetalleComprobante', '=', 'dc.idDetalleComprobante')
                                ->join('IngresoProducto as ip', 'ip.idRegistro', '=', 'rp.idRegistro')
                                ->whereColumn('dc.idProducto', 'Producto.idProducto')
                                ->where('ip.fechaIngreso', '>=', $fechaLimite);
                        });
                });
            });
    }

    public function queryLaptopsGarantiaVencida(int $meses = 12)
    {
        $fechaLimite = now()->subMonths($meses)->format('Y-m-d');

        return Producto::where('Producto.es_padre', 0)
            ->whereIn('Producto.idGrupo', [1, 2, 3])
            ->whereNotExists(function ($qStock) {
                $qStock->select(DB::raw(1))
                    ->from('Inventario as inv')
                    ->whereColumn('inv.idProducto', 'Producto.idProducto')
                    ->where('inv.stock', '>', 0);
            })
            ->whereExists(function ($qHist) {
                $qHist->select(DB::raw(1))
                    ->from('DetalleComprobante as dc')
                    ->join('RegistroProducto as rp', 'rp.idDetalleComprobante', '=', 'dc.idDetalleComprobante')
                    ->join('IngresoProducto as ip', 'ip.idRegistro', '=', 'rp.idRegistro')
                    ->whereColumn('dc.idProducto', 'Producto.idProducto');
            })
            ->whereNotExists(function ($qReciente) use ($fechaLimite) {
                $qReciente->select(DB::raw(1))
                    ->from('DetalleComprobante as dc')
                    ->join('RegistroProducto as rp', 'rp.idDetalleComprobante', '=', 'dc.idDetalleComprobante')
                    ->join('IngresoProducto as ip', 'ip.idRegistro', '=', 'rp.idRegistro')
                    ->whereColumn('dc.idProducto', 'Producto.idProducto')
                    ->where('ip.fechaIngreso', '>=', $fechaLimite);
            })
            ->whereNotExists(function ($qVentaEgreso) use ($fechaLimite) {
                $qVentaEgreso->select(DB::raw(1))
                    ->from('DetalleComprobante as dc')
                    ->join('RegistroProducto as rp', 'rp.idDetalleComprobante', '=', 'dc.idDetalleComprobante')
                    ->join('EgresoProducto as ep', 'ep.idRegistro', '=', 'rp.idRegistro')
                    ->whereColumn('dc.idProducto', 'Producto.idProducto')
                    ->whereNotExists(function ($qDev) {
                        $qDev->select(DB::raw(1))
                            ->from('devoluciones as dev')
                            ->whereColumn('dev.idEgreso', 'ep.idEgreso');
                    })
                    ->whereRaw('COALESCE(ep.fechaCompra, ep.fechaDespacho, ep.created_at) >= ?', [$fechaLimite]);
            })
            ->whereNotExists(function ($qVentaDirecta) use ($fechaLimite) {
                $qVentaDirecta->select(DB::raw(1))
                    ->from('DetalleVenta as dv')
                    ->leftJoin('Venta as v', 'v.idVenta', '=', 'dv.idVenta')
                    ->whereColumn('dv.idProducto', 'Producto.idProducto')
                    ->where('dv.estado', 'COMPLETADO')
                    ->whereRaw('COALESCE(v.fechaVenta, dv.created_at) >= ?', [$fechaLimite]);
            })
            // Candado estructural: NUNCA permitir reemplazar un producto cuyas publicaciones activas tengan ventas históricas (evita violaciones de FK y preserva trazabilidad)
            ->whereNotExists(function ($qPubEgreso) {
                $qPubEgreso->select(DB::raw(1))
                    ->from('Publicacion as pub')
                    ->join('EgresoProducto as ep', 'ep.idPublicacion', '=', 'pub.idPublicacion')
                    ->whereColumn('pub.idProducto', 'Producto.idProducto')
                    ->where('pub.estado', 1);
            })
            ->whereNotExists(function ($qPubVenta) {
                $qPubVenta->select(DB::raw(1))
                    ->from('Publicacion as pub')
                    ->join('DetalleVenta as dv', 'dv.idPublicacion', '=', 'pub.idPublicacion')
                    ->whereColumn('pub.idProducto', 'Producto.idProducto')
                    ->where('pub.estado', 1);
            });
    }

    public function queryFantasmasAutoReciclables(int $mesesGarantiaLaptop = 12, ?string $createdBefore = null)
    {
        $fechaLimiteCreacion = $createdBefore
            ? \Carbon\Carbon::parse($createdBefore)->format('Y-m-d H:i:s')
            : now()->subMonths($mesesGarantiaLaptop)->format('Y-m-d H:i:s');

        return $this->queryReemplazables($mesesGarantiaLaptop)
            ->whereNull('Producto.idProductoPadre')
            // Candado Deltron / created_at: nunca reciclar productos creados por el catálogo de Deltron
            // (o con registro reciente en inventario_proveedor_skus / DetalleProducto según created_at)
            ->whereNotExists(function ($sub) use ($fechaLimiteCreacion) {
                $sub->select(DB::raw(1))
                    ->from('Inventario_Proveedor as ip')
                    ->join('inventario_proveedor_skus as ips', 'ips.idInventarioProveedor', '=', 'ip.idInventarioProveedor')
                    ->whereColumn('ip.idProducto', 'Producto.idProducto')
                    ->whereNotNull('ips.sku_proveedor')
                    ->where('ips.sku_proveedor', '!=', '')
                    ->where(function ($q) use ($fechaLimiteCreacion) {
                        $q->where('ip.stock', '>', 0)
                            ->orWhereNull('ips.created_at')
                            ->orWhere('ips.created_at', '>=', $fechaLimiteCreacion);
                    });
            })
            ->whereNotExists(function ($sub) use ($fechaLimiteCreacion) {
                $sub->select(DB::raw(1))
                    ->from('DetalleProducto as dp')
                    ->whereColumn('dp.idProducto', 'Producto.idProducto')
                    ->where(function ($q) use ($fechaLimiteCreacion) {
                        $q->where(function ($qFecha) use ($fechaLimiteCreacion) {
                            $qFecha->whereNotNull('dp.created_at')
                                ->where('dp.created_at', '>=', $fechaLimiteCreacion);
                        })->orWhere(function ($qOnline) {
                            $qOnline->where('dp.solo_venta_online', 1)
                                ->whereNotIn('Producto.estadoProductoWeb', ['AGOTADO', 'DESCONTINUADO']);
                        });
                    });
            })
            ->where(function ($q) {
                $q->whereIn('Producto.estadoProductoWeb', ['AGOTADO', 'DESCONTINUADO'])
                    ->orWhereNotExists(function ($sub) {
                        $sub->select(DB::raw(1))
                            ->from('Inventario_Proveedor as ip')
                            ->whereColumn('ip.idProducto', 'Producto.idProducto')
                            ->where('ip.stock', '>', 0);
                    })
                    ->orWhereNotExists(function ($sub) {
                        $sub->select(DB::raw(1))
                            ->from('Inventario_Proveedor as ip')
                            ->join('inventario_proveedor_skus as ips', 'ips.idInventarioProveedor', '=', 'ip.idInventarioProveedor')
                            ->whereColumn('ip.idProducto', 'Producto.idProducto')
                            ->whereNotNull('ips.sku_proveedor')
                            ->where('ips.sku_proveedor', '!=', '');
                    });
            });
    }

    public function countFantasmasAutoReciclables(int $mesesGarantiaLaptop = 12, ?string $createdBefore = null): int
    {
        return (int) $this->queryFantasmasAutoReciclables($mesesGarantiaLaptop, $createdBefore)->count();
    }

    public function obtenerSiguienteFantasmaAutoReciclable(int $mesesGarantiaLaptop = 12, ?string $createdBefore = null): ?Producto
    {
        return $this->queryFantasmasAutoReciclables($mesesGarantiaLaptop, $createdBefore)
            ->orderByRaw("CASE WHEN estadoProductoWeb IN ('AGOTADO','DESCONTINUADO') THEN 0 ELSE 1 END")
            ->orderBy('idProducto', 'asc')
            ->first();
    }
}
