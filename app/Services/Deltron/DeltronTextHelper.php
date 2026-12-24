<?php

namespace App\Services\Deltron;

class DeltronTextHelper
{
    /**
     * Normaliza un texto para comparaciones y búsquedas de clasificación:
     * mayúsculas limpias, sin acentos (Á->A, etc.) y sin espacios repetidos.
     */
    public static function normalizarParaBusqueda(?string $texto): string
    {
        if (empty($texto)) {
            return '';
        }
        $texto = mb_strtoupper(trim(self::stripEmojis($texto)), 'UTF-8');
        return str_replace(
            ['Á', 'É', 'Í', 'Ó', 'Ú', 'Ü', 'Ñ', 'á', 'é', 'í', 'ó', 'ú', 'ü', 'ñ'],
            ['A', 'E', 'I', 'O', 'U', 'U', 'N', 'A', 'E', 'I', 'O', 'U', 'U', 'N'],
            $texto
        );
    }

    /**
     * Limpia emojis y caracteres UTF-8 de 4 bytes para total compatibilidad con bases de datos en HostGator (utf8_general_ci / utf8mb3).
     */
    public static function stripEmojis(?string $string): ?string
    {
        if ($string === null) {
            return null;
        }
        return preg_replace('/[\xF0-\xF7][\x80-\xBF]{3}/', '', $string);
    }

    /**
     * Limpia el texto de descripcion de Deltron eliminando su separador interno [@@@]
     * y convirtiendo saltos de linea simples para presentacion legible.
     */
    public static function cleanDeltronText(?string $string): string
    {
        if ($string === null || trim($string) === '') {
            return '';
        }
        $clean = self::stripEmojis($string);
        // Deltron usa [@@@] para separar el titular del cuerpo de la descripcion
        $clean = str_replace(["\r\n", "\r"], "\n", $clean);
        $clean = str_replace(['[@@@]', '<br>', '<br/>', '<br />', '&nbsp;'], ["\n\n", "\n", "\n", "\n", ' '], $clean);
        $clean = strip_tags($clean);
        $clean = preg_replace("/[ \t]+/", ' ', $clean);
        $clean = preg_replace("/\n{3,}/", "\n\n", $clean);
        return trim($clean);
    }

    /**
     * Convierte la tabla HTML de especificaciones tecnicas (specs_all_html) de Deltron
     * en texto plano estructurado con categorias y vinetas para catalogo de productos.
     */
    public static function parseSpecsHtmlToText(?string $html): string
    {
        if (empty($html) || trim($html) === '') {
            return '';
        }

        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();

        $xpath = new \DOMXPath($dom);
        $tables = $xpath->query('//table[not(.//table)]');
        if ($tables->length === 0) {
            $tables = $xpath->query('//table');
        }

        $output = [];
        $currentSection = '';

        foreach ($tables as $table) {
            $rows = $xpath->query('./tr | ./tbody/tr', $table);
            foreach ($rows as $row) {
                $cols = $xpath->query('./td | ./th', $row);
                if ($cols->length === 0) continue;

                $cellTexts = [];
                foreach ($cols as $col) {
                    $t = trim(preg_replace('/\s+/', ' ', $col->textContent));
                    if ($t !== '') {
                        $cellTexts[] = $t;
                    }
                }

                if (empty($cellTexts)) continue;

                if (count($cellTexts) === 1) {
                    $val = $cellTexts[0];
                    if (strlen($val) < 60 && !str_contains($val, ';')) {
                        $output[] = "\n[" . strtoupper($val) . "]";
                    } else {
                        $output[] = "- $val";
                    }
                } elseif (count($cellTexts) === 2) {
                    $k = rtrim($cellTexts[0], ':');
                    $v = $cellTexts[1];
                    $output[] = "- $k: $v";
                } elseif (count($cellTexts) === 3) {
                    $section = $cellTexts[0];
                    $k = rtrim($cellTexts[1], ':');
                    $v = $cellTexts[2];
                    if ($section !== $currentSection) {
                        $currentSection = $section;
                        $output[] = "\n[" . strtoupper($section) . "]";
                    }
                    $output[] = "- $k: $v";
                } else {
                    $output[] = "- " . implode(' - ', $cellTexts);
                }
            }
        }

        $res = trim(implode("\n", $output));
        return self::stripEmojis($res);
    }

    /**
     * Arma la descripcion comercial de un producto de Deltron tal como se ve en su web:
     * texto de la pestana Descripcion (description_large, o description_small si no hay)
     * seguido de la pestana Especificaciones convertida a texto plano.
     */
    public static function construirDescripcionProducto(array $item): string
    {
        $descLarga = self::cleanDeltronText($item['description_large'] ?? '');
        $descCorta = self::cleanDeltronText($item['description_small'] ?? '');
        $base = $descLarga !== '' ? $descLarga : $descCorta;

        $specsHtml = $item['specs']['specs_all_html'] ?? ($item['specs_all_html'] ?? ($item['specs_html'] ?? ''));
        $specsTexto = self::parseSpecsHtmlToText(is_string($specsHtml) ? self::stripEmojis($specsHtml) : '');

        if ($base !== '' && $specsTexto !== '') {
            return $base . "\n\n" . $specsTexto;
        }
        return $base !== '' ? $base : $specsTexto;
    }

    /**
     * Recorta un texto largo en un salto de linea para no cortar una especificacion a la mitad.
     */
    public static function recortarTextoEnLinea(string $texto, int $max = 5000): string
    {
        if (strlen($texto) <= $max) {
            return $texto;
        }
        $corte = substr($texto, 0, $max - 3);
        $ultimoSalto = strrpos($corte, "\n");
        if ($ultimoSalto !== false && $ultimoSalto > ($max * 0.6)) {
            $corte = substr($corte, 0, $ultimoSalto);
        }
        return rtrim($corte) . '...';
    }

    /**
     * Extrae el atributo modelo de Deltron desde el payload/array del producto (top-level o desde tabla de specs).
     * En laptops añade de forma abreviada e idempotente RAM y Almacenamiento (ej. "V15 G5 IRL - 16GB/512GB").
     */
    public static function extraerModeloDesdeItem(array $item, ?int $idGrupo = null): ?string
    {
        $modeloBase = null;

        if (!empty($item['modelo_real']) && $item['modelo_real'] !== '-') {
            $modeloBase = trim((string) $item['modelo_real']);
        } else {
            // 1. Prioridad: Buscar en tablas HTML de especificaciones o en la descripción técnica (donde Deltron escribe "- MODELO: XXX")
            $fuentes = [
                $item['specs']['specs_all_html'] ?? null,
                $item['specs']['specs_html'] ?? null,
                $item['specs_all_html'] ?? null,
                $item['specs_html'] ?? null,
                $item['description_large'] ?? null,
                $item['descripcion_completa'] ?? null,
                $item['description'] ?? null,
                $item['description_small'] ?? null,
            ];

            foreach ($fuentes as $src) {
                if (is_string($src) && trim($src) !== '') {
                    $modeloReal = self::extraerModeloRealDesdeSpecs($src);
                    if ($modeloReal) {
                        $modeloBase = $modeloReal;
                        break;
                    }
                }
            }

            // 2. Si no se encontró en las especificaciones ni en la descripción, revisar campos modelo/model
            if ($modeloBase === null) {
                foreach (['modelo', 'model'] as $k) {
                    if (!empty($item[$k]) && $item[$k] !== '-') {
                        $modeloBase = trim((string) $item[$k]);
                        break;
                    }
                }
            }
        }

        return self::formatearModeloSiLaptop($modeloBase, $item, $idGrupo);
    }

    /**
     * Determina si un payload/ficha de Deltron corresponde a una Laptop (excluyendo accesorios).
     */
    public static function esItemLaptop(array $item, ?int $idGrupo = null): bool
    {
        if ($idGrupo !== null) {
            return in_array($idGrupo, [1, 2, 3], true);
        }

        $sku = strtoupper(trim((string) ($item['sku'] ?? '')));
        if (str_starts_with($sku, 'NBAC')) {
            return false;
        }

        $cat = self::normalizarParaBusqueda($item['category_name'] ?? '');
        $sub = self::normalizarParaBusqueda($item['subcategory_name'] ?? '');
        $name = self::normalizarParaBusqueda($item['name'] ?? '');
        $titulo = self::normalizarParaBusqueda(self::obtenerTituloComercialDeltron($item));
        $descCorta = self::normalizarParaBusqueda($item['descripcion_corta'] ?? '');
        $combo = $cat . ' ' . $sub . ' ' . $titulo . ' ' . $descCorta;

        if (
            str_contains($cat, 'ACCESORIO')
            || str_contains($sub, 'ACCESORIO')
            || preg_match('/\b(?:MOCHILA|FUNDA|MALETIN|CARGADOR|ADAPTADOR|BATERIA|COOLER|SOPORTE|STAND|HUB|DOCKING|MEMORIA RAM|DISCO SOLIDO|MONITOR|TECLADO|MOUSE)\b/', $cat . ' ' . $sub)
            || preg_match('/^(?:MOCHILA|FUNDA|MALETIN|CARGADOR|ADAPTADOR|BATERIA|COOLER|SOPORTE|STAND|HUB|DOCKING|MEMORIA|DISCO|MONITOR|TECLADO|MOUSE)\b/', $titulo)
        ) {
            return false;
        }

        if (
            str_starts_with($sku, 'NB')
            || str_contains($cat, 'NOTEBOOK')
            || str_contains($cat, 'PORTATIL')
            || str_contains($cat, 'LAPTOP')
            || str_contains($sub, 'NOTEBOOK')
            || str_contains($sub, 'PORTATIL')
            || str_contains($sub, 'LAPTOP')
            || preg_match('/^(?:NB|R\s+NB|NOTEBOOK|LAPTOP|MACBOOK)\b/', $titulo)
            || preg_match('/^(?:NB|R\s+NB)\b/', $name)
        ) {
            return true;
        }

        return str_contains($combo, 'NOTEBOOK ') || str_contains($combo, 'LAPTOP ');
    }

    /**
     * Extrae RAM y Almacenamiento de fábrica desde un ítem/ficha de laptop Deltron
     * priorizando la tabla de especificaciones ([MEMORIA] / [ALMACENAMIENTO]) para no confundir
     * expansión máxima ("EXPANSION MAXIMA: 32 GB", "HASTA 1TB") con la capacidad real.
     *
     * @return array{ram:?string, storage:?string}
     */
    public static function extraerRamYAlmacenamientoLaptop(array $item): array
    {
        $ram = null;
        $storage = null;

        $normalizarCap = static function (string $num, string $unit): string {
            $u = strtoupper(trim($unit));
            if ($num === '1024' && ($u === 'GB' || $u === 'G' || $u === '')) {
                return '1TB';
            }
            if ($u === 'TB' || $u === 'T') {
                return $num . 'TB';
            }
            return $num . 'GB';
        };

        // Prioridad 1: Secciones estructuradas [MEMORIA] y [ALMACENAMIENTO] en HTML y texto plano
        $htmlSources = [
            $item['specs']['specs_all_html'] ?? null,
            $item['specs']['specs_html'] ?? null,
            $item['specs_all_html'] ?? null,
            $item['specs_html'] ?? null,
        ];
        foreach ($htmlSources as $html) {
            if (!is_string($html) || trim($html) === '') {
                continue;
            }
            if ($ram === null && preg_match('/MEMORIA(?:S?\s*RAM)?\s*<\/(?:td|th)>.{0,350}?CAPACIDAD\s*<\/(?:td|th)>\s*<(?:td|th)[^>]*>\s*(4|8|12|16|24|32|48|64|128)\s*GB\b/is', $html, $m)) {
                $ram = $normalizarCap($m[1], 'GB');
            }
            if ($storage === null && preg_match('/ALMACENAMIENTO\s*<\/(?:td|th)>.{0,350}?CAPACIDAD\s*<\/(?:td|th)>\s*<(?:td|th)[^>]*>\s*(?:(1|2|4)\s*TB|(128|256|512|1024)\s*GB)\b/is', $html, $m)) {
                $storage = !empty($m[1]) ? $normalizarCap($m[1], 'TB') : $normalizarCap($m[2], 'GB');
            }
        }

        $textStructSources = [
            $item['specs_texto'] ?? null,
            $item['descripcion_completa'] ?? null,
            $item['description'] ?? null,
        ];
        foreach ($textStructSources as $txt) {
            if (!is_string($txt) || trim($txt) === '') {
                continue;
            }
            if ($ram === null && preg_match('/\[MEMORIA[^\]]*\](.*?)(?:\n\s*\[|\z)/si', $txt, $mBlk)) {
                if (preg_match('/-\s*CAPACIDAD\s*:\s*(4|8|12|16|24|32|48|64|128)\s*GB\b/i', $mBlk[1], $m)) {
                    $ram = $normalizarCap($m[1], 'GB');
                }
            }
            if ($storage === null && preg_match('/\[ALMACENAMIENTO[^\]]*\](.*?)(?:\n\s*\[|\z)/si', $txt, $mBlk)) {
                if (preg_match('/-\s*CAPACIDAD\s*:\s*(?:(1|2|4)\s*TB|(128|256|512|1024)\s*GB)\b/i', $mBlk[1], $m)) {
                    $storage = !empty($m[1]) ? $normalizarCap($m[1], 'TB') : $normalizarCap($m[2], 'GB');
                }
            }
        }

        // Prioridad 2: Título comercial (description_small / descripcion_corta / segmento antes de [@@@])
        $titulares = [
            self::cleanDeltronText($item['description_small'] ?? ''),
            self::cleanDeltronText($item['descripcion_corta'] ?? ''),
        ];
        $descLargeRaw = (string) ($item['description_large'] ?? ($item['descripcion_larga'] ?? ''));
        if ($descLargeRaw !== '' && str_contains($descLargeRaw, '[@@@]')) {
            $titulares[] = self::cleanDeltronText(explode('[@@@]', $descLargeRaw)[0] ?? '');
        }
        $tituloNorm = trim(implode(' ', array_filter($titulares)));

        if ($tituloNorm !== '') {
            if ($ram === null) {
                if (preg_match('/\b(4|8|12|16|24|32|48|64|128)\s*GB\s*(?:DDR[345]|LPDDR[45]X?|SO-?DIMM|SODIMM|RAM)\b/i', $tituloNorm, $m)) {
                    $ram = $normalizarCap($m[1], 'GB');
                } elseif (preg_match('/\b(4|8|12|16|24|32|48|64|128)\s*GB\b(?!\s*(?:SSD|NVME|M\.2|HDD|EMMC|UFS|GDDR|VRAM|RTX|GTX))/i', $tituloNorm, $m)) {
                    $ram = $normalizarCap($m[1], 'GB');
                }
            }
            if ($storage === null) {
                if (preg_match('/\b(128|256|512|1024)\s*GB\b(?:\s*(?:SSD|NVME|M\.2|HDD|EMMC|UFS|PCIe))?/i', $tituloNorm, $m)) {
                    $storage = $normalizarCap($m[1], 'GB');
                } elseif (preg_match('/(?<!HASTA\s)\b(1|2|4)\s*TB\b(?:\s*(?:SSD|NVME|M\.2|HDD|PCIe))?/i', $tituloNorm, $m)) {
                    $storage = $normalizarCap($m[1], 'TB');
                }
            }
        }

        // Prioridad 3: Nombre abreviado Deltron (ej. ".../16/512/FR", ".../16G/1T/W11P", "... 8 512 W1H", "... 8GB+256SSD")
        if ($ram === null || $storage === null) {
            $nameCandidates = array_filter([
                (string) ($item['deltron_name'] ?? ''),
                (string) ($item['name'] ?? ''),
            ]);
            foreach ($nameCandidates as $shortName) {
                $shortUpper = strtoupper($shortName);
                if (preg_match('/(?:[\/\s+])(4|8|12|16|24|32|48|64|128)(?:GB?)?(?:[\/\s+])(128|256|512)(?:GB?|SSD)?\b/i', $shortUpper, $m)) {
                    $ram ??= $normalizarCap($m[1], 'GB');
                    $storage ??= $normalizarCap($m[2], 'GB');
                    break;
                }
                if (preg_match('/(?:[\/\s+])(4|8|12|16|24|32|48|64|128)(?:GB?)?(?:[\/\s+])([124])(?:TB?|(?=(?:[\/\s]|$)(?:W1|FR|V\d|WP|WH|NO|F\b|$)))/i', $shortUpper, $m)) {
                    $ram ??= $normalizarCap($m[1], 'GB');
                    $storage ??= $normalizarCap($m[2], 'TB');
                    break;
                }
            }
        }

        // Prioridad 4: Cuerpo completo de descripción limpiando frases de expansión máxima
        if ($ram === null || $storage === null) {
            $cuerpoRaw = trim(implode("\n", array_filter([
                self::cleanDeltronText($descLargeRaw),
                self::cleanDeltronText($item['descripcion_completa'] ?? ''),
                self::cleanDeltronText($item['description'] ?? ''),
            ])));
            if ($cuerpoRaw !== '') {
                $cuerpoLimpio = preg_replace('/(?:EXPANSI[OÓ]N\s+M[AÁ]XIMA|SOPORTA\s+HASTA|HASTA\s+\d+\s*(?:GB|TB))[^\r\n\.]*/iu', ' ', $cuerpoRaw);
                if ($ram === null) {
                    if (preg_match('/\b(4|8|12|16|24|32|48|64|128)\s*GB\s*(?:DDR[345]|LPDDR[45]X?|SO-?DIMM|SODIMM|RAM)\b/i', $cuerpoLimpio, $m)) {
                        $ram = $normalizarCap($m[1], 'GB');
                    } elseif (preg_match('/\b(4|8|12|16|24|32|48|64|128)\s*GB\b(?!\s*(?:SSD|NVME|M\.2|HDD|EMMC|UFS|GDDR|VRAM|RTX|GTX))/i', $cuerpoLimpio, $m)) {
                        $ram = $normalizarCap($m[1], 'GB');
                    }
                }
                if ($storage === null) {
                    if (preg_match('/\b(128|256|512|1024)\s*GB\s*(?:SSD|NVME|M\.2|HDD|EMMC|UFS|PCIe)\b/i', $cuerpoLimpio, $m)) {
                        $storage = $normalizarCap($m[1], 'GB');
                    } elseif (preg_match('/\b(1|2|4)\s*TB\s*(?:SSD|NVME|M\.2|HDD|PCIe)\b/i', $cuerpoLimpio, $m)) {
                        $storage = $normalizarCap($m[1], 'TB');
                    }
                }
            }
        }

        return [
            'ram' => $ram,
            'storage' => $storage,
        ];
    }

    /**
     * Genera iniciales cortas y sin ambigüedad para un color de variante (usado en partNumber).
     * Ej: "Azul" -> "AZ", "Verde" -> "VD", "Rosa" -> "RS", "Azul Marino" -> "AM".
     */
    public static function obtenerInicialesColorVariante(?string $color): string
    {
        $color = trim((string) $color);
        if ($color === '') {
            return '';
        }

        $ascii = strtoupper(strtr($color, [
            'Á' => 'A',
            'É' => 'E',
            'Í' => 'I',
            'Ó' => 'O',
            'Ú' => 'U',
            'Ñ' => 'N',
            'á' => 'A',
            'é' => 'E',
            'í' => 'I',
            'ó' => 'O',
            'ú' => 'U',
            'ñ' => 'N',
        ]));
        $ascii = trim(preg_replace('/[^A-Z0-9\s]/', ' ', $ascii));
        $ascii = preg_replace('/\s+/', ' ', $ascii);
        if ($ascii === '') {
            return '';
        }

        $palabras = explode(' ', $ascii);
        if (count($palabras) >= 2) {
            $iniciales = '';
            foreach (array_slice($palabras, 0, 3) as $p) {
                if ($p !== '') {
                    $iniciales .= $p[0];
                }
            }
            return $iniciales;
        }

        $mapa = [
            'NEGRO'     => 'NG',
            'BLANCO'    => 'BL',
            'AZUL'      => 'AZ',
            'ROJO'      => 'RJ',
            'ROSA'      => 'RS',
            'ROSADO'    => 'RS',
            'VERDE'     => 'VD',
            'GRIS'      => 'GR',
            'AMARILLO'  => 'AM',
            'NARANJA'   => 'NR',
            'MORADO'    => 'MR',
            'VIOLETA'   => 'VL',
            'LILA'      => 'LL',
            'CELESTE'   => 'CL',
            'TURQUESA'  => 'TQ',
            'DORADO'    => 'DR',
            'PLATEADO'  => 'PL',
            'PLATA'     => 'PL',
            'MARRON'    => 'CF',
            'CAFE'      => 'CF',
            'BEIGE'     => 'BG',
            'CIAN'      => 'CN',
            'CYAN'      => 'CN',
            'MAGENTA'   => 'MG',
            'CORAL'     => 'CR',
            'CREMA'     => 'CM',
            'TITANIO'   => 'TT',
            'BRONCE'    => 'BR',
            'GRAFITO'   => 'GF',
            'COBRE'     => 'CB',
            'SALMON'    => 'SL',
            'FUCSIA'    => 'FC',
            'ESMERALDA' => 'ES',
            'LAVANDA'   => 'LV',
            'PURPURA'   => 'PR',
        ];

        $palabra = $palabras[0];
        if (isset($mapa[$palabra])) {
            return $mapa[$palabra];
        }

        return substr($palabra, 0, 2);
    }

    /**
     * Añade de forma idempotente las iniciales del color al partNumber de una variante hija.
     * Ej: ("TR6955", "Verde") -> "TR6955-VD" (respeta el límite de 50 caracteres).
     */
    public static function formatearPartNumberVarianteColor(string $pn, ?string $color): string
    {
        $pn = trim($pn);
        $iniciales = self::obtenerInicialesColorVariante($color);
        if ($pn === '' || $iniciales === '') {
            return substr($pn, 0, 50);
        }

        $sufijo = '-' . $iniciales;
        if (str_ends_with(strtoupper($pn), $sufijo)) {
            return substr($pn, 0, 50);
        }

        $maxBase = max(10, 50 - strlen($sufijo));
        return rtrim(substr($pn, 0, $maxBase), " -/") . $sufijo;
    }

    /**
     * Formatea de manera idempotente el campo `modelo` de una laptop añadiendo "- RAM/Almacenamiento"
     * respetando el límite de 70 caracteres sin truncar el sufijo.
     */
    public static function formatearModeloSiLaptop(?string $modelo, array $item, ?int $idGrupo = null): ?string
    {
        if ($modelo === null) {
            return null;
        }
        $modelo = trim($modelo);
        if ($modelo === '' || $modelo === '-') {
            return $modelo;
        }

        if (!self::esItemLaptop($item, $idGrupo)) {
            $colorValor = trim((string) ($item['valor_variante'] ?? ''));
            $colorToken = '';
            if ($colorValor === '') {
                $varInfo = DeltronClassifierService::detectarVarianteDeltron($item);
                if (!empty($varInfo['valor'])) {
                    $colorValor = trim((string) $varInfo['valor']);
                    $colorToken = trim((string) ($varInfo['token'] ?? ''));
                }
            }

            if ($colorValor !== '') {
                $colorUpper = mb_strtoupper($colorValor, 'UTF-8');
                $modeloUpper = mb_strtoupper($modelo, 'UTF-8');
                $yaTieneColor = str_contains($modeloUpper, $colorUpper)
                    || ($colorToken !== '' && strlen($colorToken) >= 3 && (bool) preg_match('/(?:^|[\s\-_\/])' . preg_quote(strtoupper($colorToken), '/') . '(?:$|[\s\-_\/])/i', $modelo));

                if (!$yaTieneColor) {
                    $sufijoColor = ' - ' . $colorUpper;
                    $maxBaseColor = max(10, 70 - mb_strlen($sufijoColor));
                    $baseColor = rtrim(mb_substr($modelo, 0, $maxBaseColor), " -/");
                    return $baseColor . $sufijoColor;
                }
            }

            return mb_substr($modelo, 0, 70);
        }

        ['ram' => $ram, 'storage' => $storage] = self::extraerRamYAlmacenamientoLaptop($item);

        $tieneRam = false;
        if ($ram !== null) {
            $ramNum = preg_replace('/GB$/i', '', $ram);
            $tieneRam = (bool) preg_match('/\b' . preg_quote($ramNum, '/') . '\s*GB\b/i', $modelo);
        }

        $tieneStorage = false;
        if ($storage !== null) {
            $stoUnit = str_ends_with(strtoupper($storage), 'TB') ? 'TB' : 'GB';
            $stoNum = preg_replace('/(?:GB|TB)$/i', '', $storage);
            $tieneStorage = (bool) preg_match('/\b' . preg_quote($stoNum, '/') . '\s*' . $stoUnit . '\b/i', $modelo);
        }

        $partes = [];
        if ($ram !== null && !$tieneRam) {
            $partes[] = $ram;
        }
        if ($storage !== null && !$tieneStorage) {
            $partes[] = $storage;
        }

        if (empty($partes)) {
            return mb_substr($modelo, 0, 70);
        }

        $sufijo = ' - ' . implode('/', $partes);
        $maxBase = max(10, 70 - mb_strlen($sufijo));
        $base = rtrim(mb_substr($modelo, 0, $maxBase), " -/");

        return $base . $sufijo;
    }

    /**
     * Extrae el modelo verdadero del fabricante desde la tabla de especificaciones tecnicas (specs_html)
     * o desde el texto de la descripción de Deltron (ej: "- MODELO: ASTRO A10 Gen 2").
     */
    public static function extraerModeloRealDesdeSpecs(?string $html): ?string
    {
        if (empty($html) || trim($html) === '') {
            return null;
        }

        // 1. Buscar en filas de tabla HTML (tr) que contengan celda MODELO
        if (preg_match_all('/<tr[^>]*>(.*?)<\/tr>/is', $html, $rowMatches)) {
            foreach ($rowMatches[1] as $row) {
                if (preg_match('/<(?:td|th)[^>]*>\s*MODELO\s*:?\s*<\/(?:td|th)>/i', $row)) {
                    if (preg_match_all('/<(?:td|th)[^>]*>(.*?)<\/(?:td|th)>/is', $row, $cellMatches)) {
                        $cells = array_map(function ($c) {
                            return trim(strip_tags($c));
                        }, $cellMatches[1]);
                        $lastValid = null;
                        foreach ($cells as $cell) {
                            $cUpper = strtoupper($cell);
                            if (!empty($cell) && $cUpper !== 'MODELO' && $cUpper !== 'MODELO:' && $cUpper !== '-' && $cUpper !== 'N/A') {
                                $lastValid = $cell;
                            }
                        }
                        if ($lastValid && strlen($lastValid) <= 100) {
                            return self::stripEmojis($lastValid);
                        }
                    }
                }
            }
        }

        // 2. Fallback de texto plano (admite viñetas como "- MODELO: XXX", "• MODELO: XXX", etc.)
        if (preg_match('/(?:^|[\r\n\-\*•\t])\s*MODELO\s*:\s*([^\r\n<\[]+)/i', strip_tags($html), $m)) {
            $val = trim($m[1]);
            $vUpper = strtoupper($val);
            if (!empty($val) && $vUpper !== 'MODELO' && $vUpper !== '-' && $vUpper !== 'N/A' && strlen($val) <= 100) {
                return self::stripEmojis($val);
            }
        }

        return null;
    }

    /**
     * Obtiene el titulo comercial limpio a partir de description_small o el segmento antes de [@@@]
     */
    public static function obtenerTituloComercialDeltron(array $item): string
    {
        // 1. Probar description_small
        $descSmall = trim(self::stripEmojis($item['description_small'] ?? ''));
        $descSmall = strip_tags(str_replace(['&nbsp;', '&amp;', '&quot;'], [' ', '&', '"'], $descSmall));
        $descSmall = preg_replace('/[ \t]+/', ' ', $descSmall);
        if (!empty($descSmall) && mb_strlen($descSmall) > 5) {
            return trim($descSmall);
        }

        // 2. Probar segmento antes de [@@@] en description_large
        $descLarge = $item['description_large'] ?? '';
        if (!empty($descLarge) && str_contains($descLarge, '[@@@]')) {
            $parts = explode('[@@@]', $descLarge);
            $t = trim(self::stripEmojis($parts[0] ?? ''));
            $t = strip_tags(str_replace(['&nbsp;', '&amp;', '&quot;'], [' ', '&', '"'], $t));
            $t = preg_replace('/[ \t]+/', ' ', $t);
            if (!empty($t) && mb_strlen($t) > 5) {
                return trim($t);
            }
        }

        // 3. Fallback al nombre de facturacion
        $name = trim(self::stripEmojis($item['name'] ?? ''));
        return !empty($name) ? $name : 'Producto Deltron';
    }

    /**
     * Normaliza los textos de garantia de Deltron a los valores estandar de Unike Store
     */
    public static function normalizarGarantiaDeltron(?string $warranty): string
    {
        if (empty($warranty) || trim($warranty) === '') {
            return '12 meses';
        }

        $wUpper = strtoupper(trim(self::stripEmojis($warranty)));

        if (str_contains($wUpper, '36 MESES') || str_contains($wUpper, '3 ANOS') || str_contains($wUpper, '3 AÃ‘OS') || str_contains($wUpper, '3 A')) {
            return '36 meses';
        }
        if (str_contains($wUpper, '24 MESES') || str_contains($wUpper, '2 ANOS') || str_contains($wUpper, '2 AÃ‘OS')) {
            return '24 meses';
        }
        if (str_contains($wUpper, '12 MESES') || str_contains($wUpper, '1 ANO') || str_contains($wUpper, '1 AÃ‘O')) {
            return '12 meses';
        }
        if (str_contains($wUpper, '6 MESES')) {
            return '6 meses';
        }
        if (str_contains($wUpper, '3 MESES')) {
            return '3 meses';
        }
        if (str_contains($wUpper, 'NO APLICA') || str_contains($wUpper, 'NO TIENE')) {
            return 'No tiene';
        }

        return '12 meses';
    }

    /**
     * Devuelve la URL CDN oficial de Deltron para la imagen principal de un producto segun su SKU.
     */
    public static function obtenerUrlCdnDeltron(string $sku): ?string
    {
        $skuClean = strtolower(trim($sku));
        if (strlen($skuClean) < 4) {
            return null;
        }
        $p1 = substr($skuClean, 0, 2);
        $p2 = substr($skuClean, 2, 2);
        return "https://imagenes.deltron.com.pe/images/productos/on-line/items/large/{$p1}/{$p2}/{$skuClean}.jpg";
    }

    /**
     * Extrae las URLs reales de imágenes (con timestamp o rutas nuevas del CDN) directamente
     * desde la ficha web pública de Deltron (producto_v2.php) cuando el snapshot/API no las incluye.
     *
     * @return array{listado: ?string, carrusel: array<int, string>}
     */
    public static function extraerImagenesDesdeWebDeltron(string $sku): array
    {
        $skuUpper = strtoupper(trim($sku));
        $skuLower = strtolower($skuUpper);
        if (strlen($skuLower) < 4) {
            return ['listado' => null, 'carrusel' => []];
        }

        $urlsEncontradas = [];
        $endpoints = [
            "https://www.deltron.com.pe/modulos/productos/items/producto_v2.php?item_number=" . urlencode($skuUpper),
            "https://www.deltron.com.pe/modulos/productos/items/post/mostrar_imagenes_item.php?item_number=" . urlencode($skuUpper),
        ];

        $headers = [
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
            'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'Referer' => 'https://www.deltron.com.pe/',
        ];

        $cookieFile = storage_path('app/deltron_cookie.txt');
        if (is_file($cookieFile)) {
            $cookieStr = trim((string) @file_get_contents($cookieFile));
            if ($cookieStr !== '') {
                $headers['Cookie'] = $cookieStr;
            }
        }

        foreach ($endpoints as $endpoint) {
            try {
                $resp = \Illuminate\Support\Facades\Http::withoutVerifying()
                    ->connectTimeout(4)
                    ->timeout(8)
                    ->withHeaders($headers)
                    ->get($endpoint);

                if (!$resp->successful()) {
                    continue;
                }

                $html = str_replace('\/', '/', $resp->body());

                // Capturar URLs absolutas o relativas hacia imágenes de productos en Deltron
                if (preg_match_all('/(?:https?:\/\/(?:imagenes|www)\.deltron\.com\.pe)?\/images\/productos\/[^\s"\'<>()]+?\.(?:jpg|jpeg|png|webp)/i', $html, $matches)) {
                    foreach ($matches[0] as $rawUrl) {
                        $u = trim($rawUrl);
                        if (str_starts_with($u, '/')) {
                            $u = 'https://imagenes.deltron.com.pe' . $u;
                        }
                        $uLower = strtolower($u);
                        if (
                            str_contains($uLower, 'blanco.jpg') ||
                            str_contains($uLower, 'noimagen') ||
                            str_contains($uLower, 'sin_imagen')
                        ) {
                            continue;
                        }

                        // Asegurar que la imagen corresponda al SKU o esté en la carpeta de items
                        if (!str_contains($uLower, $skuLower) && !str_contains($uLower, '/items/')) {
                            continue;
                        }

                        // Normalizar miniaturas (small/medium/thumbs) a resolución large
                        $uLarge = preg_replace('/\/items\/(?:small|medium|thumbs|thumb|mini)\//i', '/items/large/', $u);
                        if (!in_array($uLarge, $urlsEncontradas, true)) {
                            $urlsEncontradas[] = $uLarge;
                        }
                    }
                }

                if (!empty($urlsEncontradas)) {
                    break;
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        return [
            'listado' => $urlsEncontradas[0] ?? null,
            'carrusel' => $urlsEncontradas,
        ];
    }

    /**
     * Obtiene la ruta física destino para guardar las imágenes de productos,
     * adaptándose automáticamente a entorno local (storage/productos) o producción (public_html/images/productos).
     */
    public static function getDestinationPathProductos(): string
    {
        if (app()->environment('local')) {
            $localPath = public_path('storage/productos');
            if (!is_dir($localPath)) {
                @mkdir($localPath, 0755, true);
            }
            return $localPath;
        }

        $baseDir = dirname(base_path());
        $prodPath = $baseDir . '/public_html/images/productos';
        if (is_dir($prodPath) || is_dir($baseDir . '/public_html/images')) {
            if (!is_dir($prodPath)) {
                @mkdir($prodPath, 0755, true);
            }
            return $prodPath;
        }

        $fallback = public_path('storage/productos');
        if (!is_dir($fallback)) {
            @mkdir($fallback, 0755, true);
        }
        return $fallback;
    }

    /**
     * Limpia sufijos regionales o de empaque frecuentes en Part Numbers tecnológicos:
     * -AL (América Latina, común en tintas y consumibles Epson: T555320-AL -> T555320)
     * -LA, -PE, -US, -ES, -BR
     * #ABM, #AC8, #AK8 (sufijos regionales de HP: DM8V2LA#ABM -> DM8V2LA)
     * /A, /B, /LL (Apple: MYD82LL/A -> MYD82LL)
     */
    public static function limpiarSufijoPartNumber(?string $pn): string
    {
        if (empty($pn)) {
            return '';
        }
        $pn = trim($pn);
        return preg_replace('/(-AL|-LA|-PE|-US|-ES|-BR|#ABM|#AC8|#AK8|\/[A-Z0-9]+)$/i', '', $pn);
    }

    /**
     * Extrae códigos Part Number referenciados en bloques de texto o especificaciones
     * (por ejemplo: "*P/N: T555320-AL", "Part Number: FQC-10553", etc.)
     */
    public static function extraerPartNumbersDesdeTexto(?string $texto): array
    {
        if (empty($texto)) {
            return [];
        }
        preg_match_all('/(?:P\/N|PART\s*NUMBER)\s*[:=]\s*([A-Za-z0-9\-#\/]+)/i', $texto, $matches);
        if (empty($matches[1])) {
            return [];
        }
        $pns = [];
        foreach ($matches[1] as $m) {
            $mTrim = trim($m);
            if (!empty($mTrim) && strlen($mTrim) >= 3 && strtoupper($mTrim) !== 'NO' && strtoupper($mTrim) !== 'NA') {
                $pns[] = $mTrim;
            }
        }
        return array_unique($pns);
    }
}
