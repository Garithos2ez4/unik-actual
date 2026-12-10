<?php

namespace App\Models\Catalogo;

use App\Models\Ventas\DetalleComprobante;
use App\Models\Inventario\Inventario;
use App\Models\Precios\PrecioTienda;
use App\Models\Precios\HistorialPrecioTienda;
use App\Models\Inventario\Inventario_Proveedor;
use App\Models\Inventario\RegistroProducto;
use App\Models\Inventario\Liquidacion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class Producto extends Model
{
    public const GRUPOS_CONFIGURABLES_RAM_SSD = [1, 2, 3, 7, 8, 9, 10, 215];

    public $timestamps = false;

    protected $table = 'Producto';

    protected $primaryKey = 'idProducto';

    public $incrementing = false;

    protected $guarded = [];

    protected $fillable = [
        'idProducto',
        'idMarca',
        'idGrupo',
        'nombreProducto',
        'codigoProducto',
        'UPC',
        'partNumber',
        'numeroSerie',
        'modelo',
        'precioDolar',
        'gananciaExtra',
        'garantia',
        'descripcionProducto',
        'imagenProducto1',
        'imagenProducto2',
        'imagenProducto3',
        'imagenProducto4',
        'videoUrl1',   // Test Url 1     
        'videoUrl2',   // Test Url 2
        'estadoProductoWeb',
        'stockMin',
        'slugProducto',
        'usar_tc_fijo', // Valor true o false (1 o 0) para usar un determinado tipo de cambio
        'tc_fijo',
        // Sistema de variantes (Padre-Hijo). Atributos descriptivos en DetalleProducto.
        'idProductoPadre',
        'es_padre'
    ];


    protected $hidden = [
        'gananciaExtra',
        'usar_tc_fijo',
        'tc_fijo',
    ];


    protected $casts = [
        'idProducto' => 'int',
        'idMarca' => 'int',
        'idGrupo' => 'int',
        'stockMin' => 'int',
        'precioDolar' => 'float',
        'gananciaExtra' => 'float',
        'usar_tc_fijo' => 'boolean',
        'tc_fijo' => 'float',
        'idProductoPadre' => 'int',
        'es_padre' => 'boolean'
    ];

    protected $attributes = [
        'usar_tc_fijo' => true, // Por defecto usa el TC de la API de SUNAT
    ];

    protected static function generarSlugUnico(?string $nombre, ?string $modelo = null, ?int $ignoreId = null): string
    {
        $baseSlug = Str::slug($nombre ?: 'producto') ?: 'producto';
        $slug = $baseSlug;
        $counter = 1;

        while (static::where('slugProducto', $slug)
            ->when($ignoreId, fn ($q) => $q->where('idProducto', '!=', $ignoreId))
            ->exists()
        ) {
            if (!empty($modelo)) {
                $slugConModelo = $baseSlug . '-' . Str::slug($modelo);
                if (!static::where('slugProducto', $slugConModelo)
                    ->when($ignoreId, fn ($q) => $q->where('idProducto', '!=', $ignoreId))
                    ->exists()
                ) {
                    return $slugConModelo;
                }
            }
            $slug = $baseSlug . '-' . (++$counter);
        }

        return $slug;
    }

    public static function boot()
    {
        parent::boot();

        static::creating(function ($producto) {
            if (empty($producto->idProducto)) {
                $producto->idProducto = ((int) static::max('idProducto')) + 1;
            }
            if (!isset($producto->UPC) || $producto->UPC === null || $producto->UPC === '') {
                $producto->UPC = '0';
            }
            $producto->slugProducto = static::generarSlugUnico(
                $producto->nombreProducto,
                $producto->modelo ?? null
            );
        });

        static::updating(function ($producto) {
            if ($producto->isDirty('nombreProducto') || empty($producto->slugProducto)) {
                $producto->slugProducto = static::generarSlugUnico(
                    $producto->nombreProducto,
                    $producto->modelo ?? null,
                    (int) $producto->idProducto
                );
            }
        });

        static::saved(function ($producto) {
            $producto->invalidarCacheWeb();
        });

        static::deleted(function ($producto) {
            $producto->invalidarCacheWeb();
        });
    }

    public function invalidarCacheWeb()
    {
        try {
            $slug = $this->slugProducto;
            $originalSlug = $this->getOriginal('slugProducto');
            $id = $this->idProducto;
            $codigo = $this->codigoProducto;
            $originalCodigo = $this->getOriginal('codigoProducto');

            $keysToForget = [];
            if (!empty($slug)) {
                $keysToForget[] = "producto_getOne_slugProducto_{$slug}";
            }
            if (!empty($originalSlug) && $originalSlug !== $slug) {
                $keysToForget[] = "producto_getOne_slugProducto_{$originalSlug}";
            }
            if (!empty($id)) {
                $keysToForget[] = "producto_getOne_idProducto_{$id}";
            }
            if (!empty($codigo)) {
                $keysToForget[] = "producto_getOne_codigoProducto_{$codigo}";
            }
            if (!empty($originalCodigo) && $originalCodigo !== $codigo) {
                $keysToForget[] = "producto_getOne_codigoProducto_{$originalCodigo}";
            }

            foreach ($keysToForget as $k) {
                Cache::forget($k);
            }

            // Invalidation direct in cache table for wildcards and partial matches
            if (!empty($slug)) {
                \Illuminate\Support\Facades\DB::table('cache')
                    ->where('key', 'LIKE', "%{$slug}%")
                    ->delete();
            }
            if (!empty($originalSlug) && $originalSlug !== $slug) {
                \Illuminate\Support\Facades\DB::table('cache')
                    ->where('key', 'LIKE', "%{$originalSlug}%")
                    ->delete();
            }

            // Invalidate category cache in WebUnik (current and previous group if changed)
            $gruposAInvalidar = array_unique(array_filter([$this->idGrupo, $this->getOriginal('idGrupo')]));
            foreach ($gruposAInvalidar as $gId) {
                $idCategoria = \App\Models\Catalogo\GrupoProducto::where('idGrupoProducto', $gId)->value('idCategoria');
                if ($idCategoria) {
                    Cache::forget("productos_categoria_{$idCategoria}");
                    \Illuminate\Support\Facades\DB::table('cache')
                        ->where('key', 'LIKE', "productos_categoria_{$idCategoria}%")
                        ->delete();
                }
            }

            // If it is a child variant, clear parent cache too
            if (!empty($this->idProductoPadre)) {
                $padreSlug = static::where('idProducto', $this->idProductoPadre)->value('slugProducto');
                if ($padreSlug) {
                    Cache::forget("producto_getOne_slugProducto_{$padreSlug}");
                    \Illuminate\Support\Facades\DB::table('cache')
                        ->where('key', 'LIKE', "%{$padreSlug}%")
                        ->delete();
                }
            }

            // If it is a parent, clear variants caches too
            if (!empty($this->es_padre)) {
                $hijosSlugs = static::where('idProductoPadre', $this->idProducto)->pluck('slugProducto');
                foreach ($hijosSlugs as $hSlug) {
                    if ($hSlug) {
                        Cache::forget("producto_getOne_slugProducto_{$hSlug}");
                        \Illuminate\Support\Facades\DB::table('cache')
                            ->where('key', 'LIKE', "%{$hSlug}%")
                            ->delete();
                    }
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Error invalidando cache web: " . $e->getMessage());
        }
    }

    public function Publicacion()
    {
        return $this->hasMany(Publicacion::class, 'idProducto', 'idProducto');
    }

    public function Caracteristicas_Producto()
    {
        return $this->hasMany(Caracteristicas_Producto::class, 'idProducto', 'idProducto');
    }

    public function DetalleComprobante()
    {
        return $this->hasMany(DetalleComprobante::class, 'idProducto', 'idProducto');
    }

    public function MarcaProducto()
    {
        return $this->belongsTo(MarcaProducto::class, 'idMarca', 'idMarca');
    }

    public function GrupoProducto()
    {
        return $this->belongsTo(GrupoProducto::class, 'idGrupo', 'idGrupoProducto');
    }

    public function Inventario()
    {
        return $this->hasMany(Inventario::class, 'idProducto', 'idProducto');
    }

    public function PrecioTienda()
    {
        return $this->hasOne(PrecioTienda::class, 'idProducto', 'idProducto');
    }

    public function DetalleProducto()
    {
        return $this->hasOne(DetalleProducto::class, 'idProducto', 'idProducto');
    }

    public function VarianteConfig()
    {
        return $this->hasOne(ProductoVarianteConfig::class, 'idProducto', 'idProducto');
    }

    public function esConfigurableRamSsd(): bool
    {
        return in_array((int) $this->idGrupo, self::GRUPOS_CONFIGURABLES_RAM_SSD, true);
    }

    /**
     * Limpia especificaciones de RAM y almacenamiento del título de un Contenedor Padre
     * preservando procesador, frecuencias (ej. 4.6G / 5.3GHz) y VRAM de tarjetas de video (ej. RTX 5050 8GB).
     */
    public static function limpiarTituloConfiguracion(?string $titulo): string
    {
        $original = trim((string) $titulo);
        if ($original === '') {
            return '';
        }

        $placeholders = [];
        $proteger = function (string $texto, string $patron) use (&$placeholders): string {
            return (string) preg_replace_callback($patron, function ($m) use (&$placeholders) {
                $key = '__GPUVRAM' . count($placeholders) . '__';
                $placeholders[$key] = $m[0];
                return $key;
            }, $texto);
        };

        $limpio = $original;

        // 1. Proteger VRAM de tarjetas de video dedicadas (sin capturar "16GB RAM" tras una RTX)
        $limpio = $proteger(
            $limpio,
            '/(?:(?:GeForce|NVIDIA|AMD|Radeon|Intel\s+Arc|Quadro)\s+)?(?:RTX|GTX|RX|ARC|MX)\s*[A-Z]?\d{3,4}(?:\s*(?:Ti|Super|XT|XTX|M|Max-Q|Pro))?\s+(?:de\s+)?\d+\s*GB(?:\s+GDDR\d+[A-Z]?)?(?!\s*(?:DE\s+)?(?:RAM|MEMORIA|(?:LP)?DDR\d))/i'
        );
        $limpio = $proteger(
            $limpio,
            '/(?:VIDEO|VRAM|GR[ÁA]FICA)\s+(?:DEDICAD[AO]\s+)?\d+\s*GB(?:\s+GDDR\d+[A-Z]?)?/i'
        );
        $limpio = $proteger(
            $limpio,
            '/(?<![\d.])\d+\s*GB\s+GDDR\d+[A-Z]?\b/i'
        );

        // 2. Eliminar combinaciones entre paréntesis ej: (16GB RAM / 1TB SSD) o (8GB/512GB)
        $limpio = (string) preg_replace(
            '/\(\s*\d+\s*(?:GB|G)\s*(?:RAM\s*)?(?:\/|\+|-)\s*\d+\s*(?:GB|G|TB)\s*(?:SSD|NVME|HDD|M\.2)?\s*\)/i',
            '',
            $limpio
        );

        // 3. Pares abreviados tipo /8/512/ o 8/512
        $limpio = (string) preg_replace(
            '/(?<=^|[\s\/,-])(?:4|6|8|12|16|24|32|48|64)\s*\/\s*(?:128|240|250|256|480|500|512|1000|1024|2000|2048)(?=$|[\s\/,-])/i',
            '',
            $limpio
        );

        // 4. RAM explícita (16GB DDR5-5600MHZ, 8G DDR5, 32GB LPDDR5x, 8GB RAM DDR4, 16GB RAM, RAM 16GB)
        $limpio = (string) preg_replace(
            '/(?<![\d.])\d+\s*(?:GB|G)\s*(?:DE\s+)?(?:MEMORIA\s+)?(?:RAM\s+)?(?:LP)?DDR\d[A-Z]?(?:-\d+\s*(?:MHZ|MT\/S))?\b/i',
            '',
            $limpio
        );
        $limpio = (string) preg_replace(
            '/(?<![\d.])\d+\s*(?:GB|G)\s*(?:DE\s+)?(?:MEMORIA\s+)?RAM\b/i',
            '',
            $limpio
        );
        $limpio = (string) preg_replace(
            '/\b(?:MEMORIA\s+)?RAM\s*:?\s*\d+\s*(?:GB|G)(?:\s+(?:LP)?DDR\d[A-Z]?)?\b/i',
            '',
            $limpio
        );

        // 5. Almacenamiento explícito (1 TB SSD M.2, 512G SSD, 2TBSSD, 500GB SSD M.2, 1TB NVMe, SSD 512GB)
        $limpio = (string) preg_replace(
            '/(?<![\d.])\d+(?:\.\d+)?\s*(?:TB|GB|G)\s*(?:SSD|NVME|HDD|EMMC|UFS)(?:\s+(?:M\.2|PCIE|NVME|SATA|GEN\s*\d))*\b/i',
            '',
            $limpio
        );
        $limpio = (string) preg_replace(
            '/\b(?:SSD|NVME|HDD|DISCO\s+DURO|ALMACENAMIENTO)\s*:?\s*\d+(?:\.\d+)?\s*(?:TB|GB|G)(?:\s+(?:M\.2|PCIE|NVME|SATA))*\b/i',
            '',
            $limpio
        );

        // 6. Capacidades de almacenamiento y RAM sueltas (sin tocar frecuencias GHz/G o números decimales)
        $limpio = (string) preg_replace('/(?<![\d.])(?:1|2|4|8)\s*TB\b/i', '', $limpio);
        $limpio = (string) preg_replace('/(?<![\d.])(?:128|240|250|256|480|500|512)\s*(?:GB|G)\b/i', '', $limpio);
        $limpio = (string) preg_replace('/(?<![\d.])(?:4|6|8|12|16|24|32|48|64|96)\s*(?:GB|G)\b(?!\s*(?:HZ|GHZ))/i', '', $limpio);

        // 7. Restaurar placeholders de VRAM GPU
        if (!empty($placeholders)) {
            $limpio = strtr($limpio, $placeholders);
        }

        // 8. Limpiar separadores sobrantes y espacios múltiples
        $limpio = (string) preg_replace('/\(\s*\)/', '', $limpio);
        $limpio = (string) preg_replace('/\s*\/\s*(?:\/\s*)+/', '/', $limpio);
        $limpio = (string) preg_replace('/\s*,\s*(?:,\s*)+/', ', ', $limpio);
        $limpio = (string) preg_replace('/\s*,\s*\/\s*|\s*\/\s*,\s*/', ', ', $limpio);
        $limpio = (string) preg_replace('/\s{2,}/', ' ', $limpio);
        $limpio = trim($limpio, " \t\n\r\0\x0B/-,");

        return $limpio !== '' ? $limpio : $original;
    }

    public static function tituloContieneRamOAlmacenamiento(?string $titulo): bool
    {
        $original = trim((string) $titulo);
        if ($original === '') {
            return false;
        }

        $normalizar = static function (string $s): string {
            $s = mb_strtolower($s);
            $s = (string) preg_replace('/[\s\/,\-\(\)]+/', '', $s);
            return $s;
        };

        return $normalizar(self::limpiarTituloConfiguracion($original)) !== $normalizar($original);
    }

    public function HistorialPrecioTienda()
    {
        return $this->hasMany(HistorialPrecioTienda::class, 'idProducto', 'idProducto')
            ->orderByDesc('created_at');
    }

    public function Inventario_Proveedor()
    {
        return $this->belongsTo(Inventario_Proveedor::class, 'idProducto', 'idProducto');
    }

    public function laptopSeguimiento()
    {
        return $this->hasOne(\App\Models\Inventario\LaptopSeguimiento::class, 'idProducto', 'idProducto');
    }

    public function publicImages()
    {
        $default = asset('storage/noimagen.webp');
        $baseDir = dirname(base_path());
        $prodImagesPath = $baseDir . '/public_html/images/';

        $formatImage = function ($img) use ($default, $prodImagesPath) {
            if (!$img || $img === 'noimagen.webp') return $default;

            $parts = explode('?', $img, 2);
            $cleanPath = ltrim($parts[0], '/');
            $existingQuery = $parts[1] ?? null;

            $localPath1 = public_path('storage/' . $cleanPath);
            $localPath2 = storage_path('app/public/' . $cleanPath);
            $prodPath   = $prodImagesPath . $cleanPath;

            $version = null;
            $exists = false;

            if (file_exists($localPath1)) {
                $version = filemtime($localPath1);
                $exists = true;
            } elseif (file_exists($localPath2)) {
                $version = filemtime($localPath2);
                $exists = true;
            } elseif (!app()->environment('local') && file_exists($prodPath)) {
                $version = filemtime($prodPath);
                $exists = true;
            }

            if (!$exists) {
                if ($existingQuery && !app()->environment('local')) {
                    return asset('storage/' . $cleanPath) . '?' . $existingQuery;
                }
                return $default;
            }

            if (!$version && $existingQuery) {
                return asset('storage/' . $cleanPath) . '?' . $existingQuery;
            }

            if (!$version) {
                if (!empty($this->updated_at)) {
                    $version = strtotime((string) $this->updated_at) ?: null;
                }
                if (!$version) {
                    $version = time();
                }
            }

            return asset('storage/' . $cleanPath) . '?v=' . $version;
        };

        return [
            $formatImage($this->imagenProducto1),
            $formatImage($this->imagenProducto2),
            $formatImage($this->imagenProducto3),
            $formatImage($this->imagenProducto4),
        ];
    }
    public function registros()
    {
        return $this->hasManyThrough(
            RegistroProducto::class,
            DetalleComprobante::class,
            'idProducto',
            'idDetalleComprobante',
            'idProducto',
            'idDetalleComprobante'
        );
    }

    /**
     * Scope para filtrar productos fantasma (reemplazables):
     * Aquellos que nunca tuvieron ningún ingreso en IngresoProducto (y no son contenedores padre).
     */
    public function scopeReemplazables($query)
    {
        return $query->where('Producto.es_padre', 0)
            ->whereNotExists(function ($q) {
                $q->select(\Illuminate\Support\Facades\DB::raw(1))
                    ->from('DetalleComprobante as dc')
                    ->join('RegistroProducto as rp', 'rp.idDetalleComprobante', '=', 'dc.idDetalleComprobante')
                    ->join('IngresoProducto as ip', 'ip.idRegistro', '=', 'rp.idRegistro')
                    ->whereColumn('dc.idProducto', 'Producto.idProducto');
            });
    }

    /**
     * Scope para reciclaje automático por lotes desde Deltron:
     * Toma productos sin ingresos (reemplazables) que además estén AGOTADOS/DESCONTINUADOS,
     * tengan stock proveedor en 0, o sean productos antiguos sin SKU Deltron vinculado.
     * Nunca pisa productos activos recién importados de Deltron con stock.
     */
    public function scopeFantasmasAutoReciclables($query, int $mesesGarantiaLaptop = 12, ?string $createdBefore = null)
    {
        $fechaLimiteCreacion = $createdBefore
            ? \Carbon\Carbon::parse($createdBefore)->format('Y-m-d H:i:s')
            : now()->subMonths($mesesGarantiaLaptop)->format('Y-m-d H:i:s');

        return $query->reemplazables()
            ->whereNull('Producto.idProductoPadre')
            ->whereNotExists(function ($sub) use ($fechaLimiteCreacion) {
                $sub->select(\Illuminate\Support\Facades\DB::raw(1))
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
                $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                    ->from('DetalleProducto as dp')
                    ->whereColumn('dp.idProducto', 'Producto.idProducto')
                    ->whereNotNull('dp.created_at')
                    ->where('dp.created_at', '>=', $fechaLimiteCreacion);
            })
            ->where(function ($q) {
                $q->whereIn('Producto.estadoProductoWeb', ['AGOTADO', 'DESCONTINUADO'])
                    ->orWhereNotExists(function ($sub) {
                        $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                            ->from('Inventario_Proveedor as ip')
                            ->whereColumn('ip.idProducto', 'Producto.idProducto')
                            ->where('ip.stock', '>', 0);
                    })
                    ->orWhereNotExists(function ($sub) {
                        $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                            ->from('Inventario_Proveedor as ip')
                            ->join('inventario_proveedor_skus as ips', 'ips.idInventarioProveedor', '=', 'ip.idInventarioProveedor')
                            ->whereColumn('ip.idProducto', 'Producto.idProducto')
                            ->whereNotNull('ips.sku_proveedor')
                            ->where('ips.sku_proveedor', '!=', '');
                    });
            });
    }

    public function estadoColor()
    {
        if ($this->estadoProductoWeb == 'DISPONIBLE') {
            return 'text-success';
        } elseif ($this->estadoProductoWeb == 'OFERTA') {
            return 'text-danger';
        } else {
            return 'text-danger text-decoration-line-through';
        }
    }

    /**
     * Candado de seguridad: Verifica si este producto nunca tuvo ningún ingreso en IngresoProducto.
     */
    public function esReemplazable(): bool
    {
        if ($this->es_padre) {
            return false;
        }

        return !\Illuminate\Support\Facades\DB::table('DetalleComprobante as dc')
            ->join('RegistroProducto as rp', 'rp.idDetalleComprobante', '=', 'dc.idDetalleComprobante')
            ->join('IngresoProducto as ip', 'ip.idRegistro', '=', 'rp.idRegistro')
            ->where('dc.idProducto', $this->idProducto)
            ->exists();
    }

    /**
     * Componentes hijos de este producto (si es un pack)
     */
    public function packHijos()
    {
        return $this->hasMany(ProductoPack::class, 'idProductoPack', 'idProducto');
    }

    /**
     * Packs donde este producto es componente hijo
     */
    public function packPadres()
    {
        return $this->hasMany(ProductoPack::class, 'idProductoHijo', 'idProducto');
    }

    /**
     * Determina si este producto es un pack divisible
     */
    public function esPack()
    {
        return $this->packHijos()->exists();
    }

    // ==============================================================
    // SISTEMA DE VARIANTES (PADRE-HIJO)
    // ==============================================================

    /**
     * Producto padre (contenedor) al que pertenece esta variante.
     */
    public function padre()
    {
        return $this->belongsTo(Producto::class, 'idProductoPadre', 'idProducto');
    }

    /**
     * Variantes hijas (colores, capacidades, etc.) de este producto padre.
     */
    public function variantes()
    {
        return $this->hasMany(Producto::class, 'idProductoPadre', 'idProducto');
    }

    public function tieneVariantes(): bool
    {
        return (bool) $this->es_padre || $this->variantes()->exists();
    }

    public function esVariante(): bool
    {
        return !is_null($this->idProductoPadre);
    }

    /**
     * Catalogo web (webunk): solo padres y productos simples, nunca variantes sueltas.
     */
    public function scopeCatalogoWeb($query)
    {
        return $query->whereNull('idProductoPadre');
    }

    /**
     * Productos vendibles (POS, facturacion, guias de remision): excluye contenedores padre.
     */
    public function scopeVendibles($query)
    {
        return $query->where('es_padre', 0);
    }

    /**
     * Stock fisico total en almacenes.
     * Si es padre, retorna la suma del stock de todas sus variantes para que el
     * catalogo web no lo muestre agotado mientras al menos un color tenga stock.
     */
    public function stockTotal(): int
    {
        if ($this->es_padre) {
            $idsVariantes = $this->relationLoaded('variantes')
                ? $this->variantes->pluck('idProducto')
                : $this->variantes()->pluck('idProducto');

            if ($idsVariantes->isEmpty()) {
                return 0;
            }

            return (int) Inventario::whereIn('idProducto', $idsVariantes)->sum('stock');
        }

        if ($this->relationLoaded('Inventario')) {
            return (int) $this->Inventario->sum('stock');
        }

        return (int) Inventario::where('idProducto', $this->idProducto)->sum('stock');
    }

    public function displayImg($img)
    {
        if (empty($img) || str_contains($img, 'noimagen.webp')) {
            return "d-none";
        }
        return "";
    }

    public function publicVideos()
    {
        return array_filter([
            $this->videoUrl1 ?? null,
            $this->videoUrl2 ?? null
        ]);
    }

    public function getYoutubeThumbnail($videoId)
    {
        if (empty($videoId)) return null;

        // Si viene una URL completa de YouTube, extraer el ID de 11 caracteres
        if (preg_match('/(?:youtube\.com\/(?:[^\/]+\/.+\/|(?:v|e(?:mbed)?)\/|.*[?&]v=)|youtu\.be\/)([^"&?\/\s]{11})/i', $videoId, $m)) {
            $videoId = $m[1];
        }

        // Validar que sea un ID de 11 caracteres
        if (!preg_match('/^[\w-]{11}$/', $videoId)) return null;

        return "https://img.youtube.com/vi/{$videoId}/hqdefault.jpg";
    }

    public function getYoutubeEmbed($videoId)
    {
        if (empty($videoId)) return null;

        // Si viene una URL completa de YouTube, extraer el ID de 11 caracteres
        if (preg_match('/(?:youtube\.com\/(?:[^\/]+\/.+\/|(?:v|e(?:mbed)?)\/|.*[?&]v=)|youtu\.be\/)([^"&?\/\s]{11})/i', $videoId, $m)) {
            $videoId = $m[1];
        }

        // Validar que sea un ID válido (11 caracteres alfanum + guiones)
        if (!preg_match('/^[\w-]{11}$/', $videoId)) return null;

        // URL para iframe embed de YouTube con autoplay desactivado por defecto
        return "https://www.youtube.com/embed/{$videoId}";
    }

    public function liquidacion()
    {
        return $this->hasOne(Liquidacion::class, 'idProducto', 'idProducto');
    }

    public function hasMapper(string $plataformaNombre): bool
    {
        $idCategoria = optional($this->GrupoProducto)->idCategoria;
        $idGrupo = $this->idGrupo;

        return PlataformaMapper::whereHas('plataforma', function ($q) use ($plataformaNombre) {
            $q->where('nombrePlataforma', 'like', "%{$plataformaNombre}%");
        })
            ->where(function ($query) use ($idCategoria, $idGrupo) {
                if ($idCategoria) {
                    $query->orWhere('idCategoria', $idCategoria);
                }
                if ($idGrupo) {
                    $query->orWhere('idGrupoProducto', $idGrupo);
                }
            })->exists();
    }

    public function hasTemplateCompleto(string $plataformaNombre): bool
    {
        $idCategoria = optional($this->GrupoProducto)->idCategoria;
        $idGrupo = $this->idGrupo;

        return PlataformaMapper::whereHas('plataforma', function ($q) use ($plataformaNombre) {
            $q->where('nombrePlataforma', 'like', "%{$plataformaNombre}%");
        })
            ->where('tipo_template', 'completo')
            ->where(function ($query) use ($idCategoria, $idGrupo) {
                if ($idCategoria) {
                    $query->orWhere('idCategoria', $idCategoria);
                }
                if ($idGrupo) {
                    $query->orWhere('idGrupoProducto', $idGrupo);
                }
            })->exists();
    }
}
