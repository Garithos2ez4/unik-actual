<?php

namespace App\Services\LaptopSeguimiento;

use App\Models\Inventario\LaptopSeguimiento;
use App\Models\Usuarios\Usuario;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Importador histórico del archivo maestro Libro11.xlsx hacia laptop_seguimientos.
 */
class Libro11Importer
{
    public function __construct(
        protected LaptopSeguimientoCatalogoService $catalogo
    ) {}

    public function importar(?string $filePath = null, bool $limpiarAntes = true): array
    {
        $path = $filePath ?: storage_path('Libro11.xlsx');
        if (!file_exists($path)) {
            throw new \RuntimeException("No se encontró el archivo Excel en: {$path}");
        }

        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(false);
        $book = $reader->load($path);
        $sheet = $book->getActiveSheet();
        $maxRow = $sheet->getHighestDataRow();

        $marcasCfg = config('laptop_seguimiento.marcas', []);
        $usuariosMap = Usuario::pluck('idUser', 'user')
            ->mapWithKeys(fn ($id, $name) => [strtoupper(trim($name)) => (int) $id])
            ->toArray();

        $indiceProductos = [];
        $this->catalogo->buscarProductoVinculado(null, null, $indiceProductos);

        $marcaActual = 'ACER';
        $idMarcaActual = $marcasCfg['ACER']['idMarca'] ?? 5;
        $plataformaActual = 'INTEL CORE';
        $gamaActual = 'core i5 / CORE 5 / ultra 5';

        $importados = 0;
        $vinculados = 0;
        $noEncontrados = [];
        $orden = 1;

        DB::beginTransaction();
        try {
            if ($limpiarAntes) {
                LaptopSeguimiento::query()->delete();
            }

            for ($r = 3; $r <= $maxRow; $r++) {
                $colA = trim((string) $sheet->getCell("A{$r}")->getValue());
                $colB = trim((string) $sheet->getCell("B{$r}")->getValue());
                $colC = trim((string) $sheet->getCell("C{$r}")->getValue());
                $colD = trim((string) $sheet->getCell("D{$r}")->getValue());
                $colE = trim((string) $sheet->getCell("E{$r}")->getValue());
                $colF = trim((string) $sheet->getCell("F{$r}")->getValue());
                $colG = trim((string) $sheet->getCell("G{$r}")->getValue());
                $colH = trim((string) $sheet->getCell("H{$r}")->getValue());
                $colI = trim((string) $sheet->getCell("I{$r}")->getValue());
                $colJ = trim((string) $sheet->getCell("J{$r}")->getValue());
                $colK = trim((string) $sheet->getCell("K{$r}")->getValue());
                $colLRaw = $sheet->getCell("L{$r}")->getValue();
                $colM = trim((string) $sheet->getCell("M{$r}")->getValue());
                $colN = trim((string) $sheet->getCell("N{$r}")->getValue());
                $colO = trim((string) $sheet->getCell("O{$r}")->getValue());
                $colP = trim((string) $sheet->getCell("P{$r}")->getValue());
                $colQ = trim((string) $sheet->getCell("Q{$r}")->getValue());
                $colR = trim((string) $sheet->getCell("R{$r}")->getValue());

                if ($colB === '' && $colF === '' && $colJ === '') {
                    continue;
                }

                $fillType = $sheet->getStyle("B{$r}")->getFill()->getFillType();
                $rgb = $fillType === 'none' ? 'NONE' : strtoupper($sheet->getStyle("B{$r}")->getFill()->getStartColor()->getRGB());
                $bUpper = strtoupper($colB);

                if ($rgb === '0070C0' || (isset($marcasCfg[$bUpper]) && $colF === '' && $colJ === '')) {
                    foreach (array_keys($marcasCfg) as $mKey) {
                        if (str_contains($bUpper, $mKey)) {
                            $marcaActual = $mKey;
                            $idMarcaActual = $marcasCfg[$mKey]['idMarca'];
                            break;
                        }
                    }
                    continue;
                }

                if ($rgb === '00B0F0' || (in_array($bUpper, ['INTEL CORE', 'AMD RYZEN', 'AMD'], true) && $colF === '' && $colJ === '')) {
                    $plataformaActual = str_contains($bUpper, 'AMD') || str_contains($bUpper, 'RYZEN') ? 'AMD RYZEN' : 'INTEL CORE';
                    continue;
                }

                if ($rgb === 'F705E3' || ($colF === '' && $colJ === '' && $colC === '' && $colO === '' && $colP === '')) {
                    $gamaActual = $this->catalogo->detectarGama($colB, $colB);
                    $plataformaActual = $this->catalogo->detectarPlataformaCpu($colB, $gamaActual);
                    continue;
                }

                $estadoFila = match ($rgb) {
                    '66FF33' => 'CON_STOCK',
                    'FF0000' => 'AGOTADO',
                    'FFC000' => 'EN_TRANSITO',
                    '7030A0' => 'DESHABILITADA',
                    default  => strtoupper($colK) === 'PAUSADA' ? 'PAUSADA' : 'NORMAL',
                };

                $fechaRevision = null;
                if ($colLRaw !== null && $colLRaw !== '' && trim((string) $colLRaw) !== '') {
                    if (is_numeric($colLRaw) && (float) $colLRaw > 20000) {
                        try {
                            $fechaRevision = Carbon::instance(ExcelDate::excelToDateTimeObject((float) $colLRaw))->format('Y-m-d');
                        } catch (\Throwable $e) {
                            $fechaRevision = null;
                        }
                    } else {
                        try {
                            $fechaRevision = Carbon::parse((string) $colLRaw)->format('Y-m-d');
                        } catch (\Throwable $e) {
                            $fechaRevision = null;
                        }
                    }
                }

                $proveedoresData = [
                    40 => $this->catalogo->normalizarCeldaProveedor($colM),
                    59 => $this->catalogo->normalizarCeldaProveedor($colN),
                    48 => $this->catalogo->normalizarCeldaProveedor($colO),
                    22 => $this->catalogo->normalizarCeldaProveedor($colP),
                ];

                $cuentasMlData = $this->catalogo->parsearCuentasMl($colR);

                $oculto = strtoupper($colA) === 'VER OCULTOS';
                $respTexto = $oculto ? null : ($colA !== '' ? $colA : null);
                $idUser = null;
                if ($respTexto && isset($usuariosMap[strtoupper($respTexto)])) {
                    $idUser = $usuariosMap[strtoupper($respTexto)];
                }

                $idProducto = $this->catalogo->buscarProductoVinculado($colJ, $colB, $indiceProductos);

                $gamaFila = $this->catalogo->detectarGama($colF, $gamaActual);
                $platFila = $this->catalogo->detectarPlataformaCpu($colF, $gamaFila);

                $seg = LaptopSeguimiento::create([
                    'idProducto'        => $idProducto,
                    'idMarca'           => $idMarcaActual,
                    'marca_nombre'      => $marcaActual,
                    'plataforma_cpu'    => $platFila ?: $plataformaActual,
                    'gama'              => $gamaFila,
                    'idUser'            => $idUser,
                    'responsable_texto' => $respTexto,
                    'modelo'            => $colB,
                    'serie'             => $colC ?: null,
                    'tamano'            => $colD ?: null,
                    'frecuencia'        => $colE ?: null,
                    'procesador'        => $colF ?: null,
                    'ram'               => $colG ?: null,
                    'disco'             => $colH ?: null,
                    'video'             => $colI ?: null,
                    'part_number'       => $colJ ?: null,
                    'stock_texto'       => $colK ?: null,
                    'stock_unik'        => $colQ ?: null,
                    'fecha_revision'    => $fechaRevision,
                    'estado_fila'       => $estadoFila,
                    'proveedores_data'  => $proveedoresData,
                    'cuentas_ml_data'   => $cuentasMlData,
                    'oculto'            => $oculto,
                    'orden'             => $orden++,
                ]);

                $importados++;
                if ($idProducto) {
                    $vinculados++;
                    $this->catalogo->sincronizarConInventarioProveedor($seg);
                } else {
                    $noEncontrados[] = [
                        'idLaptopSeguimiento' => $seg->idLaptopSeguimiento,
                        'marca'               => $marcaActual,
                        'modelo'              => $colB,
                        'part_number'         => $colJ,
                        'procesador'          => $colF,
                    ];
                }
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return [
            'importados'     => $importados,
            'vinculados'     => $vinculados,
            'no_encontrados' => $noEncontrados,
        ];
    }
}
