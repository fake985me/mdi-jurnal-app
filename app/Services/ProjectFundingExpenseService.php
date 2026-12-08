<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\InstallationEntry;
use App\Models\Purchase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProjectFundingExpenseService
{
    public function createForRequest(InstallationEntry $entry, bool $refreshRecipient = false): Expense|Purchase|null
    {
        if ($entry->kind !== 'request' || $entry->voided_at) {
            return null;
        }

        return DB::transaction(function () use ($entry, $refreshRecipient) {
            $entry = InstallationEntry::lockForUpdate()->findOrFail($entry->id);
            if ($entry->kind !== 'request' || $entry->voided_at) {
                return null;
            }
            if ($entry->funding_route === 'purchase') {
                return $this->createPurchaseRequest($entry);
            }
            if ($existing = $entry->expense()->lockForUpdate()->first()) {
                $project = $entry->project;
                if ($refreshRecipient && $existing->status === 'unpaid'
                    && (blank($existing->vendor_name) || $existing->vendor_name === $project->project_name)) {
                    $existing->update(['vendor_name' => filled($project->pic_name) ? trim($project->pic_name) : null]);
                }

                return $existing;
            }

            $project = $entry->project;
            abort_if($entry->purchase()->where('status', '!=', 'cancelled')->exists(), 422, 'Pengajuan sudah diproses melalui Purchases.');
            $category = ExpenseCategory::firstOrCreate([
                'name' => $entry->category === 'service' ? 'Pengajuan Jasa Proyek' : 'Pengajuan Material Proyek',
            ]);
            $notes = collect([
                'Pengajuan dana proyek '.$project->project_code.' - '.$project->project_name,
                'RAB: '.$entry->line->name,
                $entry->reference ? 'Referensi: '.$entry->reference : null,
                $entry->notes,
            ])->filter()->implode("\n");
            $expense = $entry->expense()->create([
                'expense_number' => 'EXP-PRJ-'.$entry->entry_date->format('Ymd').'-'.$entry->id,
                'expense_date' => $entry->entry_date,
                'vendor_name' => filled($project->pic_name) ? trim($project->pic_name) : null,
                'reference' => $project->project_code,
                'status' => 'unpaid',
                'subtotal' => $entry->amount,
                'tax_amount' => 0,
                'total_amount' => $entry->amount,
                'notes' => $notes,
                'user_id' => $entry->user_id,
            ]);
            $expense->items()->create([
                'expense_category_id' => $category->id,
                'description' => Str::limit($entry->line->name, 1000, ''),
                'amount' => $entry->amount,
                'tax_rate' => 0,
                'tax_amount' => 0,
                'total' => $entry->amount,
            ]);
            $expense->payment()->create([
                'payment_type' => 'full',
                'amount' => $entry->amount,
                'tax_amount' => 0,
                'status' => 'unpaid',
                'payment_date' => $entry->entry_date,
                'reference_number' => $expense->expense_number,
                'notes' => $notes,
                'user_id' => $entry->user_id,
            ]);

            return $expense;
        });
    }

    /** Keep the original expense in the audit trail when routing it to purchasing. */
    public function routeExpenseToPurchase(Expense $expense): Purchase
    {
        return DB::transaction(function () use ($expense) {
            $entry = InstallationEntry::lockForUpdate()->findOrFail($expense->installation_entry_id);
            $expense = Expense::lockForUpdate()->findOrFail($expense->id);
            abort_unless($expense->status === 'unpaid' && $entry->kind === 'request' && ! $entry->voided_at,
                422, 'Hanya pengajuan aktif yang belum dibayar dapat dialihkan ke Purchase Request.');
            abort_if($expense->payment()->where('status', 'paid')->exists(), 422, 'Biaya sudah dibayar.');
            abort_if((float) $entry->quantity <= 0, 422, 'Quantity pengajuan harus diisi sebelum membuat Purchase Request.');
            $expense->payment()->update(['status' => 'cancelled']);
            $expense->update(['status' => 'cancelled']);
            $entry->update(['funding_route' => 'purchase']);
            $purchase = $this->createPurchaseRequest($entry);
            $expense->update(['notes' => trim($expense->notes."\nDialihkan ke Purchase Request ".$purchase->po_number)]);

            return $purchase;
        });
    }

    /** Called while holding the project lock, in the entry's void transaction. */
    public function cancelForRequest(InstallationEntry $entry): void
    {
        if ($entry->kind !== 'request') {
            return;
        }
        if ($purchase = $entry->purchase()->lockForUpdate()->first()) {
            abort_if($purchase->status === 'paid' || $purchase->payments()->where('status', 'paid')->exists(),
                422, 'Pengajuan tidak dapat dibatalkan karena pembelian terkait sudah dibayar.');
            $purchase->payments()->update(['status' => 'cancelled']);
            $purchase->update(['status' => 'cancelled']);
        }
        $expense = $entry->expense()->lockForUpdate()->first();
        if (! $expense) {
            return;
        }
        abort_if($expense->status === 'paid' || $expense->payment()->where('status', 'paid')->exists(),
            422, 'Pengajuan tidak dapat dibatalkan karena biaya terkait sudah dibayar.');
        $expense->payment()->update(['status' => 'cancelled']);
        $expense->update(['status' => 'cancelled']);
    }

    private function createPurchaseRequest(InstallationEntry $entry): Purchase
    {
        if ($purchase = $entry->purchase()->first()) {
            return $purchase;
        }
        abort_if($entry->expense()->where('status', '!=', 'cancelled')->exists(), 422, 'Pengajuan sudah diproses melalui Expenses.');
        $quantity = (float) $entry->quantity;
        abort_if($quantity <= 0, 422, 'Isi quantity untuk purchase request.');
        $purchase = $entry->purchase()->create([
            'project_investment_id' => $entry->project_investment_id,
            'po_number' => 'PR-PRJ-'.$entry->entry_date->format('Ymd').'-'.$entry->id,
            'transaction_type' => 'request', 'supplier_name' => null,
            'warehouse_id' => $entry->project->warehouse_id, 'order_date' => $entry->entry_date,
            'total_amount' => $entry->amount, 'status' => 'unpaid', 'user_id' => $entry->user_id,
            'notes' => 'Pengajuan dana '.$entry->project->project_code.' / '.$entry->line->name."\n".$entry->notes,
        ]);
        $purchase->items()->create([
            'product_id' => null, 'description' => $entry->line->name,
            'quantity' => $quantity, 'unit' => $entry->line->unit,
            'unit_price' => round((float) $entry->amount / $quantity, 2),
            'subtotal' => $entry->amount, 'is_for_asset' => false,
        ]);

        return $purchase;
    }
}
