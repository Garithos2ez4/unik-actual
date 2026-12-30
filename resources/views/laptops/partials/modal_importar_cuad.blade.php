<!-- Modal: Importar Lista Cuadrado Electronics (.xlsx / .xls) -->
<div class="modal fade" id="modalImportarCuad" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form id="formImportarCuad" action="{{ route('laptops.seguimiento.importar-cuad') }}" method="POST" class="modal-content">
            @csrf
            <input type="hidden" name="cuad_rows_json" id="inputCuadRowsJson" value="">
            <div class="modal-header bg-primary text-white py-2">
                <h6 class="modal-title fw-bold"><i class="bi bi-file-earmark-spreadsheet me-1"></i> Importar Lista CUADRADO Electronics</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">
                    Sube el Excel de <strong>Cuadrado Electronics</strong> (incluso de ~49 MB). El navegador extrae solo el texto con SheetJS sin subir las fotos y actualiza la columna <strong>CUAD</strong>.
                </p>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Archivo Excel de CUADRADO (.xlsx / .xls)</label>
                    <input type="file" id="inputArchivoCuad" accept=".xlsx,.xls" class="form-control form-control-sm" required>
                </div>
                <div class="border rounded p-2 bg-light small">
                    <div class="form-check mb-1">
                        <input class="form-check-input" type="checkbox" name="solo_ingles" value="1" id="chkCuadSoloIngles" checked>
                        <label class="form-check-label" for="chkCuadSoloIngles">Importar solo laptops <strong>AMERICANAS (teclado inglés)</strong> e ignorar sección LATINA</label>
                    </div>
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" name="marcar_agotados_faltantes" value="1" id="chkDeshabilitarCuad" checked>
                        <label class="form-check-label" for="chkDeshabilitarCuad">Marcar como <strong>Deshabilitada</strong> los modelos de CUAD que ya no aparecen en la lista (si no tienen stock en otro proveedor)</label>
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-sm btn-primary fw-bold">Importar Lista CUAD</button>
            </div>
        </form>
    </div>
</div>
