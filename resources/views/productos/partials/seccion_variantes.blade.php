@php
    $tipoVariantePadre = optional($producto->DetalleProducto)->tipo_variante ?: 'COLOR';
    $tipoVarianteHijo = optional($producto->DetalleProducto)->tipo_variante
        ?: (optional(optional($producto->padre)->DetalleProducto)->tipo_variante ?: 'COLOR');
    $specsProductoActual = $producto->Caracteristicas_Producto->keyBy('idCaracteristica');
    $ramProductoActual = optional($producto->VarianteConfig)->ram
        ?: ($specsProductoActual->get(5)?->caracteristicaProducto ?? '');
    $almProductoActual = optional($producto->VarianteConfig)->almacenamiento
        ?: ($specsProductoActual->get(6)?->caracteristicaProducto ?? '');
@endphp

<div class="row border shadow rounded-3 pt-3 pb-3 mb-3 bg-white">
    <div class="mb-3 col-12 d-flex justify-content-between align-items-center">
        <div>
            <h3 class="mb-0">
                <i class="bi bi-diagram-3 text-primary"></i> Sistema de Variantes
                @if ($producto->es_padre)
                    <small class="fs-6 text-muted">({{ $tipoVariantePadre === 'CONFIGURACION' ? 'RAM / Almacenamiento' : 'Colores' }})</small>
                @endif
            </h3>
            <small class="text-muted">Gestiona el contenedor padre y sus variantes hijas asociadas</small>
        </div>
        @if ($producto->es_padre)
        <span class="badge bg-warning text-dark fs-6 px-3 py-2">
            <i class="bi {{ $tipoVariantePadre === 'CONFIGURACION' ? 'bi-cpu-fill' : 'bi-layers-fill' }} me-1"></i>
            PRODUCTO CONTENEDOR PADRE {{ $tipoVariantePadre === 'CONFIGURACION' ? '(RAM / SSD)' : '(COLOR)' }}
        </span>
        @elseif ($producto->idProductoPadre)
        <span class="badge bg-info text-dark fs-6 px-3 py-2">
            <i class="bi {{ $tipoVarianteHijo === 'CONFIGURACION' ? 'bi-cpu-fill' : 'bi-tag-fill' }} me-1"></i> VARIANTE HIJA
        </span>
        @else
        <span class="badge bg-secondary fs-6 px-3 py-2">
            <i class="bi bi-box me-1"></i> PRODUCTO INDIVIDUAL
        </span>
        @endif
    </div>

    {{-- CASO 1: ES PRODUCTO PADRE --}}
    @if ($producto->es_padre)
    <div class="col-12">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h5 class="text-secondary mb-0">
                Variantes Hijas Vinculadas ({{ $producto->variantes->count() }})
            </h5>
            <div class="d-flex flex-wrap gap-2">
                @if ($tipoVariantePadre === 'CONFIGURACION')
                <button type="button" class="btn btn-success btn-sm shadow-sm" data-bs-toggle="modal" data-bs-target="#modalCrearVarianteConfig">
                    <i class="bi bi-cpu-fill me-1"></i> Crear Nueva Configuración (RAM / SSD)
                </button>
                @endif
                <button type="button" class="btn btn-primary btn-sm shadow-sm" data-bs-toggle="modal" data-bs-target="#modalVincularVariante">
                    <i class="bi bi-plus-circle me-1"></i> Vincular Variante Existente
                </button>
            </div>
        </div>

        @if ($tipoVariantePadre === 'CONFIGURACION' && \App\Models\Catalogo\Producto::tituloContieneRamOAlmacenamiento($producto->nombreProducto))
        <div class="alert alert-warning py-2 small mb-3">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>
            <strong>Título con RAM o Almacenamiento detectado:</strong> Este Contenedor Padre es solo de referencia y no admite stock. Retira la RAM y el Almacenamiento del título superior para evitar confusiones al cliente (sugerido: <code>{{ \App\Models\Catalogo\Producto::limpiarTituloConfiguracion($producto->nombreProducto) }}</code>).
        </div>
        @endif

        @if ($producto->variantes->isEmpty())
        <div class="alert alert-warning py-3">
            <i class="bi bi-exclamation-triangle me-1"></i>
            Este producto esta marcado como contenedor Padre pero aun no tiene variantes hijas vinculadas.
        </div>
        @else
        <div class="table-responsive">
            <table class="table table-hover align-middle border">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>{{ $tipoVariantePadre === 'CONFIGURACION' ? 'Configuración (RAM / Almacenamiento)' : 'Color / Variante' }}</th>
                        <th>Modelo</th>
                        <th>Nombre Producto</th>
                        @if ($tipoVariantePadre === 'CONFIGURACION')
                        <th class="text-center">Precio USD</th>
                        @endif
                        <th class="text-center">Stock Fisico</th>
                        <th class="text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($producto->variantes as $idx => $variante)
                    @php
                    $det = $variante->DetalleProducto;
                    $cfg = $variante->VarianteConfig;
                    $colorHex = $det->codigo_color_hex ?? '#6c757d';
                    $colorNombre = $det->valor_variante ?? 'Variante ' . ($idx + 1);
                    @endphp
                    <tr>
                        <td>{{ $idx + 1 }}</td>
                        <td>
                            @if ($tipoVariantePadre === 'CONFIGURACION')
                                <div class="d-flex flex-wrap align-items-center gap-1">
                                    @if ($cfg?->ram)
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                                            <i class="bi bi-memory me-1"></i>{{ $cfg->ram }}
                                        </span>
                                    @endif
                                    @if ($cfg?->almacenamiento)
                                        <span class="badge bg-dark-subtle text-dark border border-secondary-subtle">
                                            <i class="bi bi-hdd me-1"></i>{{ $cfg->almacenamiento }}
                                        </span>
                                    @endif
                                    @if (!$cfg?->ram && !$cfg?->almacenamiento)
                                        <strong>{{ $colorNombre }}</strong>
                                    @endif
                                </div>
                            @else
                                <div class="d-flex align-items-center gap-2">
                                    <span class="d-inline-block rounded-circle border shadow-sm" style="width: 20px; height: 20px; background-color: {{ $colorHex }};"></span>
                                    <strong>{{ $colorNombre }}</strong>
                                    <small class="text-muted">({{ $colorHex }})</small>
                                </div>
                            @endif
                        </td>
                        <td><code>{{ $variante->modelo }}</code></td>
                        <td>
                            <a href="{{ route('producto', [encrypt($variante->idProducto)]) }}" class="text-decoration-none text-dark fw-semibold">
                                {{ $variante->nombreProducto }}
                            </a>
                            <small class="text-muted d-block">ID: {{ $variante->idProducto }} | Codigo: {{ $variante->codigoProducto }}</small>
                        </td>
                        @if ($tipoVariantePadre === 'CONFIGURACION')
                        <td class="text-center fw-bold text-success">
                            ${{ number_format((float) $variante->precioDolar, 2) }}
                        </td>
                        @endif
                        <td class="text-center">
                            <span class="badge {{ $variante->stockTotal() > 0 ? 'bg-success' : 'bg-secondary' }} fs-6">
                                {{ $variante->stockTotal() }}
                            </span>
                        </td>
                        <td class="text-center">
                            <a href="{{ route('producto', [encrypt($variante->idProducto)]) }}" class="btn btn-outline-primary btn-sm me-1" title="Ver producto">
                                <i class="bi bi-eye"></i>
                            </a>
                            <form action="{{ route('producto.desvincular_variante', [encrypt($variante->idProducto)]) }}" method="POST" class="d-inline" onsubmit="return confirm('¿Seguro de desvincular esta variante del producto padre?');">
                                @csrf
                                <button type="submit" class="btn btn-outline-danger btn-sm" title="Desvincular del padre">
                                    <i class="bi bi-x-circle"></i> Desvincular
                                </button>
                            </form>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>

    {{-- CASO 2: ES VARIANTE HIJA --}}
    @elseif ($producto->idProductoPadre && $producto->padre)
    <div class="col-12">
        <div class="alert alert-info d-flex justify-content-between align-items-center mb-0">
            <div>
                <h5 class="alert-heading mb-1">
                    <i class="bi bi-link-45deg"></i> Variante de:
                    <a href="{{ route('producto', [encrypt($producto->padre->idProducto)]) }}" class="fw-bold text-decoration-underline text-dark">
                        {{ $producto->padre->nombreProducto }} ({{ $producto->padre->modelo }})
                    </a>
                </h5>
                @if ($tipoVarianteHijo === 'CONFIGURACION')
                <div class="mt-2 d-flex flex-wrap align-items-center gap-2">
                    <span>Configuración:</span>
                    @if (optional($producto->VarianteConfig)->ram)
                        <span class="badge bg-primary fs-6">
                            <i class="bi bi-memory me-1"></i>{{ $producto->VarianteConfig->ram }}
                        </span>
                    @endif
                    @if (optional($producto->VarianteConfig)->almacenamiento)
                        <span class="badge bg-dark fs-6">
                            <i class="bi bi-hdd me-1"></i>{{ $producto->VarianteConfig->almacenamiento }}
                        </span>
                    @endif
                    @if (!optional($producto->VarianteConfig)->ram && !optional($producto->VarianteConfig)->almacenamiento)
                        <strong>{{ optional($producto->DetalleProducto)->valor_variante ?: 'Sin configuración' }}</strong>
                    @endif
                </div>
                @else
                <div class="mt-2 d-flex align-items-center gap-2">
                    <span>Color configurado:</span>
                    <span class="d-inline-block rounded-circle border shadow-sm" style="width: 18px; height: 18px; background-color: {{ optional($producto->DetalleProducto)->codigo_color_hex ?? '#6c757d' }};"></span>
                    <strong>{{ optional($producto->DetalleProducto)->valor_variante ?: 'Sin color' }}</strong>
                    <span class="text-muted">({{ optional($producto->DetalleProducto)->codigo_color_hex ?: '#------' }})</span>
                </div>
                @endif
            </div>
            <div>
                <form action="{{ route('producto.desvincular_variante', [encrypt($producto->idProducto)]) }}" method="POST" onsubmit="return confirm('¿Seguro de desvincular este producto de su contenedor padre?');">
                    @csrf
                    <button type="submit" class="btn btn-outline-danger btn-sm shadow-sm">
                        <i class="bi bi-unlink"></i> Desvincular del Padre
                    </button>
                </form>
            </div>
        </div>
    </div>

    {{-- CASO 3: ES PRODUCTO INDIVIDUAL (SIMPLE) --}}
    @else
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center p-3 bg-light rounded border">
            <div>
                <p class="mb-0 text-muted">
                    Este producto no esta asociado a ninguna familia de variantes. Puedes vincularlo como hijo a un producto padre existente.
                </p>
            </div>
            <button type="button" class="btn btn-outline-primary btn-sm shadow-sm" data-bs-toggle="modal" data-bs-target="#modalVincularAPadre">
                <i class="bi bi-link me-1"></i> Vincular a un Contenedor Padre
            </button>
        </div>
    </div>
    @endif
</div>

{{-- MODAL PARA VINCULAR VARIANTE (DESDE LA VISTA DEL PADRE) --}}
@if ($producto->es_padre)
<div class="modal fade" id="modalVincularVariante" tabindex="-1" aria-labelledby="modalVincularVarianteLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form action="{{ route('producto.vincular_variante', [encrypt($producto->idProducto)]) }}" method="POST">
            @csrf
            <div class="modal-content shadow border-0">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="modalVincularVarianteLabel">
                        <i class="bi bi-diagram-3 me-1"></i> Vincular Variante al Padre {{ $producto->modelo }}
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="mb-3 position-relative">
                        <label class="form-label fw-bold">1. Buscar Producto Hijo (por Modelo o Nombre):</label>
                        <input type="text" class="form-control form-control-lg" id="inputBuscarHijo" placeholder="Escribe el modelo (ej. TE-8038N)..." autocomplete="off" oninput="buscarProductoParaVariante(this.value, 'listaSugerenciasHijo', 'idProductoHijoSeleccionado', 'textoHijoSeleccionado')">
                        <ul class="list-group shadow w-100 position-absolute" id="listaSugerenciasHijo" style="z-index: 1050; max-height: 200px; overflow-y: auto;"></ul>
                    </div>

                    <div class="alert alert-secondary py-2 mb-3">
                        <span class="text-muted">Producto Seleccionado:</span>
                        <strong id="textoHijoSeleccionado" class="text-primary d-block">Ninguno seleccionado</strong>
                        <input type="hidden" name="idProductoHijo" id="idProductoHijoSeleccionado" required>
                    </div>

                    @if ($tipoVariantePadre === 'CONFIGURACION')
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold">2. Memoria RAM:</label>
                            <input type="text" name="variante_ram" id="inputRamModalHijo" class="form-control" placeholder="Ej. 8 GB, 16 GB, 32 GB..." required maxlength="40">
                            <div class="d-flex flex-wrap gap-1 mt-2">
                                @foreach(['8 GB', '12 GB', '16 GB', '24 GB', '32 GB', '64 GB'] as $ramOpt)
                                    <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 rounded-pill" style="font-size: 0.75rem;" onclick="document.getElementById('inputRamModalHijo').value = '{{ $ramOpt }}'">{{ $ramOpt }}</button>
                                @endforeach
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold">3. Almacenamiento:</label>
                            <input type="text" name="variante_almacenamiento" id="inputAlmModalHijo" class="form-control" placeholder="Ej. 512 GB SSD, 1 TB SSD..." required maxlength="40">
                            <div class="d-flex flex-wrap gap-1 mt-2">
                                @foreach(['256 GB SSD', '512 GB SSD', '1 TB SSD', '2 TB SSD'] as $almOpt)
                                    <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 rounded-pill" style="font-size: 0.75rem;" onclick="document.getElementById('inputAlmModalHijo').value = '{{ $almOpt }}'">{{ $almOpt }}</button>
                                @endforeach
                            </div>
                        </div>
                    </div>
                    @else
                    <div class="row g-3 align-items-end">
                        <div class="col-md-8">
                            <label class="form-label fw-bold">2. Nombre del Color / Variante:</label>
                            <input type="text" name="color" id="inputColorModalHijo" class="form-control" placeholder="Ej. Negro, Gris, Rose Gold, Blanco..." required oninput="autoDetectarColorPorTexto(this.value, 'pickerColorHex', 'inputColorHex')">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">3. Color de la bolita:</label>
                            <div class="d-flex align-items-center gap-2">
                                <input type="color" class="form-control form-control-color p-1 shadow-xs" id="pickerColorHex" value="#1a1a1a" style="width: 44px; height: 38px; cursor: pointer;" title="Haz clic para afinar el tono visual" oninput="document.getElementById('inputColorHex').value = this.value">
                                <input type="hidden" name="color_hex" id="inputColorHex" value="#1a1a1a" required>
                                <small class="text-muted" style="font-size: 0.72rem; line-height: 1.1;">Clic para afinar tono</small>
                            </div>
                        </div>

                        {{-- Selector Rápido de Colores (1 clic) --}}
                        <div class="col-12 mt-1">
                            <small class="text-muted d-block mb-1" style="font-size: 0.72rem;">Colores sugeridos (1 clic):</small>
                            <div class="d-flex flex-wrap gap-1">
                                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 rounded-pill d-inline-flex align-items-center gap-1" style="font-size: 0.75rem;" onclick="aplicarColorRapido('Negro', '#1a1a1a', 'inputColorModalHijo', 'pickerColorHex', 'inputColorHex')">
                                    <span class="rounded-circle d-inline-block" style="width: 10px; height: 10px; background-color: #1a1a1a; border: 1px solid #fff;"></span> Negro
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 rounded-pill d-inline-flex align-items-center gap-1" style="font-size: 0.75rem;" onclick="aplicarColorRapido('Blanco', '#ffffff', 'inputColorModalHijo', 'pickerColorHex', 'inputColorHex')">
                                    <span class="rounded-circle d-inline-block" style="width: 10px; height: 10px; background-color: #ffffff; border: 1px solid #ccc;"></span> Blanco
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 rounded-pill d-inline-flex align-items-center gap-1" style="font-size: 0.75rem;" onclick="aplicarColorRapido('Gris', '#6c757d', 'inputColorModalHijo', 'pickerColorHex', 'inputColorHex')">
                                    <span class="rounded-circle d-inline-block" style="width: 10px; height: 10px; background-color: #6c757d; border: 1px solid #fff;"></span> Gris
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 rounded-pill d-inline-flex align-items-center gap-1" style="font-size: 0.75rem;" onclick="aplicarColorRapido('Plata', '#c0c0c0', 'inputColorModalHijo', 'pickerColorHex', 'inputColorHex')">
                                    <span class="rounded-circle d-inline-block" style="width: 10px; height: 10px; background-color: #c0c0c0; border: 1px solid #aaa;"></span> Plata
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 rounded-pill d-inline-flex align-items-center gap-1" style="font-size: 0.75rem;" onclick="aplicarColorRapido('Azul', '#0d6efd', 'inputColorModalHijo', 'pickerColorHex', 'inputColorHex')">
                                    <span class="rounded-circle d-inline-block" style="width: 10px; height: 10px; background-color: #0d6efd; border: 1px solid #fff;"></span> Azul
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 rounded-pill d-inline-flex align-items-center gap-1" style="font-size: 0.75rem;" onclick="aplicarColorRapido('Rojo', '#dc3545', 'inputColorModalHijo', 'pickerColorHex', 'inputColorHex')">
                                    <span class="rounded-circle d-inline-block" style="width: 10px; height: 10px; background-color: #dc3545; border: 1px solid #fff;"></span> Rojo
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 rounded-pill d-inline-flex align-items-center gap-1" style="font-size: 0.75rem;" onclick="aplicarColorRapido('Dorado', '#d4af37', 'inputColorModalHijo', 'pickerColorHex', 'inputColorHex')">
                                    <span class="rounded-circle d-inline-block" style="width: 10px; height: 10px; background-color: #d4af37; border: 1px solid #fff;"></span> Dorado
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 rounded-pill d-inline-flex align-items-center gap-1" style="font-size: 0.75rem;" onclick="aplicarColorRapido('Rose Gold', '#e83e8c', 'inputColorModalHijo', 'pickerColorHex', 'inputColorHex')">
                                    <span class="rounded-circle d-inline-block" style="width: 10px; height: 10px; background-color: #e83e8c; border: 1px solid #fff;"></span> Rose Gold
                                </button>
                            </div>
                        </div>
                    </div>
                    @endif
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success px-4" id="btnConfirmarVincularHijo" disabled>
                        <i class="bi bi-check2-circle me-1"></i> Vincular como Variante
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

{{-- MODAL PARA CLONAR / CREAR NUEVA CONFIGURACION RAM + SSD DESDE EL PADRE --}}
@if ($tipoVariantePadre === 'CONFIGURACION')
@php
    $plantillaDefault = $producto->variantes->first() ?: $producto;
    $precioBaseDefault = (float) ($plantillaDefault->precioDolar ?: $producto->precioDolar ?: 0);
@endphp
<div class="modal fade" id="modalCrearVarianteConfig" tabindex="-1" aria-labelledby="modalCrearVarianteConfigLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form action="{{ route('producto.crear_variante_configuracion', [encrypt($producto->idProducto)]) }}" method="POST">
            @csrf
            <div class="modal-content shadow border-0">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title" id="modalCrearVarianteConfigLabel">
                        <i class="bi bi-cpu-fill me-1"></i> Crear Nueva Configuración (RAM / Almacenamiento)
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="alert alert-light border small text-muted py-2 mb-3">
                        <i class="bi bi-info-circle text-success me-1"></i>
                        Clona imágenes, marca, categoría, descripción y procesador/pantalla de la laptop base, actualizando automáticamente su <strong>RAM</strong>, <strong>Almacenamiento</strong> y <strong>Precio USD</strong>.
                    </div>

                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label fw-bold">1. Plantilla / Laptop Base para clonar:</label>
                            <select name="idProductoBase" id="selectPlantillaConfig" class="form-select" onchange="actualizarSugerenciasNuevaConfig()">
                                @foreach($producto->variantes as $varItem)
                                    <option value="{{ $varItem->idProducto }}" data-precio="{{ (float) $varItem->precioDolar }}" data-modelo="{{ $varItem->modelo ?: $producto->modelo }}" data-partnumber="{{ ($varItem->partNumber && $varItem->partNumber !== '0') ? $varItem->partNumber : $producto->partNumber }}">
                                        {{ $varItem->modelo }} — {{ optional($varItem->DetalleProducto)->valor_variante ?: 'Variante' }} (${{ number_format((float) $varItem->precioDolar, 2) }})
                                    </option>
                                @endforeach
                                <option value="{{ $producto->idProducto }}" data-precio="{{ (float) $producto->precioDolar }}" data-modelo="{{ $producto->modelo }}" data-partnumber="{{ ($producto->partNumber && $producto->partNumber !== '0') ? $producto->partNumber : $producto->modelo }}" {{ $producto->variantes->isEmpty() ? 'selected' : '' }}>
                                    [Padre] {{ $producto->modelo }} (${{ number_format((float) $producto->precioDolar, 2) }})
                                </option>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-bold">2. Nueva Memoria RAM:</label>
                            <input type="text" name="variante_ram" id="inputNuevoConfigRam" class="form-control" placeholder="Ej. 16 GB, 32 GB..." required maxlength="40" oninput="actualizarSugerenciasNuevaConfig()">
                            <div class="d-flex flex-wrap gap-1 mt-2">
                                @foreach(['8 GB', '12 GB', '16 GB', '24 GB', '32 GB', '64 GB'] as $ramOpt)
                                    <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 rounded-pill" style="font-size: 0.75rem;" onclick="seleccionarChipNuevaConfig('inputNuevoConfigRam', '{{ $ramOpt }}')">{{ $ramOpt }}</button>
                                @endforeach
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-bold">3. Nuevo Almacenamiento:</label>
                            <input type="text" name="variante_almacenamiento" id="inputNuevoConfigAlm" class="form-control" placeholder="Ej. 512 GB SSD, 1 TB SSD..." required maxlength="40" oninput="actualizarSugerenciasNuevaConfig()">
                            <div class="d-flex flex-wrap gap-1 mt-2">
                                @foreach(['256 GB SSD', '512 GB SSD', '1 TB SSD', '2 TB SSD'] as $almOpt)
                                    <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 rounded-pill" style="font-size: 0.75rem;" onclick="seleccionarChipNuevaConfig('inputNuevoConfigAlm', '{{ $almOpt }}')">{{ $almOpt }}</button>
                                @endforeach
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-bold">Incremento rápido (+$ USD sobre base):</label>
                            <div class="input-group">
                                <span class="input-group-text">+$</span>
                                <input type="number" step="0.01" id="inputIncrementoDolarConfig" class="form-control" placeholder="0.00 (opcional)" oninput="recalcularPrecioFinalNuevaConfig()">
                            </div>
                            <small class="text-muted">Opcional: suma este monto al precio USD de la plantilla.</small>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-bold">4. Precio Final USD:</label>
                            <div class="input-group">
                                <span class="input-group-text">$</span>
                                <input type="number" step="0.01" min="0" name="precioDolar" id="inputPrecioDolarNuevoConfig" class="form-control fw-bold" value="{{ number_format($precioBaseDefault, 2, '.', '') }}" required>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-bold">Modelo (Editable / Único):</label>
                            <input type="text" name="modelo" id="inputModeloNuevoConfig" class="form-control" maxlength="100" placeholder="Se autogenera si se deja vacío" oninput="this.dataset.manualEdited = '1'">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-bold">Part Number (Editable / Único):</label>
                            <input type="text" name="partNumber" id="inputPartNumberNuevoConfig" class="form-control" maxlength="100" placeholder="Ej. PN-16GB-1TB (autogenerado)" oninput="this.dataset.manualEdited = '1'">
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-bold">Nombre de Producto (Web):</label>
                            <input type="text" name="nombreProducto" id="inputNombreNuevoConfig" class="form-control" maxlength="255" placeholder="Se autogenera con RAM y SSD" oninput="this.dataset.manualEdited = '1'">
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success px-4 shadow-sm">
                        <i class="bi bi-check2-circle me-1"></i> Crear y Vincular Configuración
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
@endif
@endif

{{-- MODAL PARA VINCULAR ESTE PRODUCTO A UN PADRE (DESDE LA VISTA INDIVIDUAL) --}}
@if (!$producto->es_padre && !$producto->idProductoPadre)
<div class="modal fade" id="modalVincularAPadre" tabindex="-1" aria-labelledby="modalVincularAPadreLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form action="" id="formVincularAPadre" method="POST">
            @csrf
            <div class="modal-content shadow border-0">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="modalVincularAPadreLabel">
                        <i class="bi bi-diagram-3 me-1"></i> Vincular {{ $producto->modelo }} a un Contenedor Padre
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <input type="hidden" name="idProductoHijo" value="{{ $producto->idProducto }}">

                    <div class="mb-3 position-relative">
                        <label class="form-label fw-bold">1. Buscar Contenedor Padre (por Modelo o Nombre):</label>
                        <input type="text" class="form-control form-control-lg" id="inputBuscarPadre" placeholder="Escribe el modelo padre..." autocomplete="off" oninput="buscarPadreParaVariante(this.value)">
                        <ul class="list-group shadow w-100 position-absolute" id="listaSugerenciasPadre" style="z-index: 1050; max-height: 200px; overflow-y: auto;"></ul>
                    </div>

                    <div class="alert alert-secondary py-2 mb-3">
                        <span class="text-muted">Padre Seleccionado:</span>
                        <strong id="textoPadreSeleccionado" class="text-primary d-block">Ninguno seleccionado</strong>
                    </div>

                    {{-- Sub-bloque COLOR --}}
                    <div class="row g-3 align-items-end" id="bloqueVincularAPadreColor">
                        <div class="col-md-8">
                            <label class="form-label fw-bold">2. Nombre del Color para este producto:</label>
                            <input type="text" name="color" id="inputColorModalPadre" class="form-control" placeholder="Ej. Negro, Titanio, Azul..." required oninput="autoDetectarColorPorTexto(this.value, 'pickerColorHexPadre', 'inputColorHexPadre')">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">3. Color de la bolita:</label>
                            <div class="d-flex align-items-center gap-2">
                                <input type="color" class="form-control form-control-color p-1 shadow-xs" id="pickerColorHexPadre" value="#1a1a1a" style="width: 44px; height: 38px; cursor: pointer;" title="Haz clic para afinar el tono visual" oninput="document.getElementById('inputColorHexPadre').value = this.value">
                                <input type="hidden" name="color_hex" id="inputColorHexPadre" value="#1a1a1a" required>
                                <small class="text-muted" style="font-size: 0.72rem; line-height: 1.1;">Clic para afinar tono</small>
                            </div>
                        </div>

                        {{-- Selector Rápido de Colores (1 clic) --}}
                        <div class="col-12 mt-1">
                            <small class="text-muted d-block mb-1" style="font-size: 0.72rem;">Colores sugeridos (1 clic):</small>
                            <div class="d-flex flex-wrap gap-1">
                                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 rounded-pill d-inline-flex align-items-center gap-1" style="font-size: 0.75rem;" onclick="aplicarColorRapido('Negro', '#1a1a1a', 'inputColorModalPadre', 'pickerColorHexPadre', 'inputColorHexPadre')">
                                    <span class="rounded-circle d-inline-block" style="width: 10px; height: 10px; background-color: #1a1a1a; border: 1px solid #fff;"></span> Negro
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 rounded-pill d-inline-flex align-items-center gap-1" style="font-size: 0.75rem;" onclick="aplicarColorRapido('Blanco', '#ffffff', 'inputColorModalPadre', 'pickerColorHexPadre', 'inputColorHexPadre')">
                                    <span class="rounded-circle d-inline-block" style="width: 10px; height: 10px; background-color: #ffffff; border: 1px solid #ccc;"></span> Blanco
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 rounded-pill d-inline-flex align-items-center gap-1" style="font-size: 0.75rem;" onclick="aplicarColorRapido('Gris', '#6c757d', 'inputColorModalPadre', 'pickerColorHexPadre', 'inputColorHexPadre')">
                                    <span class="rounded-circle d-inline-block" style="width: 10px; height: 10px; background-color: #6c757d; border: 1px solid #fff;"></span> Gris
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 rounded-pill d-inline-flex align-items-center gap-1" style="font-size: 0.75rem;" onclick="aplicarColorRapido('Plata', '#c0c0c0', 'inputColorModalPadre', 'pickerColorHexPadre', 'inputColorHexPadre')">
                                    <span class="rounded-circle d-inline-block" style="width: 10px; height: 10px; background-color: #c0c0c0; border: 1px solid #aaa;"></span> Plata
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 rounded-pill d-inline-flex align-items-center gap-1" style="font-size: 0.75rem;" onclick="aplicarColorRapido('Azul', '#0d6efd', 'inputColorModalPadre', 'pickerColorHexPadre', 'inputColorHexPadre')">
                                    <span class="rounded-circle d-inline-block" style="width: 10px; height: 10px; background-color: #0d6efd; border: 1px solid #fff;"></span> Azul
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 rounded-pill d-inline-flex align-items-center gap-1" style="font-size: 0.75rem;" onclick="aplicarColorRapido('Rojo', '#dc3545', 'inputColorModalPadre', 'pickerColorHexPadre', 'inputColorHexPadre')">
                                    <span class="rounded-circle d-inline-block" style="width: 10px; height: 10px; background-color: #dc3545; border: 1px solid #fff;"></span> Rojo
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 rounded-pill d-inline-flex align-items-center gap-1" style="font-size: 0.75rem;" onclick="aplicarColorRapido('Dorado', '#d4af37', 'inputColorModalPadre', 'pickerColorHexPadre', 'inputColorHexPadre')">
                                    <span class="rounded-circle d-inline-block" style="width: 10px; height: 10px; background-color: #d4af37; border: 1px solid #fff;"></span> Dorado
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 rounded-pill d-inline-flex align-items-center gap-1" style="font-size: 0.75rem;" onclick="aplicarColorRapido('Rose Gold', '#e83e8c', 'inputColorModalPadre', 'pickerColorHexPadre', 'inputColorHexPadre')">
                                    <span class="rounded-circle d-inline-block" style="width: 10px; height: 10px; background-color: #e83e8c; border: 1px solid #fff;"></span> Rose Gold
                                </button>
                            </div>
                        </div>
                    </div>

                    {{-- Sub-bloque CONFIGURACION (RAM / Almacenamiento) --}}
                    <div class="row g-3" id="bloqueVincularAPadreConfig" style="display: none;">
                        <div class="col-md-6">
                            <label class="form-label fw-bold">2. Memoria RAM de este producto:</label>
                            <input type="text" name="variante_ram" id="inputRamModalPadre" class="form-control" value="{{ $ramProductoActual }}" placeholder="Ej. 8 GB, 16 GB..." maxlength="40" disabled>
                            <div class="d-flex flex-wrap gap-1 mt-2">
                                @foreach(['8 GB', '12 GB', '16 GB', '24 GB', '32 GB', '64 GB'] as $ramOpt)
                                    <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 rounded-pill" style="font-size: 0.75rem;" onclick="document.getElementById('inputRamModalPadre').value = '{{ $ramOpt }}'">{{ $ramOpt }}</button>
                                @endforeach
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold">3. Almacenamiento de este producto:</label>
                            <input type="text" name="variante_almacenamiento" id="inputAlmModalPadre" class="form-control" value="{{ $almProductoActual }}" placeholder="Ej. 512 GB SSD, 1 TB SSD..." maxlength="40" disabled>
                            <div class="d-flex flex-wrap gap-1 mt-2">
                                @foreach(['256 GB SSD', '512 GB SSD', '1 TB SSD', '2 TB SSD'] as $almOpt)
                                    <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 rounded-pill" style="font-size: 0.75rem;" onclick="document.getElementById('inputAlmModalPadre').value = '{{ $almOpt }}'">{{ $almOpt }}</button>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success px-4" id="btnConfirmarVincularPadre" disabled>
                        <i class="bi bi-check2-circle me-1"></i> Vincular a este Padre
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
@endif

<script>
    if (typeof DICCIONARIO_COLORES_RAPIDOS === 'undefined') {
        window.DICCIONARIO_COLORES_RAPIDOS = {
            'negro': '#1a1a1a',
            'black': '#1a1a1a',
            'blanco': '#ffffff',
            'white': '#ffffff',
            'gris': '#6c757d',
            'gray': '#6c757d',
            'plata': '#c0c0c0',
            'silver': '#c0c0c0',
            'azul': '#0d6efd',
            'blue': '#0d6efd',
            'rojo': '#dc3545',
            'red': '#dc3545',
            'verde': '#198754',
            'green': '#198754',
            'dorado': '#d4af37',
            'gold': '#d4af37',
            'rosa': '#e83e8c',
            'pink': '#e83e8c',
            'rose': '#e83e8c',
            'amarillo': '#ffc107',
            'yellow': '#ffc107',
            'naranja': '#fd7e14',
            'orange': '#fd7e14',
            'morado': '#6f42c1',
            'purpura': '#6f42c1',
            'titanio': '#878681'
        };
    }

    if (typeof aplicarColorRapido === 'undefined') {
        window.aplicarColorRapido = function(nombre, hex, inputNombreId, pickerId, hiddenHexId) {
            const inputNombre = document.getElementById(inputNombreId);
            const picker = document.getElementById(pickerId);
            const hiddenHex = document.getElementById(hiddenHexId);
            if (inputNombre) inputNombre.value = nombre;
            if (picker) picker.value = hex;
            if (hiddenHex) hiddenHex.value = hex;
        };
    }

    if (typeof autoDetectarColorPorTexto === 'undefined') {
        window.autoDetectarColorPorTexto = function(texto, pickerId, hiddenHexId) {
            const clean = texto.toLowerCase().trim();
            for (const [key, hex] of Object.entries(window.DICCIONARIO_COLORES_RAPIDOS)) {
                if (clean.includes(key)) {
                    const picker = document.getElementById(pickerId);
                    const hiddenHex = document.getElementById(hiddenHexId);
                    if (picker) picker.value = hex;
                    if (hiddenHex) hiddenHex.value = hex;
                    break;
                }
            }
        };
    }

    function buscarProductoParaVariante(query, ulId, hiddenId, textId) {
        let ul = document.getElementById(ulId);
        if (!ul) return;
        if (query.length < 2) {
            ul.innerHTML = '';
            return;
        }
        const currentId = {{ (int) $producto->idProducto }};
        const idGrupoActual = {{ (int) $producto->idGrupo }};
        fetch(`/productos/searchmodelproduct?query=${encodeURIComponent(query)}&vendibles=1&idGrupo=${idGrupoActual}&exclude_padre=${currentId}`)
            .then(r => r.json())
            .then(data => {
                ul.innerHTML = '';
                const items = Array.isArray(data) ? data.filter(item => item.idProducto !== currentId) : [];
                if (items.length === 0) {
                    ul.innerHTML = '<li class="list-group-item text-muted small">No se encontraron productos disponibles en este grupo.</li>';
                    return;
                }
                items.forEach(item => {
                    let li = document.createElement('li');
                    li.classList.add('list-group-item', 'list-group-item-action', 'cursor-pointer');
                    li.innerHTML = `<strong>${item.modelo}</strong> - <small class="text-muted">${item.nombreProducto || ''}</small>`;
                    li.onclick = function() {
                        document.getElementById(hiddenId).value = item.idProducto;
                        document.getElementById(textId).textContent = `${item.modelo} - ${item.nombreProducto || ''} (ID: ${item.idProducto})`;
                        const inputRamHijo = document.getElementById('inputRamModalHijo');
                        const inputAlmHijo = document.getElementById('inputAlmModalHijo');
                        if (inputRamHijo && item.ram_actual) inputRamHijo.value = item.ram_actual;
                        if (inputAlmHijo && item.almacenamiento_actual) inputAlmHijo.value = item.almacenamiento_actual;
                        document.getElementById('btnConfirmarVincularHijo').disabled = false;
                        ul.innerHTML = '';
                    };
                    ul.appendChild(li);
                });
            });
    }

    function seleccionarChipNuevaConfig(inputId, valor) {
        const input = document.getElementById(inputId);
        if (input) {
            input.value = valor;
            actualizarSugerenciasNuevaConfig();
        }
    }

    function recalcularPrecioFinalNuevaConfig() {
        const selectBase = document.getElementById('selectPlantillaConfig');
        const inputInc = document.getElementById('inputIncrementoDolarConfig');
        const inputPrecio = document.getElementById('inputPrecioDolarNuevoConfig');
        if (!selectBase || !inputPrecio) return;

        const option = selectBase.options[selectBase.selectedIndex];
        const precioBase = parseFloat(option?.dataset?.precio || '0') || 0;
        const inc = parseFloat(inputInc?.value || '0') || 0;
        inputPrecio.value = (precioBase + inc).toFixed(2);
    }

    function actualizarSugerenciasNuevaConfig() {
        const selectBase = document.getElementById('selectPlantillaConfig');
        const inputRam = document.getElementById('inputNuevoConfigRam');
        const inputAlm = document.getElementById('inputNuevoConfigAlm');
        const inputModelo = document.getElementById('inputModeloNuevoConfig');
        const inputPartNumber = document.getElementById('inputPartNumberNuevoConfig');
        const inputNombre = document.getElementById('inputNombreNuevoConfig');
        const inputInc = document.getElementById('inputIncrementoDolarConfig');

        if (inputInc && inputInc.value !== '') {
            recalcularPrecioFinalNuevaConfig();
        } else if (selectBase) {
            const option = selectBase.options[selectBase.selectedIndex];
            const precioBase = parseFloat(option?.dataset?.precio || '0') || 0;
            const inputPrecio = document.getElementById('inputPrecioDolarNuevoConfig');
            if (inputPrecio && precioBase > 0 && !inputInc?.value) {
                inputPrecio.value = precioBase.toFixed(2);
            }
        }

        const ram = (inputRam?.value || '').trim();
        const alm = (inputAlm?.value || '').trim();
        const option = selectBase?.options[selectBase.selectedIndex];
        const limpiarSufijoConfig = (valor) => (valor || '').trim().replace(/-\d+GB-\d+(?:GB|TB)(?:SSD)?(?:-\d+)?$/i, '');
        const modeloBase = limpiarSufijoConfig(option?.dataset?.modelo || @json($producto->modelo));
        const pnBase = limpiarSufijoConfig(option?.dataset?.partnumber || @json($producto->partNumber ?: $producto->modelo));
        const nombreBase = @json(\App\Models\Catalogo\Producto::limpiarTituloConfiguracion($producto->nombreProducto)).trim();

        const sRam = ram.toUpperCase().replace(/[^A-Z0-9]/g, '');
        const sAlm = alm.replace(/\s*SSD\b/i, '').toUpperCase().replace(/[^A-Z0-9]/g, '');

        if (inputModelo && inputModelo.dataset.manualEdited !== '1') {
            if (ram || alm) {
                inputModelo.value = [modeloBase, sRam, sAlm].filter(Boolean).join('-').slice(0, 100);
            } else {
                inputModelo.value = '';
            }
        }

        if (inputPartNumber && inputPartNumber.dataset.manualEdited !== '1') {
            if (ram || alm) {
                inputPartNumber.value = [pnBase || modeloBase, sRam, sAlm].filter(Boolean).join('-').slice(0, 100);
            } else {
                inputPartNumber.value = '';
            }
        }

        if (inputNombre && inputNombre.dataset.manualEdited !== '1') {
            if (ram && alm) {
                inputNombre.value = `${nombreBase} (${ram} RAM / ${alm})`.slice(0, 255);
            } else {
                inputNombre.value = '';
            }
        }
    }

    function aplicarTipoPadreEnModalIndividual(tipoVariante) {
        const esConfig = String(tipoVariante || '').toUpperCase() === 'CONFIGURACION';
        const bloqueColor = document.getElementById('bloqueVincularAPadreColor');
        const bloqueConfig = document.getElementById('bloqueVincularAPadreConfig');
        const inputColor = document.getElementById('inputColorModalPadre');
        const inputColorHex = document.getElementById('inputColorHexPadre');
        const inputRam = document.getElementById('inputRamModalPadre');
        const inputAlm = document.getElementById('inputAlmModalPadre');

        if (bloqueColor) bloqueColor.style.display = esConfig ? 'none' : 'flex';
        if (bloqueConfig) bloqueConfig.style.display = esConfig ? 'flex' : 'none';

        if (inputColor) {
            inputColor.required = !esConfig;
            inputColor.disabled = esConfig;
        }
        if (inputColorHex) {
            inputColorHex.required = !esConfig;
            inputColorHex.disabled = esConfig;
        }
        if (inputRam) {
            inputRam.required = esConfig;
            inputRam.disabled = !esConfig;
        }
        if (inputAlm) {
            inputAlm.required = esConfig;
            inputAlm.disabled = !esConfig;
        }
    }

    function buscarPadreParaVariante(query) {
        let ul = document.getElementById('listaSugerenciasPadre');
        if (!ul) return;
        if (query.length < 2) {
            ul.innerHTML = '';
            return;
        }
        const currentId = {{ (int) $producto->idProducto }};
        const idGrupoActual = {{ (int) $producto->idGrupo }};
        fetch(`/productos/searchmodelproduct?query=${encodeURIComponent(query)}&solo_padres=1&idGrupo=${idGrupoActual}`)
            .then(r => r.json())
            .then(data => {
                ul.innerHTML = '';
                const items = Array.isArray(data) ? data.filter(item => item.idProducto !== currentId) : [];
                if (items.length === 0) {
                    ul.innerHTML = '<li class="list-group-item text-muted small">No se encontraron contenedores padre en este grupo.</li>';
                    return;
                }
                items.forEach(item => {
                    const esConfig = String(item.tipo_variante || '').toUpperCase() === 'CONFIGURACION';
                    const badgeTipo = esConfig
                        ? '<span class="badge bg-info text-dark ms-1">RAM/SSD</span>'
                        : '<span class="badge bg-secondary ms-1">COLOR</span>';
                    let li = document.createElement('li');
                    li.classList.add('list-group-item', 'list-group-item-action', 'cursor-pointer');
                    li.innerHTML = `<strong>${item.modelo}</strong> ${item.es_padre ? '<span class="badge bg-warning text-dark ms-1">PADRE</span>' : ''} ${badgeTipo} - <small class="text-muted">${item.nombreProducto || ''}</small>`;
                    li.onclick = function() {
                        document.getElementById('formVincularAPadre').action = `/producto/${encodeURIComponent(item.idProducto)}/vincular-variante`;
                        document.getElementById('textoPadreSeleccionado').textContent = `${item.modelo} - ${item.nombreProducto || ''} (ID: ${item.idProducto})`;
                        aplicarTipoPadreEnModalIndividual(item.tipo_variante || 'COLOR');
                        document.getElementById('btnConfirmarVincularPadre').disabled = false;
                        ul.innerHTML = '';
                    };
                    ul.appendChild(li);
                });
            });
    }

    document.addEventListener('click', function(e) {
        const listHijo = document.getElementById('listaSugerenciasHijo');
        const inputHijo = document.getElementById('inputBuscarHijo');
        if (listHijo && inputHijo && !listHijo.contains(e.target) && e.target !== inputHijo) {
            listHijo.innerHTML = '';
        }
        const listPadre = document.getElementById('listaSugerenciasPadre');
        const inputPadre = document.getElementById('inputBuscarPadre');
        if (listPadre && inputPadre && !listPadre.contains(e.target) && e.target !== inputPadre) {
            listPadre.innerHTML = '';
        }
    });
</script>