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
        $status = $cancelled ? 'cancelled' : ($balance === 0 ? 'paid' : ($due && \Illuminate\Support\Carbon::parse($due)->startOfDay()->lt(today()) ? 'overdue' : 'open'));
        $sale->setAttribute('payment_status', $status);
        $sale->setAttribute('payment_due_date', $due ? \Illuminate\Support\Carbon::parse($due)->format('Y-m-d') : null);
        $sale->setAttribute('amount_paid', $paidCents / 100);
        $sale->setAttribute('balance_due', $cancelled ? 0 : $balance / 100);
        return $sale;
    }
}
