<?php

namespace App\Services\Deltron\Categories\Cat01_Laptops;

use App\Services\Deltron\Categories\AbstractCategorySpecMapper;

class LaptopsCategoryMapper extends AbstractCategorySpecMapper
{
    public const CATEGORIA_ID = 1;
    public const CATEGORIA_NOMBRE = 'Laptops';

    public const GRUPO_LAPTOP_GAMER       = 1;
    public const GRUPO_LAPTOP_EMPRESARIAL = 2;
    public const GRUPO_LAPTOP_HOGAR       = 3;
    public const GRUPO_COOLER_LAPTOP      = 4;
    public const GRUPO_FUNDAS_LAPTOP      = 5;
    public const GRUPO_LAPIZ_TACTIL       = 6;
    public const GRUPO_CARGADORES_LAPTOP  = 69;
    public const GRUPO_REPUESTOS_LAPTOP   = 92;
    public const GRUPO_BATERIA_LAPTOP     = 101;

    public function getCategoriaId(): int
    {
        return self::CATEGORIA_ID;
    }

    public function getCategoriaNombre(): string
    {
        return self::CATEGORIA_NOMBRE;
    }

    public function getGruposIds(): array
    {
        return [
            self::GRUPO_LAPTOP_GAMER,
            self::GRUPO_LAPTOP_EMPRESARIAL,
            self::GRUPO_LAPTOP_HOGAR,
            self::GRUPO_COOLER_LAPTOP,
            self::GRUPO_FUNDAS_LAPTOP,
            self::GRUPO_LAPIZ_TACTIL,
            self::GRUPO_CARGADORES_LAPTOP,
            self::GRUPO_REPUESTOS_LAPTOP,
            self::GRUPO_BATERIA_LAPTOP,
        ];
    }

    public function classifyEarly(array $context): ?int
    {
        $catDeltron = $context['catDeltron'] ?? '';
        $subDeltron = $context['subDeltron'] ?? '';
        $titulo     = $context['titulo'] ?? '';
        $name       = $context['name'] ?? '';

        // Soportes, bases y stands para laptops (incluso si Deltron los lista en "Accesorios Misceláneos")
        if (
            !str_contains($catDeltron, 'MONITOR') &&
            !str_contains($titulo, 'MONITOR') &&
            (str_contains($titulo, 'SOPORTE') || str_contains($titulo, 'STAND') || str_contains($titulo, 'BASE PARA')) &&
            (str_contains($titulo, 'LAPTOP') || str_contains($titulo, 'NOTEBOOK'))
        ) {
            return self::GRUPO_COOLER_LAPTOP;
        }

        if (
            str_contains($catDeltron, 'NOTEBOOK , ACCESORIOS') ||
            str_contains($catDeltron, 'ACCESORIOS DE NOTEBOOK') ||
            str_contains($catDeltron, 'ACCESORIOS NOTEBOOK') ||
            str_contains($subDeltron, 'NOTEBOOK, ACCESORIOS') ||
            str_contains($subDeltron, 'ACCESORIOS NOTEBOOK') ||
            str_contains($subDeltron, 'NOTEBOOK, ACC')
        ) {
            $fuenteAcc = $titulo . ' ' . $name;

            // 1. Mousepads / Alfombrillas que Deltron lista en "NOTEBOOK, ACCESORIOS DE"
            if (
                str_contains($fuenteAcc, 'MOUSEPAD') ||
                str_contains($fuenteAcc, 'MOUSE PAD') ||
                str_contains($fuenteAcc, 'TECLADO PAD') ||
                str_contains($fuenteAcc, 'ALFOMBRILLA')
            ) {
                return 31; // Alfombrillas (Perifericos)
            }

            // 2. Extensores de pantalla / Monitores portátiles para laptop
            if (
                str_contains($fuenteAcc, 'EXTENSOR DE PANTALLA') ||
                str_contains($fuenteAcc, 'EXTENSOR DE MONITOR') ||
                str_contains($fuenteAcc, 'MONITOR PORTATIL') ||
                str_contains($fuenteAcc, 'MONITOR PORTÁTIL')
            ) {
                return 82; // Monitor Portátil (Monitores)
            }

            // 3. Hubs, Docks y Estaciones de acoplamiento
            if (
                str_contains($fuenteAcc, 'HUB') ||
                str_contains($fuenteAcc, 'MULTIPUERTO') ||
                str_contains($fuenteAcc, 'DOCK') ||
                str_contains($fuenteAcc, 'ESTACION DE ACOPLAMIENTO') ||
                str_contains($fuenteAcc, 'ESTACIÓN DE ACOPLAMIENTO') ||
                str_contains($fuenteAcc, 'ESTACION DE CONEXION') ||
                str_contains($fuenteAcc, 'ESTACIÓN DE CONEXIÓN') ||
                str_contains($fuenteAcc, 'CONCENTRADOR DE PUERTOS') ||
                (str_contains($fuenteAcc, 'ADAPTADOR') && str_contains($fuenteAcc, 'HDMI') && (str_contains($fuenteAcc, 'RJ45') || str_contains($fuenteAcc, 'LAN')))
            ) {
                return 87; // Multipuertos (Cables)
            }

            // 4. Cargadores y adaptadores de corriente/poder de laptop (no confundir con adaptadores de video/red)
            $esAdaptadorCorriente = str_contains($fuenteAcc, 'CARGADOR') ||
                str_contains($subDeltron, 'CARGADOR') ||
                str_contains($fuenteAcc, 'POWER ADAPTER') ||
                str_contains($fuenteAcc, 'AC ADAPTER') ||
                str_contains($fuenteAcc, 'ADAPTADOR DE PODER') ||
                str_contains($fuenteAcc, 'ADAPTADOR DE CORRIENTE') ||
                ((str_contains($fuenteAcc, 'ADAPTADOR') || str_contains($fuenteAcc, 'ADAPTER')) && (bool) preg_match('/\b\d{2,3}\s*W\b/i', $fuenteAcc));

            if ($esAdaptadorCorriente) {
                return self::GRUPO_CARGADORES_LAPTOP;
            }

            // 5. Coolers y soportes para laptop
            if (
                str_contains($fuenteAcc, 'COOLER') ||
                str_contains($fuenteAcc, 'REFRIGERACION') ||
                str_contains($fuenteAcc, 'REFRIGERACIÓN') ||
                str_contains($fuenteAcc, 'PAD DE ENFRIAMIENTO') ||
                str_contains($fuenteAcc, 'STAND') ||
                str_contains($fuenteAcc, 'SOPORTE')
            ) {
                return self::GRUPO_COOLER_LAPTOP;
            }

            // 6. Fundas / Sleeves (dejar que Mochilas y Maletines pasen a PerifericosCategoryMapper)
            if (
                (str_contains($fuenteAcc, 'FUNDA') || str_contains($fuenteAcc, 'SLEEVE')) &&
                !str_contains($fuenteAcc, 'MOCHILA') &&
                !str_contains($fuenteAcc, 'MALETIN') &&
                !str_contains($fuenteAcc, 'MALETÍN')
            ) {
                return self::GRUPO_FUNDAS_LAPTOP;
            }

            // 7. Lápiz táctil / Stylus
            if (str_contains($fuenteAcc, 'LAPIZ') || str_contains($fuenteAcc, 'LÁPIZ') || str_contains($fuenteAcc, 'STYLUS') || preg_match('/\bPEN\b/i', $fuenteAcc)) {
                return self::GRUPO_LAPIZ_TACTIL;
            }

            // 8. Baterías de laptop
            if (str_contains($fuenteAcc, 'BATERIA') || str_contains($fuenteAcc, 'BATERÍA') || str_contains($fuenteAcc, 'BATTERY')) {
                return self::GRUPO_BATERIA_LAPTOP;
            }

            // 9. Mochilas y Maletines dentro de accesorios de notebook
            if (str_contains($fuenteAcc, 'MALETIN') || str_contains($fuenteAcc, 'MALETÍN') || str_contains($fuenteAcc, 'MALETA') || str_contains($fuenteAcc, 'BRIEFCASE')) {
                return 36; // Maletas (Perifericos)
            }
            if (str_contains($fuenteAcc, 'MOCHILA') || str_contains($fuenteAcc, 'BACKPACK') || str_contains($subDeltron, 'MOCHILA')) {
                return 35; // Mochilas (Perifericos)
            }

            // 10. Adaptadores de video o red dentro de accesorios de notebook
            if (str_contains($fuenteAcc, 'ADAPTADOR')) {
                if (str_contains($fuenteAcc, 'HDMI') || str_contains($fuenteAcc, 'VGA') || str_contains($fuenteAcc, 'DISPLAYPORT')) {
                    return 74; // Adaptador de Video (Cables)
                }
                if (str_contains($fuenteAcc, 'RJ45') || str_contains($fuenteAcc, 'ETHERNET') || str_contains($fuenteAcc, 'RED') || str_contains($fuenteAcc, 'GIGABIT')) {
                    return 72; // Adaptador de Red (Cables)
                }
                return 68; // Cables de datos (Cables)
            }

            return self::GRUPO_REPUESTOS_LAPTOP;
        }

        return null;
    }

    public function classify(array $context): ?int
    {
        $catDeltron = $context['catDeltron'] ?? '';
        $subDeltron = $context['subDeltron'] ?? '';
        $titulo     = $context['titulo'] ?? '';
        $name       = $context['name'] ?? '';
        $sku        = strtoupper($context['item']['sku'] ?? '');

        // 1. Candado estricto: NUNCA clasificar componentes de PC (Cases, Placas, GPUs), monitores,
        // periféricos, audio, consolas o redes como Laptops, aunque contengan palabras como Gaming, TUF, ROG o Legion.
        $esOtraCategoria = (
            str_contains($catDeltron, 'ACCESORIO') ||
            str_contains($subDeltron, 'ACCESORIO') ||
            str_contains($catDeltron, 'CASES') ||
            str_contains($subDeltron, 'CASES') ||
            str_contains($catDeltron, 'MOTHERBOARD') ||
            str_contains($catDeltron, 'PLACAS BASE') ||
            str_contains($subDeltron, 'MB SOCKET') ||
            str_contains($catDeltron, 'TARJETAS DE VIDEO') ||
            str_contains($catDeltron, 'DISPOSITIVOS DE VIDEO') ||
            str_contains($catDeltron, 'MONITOR') ||
            str_contains($subDeltron, 'MONITOR') ||
            str_contains($catDeltron, 'COMPUTADORAS DESKTOP') ||
            str_contains($catDeltron, 'AUDIO') ||
            str_contains($catDeltron, 'TECLADO') ||
            str_contains($catDeltron, 'MOUSE') ||
            str_contains($catDeltron, 'ROUTER') ||
            str_contains($catDeltron, 'SWITCH') ||
            str_contains($catDeltron, 'IMPRESORA') ||
            str_contains($catDeltron, 'CONSOLAS') ||
            str_contains($catDeltron, 'ENERGIA RENOVABLE') ||
            str_contains($catDeltron, 'MEMORIAS RAM') ||
            str_contains($catDeltron, 'DISCOS DUROS') ||
            str_contains($catDeltron, 'DISCO SOLIDO') ||
            str_contains($catDeltron, 'CPU') ||
            str_contains($catDeltron, 'MICROPROCESADOR') ||
            str_contains($catDeltron, 'FAN COOLER') ||
            str_starts_with($sku, 'CS') || // Cases
            str_starts_with($sku, 'MB') || // Motherboards
            str_starts_with($sku, 'VD') || // Video
            str_starts_with($sku, 'MO') || // Monitores
            str_starts_with($sku, 'PC') || // Desktop PC
            str_starts_with($sku, 'MM') || // Multimedia / Audio
            str_starts_with($sku, 'KB') || // Teclados
            str_starts_with($sku, 'MS') || // Mouse
            str_starts_with($sku, 'RT') || // Routers
            str_starts_with($sku, 'SW') || // Switches
            str_starts_with($sku, 'PR') || // Impresoras
            str_starts_with($sku, 'CP') || // CPUs
            str_starts_with($titulo, 'CASE ') ||
            str_starts_with($titulo, 'CASE DEL TIPO') ||
            str_starts_with($titulo, 'COMPUTADORA ') ||
            str_starts_with($titulo, 'MONITOR ') ||
            str_starts_with($titulo, 'MOTHERBOARD ') ||
            str_starts_with($titulo, 'MAINBOARD ') ||
            str_starts_with($titulo, 'PLACA ') ||
            str_starts_with($titulo, 'TARJETA DE VIDEO ') ||
            str_starts_with($titulo, 'TECLADO ') ||
            str_starts_with($titulo, 'MOUSE ') ||
            str_starts_with($titulo, 'AURICULAR') ||
            str_starts_with($titulo, 'AUDIFONO') ||
            str_starts_with($titulo, 'CONSOLA ') ||
            str_starts_with($titulo, 'ESTACION DE ENERGIA') ||
            str_contains($titulo, 'OPEN-FRAME') ||
            str_contains($titulo, 'MID-TOWER') ||
            str_contains($titulo, 'MINI-TOWER') ||
            str_contains($titulo, 'FULL-TOWER') ||
            str_contains($titulo, 'GABINETE') ||
            str_contains($titulo, 'CHASSIS')
        );

        if ($esOtraCategoria) {
            return null;
        }

        $esLaptop = (
            str_contains($catDeltron, 'NOTEBOOK') ||
            str_contains($catDeltron, 'PORTATIL') ||
            str_contains($catDeltron, 'LAPTOP') ||
            str_contains($subDeltron, 'NOTEBOOK') ||
            str_contains($subDeltron, 'PORTATIL') ||
            str_contains($subDeltron, 'LAPTOP') ||
            str_contains($titulo, 'LAPTOP') ||
            str_contains($titulo, 'NOTEBOOK') ||
            str_contains($titulo, 'MACBOOK') ||
            str_contains($titulo, 'CHROMEBOOK') ||
            str_starts_with($titulo, 'NB ') ||
            str_starts_with($name, 'NB ') ||
            str_starts_with($sku, 'NB') ||
            preg_match('/\b(ELITEBOOK|THINKPAD|PROBOOK|LATITUDE|EXPERTBOOK|IDEAPAD|VIVOBOOK|ZENBOOK|YOGA|ASPIRE|SWIFT|PAVILION|ENVY|SPECTRE|OMEN|VICTUS|LOQ|LEGION|PREDATOR|NITRO|VOSTRO|MACBOOK|ZEPHYRUS|STRIX|FLOW)\b/i', $titulo . ' ' . $name)
        );

        if (!$esLaptop) {
            return null;
        }

        $fuente = $titulo . ' ' . $subDeltron . ' ' . $name;

        if (
            str_contains($fuente, 'GAMER') ||
            str_contains($fuente, 'GAMING') ||
            str_contains($fuente, 'RTX') ||
            str_contains($fuente, 'LOQ') ||
            str_contains($fuente, 'VICTUS') ||
            str_contains($fuente, 'TUF') ||
            str_contains($fuente, 'ROG') ||
            str_contains($fuente, 'PREDATOR') ||
            str_contains($fuente, 'NITRO') ||
            str_contains($fuente, 'LEGION') ||
            str_contains($fuente, 'OMEN') ||
            str_contains($fuente, 'KATANA') ||
            str_contains($fuente, 'CYBORG') ||
            str_contains($fuente, 'SWORD') ||
            str_contains($fuente, 'RAIDER') ||
            str_contains($fuente, 'STRIX') ||
            str_contains($fuente, 'ZEPHYRUS') ||
            str_contains($fuente, 'HELIOS') ||
            preg_match('/\b(GTX\s*\d{4}|RTX\s*\d{4})\b/i', $fuente)
        ) {
            return self::GRUPO_LAPTOP_GAMER;
        }

        if (
            str_contains($fuente, 'THINKPAD') ||
            str_contains($fuente, 'PROBOOK') ||
            str_contains($fuente, 'LATITUDE') ||
            str_contains($fuente, 'EXPERTBOOK') ||
            str_contains($fuente, 'ELITEBOOK') ||
            str_contains($fuente, 'VOSTRO') ||
            str_contains($fuente, 'PRECISION') ||
            str_contains($fuente, 'ZBOOK') ||
            str_contains($fuente, 'THINKBOOK') ||
            str_contains($fuente, 'WORKSTATION') ||
            str_contains($fuente, 'EMPRESARIAL') ||
            str_contains($fuente, 'CORPORATIV')
        ) {
            return self::GRUPO_LAPTOP_EMPRESARIAL;
        }

        return self::GRUPO_LAPTOP_HOGAR;
    }

    public function getAllowedCaracteristicasForGrupo(int $idGrupo): array
    {
        if (in_array($idGrupo, [self::GRUPO_LAPTOP_GAMER, self::GRUPO_LAPTOP_EMPRESARIAL, self::GRUPO_LAPTOP_HOGAR], true)) {
            return [
                1,
                2,
                3,
                4,
                5,
                6,
                7,
                8,
                9,
                10,
                11,
                12,
                13,
                14,
                15,
                16,
                17,
                18,
                21,
                25,
                29,
                37,
                51,
                52,
                63,
                67,
                90,
                91,
            ];
        }

        return [9, 10, 11, 12, 13, 14, 26, 27, 42, 51, 52, 53, 63, 72, 85, 91, 101];
    }

    public function enrichAndNormalizeSpecs(
        int $idGrupo,
        array $specsMapeadas,
        array $rawSpecs,
        string $textoCompleto,
        array $sugerenciasPorChar = []
    ): array {
        if (!in_array($idGrupo, [self::GRUPO_LAPTOP_GAMER, self::GRUPO_LAPTOP_EMPRESARIAL, self::GRUPO_LAPTOP_HOGAR], true)) {
            return $this->enrichAccesorioLaptopSpecs($idGrupo, $specsMapeadas, $rawSpecs, $textoCompleto);
        }

        $textoAnalisis = $textoCompleto . "\n" . implode("\n", array_map(
            fn($k, $v) => "{$k}: {$v}",
            array_keys($rawSpecs),
            array_values($rawSpecs)
        ));

        // 1. Procesador (4) - Normalizar a las sugerencias oficiales del catálogo (Core i5, CORE ULTRA 7, Ryzen 7, etc.)
        $procRaw = (string) ($specsMapeadas[4] ?? ($rawSpecs['PROCESADOR'] ?? ''));
        $procResuelto = $this->resolveProcesador($procRaw, $textoAnalisis, $sugerenciasPorChar[4] ?? []);
        if ($procResuelto !== '') {
            $specsMapeadas[4] = $procResuelto;
        } else {
            unset($specsMapeadas[4]);
        }

        // 2. Núcleos (90)
        $specsMapeadas[90] = $this->resolveNucleos(
            $specsMapeadas[90] ?? ($rawSpecs['NÚCLEOS'] ?? ($rawSpecs['NUMERO DE NUCLEOS'] ?? '')),
            trim($procRaw . ' ' . ($specsMapeadas[4] ?? '')),
            $textoAnalisis
        );

        // 3. Pulgadas (2)
        $specsMapeadas[2] = $this->resolvePulgadas($specsMapeadas[2] ?? ($rawSpecs['PULGADAS'] ?? ($rawSpecs['TAMAÑO DE PANTALLA'] ?? '')), $textoAnalisis);

        // 4. Memoria RAM (5)
        $specsMapeadas[5] = $this->resolveMemoriaRam($specsMapeadas[5] ?? ($rawSpecs['MEMORIA RAM'] ?? ($rawSpecs['RAM'] ?? '')), $textoAnalisis);

        // 5. Almacenamiento (6)
        $specsMapeadas[6] = $this->resolveAlmacenamiento($specsMapeadas[6] ?? ($rawSpecs['ALMACENAMIENTO'] ?? ($rawSpecs['DISCO DURO'] ?? '')), $textoAnalisis);

        // 6. Resolución (3)
        $specsMapeadas[3] = $this->resolveResolucion($specsMapeadas[3] ?? ($rawSpecs['RESOLUCIÓN'] ?? ($rawSpecs['RESOLUCION'] ?? '')), $textoAnalisis);

        // 7. Sistema Operativo (15)
        $specsMapeadas[15] = $this->resolveSistemaOperativo($specsMapeadas[15] ?? ($rawSpecs['SISTEMA OPERATIVO'] ?? ''), $textoAnalisis);

        // 8. Gráficos (7)
        $specsMapeadas[7] = $this->resolveGraficos($specsMapeadas[7] ?? ($rawSpecs['GRAFICOS'] ?? ($rawSpecs['TARJETA DE VIDEO'] ?? '')), $idGrupo, $specsMapeadas[4], $textoAnalisis);

        // 9. Hz (1) - Solo si existe información real de tasa de refresco; si no, no llenar
        $hzResuelto = $this->resolveHz($specsMapeadas[1] ?? ($rawSpecs['TASA DE REFRESCO'] ?? ''), $idGrupo, $textoAnalisis);
        if ($hzResuelto !== null) {
            $specsMapeadas[1] = $hzResuelto;
        } else {
            unset($specsMapeadas[1]);
        }

        // 10. Color (14)
        $specsMapeadas[14] = $this->resolveColorLaptop($specsMapeadas[14] ?? ($rawSpecs['COLOR'] ?? ''), $textoAnalisis);

        // 11. Segmento (91)
        $specsMapeadas[91] = match ($idGrupo) {
            self::GRUPO_LAPTOP_GAMER       => 'Gamer',
            self::GRUPO_LAPTOP_EMPRESARIAL => 'Productividad',
            default                        => 'Estudiante',
        };

        // 12. Idioma (25)
        if (empty($specsMapeadas[25])) {
            $specsMapeadas[25] = (preg_match('/\b(INGLES|INGLÉS|ENGLISH|US\s+LAYOUT)\b/i', $textoAnalisis) && !preg_match('/\b(ESPAÑOL|ESPANOL|SPANISH|LATINO)\b/i', $textoAnalisis))
                ? 'Inglés' : 'Español';
        }

        // 12b. Teclado (8) - Solo idioma, iluminado y numérico (ej: ESPAÑOL, ILUMINADO Y NUMERICO / ESPAÑOL E ILUMINADO / ESPAÑOL Y NUMERICO / ESPAÑOL)
        $specsMapeadas[8] = $this->resolveTeclado(
            (string) ($specsMapeadas[8] ?? ''),
            $rawSpecs,
            (string) ($specsMapeadas[25] ?? ''),
            $textoAnalisis
        );

        // 13. Panel (21)
        if (empty($specsMapeadas[21])) {
            if (preg_match('/\bOLED\b/i', $textoAnalisis)) {
                $specsMapeadas[21] = 'OLED';
            } elseif (preg_match('/\b(WVA|VA)\b/i', $textoAnalisis)) {
                $specsMapeadas[21] = 'VA';
            } else {
                $specsMapeadas[21] = 'IPS';
            }
        }

        // 14. Batería (16)
        if (empty($specsMapeadas[16])) {
            if (preg_match('/\b(\d{1,2}\s*CELDAS?(?:\s*,\s*\d{2,3}\s*WH)?|\d{2,3}\s*WH)\b/i', $textoAnalisis, $mBat)) {
                $specsMapeadas[16] = ucwords(strtolower(trim($mBat[1])));
            } else {
                $specsMapeadas[16] = ($idGrupo === self::GRUPO_LAPTOP_GAMER) ? '4 Celdas 70WH' : '3 Celdas 41WH';
            }
        }

        // 15. Micrófono / Webcam (67)
        if (empty($specsMapeadas[67])) {
            $specsMapeadas[67] = 'Integrado con cámara web';
        }

        // 16. Led (69) - No aplica a laptops (la retroiluminación se gestiona en Teclado id=8)
        unset($specsMapeadas[69]);

        // 17. Dimensiones y peso
        return $this->ensureDimensionesYPesoLaptop($idGrupo, $specsMapeadas, $rawSpecs, $textoAnalisis);
    }

    protected function resolveProcesador(string $procActual, string $textoAnalisis, array $sugerencias = []): string
    {
        $fuentes = [
            trim(preg_replace('/\x{00A0}+/u', ' ', $procActual) ?? $procActual),
            trim(preg_replace('/\x{00A0}+/u', ' ', $textoAnalisis) ?? $textoAnalisis),
        ];

        $matchSugerencia = static function (string $canonico) use ($sugerencias): string {
            foreach ($sugerencias as $sug) {
                if (strcasecmp(trim((string) $sug), $canonico) === 0) {
                    return trim((string) $sug);
                }
            }
            return $canonico;
        };

        foreach ($fuentes as $fuente) {
            if ($fuente === '' || preg_match('/^(N\/A|VARIOS|NO)$/i', $fuente)) {
                continue;
            }

            // 1. Coincidencia exacta directa con sugerencia oficial
            foreach ($sugerencias as $sug) {
                if (strcasecmp(trim((string) $sug), $fuente) === 0) {
                    return trim((string) $sug);
                }
            }

            // 2. Intel Core Ultra 5 / 7 / 9
            if (preg_match('/\bCORE\s+ULTRA\s+([579])\b/i', $fuente, $m)) {
                return $matchSugerencia('CORE ULTRA ' . $m[1]);
            }
            if (preg_match('/\bULTRA\s+([579])\s+\d{3}[A-Z]*\b/i', $fuente, $m)) {
                return $matchSugerencia('CORE ULTRA ' . $m[1]);
            }

            // 3. Intel Core i3 / i5 / i7 / i9
            if (preg_match('/\b(?:INTEL\s+)?CORE\s+I([3579])\b/i', $fuente, $m)) {
                return $matchSugerencia('Core i' . $m[1]);
            }
            if (preg_match('/\bI([3579])[\s-]\d{4,5}[A-Z]*\b/i', $fuente, $m)) {
                return $matchSugerencia('Core i' . $m[1]);
            }

            // 4. Intel Core Series 1 / 2 sin "i" (ej: INTEL CORE 5 210H, CORE 7 150U, Core 7)
            if (preg_match('/\b(?:INTEL\s+)?CORE\s+([3579])\b/i', $fuente, $m)) {
                return $matchSugerencia('Core i' . $m[1]);
            }

            // 5. AMD Ryzen 3 / 5 / 7 / 9 (incluye Ryzen AI 5/7/9 y Ryzen AI Max+)
            if (preg_match('/\bRYZEN(?:\s+AI)?\s+([3579])\b/i', $fuente, $m)) {
                return $matchSugerencia('Ryzen ' . $m[1]);
            }
            if (preg_match('/\bRYZEN\s+AI\s+MAX\+?\b/i', $fuente)) {
                return $matchSugerencia('Ryzen 9');
            }

            // 6. Otros procesadores de la lista principal
            if (preg_match('/\bATHLON\b/i', $fuente)) {
                return $matchSugerencia('AMD Athlon');
            }
            if (preg_match('/\bCELERON\b/i', $fuente)) {
                return $matchSugerencia('Intel Celeron');
            }
            if (preg_match('/\bPENTIUM\b/i', $fuente)) {
                return $matchSugerencia('Intel Pentium');
            }
            if (preg_match('/\bATOM\b/i', $fuente)) {
                return $matchSugerencia('Intel ATOM');
            }

            // 7. Apple Silicon (si no está en sugerencias)
            if (preg_match('/\b(APPLE\s+M[1234](?:\s+(?:PRO|MAX))?)\b/i', $fuente, $m)) {
                return ucwords(strtolower(trim($m[1])));
            }
        }

        return '';
    }

    protected function resolveNucleos(string $coresActual, string $procesador, string $textoAnalisis): string
    {
        if (preg_match('/\b(\d{1,2})\b/', $coresActual, $m)) {
            return $m[1];
        }
        if (preg_match('/\b(\d{1,2})\s*(?:NÚCLEOS|NUCLEOS|CORES|C)\b/i', $textoAnalisis, $m)) {
            return $m[1];
        }

        $procUpper = strtoupper($procesador);
        if (str_contains($procUpper, '14900') || str_contains($procUpper, '13900')) return '24';
        if (str_contains($procUpper, '14700')) return '20';
        if (str_contains($procUpper, '13700') || str_contains($procUpper, '12700') || str_contains($procUpper, 'ULTRA 7')) return '16';
        if (str_contains($procUpper, '13600') || str_contains($procUpper, 'ULTRA 5')) return '14';
        if (str_contains($procUpper, '13500') || str_contains($procUpper, '12500')) return '12';
        if (str_contains($procUpper, '12450') || str_contains($procUpper, '13420') || str_contains($procUpper, '1235U') || str_contains($procUpper, '1335U')) return '10';
        if (str_contains($procUpper, 'RYZEN 7') || str_contains($procUpper, 'I7')) return '8';
        if (str_contains($procUpper, 'RYZEN 5') || str_contains($procUpper, '1215U')) return '6';
        if (str_contains($procUpper, 'RYZEN 3') || str_contains($procUpper, 'I3') || str_contains($procUpper, 'N100')) return '4';

        return '8';
    }

    protected function resolvePulgadas(string $pulgActual, string $textoAnalisis): string
    {
        $p = $this->extractPulgadas($pulgActual . ' ' . $textoAnalisis);
        return $p ?? '15.6"';
    }

    protected function resolveMemoriaRam(string $ramActual, string $textoAnalisis): string
    {
        if (trim($ramActual) !== '') {
            $r = $this->extractMemoriaRam($ramActual);
            if ($r !== null) {
                return $r;
            }
        }

        if (preg_match('/\[MEMORIA[^\]]*\](.*?)(?:\n\s*\[|\z)/si', $textoAnalisis, $mBlk)) {
            if (preg_match('/^[ \t]*-[ \t]*CAPACIDAD[ \t]*:[ \t]*([^\r\n]+)/mi', $mBlk[1], $mCap)) {
                $r = $this->extractMemoriaRam($mCap[1]);
                if ($r !== null) {
                    return $r;
                }
            }
        }

        $primeraLinea = trim(strtok($textoAnalisis, "\r\n") ?: '');
        if ($primeraLinea !== '') {
            $r = $this->extractMemoriaRam($primeraLinea);
            if ($r !== null) {
                return $r;
            }
        }

        return $this->extractMemoriaRam($textoAnalisis) ?? '16 GB';
    }

    protected function resolveAlmacenamiento(string $almActual, string $textoAnalisis): string
    {
        if (trim($almActual) !== '') {
            $a = $this->extractAlmacenamiento($almActual);
            if ($a !== null) {
                return $a;
            }
        }

        if (preg_match('/\[ALMACENAMIENTO[^\]]*\](.*?)(?:\n\s*\[|\z)/si', $textoAnalisis, $mBlk)) {
            if (preg_match('/^[ \t]*-[ \t]*CAPACIDAD[ \t]*:[ \t]*([^\r\n]+)/mi', $mBlk[1], $mCap)) {
                $a = $this->extractAlmacenamiento($mCap[1]);
                if ($a !== null) {
                    return $a;
                }
            }
        }

        $primeraLinea = trim(strtok($textoAnalisis, "\r\n") ?: '');
        if ($primeraLinea !== '') {
            $a = $this->extractAlmacenamiento($primeraLinea);
            if ($a !== null) {
                return $a;
            }
        }

        return $this->extractAlmacenamiento($textoAnalisis) ?? '512 GB';
    }

    protected function resolveResolucion(string $resActual, string $textoAnalisis): string
    {
        $res = $this->extractResolucion($resActual . ' ' . $textoAnalisis);
        return $res ?? '1920 x 1080';
    }

    protected function resolveSistemaOperativo(string $soActual, string $textoAnalisis): string
    {
        $partesPrioritarias = [];
        if (trim($soActual) !== '') {
            $partesPrioritarias[] = trim($soActual);
        }
        if (preg_match('/\[SISTEMA\s+OPERATIVO\](.*?)(?:\n\s*\[|\z)/si', $textoAnalisis, $mBloqueSo)) {
            $partesPrioritarias[] = $mBloqueSo[1];
        }
        if (preg_match_all('/(?:SISTEMA\s+OPERATIVO|VERSION\s+DE\s+SO)[^\n]{0,140}/iu', $textoAnalisis, $mLinesSo)) {
            $partesPrioritarias[] = implode("\n", $mLinesSo[0]);
        }

        $fuentePrioritaria = trim(implode("\n", $partesPrioritarias));
        $fuentes = array_values(array_filter([$fuentePrioritaria, $textoAnalisis], fn($f) => trim($f) !== ''));

        foreach ($fuentes as $fuente) {
            // Mac OS: solo equipos Apple/Mac reales (evita falso positivo con "almacenamiento")
            if (
                preg_match('/\b(?:mac\s*os(?:\s*x)?|macbook)\b/iu', $fuente)
                || (
                    preg_match('/\bapple\b/iu', $fuente)
                    && !preg_match('/\b(?:windows|win\s*1[01]|lenovo|hp|asus|acer|msi|dell|advance|gigabyte)\b/iu', $textoAnalisis)
                )
            ) {
                return 'Mac OS';
            }

            // Sin SO / Free DOS (evita falsos positivos con "dos unidades" o "FreeSync")
            if (preg_match('/\b(?:no\s+incluye\s+sistema\s+operativo|sin\s+sistema\s+operativo|sin\s+so|free\s*dos(?:\s*[\d\.]+)?|ms[\s-]*dos|no\s+os)\b/iu', $fuente)) {
                return 'Free DOS';
            }

            if (preg_match('/\b(?:windows|win)\s*11\s*pro\b/iu', $fuente)) {
                return 'Windows 11 Pro';
            }
            if (preg_match('/\b(?:windows|win)\s*11(?:\s*home)?\b/iu', $fuente)) {
                return 'Windows 11 Home';
            }
            if (preg_match('/\b(?:windows|win)\s*10\b/iu', $fuente)) {
                return 'Windows 10';
            }
            if (preg_match('/\b(?:linux|ubuntu|fedora|debian|endless\s*os)\b/iu', $fuente)) {
                return 'Linux';
            }
            if (preg_match('/\bchrome\s*os\b/iu', $fuente)) {
                return 'Chrome OS';
            }
        }

        return 'Windows 11 Home';
    }

    protected function resolveGraficos(string $gpuActual, int $idGrupo, string $procesador, string $textoAnalisis): string
    {
        $fuente = $gpuActual . ' ' . $textoAnalisis;
        if (preg_match('/\b(RTX\s*\d{4}(?:\s*(?:TI|SUPER))?(?:\s*\d{1,2}\s*GB)?)\b/i', $fuente, $mGpu)) {
            return 'NVIDIA GeForce ' . strtoupper(trim($mGpu[1]));
        }
        if (preg_match('/\b(GTX\s*\d{4}(?:\s*(?:TI|SUPER))?(?:\s*\d{1,2}\s*GB)?)\b/i', $fuente, $mGpu)) {
            return 'NVIDIA GeForce ' . strtoupper(trim($mGpu[1]));
        }
        if (preg_match('/\b(RADEON\s*RX\s*\d{4}[A-Z]*(?:\s*\d{1,2}\s*GB)?)\b/i', $fuente, $mGpu)) {
            return 'AMD ' . ucwords(strtolower(trim($mGpu[1])));
        }
        if ($idGrupo === self::GRUPO_LAPTOP_GAMER) {
            return 'NVIDIA GeForce RTX 3050 6GB';
        }
        if (stripos($procesador, 'Ryzen') !== false || stripos($fuente, 'Radeon') !== false) {
            return 'AMD Radeon Graphics';
        }
        return 'Intel Iris Xe Graphics';
    }

    protected function resolveHz(string $hzActual, int $idGrupo, string $textoAnalisis): ?string
    {
        if (trim($hzActual) !== '') {
            $hz = $this->extractHz($hzActual);
            if ($hz !== null) {
                return $hz;
            }
        }
        return $this->extractHz($textoAnalisis);
    }

    protected function resolveColorLaptop(string $rawColor, string $textoAnalisis): string
    {
        $fuente = mb_strtolower($rawColor . ' ' . $textoAnalisis);
        if (str_contains($fuente, 'platead') || str_contains($fuente, 'silver') || str_contains($fuente, 'plata')) return 'Plateado';
        if (str_contains($fuente, 'negro') || str_contains($fuente, 'black')) return 'Negro';
        if (str_contains($fuente, 'azul') || str_contains($fuente, 'blue')) return 'Azul';
        if (str_contains($fuente, 'blanco') || str_contains($fuente, 'white')) return 'Blanco';
        if (str_contains($fuente, 'dorad') || str_contains($fuente, 'gold')) return 'Dorado';
        return 'Gris';
    }

    protected function resolveTeclado(string $tecladoActual, array $rawSpecs, string $idiomaResuelto, string $textoAnalisis): string
    {
        $detectarIdiomaEnTexto = static function (string $txt): ?string {
            $txt = trim($txt);
            if ($txt === '') {
                return null;
            }
            $esIngles = (bool) preg_match('/(?:TECLADO|\b)(?:INGL[EÉ]S|ENGLISH|US\s*LAYOUT|AMERICANO)\b/iu', $txt);
            $esEspanol = (bool) preg_match('/(?:(?:TECLADO|\b)(?:ESPAÑOL|ESPANOL|SPANISH|LATINO)\b|\(LA\))/iu', $txt);

            if ($esIngles && !$esEspanol) {
                return 'INGLES';
            }
            if ($esEspanol) {
                return 'ESPAÑOL';
            }
            return null;
        };

        $candidatosIdioma = [
            (string) ($rawSpecs['IDIOMA DE TECLADO'] ?? ''),
            (string) ($rawSpecs['IDIOMA DEL TECLADO'] ?? ''),
            $tecladoActual,
            (string) ($rawSpecs['TECLADO'] ?? ''),
            (string) ($rawSpecs['TIPO DE TECLADO'] ?? ''),
        ];

        if (preg_match('/IDIOMA\s+DE\s+TECLADO[^\n]{0,60}/iu', $textoAnalisis, $mIdiomaTec)) {
            $candidatosIdioma[] = $mIdiomaTec[0];
        }
        if (preg_match_all('/TECLADO[^\n]{0,120}/iu', $textoAnalisis, $mTecLines)) {
            foreach ($mTecLines[0] as $tecLine) {
                $candidatosIdioma[] = $tecLine;
            }
        }

        $idioma = null;
        foreach ($candidatosIdioma as $cand) {
            $idioma = $detectarIdiomaEnTexto($cand);
            if ($idioma !== null) {
                break;
            }
        }

        if ($idioma === null) {
            $idioma = (stripos($idiomaResuelto, 'ingl') !== false) ? 'INGLES' : 'ESPAÑOL';
        }

        $tecladoRaw = trim(implode(' ', array_filter([
            $tecladoActual,
            (string) ($rawSpecs['TECLADO'] ?? ''),
            (string) ($rawSpecs['TIPO DE TECLADO'] ?? ''),
        ])));
        $fuenteNumerico = $tecladoRaw . "\n" . $textoAnalisis;

        $esNumerico = false;
        if (!preg_match('/\b(?:SIN|NO)\s+(?:TECLADO\s+)?(?:NUM[EÉ]RIC[OA]|NUMPAD|NUMBER\s*PAD|NUM[\s-]?KEY|PAD\s+NUM[EÉ]RIC[OA])\b/iu', $fuenteNumerico)) {
            if (
                preg_match('/\b(?:TECLADO\s+NUM[EÉ]RIC[OA]|PAD\s+NUM[EÉ]RIC[OA]|NUMPAD|NUMBER\s*PAD|NUM[\s-]?KEY|NUMERIC\s+KEYPAD)\b/iu', $fuenteNumerico)
                || ($tecladoRaw !== '' && preg_match('/\bNUM[EÉ]RIC[OA]\b/iu', $tecladoRaw))
            ) {
                $esNumerico = true;
            }
        }

        // Detección de iluminación / retroiluminación exclusivamente en contexto de teclado (evita pantallas LED BACKLIT)
        $iluminadoParts = [];
        if ($tecladoRaw !== '') {
            $iluminadoParts[] = $tecladoRaw;
        }
        if (preg_match_all('/(?:(?:(?:NO|SIN|NON)[\s-]*)?(?:BACKLIT|RETROILUMINAD\w*|ILUMINAD\w*|RGB)\s+(?:DE\s+)?(?:TECLADO|KEYBOARD)|(?:TECLADO|KEYBOARD)[^\n]{0,140})/iu', $textoAnalisis, $mIlumLines)) {
            foreach ($mIlumLines[0] as $ilumLine) {
                $iluminadoParts[] = $ilumLine;
            }
        }

        $retroSiExplicito = false;
        foreach (['RETROILUMINACIÓN', 'RETROILUMINACION', 'ILUMINACIÓN', 'ILUMINACION'] as $kRetro) {
            $valRetro = trim((string) ($rawSpecs[$kRetro] ?? ''));
            if ($valRetro === '') {
                continue;
            }
            if (preg_match('/^(?:SI|S[IÍ]|YES)$/iu', $valRetro)) {
                $retroSiExplicito = true;
                $iluminadoParts[] = 'RETROILUMINADO';
            } elseif (preg_match('/\b(?:NO|SIN|NONE|N\/A)\b/iu', $valRetro)) {
                $iluminadoParts[] = 'NO RETROILUMINADO';
            } else {
                $iluminadoParts[] = 'RETROILUMINADO ' . $valRetro;
            }
        }

        $fuenteIluminado = implode("\n", $iluminadoParts);
        $esIluminado = false;
        if (!preg_match('/\b(?:NO|SIN|NON)[\s-]*(?:RETRO\s*ILUMINAD[OA]?|RETRO\s*ILUMINACI[OÓ]N|ILUMINAD[OA]?|ILUMINACI[OÓ]N|BACKLIT|RGB)\b/iu', $fuenteIluminado)) {
            if (
                $retroSiExplicito
                || preg_match('/\b(?:RETRO\s*ILUMINAD[OA]?|RETRO\s*ILUMINACI[OÓ]N|ILUMINAD[OA]?|BACKLIT|RGB)\b/iu', $fuenteIluminado)
            ) {
                $esIluminado = true;
            }
        }

        if ($esIluminado && $esNumerico) {
            return $idioma . ', ILUMINADO Y NUMERICO';
        }
        if ($esIluminado) {
            return $idioma . ' E ILUMINADO';
        }
        if ($esNumerico) {
            return $idioma . ' Y NUMERICO';
        }

        return $idioma;
    }

    protected function ensureDimensionesYPesoLaptop(int $idGrupo, array $specs, array $rawSpecs, string $textoAnalisis): array
    {
        foreach ([11, 12, 13] as $idDim) {
            if (!empty($specs[$idDim])) {
                $val = (string) $specs[$idDim];
                if (preg_match('/([\d\.]+)\s*mm/i', $val, $mMm)) {
                    $specs[$idDim] = round(floatval($mMm[1]) / 10, 2) . ' cm';
                } elseif (preg_match('/([\d\.]+)/', $val, $mNum)) {
                    $num = floatval($mNum[1]);
                    if ($num > 70) $num = round($num / 10, 2);
                    $specs[$idDim] = $num . ' cm';
                }
            }
        }

        if (!empty($specs[10])) {
            $pesoVal = (string) $specs[10];
            if (preg_match('/([\d\.]+)\s*(g|gr|gramos)\b/i', $pesoVal, $mGr)) {
                $specs[10] = (string) round(floatval($mGr[1]) / 1000, 3);
            } elseif (preg_match('/([\d\.]+)/', $pesoVal, $mP)) {
                $numP = floatval($mP[1]);
                if ($numP > 100) $numP = round($numP / 1000, 3);
                if ($numP > 0) $specs[10] = (string) $numP;
            }
        }

        $defaults = match ($idGrupo) {
            self::GRUPO_LAPTOP_GAMER       => [11 => '2.5 cm', 12 => '26 cm', 13 => '36 cm', 10 => '2.3'],
            self::GRUPO_LAPTOP_EMPRESARIAL => [11 => '1.9 cm', 12 => '23 cm', 13 => '32.5 cm', 10 => '1.5'],
            default                        => [11 => '2 cm',   12 => '24 cm', 13 => '35.9 cm', 10 => '1.75'],
        };

        foreach ($defaults as $idCar => $defVal) {
            if (empty($specs[$idCar]) || trim((string) $specs[$idCar]) === '0') {
                $specs[$idCar] = $defVal;
            }
        }

        return $specs;
    }

    protected function enrichAccesorioLaptopSpecs(int $idGrupo, array $specs, array $rawSpecs, string $textoAnalisis): array
    {
        if (empty($specs[14])) $specs[14] = 'Negro';
        if (empty($specs[11])) $specs[11] = '4 cm';
        if (empty($specs[12])) $specs[12] = '26 cm';
        if (empty($specs[13])) $specs[13] = '36 cm';
        if (empty($specs[10])) $specs[10] = '0.4';

        if ($idGrupo === self::GRUPO_CARGADORES_LAPTOP && empty($specs[42])) {
            $w = $this->extractWatts($textoAnalisis);
            if ($w) $specs[42] = $w;
        }

        return $specs;
    }
}
