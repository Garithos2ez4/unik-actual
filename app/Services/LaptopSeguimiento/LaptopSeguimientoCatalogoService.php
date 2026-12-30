<?php

namespace App\Services\LaptopSeguimiento;

use App\Models\Catalogo\Caracteristicas_Producto;
use App\Models\Catalogo\Caracteristicas_Sugerencias;
use App\Models\Catalogo\Producto;
use App\Models\Inventario\Inventario_Proveedor;
use App\Models\Inventario\InventarioProveedorSku;
use App\Models\Inventario\LaptopSeguimiento;
use Illuminate\Support\Facades\DB;

/**
 * Normalización de especificaciones, sugerencias del catálogo, idioma de teclado
 * y sincronización con Producto / Inventario_Proveedor.
 */
class LaptopSeguimientoCatalogoService
{
    public function detectarPlataformaCpu(?string $procesador, ?string $gama = null): string
    {
        $txt = strtoupper(trim(($procesador ?? '') . ' ' . ($gama ?? '')));
        if (str_contains($txt, 'APPLE') || preg_match('/\b(MACBOOK|A18|M[1-5]\s*(PRO|MAX|CHIP)?)\b/', $txt)) {
            return 'APPLE SILICON';
        }
        if (str_contains($txt, 'RYZEN') || str_contains($txt, 'AMD') || str_contains($txt, 'ATHLON')) {
            return 'AMD RYZEN';
        }

        return 'INTEL CORE';
    }

    public function detectarGama(?string $procesador, ?string $gamaActual = null): string
    {
        if (!empty($gamaActual)) {
            $gUpper = strtoupper(trim($gamaActual));
            if (str_contains($gUpper, 'MACBOOK') || str_contains($gUpper, 'APPLE')) return 'APPLE SILICON';
            if (str_contains($gUpper, 'CELERON') || str_contains($gUpper, 'PENTIUM') || preg_match('/\bN(100|150|200|250|4500)\b/', $gUpper)) return 'CELERON';
            if (str_contains($gUpper, 'ATHLON')) return 'ATHLON';
            if (str_contains($gUpper, 'RYZEN 9') || str_contains($gUpper, 'AI 9')) return 'RYZEN 9 / RYZEN AI 9';
            if (str_contains($gUpper, 'RYZEN 7') || str_contains($gUpper, 'AI 7')) return 'RYZEN 7 / RYZEN AI 7';
            if (str_contains($gUpper, 'RYZEN 5') || str_contains($gUpper, 'AI 5')) return 'RYZEN 5 / RYZEN AI 5';
            if (str_contains($gUpper, 'RYZEN 3') || str_contains($gUpper, 'AI 3')) return 'RYZEN 3';
            if (str_contains($gUpper, 'I9') || str_contains($gUpper, 'CORE 9') || str_contains($gUpper, 'ULTRA 9') || str_contains($gUpper, 'ULTRA9')) return 'core i9 / CORE 9 / ultra 9';
            if (str_contains($gUpper, 'I7') || str_contains($gUpper, 'CORE 7') || str_contains($gUpper, 'ULTRA 7') || str_contains($gUpper, 'ULTRA7')) return 'core i7 / CORE 7 / ultra 7';
            if (str_contains($gUpper, 'I5') || str_contains($gUpper, 'CORE 5') || str_contains($gUpper, 'ULTRA 5') || str_contains($gUpper, 'ULTRA5')) return 'core i5 / CORE 5 / ultra 5';
            if (str_contains($gUpper, 'I3') || str_contains($gUpper, 'CORE 3')) return 'core i3 / CORE 3';
        }

        $p = strtoupper(trim($procesador ?? ''));
        if (str_contains($p, 'APPLE') || preg_match('/\b(A18|M[1-5])\b/', $p)) {
            return 'APPLE SILICON';
        }
        if (str_contains($p, 'CELERON') || str_contains($p, 'PENTIUM') || preg_match('/\bN(100|150|200|250|4500)\b/', $p)) {
            return 'CELERON';
        }
        if (str_contains($p, 'ATHLON')) {
            return 'ATHLON';
        }
        if (preg_match('/\b(RYZEN\s*(AI\s*)?9|R9)\b/i', $p)) {
            return 'RYZEN 9 / RYZEN AI 9';
        }
        if (preg_match('/\b(RYZEN\s*(AI\s*)?7|R7)\b/i', $p)) {
            return 'RYZEN 7 / RYZEN AI 7';
        }
        if (preg_match('/\b(RYZEN\s*(AI\s*)?5|R5)\b/i', $p)) {
            return 'RYZEN 5 / RYZEN AI 5';
        }
        if (preg_match('/\b(RYZEN\s*(AI\s*)?3|R3)\b/i', $p)) {
            return 'RYZEN 3';
        }
        if (preg_match('/\b(I9|CORE\s*9|ULTRA\s*9|U9)\b/i', $p)) {
            return 'core i9 / CORE 9 / ultra 9';
        }
        if (preg_match('/\b(I7|CORE\s*7|ULTRA\s*7|U7)\b/i', $p)) {
            return 'core i7 / CORE 7 / ultra 7';
        }
        if (preg_match('/\b(I5|CORE\s*5|ULTRA\s*5|U5)\b/i', $p)) {
            return 'core i5 / CORE 5 / ultra 5';
        }
        if (preg_match('/\b(I3|CORE\s*3)\b/i', $p)) {
            return 'core i3 / CORE 3';
        }

        return 'core i7 / CORE 7 / ultra 7';
    }

    public function normalizarCeldaProveedor(?string $raw): array
    {
        $val = trim((string) $raw);
        if ($val === '' || $val === "\u{00A0}") {
            return ['valor' => '', 'tipo' => 'VACIO'];
        }

        $upper = strtoupper($val);
        if ($upper === 'X' || $upper === 'SI' || $upper === 'SÍ') {
            return ['valor' => 'x', 'tipo' => 'STOCK'];
        }
        if (str_starts_with($upper, 'PROV')) {
            return ['valor' => 'PROV', 'tipo' => 'PROV'];
        }

        return ['valor' => $val, 'tipo' => 'CODIGO'];
    }

    public function parsearCuentasMl(?string $raw): array
    {
        $texto = strtoupper(trim((string) $raw));
        if ($texto === '') {
            return ['ids' => [], 'siglas' => [], 'raw' => ''];
        }

        $cuentasCfg = config('laptop_seguimiento.cuentas_ml', []);
        $ids = [];
        $siglas = [];

        $partes = preg_split('/[\/,\|]+/', $texto) ?: [];
        foreach ($partes as $parte) {
            $token = trim($parte);
            if ($token === '') continue;

            foreach ($cuentasCfg as $idCuenta => $cfg) {
                if ($token === $cfg['sigla'] || in_array($token, $cfg['aliases'] ?? [], true) || str_contains($token, $cfg['sigla'])) {
                    if (!in_array((int) $idCuenta, $ids, true)) {
                        $ids[] = (int) $idCuenta;
                        $siglas[] = $cfg['sigla'];
                    }
                }
            }
        }

        return [
            'ids'    => $ids,
            'siglas' => $siglas,
            'raw'    => trim((string) $raw),
        ];
    }

    public function normalizarCodigo(?string $pn): string
    {
        $clean = strtoupper(trim((string) $pn));
        $clean = preg_replace('/-R$/i', '', $clean) ?? $clean;
        return preg_replace('/[^A-Z0-9]/', '', $clean) ?? '';
    }

    public function marcarTecladoInglesProducto(int $idProducto, bool $esIngles = true): void
    {
        try {
            DB::table('DetalleProducto')
                ->where('idProducto', $idProducto)
                ->update(['teclado_ingles' => $esIngles ? 1 : 0]);
        } catch (\Throwable $e) {
            // Ignorar silenciosamente si la columna aún no existe en el entorno
        }
    }

    public function tieneProveedorSoloIngles(array $provs): bool
    {
        $alc = trim((string) ($provs[48]['valor'] ?? $provs['48']['valor'] ?? ''));
        $asia = trim((string) ($provs[22]['valor'] ?? $provs['22']['valor'] ?? ''));
        return $alc !== '' || $asia !== '';
    }

    public function esLaptopIngles(LaptopSeguimiento $item): bool
    {
        if (optional(optional($item->producto)->DetalleProducto)->teclado_ingles) {
            return true;
        }
        return $this->tieneProveedorSoloIngles($item->proveedores_data ?? []);
    }

    public function buscarProductoVinculado(?string $partNumber, ?string $modelo, array &$indiceProductos = []): ?int
    {
        if (empty($indiceProductos)) {
            $productos = Producto::whereIn('idGrupo', [1, 2, 3])
                ->get(['idProducto', 'partNumber', 'modelo', 'codigoProducto']);

            $indiceProductos = ['byPn' => [], 'byMod' => []];
            foreach ($productos as $p) {
                $pn = preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string) $p->partNumber)));
                $mod = preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string) $p->modelo)));
                if (strlen($pn) >= 4) {
                    $indiceProductos['byPn'][$pn] = (int) $p->idProducto;
                }
                if (strlen($mod) >= 4) {
                    $indiceProductos['byMod'][$mod] = (int) $p->idProducto;
                }
            }
        }

        $pnClean = preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string) $partNumber)));
        $modClean = preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string) $modelo)));

        if (strlen($pnClean) >= 4) {
            if (isset($indiceProductos['byPn'][$pnClean])) {
                return $indiceProductos['byPn'][$pnClean];
            }
            if (isset($indiceProductos['byMod'][$pnClean])) {
                return $indiceProductos['byMod'][$pnClean];
            }
        }

        if (strlen($modClean) >= 4) {
            if (isset($indiceProductos['byMod'][$modClean])) {
                return $indiceProductos['byMod'][$modClean];
            }
            if (isset($indiceProductos['byPn'][$modClean])) {
                return $indiceProductos['byPn'][$modClean];
            }
        }

        return null;
    }

    public function obtenerSugerenciasFrecuencia(): array
    {
        try {
            $sugerencias = Caracteristicas_Sugerencias::where(function ($q) {
                    $q->where('idCaracteristica', 1)
                      ->orWhereHas('Caracteristicas', function ($qc) {
                          $qc->whereIn('especificacion', ['Hz', 'Frecuencia']);
                      });
                })
                ->pluck('sugerencia')
                ->map(fn ($s) => trim((string) $s))
                ->filter()
                ->unique()
                ->values()
                ->toArray();

            if (!empty($sugerencias)) {
                return $sugerencias;
            }
        } catch (\Throwable $e) {
            // Fallback
        }

        return ['60 Hz', '75 Hz', '100 Hz', '120 Hz', '144 Hz', '160 Hz', '165 Hz', '180 Hz', '240 Hz', '280 Hz', '300 Hz', '360 Hz'];
    }

    public function obtenerFrecuenciaProducto(int $idProducto): ?string
    {
        try {
            $caract = Caracteristicas_Producto::where('idProducto', $idProducto)
                ->where(function ($q) {
                    $q->where('idCaracteristica', 1)
                      ->orWhereHas('Caracteristicas', function ($qc) {
                          $qc->whereIn('especificacion', ['Hz', 'Frecuencia']);
                      });
                })
                ->value('caracteristicaProducto');

            if ($caract && trim($caract) !== '') {
                return trim($caract);
            }
        } catch (\Throwable $e) {
            // Ignorar
        }

        return null;
    }

    public function sincronizarFrecuenciasDesdeProductos(): int
    {
        $actualizados = 0;
        $items = LaptopSeguimiento::whereNotNull('idProducto')
            ->where(function ($q) {
                $q->whereNull('frecuencia')
                  ->orWhere('frecuencia', '')
                  ->orWhere('frecuencia', '-');
            })
            ->get();

        foreach ($items as $item) {
            $freq = $this->obtenerFrecuenciaProducto((int) $item->idProducto);
            if ($freq) {
                $item->frecuencia = $freq;
                $item->save();
                $actualizados++;
            }
        }

        return $actualizados;
    }

    public function obtenerSugerenciasTamano(): array
    {
        try {
            $sugerencias = Caracteristicas_Sugerencias::where('idCaracteristica', 2)
                ->pluck('sugerencia')
                ->map(fn ($s) => trim((string) $s))
                ->filter(function ($s) {
                    if ($s === '') return false;
                    if (preg_match('/(\d+(?:\.\d+)?)/', $s, $m)) {
                        return (float) $m[1] <= 19.0;
                    }
                    return true;
                })
                ->unique()
                ->sort(function ($a, $b) {
                    preg_match('/(\d+(?:\.\d+)?)/', $a, $ma);
                    preg_match('/(\d+(?:\.\d+)?)/', $b, $mb);
                    return ((float) ($ma[1] ?? 0)) <=> ((float) ($mb[1] ?? 0));
                })
                ->values()
                ->toArray();

            if (!empty($sugerencias)) {
                return $sugerencias;
            }
        } catch (\Throwable $e) {
            // Fallback
        }

        return ["11.6'", "13.3'", "14'", "14.5'", "15.6'", "16'", "16.1'", "17'", "17.3'", "18'"];
    }

    public function obtenerTamanoProducto(int $idProducto): ?string
    {
        try {
            $caract = Caracteristicas_Producto::where('idProducto', $idProducto)
                ->where(function ($q) {
                    $q->where('idCaracteristica', 2)
                      ->orWhereHas('Caracteristicas', function ($qc) {
                          $qc->where('especificacion', 'Pulgadas');
                      });
                })
                ->value('caracteristicaProducto');

            if ($caract && trim($caract) !== '') {
                return trim($caract);
            }
        } catch (\Throwable $e) {
            // Ignorar
        }

        return null;
    }

    public function sincronizarTamanosDesdeProductos(): int
    {
        $actualizados = 0;
        $items = LaptopSeguimiento::whereNotNull('idProducto')
            ->where(function ($q) {
                $q->whereNull('tamano')
                  ->orWhere('tamano', '')
                  ->orWhere('tamano', '-');
            })
            ->get();

        foreach ($items as $item) {
            $tam = $this->obtenerTamanoProducto((int) $item->idProducto);
            if ($tam) {
                $item->tamano = $tam;
                $item->save();
                $actualizados++;
            }
        }

        return $actualizados;
    }

    public function obtenerEspecificacionProducto(int $idProducto, int $idCaracteristica, array $nombres = []): ?string
    {
        try {
            $caract = Caracteristicas_Producto::where('idProducto', $idProducto)
                ->where(function ($q) use ($idCaracteristica, $nombres) {
                    $q->where('idCaracteristica', $idCaracteristica);
                    if (!empty($nombres)) {
                        $q->orWhereHas('Caracteristicas', function ($qc) use ($nombres) {
                            $qc->whereIn('especificacion', $nombres);
                        });
                    }
                })
                ->value('caracteristicaProducto');

            if ($caract && trim($caract) !== '') {
                return trim($caract);
            }
        } catch (\Throwable $e) {
            // Ignorar
        }

        return null;
    }

    public function obtenerSugerenciasRam(): array
    {
        try {
            $sugs = Caracteristicas_Sugerencias::where('idCaracteristica', 5)
                ->pluck('sugerencia')
                ->map(fn ($s) => trim((string) $s))
                ->filter()
                ->unique()
                ->sort(function ($a, $b) {
                    preg_match('/(\d+)/', $a, $ma);
                    preg_match('/(\d+)/', $b, $mb);
                    return ((int) ($ma[1] ?? 0)) <=> ((int) ($mb[1] ?? 0));
                })
                ->values()
                ->toArray();

            if (!empty($sugs)) {
                return $sugs;
            }
        } catch (\Throwable $e) {
            // Fallback
        }

        return ['4 GB', '8 GB', '12 GB', '16 GB', '24 GB', '32 GB', '64 GB'];
    }

    public function obtenerSugerenciasDisco(): array
    {
        try {
            $sugs = Caracteristicas_Sugerencias::where('idCaracteristica', 6)
                ->pluck('sugerencia')
                ->map(fn ($s) => trim((string) $s))
                ->filter()
                ->unique()
                ->sort(function ($a, $b) {
                    $toGb = function ($v) {
                        preg_match('/(\d+(?:\.\d+)?)\s*(TB|GB)?/i', $v, $m);
                        $n = (float) ($m[1] ?? 0);
                        return (isset($m[2]) && strtoupper($m[2]) === 'TB') ? $n * 1024 : $n;
                    };
                    return $toGb($a) <=> $toGb($b);
                })
                ->values()
                ->toArray();

            if (!empty($sugs)) {
                return $sugs;
            }
        } catch (\Throwable $e) {
            // Fallback
        }

        return ['128GB', '256GB', '512GB', '1TB', '2TB', '4TB'];
    }

    public function obtenerSugerenciasVideo(): array
    {
        try {
            $sugs = Caracteristicas_Sugerencias::where('idCaracteristica', 7)
                ->pluck('sugerencia')
                ->map(fn ($s) => trim((string) $s))
                ->filter()
                ->unique()
                ->sort(fn ($a, $b) => strnatcasecmp($a, $b))
                ->values()
                ->toArray();

            if (!empty($sugs)) {
                return $sugs;
            }
        } catch (\Throwable $e) {
            // Fallback
        }

        return ['Integrada INTEL', 'APU AMD', 'RTX 3050', 'RTX 4050', 'RTX 4060', 'RTX 4070', 'RTX 5060'];
    }

    public function sincronizarSpecsHardwareDesdeProductos(): array
    {
        $conteo = ['ram' => 0, 'disco' => 0, 'video' => 0];
        $items = LaptopSeguimiento::whereNotNull('idProducto')
            ->where(function ($q) {
                $q->whereNull('ram')->orWhere('ram', '')->orWhere('ram', '-')
                  ->orWhereNull('disco')->orWhere('disco', '')->orWhere('disco', '-')
                  ->orWhereNull('video')->orWhere('video', '')->orWhere('video', '-');
            })
            ->get();

        foreach ($items as $item) {
            $cambio = false;
            $idProd = (int) $item->idProducto;

            if (empty($item->ram) || $item->ram === '-') {
                $val = $this->obtenerEspecificacionProducto($idProd, 5, ['Memoria RAM']);
                if ($val) {
                    $item->ram = $val;
                    $conteo['ram']++;
                    $cambio = true;
                }
            }
            if (empty($item->disco) || $item->disco === '-') {
                $val = $this->obtenerEspecificacionProducto($idProd, 6, ['Almacenamiento']);
                if ($val) {
                    $item->disco = $val;
                    $conteo['disco']++;
                    $cambio = true;
                }
            }
            if (empty($item->video) || $item->video === '-') {
                $val = $this->obtenerEspecificacionProducto($idProd, 7, ['Graficos', 'Gráficos']);
                if ($val) {
                    $item->video = $val;
                    $conteo['video']++;
                    $cambio = true;
                }
            }

            if ($cambio) {
                $item->save();
            }
        }

        return $conteo;
    }

    public function sincronizarConInventarioProveedor(LaptopSeguimiento $seg): void
    {
        if (empty($seg->idProducto)) {
            return;
        }

        $provsData = $seg->proveedores_data ?? [];
        $proveedoresCfg = config('laptop_seguimiento.proveedores', []);

        $invProv = Inventario_Proveedor::where('idProducto', $seg->idProducto)->first();

        $primerProveedorActivo = 22;
        $tieneStockAlguno = false;

        foreach ($proveedoresCfg as $idProv => $cfg) {
            $celda = $provsData[$idProv] ?? $provsData[(string) $idProv] ?? null;
            if ($celda && !empty($celda['valor'])) {
                $primerProveedorActivo = (int) $idProv;
                if (($celda['tipo'] ?? '') === 'STOCK' || ($celda['tipo'] ?? '') === 'CODIGO') {
                    $tieneStockAlguno = true;
                }
            }
        }

        if (!$invProv) {
            $nextId = ((int) Inventario_Proveedor::max('idInventarioProveedor')) + 1;
            $invProv = Inventario_Proveedor::create([
                'idInventarioProveedor' => $nextId,
                'idProducto'            => $seg->idProducto,
                'idProveedor'           => $primerProveedorActivo,
                'stock'                 => $tieneStockAlguno ? max(1, (int) $seg->stock_texto) : 0,
                'estado'                => 'VIGENTE',
            ]);
        }

        foreach ($proveedoresCfg as $idProv => $cfg) {
            $celda = $provsData[$idProv] ?? $provsData[(string) $idProv] ?? ['valor' => '', 'tipo' => 'VACIO'];
            $valor = trim((string) ($celda['valor'] ?? ''));
            $tipo = $celda['tipo'] ?? 'VACIO';

            if ($valor === '' || $tipo === 'VACIO') {
                InventarioProveedorSku::where('idInventarioProveedor', $invProv->idInventarioProveedor)
                    ->where('idProveedor', (int) $idProv)
                    ->delete();
                continue;
            }

            InventarioProveedorSku::updateOrCreate(
                [
                    'idInventarioProveedor' => $invProv->idInventarioProveedor,
                    'idProveedor'           => (int) $idProv,
                ],
                [
                    'sku_proveedor' => $valor,
                    'part_number'   => $seg->part_number,
                    'hay_mas'       => in_array($tipo, ['STOCK', 'CODIGO'], true),
                    'datos_extra'   => [
                        'tipo_celda' => $tipo,
                        'valor'      => $valor,
                        'origen'     => 'seguimiento_laptops',
                    ],
                ]
            );
        }
    }
}
