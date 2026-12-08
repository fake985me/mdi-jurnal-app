<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\ProjectInvestment;
use App\Models\Purchase;

class ProjectFinancialHistoryService
{
    public function report(ProjectInvestment $project): array
    {
        $rows = collect();
        $sale = $project->sale;
        if ($sale) {
            $sale->load(['payments.bankAccount', 'payments.user']);
            foreach ($sale->payments as $payment) {
                $rows->push($this->row('sale', $sale, $payment, 'in', $sale->invoice_number, $sale->customer_name, []));
            }
        }
        $expenses = Expense::whereHas('installationEntry', fn ($query) => $query->where('project_investment_id', $project->id))
            ->with(['items', 'payment.bankAccount', 'payment.user', 'installationEntry.line'])->get();
        foreach ($expenses as $expense) {
            $items = $expense->items->map(fn ($item) => [
                'name' => $item->description, 'quantity' => $expense->installationEntry->quantity,
                'unit' => $expense->installationEntry->line->unit, 'total' => $item->total,
            ])->all();
            $rows->push($this->row('expense', $expense, $expense->payment, 'out', $expense->expense_number, $expense->vendor_name, $items));
        }
        $purchases = Purchase::where('project_investment_id', $project->id)
            ->with(['items.product', 'payments.bankAccount', 'payments.user'])->get();
        foreach ($purchases as $purchase) {
            $items = $purchase->items->map(fn ($item) => [
                'name' => $item->description ?: $item->product?->title, 'quantity' => $item->quantity,
                'unit' => $item->unit, 'total' => $item->subtotal,
            ])->all();
            $type = $purchase->transaction_type === 'request' ? 'purchase_request' : 'purchase';
            if ($purchase->payments->isEmpty()) {
                $rows->push($this->row($type, $purchase, null, 'out', $purchase->po_number, $purchase->supplier_name, $items));
            } else {
                foreach ($purchase->payments as $payment) {
                    $rows->push($this->row($type, $purchase, $payment, 'out', $purchase->po_number, $purchase->supplier_name, $items));
                }
            }
        }
        $paid = $rows->where('status', 'paid');
        $sum = fn ($set) => round($set->sum(fn ($row) => (int) round($row['amount'] * 100)) / 100, 2);
        $incoming = $sum($paid->where('direction', 'in'));
        $outgoing = $sum($paid->where('direction', 'out'));

        return [
            'project_id' => $project->id, 'project_code' => $project->project_code,
            'sale_id' => $sale?->id, 'invoice_number' => $sale?->invoice_number,
            'invoice_total' => $sale ? app(PaymentBalanceService::class)->total($sale) : null,
            'summary' => ['received' => $incoming, 'spent' => $outgoing, 'net' => round($incoming - $outgoing, 2),
                'pending' => $sum($rows->where('direction', 'out')->whereIn('status', ['unpaid', 'requested']))],
            'rows' => $rows->sortByDesc('date')->values()->all(),
        ];
    }

    private function row(string $type, $document, $payment, string $direction, string $number, ?string $party, array $items): array
    {
        // Purchase payments store a tax-exclusive amount; sale/expense payments
        // already include their tax. Never add sale/expense tax twice.
        $amount = $payment ? (float) $payment->amount : (float) $document->total_amount;
        if ($payment && $type === 'purchase') {
            $amount += (float) $payment->tax_amount;
        }

        return [
            'key' => $type.'-'.$document->id.'-'.($payment?->id ?? 'request'),
            'payment_id' => $payment?->id, 'document_id' => $document->id, 'type' => $type, 'direction' => $direction,
            'document_number' => $number, 'reference' => $payment?->reference_number,
            'date' => $payment?->payment_date?->toDateString() ?? ($document->expense_date ?? $document->order_date ?? $document->sale_date)?->toDateString(),
            'status' => $payment?->status ?? ($document->status === 'cancelled' ? 'cancelled' : ($type === 'purchase_request' ? 'requested' : $document->status)),
            'amount' => round($amount, 2), 'tax_amount' => (float) ($payment?->tax_amount ?? 0),
            'payment_type' => $payment?->payment_type, 'party' => $party, 'items' => $items,
            'method' => $payment?->method, 'bank' => $payment?->bankAccount?->bank_name,
            'recorded_by' => $payment?->user?->name, 'notes' => $document->notes,
        ];
    }
}
