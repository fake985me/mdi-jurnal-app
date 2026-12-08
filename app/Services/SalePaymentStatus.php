<?php

namespace App\Services;

use App\Models\Sale;

class SalePaymentStatus
{
    public function append(Sale $sale): Sale
    {
        $invoice = $sale->invoice;
        $total = $invoice ? (float) $invoice->total : ((float) $sale->grand_total > 0
            ? (float) $sale->grand_total : max(0, (float) $sale->total_amount - (float) $sale->discount_amount));
        $totalCents = (int) round($total * 100);
        $paidCents = (int) $sale->payments->where('status', 'paid')->sum(fn ($payment) => (int) round((float) $payment->amount * 100));
        $balance = max(0, $totalCents - $paidCents);
        $due = $invoice?->due_date ?? $sale->due_date;
        $cancelled = $sale->status === 'cancelled' || $invoice?->status === 'cancelled';
        $scheduledDpCents = $cancelled ? 0 : (int) $sale->payments
            ->where('payment_type', 'dp')->where('status', 'unpaid')
            ->sum(fn ($payment) => (int) round((float) $payment->amount * 100));
        $status = $cancelled ? 'cancelled' : ($balance === 0 ? 'paid' : ($due && \Illuminate\Support\Carbon::parse($due)->startOfDay()->lt(today()) ? 'overdue' : 'open'));
        $sale->setAttribute('payment_status', $status);
        $sale->setAttribute('payment_due_date', $due ? \Illuminate\Support\Carbon::parse($due)->format('Y-m-d') : null);
        $sale->setAttribute('amount_paid', $paidCents / 100);
        $sale->setAttribute('balance_due', $cancelled ? 0 : $balance / 100);
        // An unpaid DP is a schedule, not received money. Expose its projected
        // balance separately so the actual outstanding balance stays accurate.
        $sale->setAttribute('scheduled_down_payment', $scheduledDpCents / 100);
        $sale->setAttribute('down_payment_percentage', $totalCents > 0 ? round($scheduledDpCents / $totalCents * 100, 2) : 0);
        $sale->setAttribute('balance_after_down_payment', $scheduledDpCents > 0 ? max(0, $balance - $scheduledDpCents) / 100 : null);
        return $sale;
    }
}
