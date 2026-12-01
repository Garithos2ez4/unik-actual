<?php

namespace App\Services;

use App\Models\Ecommerce\MercadoLibreCredential;
use App\Models\Ecommerce\MercadoLibreOrder;
use App\Models\Ecommerce\MercadoLibreOrderItem;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class MercadoLibreOrderSyncService
{
    public function __construct(
        protected MercadoLibreApiService $mlApi
    ) {}

    /**
     * Sincroniza todas las órdenes de todos los sellers configurados.
     */
    public function syncAll(?string $fromDate = null): int
    {
        $credentials = MercadoLibreCredential::all();

        if ($credentials->isEmpty()) {
            Log::warning('ML Sync: No hay cuentas de Mercado Libre configuradas.');
            return 0;
        }

        $total = 0;
        foreach ($credentials as $credential) {
            $total += $this->syncBySeller($credential->seller_id, $fromDate);
        }

        return $total;
    }

    /**
     * Sincroniza órdenes de un seller en particular.
     */
    public function syncBySeller(string $sellerId, ?string $fromDate = null): int
    {
        $fromDate = $fromDate ?? now()->subDays(3)->format('Y-m-d\TH:i:s.000-05:00');
        $offset   = 0;
        $limit    = 50;
        $synced   = 0;

        do {
            $response = $this->mlApi->getOrders($sellerId, [
                'order.date_last_updated.from' => $fromDate,
                'limit'  => $limit,
                'offset' => $offset,
            ]);

            $results = $response['results'] ?? [];

            foreach ($results as $orderPayload) {
                try {
                    $this->syncSingleOrder($sellerId, $orderPayload);
                    $synced++;
                    // Pausa breve entre órdenes para evitar 429 (quota limit reached / local_rate_limited) en la API de ML
                    usleep(180000);
                } catch (\Throwable $e) {
                    $orderId = $orderPayload['id'] ?? 'unknown';
                    Log::error("ML Sync: Error sincronizando orden {$orderId}: " . $e->getMessage());
                }
            }

            $paging = $response['paging'] ?? [];
            $total  = $paging['total'] ?? 0;
            $offset += $limit;
        } while ($offset < $total);

        return $synced;
    }

    /**
     * Sincroniza una orden individual incluyendo shipment y reclamos.
     */
    public function syncSingleOrder(string $sellerId, array $orderPayload): ?MercadoLibreOrder
    {
        $orderId = (string) ($orderPayload['id'] ?? '');
        if (empty($orderId)) return null;

        $existingOrder = MercadoLibreOrder::where('ml_order_id', $orderId)->first();

        // Datos del comprador (preservar nombre previo si ML devuelve enmascarado o vacío)
        $buyer     = $orderPayload['buyer'] ?? [];
        $buyerName = trim(($buyer['first_name'] ?? '') . ' ' . ($buyer['last_name'] ?? ''));
        if (($buyerName === '' || str_contains($buyerName, 'XXXX')) && $existingOrder && !empty($existingOrder->buyer_name) && !str_contains($existingOrder->buyer_name, 'XXXX')) {
            $buyerName = $existingOrder->buyer_name;
        }

        // Datos de envío (preservar valores previos si falla alguna petición por 429)
        $shippingId             = (string) ($orderPayload['shipping']['id'] ?? ($existingOrder->shipping_id ?? ''));
        $logisticType           = $existingOrder->logistic_type ?? '';
        $logisticLabel          = $existingOrder->logistic_label ?? '';
        $shippingStatus         = $existingOrder->shipping_status ?? '';
        $shippingSubstatus      = $existingOrder->shipping_substatus ?? null;
        $driverId               = $existingOrder->driver_id ?? null;
        $shippingMode           = $existingOrder->shipping_mode ?? '';
        $carrierName            = $existingOrder->carrier_name ?? '';
        $trackingNumber         = $existingOrder->tracking_number ?? '';
        $dateHandled            = $existingOrder->date_handled ?? null;
        $dateShipped            = $existingOrder->date_shipped ?? null;
        $dateDelivered          = $existingOrder->date_delivered ?? null;
        $sellerShippingCost     = $existingOrder->seller_shipping_cost ?? null;
        $receiverShippingCost   = $existingOrder->receiver_shipping_cost ?? null;
        $promotedShippingAmount = $existingOrder->promoted_shipping_amount ?? null;

        $yaCerrado = in_array($shippingStatus, ['delivered', 'cancelled'], true);

        if (!empty($shippingId)) {
            try {
                $shipment      = $this->mlApi->getShipment($sellerId, $shippingId);
                $logisticType  = $shipment['logistic_type'] ?? $logisticType;
                $logisticLabel = MercadoLibreApiService::mapLogisticLabel($logisticType);
                $shippingStatus = $shipment['status'] ?? $shippingStatus;
                $shippingSubstatus = $shipment['substatus'] ?? $shippingSubstatus;
                $shippingMode  = $shipment['mode'] ?? $shipment['shipping_mode'] ?? $shippingMode;
                $carrierName   = $shipment['service_id'] ?? $shipment['carrier'] ?? $carrierName;
                $trackingNumber = $shipment['tracking_number'] ?? $trackingNumber;

                // Solo consultar Driver ID en envíos Flex activos (o si aún no tiene driver_id guardado)
                $esCerradoAhora = in_array($shippingStatus, ['delivered', 'cancelled'], true);
                if ($logisticType === 'self_service' && (!$esCerradoAhora || empty($driverId))) {
                    $assignment = $this->mlApi->getShipmentAssignment($sellerId, $shippingId);
                    if (!empty($assignment['driver_id'])) {
                        $driverId = $assignment['driver_id'];
                    }
                }

                // Costos de envío (omitir si ya fue cerrado y ya tiene costos guardados)
                if (!$yaCerrado || $sellerShippingCost === null) {
                    try {
                        $costs = $this->mlApi->getShipmentCosts($sellerId, $shippingId);
                        if (isset($costs['senders']) && is_array($costs['senders']) && count($costs['senders']) > 0) {
                            $sellerShippingCost = $costs['senders'][0]['cost'] ?? $sellerShippingCost;
                            $promotedShippingAmount = $costs['senders'][0]['save'] ?? $promotedShippingAmount;
                        }
                        if (isset($costs['receiver'])) {
                            $receiverShippingCost = $costs['receiver']['cost'] ?? $receiverShippingCost;
                        }
                    } catch (\Throwable $e) {
                        Log::warning("ML: No se pudieron obtener costos de envío {$shippingId}: " . $e->getMessage());
                    }
                }

                // Preservar shipment previo si el nuevo viene con datos enmascarados o vacíos
                $prevShipment = $existingOrder->payload['shipment'] ?? null;
                if (!empty($prevShipment) && empty($shipment['receiver_address']['address_line'])) {
                    $shipment = $prevShipment;
                }
                $orderPayload['shipment'] = $shipment;

                $history       = $shipment['status_history'] ?? [];
                $dateHandled   = $this->parseDate($history['date_handling'] ?? null) ?? $dateHandled;
                $dateShipped   = $this->parseDate($history['date_shipped'] ?? null) ?? $dateShipped;
                $dateDelivered = $this->parseDate($history['date_delivered'] ?? null) ?? $dateDelivered;
            } catch (\Throwable $e) {
                Log::warning("ML: No se pudo obtener shipment {$shippingId}: " . $e->getMessage());
                if (!empty($existingOrder->payload['shipment'])) {
                    $orderPayload['shipment'] = $existingOrder->payload['shipment'];
                }
            }
        }

        // Datos de devolución / reclamos (solo consultar si hay mediaciones abiertas, cancelación o reclamo previo)
        $returnStatus = $existingOrder->return_status ?? '';
        $returnReason = $existingOrder->return_reason ?? '';
        $tieneMediacion = !empty($orderPayload['mediations']) || ($orderPayload['status'] ?? '') === 'cancelled' || $returnStatus !== '';
        if ($tieneMediacion) {
            try {
                $claimsData = $this->mlApi->getClaims($sellerId, $orderId);
                $claims     = $claimsData['data'] ?? [];
                if (!empty($claims)) {
                    $claim        = $claims[0];
                    $returnStatus = $claim['stage'] ?? $claim['status'] ?? $returnStatus;
                    $returnReason = $claim['reason_id'] ?? $returnReason;
                }
            } catch (\Throwable $e) {
                Log::warning("ML: No se pudieron obtener reclamos para orden {$orderId}: " . $e->getMessage());
            }
        }

        // Si la orden está cancelada, forzar que el envío figure como cancelado
        if (($orderPayload['status'] ?? '') === 'cancelled') {
            $shippingStatus = 'cancelled';
        }

        $attributes = ['ml_order_id' => $orderId];
        $values = [
            'seller_id'      => $sellerId,
            'buyer_name'     => $buyerName ?: null,
            'buyer_nickname' => $buyer['nickname'] ?? null,
            'status'         => $orderPayload['status'] ?? null,
            'total_amount'   => $orderPayload['total_amount'] ?? null,
            'currency'       => $orderPayload['currency_id'] ?? 'PEN',
            'shipping_id'    => $shippingId ?: null,
            'logistic_type'  => $logisticType ?: null,
            'logistic_label' => $logisticLabel ?: null,
            'shipping_status' => $shippingStatus ?: null,
            'shipping_substatus' => $shippingSubstatus ?: null,
            'driver_id'      => $driverId ?: null,
            'shipping_mode'  => $shippingMode ?: null,
            'carrier_name'   => $carrierName ?: null,
            'tracking_number' => $trackingNumber ?: null,
            'seller_shipping_cost' => $sellerShippingCost,
            'receiver_shipping_cost' => $receiverShippingCost,
            'promoted_shipping_amount' => $promotedShippingAmount,
            'date_handled'   => $dateHandled,
            'date_shipped'   => $dateShipped,
            'date_delivered' => $dateDelivered,
            'return_status'  => $returnStatus ?: null,
            'return_reason'  => $returnReason ?: null,
            'items_count'    => count($orderPayload['order_items'] ?? []),
            'payload'        => $orderPayload,
            'created_at_ml'  => $this->parseDate($orderPayload['date_created'] ?? null),
            'synced_at'      => now(),
            'sync_date'      => now()->toDateString(),
        ];

        $order = MercadoLibreOrder::updateOrCreate($attributes, $values);

        // Sincronizar ítems
        foreach ($orderPayload['order_items'] ?? [] as $idx => $item) {
            $mlItemId = $orderId . '_' . ($item['item']['id'] ?? $idx);

            MercadoLibreOrderItem::updateOrCreate(
                ['ml_item_id' => $mlItemId],
                [
                    'ml_order_id' => $orderId,
                    'seller_sku'  => $item['item']['seller_sku'] ?? null,
                    'ml_sku'      => $item['item']['id'] ?? null,
                    'title'       => $item['item']['title'] ?? null,
                    'status'      => $item['item']['condition'] ?? null,
                    'unit_price'  => $item['unit_price'] ?? null,
                    'quantity'    => $item['quantity'] ?? 1,
                    'payload'     => $item,
                ]
            );
        }

        return $order;
    }

    protected function parseDate(?string $date): ?Carbon
    {
        if (empty($date)) return null;
        try {
            return Carbon::parse($date)->setTimezone(config('app.timezone'));
        } catch (\Throwable $e) {
            return null;
        }
    }
}
