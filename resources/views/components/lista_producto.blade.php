<div class="lista_producto">
    @if(!$productos->isEmpty())
    <div class="row">
        <div class="col-12" style="overflow-x: hidden;overflow-y:auto;height: 70vh">
            <ul class="list-group ">
                <li class="list-group-item d-flex bg-sistema-uno text-light"
                    style="position:sticky; top: 0;z-index:800">
                    <div class="row w-100 h-100 align-items-center">
                        <div class="col-12 col-md-8 col-lg-6 text-center">
                            <h6>Producto</h6>
                        </div>
                        <div class="d-none d-lg-block col-lg-1 text-center">
                            <h6><a style="cursor:pointer" onclick="changePriceList()"><i
                                        class="bi bi-caret-down-fill d-none d-md-inline"></i>Precio</a></h6>
                        </div>
                        <div class="d-none d-md-block col-md-4 col-lg-4 text-center">
                            <h6>Stock</h6>
                        </div>
                        <div class="d-none d-lg-block col-lg-1 text-center">
                            <h6>Estado</h6>
                        </div>
                    </div>
                </li>
                @foreach($productos as $pro)
                @php
                $todasLasSeriesActivas = \Illuminate\Support\Facades\DB::table('RegistroProducto as rp')
                ->join('DetalleComprobante as dc', 'rp.idDetalleComprobante', '=', 'dc.idDetalleComprobante')
                ->where('dc.idProducto', $pro->idProducto)
                ->whereNotIn('rp.estado', ['ENTREGADO', 'INVALIDO', 'ELIMINADO', 'DIVIDIDO', 'REUNIDO'])
                ->select('rp.idAlmacen', 'rp.estado')
                ->get();
                $esSerializado = $todasLasSeriesActivas->count() > 0;
                @endphp
                <li
                    class="list-group-item justify-content-between align-items-center li-item-product-{{$pro->estadoProductoWeb}} li-item-product-all">
                    <div class="row w-100 ">
                        <div class="col-2 col-lg-1 text-center" style="position:relative;cursor:pointer">
                            <img onmouseover="mostrarImg({{ $pro->idProducto }})"
                                onmouseout="ocultarImg({{ $pro->idProducto }})"
                                src="{{ asset('storage/'.$pro->imagenProducto1) }}" alt="Tooltip Imagen"
                                style="width:100%" class="rounded-3">
                            <div class="border border-secondary rounded-3 justify-content-top"
                                style="width: 200px;position: absolute;z-index: 900;top:0;left:100%;display:none"
                                id="img-{{$pro->idProducto}}">
                                <img src="{{ asset('storage/'.$pro->imagenProducto1) }}" alt="Tooltip Imagen"
                                    style="width:100%" class="rounded-3">
                            </div>
                        </div>
                        <div class="col-10 col-md-6 col-lg-5">
                            <div class="row h-100">
                                <div class="col-12" data-bs-toggle="tooltip" data-bs-placement="top"
                                    title="Cod: {{$pro->codigoProducto}}">
                                    <a class="link-sistema fw-bold"
                                        href="{{route('producto',[encrypt($pro->idProducto)])}}">
                                        <small>{{$pro->nombreProducto}}</small>
                                    </a>
                                    <br>
                                    <span class="text-muted" style="font-size: 0.75rem;">Mini Código: {{$pro->idProducto}}</span>
                                    @if($pro->es_padre)
                                        @php
                                            $tipoPadreLista = optional($pro->DetalleProducto)->tipo_variante ?: 'COLOR';
                                        @endphp
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle ms-1" style="font-size: 0.68rem;">
                                            <i class="bi {{ $tipoPadreLista === 'CONFIGURACION' ? 'bi-cpu-fill' : 'bi-diagram-3-fill' }} me-1"></i>Base ({{ $pro->variantes->count() }} {{ $tipoPadreLista === 'CONFIGURACION' ? 'conf.' : 'var.' }})
                                        </span>
                                    @elseif($pro->idProductoPadre)
                                        @php
                                            $detVarLista = $pro->DetalleProducto;
                                            $cfgVarLista = $pro->VarianteConfig;
                                            $esConfigLista = optional($detVarLista)->tipo_variante === 'CONFIGURACION';
                                            $labelConfigLista = trim(implode(' / ', array_filter([
                                                optional($cfgVarLista)->ram,
                                                optional($cfgVarLista)->almacenamiento,
                                            ]))) ?: (optional($detVarLista)->valor_variante ?: 'Variante');
                                        @endphp
                                        <span class="badge bg-light text-dark border ms-1" style="font-size: 0.68rem;">
                                            @if($esConfigLista)
                                                <i class="bi bi-cpu me-1 text-primary"></i>{{ $labelConfigLista }}
                                            @else
                                                @if(optional($detVarLista)->codigo_color_hex)
                                                    <i class="bi bi-circle-fill me-1" style="color: {{ $detVarLista->codigo_color_hex }};"></i>
                                                @endif
                                                {{ optional($detVarLista)->valor_variante ?: 'Variante' }}
                                            @endif
                                        </span>
                                    @endif
                                </div>
                                <div class="col-9 d-flex flex-column justify-content-end text-start pb-2">
                                    <small class="text-secondary">{{$pro->modelo}}</small>
                                </div>
                                <div class="col-3 d-flex flex-column justify-content-end text-end pb-2">
                                    <small class="text-secondary">{{$pro->MarcaProducto->nombreMarca}}</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-1 d-none d-lg-block text-center position-relative">
                            <small data-value="{{$pro->precioDolar}}"
                                class="price-list-product">${{$pro->precioDolar}}</small>
                            <button class="btn btn-sm btn-link text-success p-0 ms-1" onclick="abrirModalEditarUtilidad({{ $pro->idProducto }})" title="Editar Utilidad">
                                <i class="bi bi-pencil-square"></i>
                            </button>
                        </div>
                        <div class="d-none d-md-block col-md-4">
                            <div class="row text-center">

                                @foreach($almacenes as $almacen)
                                @php
                                $inventario = $pro->Inventario
                                ->where('idAlmacen', $almacen->idAlmacen)
                                ->first();

                                $stock = $inventario ? $inventario->stock : 0;

                                if ($esSerializado) {
                                $seriesAlmacen = $todasLasSeriesActivas->where('idAlmacen', $almacen->idAlmacen);
                                if ($seriesAlmacen->count() > 0) {
                                $stock = $seriesAlmacen->whereNotIn('estado', ['GARANTIA', 'DEFECTUOSO', 'ABIERTO', 'DIVIDIDO', 'REUNIDO', 'ELIMINADO', 'DEVOLUCION'])->count();
                                }
                                }
                                @endphp

                                <div class="col-6 {{ $stock < $pro->stockMin ? 'text-danger' : '' }}">
                                    <small>{{ $almacen->descripcion }}</small>
                                    <br>
                                    <small>{{ $stock }}</small>
                                </div>
                                @endforeach

                            </div>
                            <div class="row mt-2 text-center gx-1">
                                <div class="col-3">
                                    <button type="button" class="btn btn-sm btn-outline-info btn-ver-ubicacion w-100" style="font-size: 0.70rem; padding: 0.25rem 0.1rem;" data-id="{{ $pro->idProducto }}" title="Ver Ubicación">
                                        <i class="bi bi-geo-alt"></i> Ubic.
                                    </button>
                                </div>
                                <div class="col-3">
                                    <button type="button" class="btn btn-sm btn-outline-warning btn-ver-historial-precios w-100" style="font-size: 0.70rem; padding: 0.25rem 0.1rem;" data-id="{{ $pro->idProducto }}" title="Historial de Compra">
                                        <i class="bi bi-graph-up-arrow"></i> Comp.
                                    </button>
                                </div>
                                <div class="col-3">
                                    <button type="button" class="btn btn-sm btn-outline-success w-100" style="font-size: 0.70rem; padding: 0.25rem 0.1rem;" onclick="verHistorialPrecioTienda({{ $pro->idProducto }})" title="Historial Precio Tienda">
                                        <i class="bi bi-shop"></i> Tiend.
                                    </button>
                                </div>
                                <div class="col-3">
                                    <a href="{{ route('dashboard.analitica.producto', ['idProducto' => $pro->idProducto, 'modelo' => $pro->modelo]) }}" target="_blank" class="btn btn-sm btn-outline-primary w-100" style="font-size: 0.70rem; padding: 0.25rem 0.1rem;" title="Historial de Ventas">
                                        <i class="bi bi-cart"></i> Vent.
                                    </a>
                                </div>
                            </div>
                        </div>
                        <div class="d-none d-lg-block col-md-1 text-center d-flex flex-column justify-content-center align-items-center">
                            <div class="form-check form-switch m-0 p-0 d-flex flex-column align-items-center">
                                <input class="form-check-input toggle-status-btn m-0 mb-1" type="checkbox" role="switch" id="switch-status-{{$pro->idProducto}}" data-id="{{$pro->idProducto}}" {{ !in_array($pro->estadoProductoWeb, ['AGOTADO', 'DESCONTINUADO']) ? 'checked' : '' }} style="margin-left: 0 !important;">
                                <label class="form-check-label toggle-status-label-{{$pro->idProducto}} small fw-bold" for="switch-status-{{$pro->idProducto}}" style="font-size: 0.70rem; cursor: pointer;">
                                    @if($pro->estadoProductoWeb === 'AGOTADO')
                                    Agotado
                                    @elseif($pro->estadoProductoWeb === 'LIQUIDACION')
                                    Liquidación
                                    @elseif($pro->estadoProductoWeb === 'OFERTA')
                                    Oferta
                                    @elseif($pro->estadoProductoWeb === 'EXCLUSIVO')
                                    Exclusivo
                                    @elseif($pro->estadoProductoWeb === 'DESCONTINUADO')
                                    Descontinuado
                                    @else
                                    Disponible
                                    @endif
                                </label>
                            </div>
                            @if(optional($pro->DetalleProducto)->solo_venta_online)
                            <span class="badge bg-info text-dark mt-1" style="font-size: 0.65rem;" title="{{ optional($pro->DetalleProducto)->plazo_entrega_online ?: 'Solo Venta Online (Previo Pago)' }}">
                                <i class="bi bi-globe"></i> Solo Online
                            </span>
                            @endif
                            @php
                            $seriesNoNuevas = \Illuminate\Support\Facades\DB::table('RegistroProducto as rp')
                            ->join('DetalleComprobante as dc', 'rp.idDetalleComprobante', '=', 'dc.idDetalleComprobante')
                            ->where('dc.idProducto', $pro->idProducto)
                            ->where('rp.estado', '!=', 'NUEVO')
                            ->whereNotIn('rp.estado', ['ENTREGADO', 'INVALIDO', 'ELIMINADO', 'DIVIDIDO', 'REUNIDO'])
                            ->select('rp.numeroSerie', 'rp.estado', 'rp.observacion')
                            ->get();
                            @endphp

                            @if($seriesNoNuevas->count() > 0)
                            <div class="text-center mt-1">
                                <button type="button" class="btn btn-sm btn-link text-warning p-0" onclick="verObservacionesSeries({{ $pro->idProducto }})" title="Ver series con observaciones">
                                    <i class="bi bi-eye-fill fs-5"></i>
                                </button>
                                <div style="font-size: 0.65rem; margin-top: -5px;" class="text-warning fw-bold cursor-pointer" onclick="verObservacionesSeries({{ $pro->idProducto }})">Series</br>Defectuosos</div>
                            </div>

                            <div id="observaciones-series-{{ $pro->idProducto }}" class="d-none">
                                <ul class="list-group text-start">
                                    @foreach($seriesNoNuevas as $serieNN)
                                    <li class="list-group-item p-2">
                                        <strong>{{ $serieNN->numeroSerie }}</strong> <span class="badge bg-secondary ms-1">{{ $serieNN->estado }}</span><br>
                                        <small class="text-muted">{{ $serieNN->observacion ?: 'Sin observación' }}</small>
                                    </li>
                                    @endforeach
                                </ul>
                            </div>
                            @endif

                        </div>

                    </div>
                </li>
                @endforeach
            </ul>
        </div>
    </div>
    <br>

    @else
    <div class="row align-items-center" style="height:50vh">
        <x-aviso_no_encontrado :mensaje="''" />
    </div>
    @endif
    <x-paginacion :justify="'end'" :coleccion="$productos" :container="$container" />
    <script>
        window.APP_DATA = window.APP_DATA || {};
        window.APP_DATA.tc = {{ $tc ?? '0' }};
        window.APP_DATA.toggleStatusUrl = '{{ route("producto.toggleStatus") }}';
        window.APP_DATA.csrfToken = '{{ csrf_token() }}';
    </script>
    <script src="{{ asset('js/list-products-scripts.js') }}?v=1.02"></script>
    <script>
        function verObservacionesSeries(idProducto) {
            const content = document.getElementById('observaciones-series-' + idProducto).innerHTML;
            Swal.fire({
                title: 'Series con Observaciones',
                html: content,
                icon: 'info',
                confirmButtonText: 'Cerrar'
            });
        }
    </script>
</div>