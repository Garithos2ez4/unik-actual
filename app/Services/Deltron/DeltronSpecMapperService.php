<?php

namespace App\Services\Deltron;

use App\Models\Catalogo\Caracteristicas;
use App\Models\Catalogo\Caracteristicas_Producto;
use App\Models\Catalogo\Caracteristicas_Sugerencias;
use App\Models\Catalogo\Producto;
use App\Models\Inventario\InventarioProveedorSku;
use Illuminate\Support\Facades\Log;

/**
 * Servicio Padre / Orquestador de Mapeo de Especificaciones Técnicas de Deltron.
 *
 * Responsabilidades:
 * 1. Obtención de Fichas de Deltron (Caché local o API).
 * 2. Parseo de HTML (tablas complejas de 1 a 4+ columnas) y texto plano.
 * 3. Mapeo universal base (Dimensiones, Peso, Puertos, Color).
 * 4. Delegación del mapeo y normalización específica al módulo de la categoría correspondiente (Cat01 a Cat17).
 * 5. Persistencia y sincronización segura en Caracteristicas_Producto.
 */
class DeltronSpecMapperService
{
    protected DeltronApiService $apiService;
    protected DeltronClassifierService $classifierService;

    public function __construct(DeltronApiService $apiService, ?DeltronClassifierService $classifierService = null)
    {
        $this->apiService = $apiService;
        $this->classifierService = $classifierService ?? new DeltronClassifierService();
    }

    /**
     * Parsea la tabla HTML de especificaciones de Deltron a un array asociativo [CLAVE => VALOR].
     * Maneja tablas de 1 celda (rowspan), 2 celdas estándar, 3 celdas (sección) y 4+ celdas (multinivel).
     */
    public function parseSpecsHtml(?string $html): array
    {
        if (empty($html) || trim($html) === '') {
            return [];
        }

        $htmlClean = preg_replace('/<br\s*\/?>/i', ' ', $html) ?? $html;

        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>' . $htmlClean, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();

        $xpath = new \DOMXPath($dom);
        $tables = $xpath->query('//table[not(.//table)]');
        if ($tables->length === 0) {
            $tables = $xpath->query('//table');
        }

        $specs = [];
        foreach ($tables as $table) {
            $rows = $xpath->query('./tr | ./tbody/tr', $table);
            $currentSection = '';
            foreach ($rows as $row) {
                $cols = $xpath->query('./td | ./th', $row);
                if ($cols->length === 0) continue;

                $firstCell = $cols->item(0);
                $hasFirCol = $firstCell instanceof \DOMElement
                    && ($firstCell->hasAttribute('fircol') || $firstCell->hasAttribute('firCol'));

                $cellTexts = [];
                foreach ($cols as $col) {
                    $t = trim(preg_replace('/\s+/', ' ', $col->textContent));
                    if ($t !== '') {
                        $cellTexts[] = $t;
                    }
                }

                if (empty($cellTexts)) continue;

                if (count($cellTexts) === 1 && str_contains($cellTexts[0], ':')) {
                    $parts = explode(':', $cellTexts[0], 2);
                    $k = strtoupper(trim(rtrim($parts[0], ':')));
                    $v = trim($parts[1]);
                    if ($k !== '' && $v !== '') {
                        $specs[$k] = $v;
                    }
                } elseif (count($cellTexts) === 2) {
                    $k = strtoupper(trim(rtrim($cellTexts[0], ':')));
                    $v = trim($cellTexts[1]);
                    if ($k !== '' && $v !== '') {
                        if ($hasFirCol) {
                            $currentSection = $k;
                        }
                        if (!($k === 'CAPACIDAD' && str_contains($currentSection, 'VIDEO') && isset($specs['CAPACIDAD']))) {
                            $specs[$k] = $v;
                        }
                        if (!$hasFirCol && $currentSection !== '') {
                            $specs[$currentSection . ' ' . $k] = $v;
                            if (str_contains($currentSection, 'ALMACEN') && $k === 'CAPACIDAD') {
                                $specs['ALMACENAMIENTO'] = $v;
                                $specs['CAPACIDAD DE ALMACENAMIENTO'] = $v;
                            }
                            if (str_contains($currentSection, 'MEMORIA') && !str_contains($currentSection, 'LECTOR') && $k === 'CAPACIDAD') {
                                $specs['MEMORIA RAM'] = $v;
                            }
                        }
                    }
                } elseif (count($cellTexts) === 3) {
                    $sec = strtoupper(trim(rtrim($cellTexts[0], ':')));
                    $k = strtoupper(trim(rtrim($cellTexts[1], ':')));
                    $v = trim($cellTexts[2]);
                    if ($sec !== '') {
                        $currentSection = $sec;
                    }
                    if ($k !== '' && $v !== '') {
                        if (!($k === 'CAPACIDAD' && str_contains($sec, 'VIDEO') && isset($specs['CAPACIDAD']))) {
                            $specs[$k] = $v;
                        }
                        if ($sec !== '') {
                            $specs[$sec . ' ' . $k] = $v;
                        }
                        if (str_contains($sec, 'ALMACEN') && !str_contains($k, 'COMENTARIO') && !str_contains($k, 'EXPANSI')) {
                            if ($k === 'CAPACIDAD' || !isset($specs['ALMACENAMIENTO'])) {
                                $specs['ALMACENAMIENTO'] = $v;
                                $specs['CAPACIDAD DE ALMACENAMIENTO'] = $v;
                            }
                        }
                        if (str_contains($sec, 'MEMORIA') && !str_contains($sec, 'LECTOR') && !str_contains($k, 'COMENTARIO') && !str_contains($k, 'EXPANSI')) {
                            if ($k === 'CAPACIDAD' || !isset($specs['MEMORIA RAM'])) {
                                $specs['MEMORIA RAM'] = $v;
                            }
                        }
                    }
                } elseif (count($cellTexts) >= 4) {
                    $v = trim(end($cellTexts));
                    $sec = strtoupper(trim(rtrim($cellTexts[0], ':')));
                    $sub = strtoupper(trim(rtrim($cellTexts[1], ':')));
                    $k = strtoupper(trim(rtrim($cellTexts[count($cellTexts) - 2], ':')));
                    if ($sec !== '') {
                        $currentSection = $sec;
                    }

                    if ($k !== '' && $v !== '') {
                        if (!($k === 'CAPACIDAD' && (str_contains($sec, 'VIDEO') || str_contains($sub, 'VIDEO')) && isset($specs['CAPACIDAD']))) {
                            $specs[$k] = $v;
                        }
                        $specs[$sec . ' ' . $k] = $v;
                        $specs[$sub . ' ' . $k] = $v;
                        if ((str_contains($sec, 'ALMACEN') || str_contains($sub, 'ALMACEN')) && !str_contains($k, 'COMENTARIO') && !str_contains($k, 'EXPANSI')) {
                            if ($k === 'CAPACIDAD' || !isset($specs['ALMACENAMIENTO'])) {
                                $specs['ALMACENAMIENTO'] = $v;
                                $specs['CAPACIDAD DE ALMACENAMIENTO'] = $v;
                            }
                        }
                        if ((str_contains($sec, 'MEMORIA') || str_contains($sub, 'MEMORIA')) && !str_contains($sec, 'LECTOR') && !str_contains($sub, 'LECTOR') && !str_contains($k, 'COMENTARIO') && !str_contains($k, 'EXPANSI')) {
                            if ($k === 'CAPACIDAD' || !isset($specs['MEMORIA RAM'])) {
                                $specs['MEMORIA RAM'] = $v;
                            }
                        }
                    }
                }
            }
        }

        return $specs;
    }

    /**
     * Parsea bloques de texto de Deltron (specs_texto, descripcion_completa)
     * buscando patrones "[CLAVE: VALOR]", "- CLAVE: VALOR" o líneas compuestas con guiones.
     */
    public function parseSpecsText(?string $text): array
    {
        if (empty($text)) {
            return [];
        }

        $specs = [];

        // 1. Patrón [CLAVE: VALOR]
        if (preg_match_all('/\[([^:\]\n]+):\s*([^\]\n]+)\]/i', $text, $m)) {
            foreach ($m[1] as $idx => $k) {
                $kUpper = strtoupper(trim($k));
                $v = trim($m[2][$idx]);
                if ($kUpper !== '' && $v !== '') {
                    $specs[$kUpper] = $v;
                }
            }
        }

        // 2. Patrón "- CLAVE: VALOR"
        if (preg_match_all('/^[ \t]*-[ \t]*([^:\n]+):[ \t]*([^\n]+)$/m', $text, $m2)) {
            foreach ($m2[1] as $idx => $k) {
                $kUpper = strtoupper(trim($k));
                $v = trim($m2[2][$idx]);
                if (!isset($specs[$kUpper]) && $kUpper !== '' && $v !== '') {
                    $specs[$kUpper] = $v;
                }
            }
        }

        // 3. Patrón compuesto con guiones (Almacenamiento)
        if (preg_match_all('/^[ \t]*-[ \t]*ALMACENAMIENTO.*?-[ \t]*CAPACIDAD[ \t]*-[ \t]*([0-9]+\s*(?:TB|GB))/mi', $text, $m3)) {
            foreach ($m3[1] as $valAlm) {
                $specs['ALMACENAMIENTO'] = trim($valAlm);
                $specs['CAPACIDAD DE ALMACENAMIENTO'] = trim($valAlm);
            }
        }

        // 4. Bloques estructurados [MEMORIA] y [ALMACENAMIENTO] con "- CAPACIDAD: ..."
        if (preg_match('/\[MEMORIA[^\]]*\](.*?)(?:\n\s*\[|\z)/si', $text, $mMemBlk)) {
            if (preg_match('/^[ \t]*-[ \t]*CAPACIDAD[ \t]*:[ \t]*([^\r\n]+)/mi', $mMemBlk[1], $mMemCap)) {
                $valMem = trim($mMemCap[1]);
                if ($valMem !== '') {
                    $specs['MEMORIA RAM'] = $valMem;
                }
            }
        }
        if (preg_match('/\[ALMACENAMIENTO[^\]]*\](.*?)(?:\n\s*\[|\z)/si', $text, $mAlmBlk)) {
            if (preg_match('/^[ \t]*-[ \t]*CAPACIDAD[ \t]*:[ \t]*([^\r\n]+)/mi', $mAlmBlk[1], $mAlmCap)) {
                $valAlm = trim($mAlmCap[1]);
                if ($valAlm !== '') {
                    $specs['ALMACENAMIENTO'] = $valAlm;
                    $specs['CAPACIDAD DE ALMACENAMIENTO'] = $valAlm;
                }
            }
        }

        return $specs;
    }

    /**
     * Diccionario universal base de sinónimos y equivalencias de claves de Deltron hacia idCaracteristica.
     */
    public function getMapaClavesACaracteristica(): array
    {
        return [
            // Frecuencia / Hz
            'TASA DE REFRESCO' => 1,
            'FRECUENCIA DE ACTUALIZACION' => 1,
            'FRECUENCIA' => 1,
            'TASA DE REFRESCO / FRECUENCIA' => 1,

            // Pulgadas
            'TAMAÑO DE PANTALLA' => 2,
            'PULGADAS' => 2,
            'TAMAÑO' => 2,

            // Resolución
            'RESOLUCIÓN' => 3,
            'RESOLUCION' => 3,
            'RESOLUCIÓN MÁXIMA' => 3,
            'RESOLUCION MAXIMA' => 3,
            'RESOLUCIÓN NATIVA' => 3,

            // Procesador
            'PROCESADOR' => 4,
            'CPU' => 4,

            // Memoria RAM
            'MEMORIA RAM' => 5,
            'CAPACIDAD DE MEMORIA' => 5,
            'RAM' => 5,
            'TIPO DE RAM' => 80,
            'TIPO DE MEMORIA' => 80,
            'TIPO MEMORIA' => 80,
            'MEMORIA SOPORTADA' => 80,
            'SOPORTE DE MEMORIA' => 80,

            // Almacenamiento
            'ALMACENAMIENTO' => 6,
            'CAPACIDAD DE ALMACENAMIENTO' => 6,
            'DISCO DURO' => 6,
            'UNIDAD DE ESTADO SOLIDO' => 6,

            // Gráficos
            'GRAFICOS' => 7,
            'GRÁFICOS' => 7,
            'TARJETA DE VIDEO' => 7,
            'CHIPSET DE VIDEO' => 7,
            'GPU' => 7,

            // Teclado
            'TECLADO' => 8,

            // Conectividad
            'CONECTIVIDAD' => 9,
            'CONEXIÓN INALÁMBRICA' => 9,
            'CONEXION INALAMBRICA' => 9,
            'INALÁMBRICO' => 9,
            'INALAMBRICO' => 9,
            'WI-FI' => 9,
            'WIFI' => 9,
            'BLUETOOTH' => 9,
            'VERSIÓN DE BLUETOOTH' => 9,
            'VERSION DE BLUETOOTH' => 9,

            // Peso y Dimensiones individuales
            'PESO NETO' => 10,
            'PESO' => 10,
            'PESO (KG)' => 10,
            'ALTO' => 11,
            'ALTURA' => 11,
            'ANCHO' => 12,
            'LARGO' => 13,
            'PROFUNDIDAD' => 13,
            'PROFUNDO' => 13,

            // Color
            'COLOR' => 14,
            'COLORES' => 14,

            // Sistema Operativo
            'SISTEMA OPERATIVO' => 15,
            'SISTEMAS OPERATIVOS' => 15,

            // Batería
            'BATERÍA RECARGABLE' => 16,
            'BATERIA' => 16,
            'BATERÍA' => 16,
            'BATERÍA (CAPACIDAD)' => 16,
            'CAPACIDAD DE BATERÍA' => 16,
            'DURACIÓN DE BATERÍA' => 16,
            'DURACION DE BATERIA' => 16,
            'AUTONOMÍA' => 16,
            'AUTONOMIA' => 16,
            'TIEMPO DE REPRODUCCIÓN' => 16,
            'TIEMPO DE REPRODUCCION' => 16,

            // Puertos
            'PUERTOS' => 17,
            'PUERTO DE CARGA' => 17,
            'ENTRADAS' => 17,

            // Monitor
            'TIEMPO DE RESPUESTA' => 18,
            'BRILLO' => 19,
            'CONTRASTE' => 20,
            'RELACIÓN DE CONTRASTE' => 20,
            'TIPO DE PANEL' => 21,
            'PANEL' => 21,
            'CURVATURA' => 22,
            'PANTALLA CURVA' => 22,
            'ÁNGULO DE VISIÓN' => 23,
            'MONTAJE VESA' => 24,
            'MONTAJE DE PARED' => 24,

            // Periféricos / Cables
            'DISTRIBUCIÓN (LAYOUT)' => 25,
            'DISTRIBUCION' => 25,
            'IDIOMA' => 25,
            'CABLE' => 26,
            'TIPO DE CABLE' => 26,
            'LONGITUD DE CABLE' => 27,
            'LONGITUD DEL CABLE' => 27,
            'LONGITUD DE CABLE (MT)' => 27,
            'LONGITUD DE CABLE (M)' => 27,
            'CONECTOR' => 9,
            'CANTIDAD DE TECLAS' => 28,
            'NÚMERO DE TECLAS' => 28,
            'FORMATO' => 29,
            'DISEÑO' => 29,
            'TIPO DE TECLADO' => 30,
            'DPI' => 58,
            'RESOLUCIÓN DPI' => 58,
            'SENSOR' => 59,
            'BOTONES' => 60,
            'CANTIDAD DE BOTONES' => 60,
            'MICRÓFONO' => 67,
            'MICROFONO' => 67,
            'RETROILUMINACIÓN' => 69,
            'ILUMINACIÓN' => 69,
            'RGB' => 69,
            'TIPO DE CONEXIÓN' => 72,
            'CONEXIÓN' => 72,

            // Empaque y Dimensiones
            'MATERIAL' => 53,
            'MATERIAL DEL TAPIZADO' => 53,
            'MATERIAL TAPIZADO' => 53,
            'POTENCIA' => 42,
            'CONSUMO' => 42,
            'CAPACIDAD' => 45,
            'INTERFAZ' => 46,
            'COMPATIBILIDAD' => 63,
            'EMPAQUE (ALTO X ANCHO X LARGO)' => 51,
            'EMPAQUE (ALTO x ANCHO x LARGO)' => 51,
            'DIMENSIONES DE EMPAQUE' => 51,
            'DIMENSIONES(PAQUETE)' => 51,
            'DIMENSIONES' => 51,
            'PESO BRUTO' => 52,
            'PESO(PAQUETE)' => 52,
            'PESO DEL PAQUETE' => 52,
            'PRESENTACION' => 88,
            'PRESENTACIÓN' => 88,

            // Componentes PC / Case
            'FUENTE DE PODER' => 70,
            'INCLUYE FUENTE DE PODER' => 70,
            'VIDRIO LATERAL' => 71,
            'TEMPERED GLASS' => 71,
            'FORMATO DE PLACA' => 76,
            'MOTHERBOARDS SOPORTADAS (FF)' => 76,
            'MOTHERBOARDS SOPORTADAS' => 76,
            'FACTOR DE FORMA' => 77,
            'FACTOR DE FORMA DE CASE' => 77,
            'COOLER' => 78,
            'COOLERS' => 78,
            'VENTILADORES ARGB INCLUIDOS' => 78,

            // Audio / Auriculares
            'IMPEDANCIA' => 64,
            'RESPUESTA DE FRECUENCIA' => 68,
            'RANGO DE FRECUENCIA' => 68,
            'FRECUENCIA DE RESPUESTA' => 68,
            'DRIVER' => 66,
            'ALTAVOZ' => 66,
            'TIPO DE MICRÓFONO' => 65,
            'TIPO DE MICROFONO' => 65,
            'SENSIBILIDAD DE MICRÓFONO' => 65,
            'SENSIBILIDAD DE MICROFONO' => 65,

            // Procesador & Segmento
            'CANTIDAD DE NÚCLEOS' => 90,
            'NÚCLEOS' => 90,
            'NUCLEOS' => 90,
            'SEGMENTO' => 91,
            'GAMA' => 91,
        ];
    }

    /**
     * Normaliza un valor de Deltron adaptándolo a las sugerencias de la BD o reglas universales.
     */
    public function normalizarValor(int $idCaracteristica, string $valorDeltron, ?string $claveDeltron = null, array $sugerencias = []): string
    {
        $v = trim($valorDeltron);

        // 1. Coincidencia directa con sugerencias de la BD
        if (!empty($sugerencias)) {
            foreach ($sugerencias as $sug) {
                if (strcasecmp($sug, $v) === 0) {
                    return $sug;
                }
            }
        }

        // 2. Normalización universal para características comunes
        switch ($idCaracteristica) {
            case 1: // Hz
                $validHz = [48, 50, 60, 75, 90, 100, 120, 144, 165, 170, 180, 200, 240, 280, 300, 360, 480, 500, 540];
                if (
                    preg_match('/\b(?:GHZ|MHZ|KHZ|MT\/S|NITS?|WH?|V|VAC|MA|MAH)\b/i', $v)
                    || preg_match('/\b50\s*[\/\-–]\s*60\s*(?:HZ)?\b/i', $v)
                ) {
                    return '';
                }
                if (preg_match_all('/(?<![A-Z0-9.])(\d{2,3})\s*HZ\b/i', $v, $matches)) {
                    $nums = array_values(array_filter(
                        array_map('intval', $matches[1]),
                        static fn (int $n): bool => in_array($n, $validHz, true)
                    ));
                    if (!empty($nums)) {
                        rsort($nums);
                        return $nums[0] . ' Hz';
                    }
                }
                if (
                    in_array($claveDeltron, ['TASA DE REFRESCO', 'FRECUENCIA DE ACTUALIZACION', 'TASA DE REFRESCO / FRECUENCIA'], true)
                    && preg_match('/^\s*(\d{2,3})\s*$/', $v, $mBare)
                    && in_array((int) $mBare[1], $validHz, true)
                ) {
                    return ((int) $mBare[1]) . ' Hz';
                }
                return '';

            case 2: // Pulgadas
                if (preg_match('/(\d+(?:\.\d+)?)\s*(?:PULG|"|\')?/i', $v, $m)) {
                    return $m[1] . '"';
                }
                break;

            case 3: // Resolucion
                if (preg_match('/(\d{3,4}\s*x\s*\d{3,4})/i', $v, $m)) {
                    return preg_replace('/\s+/', ' ', $m[1]);
                }
                break;

            case 4: // Procesador
                $vClean = trim(preg_replace('/\x{00A0}+/u', ' ', $v) ?? $v);
                $matchSug = static function (string $canonico) use ($sugerencias): string {
                    foreach ($sugerencias as $sug) {
                        if (strcasecmp(trim((string) $sug), $canonico) === 0) {
                            return trim((string) $sug);
                        }
                    }
                    return $canonico;
                };
                if (preg_match('/\bCORE\s+ULTRA\s+([579])\b/i', $vClean, $m) || preg_match('/\bULTRA\s+([579])\s+\d{3}[A-Z]*\b/i', $vClean, $m)) {
                    return $matchSug('CORE ULTRA ' . $m[1]);
                }
                if (preg_match('/\b(?:INTEL\s+)?CORE\s+I([3579])\b/i', $vClean, $m) || preg_match('/\bI([3579])[\s-]\d{4,5}[A-Z]*\b/i', $vClean, $m)) {
                    return $matchSug('Core i' . $m[1]);
                }
                if (preg_match('/\b(?:INTEL\s+)?CORE\s+([3579])\b/i', $vClean, $m)) {
                    return $matchSug('Core i' . $m[1]);
                }
                if (preg_match('/\bRYZEN(?:\s+AI)?\s+([3579])\b/i', $vClean, $m)) {
                    return $matchSug('Ryzen ' . $m[1]);
                }
                if (preg_match('/\bRYZEN\s+AI\s+MAX\+?\b/i', $vClean)) {
                    return $matchSug('Ryzen 9');
                }
                if (preg_match('/\bATHLON\b/i', $vClean)) return $matchSug('AMD Athlon');
                if (preg_match('/\bCELERON\b/i', $vClean)) return $matchSug('Intel Celeron');
                if (preg_match('/\bPENTIUM\b/i', $vClean)) return $matchSug('Intel Pentium');
                if (preg_match('/\bATOM\b/i', $vClean)) return $matchSug('Intel ATOM');
                break;

            case 10: // Peso
                if (preg_match('/([\d\.]+)\s*(KG|G|GR|GRAMOS)?/i', $v, $m)) {
                    $cant = (float) $m[1];
                    $unidad = strtoupper($m[2] ?? 'KG');
                    if ($unidad === 'G' || $unidad === 'GR' || $unidad === 'GRAMOS' || $cant > 100) {
                        return (string) round($cant / 1000, 3);
                    }
                    return (string) $cant;
                }
                break;

            case 14: // Color
                foreach ($sugerencias as $sug) {
                    if (stripos($v, $sug) !== false) return $sug;
                }
                break;

            case 51: // Dimensiones(paquete)
                if (preg_match('/([\d\.]+)\s*x\s*([\d\.]+)\s*x\s*([\d\.]+)\s*(CM|MM|M)?/i', $v, $dm)) {
                    $u = strtolower($dm[4] ?? 'cm');
                    return "{$dm[1]} x {$dm[2]} x {$dm[3]} {$u}";
                }
                break;

            case 52: // Peso(paquete)
                if (preg_match('/([\d\.]+)/', $v, $m)) {
                    return $m[1];
                }
                break;

            case 69: // Led
                if (stripos($v, 'SIN RETRO') !== false || preg_match('/\b(NO|NONE|SIN\s*RGB)\b/i', $v)) return 'Sin RGB';
                if (stripos($v, 'RGB') !== false || stripos($v, 'ARGB') !== false || preg_match('/\b(SI|S[IÍ]|YES)\b/i', $v)) return 'RGB';
                break;

            case 72: // Conexión
                if (stripos($v, 'BLUETOOTH') !== false || preg_match('/\bBT\b/i', $v)) return 'Bluetooth';
                if (stripos($v, 'INALAMBRIC') !== false || stripos($v, 'WIRELESS') !== false || stripos($v, '2.4') !== false) return 'Inalámbrico';
                if (stripos($v, 'CABLE') !== false || stripos($v, 'USB') !== false) return 'USB';
                break;

            case 91: // Segmento
                if (stripos($v, 'GAM') !== false) return 'Gamer';
                if (stripos($v, 'OFICINA') !== false || stripos($v, 'PRODUCTIV') !== false) return 'Productividad';
                if (stripos($v, 'ESTUDIANT') !== false) return 'Estudiante';
                break;
        }

        return mb_substr($v, 0, 100);
    }

    /**
     * Mapea especificaciones técnicas de Deltron hacia las IDs de características de Unike Store,
     * coordinando con el módulo hijo de la categoría del producto.
     */
    public function mapearEspecificaciones(array $rawSpecs, ?int $idGrupo = null, ?string $textoCompleto = null): array
    {
        $mapaClaves = $this->getMapaClavesACaracteristica();
        $categoryClassifier = $idGrupo ? $this->classifierService->resolveClassifierForGrupo($idGrupo) : null;

        // Incorporar claves especializadas del módulo hijo si existen
        if ($categoryClassifier) {
            $mapaClaves = array_merge($mapaClaves, $categoryClassifier->getMapaClavesCategoria($idGrupo));
        }

        $resultado = [];

        // Obtener sugerencias de características para normalización
        $sugerenciasPorChar = [];
        $suggs = Caracteristicas_Sugerencias::all();
        foreach ($suggs as $sug) {
            $sugerenciasPorChar[$sug->idCaracteristica][] = $sug->sugerencia;
        }

        // 1. Dimensiones físicas compuestas universales (Alto 11, Ancho 12, Largo 13)
        foreach ($rawSpecs as $k => $v) {
            if (str_contains($k, 'DIMENSI')) {
                if (preg_match('/([\d\.]+)\s*x\s*([\d\.]+)\s*x\s*([\d\.]+)\s*(CM|MM|M)?/i', $v, $dm)) {
                    $u = strtolower($dm[4] ?? 'cm');
                    $nums = [(float)$dm[1], (float)$dm[2], (float)$dm[3]];
                    sort($nums);
                    $resultado[11] = $nums[0] . ' ' . $u;
                    $resultado[12] = $nums[1] . ' ' . $u;
                    $resultado[13] = $nums[2] . ' ' . $u;
                }
            }
        }

        // 2. Mapeo de claves directas
        foreach ($rawSpecs as $claveDeltron => $valorDeltron) {
            $claveUpper = strtoupper(trim($claveDeltron));
            if (isset($mapaClaves[$claveUpper])) {
                $idCar = $mapaClaves[$claveUpper];
                if (!isset($resultado[$idCar])) {
                    $suggsChar = $sugerenciasPorChar[$idCar] ?? [];

                    // Permitir que el hijo normalice primero según sus reglas de negocio
                    $valNorm = $categoryClassifier
                        ? $categoryClassifier->normalizarValorCategoria($idCar, $valorDeltron, $claveUpper, $suggsChar)
                        : null;

                    if ($valNorm === null) {
                        $valNorm = $this->normalizarValor($idCar, $valorDeltron, $claveUpper, $suggsChar);
                    }

                    if ($valNorm !== '') {
                        $resultado[$idCar] = $valNorm;
                    }
                }
            }
        }

        // 3. Consolidación de puertos (ID 17) si vino en bloque [PUERTOS] o desglose
        if (empty($resultado[17])) {
            $portsFound = [];
            if ($textoCompleto && preg_match('/\[PUERTOS\](.*?)(?:\[|\Z)/si', $textoCompleto, $mPortsBlock)) {
                if (preg_match_all('/^[ \t]*-[ \t]*([^:\n]+):[ \t]*([^\n]+)$/m', $mPortsBlock[1], $mpLines)) {
                    foreach ($mpLines[1] as $idxP => $kp) {
                        $portsFound[] = trim($kp) . ': ' . trim($mpLines[2][$idxP]);
                    }
                }
            }

            if (empty($portsFound)) {
                foreach ($rawSpecs as $rk => $rv) {
                    $rkUpper = strtoupper(trim($rk));
                    if (preg_match('/^(AUDIO|USB\s*\d|TYPE-C|TIPO-C|JACK\s*AUDIO|HDMI|DISPLAYPORT)\b/i', $rkUpper)) {
                        $portsFound[] = trim($rk) . ': ' . trim($rv);
                    }
                }
            }

            if (!empty($portsFound)) {
                $resultado[17] = implode(', ', $portsFound);
            }
        }

        // 4. Delegar enriquecimiento, inferencia y validaciones al módulo hijo de la categoría
        if ($categoryClassifier && $idGrupo) {
            $textoAnalisis = ($textoCompleto ?? '') . "\n" . ($rawSpecs['CARACTERISTICAS'] ?? '');
            $resultado = $categoryClassifier->enrichAndNormalizeSpecs(
                $idGrupo,
                $resultado,
                $rawSpecs,
                $textoAnalisis,
                $sugerenciasPorChar
            );
        }

        // Regla: Placas Madre (idGrupo 50) son componentes de integración; nunca incluyen Procesador (4) ni Memoria RAM (5) instalada
        if ($idGrupo === 50) {
            unset($resultado[4], $resultado[5]);
        }

        return $resultado;
    }

    /**
     * Llena o actualiza las especificaciones de un producto Unike consultando la ficha oficial de Deltron.
     */
    public function llenarEspecificacionesProducto(
        Producto $producto,
        ?string $deltronSku = null,
        bool $soloCache = false,
        bool $forceOverwrite = false
    ): array {
        // 1. Obtener SKU de Deltron
        $sku = $deltronSku;
        if (empty($sku)) {
            $invProvSku = InventarioProveedorSku::whereHas('inventarioProveedor', function ($q) use ($producto) {
                $q->where('idProducto', $producto->idProducto);
            })->where('idProveedor', 1)->first();

            if ($invProvSku && !empty($invProvSku->sku_proveedor)) {
                $sku = $invProvSku->sku_proveedor;
            }
        }

        if (empty($sku)) {
            $cleanPn = preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($producto->partNumber ?? '')));
            $cleanMod = preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($producto->modelo ?? '')));
            $fichasFiles = glob(storage_path('app/deltron_fichas/*.json'));
            foreach ($fichasFiles as $f) {
                $content = @json_decode(@file_get_contents($f), true);
                if ($content && is_array($content)) {
                    $fPn = preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($content['part_number'] ?? '')));
                    $fMod = preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($content['modelo_real'] ?? '')));
                    if (($cleanPn && $fPn === $cleanPn) || ($cleanMod && $fMod === $cleanMod)) {
                        $sku = $content['sku'] ?? null;
                        if ($sku) break;
                    }
                }
            }
        }

        $categoryClassifier = $this->classifierService->resolveClassifierForGrupo((int) $producto->idGrupo);

        if (empty($sku) && !$categoryClassifier) {
            return [
                'success' => false,
                'message' => 'No se encontró un SKU de Deltron vinculado a este producto para obtener sus especificaciones.',
                'insertadas' => 0,
                'actualizadas' => 0
            ];
        }

        // 2. Obtener ficha oficial de Deltron
        $ficha = null;
        if (!empty($sku)) {
            if ($soloCache) {
                $safeFilename = preg_replace('/[^A-Z0-9_-]/', '_', strtoupper(trim($sku)));
                $snapshotPath = storage_path('app/deltron_fichas/' . $safeFilename . '.json');
                $ficha = file_exists($snapshotPath) ? @json_decode(@file_get_contents($snapshotPath), true) : null;
            } else {
                $ficha = $this->apiService->getOrFetchFichaSku($sku);
            }
        }

        if ((!$ficha || (empty($ficha['specs_html']) && empty($ficha['descripcion_completa']))) && !$categoryClassifier) {
            return [
                'success' => false,
                'message' => "La API de Deltron no devolvió especificaciones técnicas para el SKU {$sku}.",
                'insertadas' => 0,
                'actualizadas' => 0
            ];
        }

        // 3. Extraer y mapear especificaciones
        $rawSpecsHtml = $ficha ? $this->parseSpecsHtml($ficha['specs_html'] ?? '') : [];
        $rawSpecsText = $this->parseSpecsText(
            ($ficha['descripcion_completa'] ?? '') . "\n" .
            ($ficha['specs_texto'] ?? '') . "\n" .
            ($producto->descripcionProducto ?? '')
        );
        $rawSpecs = array_merge($rawSpecsText, $rawSpecsHtml);

        $textoCompleto = ($producto->nombreProducto ?? '') . "\n" .
                         ($producto->descripcionProducto ?? '') . "\n" .
                         ($ficha['name'] ?? '') . "\n" .
                         ($ficha['descripcion_completa'] ?? '') . "\n" .
                         ($ficha['descripcion_larga'] ?? '') . "\n" .
                         ($ficha['specs_texto'] ?? '');

        if (empty($rawSpecs) && trim($textoCompleto) === '') {
            return [
                'success' => false,
                'message' => "No se pudieron extraer campos de la ficha técnica de Deltron ({$sku}).",
                'insertadas' => 0,
                'actualizadas' => 0
            ];
        }

        $specsMapeadas = $this->mapearEspecificaciones($rawSpecs, $producto->idGrupo, $textoCompleto);
        if (empty($specsMapeadas)) {
            return [
                'success' => false,
                'message' => "Se extrajeron datos de Deltron pero ninguna especificación coincidió con el catálogo de características de Unike Store.",
                'insertadas' => 0,
                'actualizadas' => 0
            ];
        }

        // 3.1 Resolver dinámicamente características por nombre en caso de IDs distintos entre entornos (ej. "Tipo de Ram", "PRESENTACION")
        if (!empty($specsMapeadas[80])) {
            $idTipoRamGrupo = \App\Models\Catalogo\Caracteristicas_Grupo::where('idGrupoProducto', $producto->idGrupo)
                ->whereHas('Caracteristicas', function ($q) {
                    $q->whereRaw('LOWER(especificacion) LIKE ?', ['%tipo de ram%'])
                      ->orWhereRaw('LOWER(especificacion) LIKE ?', ['%tipo memoria%']);
                })
                ->value('idCaracteristica');

            if ($idTipoRamGrupo && (int) $idTipoRamGrupo !== 80) {
                if (empty($specsMapeadas[(int) $idTipoRamGrupo])) {
                    $specsMapeadas[(int) $idTipoRamGrupo] = $specsMapeadas[80];
                }
                // Evitar duplicar "Tipo Memoria" (80) y "Tipo de Ram" en el mismo producto
                unset($specsMapeadas[80]);
            }
        }

        if (!empty($specsMapeadas[88])) {
            $idPresGrupo = \App\Models\Catalogo\Caracteristicas_Grupo::where('idGrupoProducto', $producto->idGrupo)
                ->whereHas('Caracteristicas', function ($q) {
                    $q->whereRaw('LOWER(especificacion) LIKE ?', ['%presentacion%'])
                      ->orWhereRaw('LOWER(especificacion) LIKE ?', ['%presentación%']);
                })
                ->value('idCaracteristica');

            if ($idPresGrupo && (int) $idPresGrupo !== 88) {
                if (empty($specsMapeadas[(int) $idPresGrupo])) {
                    $specsMapeadas[(int) $idPresGrupo] = $specsMapeadas[88];
                }
                unset($specsMapeadas[88]);
            }
        }

        // 4. Filtrar por características permitidas (Grupo, Módulo Hijo, Existentes, Universales)
        $idsGrupo = \App\Models\Catalogo\Caracteristicas_Grupo::where('idGrupoProducto', $producto->idGrupo)
            ->pluck('idCaracteristica')
            ->map(fn ($id) => (int) $id)
            ->all();

        $idsClassifier = $categoryClassifier
            ? $categoryClassifier->getAllowedCaracteristicasForGrupo((int) $producto->idGrupo)
            : [];

        $idsUniversales = [10, 11, 12, 13, 14, 27, 41, 51, 52, 53, 63];
        $idsExistentes = Caracteristicas_Producto::where('idProducto', $producto->idProducto)
            ->pluck('idCaracteristica')
            ->map(fn ($id) => (int) $id)
            ->all();

        $idsPermitidos = array_unique(array_merge($idsGrupo, $idsClassifier, $idsExistentes, $idsUniversales));
        if (!empty($idsPermitidos)) {
            $specsMapeadas = array_intersect_key($specsMapeadas, array_flip($idsPermitidos));
        }

        if (empty($specsMapeadas)) {
            return [
                'success' => false,
                'message' => "Deltron ({$sku}) no trae datos para las características configuradas en el grupo de este producto.",
                'insertadas' => 0,
                'actualizadas' => 0
            ];
        }

        // 5. Persistir en Caracteristicas_Producto
        if ($forceOverwrite && (int) $producto->idGrupo === 50 && empty($specsMapeadas[4])) {
            Caracteristicas_Producto::where('idProducto', $producto->idProducto)
                ->where('idCaracteristica', 4)
                ->where(function ($q) {
                    $q->where('caracteristicaProducto', 'like', '%WI-FI%')
                      ->orWhere('caracteristicaProducto', 'like', '%WIFI%')
                      ->orWhere('caracteristicaProducto', 'like', '%BLUETOOTH%');
                })
                ->delete();
        }

        $insertadas = 0;
        $actualizadas = 0;
        $conservadas = 0;
        $detallesGuardados = [];

        foreach ($specsMapeadas as $idCar => $valor) {
            $carMaster = Caracteristicas::find($idCar);
            if (!$carMaster || ($carMaster->tipo === 'INVALIDO' && !in_array((int) $idCar, $idsGrupo, true))) continue;

            $valor = mb_substr(trim((string) $valor), 0, 100);
            if ($valor === '') continue;

            if ($carMaster->tipo === 'FILTRO') {
                $estaDeshabilitada = Caracteristicas_Sugerencias::where('idCaracteristica', $idCar)
                    ->whereRaw('LOWER(sugerencia) = ?', [strtolower($valor)])
                    ->where('estado', 0)
                    ->exists();
                if ($estaDeshabilitada) {
                    continue;
                }
            }

            $existente = Caracteristicas_Producto::where('idProducto', $producto->idProducto)
                ->where('idCaracteristica', $idCar)
                ->first();

            if ($existente) {
                $actual = trim((string) $existente->caracteristicaProducto);
                $esFallbackGenerico = in_array($actual, ['Negro', '4 cm', '26 cm', '36 cm', '0.4', '1.75', '2 cm', '24 cm', '35.9 cm'], true)
                    && $valor !== $actual;

                if ($forceOverwrite || $actual === '' || $actual === '0' || $esFallbackGenerico) {
                    Caracteristicas_Producto::where('idProducto', $producto->idProducto)
                        ->where('idCaracteristica', $idCar)
                        ->update(['caracteristicaProducto' => $valor]);
                    $actualizadas++;
                } else {
                    $conservadas++;
                    continue;
                }
            } else {
                Caracteristicas_Producto::create([
                    'idProducto' => $producto->idProducto,
                    'idCaracteristica' => $idCar,
                    'caracteristicaProducto' => $valor
                ]);
                $insertadas++;
            }

            $detallesGuardados[] = [
                'idCaracteristica' => $idCar,
                'especificacion' => $carMaster->especificacion,
                'valor' => $valor
            ];
        }

        return [
            'success' => true,
            'message' => "Especificaciones desde Deltron ({$sku}): {$insertadas} nuevas, {$actualizadas} completadas, {$conservadas} conservadas.",
            'sku' => $sku,
            'insertadas' => $insertadas,
            'actualizadas' => $actualizadas,
            'conservadas' => $conservadas,
            'total' => count($detallesGuardados),
            'detalles' => $detallesGuardados
        ];
    }
}
