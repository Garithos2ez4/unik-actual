<script>
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

    async function guardarCeldaInline(id, campo, valor, inputEl = null) {
        try {
            const res = await fetch(`{{ url('dashboard/laptops/seguimiento') }}/${id}/inline`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    campo,
                    valor
                })
            });
            const data = await res.json();
            if (data.ok) {
                if (campo.startsWith('prov_')) {
                    const idProv = campo.replace('prov_', '');
                    const td = document.getElementById(`celda-prov-${id}-${idProv}`);
                    const tipo = data.proveedores_data?.[idProv]?.tipo || 'VACIO';
                    if (td) {
                        td.className = `text-center celda-prov-${tipo}`;
                    }
                }
                if (campo === 'idProducto' && (data.frecuencia || data.tamano || data.ram || data.disco || data.video)) {
                    const fila = document.getElementById(`fila-seg-${id}`);
                    [
                        ['frecuencia', 'select.sel-frecuencia'],
                        ['tamano', 'select.sel-tamano'],
                        ['ram', 'select.sel-ram'],
                        ['disco', 'select.sel-disco'],
                        ['video', 'select.sel-video'],
                    ].forEach(([key, selector]) => {
                        if (data[key]) {
                            const sel = fila?.querySelector(selector);
                            if (sel && (!sel.value || sel.value === '-')) {
                                sel.value = data[key];
                            }
                        }
                    });
                }
                const tdFecha = document.getElementById(`celda-fecha-${id}`);
                if (tdFecha) {
                    tdFecha.classList.toggle('celda-fecha-vencida', !!data.vencido);
                    const dateInput = tdFecha.querySelector('input[type="date"]');
                    if (dateInput && data.fecha_revision) {
                        dateInput.value = data.fecha_revision;
                    }
                }
            }
        } catch (e) {
            console.error('Error guardando celda:', e);
        }
    }

    async function marcarRevisadoHoy(id) {
        await guardarCeldaInline(id, 'fecha_hoy', 1);
    }

    async function toggleTecladoIngles(id, badgeEl) {
        const actual = badgeEl.dataset.ingles === '1';
        const nuevo = !actual;
        try {
            const res = await fetch(`{{ url('dashboard/laptops/seguimiento') }}/${id}/inline`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    campo: 'teclado_ingles',
                    valor: nuevo ? 1 : 0
                })
            });
            const data = await res.json();
            if (data.ok) {
                const esIngles = !!data.teclado_ingles;
                badgeEl.dataset.ingles = esIngles ? '1' : '0';
                badgeEl.textContent = esIngles ? 'EN' : 'ES';
                badgeEl.title = `Teclado ${esIngles ? 'Inglés' : 'Español'} (Clic para cambiar)`;
                badgeEl.classList.toggle('bg-warning', esIngles);
                badgeEl.classList.toggle('text-dark', esIngles);
                badgeEl.classList.toggle('bg-success', !esIngles);
            }
        } catch (e) {
            console.error('Error actualizando idioma de teclado:', e);
        }
    }

    async function toggleCuentaMl(id, idCuenta, pillEl) {
        try {
            const res = await fetch(`{{ url('dashboard/laptops/seguimiento') }}/${id}/inline`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    campo: 'toggle_cuenta_ml',
                    valor: idCuenta
                })
            });
            const data = await res.json();
            if (data.ok && pillEl) {
                const ids = data.cuentas_ml_data?.ids || [];
                pillEl.classList.toggle('inactiva', !ids.includes(Number(idCuenta)));

                // Feedback de sincronización con la API de Mercado Libre
                if (data.ml && data.ml.message) {
                    const Toast = Swal.mixin({
                        toast: true,
                        position: 'top-end',
                        showConfirmButton: false,
                        timer: data.ml.synced ? 3000 : 4500,
                        timerProgressBar: true
                    });
                    Toast.fire({
                        icon: data.ml.synced ? 'success' : (data.ml.error ? 'warning' : 'info'),
                        title: data.ml.message
                    });
                }
            }
        } catch (e) {
            console.error('Error actualizando cuenta ML:', e);
        }
    }

    async function cambiarEstadoFila(id, nuevoEstado) {
        await guardarCeldaInline(id, 'estado_fila', nuevoEstado);
        const tr = document.getElementById(`fila-seg-${id}`);
        if (tr) {
            tr.className = tr.className.replace(/\bfila-estado-\S+/g, '').trim() + ` fila-estado-${nuevoEstado}`;
        }
    }

    async function eliminarFilaSeguimiento(id) {
        const confirm = await Swal.fire({
            title: '¿Eliminar modelo del seguimiento?',
            text: 'El producto del catálogo general no será afectado.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Sí, eliminar',
            cancelButtonText: 'Cancelar'
        });
        if (!confirm.isConfirmed) return;

        const res = await fetch(`{{ url('dashboard/laptops/seguimiento') }}/${id}`, {
            method: 'DELETE',
            headers: {
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json'
            }
        });
        if (res.ok) {
            document.getElementById(`fila-seg-${id}`)?.remove();
        }
    }

    // Leer Excel de Alcosto en el navegador con SheetJS (evita límite upload_max_filesize de 2MB por logos embebidos)
    document.addEventListener('DOMContentLoaded', function () {
        const formAlc = document.getElementById('formImportarAlcosto');
        const inputFile = document.getElementById('inputArchivoAlcosto');
        const inputJson = document.getElementById('inputAlcostoRowsJson');

        if (formAlc && inputFile && inputJson) {
            formAlc.addEventListener('submit', async function (e) {
                if (inputJson.value) return; // Ya procesado
                const file = inputFile.files && inputFile.files[0];
                if (!file || typeof XLSX === 'undefined') return;

                e.preventDefault();
                const btnSubmit = formAlc.querySelector('button[type="submit"]');
                if (btnSubmit) {
                    btnSubmit.disabled = true;
                    btnSubmit.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Leyendo Excel...';
                }

                try {
                    const buf = await file.arrayBuffer();
                    const wb = XLSX.read(buf, { type: 'array' });
                    const sheetName = wb.SheetNames[0];
                    const ws = wb.Sheets[sheetName];
                    const rawRows = XLSX.utils.sheet_to_json(ws, { header: 1, raw: false, defval: '' });
                    const compactRows = rawRows
                        .map(r => [
                            String(r[0] ?? '').trim(),
                            String(r[1] ?? '').trim(),
                            String(r[2] ?? '').trim(),
                            String(r[3] ?? '').trim(),
                            String(r[4] ?? '').trim(),
                            String(r[5] ?? '').trim(),
                            String(r[6] ?? '').trim(),
                        ])
                        .filter(r => r.some(c => c !== ''));

                    inputJson.value = JSON.stringify(compactRows);
                    // Quitar el archivo pesado (logos) para no chocar con upload_max_filesize=2M
                    inputFile.removeAttribute('name');
                    inputFile.required = false;
                    formAlc.submit();
                } catch (err) {
                    if (btnSubmit) {
                        btnSubmit.disabled = false;
                        btnSubmit.textContent = 'Importar Lista Alcosto';
                    }
                    Swal.fire({
                        icon: 'error',
                        title: 'Error leyendo el Excel',
                        text: err.message || 'No se pudo procesar el archivo seleccionado.'
                    });
                }
            });
        }

        // Leer PDF de ASIA en el navegador con PDF.js (ignora los ~10MB de imágenes y envía solo ~10KB de texto)
        const formAsia = document.getElementById('formImportarAsia');
        const inputPdfAsia = document.getElementById('inputArchivoAsia');
        const inputAsiaJson = document.getElementById('inputAsiaPagesJson');

        const cargarPdfJs = () => new Promise((resolve, reject) => {
            if (window.pdfjsLib) return resolve(window.pdfjsLib);
            const s = document.createElement('script');
            s.src = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js';
            s.onload = () => {
                if (window.pdfjsLib) {
                    window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
                    resolve(window.pdfjsLib);
                } else {
                    reject(new Error('No se pudo inicializar PDF.js'));
                }
            };
            s.onerror = () => reject(new Error('No se pudo cargar la librería PDF.js'));
            document.head.appendChild(s);
        });

        if (formAsia && inputPdfAsia && inputAsiaJson) {
            formAsia.addEventListener('submit', async function (e) {
                if (inputAsiaJson.value) return;
                const file = inputPdfAsia.files && inputPdfAsia.files[0];
                if (!file) return;

                e.preventDefault();
                const btnSubmit = formAsia.querySelector('button[type="submit"]');
                if (btnSubmit) {
                    btnSubmit.disabled = true;
                    btnSubmit.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Extrayendo texto PDF...';
                }

                try {
                    const pdfjsLib = await cargarPdfJs();
                    const buf = await file.arrayBuffer();
                    const pdf = await pdfjsLib.getDocument({ data: buf }).promise;
                    const paginas = [];

                    for (let p = 1; p <= pdf.numPages; p++) {
                        if (btnSubmit) {
                            btnSubmit.innerHTML = `<span class="spinner-border spinner-border-sm me-1"></span> Leyendo pág. ${p}/${pdf.numPages}...`;
                        }
                        const page = await pdf.getPage(p);
                        const tc = await page.getTextContent();

                        // Leer en orden de flujo del PDF respetando kerning (no insertar espacio si el gap horizontal es < 2.5px)
                        const lines = [];
                        let curLine = '';
                        let prevRight = null;
                        let prevY = null;
                        tc.items.forEach(item => {
                            const s = item.str || '';
                            const trimmed = s.trim();
                            const x = item.transform ? item.transform[4] : 0;
                            const y = item.transform ? item.transform[5] : 0;
                            const w = item.width || 0;

                            if (trimmed) {
                                if (curLine === '') {
                                    curLine = trimmed;
                                } else {
                                    const sameY = prevY !== null && Math.abs(y - prevY) <= 3;
                                    const gap = prevRight !== null ? (x - prevRight) : 10;
                                    if (sameY && gap < 2.5) {
                                        curLine += trimmed;
                                    } else {
                                        curLine += ' ' + trimmed;
                                    }
                                }
                                prevRight = x + w;
                                prevY = y;
                            } else if (s.includes(' ') && curLine !== '' && !curLine.endsWith(' ')) {
                                curLine += ' ';
                            }

                            if (item.hasEOL && curLine.trim()) {
                                lines.push(curLine.replace(/\s+/g, ' ').trim());
                                curLine = '';
                                prevRight = null;
                                prevY = null;
                            }
                        });
                        if (curLine.trim()) lines.push(curLine.replace(/\s+/g, ' ').trim());

                        paginas.push(lines.join('\n'));
                    }

                    inputAsiaJson.value = JSON.stringify(paginas);
                    inputPdfAsia.required = false;
                    formAsia.submit();
                } catch (err) {
                    if (btnSubmit) {
                        btnSubmit.disabled = false;
                        btnSubmit.textContent = 'Importar PDF ASIA';
                    }
                    Swal.fire({
                        icon: 'error',
                        title: 'Error leyendo el PDF de ASIA',
                        text: err.message || 'No se pudo procesar el archivo PDF.'
                    });
                }
            });
        }

        // Leer Excel de CUADRADO (49MB con logos) en el navegador con SheetJS sin decodificar estilos ni imágenes
        const formCuad = document.getElementById('formImportarCuad');
        const inputFileCuad = document.getElementById('inputArchivoCuad');
        const inputCuadJson = document.getElementById('inputCuadRowsJson');

        if (formCuad && inputFileCuad && inputCuadJson) {
            formCuad.addEventListener('submit', async function (e) {
                if (inputCuadJson.value) return;
                const file = inputFileCuad.files && inputFileCuad.files[0];
                if (!file || typeof XLSX === 'undefined') return;

                e.preventDefault();
                const btnSubmit = formCuad.querySelector('button[type="submit"]');
                if (btnSubmit) {
                    btnSubmit.disabled = true;
                    btnSubmit.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Leyendo Excel CUAD...';
                }

                try {
                    const buf = await file.arrayBuffer();
                    const wb = XLSX.read(buf, {
                        type: 'array',
                        cellStyles: false,
                        cellHTML: false,
                        cellFormula: false,
                        sheetStubs: false
                    });
                    const ws = wb.Sheets[wb.SheetNames[0]];
                    const rawRows = XLSX.utils.sheet_to_json(ws, { header: 1, raw: false, defval: '' });
                    const compactRows = rawRows
                        .map(r => [
                            String(r[0] ?? '').trim(),
                            String(r[1] ?? '').trim(),
                            String(r[2] ?? '').trim(),
                            String(r[3] ?? '').trim(),
                            String(r[4] ?? '').trim(),
                            String(r[5] ?? '').trim(),
                        ])
                        .filter(r => r.some(c => c !== ''));

                    inputCuadJson.value = JSON.stringify(compactRows);
                    inputFileCuad.required = false;
                    formCuad.submit();
                } catch (err) {
                    if (btnSubmit) {
                        btnSubmit.disabled = false;
                        btnSubmit.textContent = 'Importar Lista CUAD';
                    }
                    Swal.fire({
                        icon: 'error',
                        title: 'Error leyendo Excel de CUADRADO',
                        text: err.message || 'No se pudo procesar el archivo Excel.'
                    });
                }
            });
        }

        // Leer PDF de DM Cómputo (23MB con fotos) en el navegador en orden de flujo de tarjetas (sin intercalar columnas)
        const formDm = document.getElementById('formImportarDm');
        const inputPdfDm = document.getElementById('inputArchivoDm');
        const inputDmJson = document.getElementById('inputDmPagesJson');

        if (formDm && inputPdfDm && inputDmJson) {
            formDm.addEventListener('submit', async function (e) {
                if (inputDmJson.value) return;
                const file = inputPdfDm.files && inputPdfDm.files[0];
                if (!file) return;

                e.preventDefault();
                const btnSubmit = formDm.querySelector('button[type="submit"]');
                if (btnSubmit) {
                    btnSubmit.disabled = true;
                    btnSubmit.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Extrayendo texto DM...';
                }

                try {
                    const pdfjsLib = await cargarPdfJs();
                    const buf = await file.arrayBuffer();
                    const pdf = await pdfjsLib.getDocument({ data: buf }).promise;
                    const paginas = [];

                    for (let p = 1; p <= pdf.numPages; p++) {
                        if (btnSubmit) {
                            btnSubmit.innerHTML = `<span class="spinner-border spinner-border-sm me-1"></span> Leyendo pág. ${p}/${pdf.numPages}...`;
                        }
                        const page = await pdf.getPage(p);
                        const tc = await page.getTextContent();
                        const lines = [];
                        let curLine = '';
                        let prevRight = null;
                        let prevY = null;
                        tc.items.forEach(item => {
                            const s = item.str || '';
                            const trimmed = s.trim();
                            const x = item.transform ? item.transform[4] : 0;
                            const y = item.transform ? item.transform[5] : 0;
                            const w = item.width || 0;

                            if (trimmed) {
                                if (curLine === '') {
                                    curLine = trimmed;
                                } else {
                                    const sameY = prevY !== null && Math.abs(y - prevY) <= 3;
                                    const gap = prevRight !== null ? (x - prevRight) : 10;
                                    if (sameY && gap < 2.5) {
                                        curLine += trimmed;
                                    } else {
                                        curLine += ' ' + trimmed;
                                    }
                                }
                                prevRight = x + w;
                                prevY = y;
                            } else if (s.includes(' ') && curLine !== '' && !curLine.endsWith(' ')) {
                                curLine += ' ';
                            }

                            if (item.hasEOL && curLine.trim()) {
                                lines.push(curLine.replace(/\s+/g, ' ').trim());
                                curLine = '';
                                prevRight = null;
                                prevY = null;
                            }
                        });
                        if (curLine.trim()) lines.push(curLine.replace(/\s+/g, ' ').trim());
                        paginas.push(lines.join('\n'));
                    }

                    inputDmJson.value = JSON.stringify(paginas);
                    inputPdfDm.required = false;
                    formDm.submit();
                } catch (err) {
                    if (btnSubmit) {
                        btnSubmit.disabled = false;
                        btnSubmit.textContent = 'Importar PDF DM';
                    }
                    Swal.fire({
                        icon: 'error',
                        title: 'Error leyendo el PDF de DM',
                        text: err.message || 'No se pudo procesar el archivo PDF.'
                    });
                }
            });
        }
    });

    @if($errors->any())
    document.addEventListener('DOMContentLoaded', function () {
        Swal.fire({
            icon: 'error',
            title: 'Error de validación',
            text: @json($errors->first()),
            confirmButtonText: 'Entendido'
        });
    });
    @endif

    @if(session('alcosto_import_report'))
    document.addEventListener('DOMContentLoaded', function () {
        const rep = @json(session('alcosto_import_report'));
        const esc = (s) => String(s ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');

        const creados = rep.detalle_creados || [];
        const actualizados = rep.detalle_actualizados || [];
        const agotados = rep.detalle_agotados || [];
        const vinculadas = rep.detalle_vinculadas || [];

        const omitidosPartes = [];
        if (rep.omitidos_refurbished > 0) omitidosPartes.push(`${rep.omitidos_refurbished} refurbished`);
        if (rep.omitidos_arequipa > 0) omitidosPartes.push(`${rep.omitidos_arequipa} solo Arequipa`);
        if (rep.omitidos_no_laptop > 0) omitidosPartes.push(`${rep.omitidos_no_laptop} no laptops`);

        const renderCreados = () => {
            if (!creados.length) return `<div class="text-center text-muted py-3 small">No se agregaron nuevas laptops.</div>`;
            let out = `<div class="fw-bold text-success small mb-1"><i class="bi bi-plus-circle-fill me-1"></i> Nuevas laptops agregadas (${creados.length})</div><ul class="list-group list-group-flush small">`;
            creados.forEach(item => {
                const precio = item.precio ? ` · <strong>$${Number(item.precio).toFixed(2)}</strong>` : '';
                const specs = item.specs ? ` <span class="text-muted">(${esc(item.specs)})</span>` : '';
                out += `<li class="list-group-item py-1 px-2 bg-white">
                    <span class="badge bg-success-subtle text-success border border-success-subtle me-1">${esc(item.codigo)}</span>
                    <strong>${esc(item.marca)}</strong> ${esc(item.modelo)}
                    ${item.pn ? `<code class="ms-1">${esc(item.pn)}</code>` : ''}
                    ${specs}${precio}
                </li>`;
            });
            return out + `</ul>`;
        };

        const renderActualizados = () => {
            if (!actualizados.length) return `<div class="text-center text-muted py-3 small">No se actualizaron laptops existentes.</div>`;
            let out = `<div class="fw-bold text-primary small mb-1"><i class="bi bi-arrow-repeat me-1"></i> Laptops actualizadas (${actualizados.length})</div><ul class="list-group list-group-flush small">`;
            actualizados.forEach(item => {
                const precio = item.precio ? ` · <strong>$${Number(item.precio).toFixed(2)}</strong>` : '';
                out += `<li class="list-group-item py-1 px-2 bg-white">
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle me-1">${esc(item.codigo)}</span>
                    <strong>${esc(item.marca)}</strong> ${esc(item.modelo)}
                    ${item.pn ? `<code class="ms-1">${esc(item.pn)}</code>` : ''}${precio}
                    ${item.cambios ? `<div class="text-muted" style="font-size: 0.72rem;">${esc(item.cambios)}</div>` : ''}
                </li>`;
            });
            return out + `</ul>`;
        };

        const renderAgotados = () => {
            if (!agotados.length) return `<div class="text-center text-muted py-3 small">No se marcaron laptops como deshabilitadas.</div>`;
            let out = `<div class="fw-bold small mb-1" style="color:#7030A0;"><i class="bi bi-slash-circle-fill me-1"></i> Marcadas como Deshabilitadas (${agotados.length})</div><ul class="list-group list-group-flush small">`;
            agotados.forEach(item => {
                out += `<li class="list-group-item py-1 px-2 bg-white">
                    <strong>${esc(item.marca)}</strong> ${esc(item.modelo)}
                    ${item.pn ? `<code class="ms-1">${esc(item.pn)}</code>` : ''}
                    ${item.codigo_anterior ? `<span class="text-muted ms-1">(antes ALC: ${esc(item.codigo_anterior)})</span>` : ''}
                </li>`;
            });
            return out + `</ul>`;
        };

        const renderVinculadas = () => {
            if (!vinculadas.length) return `<div class="text-center text-muted py-3 small">No se vincularon laptops nuevas al catálogo en esta importación.</div>`;
            let out = `<div class="fw-bold text-info-emphasis small mb-1"><i class="bi bi-link-45deg me-1"></i> Vinculadas al catálogo Producto (${vinculadas.length})</div><ul class="list-group list-group-flush small">`;
            vinculadas.forEach(item => {
                const precio = item.precio ? ` · <strong>$${Number(item.precio).toFixed(2)}</strong>` : '';
                out += `<li class="list-group-item py-1 px-2 bg-white">
                    <span class="badge bg-info-subtle text-dark border border-info-subtle me-1">${esc(item.codigo)}</span>
                    <strong>${esc(item.marca)}</strong> ${esc(item.modelo)}
                    ${item.pn ? `<code class="ms-1">${esc(item.pn)}</code>` : ''}${precio}
                    <span class="badge bg-primary ms-1">Producto #${esc(item.idProducto)}</span>
                </li>`;
            });
            return out + `</ul>`;
        };

        const defaultTab = creados.length ? 'creados'
            : (actualizados.length ? 'actualizados'
            : (agotados.length ? 'agotados' : 'vinculadas'));

        const html = `
            <div class="d-flex flex-wrap justify-content-center gap-2 mb-2" id="alcostoReportTabs">
                <button type="button" data-tab="creados" class="btn btn-sm btn-success fw-semibold px-3 py-1 alcosto-tab-btn">
                    <i class="bi bi-plus-circle me-1"></i> ${rep.creados || 0} Nuevas
                </button>
                <button type="button" data-tab="actualizados" class="btn btn-sm btn-primary fw-semibold px-3 py-1 alcosto-tab-btn">
                    <i class="bi bi-arrow-repeat me-1"></i> ${rep.actualizados || 0} Actualizadas
                </button>
                <button type="button" data-tab="agotados" class="btn btn-sm fw-semibold px-3 py-1 alcosto-tab-btn text-white" style="background-color:#7030A0; border-color:#7030A0;">
                    <i class="bi bi-slash-circle me-1"></i> ${rep.agotados || 0} Deshabilitadas
                </button>
                <button type="button" data-tab="vinculadas" class="btn btn-sm btn-info text-dark fw-semibold px-3 py-1 alcosto-tab-btn">
                    <i class="bi bi-link-45deg me-1"></i> ${rep.vinculados || 0} Vinculadas
                </button>
            </div>
            <div class="small text-muted mb-2">
                ${rep.responsable ? `<strong>RESP:</strong> ${esc(rep.responsable)} · ` : ''}
                <strong>Fecha Rev.:</strong> ${esc(rep.fecha || '')}
                ${omitidosPartes.length ? ` · <strong>Omitidos:</strong> ${esc(omitidosPartes.join(', '))}` : ''}
            </div>
            <div id="alcostoReportBody" style="max-height: 360px; overflow-y: auto; text-align: left;" class="border rounded p-2 bg-light"></div>
        `;

        Swal.fire({
            icon: 'success',
            title: rep.titulo || 'Lista Importada',
            html: html,
            width: '780px',
            confirmButtonText: 'Entendido',
            confirmButtonColor: '#198754',
            didOpen: (popup) => {
                const body = popup.querySelector('#alcostoReportBody');
                const btns = popup.querySelectorAll('.alcosto-tab-btn');
                const renderers = {
                    creados: renderCreados,
                    actualizados: renderActualizados,
                    agotados: renderAgotados,
                    vinculadas: renderVinculadas,
                };
                const activarTab = (tab) => {
                    btns.forEach(b => {
                        const isActive = b.dataset.tab === tab;
                        b.style.opacity = isActive ? '1' : '0.55';
                        b.style.boxShadow = isActive ? '0 0 0 2px rgba(0,0,0,0.25)' : 'none';
                    });
                    body.innerHTML = (renderers[tab] || renderCreados)();
                    body.scrollTop = 0;
                };
                btns.forEach(b => b.addEventListener('click', () => activarTab(b.dataset.tab)));
                activarTab(defaultTab);
            }
        });
    });
    @endif
</script>