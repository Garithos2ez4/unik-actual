<?php

namespace App\Services\LaptopSeguimiento;

use App\Models\Catalogo\MarcaProducto;
use App\Models\Inventario\LaptopSeguimiento;
use Illuminate\Support\Facades\DB;

/**
 * Importador de catálogo PDF de DM Cómputo E.I.R.L. (idProveedor = 59).
 * El texto se extrae en orden de flujo de tarjetas en el navegador con PDF.js
 * para ignorar los ~23 MB de imágenes del catálogo.
 */
class DmPdfImporter
{
    public const ID_PROVEEDOR = 59;

    public function __construct(
        protected LaptopSeguimientoCatalogoService $catalogo
    ) {}

    public function importarDesdeTexto(array $paginasTexto, array $options = []): array
    {
        $soloIngles              = (bool) ($options['solo_ingles'] ?? true);
        $ignorarProvincia        = (bool) ($options['ignorar_provincia'] ?? true);
        $marcarAgotadosFaltantes = (bool) ($options['marcar_agotados_faltantes'] ?? true);
        $idUserImport            = !empty($options['idUser']) ? (int) $options['idUser'] : null;
        $responsableImport       = !empty($options['responsable_texto']) ? trim((string) $options['responsable_texto']) : null;

        $idProvDm  = self::ID_PROVEEDOR;
        $marcasCfg = config('laptop_seguimiento.marcas', []);
        $marcasDb  = MarcaProducto::pluck('idMarca', 'nombreMarca')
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

        $tarjetas = $this->extraerTarjetas($paginasTexto);

        $actualizados        = 0;
        $creados             = 0;
        $agotados            = 0;
        $omitidosNoLaptop    = 0;
        $omitidosProvincia   = 0;
        $vinculados          = 0;
        $detalleCreados      = [];
        $detalleActualizados = [];
        $detalleAgotados     = [];
        $detalleVinculadas   = [];
        $idsProcesados       = [];
        $maxOrden            = (int) (LaptopSeguimiento::max('orden') ?? 0);

        DB::beginTransaction();
        try {
            foreach ($tarjetas as $cardText) {
                $up = strtoupper($cardText);

                // Omitir no-laptops (iPads, iPhones, monitores, tablets, packs, cámaras, GPUs, AIO)
                if (preg_match('/\b(IPAD|IPHONE|MONITOR\s+GAMING|L[AÁ]PIZ\s+PARA|ALL\s+IN\s+ONE|GALAXY\s+TAB|IDEA\s+TAB|TAB\s+P12|LENOVO\s+TAB|TABLET|PACK\s+STITCH|PACK\s+PRINCESAS|INSTAX|TARJETA\s+DE\s+VIDEO|ANDROID|CHIP\s+MEDIATEK|CHIP\s+QUALCOMM|CHIP\s+APPLE\s+A1[36]|A20\s+PRO)\b/iu', $up)) {
                    $omitidosNoLaptop++;
                    continue;
                }

                // Omitir agotados explícitos dentro del PDF
                if (preg_match('/\bAGOTADO\b/i', $up)) {
                    continue;
                }

                // Omitir provincia si está activado
                if ($ignorarProvincia && preg_match('/\bEN\s+(AREQUIPA|CUSCO)\b/i', $up)) {
                    $omitidosProvincia++;
                    continue;
                }

                $esEspanol = (bool) preg_match('/TECLADO\s+(?:RGB\s+)?ESPA[ÑN]OL|\(8[23][A-Z0-9]{6}(?:LM|LD)\)|\b\d{2}-[A-Z]{2}\d{4}LA\b/iu', $up);
                $esIngles  = (bool) preg_match('/TECLADO\s+INGL[EÉ]S|\(8[23][A-Z0-9]{6}US\)|\b[A-Z0-9\-]+US\b|\b\d{2}-[A-Z]{2}\d{4}(?:DX|WM|NR|CL)\b|LL\/A|PUS\b/iu', $up);

                if ($soloIngles && $esEspanol && !$esIngles) {
                    $omitidosNoLaptop++;
                    continue;
                }

                $parsed = $this->parseTarjeta($cardText);
                if (empty($parsed['modelo']) || $parsed['marca_nombre'] === 'OTRA') {
                    $omitidosNoLaptop++;
                    continue;
                }

                $enTransito = (bool) preg_match('/\bEN\s+TR[AÁ]NSITO\b/iu', $up);
                $partNumber = $parsed['part_number'];
                $pnNorm     = $this->catalogo->normalizarCodigo($partNumber);
                $modNorm    = $this->catalogo->normalizarCodigo($parsed['modelo']);
                $precioTxt  = $parsed['precio_txt'];

                $obsPartes = ['DM'];
                if ($precioTxt !== '') $obsPartes[] = $precioTxt;
                if ($enTransito) $obsPartes[] = 'EN TRÁNSITO';
                $obsDm = '[' . implode(' | ', $obsPartes) . ']';

                $seg = null;
                if ($pnNorm !== '' && isset($porPn[$pnNorm])) {
                    $seg = $porPn[$pnNorm];
                } elseif (strlen($modNorm) >= 6 && isset($porModelo[$modNorm])) {
                    $seg = $porModelo[$modNorm];
                }

                $celdaDm = $enTransito
                    ? array_filter(['valor' => 'PROV', 'tipo' => 'PROV', 'precio' => $precioTxt ?: null], fn ($v) => $v !== null)
                    : array_filter(['valor' => 'x', 'tipo' => 'STOCK', 'precio' => $precioTxt ?: null], fn ($v) => $v !== null);

                if ($seg) {
                    $provs = $seg->proveedores_data ?? [];
                    $estadoAnterior = (string) ($seg->estado_fila ?? '');

                    $provs[$idProvDm] = $celdaDm;

                    $seg->proveedores_data = $provs;
                    $seg->fecha_revision   = $hoy;
                    $seg->estado_fila      = $enTransito ? 'EN_TRANSITO' : 'CON_STOCK';
                    $seg->oculto           = false;
                    if ($idUserImport !== null) $seg->idUser = $idUserImport;
                    if ($responsableImport !== null) $seg->responsable_texto = $responsableImport;

                    $cambios = [];
                    if ($estadoAnterior !== $seg->estado_fila) {
                        $cambios[] = "Estado: {$estadoAnterior} → {$seg->estado_fila}";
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
                    $obsLimpia = trim(preg_replace('/\[DM[^\]]+\]/i', '', $obsActual) ?? $obsActual);
                    $seg->observacion = trim($obsLimpia . ' ' . $obsDm);

                    if (empty($seg->idProducto)) {
                        $idProd = $this->catalogo->buscarProductoVinculado($seg->part_number, $seg->modelo, $indiceProductos);
                        if ($idProd) {
                            $seg->idProducto = $idProd;
                            $vinculados++;
                            $cambios[] = 'Vinculado';
                            $detalleVinculadas[] = [
                                'codigo'     => 'DM',
                                'marca'      => $seg->marca_nombre,
                                'modelo'     => $seg->modelo,
                                'pn'         => $seg->part_number ?: $partNumber,
                                'idProducto' => $idProd,
                                'precio'     => $parsed['precio_usd'],
                            ];
                        }
                    }

                    $seg->save();
                    if ($seg->idProducto && $esIngles && !$esEspanol) {
                        $this->catalogo->marcarTecladoInglesProducto((int) $seg->idProducto, true);
                    }
                    $this->catalogo->sincronizarConInventarioProveedor($seg);

                    $detalleActualizados[] = [
                        'codigo'  => $enTransito ? 'DM (TRÁNSITO)' : 'DM',
                        'marca'   => $seg->marca_nombre,
                        'modelo'  => $seg->modelo,
                        'pn'      => $seg->part_number ?: $partNumber,
                        'precio'  => $parsed['precio_usd'],
                        'cambios' => trim(($precioTxt && !$parsed['precio_usd'] ? "{$precioTxt} · " : '') . (!empty($cambios) ? implode(' · ', $cambios) : 'Fecha/Stock confirmado')),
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
                            'codigo'     => 'DM',
                            'marca'      => $marcaNombre,
                            'modelo'     => $parsed['modelo'],
                            'pn'         => $partNumber,
                            'idProducto' => $idProd,
                            'precio'     => $parsed['precio_usd'],
                        ];
                    }

                    $provsData = [];
                    foreach (array_keys(config('laptop_seguimiento.proveedores', [])) as $idP) {
                        $provsData[(int) $idP] = ((int) $idP === $idProvDm)
                            ? $celdaDm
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
                        'estado_fila'       => $enTransito ? 'EN_TRANSITO' : 'CON_STOCK',
                        'proveedores_data'  => $provsData,
                        'cuentas_ml_data'   => $cuentasData,
                        'observacion'       => $obsDm,
                        'oculto'            => false,
                        'orden'             => ++$maxOrden,
                    ]);

                    if ($idProd && $esIngles && !$esEspanol) {
                        $this->catalogo->marcarTecladoInglesProducto((int) $idProd, true);
                    }
                    $this->catalogo->sincronizarConInventarioProveedor($nuevo);

                    $detalleCreados[] = [
                        'codigo' => $enTransito ? 'DM (TRÁNSITO)' : 'DM',
                        'marca'  => $marcaNombre,
                        'modelo' => $parsed['modelo'],
                        'pn'     => $partNumber,
                        'cpu'    => $parsed['procesador'] ?? '',
                        'specs'  => trim(implode(' / ', array_filter([$parsed['ram'], $parsed['disco'], $parsed['video']]))),
                        'precio' => $parsed['precio_usd'],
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
                    $celdaDm = $provs[$idProvDm] ?? $provs[(string) $idProvDm] ?? ['valor' => '', 'tipo' => 'VACIO'];
                    $tipoDm  = $celdaDm['tipo'] ?? 'VACIO';
                    $valDm   = trim((string) ($celdaDm['valor'] ?? ''));

                    if ($valDm === '' || $tipoDm === 'VACIO') continue;

                    $provs[$idProvDm] = ['valor' => '', 'tipo' => 'VACIO'];
                    $seg->proveedores_data = $provs;

                    $tieneOtroStock = is_numeric($seg->stock_unik) && (int) $seg->stock_unik > 0;
                    if (!$tieneOtroStock) {
                        foreach ($provs as $idP => $celdaP) {
                            if ((int) $idP === $idProvDm) continue;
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
                            'codigo_anterior' => $valDm,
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
            'omitidos_arequipa'    => $omitidosProvincia,
            'omitidos_no_laptop'   => $omitidosNoLaptop,
            'vinculados'           => $vinculados,
            'fecha'                => $hoy,
            'responsable'          => $responsableImport,
            'detalle_creados'      => $detalleCreados,
            'detalle_actualizados' => $detalleActualizados,
            'detalle_agotados'     => $detalleAgotados,
            'detalle_vinculadas'   => $detalleVinculadas,
            'titulo'               => 'Lista DM Cómputo (PDF) Importada',
        ];
    }

    /**
     * Divide el texto en orden de flujo del PDF de DM Cómputo en tarjetas individuales
     * ancladas en la frase "NUEVO CAJA SELLADA" (que aparece exactamente 1 vez por producto).
     */
    protected function extraerTarjetas(array $paginasTexto): array
    {
        $tarjetas = [];

        foreach ($paginasTexto as $textoPagina) {
            $textoPagina = str_replace(["\r\n", "\r"], "\n", (string) $textoPagina);
            $lineas = array_values(array_filter(array_map('trim', explode("\n", $textoPagina)), fn ($l) => $l !== ''));
            $count  = count($lineas);

            $anchors = [];
            for ($i = 0; $i < $count; $i++) {
                if (preg_match('/NUEVO\s+CAJA\s+SELLADA/i', $lineas[$i])) {
                    $anchors[] = $i;
                }
            }

            if (empty($anchors)) {
                continue;
            }

            foreach ($anchors as $idx => $pos) {
                $prevAnchor = $idx > 0 ? $anchors[$idx - 1] : -1;
                $nextAnchor = $idx < count($anchors) - 1 ? $anchors[$idx + 1] : $count;

                // Cada tarjeta tiene ~5 líneas antes de "NUEVO CAJA SELLADA" y ~10 líneas después
                $start = max($prevAnchor + 1, $pos - 6);
                // Retroceder solo hasta la mitad del espacio si el bloque anterior está muy cerca
                if ($prevAnchor >= 0 && ($pos - $prevAnchor) <= 12) {
                    $start = $prevAnchor + (int) floor(($pos - $prevAnchor) / 2);
                }

                $end = min($nextAnchor - 1, $pos + 11);
                if ($nextAnchor < $count && ($nextAnchor - $pos) <= 16) {
                    $end = $pos + (int) floor(($nextAnchor - $pos) / 2);
                }

                $slice = array_slice($lineas, $start, max(1, $end - $start + 1));
                $tarjetas[] = implode("\n", $slice);
            }
        }

        return $tarjetas;
    }

    public function parseTarjeta(string $cardText): array
    {
        $lineas = array_values(array_filter(array_map('trim', explode("\n", $cardText)), fn ($l) => $l !== ''));
        $texto  = implode(' ', $lineas);
        $up     = strtoupper($texto);

        // 1. Marca
        $marca = 'OTRA';
        foreach (['LENOVO', 'ASUS', 'ACER', 'DELL', 'HP', 'MSI', 'GIGABYTE', 'APPLE'] as $mKnown) {
            if (preg_match('/\b' . $mKnown . '\b/i', $up)) {
                $marca = $mKnown;
                break;
            }
        }

        // 2. Línea principal de modelo (la que empieza por la marca + nombre largo)
        $modelo = '';
        foreach ($lineas as $ln) {
            $lnUp = strtoupper($ln);
            if ($marca !== 'OTRA' && str_starts_with($lnUp, $marca . ' ') && strlen($ln) >= strlen($marca) + 5) {
                $modelo = trim(preg_replace('/^' . preg_quote($marca, '/') . '\b\s*/i', '', $ln) ?? $ln);
                break;
            }
        }
        $modelo = mb_substr($modelo, 0, 180);

        // 3. Part Number
        $partNumber = '';
        $pnPatterns = [
            '/\b(8[23][A-Z0-9]{6}(?:US|LM|LD))\b/i',
            '/\b(M[A-Z0-9]{4,}LL\/A|M[A-Z0-9]{4,}E\/A)\b/i',
            '/\b(ANV\d{2}-\d{2}-[A-Z0-9]{4}|PHN\d{2}-\d{2}-[A-Z0-9]{4})\b/i',
            '/\b((?:14|15|16|17)-[A-Z]{2}\d{4}[A-Z]{2})\b/i',
            '/\b((?:A12|B12|B13|B14|B7|B8|A1|A2|12|13|14)[A-Z0-9]{2,6}-\d{3,4}(?:US|CA))\b/i',
            '/\b((?:G614|G615|G814|G713|G513|GA403|GU605|GU603|FA506|FA507|FA607|FA608|FA617|FA707|FX507|FX607|FX608|FX610|V3607|X1404|X1504|X1605|E1504|M1502|K3605|K6602|Q530|Q533|Q540|Q543|GV302)[A-Z0-9]*-[A-Z0-9\.]+)\b/i',
            '/\b((?:AWM16|AW16R2|G7630|G5530|I7445|I7440)-[A-Z0-9\-]+)\b/i',
            '/\b(90N[A-Z0-9]+-[A-Z0-9]+)\b/i',
            '/\b([A-Z0-9]{5,}#AB[AM])\b/i',
        ];
        foreach ($pnPatterns as $pat) {
            if (preg_match($pat, $texto, $mPn)) {
                $partNumber = strtoupper(trim($mPn[1]));
                break;
            }
        }

        // 4. Serie
        $serie = null;
        if (preg_match('/\b(ROG\s*STRIX|ROG\s*ZEPHYRUS|ROG\s*FLOW|TUF\s*GAMING|TUF|VIVOBOOK|SLIM\s*7|IDEAPAD\s*FLEX|IDEAPAD\s*SLIM|IDEAPAD|YOGA|LOQ|LEGION|VICTUS|OMEN|OMNIBOOK|ENVY|NITRO|PREDATOR|CYBORG|KATANA|THIN|SWORD|RAIDER|VECTOR|CROSSHAIR|PULSE|ALIENWARE|INSPIRON|MACBOOK\s*(?:AIR|PRO|NEO))\b/i', $up, $mSer)) {
            $serie = strtoupper(trim(preg_replace('/\s+/', ' ', $mSer[1]) ?? $mSer[1]));
        }

        // 5. Procesador
        $procesador = null;
        $cpuPatterns = [
            '/\b(CHIP\s+APPLE\s+(?:M[1-5]|A18\s+PRO)|APPLE\s+(?:M[1-5]|A18\s+PRO))\b/i',
            '/\b(CORE\s+ULTRA\s+[579]\s+\d{3}[A-Z]*)\b/i',
            '/\b(CORE\s+I[3579]\s+[A-Z]?\d{3,5}[A-Z]*)\b/i',
            '/\b(CORE\s+[3579]\s+\d{3}[A-Z]*)\b/i',
            '/\b(RYZEN\s+(?:AI\s+)?[3579]\s+\d{2,4}[A-Z\-]*)\b/i',
            '/\b(ATHLON\s+(?:SILVER\s+)?\d{4}[A-Z]*)\b/i',
        ];
        foreach ($cpuPatterns as $pat) {
            if (preg_match($pat, $texto, $mCpu)) {
                $procesador = trim(preg_replace('/^CHIP\s+/i', '', $mCpu[1]) ?? $mCpu[1]);
                break;
            }
        }

        $gama       = $this->catalogo->detectarGama($procesador);
        $plataforma = $this->catalogo->detectarPlataformaCpu($procesador, $gama);

        // 6. RAM
        $ram = null;
        if (preg_match('/MEMORIA\s*:\s*(4|8|12|16|24|32|64)\s*GB/i', $up, $mRam)) {
            $ram = $mRam[1] . ' GB';
        }

        // 7. Disco
        $disco = null;
        if (preg_match('/DISCO\s*:\s*(\d+)\s*TB\b/i', $up, $mTb)) {
            $disco = $mTb[1] . 'TB';
        } elseif (preg_match('/DISCO\s*:\s*(128|256|512)\s*(?:GB|B)\b/i', $up, $mGb)) {
            $disco = $mGb[1] . ' GB';
        }

        // 8. Tamaño
        $tamano = null;
        if (preg_match('/PANTALLA\s*:\s*(13(?:\.\d)?|14(?:\.\d)?|15(?:\.\d)?|16(?:\.\d)?|17\.3|18(?:\.0)?)\s*"/i', $up, $mTam)) {
            $tamano = rtrim(rtrim($mTam[1], '0'), '.') . '"';
        }

        // 9. Frecuencia (Hz)
        $frecuencia = null;
        if (preg_match('/\b(60|90|120|144|165|180|240|300|360)\s*HZ\b/i', $up, $mHz)) {
            $frecuencia = $mHz[1] . ' Hz';
        }

        // 10. Video
        $video = null;
        if (preg_match('/(?:(\d{1,2})\s*GB\s+)?(?:NVIDIA\s+)?(?:GEFORCE\s+)?(RTX\s*\d{4}(?:\s*(?:TI|SUPER))?)/i', $up, $mGpu)) {
            $vram = !empty($mGpu[1]) ? $mGpu[1] . 'GB ' : '';
            $video = trim($vram . preg_replace('/\s+/', ' ', strtoupper(trim($mGpu[2]))));
        } elseif (preg_match('/(RX\s*\d{4}[SM]?)\b/i', $up, $mRx)) {
            $video = 'Radeon ' . strtoupper(trim($mRx[1]));
        }

        // 11. Precio (USD o Soles)
        $precioUsd = null;
        $precioTxt = '';
        if (preg_match('/\$\s*([\d,]+(?:\.\d{1,2})?)/', $texto, $mUsd)) {
            $val = (float) str_replace(',', '', $mUsd[1]);
            if ($val >= 200) {
                $precioUsd = $val;
                $precioTxt = '$' . number_format($val, 0, '.', ',');
            }
        } elseif (preg_match('/S\/\.?\s*([\d,]+(?:\.\d{1,2})?)/i', $texto, $mPen)) {
            $precioTxt = 'S/ ' . $mPen[1];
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
            'precio_usd'     => $precioUsd,
            'precio_txt'     => $precioTxt,
        ];
    }
}
