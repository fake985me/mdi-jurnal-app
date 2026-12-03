<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DeliveryFulfillment;
use App\Services\DeliveryGroupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Str;

class DeliveryGroupController extends Controller
{
    private function fields(): array
    {
        return ['recipient' => 'required|string|max:255', 'contact' => 'nullable|string|max:255',
            'destination' => 'required|string|max:2000', 'courier' => 'nullable|string|max:100',
            'tracking_number' => 'nullable|string|max:100', 'notes' => 'nullable|string|max:2000'];
    }

    public function store(Request $request, DeliveryGroupService $service)
    {
        $data = $request->validate($this->fields() + ['request_keys' => 'required|array|min:2|max:50',
            'request_keys.*' => ['required', 'string', 'distinct', 'regex:/^(sale|lending|rma|rmagroup|transfer|stock|material|installation)-[1-9][0-9]*$/']]);
        $group = $service->create($data, $request->user()->id);
        return response()->json($service->data($group->id), 201);
    }

    public function show(int $id, DeliveryGroupService $service) { return response()->json($service->data($id)); }

    public function dissolve(Request $request, int $id, DeliveryGroupService $service)
    {
        $service->dissolve($id, $request->user()->id);
        return response()->json(['message' => 'Pengiriman dipisahkan kembali.']);
    }

    public function update(Request $request, int $id)
    {
        $data = $request->validate([
            'status' => 'required|in:preparing,shipped,in_transit,delivered,cancelled',
            'courier' => 'nullable|string|max:100', 'tracking_number' => 'nullable|string|max:100',
            'destination' => 'sometimes|required|string|max:2000', 'notes' => 'nullable|string|max:2000',
            'attachments' => 'nullable|array|max:5',
            'attachments.*' => 'required|file|mimes:jpg,jpeg,png,webp,gif,bmp,avif,pdf,doc,docx,xls,xlsx,csv|max:10240',
        ]);
        unset($data['attachments']);
        $paths = [];
        try {
            return DB::transaction(function () use ($request, $id, $data, &$paths) {
                $group = app(DeliveryGroupService::class)->transition($request, $id, $data);
                $fulfillment = DeliveryFulfillment::firstOrCreate(['request_key' => 'shipment-'.$id], ['status' => 'preparing']);
                $files = $fulfillment->attachments ?? [];
                $uploads = $request->file('attachments', []);
                abort_if(count($files) + count($uploads) > 5, 422, 'Maksimal 5 lampiran per pengiriman.');
                foreach ($uploads as $file) {
                    $path = $file->store('delivery-attachments/shipment-'.$id, 'local');
                    if (!$path) throw new \RuntimeException('Lampiran gagal disimpan.');
                    $paths[] = $path;
                    $files[] = ['id' => (string) Str::uuid(), 'path' => $path, 'original_name' => $file->getClientOriginalName(), 'mime_type' => $file->getMimeType(), 'size' => $file->getSize()];
                }
                $fulfillment->fill($group->only(['status', 'courier', 'tracking_number', 'destination', 'notes']));
                $fulfillment->attachments = $files; $fulfillment->save();
                return response()->json(app(DeliveryGroupService::class)->data($id));
            });
        } catch (\Throwable $error) { Storage::disk('local')->delete($paths); throw $error; }
    }
}
