<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ProjectInvestment;
use App\Models\ProjectInvestmentItem;
use App\Services\StockSyncService;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ProjectInvestmentController extends Controller
{
    public function __construct(private StockSyncService $stockService) {}
    public function index(Request $request)
    {
        $request->validate([
            'type' => 'nullable|in:invest,installation,maintenance_service,design_build',
            'search' => 'nullable|string|max:255',
            'status' => 'nullable|in:pending,approved,active,completed,cancelled',
            'page' => 'sometimes|integer|min:1',
            'per_page' => 'sometimes|integer|min:1|max:1000',
        ]);
        try {
            $query = ProjectInvestment::with(['items.product', 'materials', 'user', 'approver', 'warehouse', 'contract']);

            if ($request->filled('type')) {
                $types = in_array($request->type, ['installation', 'design_build'], true)
                    ? [ProjectInvestment::TYPE_INSTALLATION, ProjectInvestment::TYPE_DESIGN_BUILD]
                    : [$request->type];
                $query->whereIn('type', $types);
            }

            if ($request->has('status') && !empty($request->status)) {
                $query->where('status', $request->status);
            }

            if ($request->has('search') && !empty($request->search)) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('project_name', 'like', "%{$search}%")
                      ->orWhere('project_code', 'like', "%{$search}%")
                      ->orWhere('client_name', 'like', "%{$search}%");
                });
            }

            $projects = $query->orderBy('created_at', 'desc')->orderBy('id', 'desc')
                ->paginate($request->per_page ?? 15);
            $projects->through(fn ($project) => app(\App\Services\InstallationReportService::class)->projectData($project));

            return response()->json($projects);
        } catch (\Exception $e) {
            \Log::error('Project Investment API Error: ' . $e->getMessage());
            return response()->json(['message' => 'Error loading projects'], 500);
        }
    }

    public function store(\App\Http\Requests\StoreProjectRequest $request, \App\Services\ProjectCreationService $service)
    {
        $project = $service->create($request->validated(), (int) $request->user()->id);
        return response()->json($project, 201);
    }

    public function updateTax(Request $request, $id, \App\Services\ProjectSaleSyncService $syncService)
    {
        $validated = $request->validate([
            'tax_type' => ['nullable', 'string', 'max:50', \Illuminate\Validation\Rule::exists('tax_rates', 'code')->where('is_active', true)],
        ]);
        $syncService->updateTax((int) $id, $validated['tax_type'] ?? null, (int) $request->user()->id);
        return $this->show($id);
    }
    public function show($id)
    {
        $project = ProjectInvestment::with([
            'customer', 'salesPerson',
            'items.product',
            'items.transfers',
            'materials',
            'tasks.assignee',
            'progressLogs.updatedBy',
            'user',
            'approver',
            'warehouse',
            'contract',
        ])->findOrFail($id);
        if (\Illuminate\Support\Facades\Schema::hasColumn('sales', 'project_investment_id')) {
            $project->load('sale.items');
            if (\Illuminate\Support\Facades\Schema::hasTable('deliveries') && \Illuminate\Support\Facades\Schema::hasTable('delivery_items')) {
                $project->load('sale.delivery.items');
                if ($project->sale?->delivery && $project->items->contains(fn ($item) => empty($item->serial_numbers))) {
                    DB::transaction(fn () => app(\App\Services\ProjectSaleSyncService::class)->syncSerialsFromDelivery($project->sale->delivery));
                    $project->load('items.product');
                }
            }
        }
        $project->setAttribute('legacy_transfers', !$project->warehouse_id ? collect() : \App\Models\StockTransfer::with('product')
            ->whereNull('project_investment_item_id')->where(function ($q) use ($project) {
                $q->where('to_warehouse_id', $project->warehouse_id)->orWhere('from_warehouse_id', $project->warehouse_id);
            })->get());
        return response()->json(app(\App\Services\InstallationReportService::class)->projectData($project));
    }

    public function update(Request $request, $id)
    {
        $project = ProjectInvestment::findOrFail($id);

        $validated = $request->validate([
            'project_name' => 'sometimes|string|max:255',
            'client_name' => 'sometimes|string|max:255',
            'client_contact' => 'nullable|string',
            'project_location' => 'nullable|string|max:500',
            'pic_name' => 'nullable|string|max:255',
            'pic_phone' => 'nullable|string|max:50',
            'description' => 'nullable|string',
            'scope_of_work' => 'nullable|string',
            'expected_end_date' => 'nullable|date',
            'duration_days' => 'nullable|integer|min:1',
            'po_number' => 'nullable|string|max:100',
            'po_value' => 'nullable|numeric|min:0',
            'po_date' => 'nullable|date',
        ]);

        $project->update($validated);
        return response()->json($project->load(['items.product', 'materials', 'user']));
    }

    /**
     * Update project progress (delivery/installation)
     */
    public function updateProgress(Request $request, $id)
    {
        $validated = $request->validate([
            'delivery_progress' => 'nullable|numeric|min:0|max:100',
            'installation_progress' => 'nullable|numeric|min:0|max:100',
            'notes' => 'nullable|string',
        ]);
        return DB::transaction(function () use ($id, $validated) {
            $project = ProjectInvestment::lockForUpdate()->findOrFail($id);
            $reports = app(\App\Services\InstallationReportService::class);
            $data = $reports->projectData($project);
            foreach (['delivery', 'installation'] as $stage) {
                $field = $stage.'_progress';
                if (!isset($validated[$field])) continue;
                if (($data['progress_management'][$stage] ?? null) === 'installation_report') {
                    if (abs((float) $validated[$field] - $data[$field]) > 0.001) {
                        throw \Illuminate\Validation\ValidationException::withMessages([$field => 'Progres dihitung dari rincian RAB. Perbarui penerimaan atau volume pekerjaan pada RAB & Progres Instalasi.']);
                    }
                    continue;
                }
                if (floor($validated[$field]) != $validated[$field]) throw \Illuminate\Validation\ValidationException::withMessages([$field => 'Manual progress must be a whole percentage.']);
                $project->updateProgress($field, $validated[$field], $validated['notes'] ?? null);
            }
            return response()->json($reports->projectData($project->load(['progressLogs.updatedBy'])));
        }, 3);
    }

    /**
     * Get progress history
     */
    public function progressHistory($id)
    {
        $project = ProjectInvestment::findOrFail($id);
        $logs = $project->progressLogs()->with('updatedBy')->orderBy('created_at', 'desc')->get();
        return response()->json($logs);
    }

    public function destroy($id)
    {
        $project = ProjectInvestment::findOrFail($id);
        abort_if($project->customer_id, 422, 'Gunakan pembatalan agar riwayat customer dan penjualan project tetap tersimpan.');
        
        if ($project->items()->exists() || $project->materials()->exists() || $project->progressLogs()->exists()) {
            return response()->json(['message' => 'Proyek memiliki catatan barang/material. Gunakan pembatalan untuk mempertahankan riwayat.'], 422);
        }

        $project->delete();
        return response()->json(['message' => 'Project deleted successfully']);
    }

    /**
     * Approve project and request manual shipments
     */
    public function approve($id)
    {
        $project = ProjectInvestment::with('items.product')->findOrFail($id);
        
        if ($project->status !== 'pending') {
            return response()->json(['message' => 'Only pending projects can be approved'], 422);
        }

        DB::beginTransaction();
        try {
            $project = ProjectInvestment::lockForUpdate()->findOrFail($id);
            if ($project->status !== 'pending') throw new \RuntimeException('Proyek sudah diproses.');
            foreach (($project->customer_id && $project->type !== 'invest') || $project->type === 'maintenance_service' ? [] : $project->items as $item) {
                if (!$item->stock_deducted && !$item->transfers()->whereIn('status', ['pending', 'in_transit', 'completed'])->exists()) {
                    app(\App\Services\ProjectStockTransferService::class)->request($item);
                }
            }

            $project->update([
                'status' => 'approved',
                'approved_by' => auth()->id(),
                'approved_at' => now(),
            ]);

            DB::commit();
            return response()->json($project->load(['items.product', 'user', 'approver']));
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * Start project (change to active)
     */
    public function start($id)
    {
        $project = ProjectInvestment::findOrFail($id);
        
        if ($project->status !== 'approved') {
            return response()->json(['message' => 'Only approved projects can be started'], 422);
        }

        $project->update(['status' => 'active']);
        return response()->json($project->load(['items.product', 'user', 'approver']));
    }

    /**
     * Complete project
     */
    public function complete($id)
    {
        return DB::transaction(function () use ($id) {
            $project = ProjectInvestment::lockForUpdate()->findOrFail($id);
        
            if (!in_array($project->status, ['approved', 'active'])) {
                return response()->json(['message' => 'Only approved or active projects can be completed'], 422);
            }

            if (($project->type !== 'maintenance_service' && $project->items()->where('stock_deducted', false)->exists()) || \App\Models\StockTransfer::whereHas('projectItem', fn ($q) => $q->where('project_investment_id', $project->id))->whereIn('status', ['pending', 'in_transit'])->exists() || $project->materials()->whereColumn('quantity_received', '<', 'quantity_planned')->exists()) {
                return response()->json(['message' => 'Selesaikan pengiriman dan penerimaan seluruh barang/material sebelum menyelesaikan proyek.'], 422);
            }
            $project->update([
                'status' => 'completed',
                'actual_end_date' => now(),
            ]);

            return response()->json($project->load(['items.product', 'user', 'approver']));
        });
    }

    /**
     * Cancel project and return stock
     */
    public function cancel($id)
    {
        $project = ProjectInvestment::with('items')->findOrFail($id);
        
        if ($project->status === 'completed') {
            return response()->json(['message' => 'Completed projects cannot be cancelled'], 422);
        }

        DB::beginTransaction();
        try {
            $project = ProjectInvestment::with('items')->lockForUpdate()->findOrFail($id);
            if ($project->status === 'completed') throw new \RuntimeException('Completed projects cannot be cancelled.');
            if ($project->customer_id && $project->type !== 'invest') {
                $sale = $project->sale()->lockForUpdate()->firstOrFail();
                if ($sale->payments()->where('status', 'paid')->exists() || $project->items()->where('stock_deducted', true)->exists()) {
                    throw new \RuntimeException('Selesaikan proses retur atau pembayaran sebelum membatalkan project.');
                }
                if ($sale->sale_kind !== 'service') app(\App\Services\ProjectSaleStockService::class)->transition($sale, 'cancelled');
                $sale->update(['status' => 'cancelled']);
                $sale->delivery()->update(['status' => 'cancelled']);
                $sale->payments()->where('status', 'unpaid')->update(['status' => 'cancelled']);
                if ($project->type === 'maintenance_service') $this->returnItemsToStock($project);
            } else {
                $this->returnItemsToStock($project);
            }

            $project->update(['status' => 'cancelled']);

            DB::commit();
            return response()->json($project->load(['items.product', 'user', 'approver']));
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * Export project to Excel
     */
    public function export($id)
    {
        $project = ProjectInvestment::with(['items.product', 'user', 'approver'])->findOrFail($id);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        // Header
        $sheet->setCellValue('A1', 'PROJECT INVESTMENT REPORT');
        $sheet->mergeCells('A1:F1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16);

        // Project Info
        $sheet->setCellValue('A3', 'Project Code:');
        $sheet->setCellValue('B3', $project->project_code);
        $sheet->setCellValue('A4', 'Project Name:');
        $sheet->setCellValue('B4', $project->project_name);
        $sheet->setCellValue('A5', 'Client:');
        $sheet->setCellValue('B5', $project->client_name);
        $sheet->setCellValue('A6', 'Status:');
        $sheet->setCellValue('B6', strtoupper($project->status));
        $sheet->setCellValue('A7', 'Start Date:');
        $sheet->setCellValue('B7', $project->start_date?->format('d/m/Y'));
        $sheet->setCellValue('A8', 'Total Value:');
        $sheet->setCellValue('B8', 'Rp ' . number_format($project->total_value, 0, ',', '.'));

        // Items Header
        $sheet->setCellValue('A10', 'No');
        $sheet->setCellValue('B10', 'Product');
        $sheet->setCellValue('C10', 'Quantity');
        $sheet->setCellValue('D10', 'Unit Price');
        $sheet->setCellValue('E10', 'Total');
        $sheet->setCellValue('F10', 'Notes');
        $sheet->getStyle('A10:F10')->getFont()->setBold(true);

        // Items Data
        $row = 11;
        $no = 1;
        foreach ($project->items as $item) {
            $sheet->setCellValue('A' . $row, $no);
            $sheet->setCellValue('B' . $row, $item->product->title ?? 'N/A');
            $sheet->setCellValue('C' . $row, $item->quantity);
            $sheet->setCellValue('D' . $row, 'Rp ' . number_format($item->unit_price, 0, ',', '.'));
            $sheet->setCellValue('E' . $row, 'Rp ' . number_format($item->total_price, 0, ',', '.'));
            $sheet->setCellValue('F' . $row, $item->notes ?? '-');
            $row++;
            $no++;
        }

        $row += 2;
        $sheet->fromArray(['Material', 'Unit', 'Planned', 'Received', 'Installed', 'Unit Price', 'Total'], null, 'A'.$row++);
        foreach ($project->materials as $material) {
            $sheet->fromArray([$material->name, $material->unit, $material->quantity_planned, $material->quantity_received,
                $material->quantity_installed, $material->unit_price, $material->total_price], null, 'A'.$row++);
        }

        // Auto width
        foreach (range('A', 'F') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $filename = 'Project_' . $project->project_code . '_' . date('Ymd') . '.xlsx';
        
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $filename . '"');
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    private function returnItemsToStock(ProjectInvestment $project)
    {
        $service = app(\App\Services\ProjectStockTransferService::class);
        foreach ($project->items as $item) {
            $pending = $item->transfers()->whereIn('status', ['pending', 'in_transit'])->where('project_action', '!=', 'return')->get();
            $missing = $pending->where('project_action', 'replacement')->sum('quantity');
            foreach ($pending as $transfer) $service->transition($transfer, 'cancelled');
            if ($item->stock_deducted && !$item->transfers()->where('project_action', 'return')->whereIn('status', ['pending', 'in_transit', 'completed'])->exists()) {
                $quantity = max(0, $item->quantity - $missing);
                if ($quantity) $service->request($item, 'return', $quantity);
            }
        }
    }
}
