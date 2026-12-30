<?php

namespace App\Services;

use App\Models\Inventario\LaptopSeguimiento;
use App\Services\LaptopSeguimiento\AlcostoImporter;
use App\Services\LaptopSeguimiento\AsiaPdfImporter;
use App\Services\LaptopSeguimiento\CuadImporter;
use App\Services\LaptopSeguimiento\DmPdfImporter;
use App\Services\LaptopSeguimiento\LaptopSeguimientoCatalogoService;
use App\Services\LaptopSeguimiento\LaptopSeguimientoTableroService;
use App\Services\LaptopSeguimiento\Libro11Importer;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Orquestador / Fachada de Seguimiento de Laptops.
 * Delega la lógica especializada a los módulos en `app/Services/LaptopSeguimiento/`.
 */
class LaptopSeguimientoService
{
    protected LaptopSeguimientoCatalogoService $catalogo;
    protected LaptopSeguimientoTableroService $tablero;
    protected Libro11Importer $libro11;
    protected AlcostoImporter $alcosto;
    protected AsiaPdfImporter $asia;
    protected CuadImporter $cuad;
    protected DmPdfImporter $dm;

    public function __construct(
        ?LaptopSeguimientoCatalogoService $catalogo = null,
        ?LaptopSeguimientoTableroService $tablero = null,
        ?Libro11Importer $libro11 = null,
        ?AlcostoImporter $alcosto = null,
        ?AsiaPdfImporter $asia = null,
        ?CuadImporter $cuad = null,
        ?DmPdfImporter $dm = null
    ) {
        $this->catalogo = $catalogo ?? new LaptopSeguimientoCatalogoService();
        $this->tablero  = $tablero ?? new LaptopSeguimientoTableroService($this->catalogo);
        $this->libro11  = $libro11 ?? new Libro11Importer($this->catalogo);
        $this->alcosto  = $alcosto ?? new AlcostoImporter($this->catalogo);
        $this->asia     = $asia ?? new AsiaPdfImporter($this->catalogo);
        $this->cuad     = $cuad ?? new CuadImporter($this->catalogo);
        $this->dm       = $dm ?? new DmPdfImporter($this->catalogo);
    }

    // --- Catálogo, normalización y especificaciones ---

    public function detectarPlataformaCpu(?string $procesador, ?string $gama = null): string
    {
        return $this->catalogo->detectarPlataformaCpu($procesador, $gama);
    }

    public function detectarGama(?string $procesador, ?string $gamaActual = null): string
    {
        return $this->catalogo->detectarGama($procesador, $gamaActual);
    }

    public function normalizarCeldaProveedor(?string $raw): array
    {
        return $this->catalogo->normalizarCeldaProveedor($raw);
    }

    public function parsearCuentasMl(?string $raw): array
    {
        return $this->catalogo->parsearCuentasMl($raw);
    }

    public function tieneProveedorSoloIngles(array $provs): bool
    {
        return $this->catalogo->tieneProveedorSoloIngles($provs);
    }

    public function esLaptopIngles(LaptopSeguimiento $item): bool
    {
        return $this->catalogo->esLaptopIngles($item);
    }

    public function buscarProductoVinculado(?string $partNumber, ?string $modelo, array &$indiceProductos = []): ?int
    {
        return $this->catalogo->buscarProductoVinculado($partNumber, $modelo, $indiceProductos);
    }

    public function obtenerSugerenciasFrecuencia(): array
    {
        return $this->catalogo->obtenerSugerenciasFrecuencia();
    }

    public function obtenerFrecuenciaProducto(int $idProducto): ?string
    {
        return $this->catalogo->obtenerFrecuenciaProducto($idProducto);
    }

    public function sincronizarFrecuenciasDesdeProductos(): int
    {
        return $this->catalogo->sincronizarFrecuenciasDesdeProductos();
    }

    public function obtenerSugerenciasTamano(): array
    {
        return $this->catalogo->obtenerSugerenciasTamano();
    }

    public function obtenerTamanoProducto(int $idProducto): ?string
    {
        return $this->catalogo->obtenerTamanoProducto($idProducto);
    }

    public function sincronizarTamanosDesdeProductos(): int
    {
        return $this->catalogo->sincronizarTamanosDesdeProductos();
    }

    public function obtenerEspecificacionProducto(int $idProducto, int $idCaracteristica, array $nombres = []): ?string
    {
        return $this->catalogo->obtenerEspecificacionProducto($idProducto, $idCaracteristica, $nombres);
    }

    public function obtenerSugerenciasRam(): array
    {
        return $this->catalogo->obtenerSugerenciasRam();
    }

    public function obtenerSugerenciasDisco(): array
    {
        return $this->catalogo->obtenerSugerenciasDisco();
    }

    public function obtenerSugerenciasVideo(): array
    {
        return $this->catalogo->obtenerSugerenciasVideo();
    }

    public function sincronizarSpecsHardwareDesdeProductos(): array
    {
        return $this->catalogo->sincronizarSpecsHardwareDesdeProductos();
    }

    public function sincronizarConInventarioProveedor(LaptopSeguimiento $seg): void
    {
        $this->catalogo->sincronizarConInventarioProveedor($seg);
    }

    // --- Tablero, exportación y Mercado Libre ---

    public function obtenerTableroAgrupado(array $filtros = []): array
    {
        return $this->tablero->obtenerTableroAgrupado($filtros);
    }

    public function exportarExcel(array $filtros = []): Spreadsheet
    {
        return $this->tablero->exportarExcel($filtros);
    }

    public function obtenerMlItemId(LaptopSeguimiento $seg, int $idCuenta): ?string
    {
        return $this->tablero->obtenerMlItemId($seg, $idCuenta);
    }

    public function sincronizarEstadoMercadoLibre(LaptopSeguimiento $seg, int $idCuenta, bool $activar): array
    {
        return $this->tablero->sincronizarEstadoMercadoLibre($seg, $idCuenta, $activar);
    }

    // --- Importadores de proveedores ---

    public function importarDesdeExcel(?string $filePath = null, bool $limpiarAntes = true): array
    {
        return $this->libro11->importar($filePath, $limpiarAntes);
    }

    public function importarListaAlcosto(string $filePath, array $options = []): array
    {
        return $this->alcosto->importarDesdeArchivo($filePath, $options);
    }

    public function importarListaAlcostoDesdeFilas(array $rows, array $options = []): array
    {
        return $this->alcosto->importarDesdeFilas($rows, $options);
    }

    public function importarListaAsiaDesdeTexto(array $paginasTexto, array $options = []): array
    {
        return $this->asia->importarDesdeTexto($paginasTexto, $options);
    }

    public function importarListaCuadDesdeFilas(array $rows, array $options = []): array
    {
        return $this->cuad->importarDesdeFilas($rows, $options);
    }

    public function importarListaDmDesdeTexto(array $paginasTexto, array $options = []): array
    {
        return $this->dm->importarDesdeTexto($paginasTexto, $options);
    }
}
