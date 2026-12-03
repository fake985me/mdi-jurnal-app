<?php

namespace App\Services;

use App\Models\{Payment, Sale, Purchase, ProjectContract};

class PaymentBalanceService
{
    public function total($payable): ?float
    {
        if ($payable instanceof Sale) return (float) ($payable->grand_total > 0 ? $payable->grand_total : $payable->total_amount);
        if ($payable instanceof Purchase) return (float) $payable->total_amount;
        if ($payable instanceof ProjectContract) return (float) $payable->contract_value;
        return null;
    }

    /** Caller holds the parent row lock inside the payment transaction. */
    public function reconcile(Payment $source, bool $create = true): void
    {
        $parent = $source->payable;
        $total = $this->total($parent);
        if ($total === null || $total <= 0) return;

        $rows = Payment::where('payable_type', $source->payable_type)->where('payable_id', $source->payable_id)
            ->where('status', '!=', 'cancelled')->lockForUpdate()->orderBy('id')->get();
        // Full unpaid rows represent the balance; explicit DP/termin rows keep their amounts.
        $balances = $rows->where('status', 'unpaid')->where('payment_type', 'full');
        $reserved = $rows->reject(fn ($row) => $row->status === 'unpaid' && $row->payment_type === 'full')
            ->sum(fn ($row) => (int) round((float) $row->amount * 100));
        $remaining = max(0, (int) round($total * 100) - $reserved);
        $balance = $balances->first();
        foreach ($balances->skip(1) as $duplicate) $duplicate->update(['status' => 'cancelled']);
        if (!$balance && (!$create || $remaining === 0)) return;
        $values = [
            'amount' => $remaining / 100,
            'status' => $remaining > 0 ? 'unpaid' : 'cancelled',
            'tax_type' => $source->tax_type, 'tax_rate' => $source->tax_rate,
            'tax_amount' => round($remaining / 100 * (float) $source->tax_rate / 100, 2),
        ];
        if ($balance) {
            $balance->update($values);
        } else {
            Payment::create($values + [
                'payable_type' => $source->payable_type, 'payable_id' => $source->payable_id,
                'payment_type' => 'full', 'payment_date' => now()->toDateString(),
                'reference_number' => $source->reference_number, 'user_id' => $source->user_id,
                'notes' => 'Remaining balance after down payment / installment',
            ]);
        }
    }

    public function context(Payment $payment): array
    {
        $total = $this->total($payment->payable);
        $paid = (float) Payment::where('payable_type', $payment->payable_type)->where('payable_id', $payment->payable_id)
            ->where('status', 'paid')->sum('amount');
        $reserved = (float) Payment::where('payable_type', $payment->payable_type)->where('payable_id', $payment->payable_id)
            ->where('id', '!=', $payment->id)->where(function ($query) {
                $query->where('status', 'paid')->orWhere(fn ($query) => $query->where('status', 'unpaid')->where('payment_type', '!=', 'full'));
            })->sum('amount');
        $otherDp = Payment::where('payable_type', $payment->payable_type)->where('payable_id', $payment->payable_id)
            ->where('id', '!=', $payment->id)->where('payment_type', 'dp')->where('status', '!=', 'cancelled')->orderBy('id')->first();
        return ['total' => $total, 'paid' => $paid, 'remaining' => $total === null ? null : max(0, round($total - $paid, 2)),
            'existing_down_payment' => $otherDp?->only(['id', 'status', 'amount']),
            'settlement_amount' => $total === null ? null : max(0, round($total - $paid, 2)),
            'available' => $total === null ? null : max(0, round($total - $reserved, 2))];
    }
}
