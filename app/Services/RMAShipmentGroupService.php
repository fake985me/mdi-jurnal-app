<?php

namespace App\Services;

use App\Http\Controllers\Api\RMAShipmentController;
use App\Models\{DeliveryFulfillment, RMAShipment};
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RMAShipmentGroupService
{
    public function code(int $id): string { return 'SHIP-RMA-GRP-'.str_pad($id, 6, '0', STR_PAD_LEFT); }

    public function members(int $id, bool $lock = false): Collection
    {
        $query = RMAShipment::with(['rma.sale', 'product'])->where('shipment_group_id', $id)->orderBy('id');
        $members = ($lock ? $query->lockForUpdate() : $query)->get();
        abort_unless($members->count() >= 2 && $members->contains('id', $id), 404);
        return $members;
    }

    public function data(int $id): array
    {
        $members = $this->members($id);
        $first = $members->first();
        return ['id' => $id, 'number' => $this->code($id), 'status' => $first->status,
            'recipient_name' => $first->recipient_name, 'recipient_address' => $first->recipient_address,
            'recipient_phone' => $first->recipient_phone, 'courier' => $first->courier,
            'tracking_number' => $first->tracking_number, 'notes' => DeliveryFulfillment::where('request_key', 'rmagroup-'.$id)->value('notes'),
            'quantity' => $members->sum('quantity'), 'shipments' => $members];
    }

    public function create(array $ids): array
    {
        foreach ($ids as $id) DeliveryGroupService::assertDirectAccess('rma-'.$id);
        return DB::transaction(function () use ($ids) {
            $members = RMAShipment::with('rma.sale')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            if ($members->count() !== count($ids) || count($ids) < 2 || count($ids) > 50) throw new \RuntimeException('Pilih 2 sampai 50 pengiriman RMA yang berbeda.');
            $normalize = fn ($value) => mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $value)));
            $identity = function ($shipment) use ($normalize) {
                $customer = $shipment->rma?->sale?->customer_id;
                return [$customer ? 'id:'.$customer : 'name:'.$normalize($shipment->rma?->customer_name),
                    $normalize($shipment->recipient_name), $normalize($shipment->recipient_address),
                    $normalize($shipment->recipient_phone), $normalize($shipment->courier)];
            };
            $first = $members->first();
            foreach ($members as $member) {
                if ($member->status !== 'pending' || $member->shipment_group_id || $member->rma?->status !== 'processed' ||
                    trim($member->tracking_number ?? '') !== '') throw new \RuntimeException('Hanya RMA yang belum dikirim, belum digabung, dan belum memiliki resi yang dapat digabung.');
                if (!trim($member->recipient_name ?? '') || !trim($member->recipient_address ?? '') || $identity($member) !== $identity($first)) {
                    throw new \RuntimeException('Penerima, pelanggan, alamat, kontak, dan kurir harus sama untuk satu pengiriman gabungan.');
                }
            }
            $fulfillments = DeliveryFulfillment::whereIn('request_key', $members->map(fn ($member) => 'rma-'.$member->id))->get();
            if ($fulfillments->contains(fn ($item) => count($item->attachments ?? []) > 0)) throw new \RuntimeException('Pengiriman dengan lampiran tersimpan harus diproses terpisah agar lampiran tetap terjaga.');
            RMAShipment::whereIn('id', $ids)->update(['shipment_group_id' => $first->id]);
            return $this->data($first->id);
        });
    }

    public function saveSerials(int $id, array $items, array $details = []): array
    {
        return DB::transaction(function () use ($id, $items, $details) {
            $members = $this->members($id, true)->keyBy('id');
            $submitted = array_map('intval', array_column($items, 'id'));
            $expected = $members->keys()->all(); sort($submitted); sort($expected);
            if ($submitted !== $expected) throw ValidationException::withMessages(['items' => 'Isi data seluruh RMA dalam pengiriman gabungan, tanpa duplikat.']);
            $seen = [];
            foreach ($items as $index => $item) {
                $member = $members[$item['id']];
                foreach ($item['serial_numbers'] ?? [] as $serial) {
                    $key = $member->product_id.':'.strtolower(trim($serial));
                    if (isset($seen[$key])) throw ValidationException::withMessages(["items.{$index}.serial_numbers" => 'SN pengganti produk yang sama tidak boleh duplikat antar-RMA.']);
                    $seen[$key] = true;
                }
            }
            foreach ($items as $index => $item) {
                try {
                    app(RMAShipmentSerialService::class)->save($members[$item['id']], $item['damaged_serial_numbers'],
                        $item['damage_notes'], $item['serial_numbers'] ?? null, $item['product_numbers'] ?? null);
                } catch (\RuntimeException $error) {
                    throw ValidationException::withMessages(["items.{$index}" => $members[$item['id']]->rma?->rma_code.': '.$error->getMessage()]);
                }
            }
            $common = collect($details)->only(['courier', 'tracking_number'])->all();
            if ($common) RMAShipment::where('shipment_group_id', $id)->update($common);
            if (array_key_exists('notes', $details)) DeliveryFulfillment::updateOrCreate(['request_key' => 'rmagroup-'.$id], ['notes' => $details['notes']]);
            return $this->data($id);
        });
    }

    public function updateStatus(Request $request, int $id): void
    {
        DeliveryGroupService::assertDirectAccess('rmagroup-'.$id);
        DB::transaction(function () use ($request, $id) {
            $members = $this->members($id, true);
            if ($members->pluck('status')->unique()->count() !== 1) throw new \RuntimeException('Status anggota pengiriman tidak konsisten.');
            $prior = $request->attributes->get('rma_group_context');
            $request->attributes->set('rma_group_context', $id);
            try {
                foreach ($members as $member) {
                    $response = app(RMAShipmentController::class)->updateStatus($request, $member->id);
                    if ($response->status() >= 400) throw new \RuntimeException($member->shipment_code.': '.$response->getData()->message);
                    if ($request->filled('destination')) $member->update(['recipient_address' => $request->input('destination')]);
                    if ($request->has('courier')) $member->update(['courier' => $request->input('courier')]);
                }
            } finally {
                $request->attributes->set('rma_group_context', $prior);
            }
        });
    }
}
