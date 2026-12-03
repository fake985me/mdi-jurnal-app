<?php

namespace App\Services;

use App\Http\Controllers\Api\DeliveryRequestController;
use App\Models\{DeliveryGroup, DeliveryGroupMember, DeliveryFulfillment, Sale, Lending, RMAShipment, StockTransfer, StockTransaction, ProjectMaterial, InstallationEntry};
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DeliveryGroupService
{
    private static ?int $processingGroup = null;

    public static function assertDirectAccess(string $key): void
    {
        if (!Schema::hasTable('delivery_group_members')) return;
        $member = DeliveryGroupMember::where('active_key', $key)->lockForUpdate()->first();
        if (!$member && preg_match('/^rma-([1-9][0-9]*)$/', $key, $match)) {
            $parent = RMAShipment::whereKey($match[1])->value('shipment_group_id');
            if ($parent) $member = DeliveryGroupMember::where('active_key', 'rmagroup-'.$parent)->lockForUpdate()->first();
        }
        abort_if($member && self::$processingGroup !== (int) $member->delivery_group_id, 422,
            'Dokumen ini berada dalam pengiriman gabungan. Ubah status melalui pengiriman gabungannya atau pisahkan terlebih dahulu.');
    }

    public function collapse(Collection $rows): Collection
    {
        if (!Schema::hasTable('delivery_groups')) return $rows;
        $history = DeliveryGroupMember::with('group:id,number')->whereNotNull('released_at')->get()->groupBy('request_key');
        $rows = $rows->map(fn ($row) => $row + ['previous_groups' => $history->get($row['id'], collect())
            ->map(fn ($member) => ['id' => $member->group->id, 'number' => $member->group->number])->values()->all()]);
        $groups = DeliveryGroup::with('members')->whereNull('dissolved_at')->get();
        $hidden = $groups->flatMap(fn ($group) => $group->members->whereNull('released_at')->pluck('request_key'))->flip();
        $result = $rows->reject(fn ($row) => $hidden->has($row['id']))->values();
        foreach ($groups as $group) {
            $data = $this->describe($group, $rows);
            $result->push([
                'id' => 'shipment-'.$group->id, 'type' => 'Pengiriman Gabungan', 'number' => $group->number,
                'party' => $group->recipient, 'contact' => $group->contact, 'destination' => $group->destination,
                'courier' => $group->courier, 'tracking_number' => $group->tracking_number, 'status' => $group->status,
                'notes' => $group->notes, 'date' => $group->created_at, 'items' => $data['items'],
                'members_count' => count($data['members']), 'attachments' => $data['attachments'],
                'allowed_statuses' => ShipmentStatusPolicy::allowed('shipment-'.$group->id, $group->status),
                'route' => '/dashboard/deliveries/groups/'.$group->id,
            ]);
        }
        return $result;
    }

    public function data(int $id): array
    {
        $group = DeliveryGroup::with('members')->findOrFail($id);
        return $this->describe($group, app(DeliveryRequestController::class)->sourceRows());
    }

    private function describe(DeliveryGroup $group, Collection $rows): array
    {
        $sources = $rows->keyBy('id');
        $members = $group->members->map(function ($member) use ($sources) {
            $row = $sources->get($member->request_key);
            return array_merge($row ?? $member->snapshot, ['source_missing' => !$row, 'released_at' => $member->released_at]);
        })->values();
        $files = DeliveryFulfillment::where('request_key', 'shipment-'.$group->id)->first()?->attachments ?? [];
        return array_merge($group->toArray(), [
            'allowed_statuses' => ShipmentStatusPolicy::allowed('shipment-'.$group->id, $group->status),
            'members' => $members->all(),
            'items' => $members->flatMap(fn ($member) => collect($member['items'])->map(fn ($item) => (array) $item + ['reference' => $member['number']]))->values()->all(),
            'attachments' => collect($files)->map(fn ($file) => collect($file)->except('path')->all())->values()->all(),
        ]);
    }

    public function create(array $data, ?int $userId): DeliveryGroup
    {
        return DB::transaction(function () use ($data, $userId) {
            $keys = collect($data['request_keys'])->sort()->values();
            foreach ($keys as $key) $this->lockSource($key);
            $rows = app(DeliveryRequestController::class)->sourceRows()->keyBy('id');
            foreach ($keys as $key) {
                $row = $rows->get($key);
                $this->check($row && $row['status'] === 'preparing', 'Hanya dokumen yang masih disiapkan dapat digabung.');
                $this->check(!DeliveryGroupMember::where('active_key', $key)->lockForUpdate()->first(), 'Dokumen sudah berada dalam pengiriman gabungan lain.');
                $address = $this->address($row['destination'] ?? '');
                $this->check($address === '' || $address === $this->address($data['destination']),
                    'Alamat tujuan dokumen berbeda. Samakan alamat tujuan atau kirim dokumen tersebut secara terpisah.');
            }
            $group = DeliveryGroup::create(collect($data)->except('request_keys')->all() + [
                'number' => 'SHIP-GRP-'.now()->format('Ymd').'-'.Str::upper(Str::random(8)), 'status' => 'preparing',
                'created_by' => $userId, 'events' => [['action' => 'created', 'at' => now()->toIso8601String(), 'user_id' => $userId, 'members' => $keys->all()]],
            ]);
            foreach ($keys as $key) $group->members()->create(['request_key' => $key, 'active_key' => $key, 'snapshot' => $rows->get($key)]);
            return $group;
        }, 3);
    }

    public function transition(Request $request, int $id, array $data): DeliveryGroup
    {
        return DB::transaction(function () use ($request, $id, $data) {
            $group = DeliveryGroup::lockForUpdate()->findOrFail($id);
            $this->check(!$group->dissolved_at, 'Pengiriman ini sudah dipisahkan.');
            $target = $data['status'];
            $old = $group->status;
            $allowed = ['preparing' => ['preparing', 'shipped', 'in_transit', 'cancelled'],
                'shipped' => ['shipped', 'in_transit', 'delivered', 'cancelled'],
                'in_transit' => ['in_transit', 'delivered', 'cancelled'], 'delivered' => ['delivered'], 'cancelled' => ['cancelled']];
            $this->check(in_array($target, $allowed[$old] ?? [], true), 'Urutan pengiriman gabungan harus disiapkan, dikirim, lalu diterima.');
            $members = $group->members()->whereNull('released_at')->orderBy('request_key')->get();
            foreach ($members as $member) $this->lockSource($member->request_key);
            $rows = app(DeliveryRequestController::class)->sourceRows()->keyBy('id');
            foreach ($members as $member) $this->check($rows->has($member->request_key), 'Salah satu dokumen asal tidak lagi tersedia.');
            $sourceStatuses = match ($old) { 'shipped', 'in_transit' => ['shipped', 'in_transit'], default => [$old] };
            foreach ($members as $member) $this->check(in_array($rows[$member->request_key]['status'], $sourceStatuses, true),
                'Status dokumen asal berubah di luar pengiriman gabungan. Periksa dokumen atau pisahkan pengiriman yang belum dikirim.');
            if ($target !== $old) {
                $previous = self::$processingGroup;
                self::$processingGroup = $group->id;
                try {
                    foreach ($members as $member) {
                        $payload = array_merge($group->only(['courier', 'tracking_number', 'destination', 'notes']), $data);
                        $child = Request::create('/api/delivery-requests/'.$member->request_key.'/status', 'PUT', $payload);
                        $child->setUserResolver(fn () => $request->user());
                        $response = app(DeliveryRequestController::class)->updateStatus($child, $member->request_key);
                        $this->check($response->getStatusCode() < 400, $response->getData(true)['message'] ?? 'Salah satu dokumen gagal diperbarui.');
                    }
                } finally { self::$processingGroup = $previous; }
            }
            $events = $group->events ?? [];
            $events[] = ['action' => 'updated', 'from' => $old, 'to' => $target, 'at' => now()->toIso8601String(), 'user_id' => $request->user()?->id];
            $group->fill($data); $group->events = $events; $group->save();
            return $group;
        });
    }

    public function dissolve(int $id, ?int $userId): void
    {
        DB::transaction(function () use ($id, $userId) {
            $group = DeliveryGroup::lockForUpdate()->findOrFail($id);
            $this->check(!$group->dissolved_at && $group->status === 'preparing', 'Hanya pengiriman yang belum dikirim dapat dipisahkan.');
            $events = $group->events ?? [];
            $events[] = ['action' => 'separated', 'at' => now()->toIso8601String(), 'user_id' => $userId];
            $group->update(['dissolved_at' => now(), 'events' => $events]);
            $group->members()->whereNull('released_at')->update(['active_key' => null, 'released_at' => now()]);
        }, 3);
    }

    private function lockSource(string $key): void
    {
        $this->check((bool) preg_match('/^(sale|lending|rma|rmagroup|transfer|stock|material|installation)-([1-9][0-9]*)$/', $key, $match), 'Jenis dokumen pengiriman tidak didukung.');
        [, $type, $id] = $match;
        $class = match ($type) { 'sale' => Sale::class, 'lending' => Lending::class, 'rma', 'rmagroup' => RMAShipment::class,
            'transfer' => StockTransfer::class, 'stock' => StockTransaction::class, 'material' => ProjectMaterial::class, 'installation' => InstallationEntry::class };
        $candidate = $class::findOrFail($id);
        if ($type === 'sale' && $candidate->project_investment_id) $candidate->project()->lockForUpdate()->firstOrFail();
        if (in_array($type, ['material', 'installation'], true)) $candidate->project()->lockForUpdate()->firstOrFail();
        if ($type === 'transfer' && $candidate->project_investment_item_id) $candidate->projectItem->project()->lockForUpdate()->firstOrFail();
        $class::lockForUpdate()->findOrFail($id);
    }

    private function address(?string $value): string { return mb_strtolower(preg_replace('/\s+/u', ' ', trim($value ?? ''))); }
    private function check(bool $valid, string $message): void
    {
        if (!$valid) throw ValidationException::withMessages(['shipment' => $message]);
    }
}
