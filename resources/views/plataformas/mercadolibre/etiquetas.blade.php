@extends('layouts.app')
@section('title', 'Mercado Libre - Imprimir Etiquetas')

@section('content')
<div class="container-fluid">
    <div class="card shadow-sm border-0 mb-4 bg-light">
        <div class="card-body p-3">
            <div class="row align-items-center g-3">
                {{-- Título --}}
                <div class="col-xl-5 col-lg-12">
                    <h1 class="h4 mb-0 text-dark fw-bold">
                        <i class="bi bi-tags-fill me-2" style="color:#FFE600"></i>Impresión de Etiquetas ML
                    </h1>
                    <p class="text-muted small mb-0 mt-1">Selecciona hasta 50 órdenes listas para enviar y genera un solo PDF con todas las etiquetas.</p>
                </div>
                <div class="col-xl-7 col-lg-12">
                    <form action="{{ route('plataformas.ml.etiquetas') }}" method="GET" class="d-flex flex-wrap align-items-center justify-content-xl-end gap-2">
                        <label class="fw-bold text-muted text-nowrap mb-0">Cuenta:</label>
                        <select name="seller_id" class="form-select form-select-sm w-auto" onchange="this.form.submit()">
                            <option value="">Todas las cuentas (Mezcladas)</option>
                            @foreach($credentials as $cred)
                                <option value="{{ $cred->seller_id }}" {{ request('seller_id') == $cred->seller_id ? 'selected' : '' }}>
                                    {{ $cred->seller_nickname }}
                                </option>
                            @endforeach
                        </select>
                        <select name="logistic_type" class="form-select form-select-sm w-auto" onchange="this.form.submit()">
                            <option value="">Todos los tipos (Flex + Agencia)</option>
                            <option value="self_service" {{ request('logistic_type') === 'self_service' ? 'selected' : '' }}>Solo Flex</option>
                            <option value="non_flex" {{ request('logistic_type') === 'non_flex' ? 'selected' : '' }}>Sin Flex (Agencia/Urbano)</option>
                        </select>
                        @if(request('seller_id') || request('logistic_type'))
                            <a href="{{ route('plataformas.ml.etiquetas') }}" class="btn btn-sm btn-outline-secondary" title="Limpiar filtro"><i class="bi bi-x"></i></a>
                        @endif
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- Tabla --}}
    <div class="card shadow-sm border-0">
        <form action="{{ route('plataformas.ml.labels.bulk') }}" method="POST" target="_blank" id="form-etiquetas-bulk">
            @csrf
            <div class="card-body p-0">
                <div class="d-flex justify-content-between p-3 align-items-center bg-white border-bottom">
                    <div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="checkAll">
                            <label class="form-check-label fw-bold" for="checkAll">Seleccionar todas las páginas</label>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-danger px-4 fw-bold shadow-sm" id="btn-print-selected" disabled>
                        <i class="bi bi-printer-fill"></i> Imprimir Seleccionadas (<span id="selected-count">0</span>)
                    </button>
                </div>
                
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="bg-light text-muted small text-uppercase">
                            <tr>
                                <th class="ps-4" style="width: 40px;"></th>
                                <th>Orden</th>
                                <th>Comprador</th>
                                <th>Productos</th>
                                <th>Estado Envío</th>
                                <th>Fecha Creación</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($orders as $order)
                            <tr>
                                <td class="ps-4">
                                    <div class="form-check">
                                        <input class="form-check-input order-checkbox" type="checkbox" name="shipping_ids[]" value="{{ $order->shipping_id }}">
                                    </div>
                                </td>
                                <td>
                                    <div class="fw-bold text-dark">{{ $order->ml_order_id }}</div>
                                    <div class="small text-muted">Envío: {{ $order->shipping_id }}</div>
                                </td>
                                <td>
                                    <div class="text-dark">{{ $order->buyer_name ?? $order->buyer_nickname ?? '—' }}</div>
                                    <span class="badge bg-secondary" style="font-size: 10px;">{{ $order->credential->seller_nickname ?? 'N/A' }}</span>
                                </td>
                                <td>
                                    <div class="small">
                                        @forelse($order->items->take(2) as $item)
                                        <div class="mb-1">
                                            <span class="d-block text-dark fw-bold text-truncate" style="max-width: 250px;" title="{{ $item->title }}">{{ $item->title }}</span>
                                            <span class="d-block text-muted" style="font-size: 10px;">x{{ $item->quantity }}</span>
                                        </div>
                                        @empty
                                        <span class="text-muted">—</span>
                                        @endforelse
                                    </div>
                                </td>
                                <td>
                                    <span class="badge rounded-pill px-3 bg-info">Listo para Enviar</span>
                                    @if($order->logistic_type === 'self_service')
                                        <span class="badge rounded-pill px-2 bg-primary ms-1">Flex</span>
                                    @endif
                                </td>
                                <td>{{ $order->created_at_ml?->format('d/m/Y H:i') ?? '—' }}</td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="6" class="text-center py-5 text-muted">
                                    <i class="bi bi-box-seam fs-1 d-block mb-3 opacity-25"></i>
                                    No hay envíos listos para imprimir etiqueta.
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </form>
    </div>

    <div class="mt-3">
        {{ $orders->links() }}
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const checkAll = document.getElementById('checkAll');
    const checkboxes = document.querySelectorAll('.order-checkbox');
    const btnPrint = document.getElementById('btn-print-selected');
    const selectedCount = document.getElementById('selected-count');

    function updateCount() {
        const count = document.querySelectorAll('.order-checkbox:checked').length;
        selectedCount.textContent = count;
        
        if (count > 0 && count <= 50) {
            btnPrint.disabled = false;
        } else {
            btnPrint.disabled = true;
        }

        if (count > 50) {
            alert('Solo puedes seleccionar un máximo de 50 etiquetas para imprimir a la vez según las reglas de Mercado Libre.');
        }
    }

    if (checkAll) {
        checkAll.addEventListener('change', function() {
            checkboxes.forEach(cb => {
                cb.checked = this.checked;
            });
            updateCount();
        });
    }

    checkboxes.forEach(cb => {
        cb.addEventListener('change', updateCount);
    });
});
</script>
@endsection
