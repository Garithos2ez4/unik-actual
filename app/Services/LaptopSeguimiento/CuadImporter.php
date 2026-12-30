<?php

namespace App\Services\LaptopSeguimiento;

use App\Models\Catalogo\MarcaProducto;
use App\Models\Inventario\LaptopSeguimiento;
use Illuminate\Support\Facades\DB;

/**
 * Importador de lista Excel de Cuadrado Electronics (idProveedor = 40).
 * Columnas: A=SKU (P/N), B=MARCA, C=MODELO, D=DESCRIPCION, E=STOCK, F=FACTURADO (S/.).
 */
class CuadImporter
{
    public const ID_PROVEEDOR = 40;

    public function __construct(
        protected LaptopSeguimientoCatalogoService $catalogo
    ) {}

    public function importarDesdeFilas(array $rows, array $options = []): array
    {
        $soloIngles              = (bool) ($options['solo_ingles'] ?? true);
        $marcarAgotadosFaltantes = (bool) ($options['marcar_agotados_faltantes'] ?? true);
        $idUserImport            = !empty($options['idUser']) ? (int) $options['idUser'] : null;
        $responsableImport       = !empty($options['responsable_texto']) ? trim((string) $options['responsable_texto']) : null;

        $idProvCuad = self::ID_PROVEEDOR;
        $marcasCfg  = config('laptop_seguimiento.marcas', []);
        $marcasDb   = MarcaProducto::pluck('idMarca', 'nombreMarca')
            ->mapWithKeys(fn ($id, $name) => [strtoupper(trim((string) $name)) => (int) $id])
            ->all();

        $hoy = now()->toDateString();
        $indiceProductos = [];

        $existentes = LaptopSeguimiento::all();
        $porPn      = [];
        $porModelo  = [];

        foreach ($existentes as $seg) {
            $pnNorm = $this->catalogo->normalizarCodigo($seg->part_number);
            if ($pnNorm !== '' && !isset($porPn[$pnNorm])) {
                $porPn[$pnNorm] = $seg;
            }
            $modNorm = $this->catalogo->normalizarCodigo($seg->modelo);
            if (strlen($modNorm) >= 6 && !isset($porModelo[$modNorm])) {
                $porModelo[$modNorm] = $seg;
            }
        }

        $actualizados        = 0;
        $creados             = 0;
        $agotados            = 0;
        $omitidosEspanol     = 0;
        $omitidosNoLaptop    = 0;
        $vinculados          = 0;
        $detalleCreados      = [];
        $detalleActualizados = [];
        $detalleAgotados     = [];
        $detalleVinculadas   = [];
        $idsProcesados       = [];
        $seccionActual       = '';
        $maxOrden            = (int) (LaptopSeguimiento::max('orden') ?? 0);

        DB::beginTransaction();
        try {
            foreach ($rows as $rowData) {
                $colA = trim((string) ($rowData[0] ?? ''));
                $colB = trim((string) ($rowData[1] ?? ''));
                $colC = trim((string) ($rowData[2] ?? ''));
                $colD = trim((string) ($rowData[3] ?? ''));
                $colE = trim((string) ($rowData[4] ?? ''));
                $colF = trim((string) ($rowData[5] ?? ''));

                $aUp = strtoupper($colA);
                $dUp = strtoupper($colD);

                // Detectar cabeceras de sección (ej: "LAPTOP GAMING AMERICANAS // ...", "LAPTOP GAMING AMD RYZEN 7 //LATINA")
                if (str_contains($aUp, 'LAPTOP') || str_contains($dUp, 'THINKPAD') || $aUp === 'ULTRA') {
                    $seccionActual = $aUp . ' ' . $dUp;
                    continue;
                }

                // Saltar encabezados de columnas o filas vacías
                if ($aUp === '' || $aUp === 'SKU' || $colD === '') {
                    continue;
                }

                // Omitir no-laptops
                if (preg_match('/\b(MONITOR|IMPRESORA|TABLET|IPAD|IPHONE|ALL\s+IN\s+ONE|PROYECTOR|MOCHILA|MOUSE|CARGADOR)\b/i', $colB . ' ' . $colD)) {
                    $omitidosNoLaptop++;
                    continue;
                }

                // Determinar si es teclado inglés (Americana) o español (Latina)
                $esAmericana = str_contains($seccionActual, 'AMERICAN')
                    || preg_match('/TECLADO\s+(AMERICANO|INGL[EÉ]S|US)\b/i', $dUp)
                    || preg_match('/(US|LL\/A|PUS)\b/i', $colA . ' ' . $colC);
                $esLatina = str_contains($seccionActual, 'LATINA')
                    || preg_match('/TECLADO\s+ESPA[ÑN]OL/i', $dUp)
                    || preg_match('/(LM|LA#ABM|XPE|PE)\b/i', $colA . ' ' . $colC);

                if ($soloIngles && $esLatina && !$esAmericana) {
                    $omitidosEspanol++;
                    continue;
                }

                $stockNum = is_numeric($colE) ? (int) $colE : 0;
                $parsed   = $this->parseFila($colA, $colB, $colC, $colD);
                $precioTxt = trim($colF);
                $partNumber = $parsed['part_number'];
                $pnNorm     = $this->catalogo->normalizarCodigo($partNumber);
                $modNorm    = $this->catalogo->normalizarCodigo($parsed['modelo']);

                $obsPartes = ['CUAD'];
                if ($precioTxt !== '') $obsPartes[] = $precioTxt;
                if ($stockNum > 0) $obsPartes[] = "Stock:{$stockNum}";
                $obsCuad = '[' . implode(' | ', $obsPartes) . ']';

                $seg = null;
                if ($pnNorm !== '' && isset($porPn[$pnNorm])) {
                    $seg = $porPn[$pnNorm];
                } elseif (strlen($modNorm) >= 6 && isset($porModelo[$modNorm])) {
                    $seg = $porModelo[$modNorm];
                }

                $celdaCuad = $stockNum > 0
                    ? array_filter(['valor' => 'x', 'tipo' => 'STOCK', 'precio' => $precioTxt ?: null], fn ($v) => $v !== null)
                    : array_filter(['valor' => 'PROV', 'tipo' => 'PROV', 'precio' => $precioTxt ?: null], fn ($v) => $v !== null);

                if ($seg) {
                    $provs = $seg->proveedores_data ?? [];
                    $valAnterior = trim((string) (($provs[$idProvCuad]['valor'] ?? '') ?: ($provs[(string) $idProvCuad]['valor'] ?? '')));
                    $estadoAnterior = (string) ($seg->estado_fila ?? '');

                    $provs[$idProvCuad] = $celdaCuad;

                    $seg->proveedores_data = $provs;
                    $seg->fecha_revision   = $hoy;
                    if ($stockNum > 0) {
                        $seg->estado_fila = 'CON_STOCK';
                    }
                    $seg->oculto = false;
                    if ($idUserImport !== null) $seg->idUser = $idUserImport;
                    if ($responsableImport !== null) $seg->responsable_texto = $responsableImport;

                    $cambios = [];
                    if ($estadoAnterior !== $seg->estado_fila) {
                        $cambios[] = "Estado: {$estadoAnterior} → {$seg->estado_fila}";
                    }
                    if ($valAnterior === '' && $stockNum > 0) {
                        $cambios[] = "CUAD: Stock ({$stockNum})";
                    }

                    if (empty($seg->part_number) && $partNumber !== '') { $seg->part_number = $partNumber; $cambios[] = 'P/N'; }
                    if (empty($seg->tamano) && !empty($parsed['tamano'])) { $seg->tamano = $parsed['tamano']; $cambios[] = 'Tam'; }
                    if (empty($seg->frecuencia) && !empty($parsed['frecuencia'])) { $seg->frecuencia = $parsed['frecuencia']; $cambios[] = 'Hz'; }
                    if (empty($seg->procesador) && !empty($parsed['procesador'])) { $seg->procesador = $parsed['procesador']; $cambios[] = 'CPU'; }
                    if (empty($seg->ram) && !empty($parsed['ram'])) { $seg->ram = $parsed['ram']; $cambios[] = 'RAM'; }
                    if (empty($seg->disco) && !empty($parsed['disco'])) { $seg->disco = $parsed['disco']; $cambios[] = 'Disco'; }
                    if (empty($seg->video) && !empty($parsed['video'])) { $seg->video = $parsed['video']; $cambios[] = 'Video'; }
                    if (empty($seg->serie) && !empty($parsed['serie'])) { $seg->serie = $parsed['serie']; }

                    $obsActual = trim((string) ($seg->observacion ?? ''));
                    $obsLimpia = trim(preg_replace('/\[CUAD[^\]]+\]/i', '', $obsActual) ?? $obsActual);
                    $seg->observacion = trim($obsLimpia . ' ' . $obsCuad);

                    if (empty($seg->idProducto)) {
                        $idProd = $this->catalogo->buscarProductoVinculado($seg->part_number, $seg->modelo, $indiceProductos);
                        if ($idProd) {
                            $seg->idProducto = $idProd;
                            $vinculados++;
                            $cambios[] = 'Vinculado';
                            $detalleVinculadas[] = [
                                'codigo'     => 'CUAD',
                                'marca'      => $seg->marca_nombre,
                                'modelo'     => $seg->modelo,
                                'pn'         => $seg->part_number ?: $partNumber,
                                'idProducto' => $idProd,
                                'precio'     => null,
                            ];
                        }
                    }

                    $seg->save();
                    if ($seg->idProducto && $esAmericana && !$esLatina) {
                        $this->catalogo->marcarTecladoInglesProducto((int) $seg->idProducto, true);
                    }
                    $this->catalogo->sincronizarConInventarioProveedor($seg);

                    $detalleActualizados[] = [
                        'codigo'  => $stockNum > 0 ? "CUAD ({$stockNum})" : 'CUAD',
                        'marca'   => $seg->marca_nombre,
                        'modelo'  => $seg->modelo,
                        'pn'      => $seg->part_number ?: $partNumber,
                        'precio'  => null,
                        'cambios' => trim(($precioTxt ? "{$precioTxt} · " : '') . (!empty($cambios) ? implode(' · ', $cambios) : 'Fecha/Stock confirmado')),
                    ];

                    $idsProcesados[$seg->idLaptopSeguimiento] = true;
                    $actualizados++;
                } else {
                    $marcaNombre = $parsed['marca_nombre'];
                    $idMarca     = $marcasCfg[$marcaNombre]['idMarca'] ?? ($marcasDb[$marcaNombre] ?? null);
                    $idProd      = $this->catalogo->buscarProductoVinculado($partNumber, $parsed['modelo'], $indiceProductos);
                    if ($idProd) {
                        $vinculados++;
                        $detalleVinculadas[] = [
                            'codigo'     => 'CUAD',
                            'marca'      => $marcaNombre,
                            'modelo'     => $parsed['modelo'],
                            'pn'         => $partNumber,
                            'idProducto' => $idProd,
                            'precio'     => null,
                        ];
                    }

                    $provsData = [];
                    foreach (array_keys(config('laptop_seguimiento.proveedores', [])) as $idP) {
                        $provsData[(int) $idP] = ((int) $idP === $idProvCuad)
                            ? $celdaCuad
                            : ['valor' => '', 'tipo' => 'VACIO'];
                    }

                    $cuentasData = [];
                    foreach (array_keys(config('laptop_seguimiento.cuentas_ml', [])) as $idC) {
                        $cuentasData[(int) $idC] = false;
                    }

                    $nuevo = LaptopSeguimiento::create([
                        'idProducto'        => $idProd,
                        'idMarca'           => $idMarca,
                        'marca_nombre'      => $marcaNombre,
                        'plataforma_cpu'    => $parsed['plataforma_cpu'],
                        'gama'              => $parsed['gama'],
                        'idUser'            => $idUserImport,
                        'responsable_texto' => $responsableImport,
                        'modelo'            => $parsed['modelo'],
                        'serie'             => $parsed['serie'],
                        'tamano'            => $parsed['tamano'],
                        'frecuencia'        => $parsed['frecuencia'],
                        'procesador'        => $parsed['procesador'],
                        'ram'               => $parsed['ram'],
                        'disco'             => $parsed['disco'],
                        'video'             => $parsed['video'],
                        'part_number'       => $partNumber ?: null,
                        'stock_texto'       => $stockNum > 0 ? (string) $stockNum : null,
                        'fecha_revision'    => $hoy,
                        'estado_fila'       => $stockNum > 0 ? 'CON_STOCK' : 'NORMAL',
                        'proveedores_data'  => $provsData,
                        'cuentas_ml_data'   => $cuentasData,
                        'observacion'       => $obsCuad,
                        'oculto'            => false,
                        'orden'             => ++$maxOrden,
                    ]);

                    if ($idProd && $esAmericana && !$esLatina) {
                        $this->catalogo->marcarTecladoInglesProducto((int) $idProd, true);
                    }
                    $this->catalogo->sincronizarConInventarioProveedor($nuevo);

                    $detalleCreados[] = [
                        'codigo' => $stockNum > 0 ? "CUAD ({$stockNum})" : 'CUAD',
                        'marca'  => $marcaNombre,
                        'modelo' => $parsed['modelo'],
                        'pn'     => $partNumber,
                        'cpu'    => $parsed['procesador'] ?? '',
                        'specs'  => trim(implode(' / ', array_filter([$parsed['ram'], $parsed['disco'], $parsed['video'], $precioTxt]))),
                        'precio' => null,
                    ];

                    if ($pnNorm !== '') $porPn[$pnNorm] = $nuevo;
                    $idsProcesados[$nuevo->idLaptopSeguimiento] = true;
                    $creados++;
                }
            }

            if ($marcarAgotadosFaltantes) {
                foreach ($existentes as $seg) {
                    if (isset($idsProcesados[$seg->idLaptopSeguimiento])) continue;

                    $provs = $seg->proveedores_data ?? [];
                    $celdaCuad = $provs[$idProvCuad] ?? $provs[(string) $idProvCuad] ?? ['valor' => '', 'tipo' => 'VACIO'];
                    $tipoCuad  = $celdaCuad['tipo'] ?? 'VACIO';
                    $valCuad   = trim((string) ($celdaCuad['valor'] ?? ''));

                    if ($valCuad === '' || $tipoCuad === 'VACIO') continue;

                    $provs[$idProvCuad] = ['valor' => '', 'tipo' => 'VACIO'];
                    $seg->proveedores_data = $provs;

                    $tieneOtroStock = is_numeric($seg->stock_unik) && (int) $seg->stock_unik > 0;
                    if (!$tieneOtroStock) {
                        foreach ($provs as $idP => $celdaP) {
                            if ((int) $idP === $idProvCuad) continue;
                            if (in_array($celdaP['tipo'] ?? 'VACIO', ['STOCK', 'CODIGO'], true)) {
                                $tieneOtroStock = true;
                                break;
                            }
                        }
                    }

                    $seg->fecha_revision = $hoy;
                    if ($idUserImport !== null) $seg->idUser = $idUserImport;
                    if ($responsableImport !== null) $seg->responsable_texto = $responsableImport;

                    if (!$tieneOtroStock && !in_array($seg->estado_fila, ['DESHABILITADA', 'PAUSADA'], true)) {
                        $seg->estado_fila = 'DESHABILITADA';
                        $agotados++;
                        $detalleAgotados[] = [
                            'marca'           => $seg->marca_nombre,
                            'modelo'          => $seg->modelo,
                            'pn'              => $seg->part_number ?? '',
                            'codigo_anterior' => $valCuad,
                        ];
                    }

                    $seg->save();
                    $this->catalogo->sincronizarConInventarioProveedor($seg);
                }
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return [
            'actualizados'         => $actualizados,
            'creados'              => $creados,
            'agotados'             => $agotados,
            'omitidos_refurbished' => 0,
            'omitidos_arequipa'    => 0,
            'omitidos_no_laptop'   => $omitidosNoLaptop + $omitidosEspanol,
            'vinculados'           => $vinculados,
            'fecha'                => $hoy,
            'responsable'          => $responsableImport,
            'detalle_creados'      => $detalleCreados,
            'detalle_actualizados' => $detalleActualizados,
            'detalle_agotados'     => $detalleAgotados,
            'detalle_vinculadas'   => $detalleVinculadas,
            'titulo'               => 'Lista CUADRADO Importada',
        ];
    }

    public function parseFila(string $sku, string $marcaCol, string $modeloCol, string $desc): array
    {
        $fuenteUp = strtoupper($marcaCol . ' ' . $modeloCol . ' ' . $desc);

        // 1. Marca
        $marca = 'OTRA';
        if (str_contains($fuenteUp, 'MAC BOOK') || str_contains($fuenteUp, 'MACBOOK') || str_contains($fuenteUp, 'APPLE')) {
            $marca = 'APPLE';
        } elseif (str_contains($fuenteUp, 'ALIENWARE') || str_contains($fuenteUp, 'DELL')) {
            $marca = 'DELL';
        } else {
            foreach (['LENOVO', 'ASUS', 'ACER', 'HP', 'MSI', 'GIGABYTE', 'GATEWAY'] as $mKnown) {
                if (str_contains($fuenteUp, $mKnown)) {
                    $marca = $mKnown;
                    break;
                }
            }
        }

        // 2. Part Number (preferir código limpio de Col A, o modelo entre paréntesis)
        $partNumber = strtoupper(trim(preg_replace('/\s+/', '', $sku) ?? $sku));
        if (preg_match('/\(([A-Z0-9\-\.#\/]{6,})\)/i', $modeloCol, $mParen)) {
            $cand = strtoupper(trim($mParen[1]));
            if (strlen($cand) >= 6 && strlen($partNumber) > 15) {
                $partNumber = $cand;
            }
        }

        // 3. Modelo y Serie
        $modeloBase = trim(preg_replace('/^' . preg_quote($marca, '/') . '\b\s*/i', '', $marcaCol) ?? $marcaCol);
        $modelo = trim($modeloBase . ' ' . $modeloCol);
        $modelo = mb_substr(trim(preg_replace('/\s+/', ' ', $modelo) ?? $modelo), 0, 180);

        $serie = null;
        if (preg_match('/\b(ROG\s*ZEPHYRUS|ROG\s*STRIX|TUF|LOQ|LEGION|THINKPAD|IDEAPAD|YOGA|VICTUS|OMEN|NITRO|PREDATOR|CYBORG|CYBORD|THIN|KATANA|AERO|ALIENWARE|MAC\s*BOOK\s*AIR)\b/i', $fuenteUp, $mSer)) {
            $serie = strtoupper(str_replace('CYBORD', 'CYBORG', trim($mSer[1])));
        }

        // 4. Procesador
        $procesador = null;
        $cpuPatterns = [
            '/\b(CHIP\s+APPLE\s+M[1-5]|APPLE\s+M[1-5])\b/i',
            '/\b((?:INTEL\s+)?CORE\s+ULTRA\s+[579][\s-]+\d{3}[A-Z]*)\b/i',
            '/\b((?:INTEL\s+)?CORE\s+I[3579][\s-]+\d{4,5}[A-Z]*)\b/i',
            '/\b((?:INTEL\s+)?CORE\s+[3579][\s-]+\d{3}[A-Z]*)\b/i',
            '/\b((?:AMD\s+)?RYZEN\s+(?:AI\s+)?[3579][\s-]+\d{2,4}[A-Z]*)\b/i',
            '/\b(CELERON\s+N\d{3,4}|ATHLON\s+\d{4}[A-Z]*)\b/i',
        ];
        foreach ($cpuPatterns as $pat) {
            if (preg_match($pat, $desc, $mCpu)) {
                $procesador = trim(preg_replace('/^CHIP\s+/i', '', $mCpu[1]) ?? $mCpu[1]);
                break;
            }
        }

        $gama       = $this->catalogo->detectarGama($procesador);
        $plataforma = $this->catalogo->detectarPlataformaCpu($procesador, $gama);

        // 5. RAM
        $ram = null;
        if (preg_match('/\b(4|8|12|16|24|32|64)\s*GB(?:\s*(?:\([^)]+\))?\s*(?:DDR[45]|LPDDR[45]X?|-ON|RAM))?/i', $desc, $mRam)) {
            $ram = $mRam[1] . ' GB';
        }

        // 6. Disco
        $disco = null;
        if (preg_match('/\b(\d+)\s*TB\s*(?:SSD|NVME|PCIE)?\b/i', $desc, $mTb)) {
            $disco = $mTb[1] . 'TB';
        } elseif (preg_match('/\b(128|256|512)\s*GB\s*(?:SSD|NVME|UFS)?\b/i', $desc, $mGb)) {
            $disco = $mGb[1] . ' GB';
        }

        // 7. Tamaño
        $tamano = null;
        if (preg_match('/\b(13(?:\.\d)?|14(?:\.\d)?|15\.[136]|16(?:\.\d)?|17\.3|18(?:\.0)?)\s*["”\']/u', $desc, $mTam)) {
            $tamano = rtrim(rtrim($mTam[1], '0'), '.') . '"';
        }

        // 8. Frecuencia (Hz)
        $frecuencia = null;
        if (preg_match('/\b(60|90|120|144|165|180|240|300|360)\s*HZ\b/i', $desc, $mHz)) {
            $frecuencia = $mHz[1] . ' Hz';
        }

        // 9. Video
        $video = null;
        if (preg_match('/\b(RTX\s*\d{4}(?:\s*(?:TI|SUPER))?)(?:\s*(\d{1,2})\s*GB)?\b/i', $desc, $mGpu)) {
            $gpuModel = preg_replace('/\s+/', ' ', strtoupper(trim($mGpu[1])));
            $vram = !empty($mGpu[2]) ? $mGpu[2] . 'GB ' : '';
            $video = trim($vram . $gpuModel);
        }

        return [
            'marca_nombre'   => $marca,
            'modelo'         => $modelo,
            'part_number'    => $partNumber,
            'serie'          => $serie,
            'procesador'     => $procesador ? mb_substr($procesador, 0, 120) : null,
            'gama'           => $gama,
            'plataforma_cpu' => $plataforma,
            'ram'            => $ram,
            'disco'          => $disco,
            'tamano'         => $tamano,
            'frecuencia'     => $frecuencia,
            'video'          => $video,
        ];
    }
}
