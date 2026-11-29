<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Customer, Invoice, Payment, Sale, SaleItem};
use App\Services\SalePaymentStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class NonProductInvoiceController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_id' => ['nullable', Rule::exists('customers', 'id')->where('is_active', true)],
            'customer_name' => 'required_without:customer_id|nullable|string|max:255',
            'customer_email' => 'nullable|email|max:255', 'customer_phone' => 'nullable|string|max:50',
            'customer_address' => 'nullable|string|max:1000',
            'sales_person_id' => ['required', Rule::exists('sales_people', 'id')->where('active', true)],
            'invoice_date' => 'required|date', 'due_date' => 'required|date|after_or_equal:invoice_date',
            'notes' => 'nullable|string|max:5000', 'items' => 'required|array|min:1|max:100',
            'items.*' => 'array:description,amount', 'items.*.description' => 'required|string|max:500',
            'items.*.amount' => 'required|numeric|min:0.01|max:9999999999.99|decimal:0,2',
        ]);
        abort_unless(Schema::hasColumn('sales', 'sale_kind'), 503, 'Pembuatan invoice belum tersedia pada lingkungan ini.');
        $sale = DB::transaction(function () use ($data, $request) {
            // Reuse the existing invoice and payment records, without products or shipping.
            Invoice::query()->orderByDesc('id')->lockForUpdate()->first();
            $number = Invoice::generateInvoiceNumber();
            while (Sale::where('invoice_number', $number)->exists()) {
                $parts = explode('-', $number);
                $parts[count($parts) - 1] = str_pad((string) ((int) end($parts) + 1), 4, '0', STR_PAD_LEFT);
                $number = implode('-', $parts);
            }
            $totalCents = array_sum(array_map(fn ($item) => (int) round((float) $item['amount'] * 100), $data['items']));
            if ($totalCents > 999999999999999) throw ValidationException::withMessages(['items' => 'Total invoice terlalu besar.']);
            $total = $totalCents / 100;
            $customer = !empty($data['customer_id']) ? Customer::findOrFail($data['customer_id']) : null;
            $sale = Sale::create([
                'sale_kind' => 'service', 'invoice_number' => $number, 'customer_id' => $customer?->id,
                'customer_name' => $customer?->name ?? $data['customer_name'], 'customer_email' => $customer?->email ?? $data['customer_email'] ?? null,
                'customer_phone' => $customer?->phone ?? $data['customer_phone'] ?? null,
                'customer_address' => $customer?->address ?? $data['customer_address'] ?? null,
                'sales_person_id' => $data['sales_person_id'], 'sale_date' => $data['invoice_date'], 'due_date' => $data['due_date'],
                'status' => 'pending', 'user_id' => $request->user()->id, 'notes' => $data['notes'] ?? null,
                'total_amount' => $total, 'subtotal' => $total, 'grand_total' => $total,
                'tax_type' => null, 'tax_rate' => 0, 'tax_amount' => 0, 'discount_amount' => 0,
            ]);
            foreach ($data['items'] as $item) SaleItem::create(['sale_id' => $sale->id, 'product_id' => null,
                'description' => $item['description'], 'quantity' => 1, 'unit' => 'tagihan',
                'unit_price' => $item['amount'], 'subtotal' => $item['amount']]);
            Invoice::create(['sale_id' => $sale->id, 'invoice_number' => $number, 'invoice_date' => $data['invoice_date'],
                'due_date' => $data['due_date'], 'subtotal' => $total, 'total' => $total, 'status' => 'sent',
                'tax_type' => null, 'tax_rate' => 0, 'tax_amount' => 0, 'discount_amount' => 0, 'notes' => $data['notes'] ?? null]);
            Payment::create(['payable_type' => Sale::class, 'payable_id' => $sale->id, 'payment_type' => 'full',
                'amount' => $total, 'status' => 'unpaid', 'payment_date' => null, 'reference_number' => $number,
                'notes' => $data['notes'] ?? null, 'user_id' => $request->user()->id]);
            return $sale->load(['invoice', 'payments', 'items', 'salesPerson']);
        }, 3);
        return response()->json(app(SalePaymentStatus::class)->append($sale), 201);
    }
}
