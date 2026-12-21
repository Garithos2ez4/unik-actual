@extends('layouts.app')
@section('title', 'Mercado Libre - Envíos Flex')

@section('content')
<div class="container-fluid">
    <div class="card shadow-sm border-0 mb-4 bg-light">
        <div class="card-body p-3">
            <div class="row align-items-center g-3">
                {{-- Título --}}
                <div class="col-xl-3 col-lg-12">
                    <h1 class="h4 mb-0 text-dark fw-bold">
                        <i class="bi bi-rocket-takeoff-fill me-2" style="color:#FFE600"></i>Envíos Flex (ML)
                    </h1>
                </div>

                {{-- Barra de Herramientas --}}
                <div class="col-xl-9 col-lg-12">
                    <form method="GET" class="d-flex flex-wrap flex-xl-nowrap gap-2 justify-content-xl-end align-items-center w-100">
                        {{-- Filtro Cuenta --}}
                        @if(isset($credentials) && $credentials->isNotEmpty())
                        <div class="input-group shadow-sm flex-nowrap" style="max-width: 230px;">
                            <span class="input-group-text bg-white fw-bold text-muted border-end-0">
                                <i class="bi bi-shop"></i>
                            </span>
                            <select name="seller_id" class="form-select border-start-0 bg-white ps-0">
                                <option value="">Todas las cuentas</option>
                                @foreach($credentials as $cred)
                                    <option value="{{ $cred->seller_id }}" {{ request('seller_id') == $cred->seller_id ? 'selected' : '' }}>
                                        {{ $cred->seller_nickname }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        @endif

                        {{-- Filtro Estado Envío --}}
                        <div class="input-group shadow-sm flex-nowrap" style="max-width: 240px;">
                            <span class="input-group-text bg-white fw-bold text-muted border-end-0">
                                <i class="bi bi-box-seam"></i>
                            </span>
                            <select name="shipping_status" class="form-select border-start-0 bg-white ps-0">
                                <option value="" {{ request('shipping_status') === '' ? 'selected' : '' }}>Todos los estados</option>
                                <option value="pending" {{ request('shipping_status') === 'pending' ? 'selected' : '' }}>Pendiente</option>
                                <option value="ready_to_ship" {{ request('shipping_status') === 'ready_to_ship' ? 'selected' : '' }}>Listo para enviar</option>
                                <option value="shipped" {{ request('shipping_status') === 'shipped' ? 'selected' : '' }}>En tránsito (Shipped)</option>
                                <option value="delivered" {{ request('shipping_status') === 'delivered' ? 'selected' : '' }}>Entregado (Delivered)</option>
                                <option value="not_delivered" {{ request('shipping_status') === 'not_delivered' ? 'selected' : '' }}>No Entregado / Rechazado</option>
                            </select>
                        </div>

                        <button type="submit" class="btn btn-dark fw-bold shadow-sm px-4">
                            Filtrar
                        </button>
                        <a href="{{ route('plataformas.ml.flex', ['shipping_status' => '']) }}" class="btn btn-outline-secondary fw-bold shadow-sm" title="Limpiar Filtros (Mostrar todos)">
                            <i class="bi bi-eraser-fill"></i>
                        </a>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- Tabla --}}
    <div class="card shadow-sm border-0">
        <div class="card-header bg-white border-bottom-0 p-2 d-flex justify-content-between align-items-center">
            <button class="btn btn-sm btn-outline-secondary fw-bold shadow-sm" type="button" data-bs-toggle="collapse" data-bs-target="#collapseTablaFlex" aria-expanded="true" aria-controls="collapseTablaFlex">
                <i class="bi bi-arrows-collapse"></i> Ocultar / Mostrar Tabla
            </button>
            <div class="d-flex flex-wrap gap-2">
                <button type="submit" form="form-flex-etiquetas-bulk" class="btn btn-sm btn-danger px-3 fw-bold shadow-sm" id="btnPrintFlexBulk" disabled>
                    <i class="bi bi-printer-fill"></i> <span class="d-none d-md-inline">Imprimir Etiquetas</span> (<span id="flexSelectedCount">0</span>)
                </button>
                <a href="{{ route('delivery.flex') }}" class="btn btn-sm btn-info text-white px-3 fw-bold shadow-sm">
                    <i class="bi bi-map-fill"></i> <span class="d-none d-md-inline">Rutas de Delivery</span>
                </a>
                <button type="button" class="btn btn-sm btn-warning px-3 fw-bold shadow-sm" id="btnSyncML" onclick="syncML()">
                    <i class="bi bi-arrow-repeat"></i> <span class="d-none d-md-inline">Sincronizar Órdenes</span>
                </button>
            </div>
        </div>
        <div class="collapse show" id="collapseTablaFlex">
            <div class="card-body p-0">
                <form action="{{ route('plataformas.ml.labels.bulk') }}" method="POST" target="_blank" id="form-flex-etiquetas-bulk">
                    @csrf
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="bg-light text-muted small text-uppercase">
                            <tr>
                            <th class="ps-4" style="width: 38px;">
                                <input class="form-check-input" type="checkbox" id="checkAllFlex" title="Seleccionar todas las etiquetas imprimibles">
                            </th>
                            <th>Orden</th>
                            <th>Comprador</th>
                            <th>Contacto</th>
                            <th style="min-width: 250px;">Dirección de Entrega (Flex)</th>
                            <th>Cuenta</th>
                            <th>Productos</th>
                            <th>Estado Envío</th>
                            <th>Fecha Creación</th>
                            <th class="text-center pe-3">Etiqueta</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($orders as $order)
                        @php
                            $puedeImprimir = !empty($order->shipping_id)
                                && $order->shipping_mode === 'me2'
                                && in_array($order->shipping_status, ['ready_to_ship', 'shipped'], true)
                                && $order->status !== 'cancelled';
                        @endphp
                        <tr>
                            <td class="ps-4">
                                <input class="form-check-input flex-order-checkbox" type="checkbox" name="shipping_ids[]" value="{{ $order->shipping_id }}" data-seller-id="{{ $order->seller_id }}" {{ $puedeImprimir ? '' : 'disabled' }}>
                            </td>
                            <td>
                                <div class="fw-bold text-dark">{{ $order->ml_order_id }}</div>
                            </td>
                            <td>
                                <div class="text-dark">{{ $order->buyer_name ?? ($order->payload['shipment']['receiver_address']['receiver_name'] ?? $order->buyer_nickname) ?? '—' }}</div>
                            </td>
                            <td>
                                <div class="small">
                                    <span class="d-block text-muted">
                                        <i class="bi bi-telephone-fill me-1"></i>{{ $order->flexRoute->buyer_phone ?? 'Sin teléfono' }}
                                    </span>
                                    @if($order->flexRoute && $order->flexRoute->note)
                                        <span class="d-block mt-1 text-warning" title="Palabra clave: {{ $order->flexRoute->note }}">
                                            <i class="bi bi-chat-left-text-fill me-1"></i>Clave: {{ $order->flexRoute->note }}
                                        </span>
                                    @endif
                                    @if($order->flexRoute && $order->flexRoute->delivery_note)
                                        <span class="d-block mt-1 text-danger fw-semibold" title="{{ $order->flexRoute->delivery_note }}">
                                            <i class="bi bi-clock-history me-1"></i>{{ $order->flexRoute->delivery_note }}
                                        </span>
                                    @endif
                                </div>
                            </td>
                            <td>
                                @php
                                    $address = $order->payload['shipment']['receiver_address'] ?? null;
                                    $addressLine = $address['address_line'] ?? $address['street_name'] ?? '—';
                                    $city = $address['city']['name'] ?? '';
                                    $state = $address['state']['name'] ?? '';
                                    $zip = $address['zip_code'] ?? '';
                                @endphp
                                @if($address)
                                    <div class="fw-bold text-dark" style="font-size: 14px;">{{ $addressLine }}</div>
                                    <div class="text-muted" style="font-size: 12px;">{{ $city }}{{ $state ? ', ' . $state : '' }}{{ $zip ? ' (' . $zip . ')' : '' }}</div>
                                @else
                                    <span class="text-muted fst-italic">Dirección no sincronizada <br><small>(Sincroniza nuevamente para obtenerla)</small></span>
                                @endif
                            </td>
                            <td class="align-middle text-center">
                                <span class="badge" style="background-color: #FFE600; color: #2D3277;">
                                    <i class="bi bi-bag-fill me-1"></i>{{ $order->credential->seller_nickname ?? 'N/A' }}
                                </span>
                            </td>
                            <td>
                                <div class="d-flex flex-column gap-2">
                                    @forelse($order->items->take(3) as $item)
                                    <div class="border-start border-3 border-primary ps-2">
                                        <div class="text-dark fw-bold" style="font-size: 0.85rem; line-height: 1.2;">{{ $item->title }}</div>
                                        <div class="text-muted mt-1" style="font-size: 0.75rem;"><i class="bi bi-box-seam me-1"></i>Cant: <strong>{{ $item->quantity }}</strong></div>
                                    </div>
                                    @empty
                                    <span class="text-muted">—</span>
                                    @endforelse
                                    @if($order->items->count() > 3)
                                    <div class="text-primary fw-bold" style="font-size: 0.8rem;">
                                        +{{ $order->items->count() - 3 }} producto(s) más
                                    </div>
                                    @endif
                                </div>
                            </td>
                            <td>
                                @php
                                $statusMap = [
                                'shipped' => 'Enviado',
                                'ready_to_ship' => 'Listo para Enviar',
                                'delivered' => 'Entregado',
                                'not_delivered' => 'No Entregado',
                                'handling' => 'Preparando',
                                'pending' => 'Pendiente',
                                'cancelled' => 'Cancelado',
                                ];
                                $statusColor = [
                                'shipped' => 'primary',
                                'ready_to_ship' => 'info',
                                'delivered' => 'success',
                                'not_delivered' => 'danger',
                                'handling' => 'warning',
                                'pending' => 'warning',
                                'cancelled' => 'danger',
                                ];
                                
                                $substatusMap = [
                                    'out_for_delivery' => 'Salida a ruta',
                                    'receiver_absent' => 'Nadie en domicilio',
                                    'bad_address' => 'Domicilio incorrecto',
                                    'buyer_rescheduled' => 'Reprogramado',
                                    'rescheduled_by_meli' => 'Reprogramado por ML',
                                    'delivery_blocked' => 'Entregado lejos',
                                    'waiting_for_confirmation' => 'Esperando confirmación',
                                    'refused_delivery' => 'Rechazado',
                                    'ready_to_print' => 'Listo para imprimir',
                                    'printed' => 'Etiqueta impresa'
                                ];

                                $ss = $order->shipping_status ?? '';
                                $sub = $order->shipping_substatus ?? '';
                                
                                $displayStatus = $statusMap[$ss] ?? ucfirst($ss ?: '—');
                                $displaySubstatus = $substatusMap[$sub] ?? ucfirst($sub);
                                $color = $statusColor[$ss] ?? 'secondary';
                                @endphp
                                <span class="badge rounded-pill px-3 mb-1 bg-{{ $color }}">
                                    {{ $displayStatus }}
                                </span>
                                @if($sub)
                                <div class="text-muted fw-bold" style="font-size: 11px;">
                                    <i class="bi bi-info-circle me-1"></i>{{ $displaySubstatus }}
                                </div>
                                @endif
                                
                                @if($order->driver_id)
                                <div class="text-primary mt-1" style="font-size: 11px;" title="ID Transportista (Driver)">
                                    <i class="bi bi-truck me-1"></i>Driver: {{ $order->driver_id }}
                                </div>
                                @endif
                            </td>
                            <td>{{ $order->created_at_ml?->format('d/m/Y H:i') ?? '—' }}</td>
                            <td class="text-center pe-3">
                                @if($puedeImprimir)
                                    <a href="{{ route('plataformas.ml.label', $order->ml_order_id) }}" target="_blank" class="btn btn-sm btn-outline-danger fw-bold text-nowrap" title="Imprimir / Descargar etiqueta PDF">
                                        <i class="bi bi-printer-fill me-1"></i>Etiqueta
                                    </a>
                                @else
                                    <span class="text-muted small">—</span>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="10" class="text-center py-5 text-muted">
                                <i class="bi bi-inbox fs-1 d-block mb-3 opacity-25"></i>
                                No se encontraron envíos Flex.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
                </div>
                </form>
            </div>
        </div>
    </div>

    <div class="mt-3">
        {{ $orders->links() }}
    </div>

    {{-- Toast de estado --}}
    <div class="toast-container position-fixed bottom-0 end-0 p-3">
        <div id="syncToast" class="toast align-items-center text-bg-primary border-0" role="alert">
            <div class="d-flex">
                <div class="toast-body" id="syncToastMsg">Sincronizando...</div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
@include('plataformas.mercadolibre.logic.flex')
@endpush
