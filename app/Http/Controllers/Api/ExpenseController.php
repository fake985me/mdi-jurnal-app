<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Expense, ExpenseCategory};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ExpenseController extends Controller
{
    private const RELATIONS = ['items.category', 'payment.bankAccount', 'user',
        'installationEntry:id,project_investment_id,installation_budget_line_id,quantity',
        'installationEntry.line:id,name,unit'];

    public function index(Request $request)
    {
        $data = $request->validate([
            'search' => 'nullable|string|max:255', 'status' => 'nullable|in:unpaid,paid,cancelled',
            'category_id' => 'nullable|exists:expense_categories,id', 'start_date' => 'nullable|date',
            'end_date' => ['nullable', 'date', ...($request->filled('start_date') ? ['after_or_equal:start_date'] : [])],
            'per_page' => 'nullable|integer|min:1|max:100', 'page' => 'nullable|integer|min:1',
        ]);
        $query = Expense::query();
        if ($request->filled('search')) $query->where(function ($q) use ($data) {
            foreach (['expense_number', 'vendor_name', 'reference', 'notes'] as $field) $q->orWhere($field, 'like', '%'.$data['search'].'%');
        });
        if ($request->filled('status')) $query->where('status', $data['status']);
        if ($request->filled('category_id')) $query->whereHas('items', fn ($q) => $q->where('expense_category_id', $data['category_id']));
        if ($request->filled('start_date')) $query->whereDate('expense_date', '>=', $data['start_date']);
        if ($request->filled('end_date')) $query->whereDate('expense_date', '<=', $data['end_date']);
        $summary = [];
        foreach (['unpaid', 'paid', 'cancelled'] as $status) $summary[$status] = (float) (clone $query)->where('status', $status)->sum('total_amount');
        $summary['total'] = $summary['paid'] + $summary['unpaid'];
        $summary['count'] = (clone $query)->count();
        $summary['overdue'] = (float) (clone $query)->where('status', 'unpaid')->whereDate('due_date', '<', today())->sum('total_amount');
        $rows = $query->with(self::RELATIONS)->orderByDesc('expense_date')->orderByDesc('id')->paginate($data['per_page'] ?? 15);
        return response()->json(array_merge($rows->toArray(), ['summary' => $summary]));
    }

    public function categories() { return response()->json(ExpenseCategory::orderBy('name')->get()); }

    public function storeCategory(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:150|unique:expense_categories,name']);
        return response()->json(ExpenseCategory::create($data), 201);
    }

    public function show(Expense $expense) { return response()->json($expense->load(self::RELATIONS)); }
    public function store(Request $request) { return $this->save($request); }
    public function update(Request $request, Expense $expense) { return $this->save($request, $expense); }

    private function paymentRules(): array
    {
        return ['recipient_name' => 'nullable|string|max:255',
            'bank_account_id' => ['required', Rule::exists('bank_accounts', 'id')->where('is_active', true)->where('currency', 'IDR')],
            'payment_date' => 'required|date', 'method' => 'required|in:cash,transfer,debit,credit,other',
            'destination_bank_name' => 'required_if:method,transfer|nullable|string|max:255',
            'destination_account_number' => 'required_if:method,transfer|nullable|string|max:100',
            'destination_account_name' => 'required_if:method,transfer|nullable|string|max:255'];
    }

    private function destination(array $data): array
    {
        return collect(['destination_bank_name', 'destination_account_number', 'destination_account_name'])
            ->mapWithKeys(fn ($key) => [$key => ($data['method'] ?? null) === 'transfer' ? ($data[$key] ?? null) : null])->all();
    }

    private function attachmentRules(): array
    {
        return ['attachments' => 'nullable|array|max:5', 'attachments.*' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:10240'];
    }

    private function saveAttachments(Expense $expense, Request $request, array &$paths): void
    {
        $files = $expense->attachments ?? [];
        abort_if(count($files) + count($request->file('attachments', [])) > 5, 422, 'Maximum 5 attachments per expense.');
        foreach ($request->file('attachments', []) as $file) {
            $path = $file->store('expense-receipts/'.$expense->id, 'local');
            throw_unless($path, new \RuntimeException('Unable to save receipt.'));
            $paths[] = $path;
            $files[] = ['id' => (string) Str::uuid(), 'path' => $path, 'name' => $file->getClientOriginalName(), 'size' => $file->getSize()];
        }
        $expense->update(['attachments' => $files]);
    }

    private function save(Request $request, ?Expense $expense = null)
    {
        $data = $request->validate([
            'expense_date' => 'required|date', 'due_date' => 'nullable|date|after_or_equal:expense_date',
            'vendor_name' => 'nullable|string|max:255', 'reference' => 'nullable|string|max:255',
            'status' => 'required|in:unpaid,paid', 'notes' => 'nullable|string|max:10000',
            'items' => 'required|array|min:1|max:100', 'items.*.expense_category_id' => 'required|exists:expense_categories,id',
            'items.*' => 'array:expense_category_id,description,amount,tax_rate',
            'items.*.description' => 'nullable|string|max:1000', 'items.*.amount' => 'required|numeric|min:0.01|max:9999999999.99|decimal:0,2',
            'items.*.tax_rate' => 'required|numeric|min:0|max:100|decimal:0,2',
            ...$this->attachmentRules(),
            ...($request->status === 'paid' ? $this->paymentRules() : []),
        ]);
        $paths = [];
        try {
            $record = DB::transaction(function () use ($data, $request, $expense, &$paths) {
                if ($expense) {
                    $expense = Expense::lockForUpdate()->findOrFail($expense->id);
                    abort_if($expense->installation_entry_id, 422, 'Biaya pengajuan proyek mengikuti nominal sumber. Batalkan pengajuan dari proyek jika perlu diperbaiki.');
                    abort_unless($expense->status === 'unpaid', 422, 'Only unpaid expenses can be edited.');
                }
                $items = collect($data['items'])->map(function ($item) {
                    $amount = round((float) $item['amount'], 2);
                    $tax = round($amount * (float) $item['tax_rate'] / 100, 2);
                    return array_merge($item, ['amount' => $amount, 'tax_amount' => $tax, 'total' => round($amount + $tax, 2)]);
                });
                $fields = collect($data)->only(['expense_date', 'due_date', 'vendor_name', 'reference', 'notes', 'status'])->all();
                $fields += ['subtotal' => $items->sum('amount'), 'tax_amount' => $items->sum('tax_amount'), 'total_amount' => $items->sum('total')];
                $fields += $this->destination($data);
                if (!$expense) $expense = Expense::create($fields + [
                    'expense_number' => 'EXP-'.now()->format('Ymd').'-'.strtoupper(Str::random(8)), 'user_id' => auth()->id(),
                ]);
                else $expense->update($fields);
                $this->saveAttachments($expense, $request, $paths);
                $expense->items()->delete();
                $expense->items()->createMany($items->all());
                $expense->payment()->updateOrCreate([], [
                    'amount' => $expense->total_amount, 'tax_amount' => $expense->tax_amount, 'payment_type' => 'full',
                    'status' => $data['status'], 'payment_date' => $data['payment_date'] ?? $data['expense_date'],
                    'bank_account_id' => $data['bank_account_id'] ?? null, 'method' => $data['method'] ?? null,
                    'reference_number' => $expense->expense_number, 'notes' => $expense->notes, 'user_id' => auth()->id(),
                ]);
                return $expense->fresh(self::RELATIONS);
            });
            return response()->json($record, $expense ? 200 : 201);
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($paths);
            throw $error;
        }
    }

    public function pay(Request $request, Expense $expense)
    {
        $data = $request->validate($this->paymentRules() + $this->attachmentRules());
        $paths = [];
        try {
            return DB::transaction(function () use ($data, $expense, $request, &$paths) {
                $expense = Expense::lockForUpdate()->findOrFail($expense->id);
                abort_unless($expense->status === 'unpaid', 422, 'Expense is already paid or cancelled.');
                $recipient = trim($data['recipient_name'] ?? $expense->vendor_name ?? '');
                abort_if($expense->installation_entry_id && $recipient === '', 422, 'Isi nama orang/karyawan penerima pembayaran.');
                $paymentData = collect($data)->only(['bank_account_id', 'payment_date', 'method'])->all();
                $expense->payment()->updateOrCreate([], $paymentData + ['status' => 'paid', 'amount' => $expense->total_amount,
                    'tax_amount' => $expense->tax_amount, 'payment_type' => 'full', 'reference_number' => $expense->expense_number, 'user_id' => auth()->id()]);
                $expense->update(['status' => 'paid', 'vendor_name' => $recipient ?: null] + $this->destination($data));
                $this->saveAttachments($expense, $request, $paths);
                return response()->json($expense->fresh(self::RELATIONS));
            });
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($paths);
            throw $error;
        }
    }

    public function paySelected(Request $request)
    {
        $data = $request->validate([
            'expense_ids' => 'required|array|min:1|max:100',
            'expense_ids.*' => 'required|integer|distinct|exists:expenses,id',
            'expected_total' => 'required|numeric|min:0.01',
            ...$this->paymentRules(),
            ...$this->attachmentRules(),
        ]);
        $paths = [];
        try {
            return DB::transaction(function () use ($data, $request, &$paths) {
                $expenses = Expense::whereIn('id', $data['expense_ids'])->orderBy('id')->lockForUpdate()->get();
                abort_if($expenses->count() !== count($data['expense_ids']) || $expenses->contains(fn ($expense) => $expense->status !== 'unpaid'),
                    422, 'Pilihan biaya berubah atau sudah dibayar/dibatalkan. Muat ulang daftar sebelum membayar.');
                $totalCents = $expenses->sum(fn ($expense) => (int) round((float) $expense->total_amount * 100));
                abort_if($totalCents !== (int) round((float) $data['expected_total'] * 100),
                    422, 'Total biaya berubah. Muat ulang pilihan dan periksa total pembayaran.');
                foreach ($expenses as $expense) {
                    abort_if($expense->installation_entry_id && trim($data['recipient_name'] ?? $expense->vendor_name ?? '') === '',
                        422, 'Isi nama orang/karyawan penerima pembayaran.');
                    abort_if($expense->payment()->where('status', 'paid')->exists(), 422, 'Salah satu biaya sudah memiliki pembayaran lunas.');
                    abort_if(count($expense->attachments ?? []) + count($request->file('attachments', [])) > 5,
                        422, 'Salah satu biaya akan melebihi batas 5 lampiran.');
                }
                $reference = 'EXP-PAY-'.now()->format('Ymd').'-'.strtoupper(Str::random(12));
                // One proof of the combined payment is shared by its allocations.
                // Paid/cancelled expenses cannot be deleted, preserving this evidence.
                $files = [];
                foreach ($request->file('attachments', []) as $file) {
                    $path = $file->store('expense-payments/'.$reference, 'local');
                    throw_unless($path, new \RuntimeException('Unable to save payment evidence.'));
                    $paths[] = $path;
                    $files[] = ['id' => (string) Str::uuid(), 'path' => $path, 'name' => $file->getClientOriginalName(), 'size' => $file->getSize()];
                }
                $paymentData = collect($data)->only(['bank_account_id', 'payment_date', 'method'])->all();
                foreach ($expenses as $expense) {
                    $expense->payment()->updateOrCreate([], $paymentData + [
                        'status' => 'paid', 'amount' => $expense->total_amount, 'tax_amount' => $expense->tax_amount,
                        'payment_type' => 'full', 'reference_number' => $reference, 'user_id' => $request->user()->id,
                    ]);
                    $expense->update(['status' => 'paid', 'vendor_name' => $data['recipient_name'] ?? $expense->vendor_name,
                        'attachments' => array_merge($expense->attachments ?? [], $files)] + $this->destination($data));
                }

                return response()->json([
                    'reference_number' => $reference, 'total_amount' => $totalCents / 100,
                    'count' => $expenses->count(), 'expense_ids' => $expenses->pluck('id'),
                ]);
            });
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($paths);
            throw $error;
        }
    }

    public function requestPurchase(Request $request, \App\Services\ProjectFundingExpenseService $service)
    {
        $data = $request->validate(['expense_ids' => 'required|array|min:1|max:100',
            'expense_ids.*' => 'required|integer|distinct|exists:expenses,id']);
        return DB::transaction(function () use ($data, $service) {
            $expenses = Expense::whereIn('id', $data['expense_ids'])->orderBy('id')->get();
            abort_if($expenses->count() !== count($data['expense_ids'])
                || $expenses->contains(fn ($expense) => ! $expense->installation_entry_id),
                422, 'Pilih biaya yang berasal dari pengajuan dana proyek.');
            // Match the source register's lock order, then lock each expense.
            \App\Models\InstallationEntry::whereIn('id', $expenses->pluck('installation_entry_id'))->orderBy('id')->lockForUpdate()->get();
            $purchases = $expenses->map(fn ($expense) => $service->routeExpenseToPurchase($expense));
            return response()->json(['count' => $purchases->count(),
                'purchases' => $purchases->map->only(['id', 'po_number', 'project_investment_id'])->values()]);
        });
    }

    public function updateRecipient(Request $request, Expense $expense)
    {
        $data = $request->validate(['recipient_name' => 'required|string|max:255']);
        return DB::transaction(function () use ($data, $expense) {
            $expense = Expense::lockForUpdate()->findOrFail($expense->id);
            abort_unless($expense->status === 'unpaid', 422, 'Penerima hanya dapat diubah untuk biaya belum dibayar.');
            $expense->update(['vendor_name' => trim($data['recipient_name'])]);
            return response()->json($expense->fresh(self::RELATIONS));
        });
    }

    public function uploadAttachments(Request $request, Expense $expense)
    {
        $request->validate(['attachments' => 'required|array|min:1|max:5'] + $this->attachmentRules());
        $paths = [];
        try {
            return DB::transaction(function () use ($request, $expense, &$paths) {
                $expense = Expense::lockForUpdate()->findOrFail($expense->id);
                abort_if($expense->status === 'cancelled', 422, 'Cancelled expenses cannot receive new evidence.');
                $this->saveAttachments($expense, $request, $paths);
                return response()->json($expense->fresh(self::RELATIONS));
            });
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($paths);
            throw $error;
        }
    }

    public function cancel(Expense $expense)
    {
        return DB::transaction(function () use ($expense) {
            $expense = Expense::lockForUpdate()->findOrFail($expense->id);
            abort_if($expense->installation_entry_id, 422, 'Batalkan pengajuan dana dari proyek asal agar catatan biaya tetap sesuai.');
            $expense->payment()->update(['status' => 'cancelled']);
            $expense->update(['status' => 'cancelled']);
            return response()->json($expense->fresh(self::RELATIONS));
        });
    }

    public function destroy(Expense $expense)
    {
        $paths = DB::transaction(function () use ($expense) {
            $expense = Expense::lockForUpdate()->findOrFail($expense->id);
            abort_if($expense->installation_entry_id, 422, 'Biaya pengajuan proyek tidak dapat dihapus. Batalkan pengajuan dari proyek asal.');
            abort_unless($expense->status === 'unpaid', 422, 'Only unpaid expenses can be deleted.');
            $paths = collect($expense->attachments ?? [])->pluck('path')->all();
            $expense->payment()->delete();
            $expense->delete();
            return $paths;
        });
        Storage::disk('local')->delete($paths);
        return response()->json(['message' => 'Expense deleted.']);
    }

    public function attachment(Expense $expense, string $attachment)
    {
        $file = collect($expense->attachments ?? [])->firstWhere('id', $attachment);
        abort_unless($file && Storage::disk('local')->exists($file['path']), 404);
        return Storage::disk('local')->download($file['path'], $file['name']);
    }
}
