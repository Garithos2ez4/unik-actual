<script>
    function syncML() {
        const btn = document.getElementById('btnSyncML');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Sincronizando...';

        fetch('{{ route("plataformas.ml.sync-orders") }}', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({})
            })
            .then(r => r.json())
            .then(data => {
                pollSyncStatus();
            })
            .catch(() => {
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-arrow-repeat"></i> Sincronizar Órdenes';
            });
    }

    function pollSyncStatus() {
        const interval = setInterval(() => {
            fetch('{{ route("plataformas.ml.sync-status") }}')
                .then(r => r.json())
                .then(data => {
                    if (data.status === 'completed' || data.status === 'idle') {
                        clearInterval(interval);
                        document.getElementById('btnSyncML').disabled = false;
                        document.getElementById('btnSyncML').innerHTML = '<i class="bi bi-check-circle"></i> Listo';
                        setTimeout(() => location.reload(), 1500);
                    }
                });
        }, 3000);
    }

    document.addEventListener('DOMContentLoaded', function() {
        const checkAll = document.getElementById('checkAllFlex');
        const checkboxes = Array.from(document.querySelectorAll('.flex-order-checkbox:not(:disabled)'));
        const btnPrint = document.getElementById('btnPrintFlexBulk');
        const selectedCountEl = document.getElementById('flexSelectedCount');
        const bulkForm = document.getElementById('form-flex-etiquetas-bulk');

        function updateFlexSelectedCount() {
            const checked = checkboxes.filter(cb => cb.checked);
            const count = checked.length;
            if (selectedCountEl) selectedCountEl.textContent = count;
            if (btnPrint) btnPrint.disabled = !(count > 0 && count <= 50);

            if (checkAll && checkboxes.length > 0) {
                checkAll.checked = count === checkboxes.length;
            }
        }

        if (checkAll) {
            checkAll.addEventListener('change', function() {
                checkboxes.forEach(cb => {
                    cb.checked = this.checked;
                });
                updateFlexSelectedCount();
            });
        }

        checkboxes.forEach(cb => {
            cb.addEventListener('change', updateFlexSelectedCount);
        });

        if (bulkForm) {
            bulkForm.addEventListener('submit', function(e) {
                const checked = checkboxes.filter(cb => cb.checked);
                if (checked.length === 0) {
                    e.preventDefault();
                    return;
                }
                if (checked.length > 50) {
                    e.preventDefault();
                    alert('Mercado Libre permite imprimir un máximo de 50 etiquetas por consulta.');
                    return;
                }
                const sellers = new Set(checked.map(cb => cb.dataset.sellerId).filter(Boolean));
                if (sellers.size > 1) {
                    e.preventDefault();
                    alert('Has seleccionado pedidos de múltiples cuentas de Mercado Libre. Filtra por una sola cuenta para imprimir etiquetas en lote.');
                }
            });
        }
    });
</script>
