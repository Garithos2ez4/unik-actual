@push('scripts')
<script>
    // ─── Timer de expiración ───────────────────────────────────
    @if($segundosRestantes !== null)
        (function() {
        let segundos = {{ max(0, $segundosRestantes) }};
            const timerText = document.getElementById('timer-text');
            const timerBadge = document.getElementById('timer-badge');

            function actualizar() {
                if (segundos <= 0) {
                    timerText.textContent = 'Expirado';
                    timerBadge.classList.add('expired');
                    document.getElementById('btn-enviar').disabled = true;
                    document.getElementById('btn-enviar').innerHTML = '<i class="bi bi-lock-fill"></i> Tiempo expirado';
                    Swal.fire({
                        icon: 'warning',
                        title: 'Tiempo agotado',
                        text: 'Este formulario ha expirado. Solicita un nuevo enlace a tu vendedor.',
                        confirmButtonColor: '#00b1b9'
                    });
                    return;
                }

                const min = Math.floor(segundos / 60);
                const seg = segundos % 60;
                timerText.textContent = `${min.toString().padStart(2, '0')}:${seg.toString().padStart(2, '0')}`;

                if (segundos <= 120) {
                    timerBadge.style.background = 'rgba(239, 68, 68, 0.2)';
                    timerBadge.style.color = '#fca5a5';
                }

                segundos--;
                setTimeout(actualizar, 1000);
            }

            actualizar();
        })();
    @endif

    // ─── Cascada Ubigeo (AJAX) ─────────────────────────────────
    function cargarProvincias(idDepartamento) {
        const select = document.getElementById('select-provincia');
        const selectDestino = document.getElementById('select-destino');
        const selectSub = document.getElementById('select-subagencia');

        select.innerHTML = '<option value="">Cargando...</option>';
        select.disabled = true;
        selectDestino.innerHTML = '<option value="">Primero elija provincia...</option>';
        selectDestino.disabled = true;

        if (!idDepartamento) {
            select.innerHTML = '<option value="">Primero elija departamento...</option>';
            return;
        }

        fetch(`/formulario-envio/api/provincias/${idDepartamento}`)
            .then(r => r.json())
            .then(data => {
                select.innerHTML = '<option value="">Seleccione provincia...</option>';
                data.forEach(p => {
                    select.innerHTML += `<option value="${p.idProvincia}">${p.nombre}</option>`;
                });
                select.disabled = false;
            })
            .catch(() => {
                select.innerHTML = '<option value="">Error al cargar</option>';
            });
    }

    function cargarDestinos(idProvincia) {
        const select = document.getElementById('select-destino');
        const selectSub = document.getElementById('select-subagencia');

        select.innerHTML = '<option value="">Cargando...</option>';
        select.disabled = true;

        if (!idProvincia) {
            select.innerHTML = '<option value="">Primero elija provincia...</option>';
            return;
        }

        fetch(`/formulario-envio/api/destinos/${idProvincia}`)
            .then(r => r.json())
            .then(data => {
                select.innerHTML = '<option value="">Seleccione distrito...</option>';
                data.forEach(d => {
                    select.innerHTML += `<option value="${d.idDestino}">${d.nombre}</option>`;
                });
                select.disabled = false;
            })
            .catch(() => {
                select.innerHTML = '<option value="">Error al cargar</option>';
            });
    }

    function verificarCostoAgencia() {
        const selectAgencia = document.getElementById('select-agencia');
        if (!selectAgencia || !selectAgencia.value) return;

        const nombreAgencia = selectAgencia.options[selectAgencia.selectedIndex].text.toUpperCase();
        const agenciasExoneradas = ['SHALOM', 'FLORES', 'CAVASSA', 'KARSIL'];
        
        let tieneCostoAdicional = true;
        for (let i = 0; i < agenciasExoneradas.length; i++) {
            if (nombreAgencia.includes(agenciasExoneradas[i])) {
                tieneCostoAdicional = false;
                break;
            }
        }

        if (tieneCostoAdicional) {
            Swal.fire({
                icon: 'info',
                title: 'Costo Adicional de Traslado',
                html: 'Shalom, Flores, Cavassa y Karsil <b>no tienen cobro de traslado</b> hasta la agencia.<br><br>' +
                      'El envío por otras agencias tiene un <b>costo adicional de traslado</b>, el cual puede exonerarse dependiendo del monto y la hora de tu compra.<br><br>' +
                      '<i>Por favor, comunícate con tu vendedor para coordinar el pago.</i>',
                confirmButtonColor: '#00b1b9'
            });
        }
    }

    function cargarSubAgencias() {
        const selectAgencia = document.getElementById('select-agencia');
        const selectDestino = document.getElementById('select-destino');
        const selectSubAgencia = document.getElementById('select-subagencia');
        const containerSub = document.getElementById('container-subagencia');

        const idAgencia = selectAgencia.value;
        const idDestino = selectDestino.value;

        if (!idAgencia || !idDestino) {
            selectSubAgencia.innerHTML = '<option value="">Primero elija Agencia y Distrito...</option>';
            selectSubAgencia.disabled = true;
            selectSubAgencia.required = false;
            if (containerSub) containerSub.style.display = 'none';
            return;
        }

        selectSubAgencia.innerHTML = '<option value="">Cargando oficinas...</option>';
        selectSubAgencia.disabled = true;
        selectSubAgencia.required = false;

        fetch(`/formulario-envio/api/subagencias/${idAgencia}/${idDestino}`)
            .then(r => r.json())
            .then(data => {
                if (containerSub) {
                    if (!data || data.length === 0) {
                        containerSub.style.display = 'none';
                        selectSubAgencia.innerHTML = '<option value="">Sin oficinas disponibles</option>';
                        selectSubAgencia.value = '';
                        selectSubAgencia.required = false;
                    } else {
                        let html = '<option value="">Seleccione oficina...</option>';
                        data.forEach(sub => {
                            const partes = sub.nombre_oficina.split(' / ');
                            const nombreTerminal = partes[partes.length - 1];
                            html += `<option value="${sub.idSubAgencia}">${nombreTerminal} - ${sub.direccion}</option>`;
                        });
                        selectSubAgencia.innerHTML = html;
                        actualizarModoEntrega();
                    }
                }
            })
            .catch(error => {
                console.error("Error al cargar subagencias: ", error);
                selectSubAgencia.innerHTML = '<option value="">Error al cargar</option>';
                selectSubAgencia.required = false;
            });
    }

    // ─── Mostrar/Ocultar sección Persona que Recibe ───────────
    function toggleSeccionReceptor() {
        const seccion = document.getElementById('seccion-receptor');
        const selectAgencia = document.getElementById('select-agencia');
        const selectDoc = document.getElementById('idTipoDocumento');

        const esRuc = selectDoc && selectDoc.value === '3';

        // 1. Mostrar/Ocultar sección receptor (RUC - para todas las agencias)
        if (esRuc) {
            seccion.style.display = 'block';
        } else {
            seccion.style.display = 'none';
            // Limpiar campos al ocultar
            document.getElementById('receptor_nombre').value = '';
            document.getElementById('receptor_dni').value = '';
            document.getElementById('receptor_telefono').value = '';
        }

        // 2. Mostrar/Ocultar Apellidos y cambiar label Nombres
        const divPaterno = document.getElementById('div-apellido-paterno');
        const divMaterno = document.getElementById('div-apellido-materno');
        const labelNombre = document.getElementById('label-nombre');

        if (esRuc) {
            if (divPaterno) divPaterno.style.display = 'none';
            if (divMaterno) divMaterno.style.display = 'none';
            if (labelNombre) labelNombre.innerHTML = 'Razón Social <span class="required-star">*</span>';
            // Opcionalmente limpiar apellidos
            document.getElementById('apellidoPaterno').value = '';
            document.getElementById('apellidoPaterno').removeAttribute('required');
            document.getElementById('apellidoMaterno').value = '';
        } else {
            if (divPaterno) divPaterno.style.display = 'block';
            if (divMaterno) divMaterno.style.display = 'block';
            if (labelNombre) labelNombre.innerHTML = 'Nombres <span class="required-star">*</span>';
            document.getElementById('apellidoPaterno').setAttribute('required', 'required');
        }
    }

    // Escuchar cambios en agencia y tipo de documento
    document.getElementById('select-agencia').addEventListener('change', toggleSeccionReceptor);
    document.getElementById('idTipoDocumento').addEventListener('change', toggleSeccionReceptor);
    // Llamar al inicio por si hay un valor preseleccionado
    toggleSeccionReceptor();

    // ─── Autocompletar Cliente por Documento ───────────────────
    document.getElementById('numeroDocumento').addEventListener('input', function(e) {
        let val = e.target.value.trim();

        // Desbloquear campos por defecto mientras escribe
        const fieldsToLock = ['nombre', 'apellidoPaterno', 'apellidoMaterno', 'telefono'];
        fieldsToLock.forEach(id => {
            let el = document.getElementById(id);
            if (el) {
                el.readOnly = false;
                el.classList.remove('bg-light');
                if (id === 'telefono') {
                    el.setAttribute('pattern', '[0-9]{9}');
                    el.setAttribute('minlength', '9');
                }
            }
        });

        // Buscar solo si el documento tiene 8 (DNI) o 11 (RUC) caracteres
        if (val.length === 8 || val.length === 11) {
            fetch(`/formulario-envio/api/buscar-cliente`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({
                    token: '{{ $token }}',
                    documento: val
                })
            })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        const c = data.cliente;
                        if (c.idTipoDocumento) {
                            document.getElementById('idTipoDocumento').value = c.idTipoDocumento;
                            // Disparar cambio para que toggleSeccionReceptor actualice los campos
                            document.getElementById('idTipoDocumento').dispatchEvent(new Event('change'));
                        }

                        if (c.nombre) {
                            let el = document.getElementById('nombre');
                            el.value = c.nombre;
                            el.readOnly = true;
                            el.classList.add('bg-light');
                        }
                        if (c.apellidoPaterno) {
                            let el = document.getElementById('apellidoPaterno');
                            el.value = c.apellidoPaterno;
                            el.readOnly = true;
                            el.classList.add('bg-light');
                        }
                        if (c.apellidoMaterno) {
                            let el = document.getElementById('apellidoMaterno');
                            el.value = c.apellidoMaterno;
                            el.readOnly = true;
                            el.classList.add('bg-light');
                        }

                        if (c.telefono) {
                            let elTel = document.getElementById('telefono');
                            elTel.value = c.telefono;
                            elTel.readOnly = true;
                            elTel.classList.add('bg-light');
                            elTel.removeAttribute('pattern');
                            elTel.removeAttribute('minlength');
                        }
                        if (c.correo) document.getElementById('correo').value = c.correo;

                        let hasEnvio = false;
                        if (data.ultimo_envio) {
                            hasEnvio = true;
                            const env = data.ultimo_envio;

                            if (env.idAgencia) document.getElementById('select-agencia').value = env.idAgencia;

                            const chkDomicilio = document.getElementById('entrega_domicilio');
                            chkDomicilio.checked = (env.entrega_domicilio == 1);
                            chkDomicilio.dispatchEvent(new Event('change'));

                            if (env.dir) document.querySelector('input[name="dir"]').value = env.dir;
                            if (env.ref) document.querySelector('input[name="ref"]').value = env.ref;

                            if (env.idDepartamento) {
                                document.getElementById('select-departamento').value = env.idDepartamento;
                                fetch(`/formulario-envio/api/provincias/${env.idDepartamento}`)
                                    .then(r => r.json())
                                    .then(provData => {
                                        const selProv = document.getElementById('select-provincia');
                                        selProv.innerHTML = '<option value="">Seleccione provincia...</option>';
                                        provData.forEach(p => {
                                            selProv.innerHTML += `<option value="${p.idProvincia}">${p.nombre}</option>`;
                                        });
                                        selProv.disabled = false;
                                        if (env.idProvincia) selProv.value = env.idProvincia;

                                        if (env.idProvincia) {
                                            return fetch(`/formulario-envio/api/destinos/${env.idProvincia}`);
                                        }
                                    })
                                    .then(r => {
                                        if (r) return r.json();
                                    })
                                    .then(destData => {
                                        if (destData) {
                                            const selDest = document.getElementById('select-destino');
                                            selDest.innerHTML = '<option value="">Seleccione distrito...</option>';
                                            destData.forEach(d => {
                                                selDest.innerHTML += `<option value="${d.idDestino}">${d.nombre}</option>`;
                                            });
                                            selDest.disabled = false;
                                            if (env.idDestino) {
                                                selDest.value = env.idDestino;
                                                // Cargar subagencias después de seleccionar el destino
                                                if (env.idAgencia) {
                                                    return fetch(`/formulario-envio/api/subagencias/${env.idAgencia}/${env.idDestino}`);
                                                }
                                            }
                                        }
                                    })
                                    .then(r => {
                                        if (r) return r.json();
                                    })
                                    .then(subData => {
                                        const containerSub = document.getElementById('container-subagencia');
                                        const selSub = document.getElementById('select-subagencia');
                                        if (subData && subData.length > 0) {
                                            selSub.innerHTML = '<option value="">Seleccione oficina...</option>';
                                            subData.forEach(s => {
                                                const partes = s.nombre_oficina.split(' / ');
                                                const nombreTerminal = partes[partes.length - 1];
                                                selSub.innerHTML += `<option value="${s.idSubAgencia}">${nombreTerminal} - ${s.direccion}</option>`;
                                            });
                                            if (env.idSubAgencia && env.entrega_domicilio != 1) {
                                                selSub.value = env.idSubAgencia;
                                            }
                                            actualizarModoEntrega();
                                        } else {
                                            if (containerSub) containerSub.style.display = 'none';
                                            selSub.innerHTML = '<option value="">Sin oficinas disponibles</option>';
                                            selSub.value = '';
                                            selSub.required = false;
                                        }
                                    })
                                    .catch(err => console.log('Error loading ubigeo cascade:', err));
                            }
                        }

                        // Notificación
                        Swal.fire({
                            icon: 'success',
                            title: '¡Bienvenido de nuevo!',
                            text: hasEnvio ? 'Gracias por tu preferencia, hemos autocompletado tus datos personales y de envío usando tu última compra para ahorrarte tiempo.' : 'Hemos encontrado tus datos personales y los hemos autocompletado.',
                            confirmButtonColor: '#00b1b9'
                        });
                    }
                })
                .catch(err => console.log('Error buscando cliente:', err));
        }
    });

    document.getElementById('form-envio-publico').addEventListener('submit', function(e) {
        const selectDoc = document.getElementById('idTipoDocumento');
        const tipoDocVal = selectDoc ? selectDoc.value : '';
        const isRuc = tipoDocVal === '3';

        const campos = [{
                id: 'idTipoDocumento',
                label: 'Tipo de Documento'
            },
            {
                id: 'numeroDocumento',
                label: 'N° de Documento'
            },
            {
                id: 'nombre',
                label: isRuc ? 'Razón Social' : 'Nombres'
            },
            {
                id: 'telefono',
                label: 'Celular / Teléfono'
            },
            {
                id: 'select-destino',
                label: 'Distrito'
            },
            {
                id: 'select-agencia',
                label: 'Agencia'
            },
        ];

        // Solo exigir apellido paterno si NO es RUC
        if (!isRuc) {
            campos.splice(3, 0, {
                id: 'apellidoPaterno',
                label: 'Apellido Paterno'
            });
        }

        let faltantes = [];
        campos.forEach(c => {
            const el = document.getElementById(c.id);
            if (!el || !el.value || el.value === '') {
                faltantes.push(c.label);
                if (el) el.style.borderColor = '#ef4444';
            } else {
                if (el) el.style.borderColor = '';
            }
        });

        // Limpiar borde de apellido paterno si es RUC
        if (isRuc) {
            const elPaterno = document.getElementById('apellidoPaterno');
            if (elPaterno) elPaterno.style.borderColor = '';
        }

        const chkDomicilio = document.getElementById('entrega_domicilio');
        const esDomicilio = chkDomicilio && chkDomicilio.checked;
        const inputDir = document.getElementById('input-dir');
        const selectSub = document.getElementById('select-subagencia');

        if (esDomicilio) {
            if (inputDir && !inputDir.value.trim()) {
                faltantes.push('Dirección Exacta');
                inputDir.style.borderColor = '#ef4444';
            } else if (inputDir) {
                inputDir.style.borderColor = '';
            }
            if (selectSub) selectSub.style.borderColor = '';
        } else {
            if (inputDir) inputDir.style.borderColor = '';
            if (selectSub && selectSub.required && (!selectSub.value || selectSub.value === '')) {
                faltantes.push('Oficina / Sucursal');
                selectSub.style.borderColor = '#ef4444';
            } else if (selectSub) {
                selectSub.style.borderColor = '';
            }
        }

        if (faltantes.length > 0) {
            e.preventDefault();
            Swal.fire({
                icon: 'error',
                title: 'Campos incompletos',
                html: 'Por favor completa:<br><b>' + faltantes.join(', ') + '</b>',
                confirmButtonColor: '#00b1b9'
            });
            return;
        }

        // Validar formato del documento
        const inputNumDoc = document.getElementById('numeroDocumento');
        const numDocVal = inputNumDoc ? inputNumDoc.value.trim() : '';

        if (tipoDocVal === '1' && !/^[0-9]{8}$/.test(numDocVal)) {
            e.preventDefault();
            inputNumDoc.style.borderColor = '#ef4444';
            Swal.fire({
                icon: 'error',
                title: 'DNI Inválido',
                text: 'El DNI debe tener exactamente 8 dígitos numéricos.',
                confirmButtonColor: '#00b1b9'
            });
            return;
        }

        if (tipoDocVal === '3' && !/^(10|15|17|20)[0-9]{9}$/.test(numDocVal)) {
            e.preventDefault();
            inputNumDoc.style.borderColor = '#ef4444';
            Swal.fire({
                icon: 'error',
                title: 'RUC Inválido',
                text: 'El RUC debe tener 11 dígitos numéricos y comenzar con 10, 15, 17 o 20.',
                confirmButtonColor: '#00b1b9'
            });
            return;
        }

        // Validar campos de receptor si la sección está visible
        const seccionReceptor = document.getElementById('seccion-receptor');
        if (seccionReceptor && seccionReceptor.style.display !== 'none') {
            const receptorNombre = document.getElementById('receptor_nombre').value.trim();
            const receptorDni = document.getElementById('receptor_dni').value.trim();
            let faltantesReceptor = [];
            if (!receptorNombre || receptorNombre.length < 3) faltantesReceptor.push('Nombre del receptor (mín. 3 letras)');
            if (!receptorDni || receptorDni.length !== 8) faltantesReceptor.push('DNI del receptor (8 dígitos)');

            if (faltantesReceptor.length > 0) {
                e.preventDefault();
                if (!receptorNombre || receptorNombre.length < 3) document.getElementById('receptor_nombre').style.borderColor = '#ef4444';
                if (!receptorDni || receptorDni.length !== 8) document.getElementById('receptor_dni').style.borderColor = '#ef4444';
                Swal.fire({
                    icon: 'error',
                    title: 'Datos del receptor incompletos',
                    html: 'Se requieren los datos de quien recibirá el paquete:<br><b>' + faltantesReceptor.join(', ') + '</b>',
                    confirmButtonColor: '#00b1b9'
                });
                return;
            }
        }
        document.getElementById('telefono').style.borderColor = '';
        if (document.getElementById('telefono_registrante')) {
            document.getElementById('telefono_registrante').style.borderColor = '';
        }
        const elTelefono = document.getElementById('telefono');
        const telefonoVal = elTelefono.value.trim();
        if (!elTelefono.readOnly && telefonoVal.length !== 9) {
            e.preventDefault();
            elTelefono.style.borderColor = '#ef4444';
            Swal.fire({
                icon: 'error',
                title: 'Número inválido',
                text: 'El número de celular del destinatario debe tener exactamente 9 dígitos.',
                confirmButtonColor: '#00b1b9'
            });
            return;
        }

        const chkMismoNumero = document.getElementById('mismo_numero');
        const telefonoReg = document.getElementById('telefono_registrante');
        if (chkMismoNumero && !chkMismoNumero.checked && telefonoReg) {
            if (telefonoReg.value.trim().length !== 9) {
                e.preventDefault();
                telefonoReg.style.borderColor = '#ef4444';
                Swal.fire({
                    icon: 'error',
                    title: 'Número de WhatsApp inválido',
                    text: 'Por favor, ingresa el número de 9 dígitos desde el cual te comunicaste.',
                    confirmButtonColor: '#00b1b9'
                });
                return;
            }
        }

        // Deshabilitar botón para evitar doble envío
        const btn = document.getElementById('btn-enviar');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Enviando...';
    });

    function actualizarModoEntrega() {
        const chkDomicilio = document.getElementById('entrega_domicilio');
        const esDomicilio = chkDomicilio && chkDomicilio.checked;
        const containerSub = document.getElementById('container-subagencia');
        const selectSub = document.getElementById('select-subagencia');
        const containerDom = document.getElementById('container-domicilio');
        const inputDir = document.getElementById('input-dir');
        const inputRef = document.getElementById('input-ref');

        if (esDomicilio) {
            // Entrega a domicilio: ocultar y limpiar oficina/sucursal
            if (containerSub) containerSub.style.display = 'none';
            if (selectSub) {
                selectSub.value = '';
                selectSub.disabled = true;
                selectSub.required = false;
                selectSub.style.borderColor = '';
            }
            if (containerDom) containerDom.style.display = 'block';
            if (inputDir) inputDir.required = true;
        } else {
            // Recojo en agencia: ocultar y limpiar dirección a domicilio
            if (containerDom) containerDom.style.display = 'none';
            if (inputDir) {
                inputDir.value = '';
                inputDir.required = false;
                inputDir.style.borderColor = '';
            }
            if (inputRef) inputRef.value = '';

            // Mostrar oficina/sucursal solo si hay opciones cargadas para esta agencia y destino
            const tieneOficinas = selectSub && selectSub.options && selectSub.options.length > 1;
            if (tieneOficinas) {
                if (containerSub) containerSub.style.display = 'block';
                selectSub.disabled = false;
                selectSub.required = true;
            } else {
                if (containerSub) containerSub.style.display = 'none';
                if (selectSub) {
                    selectSub.disabled = true;
                    selectSub.required = false;
                }
            }
        }
    }

    document.getElementById('entrega_domicilio').addEventListener('change', actualizarModoEntrega);
    actualizarModoEntrega();

    document.getElementById('mismo_numero').addEventListener('change', function() {
        const divReg = document.getElementById('div-numero-registrante');
        const inputReg = document.getElementById('telefono_registrante');
        if (this.checked) {
            divReg.style.display = 'none';
            inputReg.value = '';
            inputReg.removeAttribute('required');
        } else {
            divReg.style.display = 'block';
            inputReg.setAttribute('required', 'required');
            inputReg.focus();
        }
    });
</script>
@endpush
