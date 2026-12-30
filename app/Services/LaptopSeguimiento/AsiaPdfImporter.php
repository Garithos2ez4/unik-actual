<?php

namespace App\Services\LaptopSeguimiento;

use App\Models\Catalogo\MarcaProducto;
use App\Models\Inventario\LaptopSeguimiento;
use Illuminate\Support\Facades\DB;

/**
 * Importador de catálogo PDF de ASIA - Best Laptop S.A.C. (idProveedor = 22).
 */
class AsiaPdfImporter
{
    public const ID_PROVEEDOR = 22;

    public function __construct(
        protected LaptopSeguimientoCatalogoService $catalogo
    ) {}

    public function importarDesdeTexto(array $paginasTexto, array $options = []): array
    {
        $marcarDeshabilitadasFaltantes = (bool) ($options['marcar_agotados_faltantes'] ?? true);
        $idUserImport                  = !empty($options['idUser']) ? (int) $options['idUser'] : null;
        $responsableImport             = !empty($options['responsable_texto']) ? trim((string) $options['responsable_texto']) : null;

        $idProvAsia = self::ID_PROVEEDOR;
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

        $bloques = $this->segmentarBloques($paginasTexto);

        $actualizados        = 0;
        $creados             = 0;
        $agotados            = 0;
        $omitidosNoLaptop    = 0;
        $vinculados          = 0;
        $detalleCreados      = [];
        $detalleActualizados = [];
        $detalleAgotados     = [];
        $detalleVinculadas   = [];
        $idsProcesados       = [];
        $maxOrden            = (int) (LaptopSeguimiento::max('orden') ?? 0);

        DB::beginTransaction();
        try {
            foreach ($bloques as $blk) {
                $textoBlk = implode(' ', $blk['lineas']);
                $textoUp  = strtoupper($textoBlk);

                if (
                    preg_match('/\b(CARGADOR|PUNTA\s+AZUL|IPHONE|IOS\s+\d+|SUPER\s+RETINA|CAMARA:\s*\d+MP|SEAGATE|EXPANSION|VELOCIDAD\s+DE\s+LECTURA|TABLET|IPAD)\b/i', $textoUp)
                    || ($blk['precio'] < 200)
                ) {
                    $omitidosNoLaptop++;
                    continue;
                }

                $parsed     = $this->parseBloque($blk['lineas'], $blk['marca_ctx']);
                $precioUsd  = $blk['precio'];
                $partNumber = $parsed['part_number'];
                $pnNorm     = $this->catalogo->normalizarCodigo($partNumber);
                $modNorm    = $this->catalogo->normalizarCodigo($parsed['modelo']);
                $obsAsia    = '[ASIA $' . number_format($precioUsd, 2, '.', '') . ']';

                $seg = null;
                if ($pnNorm !== '' && isset($porPn[$pnNorm])) {
                    $seg = $porPn[$pnNorm];
                } elseif (strlen($modNorm) >= 6 && $modNorm !== 'LAPTOPASIA' && isset($porModelo[$modNorm])) {
                    $seg = $porModelo[$modNorm];
                }

                $precioFmt = '$' . number_format($precioUsd, $precioUsd == floor($precioUsd) ? 0 : 2, '.', ',');

                if ($seg) {
                    $provs = $seg->proveedores_data ?? [];
                    $valAnterior = trim((string) (($provs[$idProvAsia]['valor'] ?? '') ?: ($provs[(string) $idProvAsia]['valor'] ?? '')));
                    $estadoAnterior = (string) ($seg->estado_fila ?? '');

                    if ($valAnterior !== '' && preg_match('/^W\d{3,}$/i', $valAnterior)) {
                        $provs[$idProvAsia] = ['valor' => strtoupper($valAnterior), 'tipo' => 'CODIGO', 'precio' => $precioFmt];
                    } else {
                        $provs[$idProvAsia] = ['valor' => 'x', 'tipo' => 'STOCK', 'precio' => $precioFmt];
                    }

                    $seg->proveedores_data = $provs;
                    $seg->fecha_revision   = $hoy;
                    $seg->estado_fila      = 'CON_STOCK';
                    $seg->oculto           = false;
                    if ($idUserImport !== null) $seg->idUser = $idUserImport;
                    if ($responsableImport !== null) $seg->responsable_texto = $responsableImport;

                    $cambios = [];
                    if ($estadoAnterior !== 'CON_STOCK') {
                        $cambios[] = "Estado: {$estadoAnterior} → CON_STOCK";
                    }
                    if ($valAnterior === '' || strtoupper($valAnterior) === 'PROV') {
                        $cambios[] = 'ASIA: Con Stock';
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
                    $obsLimpia = trim(preg_replace('/\[ASIA\s+\$[^\]]+\]/i', '', $obsActual) ?? $obsActual);
                    $seg->observacion = trim($obsLimpia . ' ' . $obsAsia);

                    if (empty($seg->idProducto)) {
                        $idProd = $this->catalogo->buscarProductoVinculado($seg->part_number, $seg->modelo, $indiceProductos);
                        if ($idProd) {
                            $seg->idProducto = $idProd;
                            $vinculados++;
                            $cambios[] = 'Vinculado';
                            $detalleVinculadas[] = [
                                'codigo'     => 'ASIA',
                                'marca'      => $seg->marca_nombre,
                                'modelo'     => $seg->modelo,
                                'pn'         => $seg->part_number ?: $partNumber,
                                'idProducto' => $idProd,
                                'precio'     => $precioUsd,
                            ];
                        }
                    }

                    $seg->save();

                    if ($seg->idProducto) {
                        $this->catalogo->marcarTecladoInglesProducto((int) $seg->idProducto, true);
                    }
                    $this->catalogo->sincronizarConInventarioProveedor($seg);

                    $detalleActualizados[] = [
                        'codigo'  => 'ASIA',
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
                            'codigo'     => 'ASIA',
                            'marca'      => $marcaNombre,
                            'modelo'     => $parsed['modelo'],
                            'pn'         => $partNumber,
                            'idProducto' => $idProd,
                            'precio'     => $precioUsd,
                        ];
                    }

                    $provsData = [];
                    foreach (array_keys(config('laptop_seguimiento.proveedores', [])) as $idP) {
                        $provsData[(int) $idP] = ((int) $idP === $idProvAsia)
                            ? ['valor' => 'x', 'tipo' => 'STOCK', 'precio' => $precioFmt]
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
                        'observacion'       => $obsAsia,
                        'oculto'            => false,
                        'orden'             => ++$maxOrden,
                    ]);

                    if ($idProd) {
                        $this->catalogo->marcarTecladoInglesProducto((int) $idProd, true);
                    }
                    $this->catalogo->sincronizarConInventarioProveedor($nuevo);

                    $detalleCreados[] = [
                        'codigo' => 'ASIA',
                        'marca'  => $marcaNombre,
                        'modelo' => $parsed['modelo'],
                        'pn'     => $partNumber,
                        'cpu'    => $parsed['procesador'] ?? '',
                        'specs'  => trim(implode(' / ', array_filter([$parsed['ram'], $parsed['disco'], $parsed['video']]))),
                        'precio' => $precioUsd,
                    ];

                    if ($pnNorm !== '') $porPn[$pnNorm] = $nuevo;
                    $idsProcesados[$nuevo->idLaptopSeguimiento] = true;
                    $creados++;
                }
            }

            if ($marcarDeshabilitadasFaltantes) {
                foreach ($existentes as $seg) {
                    if (isset($idsProcesados[$seg->idLaptopSeguimiento])) continue;

                    $provs = $seg->proveedores_data ?? [];
                    $celdaAsia = $provs[$idProvAsia] ?? $provs[(string) $idProvAsia] ?? ['valor' => '', 'tipo' => 'VACIO'];
                    $tipoAsia  = $celdaAsia['tipo'] ?? 'VACIO';
                    $valAsia   = trim((string) ($celdaAsia['valor'] ?? ''));

                    if ($valAsia === '' || $tipoAsia === 'VACIO') continue;

                    $provs[$idProvAsia] = ['valor' => '', 'tipo' => 'VACIO'];
                    $seg->proveedores_data = $provs;

                    $tieneOtroStock = is_numeric($seg->stock_unik) && (int) $seg->stock_unik > 0;
                    if (!$tieneOtroStock) {
                        foreach ($provs as $idP => $celdaP) {
                            if ((int) $idP === $idProvAsia) continue;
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
                            'codigo_anterior' => $valAsia,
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
            'omitidos_no_laptop'   => $omitidosNoLaptop,
            'vinculados'           => $vinculados,
            'fecha'                => $hoy,
            'responsable'          => $responsableImport,
            'detalle_creados'      => $detalleCreados,
            'detalle_actualizados' => $detalleActualizados,
            'detalle_agotados'     => $detalleAgotados,
            'detalle_vinculadas'   => $detalleVinculadas,
            'titulo'               => 'Lista ASIA (PDF) Importada',
        ];
    }

    protected function segmentarBloques(array $paginasTexto): array
    {
        $bloques = [];
        $marcaContexto = '';

        foreach ($paginasTexto as $textoPagina) {
            $textoPagina = str_replace(["\r\n", "\r"], "\n", (string) $textoPagina);
            $textoPagina = preg_replace('/[^\x09\x0A\x20-\x7E\xA0-\xFF]/u', '-', $textoPagina) ?? $textoPagina;
            $lineas = array_values(array_filter(array_map('trim', explode("\n", $textoPagina)), fn ($l) => $l !== ''));

            $buffer = [];
            $countL = count($lineas);
            for ($i = 0; $i < $countL; $i++) {
                $l = $lineas[$i];
                $lUp = strtoupper($l);

                if (str_starts_with($lUp, 'WHATSAPP') || $lUp === 'IPHONE CELLS') {
                    continue;
                }
                if (in_array($lUp, ['MSI', 'HP', 'LENOVO', 'ALIENWARE', 'ACER', 'APPLE', 'ASUS', 'GIGABYTE', 'DELL'], true)) {
                    $marcaContexto = $lUp === 'ALIENWARE' ? 'DELL' : $lUp;
                    continue;
                }

                $nextClean = isset($lineas[$i + 1]) ? preg_replace('/\s+/', '', $lineas[$i + 1]) : '';
                $curNoSpace = preg_replace('/\s+/', '', $l);

                // Si el buffer actual es un accesorio sin "F" (ej. CARGADOR que termina en precio solo "45"), cerrar y descartar para no arrastrar la siguiente laptop
                if (preg_match('/^\$?(\d{2,3})$/', $curNoSpace) && !empty($buffer) && preg_match('/\b(CARGADOR|PUNTA\s+AZUL)\b/i', implode(' ', $buffer))) {
                    $buffer = [];
                    continue;
                }

                if ($lUp === 'F' && $nextClean !== '' && preg_match('/^\$?(\d{2,5}(?:\.\d{1,2})?)$/', $nextClean, $mP)) {
                    if (!empty($buffer)) {
                        $bloques[] = ['lineas' => $buffer, 'precio' => (float) $mP[1], 'marca_ctx' => $marcaContexto];
                        $buffer = [];
                    }
                    $i++;
                    continue;
                }

                if (preg_match('/^F\$?(\d{2,5}(?:\.\d{1,2})?)$/i', $curNoSpace, $mP) || preg_match('/^\$?(\d{2,5}(?:\.\d{1,2})?)F$/i', $curNoSpace, $mP)) {
                    if (!empty($buffer)) {
                        $bloques[] = ['lineas' => $buffer, 'precio' => (float) $mP[1], 'marca_ctx' => $marcaContexto];
                        $buffer = [];
                    }
                    continue;
                }

                if (preg_match('/^\$?(\d{2,5}(?:\.\d{1,2})?)$/', $curNoSpace, $mP) && isset($lineas[$i + 1]) && strtoupper(trim($lineas[$i + 1])) === 'F') {
                    if (!empty($buffer)) {
                        $bloques[] = ['lineas' => $buffer, 'precio' => (float) $mP[1], 'marca_ctx' => $marcaContexto];
                        $buffer = [];
                    }
                    $i++;
                    continue;
                }

                $buffer[] = $l;
            }
        }

        return $bloques;
    }

    public function parseBloque(array $lineas, string $marcaCtx = ''): array
    {
        $texto = trim(preg_replace('/\s+/', ' ', implode(' ', $lineas)) ?? '');
        $textoUp = strtoupper($texto);

        $cabeceraLineas = [];
        foreach ($lineas as $ln) {
            $lnUp = strtoupper($ln);
            if (
                preg_match('/^(INTEL|AMD|ULTRA\s+\d|CORE\s+\d|I[3579]\s+GENERACION|WEBCAM|MEM:|VIDEO|WINDOWS|MAC\s+OS|GPU|\d{4}H\b)/i', $lnUp)
                || str_contains($lnUp, 'TURBO')
                || str_contains($lnUp, 'MEM:')
            ) {
                break;
            }
            $cabeceraLineas[] = $ln;
        }
        $cabecera = trim(preg_replace('/\s+/', ' ', implode(' ', $cabeceraLineas)) ?? '');

        $marca = $marcaCtx !== '' ? $marcaCtx : 'OTRA';
        if (preg_match('/\b(MACBOOK|MH[A-Z0-9]{2,}\dLL\/A)\b/i', $textoUp)) {
            $marca = 'APPLE';
        } elseif (preg_match('/\b(NITRO|ANV\d{2}|PREDATOR|PHN\d{2})\b/i', $textoUp)) {
            $marca = 'ACER';
        } elseif (preg_match('/\b(AURORA|ALIENWARE|LDA\d{5}|LAC\s*\d{5}|AWYA\d{2})\b/i', $textoUp)) {
            $marca = 'DELL';
        } elseif (preg_match('/\b(YOGA|LOQ|LEGION|THINKPAD|IDEAPAD|83[A-Z0-9]{6,}US)\b/i', $textoUp)) {
            $marca = 'LENOVO';
        } elseif (preg_match('/\b(VICTUS|OMEN|HYPEROMEN|HYPER\s*X\s*OMEN|15-(?:FA|GB|GA)|16-AH)\b/i', $textoUp)) {
            $marca = 'HP';
        } elseif (preg_match('/\b(CYBORG|CROSSHAIR|RAIDER|VECTOR|KATANA|B2[A-Z0-9]{2,}|E14W|A2XW)\b/i', $textoUp)) {
            $marca = 'MSI';
        } elseif (preg_match('/\b(AERO\s+X16|CVHI3US|1VH93US)/i', $textoUp)) {
            $marca = 'GIGABYTE';
        } elseif (preg_match('/\b(V3607|G614|FA608|FX608|ROG|TUF|VIVOBOOK|ZENBOOK)/i', $textoUp)) {
            $marca = 'ASUS';
        }

        $partNumber = '';
        $pnPatterns = [
            '/\b(MH[A-Z0-9]{3,}LL\/A)\b/i',
            '/\b(83[A-Z0-9]{6,}US)\b/i',
            '/\b(CVHI[A-Z0-9]+|1VH9[A-Z0-9]+)\b/i',
            '/\b(ANV\d{2}-[A-Z0-9]+-[A-Z0-9]+)\b/i',
            '/\b((?:15|16)-[A-Z]{2}\d{4}[A-Z]{2})\b/i',
            '/\b((?:B2[A-Z]{2,5}|E14W[A-Z]{2}|C2W[A-Z]|A2XW[A-Z]{2})[\s-]+\d{3}\s*US)\b/i',
            '/\b((?:LDA|LAC)\s*\d{5}[\s-]+\d{4}[A-Z]{3}-PUS)\b/i',
            '/\b(AC\d{5})\b/i',
            '/\b((?:V3607[A-Z]{2}|G614[A-Z]{2}|FA608[A-Z]{2}|FX608[A-Z]{2,3})[\s-]+[A-Z0-9\.\/\-]{4,})\b/i',
            '/\b(AWYA\d{2}[\s-]+\d{4}[A-Z]{3})\b/i',
        ];
        // Buscar primero en cabecera, y como respaldo en todo el bloque para nunca perder el P/N
        foreach ([$cabecera, $texto] as $fuentePn) {
            if ($partNumber !== '') break;
            foreach ($pnPatterns as $pat) {
                if (preg_match($pat, $fuentePn, $mPn)) {
                    $partNumber = strtoupper(trim(preg_replace('/\s+/', '-', $mPn[1]) ?? $mPn[1]));
                    break;
                }
            }
        }
        if ($partNumber === '' && $cabecera !== '') {
            $tokens = preg_split('/\s+/', $cabecera) ?: [];
            $partNumber = strtoupper((string) end($tokens));
        }

        $modelo = $cabecera !== '' ? mb_substr($cabecera, 0, 180) : '';
        if ($modelo === '' && $marca === 'APPLE' && preg_match('/\b(A18\s+PRO|M[1-5])\b/i', $textoUp, $mAppMod)) {
            $colorApp = '';
            if (preg_match('/COLOR\s*:\s*([A-Z]+)/i', $textoUp, $mCol)) {
                $colorApp = ' ' . trim($mCol[1]);
            }
            $modelo = 'MACBOOK NEO ' . strtoupper(trim($mAppMod[1])) . $colorApp . ($partNumber ? ' ' . $partNumber : '');
        } elseif ($modelo === '' && $partNumber !== '') {
            $modelo = ($marca !== 'OTRA' ? $marca . ' ' : '') . $partNumber;
        } elseif ($modelo === '') {
            $modelo = 'LAPTOP ASIA';
        }
        $serie = null;
        if (preg_match('/\b(ROG\s*STRIX|TUF|CYBORG|CROSSHAIR|RAIDER|VECTOR|VICTUS|OMEN|YOGA|LOQ|LEGION|AURORA|NITRO|AERO|MACBOOK\s+NEO|MACBOOK\s+AIR|MACBOOK\s+PRO)\b/i', $textoUp, $mSer)) {
            $serie = strtoupper(trim($mSer[1]));
        }

        $procesador = null;
        if (preg_match('/\b(A18\s+PRO|M[1-5](?:\s+(?:PRO|MAX))?)\b/i', $textoUp, $mCpu)) {
            $procesador = 'APPLE ' . strtoupper(trim($mCpu[1]));
        } elseif (preg_match('/\b((?:INTEL\s+)?CORE\s+ULTRA\s+[579]\s+\d{3}[A-Z]*)\b/i', $textoUp, $mCpu)) {
            $procesador = trim($mCpu[1]);
        } elseif (preg_match('/\b(ULTRA\s+[579](?:\s+SERIES\s+\d)?\s+\d{3}[A-Z]*)\b/i', $textoUp, $mCpu)) {
            $procesador = 'CORE ' . trim(preg_replace('/\s+SERIES\s+\d/i', '', $mCpu[1]) ?? $mCpu[1]);
        } elseif (preg_match('/\b(I[3579]\s+GENERACION\s+\d{4,5}[A-Z]*)\b/i', $textoUp, $mCpu)) {
            $procesador = 'Core ' . trim(preg_replace('/\s+GENERACION\s+/i', '-', $mCpu[1]) ?? $mCpu[1]);
        } elseif (preg_match('/\b((?:INTEL\s+)?CORE\s+I?[3579](?:\s+SERIES\s+\d)?\s+\d{3,5}[A-Z]*)\b/i', $textoUp, $mCpu)) {
            $procesador = trim(preg_replace('/\s+SERIES\s+\d/i', '', $mCpu[1]) ?? $mCpu[1]);
        } elseif (preg_match('/\b(AMD\s+RYZEN(?:\s+AI)?\s+[3579](?:\s+HX|\s+\d{4}[A-Z]*)?)\b/i', $textoUp, $mCpu)) {
            $procesador = trim($mCpu[1]);
        } elseif (preg_match('/\b(\d{4}H)\b/i', $textoUp, $mCpu)) {
            $procesador = 'Core i7-' . $mCpu[1];
        }

        $gama       = $this->catalogo->detectarGama($procesador, $marca === 'APPLE' ? 'APPLE SILICON' : null);
        $plataforma = $this->catalogo->detectarPlataformaCpu($procesador, $gama);

        $ram = null;
        if (preg_match('/MEM\s*:\s*(4|8|12|16|24|32|64)\s*(?:GB|5600|4800|5200|6400)/i', $textoUp, $mRam)) {
            $ram = $mRam[1] . ' GB';
        } elseif (preg_match('/MEM\s*:\s*(4|8|12|16|24|32|64)\b/i', $textoUp, $mRam)) {
            $ram = $mRam[1] . ' GB';
        }

        $disco = null;
        if (preg_match('/DISCO\s*:\s*(1|2|4)\s*TB\b/i', $textoUp, $mTb)) {
            $disco = $mTb[1] . 'TB';
        } elseif (preg_match('/DISCO\s*:\s*(128|256|512)\s*(?:GB|TB)?\b/i', $textoUp, $mGb)) {
            $disco = $mGb[1] . ' GB';
        }

        $frecuencia = null;
        if (preg_match('/\b(60|90|120|144|165|180|240|300|360)\s*HZ\b/i', $textoUp, $mHz)) {
            $frecuencia = $mHz[1] . ' Hz';
        }

        $tamano = null;
        if ($marca === 'APPLE' && str_contains($textoUp, '2408X1506')) {
            $tamano = '13"';
        } elseif (preg_match('/\b(?:15-|15\s+IRX|15AHP|15AGP|15ARP|A15|CYBORG\s+15|AWYA15)\b/i', $textoUp)) {
            $tamano = '15.6"';
        } elseif (preg_match('/\b(?:16-|16\s+HX|16ADR|A16|X16|G614|FX608|FA608|V3607|ANV16|AC16|16251|AURORA\s+16)\b/i', $textoUp)) {
            $tamano = '16"';
        }

        $video = null;
        if (preg_match('/VIDEO\s*:?\s*(?:RTX\s*)?(\d{4})\s*(TI|SUPER)?\b/i', $textoUp, $mGpu)) {
            $suffix = !empty($mGpu[2]) ? ' ' . strtoupper($mGpu[2]) : '';
            $video = 'RTX ' . $mGpu[1] . $suffix;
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
