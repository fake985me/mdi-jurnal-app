<?php

namespace App\Services;

use App\Models\{DeliveryFulfillment, Lending, RMAShipment, Sale, StockTransaction, StockTransfer, ProjectMaterial, InstallationEntry};

class DeliveryNoteService
{
    public function data(string $key): array
    {
        if (preg_match('/^shipment-([1-9][0-9]*)$/', $key, $match)) {
            $group = app(DeliveryGroupService::class)->data((int) $match[1]);
            abort_if($group['dissolved_at'], 422, 'Pengiriman sudah dipisahkan. Cetak surat jalan masing-masing dokumen.');
            $notes = collect($group['members'])->map(fn ($member) => $this->data($member['id']));
            return array_replace($notes->first(), [
                'number' => 'DN-GRP-'.str_pad($group['id'], 6, '0', STR_PAD_LEFT), 'reference' => $group['number'],
                'type' => 'Pengiriman Gabungan', 'recipient' => $group['recipient'], 'contact' => $group['contact'],
                'address' => $group['destination'], 'courier' => $group['courier'], 'tracking' => $group['tracking_number'],
                'status' => $group['status'], 'date' => $group['created_at'], 'notes' => $group['notes'],
                'invoice' => $notes->pluck('invoice')->filter()->unique()->implode(', '),
                'po' => $notes->pluck('po')->filter()->unique()->implode(', '),
                'items' => $notes->flatMap(fn ($note) => collect($note['items'])->map(fn ($item) => array_merge($item, [
                    'description' => trim(($item['description'] ?? '').' | '.$note['reference'], ' |'),
                ])))->values()->all(),
                'totalQuantity' => $notes->sum('totalQuantity'),
                'damagedSerials' => $notes->flatMap(fn ($note) => $note['damagedSerials'] ?? [])->all(),
                'damageNotes' => $notes->pluck('damageNotes')->filter()->implode("\n\n"),
            ]);
        }
        if (preg_match('/^rmagroup-([1-9][0-9]*)$/', $key, $match)) {
            $groups = app(RMAShipmentGroupService::class);
            $group = $groups->data((int) $match[1]);
            $notes = $group['shipments']->map(fn ($shipment) => $this->data('rma-'.$shipment->id));
            $first = $notes->first();
            $fulfillment = DeliveryFulfillment::where('request_key', $key)->first();
            return array_replace($first, [
                'number' => 'DN-RMA-GRP-'.str_pad($group['id'], 6, '0', STR_PAD_LEFT),
                'reference' => $group['number'], 'invoice' => $notes->pluck('invoice')->filter()->unique()->implode(', '),
                'po' => $notes->pluck('po')->filter()->unique()->implode(', '),
                'items' => $notes->flatMap(fn ($note) => $note['items'])->all(), 'totalQuantity' => $group['quantity'],
                'notes' => $fulfillment?->notes ?? $notes->pluck('notes')->filter()->unique()->implode("\n"),
                'damagedSerials' => $notes->flatMap(fn ($note) => $note['damagedSerials'])->all(),
                'damageNotes' => $group['shipments']->map(fn ($shipment) => $shipment->rma?->rma_code.' | '.
                    implode(', ', $shipment->damaged_serial_numbers ?? []).' -> '.implode(', ', $shipment->serial_numbers ?? [])."\n".$shipment->damage_notes)->implode("\n\n"),
            ]);
        }
        abort_unless(preg_match('/^(sale|lending|rma|transfer|stock|material|installation)-([1-9][0-9]*)$/', $key, $match), 404);
        [, $type, $id] = $match;
        $source = match ($type) {
            'sale' => Sale::with(['items.product', 'delivery.items.product', 'delivery.fromWarehouse'])->findOrFail($id),
            'rma' => RMAShipment::with(['product', 'rma.sale'])->findOrFail($id),
            'lending' => Lending::with('product')->findOrFail($id),
            'transfer' => StockTransfer::with(['product', 'fromWarehouse', 'toWarehouse', 'projectItem.project'])->findOrFail($id),
            'stock' => StockTransaction::with('product')->findOrFail($id),
            'material' => ProjectMaterial::with('project')->findOrFail($id),
            'installation' => InstallationEntry::with(['project', 'line', 'currentStock.product', 'returnedItem.product', 'serialProduct'])->findOrFail($id),
        };
        if ($type === 'installation') app(InstallationShipmentService::class)->validateRequest($source);
        if (in_array($type, ['sale', 'material'], true) && $source->project_investment_id
            && app(InstallationShipmentService::class)->projectIds()->contains($source->project_investment_id)) {
            abort_unless(app(\App\Http\Controllers\Api\DeliveryRequestController::class)->sourceRows()->contains('id', $key), 422,
                'Gunakan surat jalan dari pembelian material aktual RAB Instalasi.');
        }
        if ($type === 'stock') {
            abort_unless($source->transaction_type === 'out' && !in_array($source->reference_type,
                ['adjustment', 'manual_adjustment', 'stock_adjustment', 'project_defective_return', 'project_transfer_correction'], true), 404);
        }

        $fulfillment = DeliveryFulfillment::where('request_key', $key)->first();
        $shipment = $type === 'sale' ? $source->delivery : ($type === 'rma' ? $source : null);
        $sale = $type === 'sale' ? $source : ($type === 'rma' ? $source->rma?->sale : null);
        $reference = match ($type) {
            'material' => $source->project->project_code.' / MAT-'.$source->id,
            'installation' => app(InstallationShipmentService::class)->documentNumber($source),
            'sale' => $source->invoice_number,
            'rma' => $source->shipment_code,
            'lending' => $source->lending_code,
            'transfer' => $source->transfer_code,
            'stock' => strtoupper($source->reference_type ?: 'STK').'-'.($source->reference_id ?: $source->id),
        };
        $row = fn ($product, $quantity, $serial = null, $description = null, $productId = null, $fallbackName = null) => [
            'product_id' => $productId ?? $product?->id,
            'product' => $product?->title ?? $product?->name ?? $fallbackName ?? 'Produk tidak tersedia',
            'sku' => $product?->sku,
            'specification' => trim(strip_tags($product?->subtitle ?: ($product?->descriptions ?? ''))),
            'description' => $description ?? $product?->brand,
            'quantity' => (int) $quantity,
            'serial' => $serial,
        ];
        if ($type === 'sale') {
            $items = $shipment?->items->isNotEmpty() ? $shipment->items : $source->items;
            if ($source->project_investment_id) $items = $items->whereNotNull('product_id');
            $rows = $items->map(fn ($item) => $row(
                $item->product,
                $item->quantity,
                $item->serial_number,
                $item->product_id ? ($item->description ?? $source->items->firstWhere('product_id', $item->product_id)?->description) : null,
                $item->product_id,
                $item->product_id ? null : ($item->description ?: 'Item manual')
            ) + [
                    'product_number' => $item->product_number,
                    'box_number' => $item->box_number,
                    'units_per_box' => $item->units_per_box,
                ])->values()->all();
        } elseif ($type === 'lending') {
            $rows = [];
            foreach ($source->serial_numbers ?? [] as $index => $serial) {
                $rows[] = $row($source->product, 1, $serial, null, $source->product_id) + ['product_number' => $source->product_numbers[$index] ?? null];
            }
            if (count($rows) < $source->quantity) $rows[] = $row($source->product, $source->quantity - count($rows), null, null, $source->product_id);
        } elseif ($type === 'installation') {
            $product = $source->currentStock?->product ?? $source->returnedItem?->product ?? $source->serialProduct;
            $serials = $source->serial_numbers ?? ($source->returnedItem?->serial_number ? [$source->returnedItem->serial_number] : []);
            $base = ['product_id' => $product?->id, 'product' => $product?->title ?? $source->line->name,
                'sku' => $product?->sku, 'description' => $source->line->unit,
            ];
            $rows = collect($serials)->map(fn ($serial, $index) => $base + ['quantity' => 1, 'serial' => $serial,
                'product_number' => $source->product_numbers[$index] ?? null, ...($source->serial_packing[$index] ?? [])])->all();
            $remaining = (float) $source->quantity - count($serials);
            if ($remaining > 0) $rows[] = $base + ['quantity' => $remaining, 'serial' => null];
        } elseif ($type === 'material') {
            $rows = [['product_id' => null, 'product' => $source->name, 'sku' => null, 'description' => $source->specification, 'quantity' => $source->quantity_planned, 'serial' => null]];
        } elseif (in_array($type, ['rma', 'transfer'], true)) {
            $serials = collect($source->serial_numbers ?? [])->filter(fn ($serial) => trim((string) $serial) !== '')->values();
            $rows = $serials->map(fn ($serial, $index) => $row($source->product, 1, $serial, null, $source->product_id) + [
                'product_number' => $source->product_numbers[$index] ?? null,
                ...($type === 'transfer' ? ($source->serial_packing[$index] ?? []) : []),
            ])->all();
            $remaining = max(0, $source->quantity - $serials->count());
            if ($remaining > 0) $rows[] = $row($source->product, $remaining, null, null, $source->product_id);
        } else {
            $rows = [$row($source->product, $source->quantity, null, null, $source->product_id)];
        }

        return [
            'number' => 'DN-'.strtoupper($type).'-'.str_pad($id, 6, '0', STR_PAD_LEFT),
            'reference' => $reference,
            'invoice' => $sale?->invoice_number,
            'po' => $sale?->po_number,
            'type' => ['sale' => 'Penjualan', 'rma' => 'Pengiriman RMA', 'lending' => 'Peminjaman', 'transfer' => 'Transfer Gudang', 'stock' => 'Stok Keluar', 'material' => 'Material Proyek', 'installation' => 'Material Proyek'][$type],
            'date' => $shipment?->shipped_date ?? $fulfillment?->shipped_at ?? $source->created_at,
            'recipient' => match ($type) {
                'material', 'installation' => $source->project->client_name,
                'sale' => $source->customer_name,
                'rma' => $source->recipient_name,
                'lending' => $source->borrower_name,
                'transfer' => $source->toWarehouse?->name ?? $source->projectItem?->project?->client_name,
                default => null,
            },
            'contact' => match ($type) {
                'installation' => $source->project->client_contact,
                'material' => $source->project->client_contact,
                'sale' => $source->customer_phone,
                'rma' => $source->recipient_phone,
                'lending' => $source->borrower_contact,
                'transfer' => $source->toWarehouse?->phone ?? $source->projectItem?->project?->client_contact,
                default => null,
            },
            'destination' => $shipment?->destination ?: ($fulfillment?->destination ?: match ($type) {
                'material', 'installation' => $source->project->project_location,
                'sale' => $source->customer_address,
                'rma' => $source->recipient_address,
                'transfer' => $source->toWarehouse?->address ?? $source->projectItem?->project?->project_location,
                default => null,
            }),
            'warehouse' => $type === 'transfer' ? $source->fromWarehouse?->name : ($type === 'sale' ? $shipment?->fromWarehouse?->name : null),
            'courier' => $shipment?->courier ?: $fulfillment?->courier,
            'tracking' => $shipment?->tracking_number ?: $fulfillment?->tracking_number,
            'status' => $shipment?->status ?? match ($type) {
                'transfer' => $source->status === 'completed' ? 'delivered' : $source->status,
                'material' => $source->quantity_received >= $source->quantity_planned ? 'delivered' : ($fulfillment?->status ?? 'preparing'),
                'lending' => $source->status === 'returned' ? 'delivered' : ($fulfillment?->status ?? 'preparing'),
                default => $fulfillment?->status ?? 'preparing',
            },
            'notes' => $fulfillment?->notes ?? $shipment?->notes ?? $source->notes,
            'damagedSerials' => $type === 'rma' ? ($source->damaged_serial_numbers ?? []) : [],
            'damageNotes' => $type === 'rma' ? $source->damage_notes : null,
            'rmaResolution' => $type === 'rma' ? $source->rma?->resolution : null,
            'items' => $rows,
            'totalQuantity' => array_sum(array_column($rows, 'quantity')),
        ];
    }
}
