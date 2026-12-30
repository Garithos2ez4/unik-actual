<!-- Modal: Agregar Nueva Laptop al Seguimiento -->
<div class="modal fade" id="modalNuevaLaptop" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form action="{{ route('laptops.seguimiento.store') }}" method="POST" class="modal-content">
            @csrf
            <div class="modal-header bg-primary text-white py-2">
                <h6 class="modal-title fw-bold"><i class="bi bi-laptop me-1"></i> Agregar Modelo al Tablero de Seguimiento</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2">
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">Marca *</label>
                        <select name="marca_nombre" class="form-select form-select-sm" required>
                            @foreach(array_keys($marcasCfg) as $mName)
                            <option value="{{ $mName }}">{{ $mName }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small fw-bold">Modelo *</label>
                        <input type="text" name="modelo" class="form-control form-control-sm" required placeholder="Ej: ANV15-52-778V NITRO V 15">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">Part Number (P/N)</label>
                        <input type="text" name="part_number" class="form-control form-control-sm font-monospace" placeholder="Ej: NH.U1PAA.003">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label small fw-bold">Serie / Línea</label>
                        <input type="text" name="serie" class="form-control form-control-sm" placeholder="Ej: NITRO, ROG STRIX">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold">Tamaño</label>
                        <select name="tamano" class="form-select form-select-sm">
                            <option value="">-- Pulg. --</option>
                            @foreach($tamanosSugeridos as $sugTam)
                                <option value="{{ $sugTam }}">{{ $sugTam }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold">Frecuencia (Hz)</label>
                        <select name="frecuencia" class="form-select form-select-sm">
                            <option value="">-- Hz --</option>
                            @foreach($frecuenciasSugeridas as $sug)
                                <option value="{{ $sug }}">{{ $sug }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small fw-bold">Procesador</label>
                        <input type="text" name="procesador" class="form-control form-control-sm" placeholder="Ej: i7 13620H / RYZEN 7 260HS">
                    </div>

                    <div class="col-md-2">
                        <label class="form-label small fw-bold">RAM</label>
                        <select name="ram" class="form-select form-select-sm">
                            <option value="">-- RAM --</option>
                            @foreach($ramsSugeridas as $sugRam)
                                <option value="{{ $sugRam }}">{{ $sugRam }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold">Disco</label>
                        <select name="disco" class="form-select form-select-sm">
                            <option value="">-- Disco --</option>
                            @foreach($discosSugeridos as $sugDisco)
                                <option value="{{ $sugDisco }}">{{ $sugDisco }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">Video (GPU)</label>
                        <select name="video" class="form-select form-select-sm">
                            <option value="">-- Video --</option>
                            @foreach($videosSugeridos as $sugVideo)
                                <option value="{{ $sugVideo }}">{{ $sugVideo }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold">Responsable</label>
                        <input type="text" name="responsable_texto" class="form-control form-control-sm" placeholder="ANGIE / FER">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">Estado Inicial</label>
                        <select name="estado_fila" class="form-select form-select-sm">
                            @foreach($estadosCfg as $eKey => $eData)
                            <option value="{{ $eKey }}">{{ $eData['label'] }}</option>
                            @endforeach
                        </select>
                    </div>

                    <hr class="my-2">
                    <div class="col-12">
                        <label class="form-label small fw-bold text-primary mb-1">Proveedores (`x` = stock, `PROV` = sin stock confirmado, `W06335` = código)</label>
                        <div class="row g-2">
                            @foreach($proveedoresCfg as $idProv => $pCfg)
                            <div class="col-3">
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text fw-bold">{{ $pCfg['codigo'] }}</span>
                                    <input type="text" name="prov_{{ $idProv }}" class="form-control" placeholder="x / PROV / W...">
                                </div>
                            </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="col-12 mt-2">
                        <label class="form-label small fw-bold text-primary mb-1">Cuentas Mercado Libre Publicadas</label>
                        <div class="d-flex gap-3">
                            @foreach($cuentasMlCfg as $idCta => $cCfg)
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="cuentas_ml[]" value="{{ $idCta }}" id="chkCtaNew{{ $idCta }}">
                                <label class="form-check-label small fw-bold" for="chkCtaNew{{ $idCta }}">
                                    {{ $cCfg['sigla'] }} ({{ $cCfg['nombre'] }})
                                </label>
                            </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-sm btn-primary fw-bold">Guardar Modelo</button>
            </div>
        </form>
    </div>
</div>
