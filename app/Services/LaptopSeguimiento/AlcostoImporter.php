<?php

namespace App\Services\LaptopSeguimiento;

use App\Models\Catalogo\MarcaProducto;
use App\Models\Inventario\LaptopSeguimiento;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Importador de lista Excel de Alcosto.pe (idProveedor = 48).
 */
class AlcostoImporter
{
    public const ID_PROVEEDOR = 48;

    public function __construct(
        protected LaptopSeguimientoCatalogoService $catalogo
    ) {}

    public function importarDesdeArchivo(string $filePath, array $options = []): array
    {
        if (!file_exists($filePath)) {
            throw new \RuntimeException("No se encontró el archivo de Alcosto: {$filePath}");
        }

        $spreadsheet = IOFactory::load($filePath);
        $sheet       = $spreadsheet->getActiveSheet();
        $highestRow  = $sheet->getHighestDataRow();

        $rows = [];
        for ($row = 1; $row <= $highestRow; $row++) {
            $rows[] = [
                trim((string) $sheet->getCell("A{$row}")->getFormattedValue()),
                trim((string) $sheet->getCell("B{$row}")->getFormattedValue()),
                trim((string) $sheet->getCell("C{$row}")->getFormattedValue()),
                trim((string) $sheet->getCell("D{$row}")->getFormattedValue()),
                trim((string) $sheet->getCell("E{$row}")->getFormattedValue()),
                trim((string) $sheet->getCell("F{$row}")->getFormattedValue()),
                trim((string) $sheet->getCell("G{$row}")->getFormattedValue()),
            ];
        }

        return $this->importarDesdeFilas($rows, $options);
    }

    public function importarDesdeFilas(array $rows, array $options = []): array
    {
        $ignorarRefurbished      = (bool) ($options['ignorar_refurbished'] ?? true);
        $ignorarSoloArequipa     = (bool) ($options['ignorar_solo_arequipa'] ?? true);
        $marcarAgotadosFaltantes = (bool) ($options['marcar_agotados_faltantes'] ?? true);
        $idUserImport            = !empty($options['idUser']) ? (int) $options['idUser'] : null;
        $responsableImport       = !empty($options['responsable_texto']) ? trim((string) $options['responsable_texto']) : null;

        $idProvAlcosto = self::ID_PROVEEDOR;
        $marcasCfg = config('laptop_seguimiento.marcas', []);
        $marcasDb  = MarcaProducto::pluck('idMarca', 'nombreMarca')
            ->mapWithKeys(fn ($id, $name) => [strtoupper(trim((string) $name)) => (int) $id])
            ->all();

        $hoy = now()->toDateString();
        $indiceProductos = [];

        $existentes = LaptopSeguimiento::all();
        $porPn      = [];
        $porCodigo  = [];

        foreach ($existentes as $seg) {
            $pnNorm = $this->catalogo->normalizarCodigo($seg->part_number);
            if ($pnNorm !== '' && !isset($porPn[$pnNorm])) {
                $porPn[$pnNorm] = $seg;
            }
            $provs = $seg->proveedores_data ?? [];
            $celdaAlc = $provs[$idProvAlcosto] ?? $provs[(string) $idProvAlcosto] ?? null;
            $codAlc = strtoupper(trim((string) ($celdaAlc['valor'] ?? '')));
            if ($codAlc !== '' && preg_match('/^W\d{3,}$/i', $codAlc) && !isset($porCodigo[$codAlc])) {
                $porCodigo[$codAlc] = $seg;
            }
        }

        $actualizados        = 0;
        $creados             = 0;
        $agotados            = 0;
        $omitidosRefurb      = 0;
        $omitidosArequipa    = 0;
        $omitidosNoLaptop    = 0;
        $vinculados          = 0;
        $detalleCreados      = [];
        $detalleActualizados = [];
        $detalleAgotados     = [];
        $detalleVinculadas   = [];
        $idsProcesados       = [];
        $gamaSeccionActual   = '';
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
                $colG = trim((string) ($rowData[6] ?? ''));

                $colAUpper = strtoupper($colA);

                if ($colA !== '' && $colB === '' && $colC === '' && !preg_match('/^W\d{3,}$/i', $colA) && $colAUpper !== 'CODIGO') {
                    $gamaSeccionActual = $colA;
                    continue;
                }

                if ($colAUpper === 'CODIGO' || $colC === '' || !preg_match('/^W\d{3,}$/i', $colA)) {
                    continue;
                }

                $descClean = trim(preg_replace('/\s+/', ' ', $colC) ?? $colC);
                $descUpper = strtoupper($descClean);

                if (
                    strtoupper(trim($gamaSeccionActual)) === 'ONN'
                    || preg_match('/\b(STREAMING\s+BOX|GOOGLE\s+TV|TV\s+BOX|CHROMECAST|PROYECTOR|IMPRESORA|MONITOR|PARLANTE|TABLET|IPAD|IPHONE)\b/i', $descUpper)
                ) {
                    $omitidosNoLaptop++;
                    continue;
                }

                if ($ignorarRefurbished && preg_match('/REFURB/i', $colE)) {
                    $omitidosRefurb++;
                    continue;
                }

                if ($ignorarSoloArequipa && preg_match('/AREQUIPA/i', $colG)) {
                    $omitidosArequipa++;
                    continue;
                }

                $codigoAlcosto = strtoupper($colA);
                $partNumber    = trim(preg_replace('/\s+/', ' ', $colB) ?? $colB);
                $pnNorm        = $this->catalogo->normalizarCodigo($partNumber);
                $precioUsd     = $this->parsePrecio($colD);
                $statusClean   = trim(preg_replace('/\s+/', ' ', $colF) ?? $colF);
                $notaClean     = trim(preg_replace('/\s+/', ' ', $colG) ?? $colG);
                $condClean     = trim(preg_replace('/\s+/', ' ', $colE) ?? $colE);

                $parsed = $this->parseDescripcion($descClean, $gamaSeccionActual, $partNumber);

                $obsPartes = [];
                if ($precioUsd !== null) $obsPartes[] = 'ALC $' . number_format($precioUsd, 2, '.', '');
                if ($statusClean !== '') $obsPartes[] = $statusClean;
                if (preg_match('/REFURB/i', $condClean)) $obsPartes[] = $condClean;
                if ($notaClean !== '') $obsPartes[] = $notaClean;
                $obsAlcosto = !empty($obsPartes) ? '[' . implode(' | ', $obsPartes) . ']' : null;

                $seg = null;
                if ($pnNorm !== '' && isset($porPn[$pnNorm])) {
                    $seg = $porPn[$pnNorm];
                } elseif (isset($porCodigo[$codigoAlcosto])) {
                    $seg = $porCodigo[$codigoAlcosto];
                }

                $esTecladoEspanol = (bool) preg_match('/TECLADO\s+ESPA[ÑN]OL/i', $descUpper);

                $precioFmt = $precioUsd !== null
                    ? '$' . number_format($precioUsd, $precioUsd == floor($precioUsd) ? 0 : 2, '.', ',')
                    : null;

                if ($seg) {
                    $provs = $seg->proveedores_data ?? [];
                    $codAnterior = trim((string) (($provs[$idProvAlcosto]['valor'] ?? '') ?: ($provs[(string) $idProvAlcosto]['valor'] ?? '')));
                    $estadoAnterior = (string) ($seg->estado_fila ?? '');

                    $provs[$idProvAlcosto] = array_filter([
                        'valor'  => $codigoAlcosto,
                        'tipo'   => 'CODIGO',
                        'precio' => $precioFmt,
                    ], fn ($v) => $v !== null);

                    $seg->proveedores_data = $provs;
                    $seg->fecha_revision   = $hoy;
                    $seg->estado_fila      = 'CON_STOCK';
                    $seg->oculto           = false;
                    if ($idUserImport !== null) $seg->idUser = $idUserImport;
                    if ($responsableImport !== null) $seg->responsable_texto = $responsableImport;

                    $cambios = [];
                    if ($codAnterior !== $codigoAlcosto) {
                        $cambios[] = $codAnterior !== '' ? "ALC: {$codAnterior} → {$codigoAlcosto}" : "ALC: {$codigoAlcosto}";
                    }
                    if ($estadoAnterior !== 'CON_STOCK') {
                        $cambios[] = "Estado: {$estadoAnterior} → CON_STOCK";
                    }

                    if (empty($seg->part_number) && $partNumber !== '') { $seg->part_number = $partNumber; $cambios[] = 'P/N'; }
                    if (empty($seg->tamano) && !empty($parsed['tamano'])) { $seg->tamano = $parsed['tamano']; $cambios[] = 'Tam'; }
                    if (empty($seg->frecuencia) && !empty($parsed['frecuencia'])) { $seg->frecuencia = $parsed['frecuencia']; $cambios[] = 'Hz'; }
                    if (empty($seg->procesador) && !empty($parsed['procesador'])) { $seg->procesador = $parsed['procesador']; $cambios[] = 'CPU'; }
                    if (empty($seg->ram) && !empty($parsed['ram'])) { $seg->ram = $parsed['ram']; $cambios[] = 'RAM'; }
                    if (empty($seg->disco) && !empty($parsed['disco'])) { $seg->disco = $parsed['disco']; $cambios[] = 'Disco'; }
                    if (empty($seg->video) && !empty($parsed['video'])) { $seg->video = $parsed['video']; $cambios[] = 'Video'; }
                    if (empty($seg->serie) && !empty($parsed['serie'])) { $seg->serie = $parsed['serie']; }

                    if ($obsAlcosto !== null) {
                        $obsActual = trim((string) ($seg->observacion ?? ''));
                        $obsLimpia = trim(preg_replace('/\[ALC\s+\$[^\]]+\]/i', '', $obsActual) ?? $obsActual);
                        $seg->observacion = trim($obsLimpia . ' ' . $obsAlcosto);
                    }

                    if (empty($seg->idProducto)) {
                        $idProd = $this->catalogo->buscarProductoVinculado($seg->part_number, $seg->modelo, $indiceProductos);
                        if ($idProd) {
                            $seg->idProducto = $idProd;
                            $vinculados++;
                            $cambios[] = 'Vinculado';
                            $detalleVinculadas[] = [
                                'codigo'     => $codigoAlcosto,
                                'marca'      => $seg->marca_nombre,
                                'modelo'     => $seg->modelo,
                                'pn'         => $seg->part_number ?: $partNumber,
                                'idProducto' => $idProd,
                                'precio'     => $precioUsd,
                            ];
                        }
                    }

                    $seg->save();

                    if ($seg->idProducto && !$esTecladoEspanol) {
                        $this->catalogo->marcarTecladoInglesProducto((int) $seg->idProducto, true);
                    }
                    $this->catalogo->sincronizarConInventarioProveedor($seg);

                    $detalleActualizados[] = [
                        'codigo'  => $codigoAlcosto,
                        'marca'   => $seg->marca_nombre,
                        'modelo'  => $seg->modelo,
                        'pn'      => $seg->part_number ?: $partNumber,
                        'precio'  => $precioUsd,
                        'cambios' => !empty($cambios) ? implode(' · ', $cambios) : 'Fecha/Stock confirmado',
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
                            'codigo'     => $codigoAlcosto,
                            'marca'      => $marcaNombre,
                            'modelo'     => $parsed['modelo'],
                            'pn'         => $partNumber,
                            'idProducto' => $idProd,
                            'precio'     => $precioUsd,
                        ];
                    }

                    $provsData = [];
                    foreach (array_keys(config('laptop_seguimiento.proveedores', [])) as $idP) {
                        $provsData[(int) $idP] = ((int) $idP === $idProvAlcosto)
                            ? array_filter(['valor' => $codigoAlcosto, 'tipo' => 'CODIGO', 'precio' => $precioFmt], fn ($v) => $v !== null)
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
                        'fecha_revision'    => $hoy,
                        'estado_fila'       => 'CON_STOCK',
                        'proveedores_data'  => $provsData,
                        'cuentas_ml_data'   => $cuentasData,
                        'observacion'       => $obsAlcosto,
                        'oculto'            => false,
                        'orden'             => ++$maxOrden,
                    ]);

                    if ($idProd && !$esTecladoEspanol) {
                        $this->catalogo->marcarTecladoInglesProducto((int) $idProd, true);
                    }
                    $this->catalogo->sincronizarConInventarioProveedor($nuevo);

                    $detalleCreados[] = [
                        'codigo' => $codigoAlcosto,
                        'marca'  => $marcaNombre,
                        'modelo' => $parsed['modelo'],
                        'pn'     => $partNumber,
                        'cpu'    => $parsed['procesador'] ?? '',
                        'specs'  => trim(implode(' / ', array_filter([$parsed['ram'], $parsed['disco'], $parsed['video']]))),
                        'precio' => $precioUsd,
                    ];

                    if ($pnNorm !== '') $porPn[$pnNorm] = $nuevo;
                    $porCodigo[$codigoAlcosto] = $nuevo;
                    $idsProcesados[$nuevo->idLaptopSeguimiento] = true;
                    $creados++;
                }
            }

            if ($marcarAgotadosFaltantes) {
                foreach ($existentes as $seg) {
                    if (isset($idsProcesados[$seg->idLaptopSeguimiento])) continue;

                    $provs = $seg->proveedores_data ?? [];
                    $celdaAlc = $provs[$idProvAlcosto] ?? $provs[(string) $idProvAlcosto] ?? ['valor' => '', 'tipo' => 'VACIO'];
                    $tipoAlc  = $celdaAlc['tipo'] ?? 'VACIO';
                    $valAlc   = trim((string) ($celdaAlc['valor'] ?? ''));

                    if ($valAlc === '' || $tipoAlc === 'VACIO') continue;

                    $provs[$idProvAlcosto] = ['valor' => '', 'tipo' => 'VACIO'];
                    $seg->proveedores_data = $provs;

                    $tieneOtroStock = is_numeric($seg->stock_unik) && (int) $seg->stock_unik > 0;
                    if (!$tieneOtroStock) {
                        foreach ($provs as $idP => $celdaP) {
                            if ((int) $idP === $idProvAlcosto) continue;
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
                            'codigo_anterior' => $valAlc,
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
            'omitidos_refurbished' => $omitidosRefurb,
            'omitidos_arequipa'    => $omitidosArequipa,
            'omitidos_no_laptop'   => $omitidosNoLaptop,
            'vinculados'           => $vinculados,
            'fecha'                => $hoy,
            'responsable'          => $responsableImport,
            'detalle_creados'      => $detalleCreados,
            'detalle_actualizados' => $detalleActualizados,
            'detalle_agotados'     => $detalleAgotados,
            'detalle_vinculadas'   => $detalleVinculadas,
            'titulo'               => 'Lista Alcosto Importada',
        ];
    }

    public function parsePrecio(string $raw): ?float
    {
        if (preg_match('/([\d,]+(?:\.\d{1,2})?)/', $raw, $m)) {
            $num = (float) str_replace(',', '', $m[1]);
            return $num > 0 ? $num : null;
        }
        return null;
    }

    public function parseDescripcion(string $desc, string $gamaSeccion = '', string $partNumber = ''): array
    {
        $descUpper = strtoupper($desc);

        $marca = 'OTRA';
        foreach (['APPLE', 'LENOVO', 'ACER', 'DELL', 'GIGABYTE', 'MSI', 'GATEWAY', 'HP', 'ASUS'] as $mKnown) {
            if (preg_match('/^' . $mKnown . '\b/i', $descUpper) || preg_match('/\b' . $mKnown . '\b/i', $descUpper)) {
                $marca = $mKnown;
                break;
            }
        }

        $procesador = null;
        $cpuPatterns = [
            '/\b(APPLE\s+(?:M[1-5](?:\s+(?:PRO|MAX))?|A18\s+PRO))\b/i',
            '/\b((?:INTEL\s+)?CORE[™®]?\s+ULTRA\s+I?[3579][\s-]+\d{3}[A-Z]*)\b/iu',
            '/\b((?:INTEL\s+)?CORE[™®]?\s+[3579]\s+ULTRA\s+\d{3}[A-Z]*)\b/iu',
            '/\b((?:INTEL\s+)?CORE[™®]?\s+I[3579][\s-]+[A-Z]?\d{3,5}[A-Z]*)\b/iu',
            '/\b((?:INTEL\s+)?CORE[™®]?\s+[3579][\s-]+[A-Z]?\d{3,4}[A-Z]*)\b/iu',
            '/\b((?:AMD\s+)?RYZEN[™®]?\s+(?:AI\s+)?[3579]\s+\d{2,4}[A-Z]*)\b/iu',
            '/\b((?:AMD\s+)?ATHLON\s+\d{4}[A-Z]*)\b/iu',
            '/\b((?:INTEL\s+)?(?:CELERON|PENTIUM)[™®]?(?:\s+DUAL-CORE)?\s+N\d{3,4})\b/iu',
            '/\b(INTEL(?:\s+PROCESSOR)?\s+N\d{3})\b/iu',
        ];
        $cpuMatchPos = null;
        foreach ($cpuPatterns as $pat) {
            if (preg_match($pat, $desc, $mCpu, PREG_OFFSET_CAPTURE)) {
                $procesador  = trim(preg_replace('/[™®]+/u', '', $mCpu[1][0]) ?? $mCpu[1][0]);
                $cpuMatchPos = (int) $mCpu[0][1];
                break;
            }
        }
        if ($procesador === null && $gamaSeccion !== '') {
            $procesador = trim($gamaSeccion);
        }

        $gama       = $this->catalogo->detectarGama($procesador, $gamaSeccion);
        $plataforma = $this->catalogo->detectarPlataformaCpu($procesador, $gama);

        $modeloRaw = $cpuMatchPos !== null && $cpuMatchPos > 3
            ? trim(substr($desc, 0, $cpuMatchPos))
            : trim(mb_substr($desc, 0, 55));
        $modeloClean = trim(preg_replace('/^' . preg_quote($marca, '/') . '\b\s*/i', '', $modeloRaw) ?? $modeloRaw, " ,-");
        $modeloClean = trim(preg_replace('/\bGAMING\b\s*$/i', '', $modeloClean) ?? $modeloClean, " ,-");
        if ($modeloClean === '') {
            $modeloClean = $partNumber !== '' ? $partNumber : mb_substr($desc, 0, 40);
        }

        $serie = null;
        if (preg_match('/\b(IDEAPAD(?:\s+SLIM)?|YOGA|LOQ|LEGION|THINKPAD|NITRO|ASPIRE|PREDATOR|ALIENWARE|KATANA|CYBORG|CROSSHAIR|OMNIBOOK|VICTUS|OMEN|VIVOBOOK|ZENBOOK|TUF|ROG\s+STRIX|MACBOOK\s+(?:AIR|PRO|NEO))\b/i', $descUpper, $mSer)) {
            $serie = strtoupper(trim($mSer[1]));
        }

        $disco = null;
        if (preg_match('/\b(\d+)\s*TB\s*(?:SSD|NVME|PCIE)?\b/i', $descUpper, $mTb)) {
            $disco = $mTb[1] . 'TB';
        } elseif (preg_match('/\b(64|128|256|512)\s*GB\s*(?:SSD|SSDD|UFS|EMMC|NVME|STORAGE)?\b/i', $descUpper, $mGb)) {
            $disco = $mGb[1] . ' GB';
        }

        $ram = null;
        if (preg_match('/\b(4|8|12|16|24|32|64)\s*GB\s*(?:RAM|DDR[45]|DRR5|LPDDR[45]X?)\b/i', $descUpper, $mRam)) {
            $ram = $mRam[1] . ' GB';
        } elseif (preg_match('/(?:SSD|SSDD|UFS|EMMC|TB)\s+(4|8|12|16|24|32|64)\s*GB\b/i', $descUpper, $mRam2)) {
            $ram = $mRam2[1] . ' GB';
        }

        $tamano = null;
        if (preg_match('/\b(13(?:\.\d)?|14(?:\.\d)?|15\.[36]|16(?:\.0)?|17\.3|18(?:\.0)?)\s*(?:["”¨\']|\s*(?:FHD|HD|WUXGA|WQXGA|QHD\+?|QWXGA|OLED|\(\d{3,4}\s*X\s*\d{3,4}\)))/iu', $desc, $mTam)) {
            $tamNum = rtrim(rtrim($mTam[1], '0'), '.');
            $tamano = $tamNum . '"';
        }

        $frecuencia = null;
        if (preg_match('/\b(60|90|120|144|165|180|240|300|360)\s*HZ\b/i', $descUpper, $mHz)) {
            $frecuencia = $mHz[1] . ' Hz';
        }

        $video = null;
        if (preg_match('/\b(RTX\s*\d{4}(?:\s*(?:TI|SUPER))?)\s*(?:(\d{1,2})\s*GB|(\d{4})\s*[MN]B)?\b/i', $descUpper, $mGpu)) {
            $gpuModel = preg_replace('/\s+/', ' ', strtoupper(trim($mGpu[1])));
            $vram = '';
            if (!empty($mGpu[2])) {
                $vram = $mGpu[2] . 'GB ';
            } elseif (!empty($mGpu[3])) {
                $gb = (int) round(((int) $mGpu[3]) / 1024);
                if ($gb > 0) $vram = $gb . 'GB ';
            }
            $video = trim($vram . $gpuModel);
        } elseif (preg_match('/\b(GTX\s*\d{4})\b/i', $descUpper, $mGtx)) {
            $video = strtoupper(trim($mGtx[1]));
        }

        return [
            'marca_nombre'   => $marca,
            'modelo'         => mb_substr($modeloClean, 0, 180),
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
