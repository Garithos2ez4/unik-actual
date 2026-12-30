<?php

namespace App\Services\LaptopSeguimiento;

use App\Models\Catalogo\Publicacion;
use App\Models\Inventario\LaptopSeguimiento;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * Consulta agrupada del tablero, exportación Excel y sincronización con Mercado Libre.
 */
class LaptopSeguimientoTableroService
{
    public function __construct(
        protected LaptopSeguimientoCatalogoService $catalogo
    ) {}

    public function obtenerTableroAgrupado(array $filtros = []): array
    {
        $query = LaptopSeguimiento::with(['usuario', 'producto.DetalleProducto']);

        if (empty($filtros['mostrar_ocultos'])) {
            $query->where('oculto', false);
        }

        if (!empty($filtros['marca'])) {
            $query->where('marca_nombre', strtoupper($filtros['marca']));
        }

        if (!empty($filtros['gama'])) {
            $query->where('gama', $filtros['gama']);
        }

        if (!empty($filtros['estado'])) {
            $query->where('estado_fila', $filtros['estado']);
        } else {
            $query->where(function ($q) {
                $q->whereNull('estado_fila')
                  ->orWhere('estado_fila', '!=', 'DESHABILITADA');
            });
        }

        if (!empty($filtros['responsable'])) {
            $resp = strtoupper(trim($filtros['responsable']));
            $query->where(function ($q) use ($resp) {
                $q->whereRaw('UPPER(responsable_texto) = ?', [$resp])
                  ->orWhere('idUser', (int) $resp);
            });
        }

        if (!empty($filtros['solo_vencidos'])) {
            $query->whereNotNull('fecha_revision')
                  ->whereDate('fecha_revision', '<', now()->toDateString());
        }

        if (!empty($filtros['vinculo'])) {
            if ($filtros['vinculo'] === 'vinculados') {
                $query->whereNotNull('idProducto');
            } elseif ($filtros['vinculo'] === 'sin_vincular') {
                $query->whereNull('idProducto');
            }
        }

        if (!empty($filtros['q'])) {
            $q = trim($filtros['q']);
            $query->where(function ($sub) use ($q) {
                $sub->where('modelo', 'LIKE', "%{$q}%")
                    ->orWhere('part_number', 'LIKE', "%{$q}%")
                    ->orWhere('serie', 'LIKE', "%{$q}%")
                    ->orWhere('procesador', 'LIKE', "%{$q}%")
                    ->orWhere('video', 'LIKE', "%{$q}%")
                    ->orWhere('proveedores_data', 'LIKE', "%{$q}%");
            });
        }

        $items = $query->orderBy('orden')->orderBy('idLaptopSeguimiento')->get();

        if (!empty($filtros['teclado'])) {
            if ($filtros['teclado'] === 'ingles') {
                $items = $items->filter(fn (LaptopSeguimiento $item) => $this->catalogo->esLaptopIngles($item))->values();
            } elseif ($filtros['teclado'] === 'espanol') {
                $items = $items->filter(fn (LaptopSeguimiento $item) => !$this->catalogo->esLaptopIngles($item))->values();
            }
        }

        if (!empty($filtros['idProveedor'])) {
            $idProv = (int) $filtros['idProveedor'];
            $items = $items->filter(function (LaptopSeguimiento $item) use ($idProv) {
                $celda = $item->proveedores_data[$idProv] ?? $item->proveedores_data[(string) $idProv] ?? null;
                return $celda && !empty($celda['valor']);
            })->values();
        }

        if (!empty($filtros['idCuentaPlataforma'])) {
            $idCta = (int) $filtros['idCuentaPlataforma'];
            $items = $items->filter(function (LaptopSeguimiento $item) use ($idCta) {
                $ids = $item->cuentas_ml_data['ids'] ?? [];
                return in_array($idCta, $ids, true);
            })->values();
        }

        $agrupado = [];
        foreach ($items as $item) {
            $m = $item->marca_nombre ?: 'OTRAS';
            $cpu = $item->plataforma_cpu ?: 'INTEL CORE';
            $gama = $item->gama ?: 'core i7 / CORE 7 / ultra 7';
            $agrupado[$m][$cpu][$gama][] = $item;
        }

        $todos = LaptopSeguimiento::with('producto.DetalleProducto')
            ->where('oculto', false)
            ->get([
                'idLaptopSeguimiento', 'idProducto', 'estado_fila', 'fecha_revision', 'proveedores_data', 'responsable_texto'
            ]);

        $hoy = now()->startOfDay();
        $stats = [
            'total'          => $todos->count(),
            'con_stock'      => $todos->where('estado_fila', 'CON_STOCK')->count(),
            'agotados'       => $todos->where('estado_fila', 'AGOTADO')->count(),
            'en_transito'    => $todos->where('estado_fila', 'EN_TRANSITO')->count(),
            'deshabilitadas' => $todos->where('estado_fila', 'DESHABILITADA')->count(),
            'vencidos'       => $todos->filter(fn ($x) => $x->fecha_revision && $x->fecha_revision->lt($hoy))->count(),
            'vinculados'     => $todos->whereNotNull('idProducto')->count(),
            'sin_vincular'   => $todos->whereNull('idProducto')->count(),
            'solo_ingles'    => $todos->filter(fn (LaptopSeguimiento $x) => $this->catalogo->esLaptopIngles($x))->count(),
        ];

        $responsablesDisponibles = $todos->pluck('responsable_texto')
            ->filter()
            ->map(fn ($r) => strtoupper(trim($r)))
            ->unique()
            ->sort()
            ->values();

        return [
            'items'        => $items,
            'agrupado'     => $agrupado,
            'stats'        => $stats,
            'responsables' => $responsablesDisponibles,
        ];
    }

    public function exportarExcel(array $filtros = []): Spreadsheet
    {
        $tablero = $this->obtenerTableroAgrupado($filtros);
        $agrupado = $tablero['agrupado'];

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('LAPTOP ML US');

        $sheet->mergeCells('B1:C1');
        $sheet->setCellValue('B1', 'HAY STOCK EN PROVEEDOR o TIENDA');
        $sheet->getStyle('B1:C1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('66FF33');

        $sheet->mergeCells('E1:H1');
        $sheet->setCellValue('E1', 'AGOTADO EN PROVEEDORES');
        $sheet->getStyle('E1:H1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FF0000');
        $sheet->getStyle('E1:H1')->getFont()->getColor()->setRGB('FFFFFF');

        $sheet->mergeCells('J1:N1');
        $sheet->setCellValue('J1', 'STOCK EN TRANSITO - X LLEGAR A LIMA');
        $sheet->getStyle('J1:N1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFC000');

        $headers = [
            'A' => 'RESP.', 'B' => 'MODELO', 'C' => 'SERIE', 'D' => 'TAMAÑO',
            'E' => 'FRECUENCIA', 'F' => 'PROCESADOR', 'G' => 'RAM', 'H' => 'DISCO',
            'I' => 'VIDEO', 'J' => 'P/N', 'K' => 'STOCK', 'L' => 'FECHA',
            'M' => 'CUAD', 'N' => 'DM', 'O' => 'ALC', 'P' => 'ASIA',
            'Q' => 'unik', 'R' => 'CUENTA ML',
        ];

        foreach ($headers as $col => $text) {
            $sheet->setCellValue("{$col}2", $text);
        }
        $sheet->getStyle('A2:R2')->getFont()->setBold(true);
        $sheet->getStyle('A2:R2')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('D9E1F2');

        $row = 3;
        $hoy = now()->startOfDay();

        foreach ($agrupado as $marca => $plataformas) {
            $sheet->setCellValue("B{$row}", $marca);
            $sheet->setCellValue("M{$row}", 'CUAD');
            $sheet->setCellValue("N{$row}", 'DM');
            $sheet->setCellValue("O{$row}", 'ALC');
            $sheet->setCellValue("P{$row}", 'ASIA');
            $sheet->setCellValue("R{$row}", 'CUENTA ML');
            $sheet->getStyle("B{$row}:R{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('0070C0');
            $sheet->getStyle("B{$row}:R{$row}")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
            $row++;

            foreach ($plataformas as $cpu => $gamas) {
                $sheet->setCellValue("B{$row}", $cpu);
                $sheet->getStyle("B{$row}:R{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('00B0F0');
                $sheet->getStyle("B{$row}:R{$row}")->getFont()->setBold(true);
                $row++;

                foreach ($gamas as $gama => $modelos) {
                    $sheet->setCellValue("B{$row}", $gama);
                    $sheet->getStyle("B{$row}:R{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F705E3');
                    $sheet->getStyle("B{$row}:R{$row}")->getFont()->setBold(true);
                    $row++;

                    /** @var LaptopSeguimiento $item */
                    foreach ($modelos as $item) {
                        $provs = $item->proveedores_data ?? [];
                        $ctas = $item->cuentas_ml_data ?? [];
                        $ctasTexto = !empty($ctas['siglas']) ? implode(' / ', $ctas['siglas']) : ($ctas['raw'] ?? '');

                        $sheet->setCellValue("A{$row}", $item->nombre_responsable);
                        $sheet->setCellValue("B{$row}", $item->modelo);
                        $sheet->setCellValue("C{$row}", $item->serie);
                        $sheet->setCellValue("D{$row}", $item->tamano);
                        $sheet->setCellValue("E{$row}", $item->frecuencia);
                        $sheet->setCellValue("F{$row}", $item->procesador);
                        $sheet->setCellValue("G{$row}", $item->ram);
                        $sheet->setCellValue("H{$row}", $item->disco);
                        $sheet->setCellValue("I{$row}", $item->video);
                        $sheet->setCellValue("J{$row}", $item->part_number);
                        $sheet->setCellValue("K{$row}", $item->stock_texto);
                        $sheet->setCellValue("L{$row}", $item->fecha_revision ? $item->fecha_revision->format('d/m/Y') : '');
                        $sheet->setCellValue("M{$row}", $provs[40]['valor'] ?? ($provs['40']['valor'] ?? ''));
                        $sheet->setCellValue("N{$row}", $provs[59]['valor'] ?? ($provs['59']['valor'] ?? ''));
                        $sheet->setCellValue("O{$row}", $provs[48]['valor'] ?? ($provs['48']['valor'] ?? ''));
                        $sheet->setCellValue("P{$row}", $provs[22]['valor'] ?? ($provs['22']['valor'] ?? ''));
                        $sheet->setCellValue("Q{$row}", $item->stock_unik);
                        $sheet->setCellValue("R{$row}", $ctasTexto);

                        $bgRow = match ($item->estado_fila) {
                            'CON_STOCK'     => '66FF33',
                            'AGOTADO'       => 'FF0000',
                            'EN_TRANSITO'   => 'FFC000',
                            'DESHABILITADA' => '7030A0',
                            default         => $marca === 'ACER' ? 'BFBFBF' : ($marca === 'ASUS' ? 'F6C6AD' : null),
                        };

                        if ($bgRow) {
                            $sheet->getStyle("B{$row}:K{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($bgRow);
                            if (in_array($item->estado_fila, ['AGOTADO', 'DESHABILITADA'], true)) {
                                $sheet->getStyle("B{$row}:K{$row}")->getFont()->getColor()->setRGB('FFFFFF');
                            }
                        }

                        if ($item->fecha_revision && $item->fecha_revision->lt($hoy)) {
                            $sheet->getStyle("L{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFC7CE');
                        }

                        foreach ([40 => 'M', 59 => 'N', 48 => 'O', 22 => 'P'] as $idP => $colP) {
                            $valP = strtoupper((string) ($provs[$idP]['valor'] ?? ($provs[(string) $idP]['valor'] ?? '')));
                            if (str_starts_with($valP, 'PROV')) {
                                $sheet->getStyle("{$colP}{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('000000');
                                $sheet->getStyle("{$colP}{$row}")->getFont()->getColor()->setRGB('FFFFFF');
                            }
                        }

                        $row++;
                    }
                }
            }
        }

        foreach (range('A', 'R') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        return $spreadsheet;
    }

    public function obtenerMlItemId(LaptopSeguimiento $seg, int $idCuenta): ?string
    {
        $cData = $seg->cuentas_ml_data ?? [];
        if (!empty($cData['items'][$idCuenta])) {
            return (string) $cData['items'][$idCuenta];
        }

        if ($seg->idProducto) {
            $sku = Publicacion::where('idProducto', $seg->idProducto)
                ->where('idCuentaPlataforma', $idCuenta)
                ->value('sku');

            if ($sku) {
                $cData['items'][$idCuenta] = (string) $sku;
                $seg->cuentas_ml_data = $cData;
                $seg->save();

                return (string) $sku;
            }
        }

        $q = Publicacion::where('idCuentaPlataforma', $idCuenta);
        $pn = trim((string) $seg->part_number);
        $mod = trim((string) $seg->modelo);

        if (strlen($pn) >= 5 || strlen($mod) >= 5) {
            $q->where(function ($sub) use ($pn, $mod) {
                if (strlen($pn) >= 5) {
                    $sub->where('titulo', 'LIKE', "%{$pn}%");
                }
                if (strlen($mod) >= 5) {
                    $sub->orWhere('titulo', 'LIKE', "%{$mod}%");
                }
            });

            $pub = $q->first();
            if ($pub && !empty($pub->sku)) {
                $cData['items'][$idCuenta] = (string) $pub->sku;
                $seg->cuentas_ml_data = $cData;
                $seg->save();

                return (string) $pub->sku;
            }
        }

        return null;
    }

    public function sincronizarEstadoMercadoLibre(LaptopSeguimiento $seg, int $idCuenta, bool $activar): array
    {
        if (!config('laptop_seguimiento.ml_sync_enabled', true)) {
            return ['ok' => true, 'synced' => false, 'message' => 'Sincronización ML desactivada en configuración.'];
        }

        $cuentasCfg = config('laptop_seguimiento.cuentas_ml', []);
        $cfg = $cuentasCfg[$idCuenta] ?? null;

        if (!$cfg || empty($cfg['seller_id'])) {
            return ['ok' => true, 'synced' => false, 'message' => 'Cuenta ML no encontrada o sin seller_id.'];
        }

        $sellerId = (string) $cfg['seller_id'];
        $statusTarget = $activar ? 'active' : 'paused';
        $itemId = $this->obtenerMlItemId($seg, $idCuenta);

        if (!$itemId) {
            return [
                'ok'      => true,
                'synced'  => false,
                'message' => "Guardado localmente. No se encontró código de publicación (MPE...) para {$cfg['sigla']} en esta laptop.",
            ];
        }

        try {
            /** @var \App\Services\MercadoLibreApiService $mlApi */
            $mlApi = app(\App\Services\MercadoLibreApiService::class);
            $mlApi->updateItemStatus($sellerId, $itemId, $statusTarget);

            $cleanSku = preg_replace('/^MPE/i', '', $itemId);
            Publicacion::where(function ($q) use ($itemId, $cleanSku) {
                $q->where('sku', $itemId)->orWhere('sku', $cleanSku);
            })->where('idCuentaPlataforma', $idCuenta)
              ->update(['estado' => $activar ? 1 : 0]);

            $accionTxt = $activar ? 'reactivada (activa)' : 'pausada (apagada)';

            return [
                'ok'      => true,
                'synced'  => true,
                'status'  => $statusTarget,
                'item_id' => $itemId,
                'message' => "¡Éxito! Publicación {$itemId} {$accionTxt} en Mercado Libre ({$cfg['sigla']}).",
            ];
        } catch (\Throwable $e) {
            Log::warning("Fallo al actualizar publicación en ML ({$itemId}): " . $e->getMessage());

            return [
                'ok'      => true,
                'synced'  => false,
                'item_id' => $itemId,
                'error'   => $e->getMessage(),
                'message' => "Guardado en sistema. Aviso ML ({$cfg['sigla']}): " . $e->getMessage(),
            ];
        }
    }
}
