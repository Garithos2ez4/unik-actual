<!-- Modal: Importar Catálogo DM Cómputo (.pdf) -->
<div class="modal fade" id="modalImportarDm" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form id="formImportarDm" action="{{ route('laptops.seguimiento.importar-dm') }}" method="POST" class="modal-content">
            @csrf
            <input type="hidden" name="dm_pages_json" id="inputDmPagesJson" value="">
            <div class="modal-header bg-warning text-dark py-2">
                <h6 class="modal-title fw-bold"><i class="bi bi-file-earmark-pdf me-1"></i> Importar Catálogo DM Cómputo (PDF)</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">
                    Sube el catálogo PDF de <strong>DM Cómputo</strong> (incluso de ~23 MB). El navegador extrae solo el texto de cada tarjeta con PDF.js sin subir las imágenes y actualiza la columna <strong>DM</strong>.
                </p>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Archivo PDF de DM Cómputo (.pdf)</label>
                    <input type="file" id="inputArchivoDm" accept=".pdf,application/pdf" class="form-control form-control-sm" required>
                </div>
                <div class="border rounded p-2 bg-light small">
                    <div class="form-check mb-1">
                        <input class="form-check-input" type="checkbox" name="solo_ingles" value="1" id="chkDmSoloIngles" checked>
                        <label class="form-check-label" for="chkDmSoloIngles">Importar solo laptops con <strong>teclado inglés (importadas)</strong> e ignorar teclado español</label>
                    </div>
                    <div class="form-check mb-1">
                        <input class="form-check-input" type="checkbox" name="ignorar_provincia" value="1" id="chkDmIgnorarProv" checked>
                        <label class="form-check-label" for="chkDmIgnorarProv">Ignorar equipos marcados como <strong>EN AREQUIPA / EN CUSCO</strong></label>
                    </div>
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" name="marcar_agotados_faltantes" value="1" id="chkDeshabilitarDm" checked>
                        <label class="form-check-label" for="chkDeshabilitarDm">Marcar como <strong>Deshabilitada</strong> los modelos de DM que ya no aparecen en el PDF (si no tienen stock en otro proveedor)</label>
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-sm btn-warning fw-bold text-dark">Importar PDF DM</button>
            </div>
        </form>
    </div>
</div>
