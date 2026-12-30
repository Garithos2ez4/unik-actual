<!-- Modal: Importar Lista ASIA (Best Laptop - PDF) -->
<div class="modal fade" id="modalImportarAsia" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form id="formImportarAsia" action="{{ route('laptops.seguimiento.importar-asia') }}" method="POST" class="modal-content">
            @csrf
            <input type="hidden" name="asia_pages_json" id="inputAsiaPagesJson" value="">
            <div class="modal-header bg-dark text-white py-2">
                <h6 class="modal-title fw-bold"><i class="bi bi-file-earmark-pdf me-1"></i> Importar Lista ASIA (PDF)</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">
                    Sube el catálogo PDF de <strong>ASIA (Best Laptop)</strong>. El texto se extrae directo en tu navegador (ignorando los ~10 MB de imágenes), actualiza stock/fecha/precio en <strong>ASIA</strong> e ignora cargadores, iPhones y discos externos automáticamente.
                </p>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Archivo PDF de ASIA (.pdf)</label>
                    <input type="file" id="inputArchivoAsia" accept=".pdf,application/pdf" class="form-control form-control-sm" required>
                </div>
                <div class="border rounded p-2 bg-light small">
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" name="marcar_agotados_faltantes" value="1" id="chkDeshabilitarAsia" checked>
                        <label class="form-check-label" for="chkDeshabilitarAsia">Marcar como <strong>Deshabilitada</strong> los modelos de ASIA que ya no aparecen en el PDF (si no tienen stock en otro proveedor)</label>
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-sm btn-dark fw-bold">Importar PDF ASIA</button>
            </div>
        </form>
    </div>
</div>
