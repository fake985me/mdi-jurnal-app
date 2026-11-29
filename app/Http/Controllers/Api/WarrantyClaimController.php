<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{RMA, Warranty};
use App\Services\RMAInspectionService;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

class WarrantyClaimController extends Controller
{
    public function inspectionBatch(Request $request)
    {
        $data = $request->validate(['ids' => 'required|array|min:1|max:50', 'ids.*' => 'required|integer|min:1|distinct']);
        $rmas = RMA::with(['product', 'sale'])->whereIn('id', $data['ids'])->get()->keyBy('id');
        if ($rmas->count() !== count($data['ids'])) {
            throw ValidationException::withMessages(['ids' => 'Sebagian RMA tidak ditemukan. Muat ulang daftar RMA.']);
        }
        return response()->json(['rmas' => collect($data['ids'])->map(fn ($id) => $rmas[$id])->values()]);
    }

    public function inspectBatch(Request $request)
    {
        $data = $request->validate([
            'items' => 'required|array|min:1|max:50',
            'items.*.id' => 'required|integer|min:1|distinct',
            'items.*.result' => 'required|in:normal,replace',
            'items.*.condition' => 'required|string|max:5000',
            'items.*.replacement_serial_numbers' => 'sometimes|array|min:1',
            'items.*.replacement_serial_numbers.*' => 'required|string|max:255',
        ]);
        $results = DB::transaction(function () use ($data) {
            // Lock in a stable order before processing mixed repairs/replacements.
            $rmas = RMA::whereIn('id', array_column($data['items'], 'id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $serials = [];
            $originals = [];
            foreach ($rmas as $rma) {
                foreach (explode(',', $rma->serial_number ?? '') as $serial) {
                    if (trim($serial) !== '') $originals[$rma->product_id.':'.strtolower(trim($serial))] = true;
                }
            }
            foreach ($data['items'] as $index => $item) {
                $rma = $rmas->get($item['id']);
                if (!$rma) throw ValidationException::withMessages(["items.{$index}.id" => 'RMA tidak ditemukan.']);
                if ($item['result'] !== 'replace') continue;
                foreach ($item['replacement_serial_numbers'] ?? [] as $serial) {
                    $key = $rma->product_id.':'.strtolower(trim($serial));
                    if (isset($serials[$key]) || isset($originals[$key])) {
                        throw ValidationException::withMessages(["items.{$index}.replacement_serial_numbers" => $rma->rma_code.': SN pengganti duplikat atau masih digunakan barang yang diklaim.']);
                    }
                    $serials[$key] = true;
                }
            }
            $results = [];
            foreach ($data['items'] as $index => $item) {
                try {
                    $results[] = app(RMAInspectionService::class)->inspect((int) $item['id'], $item);
                } catch (\RuntimeException $error) {
                    throw ValidationException::withMessages(["items.{$index}" => $rmas[$item['id']]->rma_code.': '.$error->getMessage()]);
                }
            }
            return $results;
        });
        return response()->json(['message' => count($results).' hasil inspeksi disimpan. Permintaan pengiriman tersedia di Delivery.',
            'processed_count' => count($results), 'results' => $results]);
    }
    public function correctReplacement(Request $request, $id)
    {
        $data = $request->validate(['replacement_serial_numbers' => 'required|array|min:1', 'replacement_serial_numbers.*' => 'required|string|max:255|distinct:ignore_case']);
        try {
            $rma = app(\App\Services\RMAReplacementCorrectionService::class)->correct((int) $id, $data['replacement_serial_numbers']);
            return response()->json(['message' => 'SN pengganti dan stok retur diperbarui.', 'rma' => $rma]);
        } catch (\Exception $e) { return response()->json(['message' => $e->getMessage()], 422); }
    }
    public function store(Request $request, $id)
    {
        $data = $request->validate([
            'issue_date' => 'required|date',
            'notes' => 'nullable|string|max:5000',
            'customer_contact' => 'nullable|string|max:255',
            'claim_reasons' => 'required|array|min:1|max:5',
            'claim_reasons.*' => ['required', 'distinct', Rule::in(['hardware', 'software', 'overheating', 'power', 'other'])],
            'hardware_details' => [Rule::requiredIf(in_array('hardware', (array) $request->input('claim_reasons', []), true)), 'nullable', 'string', 'max:1000'],
            'other_details' => [Rule::requiredIf(in_array('other', (array) $request->input('claim_reasons', []), true)), 'nullable', 'string', 'max:1000'],
            'evidence' => 'required|array|min:1|max:5',
            'evidence.*' => 'required|file|mimes:jpg,jpeg,png,webp,mp4,mov,webm|max:20480',
        ]);
        $evidenceFiles = [];
        try {
            return DB::transaction(function () use ($id, $data, $request, &$evidenceFiles) {
                $warranty = Warranty::whereKey($id)->lockForUpdate()->firstOrFail();
                $warranty->load(['sale.invoice']);
                $sale = $warranty->sale;
                abort_unless($sale && $sale->status !== 'cancelled' && $warranty->isActiveOn($sale->invoice?->invoice_date ?? $sale->sale_date), 422, 'Garansi tidak aktif atau penjualan dibatalkan.');
                abort_unless(trim($warranty->serial_number ?? '') !== '', 422, 'SN produk harus diisi sebelum membuat klaim.');
                abort_if(RMA::where('sale_id', $sale->id)->where('product_id', $warranty->product_id)
                    ->where('serial_number', $warranty->serial_number)->whereNotIn('status', ['rejected', 'completed'])->exists(), 422, 'SN ini masih memiliki klaim yang sedang diproses.');
                $labels = ['hardware' => 'Faulty (Hardware)', 'software' => 'Faulty (Software)', 'overheating' => 'Overheating', 'power' => 'Power issues', 'other' => 'Other'];
                $reasons = array_map(function ($reason) use ($data, $labels) {
                    $details = match ($reason) {
                        'hardware' => $data['hardware_details'],
                        'other' => $data['other_details'],
                        default => null,
                    };
                    return $labels[$reason].($details ? ': '.$details : '');
                }, $data['claim_reasons']);
                foreach ($request->file('evidence', []) as $file) {
                    $path = $file->store('rma-evidence', 'public');
                    if (!$path) {
                        throw new \RuntimeException('Gagal menyimpan bukti klaim.');
                    }
                    $evidenceFiles[] = ['path' => $path, 'original_name' => $file->getClientOriginalName(),
                        'mime_type' => $file->getMimeType(), 'size' => $file->getSize()];
                }
                $rma = RMA::create([
                    'rma_code' => 'RMA-'.now()->format('Ymd').'-'.strtoupper(Str::random(6)),
                    'warranty_id' => $warranty->id, 'sale_id' => $sale->id,
                    'sale_item_id' => $sale->items()->where('product_id', $warranty->product_id)->value('id'),
                    'product_id' => $warranty->product_id, 'serial_number' => $warranty->serial_number,
                    'customer_name' => $sale->customer_name,
                    'customer_contact' => $data['customer_contact'] ?? $sale->customer_phone,
                    'quantity' => 1, 'reason' => 'warranty_claim', 'status' => 'pending',
                    'issue_date' => $data['issue_date'],
                    'notes' => "Claim Reason:\n- ".implode("\n- ", $reasons).(!empty($data['notes']) ? "\n\nNotes:\n".$data['notes'] : ''),
                    'evidence_files' => $evidenceFiles,
                    'warranty_claim_flow' => true, 'user_id' => auth()->id(),
                ]);
                return response()->json($rma, 201);
            });
        } catch (\Throwable $e) {
            Storage::disk('public')->delete(array_column($evidenceFiles, 'path'));
            throw $e;
        }
    }

    public function inspect(Request $request, $id)
    {
        $data = $request->validate([
            'result' => 'required|in:normal,replace',
            'condition' => 'required|string|max:5000',
            'replacement_serial_numbers' => 'sometimes|array|min:1',
            'replacement_serial_numbers.*' => 'required|string|max:255|distinct:ignore_case',
        ]);
        try {
            return response()->json(['message' => 'Hasil pengecekan disimpan. Permintaan pengiriman tersedia di Delivery.',
                ...app(RMAInspectionService::class)->inspect((int) $id, $data)]);
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
