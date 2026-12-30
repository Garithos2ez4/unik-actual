<!-- Modal: Importar Lista Alcosto.pe (.xlsx / .xls) -->
<div class="modal fade" id="modalImportarAlcosto" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form id="formImportarAlcosto" action="{{ route('laptops.seguimiento.importar-alcosto') }}" method="POST" enctype="multipart/form-data" class="modal-content">
            @csrf
            <input type="hidden" name="alcosto_rows_json" id="inputAlcostoRowsJson" value="">
            <div class="modal-header bg-success text-white py-2">
                <h6 class="modal-title fw-bold"><i class="bi bi-file-earmark-spreadsheet me-1"></i> Importar Lista Alcosto.pe</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">
                    Sube el archivo Excel actualizado de <strong>Alcosto.pe</strong>. El sistema cruzará por <strong>Part Number</strong> o código <code>W0xxxx</code>, actualizará stock/fecha/precio en <strong>ALC</strong> y agregará los nuevos ingresos automáticamente.
                </p>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Archivo Excel de Alcosto (.xlsx / .xls)</label>
                    <input type="file" id="inputArchivoAlcosto" name="archivo_excel" accept=".xlsx,.xls" class="form-control form-control-sm" required>
                </div>
                <div class="border rounded p-2 bg-light small">
                    <div class="form-check mb-1">
                        <input class="form-check-input" type="checkbox" name="ignorar_refurbished" value="1" id="chkIgnorarRefurb" checked>
                        <label class="form-check-label" for="chkIgnorarRefurb">Ignorar equipos <strong>REFURBISHED</strong></label>
                    </div>
                    <div class="form-check mb-1">
                        <input class="form-check-input" type="checkbox" name="ignorar_solo_arequipa" value="1" id="chkIgnorarArequipa" checked>
                        <label class="form-check-label" for="chkIgnorarArequipa">Ignorar equipos marcados como <strong>SOLO AREQUIPA</strong></label>
                    </div>
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" name="marcar_agotados_faltantes" value="1" id="chkAgotadosAlcosto" checked>
                        <label class="form-check-label" for="chkAgotadosAlcosto">Marcar como <strong>Deshabilitada</strong> los modelos de Alcosto que ya no aparecen en la lista (si no tienen stock en otro proveedor)</label>
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-sm btn-success fw-bold">Importar Lista Alcosto</button>
            </div>
        </form>
    </div>
</div>
