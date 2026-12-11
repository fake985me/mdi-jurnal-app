<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Warranty;
use App\Models\Sale;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class WarrantyController extends Controller
{
    private function period(Request $request, ?Warranty $warranty = null): array
    {
        $data = array_merge([
            'status' => $warranty?->status ?? 'pending',
            'start_date' => $warranty?->start_date?->toDateString(),
            'end_date' => $warranty?->end_date?->toDateString(),
        ], $request->only(['status', 'start_date', 'end_date']));
        if (!$request->has('end_date') && $request->has('start_date')) $data['end_date'] = null;
        // Validate the start before computing the default anniversary.
        Validator::make($data, [
            'status' => 'required|in:pending,active,expired,claimed',
            'start_date' => 'required_if:status,active,expired,claimed|nullable|date',
        ])->validate();
        if ($data['start_date'] && !$data['end_date']) {
            $data['end_date'] = Carbon::parse($data['start_date'])->addYearNoOverflow()->toDateString();
        }
        Validator::make($data, ['end_date' => 'nullable|date|after:start_date'])->validate();
        abort_if($data['end_date'] && !$data['start_date'], 422, 'Isi tanggal mulai garansi.');
        return $data + ['warranty_period_months' => 12];
    }

    public function index(Request $request)
    {
        try {
            $query = Warranty::with(['sale.customer', 'product', 'installationEntry.project']);

            // Filter by status
            if ($request->has('status') && !empty($request->status)) {
                $query->where('status', $request->status);
            }

            // Search
            if ($request->has('search') && !empty($request->search)) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('warranty_code', 'like', "%{$search}%")
                      ->orWhere('serial_number', 'like', "%{$search}%")
                      ->orWhereHas('sale', function($sq) use ($search) {
                          $sq->where('invoice_number', 'like', "%{$search}%");
                      })
                      ->orWhereHas('product', function($pq) use ($search) {
                          $pq->where('title', 'like', "%{$search}%");
                      })
                      ->orWhereHas('installationEntry.project', function ($pq) use ($search) {
                          $pq->where('project_code', 'like', "%{$search}%")->orWhere('project_name', 'like', "%{$search}%");
                      });
                });
            }

            $warranties = $query->orderBy('sale_id', 'desc')
                ->orderBy('product_id')
                ->orderBy('serial_number')
                ->paginate($request->per_page ?? 15);

            return response()->json($warranties);
        } catch (\Exception $e) {
            \Log::error('Warranties API Error: ' . $e->getMessage());
            \Log::error('Stack trace: ' . $e->getTraceAsString());
            return response()->json([
                'message' => 'Error loading warranties',
                'error' => $e->getMessage(),
                'trace' => config('app.debug') ? $e->getTraceAsString() : null
            ], 500);
        }
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'sale_id' => 'required|exists:sales,id',
            'product_id' => 'required|exists:products,id',
            'warranty_code' => 'required|unique:warranties,warranty_code',
            'serial_number' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
        ]);

        $warranty = Warranty::create([
            ...$validated, ...$this->period($request),
            'user_id' => auth()->id(),
        ]);

        return response()->json($warranty->load(['sale', 'product']), 201);
    }

    public function batchStore(Request $request)
    {
        $validated = $request->validate([
            'sale_id' => 'required|exists:sales,id',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.serial_number' => 'nullable|string|max:255',
        ]);

        $period = $this->period($request);
        $warranties = \Illuminate\Support\Facades\DB::transaction(function () use ($validated, $period) {
            $created = [];
            foreach ($validated['items'] as $item) {
                $created[] = Warranty::create([
                    'warranty_code' => Warranty::generateUniqueCode($item['product_id']),
                    'sale_id' => $validated['sale_id'],
                    'product_id' => $item['product_id'],
                    'serial_number' => $item['serial_number'] ?? null,
                    ...$period,
                    'notes' => $validated['notes'] ?? null,
                    'user_id' => auth()->id(),
                ]);
            }
            return $created;
        });

        return response()->json([
            'message' => count($warranties) . ' warranties created successfully',
            'data' => $warranties,
        ], 201);
    }

    public function show($id)
    {
        $warranty = Warranty::with(['sale.invoice', 'sale.delivery', 'sale.customer', 'product', 'installationEntry.project'])->findOrFail($id);
        $warranty->setAttribute('coverage_end_date', $warranty->coverageEndDate(
            $warranty->sale?->invoice?->invoice_date ?? $warranty->sale?->sale_date
        )?->toDateString());
        $warranty->setAttribute('tracking_number', $warranty->sale?->delivery?->tracking_number
            ?: \App\Models\DeliveryFulfillment::where('request_key', $warranty->installation_entry_id
                ? 'installation-'.$warranty->installation_entry_id : 'sale-'.$warranty->sale_id)->value('tracking_number'));
        return response()->json($warranty);
    }

    public function batchEdit(Request $request)
    {
        $data = $request->validate([
            'sale_id' => 'nullable|integer|exists:sales,id',
            'project_id' => 'nullable|integer|exists:project_investments,id',
        ]);
        abort_unless(!empty($data['sale_id']) || !empty($data['project_id']), 422, 'Pilih faktur atau proyek garansi.');
        $query = Warranty::with(['product', 'sale', 'installationEntry.project'])->where('status', '!=', 'void');
        if (!empty($data['sale_id'])) $query->where('sale_id', $data['sale_id']);
        else $query->whereHas('installationEntry', fn ($q) => $q->where('project_investment_id', $data['project_id']));
        $rows = $query->orderBy('product_id')->orderBy('serial_number')->limit(1001)->get();
        abort_if($rows->count() > 1000, 422, 'Maksimal 1000 garansi per perubahan.');
        return response()->json(['data' => $rows]);
    }

    public function batchUpdate(Request $request)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1|max:1000',
            'ids.*' => 'required|integer|distinct|min:1',
            'status' => 'required|in:pending,active,expired,claimed',
        ]);
        return DB::transaction(function () use ($request, $data) {
            $rows = Warranty::whereIn('id', $data['ids'])->orderBy('id')->lockForUpdate()->get();
            abort_if($rows->count() !== count($data['ids']) || $rows->contains(fn ($row) => $row->status === 'void'),
                422, 'Sebagian garansi tidak tersedia atau dibatalkan. Muat ulang daftar garansi.');
            foreach ($rows as $row) $row->update($this->period($request, $row));
            return response()->json(['count' => $rows->count()]);
        });
    }

    public function update(Request $request, $id)
    {
        $warranty = Warranty::findOrFail($id);
        if ($warranty->installation_entry_id) {
            foreach (['sale_id', 'product_id', 'serial_number'] as $field) {
                abort_if($request->has($field) && (string) $request->input($field) !== (string) $warranty->$field,
                    422, 'Produk dan SN mengikuti pengiriman proyek asal.');
            }
            abort_if($warranty->status === 'void', 422, 'Sumber garansi dibatalkan. Perbaiki dari pengiriman proyek asal.');
        }

        $validated = $request->validate([
            'sale_id' => 'nullable|exists:sales,id',
            'product_id' => 'sometimes|required|exists:products,id',
            'serial_number' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
        ]);

        $warranty->update($validated + $this->period($request, $warranty));

        return response()->json($warranty->load(['sale', 'product']));
    }

    public function destroy($id)
    {
        $warranty = Warranty::findOrFail($id);
        abort_if($warranty->installation_entry_id, 422, 'Garansi proyek wajib tersimpan. Batalkan aktivitas dari proyek asal.');
        $warranty->delete();

        return response()->json(['message' => 'Warranty deleted successfully']);
    }
}
