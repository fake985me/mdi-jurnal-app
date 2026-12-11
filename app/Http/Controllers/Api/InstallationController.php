<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{InstallationBudgetLine, InstallationEntry, ProjectInvestment};
use App\Services\InstallationReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema, Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InstallationController extends Controller
{
    private function project(int $id, bool $write = false): ProjectInvestment
    {
        $project = ($write ? ProjectInvestment::lockForUpdate() : ProjectInvestment::query())->findOrFail($id);
        abort_unless(in_array($project->type, ['installation', 'design_build'], true), 422, 'This register is for installation projects.');
        if ($write) abort_if(in_array($project->status, ['completed', 'cancelled'], true), 422, 'This project is closed.');
        return $project;
    }

    public function show(int $id, InstallationReportService $service)
    {
        return response()->json($service->report($this->project($id)));
    }

    public function stockOptions(Request $request, int $id)
    {
        $this->project($id);
        $data = $request->validate(['source' => 'required|in:regular,rma', 'search' => 'nullable|string|max:255']);
        $search = $data['search'] ?? '';
        $query = $data['source'] === 'regular'
            ? \App\Models\CurrentStock::with(['product', 'warehouse'])->where('quantity', '>', 0)->whereNotNull('warehouse_id')
            : \App\Models\ReturnedItem::with('product')->whereIn('condition', ['working', 'limited'])->where('available_quantity', '>', 0);
        $query->whereHas('product', function ($q) use ($search) {
            $q->where(fn ($q) => $q->where('is_asset', false)->orWhereNull('is_asset'));
            if ($search !== '') $q->where(fn ($q) => $q->where('title', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"));
        });
        return response()->json($query->orderBy('id')->limit(100)->get()->map(fn ($stock) => [
            'id' => $stock->id, 'name' => $stock->product->title, 'sku' => $stock->product->sku,
            'quantity' => $data['source'] === 'regular' ? $stock->quantity : $stock->available_quantity,
            'warehouse' => $data['source'] === 'regular' ? $stock->warehouse?->name : null,
            'condition' => $data['source'] === 'rma' ? $stock->condition : null,
            'serial_number' => $data['source'] === 'rma' ? $stock->serial_number : null,
        ]));
    }

    private function stockSourceRules(): array
    {
        return ['current_stock_id' => 'nullable|integer|exists:current_stocks,id', 'returned_item_id' => 'nullable|integer|exists:returned_items,id'];
    }

    public function assignStock(Request $request, int $id, int $entryId)
    {
        $data = $request->validate($this->stockSourceRules());
        abort_unless(!empty($data['current_stock_id']) || !empty($data['returned_item_id']), 422, 'Pilih sumber stok.');
        return DB::transaction(function () use ($id, $entryId, $data) {
            $project = $this->project($id, true);
            abort_unless(in_array($project->status, ['approved', 'active'], true), 422, 'Approve the project before issuing stock.');
            $entry = InstallationEntry::where('project_investment_id', $id)->lockForUpdate()->findOrFail($entryId);
            app(\App\Services\InstallationStockService::class)->issue($entry, $data);
            return response()->json($entry);
        }, 3);
    }

    public function saveLine(Request $request, int $id, ?int $lineId = null)
    {
        $data = $request->validate($this->lineRules());
        $this->validateLineBudget($data);
        return DB::transaction(function () use ($id, $lineId, $data) {
            $this->project($id, true);
            $line = $lineId ? InstallationBudgetLine::where('project_investment_id', $id)->findOrFail($lineId) : new InstallationBudgetLine(['project_investment_id' => $id]);
            app(\App\Services\InstallationProgressService::class)->validateSource($id, $data, $lineId);
            abort_if($line->exists && $line->entries()->exists(), 422, 'Budget rows with a transaction history cannot be edited.');
            abort_if($line->exists && Schema::hasTable('installation_adjustments') && $line->adjustments()->exists(), 422, 'Gunakan revisi RAB untuk mempertahankan riwayat penyesuaian.');
            $line->fill($data)->save();
            return response()->json($line, $lineId ? 200 : 201);
        }, 3);
    }

    private function lineRules(): array
    {
        return [
            'name' => 'required|string|max:255', 'unit' => 'required|string|max:30',
            'quantity' => 'required|numeric|min:0.001|max:1000000|decimal:0,3',
            'material_cost' => 'required|numeric|min:0|max:9999999999.99|decimal:0,2',
            'service_cost' => 'required|numeric|min:0|max:9999999999.99|decimal:0,2',
            'material_price' => 'required|numeric|min:0|max:9999999999.99|decimal:0,2',
            'service_price' => 'required|numeric|min:0|max:9999999999.99|decimal:0,2', 'notes' => 'nullable|string|max:5000',
            'progress_source' => ['nullable', 'string', 'max:80', 'regex:/^(auto|manual|material-[1-9][0-9]*|item-[1-9][0-9]*)$/'],
        ];
    }

    private function validateLineBudget(array $data): void
    {
        if ($data['quantity'] * ($data['material_cost'] + $data['service_cost']) > 9999999999999.99) {
            throw ValidationException::withMessages(['material_cost' => 'The total budget for this row exceeds the supported amount.']);
        }
    }

    public function importBudget(Request $request, int $id)
    {
        $rules = [
            'mode' => 'nullable|in:initial,append',
            'lines' => 'required|array|min:1|max:5000',
            'lines.*' => 'required|array:name,unit,quantity,material_cost,service_cost,material_price,service_price,notes,progress_source',
        ];
        foreach ($this->lineRules() as $key => $rule) $rules['lines.*.'.$key] = $rule;
        $data = $request->validate($rules);
        $append = ($data['mode'] ?? 'initial') === 'append';
        foreach ($data['lines'] as $line) $this->validateLineBudget($line);
        return DB::transaction(function () use ($id, $data, $append) {
            $this->project($id, true);
            abort_if(!$append && InstallationBudgetLine::where('project_investment_id', $id)->exists(), 422, 'Import is available only when the installation budget is empty.');
            abort_if(InstallationBudgetLine::where('project_investment_id', $id)->count() + count($data['lines']) > 5000, 422, 'Total RAB rows cannot exceed 5000.');
            foreach ($data['lines'] as $line) {
                app(\App\Services\InstallationProgressService::class)->validateSource($id, $line);
                InstallationBudgetLine::create($line + ['project_investment_id' => $id]);
            }
            return response()->json(['count' => count($data['lines'])], 201);
        }, 3);
    }

    public function deleteLine(int $id, int $lineId)
    {
        return DB::transaction(function () use ($id, $lineId) {
            $this->project($id, true);
            $line = InstallationBudgetLine::where('project_investment_id', $id)->findOrFail($lineId);
            abort_if($line->entries()->exists(), 422, 'Budget rows with a transaction history cannot be deleted.');
            abort_if(Schema::hasTable('installation_adjustments') && $line->adjustments()->exists(), 422, 'Baris RAB memiliki riwayat penyesuaian dan tidak dapat dihapus.');
            $line->delete();
            return response()->json(['message' => 'Budget row deleted.']);
        }, 3);
    }

    public function settings(Request $request, int $id)
    {
        $weights = $request->validate([
            'delivery' => 'required|numeric|min:0|max:100|decimal:0,2',
            'installation' => 'required|numeric|min:0|max:100|decimal:0,2',
            'testing' => 'required|numeric|min:0|max:100|decimal:0,2',
        ]);
        if (abs(array_sum($weights) - 100) > 0.001 || $weights['installation'] + $weights['testing'] <= 0) {
            throw ValidationException::withMessages(['delivery' => 'Weights must total 100%, with an installation or testing milestone.']);
        }
        return DB::transaction(function () use ($id, $weights) {
            $project = $this->project($id, true);
            $project->update(['installation_weights' => array_map('floatval', $weights)]);
            return response()->json($weights);
        }, 3);
    }

    public function progressSource(Request $request, int $id, int $lineId)
    {
        $data = $request->validate(['progress_source' => ['required', 'string', 'max:80', 'regex:/^(auto|manual|material-[1-9][0-9]*|item-[1-9][0-9]*)$/']]);
        return DB::transaction(function () use ($id, $lineId, $data) {
            $this->project($id, true);
            $line = InstallationBudgetLine::where('project_investment_id', $id)->findOrFail($lineId);
            app(\App\Services\InstallationProgressService::class)->validateSource($id, $data + ['unit' => $line->unit], $lineId);
            $before = $line->progress_source ?: 'auto';
            $line->update($data);
            if ($before !== $data['progress_source']) \App\Models\ProjectProgressLog::logChange($id, 'other', 'installation_progress_source', $before, $data['progress_source'], $line->name, ['budget_line_id' => $line->id]);
            return response()->json($line);
        }, 3);
    }

    private function entryRules(string $prefix = ''): array
    {
        return [
            $prefix.'installation_budget_line_id' => 'required|integer',
            $prefix.'kind' => 'required|in:request,purchase,stock,delivery,installation,testing,expense',
            $prefix.'funding_route' => 'nullable|in:expense,purchase',
            $prefix.'category' => 'required_if:'.$prefix.'kind,request,expense|nullable|in:material,service',
            $prefix.'entry_date' => 'required|date',
            $prefix.'quantity' => 'required_if:'.$prefix.'kind,purchase,stock,delivery,installation,testing|nullable|numeric|min:0.001|max:1000000|decimal:0,3',
            $prefix.'amount' => 'required_if:'.$prefix.'kind,request,purchase,stock,expense|nullable|numeric|min:0|max:9999999999999.99|decimal:0,2',
            $prefix.'reference' => 'required_if:'.$prefix.'kind,purchase,stock|nullable|string|max:255',
            $prefix.'notes' => 'nullable|string|max:5000',
        ];
    }

    private function normalizeEntry(array $data, string $amountField = 'amount'): array
    {
        $financial = in_array($data['kind'], ['request', 'purchase', 'stock', 'expense'], true);
        if ($financial && $data['kind'] !== 'stock' && ($data['amount'] ?? 0) <= 0) {
            throw ValidationException::withMessages([$amountField => 'The amount must be greater than zero.']);
        }
        $data['amount'] = $financial ? $data['amount'] : 0;
        if ($data['kind'] === 'request') {
            $data['funding_route'] = $data['funding_route'] ?? 'expense';
            if ($data['funding_route'] === 'purchase' && ($data['quantity'] ?? 0) <= 0) {
                throw ValidationException::withMessages(['quantity' => 'Isi quantity untuk purchase request.']);
            }
        } else {
            unset($data['funding_route']);
        }
        $data['quantity'] = $data['quantity'] ?? 0;
        $data['category'] = in_array($data['kind'], ['purchase', 'stock'], true)
            ? 'material'
            : (in_array($data['kind'], ['request', 'expense'], true) ? ($data['category'] ?? null) : null);
        return $data;
    }

    public function storeEntry(Request $request, int $id)
    {
        $rules = $this->entryRules() + $this->stockSourceRules() + [
            'attachments' => 'nullable|array|max:5',
            'attachments.*' => 'file|mimes:jpg,jpeg,png,pdf|max:20480',
        ];
        if ($request->hasFile('attachments')) {
            $rules['reference'] = 'nullable|string|max:255';
        }
        $validated = $request->validate($rules);
        $uploadedFiles = $request->file('attachments', []);
        if (empty(trim((string) ($validated['reference'] ?? ''))) && !empty($uploadedFiles)) {
            $validated['reference'] = Str::limit($uploadedFiles[0]->getClientOriginalName(), 255, '');
        }
        $data = $this->normalizeEntry(collect($validated)->except('attachments')->all());

        $storedPaths = [];
        try {
            return DB::transaction(function () use ($request, $id, $data, $uploadedFiles, &$storedPaths) {
                $project = $this->project($id, true);
                abort_unless(in_array($project->status, ['approved', 'active'], true) || $data['kind'] === 'request', 422, 'Approve the project before recording actual costs or progress.');
                $line = InstallationBudgetLine::where('project_investment_id', $id)->findOrFail($data['installation_budget_line_id']);
                $files = [];
                foreach ($uploadedFiles as $file) {
                    $path = $file->store("installation-attachments/{$id}", 'local');
                    throw_unless($path, new \RuntimeException('Unable to save attachment.'));
                    $storedPaths[] = $path;
                    $files[] = [
                        'id' => (string) Str::uuid(),
                        'path' => $path,
                        'name' => $file->getClientOriginalName(),
                        'mime' => $file->getClientMimeType(),
                        'size' => $file->getSize(),
                    ];
                }
                $attributes = $data + ['project_investment_id' => $id, 'user_id' => $request->user()->id];
                if (!empty($files) && Schema::hasColumn('installation_entries', 'attachments')) {
                    $attributes['attachments'] = $files;
                }
                $entry = InstallationEntry::create($attributes);
                $this->validateQuantities($line);
                app(\App\Services\InstallationStockService::class)->issue($entry, $data);
                app(\App\Services\ProjectFundingExpenseService::class)->createForRequest($entry);
                return response()->json($entry, 201);
            }, 3);
        } catch (\Throwable $e) {
            if (!empty($storedPaths)) {
                Storage::disk('local')->delete($storedPaths);
            }
            throw $e;
        }
    }

    public function uploadEntryAttachments(Request $request, int $id, int $entryId)
    {
        $request->validate([
            'attachments' => 'required|array|min:1|max:5',
            'attachments.*' => 'file|mimes:jpg,jpeg,png,pdf|max:20480',
        ]);
        $storedPaths = [];
        try {
            return DB::transaction(function () use ($request, $id, $entryId, &$storedPaths) {
                $this->project($id, true);
                $entry = InstallationEntry::where('project_investment_id', $id)->lockForUpdate()->findOrFail($entryId);
                abort_if($entry->voided_at, 422, 'Cannot attach files to a voided entry.');
                $files = $entry->attachments ?? [];
                $incoming = $request->file('attachments', []);
                abort_if(count($files) + count($incoming) > 5, 422, 'Maksimal 5 lampiran bukti per catatan aktivitas.');
                foreach ($incoming as $file) {
                    $path = $file->store("installation-attachments/{$id}", 'local');
                    throw_unless($path, new \RuntimeException('Unable to save attachment.'));
                    $storedPaths[] = $path;
                    $files[] = [
                        'id' => (string) Str::uuid(),
                        'path' => $path,
                        'name' => $file->getClientOriginalName(),
                        'mime' => $file->getClientMimeType(),
                        'size' => $file->getSize(),
                    ];
                }
                $updates = ['attachments' => $files];
                if (empty(trim((string) $entry->reference)) && !empty($incoming)) {
                    $updates['reference'] = Str::limit($incoming[0]->getClientOriginalName(), 255, '');
                }
                $entry->update($updates);
                return response()->json($entry);
            }, 3);
        } catch (\Throwable $e) {
            if (!empty($storedPaths)) {
                Storage::disk('local')->delete($storedPaths);
            }
            throw $e;
        }
    }

    public function downloadEntryAttachment(int $id, int $entryId, string $attachment)
    {
        $this->project($id);
        $entry = InstallationEntry::where('project_investment_id', $id)->findOrFail($entryId);
        $file = collect($entry->attachments ?? [])->firstWhere('id', $attachment);
        abort_unless($file && Storage::disk('local')->exists($file['path']), 404);
        $mime = $file['mime'] ?? Storage::disk('local')->mimeType($file['path']) ?: 'application/octet-stream';
        $safeName = str_replace(['"', "\r", "\n"], '', $file['name'] ?? 'document');
        return Storage::disk('local')->response($file['path'], $safeName, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="'.$safeName.'"',
        ]);
    }

    public function importEntries(Request $request, int $id)
    {
        $rules = [
            'entries' => 'required|array|min:1|max:5000',
            'entries.*' => 'required|array:installation_budget_line_id,kind,category,funding_route,entry_date,quantity,amount,reference,notes',
        ] + $this->entryRules('entries.*.');
        $validated = $request->validate($rules);
        $entries = [];
        foreach ($validated['entries'] as $index => $row) {
            $entries[] = $this->normalizeEntry($row, "entries.$index.amount");
        }
        return DB::transaction(function () use ($request, $id, $entries) {
            $project = $this->project($id, true);
            $isApprovedOrActive = in_array($project->status, ['approved', 'active'], true);
            $affectedLines = [];
            foreach ($entries as $entry) {
                abort_unless($isApprovedOrActive || $entry['kind'] === 'request', 422, 'Approve the project before recording actual costs or progress.');
                $lineId = (int) $entry['installation_budget_line_id'];
                if (!isset($affectedLines[$lineId])) {
                    $affectedLines[$lineId] = InstallationBudgetLine::where('project_investment_id', $id)->findOrFail($lineId);
                }
                $record = InstallationEntry::create($entry + ['project_investment_id' => $id, 'user_id' => $request->user()->id]);
                app(\App\Services\ProjectFundingExpenseService::class)->createForRequest($record);
            }
            foreach ($affectedLines as $line) {
                $this->validateQuantities($line);
            }
            return response()->json(['count' => count($entries)], 201);
        }, 3);
    }

    public function voidEntry(Request $request, int $id, int $entryId)
    {
        $data = $request->validate(['reason' => 'required|string|max:5000']);
        return DB::transaction(function () use ($request, $id, $entryId, $data) {
            $this->project($id, true);
            $entry = InstallationEntry::where('project_investment_id', $id)->lockForUpdate()->findOrFail($entryId);
            abort_if($entry->voided_at, 422, 'This entry has already been voided.');
            if (Schema::hasColumn('installation_entries', 'adjustment_id')) {
                abort_if($entry->adjustment_id || InstallationEntry::where('adjustment_source_id', $entry->id)->exists(),
                    422, 'Aktivitas sudah memiliki penyesuaian. Riwayat asal dan penyesuaian harus dipertahankan.');
            }
            abort_if(in_array($entry->kind, ['request', 'purchase', 'stock'], true) && \App\Models\DeliveryFulfillment::where('request_key', 'installation-'.$entry->id)
                ->whereIn('status', ['shipped', 'in_transit', 'delivered'])->exists(), 422, 'Aktivitas sudah dipakai pengiriman berjalan atau diterima.');
            if (in_array($entry->kind, ['request', 'purchase', 'stock'], true) && Schema::hasTable('delivery_group_members')) {
                abort_if(\App\Models\DeliveryGroupMember::where('request_key', 'installation-'.$entry->id)->whereNull('released_at')->exists(),
                    422, 'Lepaskan dokumen dari gabungan pengiriman sebelum membatalkan aktivitas.');
            }
            app(\App\Services\ProjectFundingExpenseService::class)->cancelForRequest($entry);
            app(\App\Services\InstallationStockService::class)->restore($entry);
            $entry->update(['voided_at' => now(), 'void_reason' => $data['reason'], 'voided_by' => $request->user()->id]);
            if ($entry->serial_numbers) app(\App\Services\InstallationWarrantyService::class)->sync($entry);
            $this->validateQuantities($entry->line);
            return response()->json($entry);
        }, 3);
    }

    private function validateQuantities(InstallationBudgetLine $line): void
    {
        $quantities = app(\App\Services\InstallationProgressService::class)->quantities($line);
        ['delivered' => $delivered, 'installed' => $installed, 'tested' => $tested, 'available' => $available] = $quantities;
        $epsilon = 0.00001;
        if ($delivered > $line->quantity + $epsilon || $installed > $line->quantity + $epsilon || $tested > $installed + $epsilon ||
            ($line->material_cost > 0 && ($delivered > $available + $epsilon || $installed > $delivered + $epsilon))) {
            $format = fn ($value) => rtrim(rtrim(number_format((float) $value, 3, '.', ''), '0'), '.');
            $details = [];
            if ($delivered > $line->quantity + $epsilon) $details[] = 'total penerimaan '.$format($delivered).' melebihi volume RAB '.$format($line->quantity);
            if ($installed > $line->quantity + $epsilon) $details[] = 'total pemasangan '.$format($installed).' melebihi volume RAB '.$format($line->quantity);
            if ($tested > $installed + $epsilon) $details[] = 'total pengujian '.$format($tested).' melebihi pemasangan '.$format($installed);
            if ($line->material_cost > 0 && $delivered > $available + $epsilon) $details[] = 'total penerimaan '.$format($delivered).' melebihi material tersedia '.$format($available);
            if ($line->material_cost > 0 && $installed > $delivered + $epsilon) $details[] = 'total pemasangan '.$format($installed).' melebihi penerimaan '.$format($delivered);
            $message = $line->name.' ('.$line->unit.'): '.implode('; ', $details).'.';
            if ($delivered > min((float) $line->quantity, $available) + $epsilon && $line->entries()->where('kind', 'delivery')
                ->whereNull('voided_at')->where('reference', 'like', 'DN-INSTALLATION-%')->exists()) {
                $message .= ' Penerimaan dari pengiriman sudah tercatat otomatis. Jangan impor ulang aktivitas delivery untuk barang yang sama.';
            }
            throw ValidationException::withMessages(['quantity' => $message]);
        }
    }
}
