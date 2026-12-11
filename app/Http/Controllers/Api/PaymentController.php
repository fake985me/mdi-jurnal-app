<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\Purchase;
use App\Models\Expense;
use App\Models\MsaContract;
use App\Models\ProjectContract;
use App\Models\Warehouse;
use App\Models\BankAccount;
use App\Models\TaxRate;
use App\Services\StockSyncService;
use App\Services\PaymentBalanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentController extends Controller
{
    public function __construct(private StockSyncService $stockService) {}
    protected function payableMap(): array
    {
        return [
            'sale' => Sale::class,
            'purchase' => Purchase::class,
            'expense' => Expense::class,
            'msa_contract' => MsaContract::class,
            'project_contract' => ProjectContract::class,
        ];
    }

    protected function reversePayableMap(): array
    {
        return array_flip($this->payableMap());
    }

    protected function resolvePayable(string $type, int $id)
    {
        $map = $this->payableMap();
        if (!isset($map[$type])) {
            throw new \InvalidArgumentException('Invalid payable_type');
        }

        return $map[$type]::findOrFail($id);
    }

    protected function getPayableLimit($payable)
    {
        if ($payable instanceof Purchase && $payable->installation_entry_id) {
            abort_if($payable->status === 'cancelled' || \App\Models\InstallationEntry::whereKey($payable->installation_entry_id)
                ->whereNotNull('voided_at')->exists(), 422, 'Pengajuan/pembelian proyek sudah dibatalkan.');
        }
        return app(PaymentBalanceService::class)->total($payable);
    }

    protected function validatePaymentLimit($payableType, $payableId, $amount, $excludePaymentId = null, $newStatus = 'paid')
    {
        $payable = $payableType::findOrFail($payableId);
        $limit = $this->getPayableLimit($payable);

        if ($limit === null || $limit <= 0) {
            return null;
        }

        if ($newStatus === 'cancelled') {
            return null;
        }

        $query = Payment::where('payable_type', $payableType)
            ->where('payable_id', $payableId)
            ->where(function ($query) {
                $query->where('status', 'paid')->orWhere(function ($query) {
                    $query->where('status', 'unpaid')->where('payment_type', '!=', 'full');
                });
            });

        if ($excludePaymentId) {
            $query->where('id', '!=', $excludePaymentId);
        }

        $paid = (float) $query->sum('amount');
        $remaining = $limit - $paid;

        if (($paid + $amount) > $limit + 0.0001) {
            return [
                'limit' => $limit,
                'paid' => $paid,
                'remaining' => max(0, $remaining),
            ];
        }

        return null;
    }

    private function duplicateDownPayment($type, $id, string $paymentType, string $status, ?int $exclude = null): ?Payment
    {
        if ($paymentType !== 'dp' || $status === 'cancelled') return null;
        return Payment::where('payable_type', $type)->where('payable_id', $id)->where('payment_type', 'dp')
            ->where('status', '!=', 'cancelled')->when($exclude, fn ($query) => $query->where('id', '!=', $exclude))->orderBy('id')->first();
    }

    /**
     * Fixed-total transactions settle only when the sum of paid payments covers
     * the total. Purchase stock changes only when crossing that settlement boundary.
     */
    protected function syncParentStatus(Payment $payment, ?string $oldStatus = null)
    {
        $payable = $payment->payable;
        if (!$payable) return;

        $newStatus = $payment->status;
        $limit = $this->getPayableLimit($payable);
        $paidTotal = (float) Payment::where('payable_type', $payment->payable_type)
            ->where('payable_id', $payment->payable_id)->where('status', 'paid')->sum('amount');
        $fullyPaid = $limit !== null && $limit > 0 && round($paidTotal, 2) >= round($limit, 2);

        // Purchase: sync status + handle stock
        if ($payable instanceof Purchase) {
            if ($payable->status !== 'paid' && $fullyPaid) {
                $payable->update(['status' => 'paid', 'received_date' => now()]);

                // Add stock when purchase is paid
                $warehouseId = $payable->warehouse_id ?? Warehouse::getDefault()?->id;
                $stockService = $this->stockService;
                foreach ($payable->items as $item) {
                    $itemIsForAsset = $item->is_for_asset ?? $payable->is_for_asset ?? false;
                    if ($itemIsForAsset) {
                        $product = \App\Models\Product::find($item->product_id);
                        for ($i = 0; $i < $item->quantity; $i++) {
                            \App\Models\Asset::create([
                                'asset_code' => \App\Models\Asset::generateAssetCode(),
                                'name' => $product->title ?? $product->name ?? $item->description ?? 'Asset',
                                'product_id' => $item->product_id,
                                'purchase_item_id' => $item->id,
                                'category' => $product->category ?? null,
                                'brand' => $product->brand ?? null,
                                'model' => $product->model ?? null,
                                'condition' => 'good',
                                'status' => 'active',
                                'purchase_date' => $payable->order_date,
                                'purchase_price' => $item->unit_price,
                                'current_value' => $item->unit_price,
                            ]);
                        }
                    } elseif ($item->product_id) {
                        $stockService->addStock(
                            $item->product_id,
                            $item->quantity,
                            'purchase',
                            $payable->id,
                            "Purchase #{$payable->po_number} paid",
                            $warehouseId
                        );
                    }
                }
            } elseif ($payable->status === 'paid' && !$fullyPaid) {
                $payable->update(['status' => 'unpaid', 'received_date' => null]);

                // Deduct stock when purchase payment cancelled
                $warehouseId = $payable->warehouse_id ?? Warehouse::getDefault()?->id;
                $stockService = $this->stockService;
                foreach ($payable->items as $item) {
                    $itemIsForAsset = $item->is_for_asset ?? $payable->is_for_asset ?? false;
                    if (!$itemIsForAsset && $item->product_id) {
                        $stockService->deductStock(
                            $item->product_id,
                            $item->quantity,
                            'purchase_cancelled',
                            $payable->id,
                            "Purchase #{$payable->po_number} payment cancelled",
                            $warehouseId
                        );
                    }
                }
            } elseif (!$fullyPaid) {
                $payable->update(['status' => 'unpaid']);
            }
        }

        // Sale: sync status + invoice sync
        if ($payable instanceof Sale) {
            if ($fullyPaid) {
                $payable->update(['status' => 'completed']);
                // Sync invoice status
                if ($payable->invoice) {
                    $payable->invoice->update(['status' => 'paid']);
                }
            } else {
                $payable->update(['status' => 'pending']);
                // Revert invoice status
                if ($payable->invoice) {
                    $payable->invoice->update(['status' => 'sent']);
                }
            }
        }

        // ProjectContract: sync status
        if ($payable instanceof ProjectContract) {
            if ($fullyPaid) {
                $payable->update(['status' => 'completed']);
            } else {
                $payable->update(['status' => 'active']);
            }
        }

        // MsaContract: sync status
        if ($payable instanceof MsaContract) {
            if ($newStatus === 'paid') {
                $payable->update(['status' => 'active']);
            } elseif ($newStatus === 'cancelled') {
                $payable->update(['status' => 'draft']);
            }
        }
    }

    /**
     * Get a human-readable label for a payable type.
     */
    protected function getPayableLabel($payable): string
    {
        if ($payable instanceof Purchase) return $payable->po_number;
        if ($payable instanceof Expense) return $payable->expense_number;
        if ($payable instanceof Sale) return $payable->invoice_number;
        if ($payable instanceof ProjectContract) return $payable->contract_number;
        if ($payable instanceof MsaContract) return $payable->msa_code;
        return '—';
    }

    public function index(Request $request)
    {
        $query = Payment::with([
            'payable' => fn ($relation) => $relation->morphWith([
                Purchase::class => ['items.product'],
                Sale::class => ['items.product', 'items.projectMaterial:id,is_service'],
            ]),
            'user',
            'bankAccount',
        ])->orderBy('created_at', 'desc');

        // Accounting shows the DP together with its balance. Keep both records
        // in Transactions, and collapse before pagination so pages stay accurate.
        if ($request->boolean('invoice_view')) {
            $query->where(function ($query) use ($request) {
                $query->where('payable_type', '!=', Sale::class)
                    ->orWhere('payment_type', '!=', 'full')
                    ->orWhere('status', '!=', 'unpaid')
                    ->orWhereNotExists(function ($dp) use ($request) {
                        $dp->selectRaw('1')->from('payments as down_payment')
                            ->whereColumn('down_payment.payable_type', 'payments.payable_type')
                            ->whereColumn('down_payment.payable_id', 'payments.payable_id')
                            ->where('down_payment.payment_type', 'dp')
                            ->where('down_payment.status', '!=', 'cancelled');
                        // When filtering unpaid invoices, keep the balance if the
                        // DP itself is paid and therefore absent from this filter.
                        if ($request->status === 'unpaid') {
                            $dp->where('down_payment.status', 'unpaid');
                        }
                    });
            });
        }

        if ($request->filled('payable_type')) {
            $map = $this->payableMap();
            $type = $request->payable_type;
            if (isset($map[$type])) {
                $query->where('payable_type', $map[$type]);
            }
        }

        if ($request->filled('payable_id')) {
            $query->where('payable_id', $request->payable_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('payment_type')) {
            $query->where('payment_type', $request->payment_type);
        }

        if ($request->filled('start_date')) {
            $query->whereDate('payment_date', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('payment_date', '<=', $request->end_date);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('reference_number', 'like', "%{$search}%")
                  ->orWhere('method', 'like', "%{$search}%")
                  ->orWhere('notes', 'like', "%{$search}%");
            });
        }

        $payments = $query->paginate($request->per_page ?? 15);

        // Append reverse type label on each payment
        $reverseMap = $this->reversePayableMap();
        /** @var \Illuminate\Pagination\LengthAwarePaginator $payments */
        $payments->through(function ($payment) use ($reverseMap) {
            if ($payment->payable instanceof Sale) {
                foreach ($payment->payable->items as $item) {
                    $item->setAttribute('item_type', $item->projectMaterial?->is_service || $payment->payable->sale_kind === 'service' ? 'service' : 'goods');
                }
            }
            $this->appendPaymentTotals($payment);
            $payment->setAttribute('payable_type_label', $reverseMap[$payment->payable_type] ?? $payment->payable_type);
            $payment->setAttribute('payable_reference', $payment->payable ? $this->getPayableLabel($payment->payable) : '—');
            $payment->setAttribute('payable_party', $this->getPayableParty($payment->payable));
            return $payment;
        });

        return response()->json($payments);
    }

    protected function appendPaymentTotals(Payment $payment): void
    {
        $balance = app(PaymentBalanceService::class)->context($payment);
        $payment->setAttribute('payment_balance', $balance);
        $invoiceTotal = $balance['total']
            ?? ($payment->payable instanceof Expense ? (float) $payment->payable->total_amount : null);
        // Sale grand totals and expense totals already include tax. Purchase
        // and contract totals are the base for separately recorded payment tax.
        if ($invoiceTotal !== null && ($payment->payable instanceof Purchase || $payment->payable instanceof ProjectContract)) {
            $invoiceTotal = round($invoiceTotal + round($invoiceTotal * (float) $payment->tax_rate / 100, 2), 2);
        }
        $payment->setAttribute('invoice_total', $invoiceTotal);
    }

    protected function getPayableParty($payable): string
    {
        if (!$payable) return '—';
        if ($payable instanceof Purchase) return $payable->supplier_name ?? '—';
        if ($payable instanceof Expense) return $payable->vendor_name ?? '—';
        if ($payable instanceof Sale) return $payable->customer_name ?? '—';
        if ($payable instanceof ProjectContract) return $payable->project?->project_name ?? '—';
        if ($payable instanceof MsaContract) return $payable->project?->project_name ?? '—';
        return '—';
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'payable_type' => 'required|in:sale,purchase,msa_contract,project_contract',
            'payable_id' => 'required|integer',
            'payment_type' => 'required|in:dp,full,termin,sharing_profit',
            'amount' => 'required|numeric|min:0.01',
            'tax_type' => 'nullable|string|max:50',
            'payment_date' => 'nullable|date',
            'method' => 'nullable|string|max:100',
            'status' => 'nullable|in:unpaid,paid,cancelled',
            'reference_number' => 'nullable|string|max:100',
            'bank_account_id' => 'nullable|exists:bank_accounts,id',
            'notes' => 'nullable|string',
        ]);

        try {
            DB::beginTransaction();
            $payable = $this->resolvePayable($validated['payable_type'], $validated['payable_id']);
            $payable = $payable->newQuery()->whereKey($payable->id)->lockForUpdate()->firstOrFail();
            if ($payable instanceof Purchase && in_array($payable->transaction_type, ['request', 'quotation'], true)) {
                DB::rollBack();
                return response()->json(['message' => 'Permintaan dan penawaran pembelian tidak dapat dibayar.'], 422);
            }
            $payableType = get_class($payable);
            $newStatus = $validated['status'] ?? 'unpaid';
            if ($duplicate = $this->duplicateDownPayment($payableType, $payable->id, $validated['payment_type'], $newStatus)) {
                DB::rollBack();
                return response()->json(['message' => 'A down payment already exists for this invoice. Use that payment, or choose an installment or settlement.', 'existing_payment_id' => $duplicate->id], 422);
            }

            $limitError = $this->validatePaymentLimit(
                $payableType,
                $payable->id,
                (float) $validated['amount'],
                null,
                $newStatus
            );

            if ($limitError) {
                DB::rollBack();
                return response()->json([
                    'message' => 'Payment exceeds remaining balance.',
                    'limit' => $limitError['limit'],
                    'paid' => $limitError['paid'],
                    'remaining' => $limitError['remaining'],
                ], 422);
            }

            // Calculate tax if tax_type is provided
            $taxType = $validated['tax_type'] ?? null;
            $taxRate = 0;
            $taxAmount = 0;
            if ($taxType) {
                $taxRateModel = TaxRate::getByCode($taxType);
                if ($taxRateModel) {
                    $taxRate = $taxRateModel->rate;
                    $taxAmount = $taxRateModel->calculateTax((float) $validated['amount']);
                }
            }

            $payment = Payment::create([
                'payable_type' => $payableType,
                'payable_id' => $payable->id,
                'payment_type' => $validated['payment_type'],
                'amount' => $validated['amount'],
                'tax_type' => $taxType,
                'tax_rate' => $taxRate,
                'tax_amount' => $taxAmount,
                'payment_date' => $validated['payment_date'] ?? now()->toDateString(),
                'method' => $validated['method'] ?? null,
                'status' => $newStatus,
                'reference_number' => $validated['reference_number'] ?? null,
                'bank_account_id' => $validated['bank_account_id'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'user_id' => auth()->id(),
            ]);

            // Sync parent status
            app(PaymentBalanceService::class)->reconcile($payment, $newStatus !== 'cancelled');
            $this->syncParentStatus($payment, null);
            DB::commit();

            return response()->json($payment->load(['payable', 'user', 'bankAccount']), 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function show(Payment $payment)
    {
        $payment->load(['payable', 'user', 'bankAccount']);
        $projectId = $payment->payable instanceof Expense
            ? $payment->payable->installationEntry?->project_investment_id
            : $payment->payable?->project_investment_id;
        $payment->setAttribute('project_investment_id', $projectId);
        if ($payment->payable instanceof Purchase || $payment->payable instanceof Sale) {
            $payment->payable->load('items.product');
        }
        $payment->setAttribute('payable_type_label', $this->reversePayableMap()[$payment->payable_type] ?? $payment->payable_type);
        $payment->setAttribute('payable_reference', $payment->payable ? $this->getPayableLabel($payment->payable) : null);
        $payment->setAttribute('payable_party', $this->getPayableParty($payment->payable));
        $this->appendPaymentTotals($payment);

        return response()->json($payment);
    }

    public function update(Request $request, Payment $payment)
    {
        abort_if($payment->payable_type === Expense::class, 422, 'Manage expense payments through Expenses.');
        $validated = $request->validate([
            'payment_type' => 'nullable|in:dp,full,termin,sharing_profit',
            'amount' => 'nullable|numeric|min:0.01',
            'tax_type' => 'nullable|string|max:50',
            'payment_date' => 'nullable|date',
            'method' => 'nullable|string|max:100',
            'status' => 'nullable|in:unpaid,paid,cancelled',
            'reference_number' => 'nullable|string|max:100',
            'bank_account_id' => 'nullable|exists:bank_accounts,id',
            'notes' => 'nullable|string',
        ]);

        DB::beginTransaction();
        try {
            $payment->payable()->lockForUpdate()->firstOrFail();
            $payment->refresh();
            $oldStatus = $payment->status;
            if ($oldStatus === 'paid' && $payment->payment_type !== 'full' && ($validated['payment_type'] ?? null) === 'full') {
                DB::rollBack();
                return response()->json(['message' => 'Use the settlement action to pay the remaining balance without replacing the paid down payment.'], 422);
            }
            $newAmount = (float) ($validated['amount'] ?? $payment->amount);
            $newStatus = $validated['status'] ?? $payment->status;
            if ($duplicate = $this->duplicateDownPayment($payment->payable_type, $payment->payable_id, $validated['payment_type'] ?? $payment->payment_type, $newStatus, $payment->id)) {
                DB::rollBack();
                return response()->json(['message' => 'A down payment already exists for this invoice. Use that payment, or choose an installment or settlement.', 'existing_payment_id' => $duplicate->id], 422);
            }

            $limitError = $this->validatePaymentLimit(
                $payment->payable_type,
                $payment->payable_id,
                $newAmount,
                $payment->id,
                $newStatus
            );

            if ($limitError) {
                DB::rollBack();
                return response()->json([
                    'message' => 'Payment exceeds remaining balance.',
                    'limit' => $limitError['limit'],
                    'paid' => $limitError['paid'],
                    'remaining' => $limitError['remaining'],
                ], 422);
            }

            // Recalculate tax if tax_type changed or amount changed
            if (array_key_exists('tax_type', $validated) || array_key_exists('amount', $validated)) {
                $taxType = array_key_exists('tax_type', $validated) ? $validated['tax_type'] : $payment->tax_type;
                $amount = (float) ($validated['amount'] ?? $payment->amount);
                if ($taxType) {
                    $taxRateModel = TaxRate::getByCode($taxType);
                    if ($taxRateModel) {
                        $validated['tax_rate'] = $taxRateModel->rate;
                        $validated['tax_amount'] = $taxRateModel->calculateTax($amount);
                    }
                } else {
                    $validated['tax_type'] = null;
                    $validated['tax_rate'] = 0;
                    $validated['tax_amount'] = 0;
                }
            }

            $payment->update($validated);

            app(PaymentBalanceService::class)->reconcile($payment, $newStatus !== 'cancelled');
            $payment->refresh();
            $this->syncParentStatus($payment, $oldStatus);

            DB::commit();
            return response()->json($payment->load(['payable', 'user', 'bankAccount']));
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function settle(Request $request, Payment $payment)
    {
        $values = $request->validate([
            'amount' => 'required|numeric|min:0.01', 'payment_date' => 'required|date',
            'method' => 'nullable|string|max:100', 'reference_number' => 'nullable|string|max:100',
            'bank_account_id' => 'nullable|exists:bank_accounts,id', 'tax_type' => 'nullable|string|max:50',
            'notes' => 'nullable|string',
        ]);
        return DB::transaction(function () use ($request, $payment, $values) {
            $payment->payable()->lockForUpdate()->firstOrFail();
            $payment->refresh();
            abort_unless($payment->status === 'paid' && in_array($payment->payment_type, ['dp', 'termin'], true), 422, 'Select a paid down payment or installment.');
            $service = app(PaymentBalanceService::class);
            $amount = $service->context($payment)['settlement_amount'];
            abort_unless($amount !== null && $amount > 0, 422, 'No remaining balance is available for settlement.');
            abort_if((int) round($values['amount'] * 100) !== (int) round($amount * 100), 422, 'The remaining balance has changed. Reopen the payment and try again.');
            // A final settlement replaces future unpaid installments, never paid history.
            Payment::where('payable_type', $payment->payable_type)->where('payable_id', $payment->payable_id)
                ->where('status', 'unpaid')->where('payment_type', '!=', 'full')->update(['status' => 'cancelled']);
            $service->reconcile($payment);
            $balance = Payment::where('payable_type', $payment->payable_type)->where('payable_id', $payment->payable_id)
                ->where('status', 'unpaid')->where('payment_type', 'full')->lockForUpdate()->firstOrFail();
            $request->replace($values + ['payment_type' => 'full', 'status' => 'paid']);
            $response = $this->update($request, $balance);
            if ($response->getStatusCode() >= 400) {
                throw \Illuminate\Validation\ValidationException::withMessages(['amount' => [$response->getData(true)['message'] ?? 'Settlement failed.']]);
            }
            return $response;
        });
    }

    public function destroy(Payment $payment)
    {
        abort_if($payment->payable_type === Expense::class, 422, 'Manage expense payments through Expenses.');
        DB::beginTransaction();
        try {
            $payment->payable()->lockForUpdate()->firstOrFail();
            $payment->refresh();
            $oldStatus = $payment->status;
            $payment->delete();
            app(PaymentBalanceService::class)->reconcile($payment, $oldStatus === 'paid');
            $this->syncParentStatus($payment, $oldStatus);
            DB::commit();
            return response()->json(['message' => 'Payment deleted successfully']);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * Get summary statistics for payments.
     */
    public function summary(Request $request)
    {
        $query = Payment::query();

        if ($request->filled('start_date')) {
            $query->whereDate('payment_date', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->whereDate('payment_date', '<=', $request->end_date);
        }

        $totalUnpaid = (clone $query)->where('status', 'unpaid')->sum('amount');
        $totalPaid = (clone $query)->where('status', 'paid')->sum('amount');
        $totalCancelled = (clone $query)->where('status', 'cancelled')->sum('amount');
        $countUnpaid = (clone $query)->where('status', 'unpaid')->count();
        $countPaid = (clone $query)->where('status', 'paid')->count();
        $countAll = (clone $query)->count();

        // Tax totals
        $totalTaxAmount = (clone $query)->where('status', '!=', 'cancelled')->sum('tax_amount');
        $totalPaidTax = (clone $query)->where('status', 'paid')->sum('tax_amount');

        // This month
        $monthStart = now()->startOfMonth();
        $monthEnd = now()->endOfMonth();
        $thisMonthPaid = Payment::where('status', 'paid')
            ->whereBetween('payment_date', [$monthStart, $monthEnd])
            ->sum('amount');
        $thisMonthTax = Payment::where('status', 'paid')
            ->whereBetween('payment_date', [$monthStart, $monthEnd])
            ->sum('tax_amount');

        return response()->json([
            'total_unpaid' => (float) $totalUnpaid,
            'total_paid' => (float) $totalPaid,
            'total_cancelled' => (float) $totalCancelled,
            'count_unpaid' => $countUnpaid,
            'count_paid' => $countPaid,
            'count_all' => $countAll,
            'this_month_paid' => (float) $thisMonthPaid,
            'total_tax_amount' => (float) $totalTaxAmount,
            'total_paid_tax' => (float) $totalPaidTax,
            'this_month_tax' => (float) $thisMonthTax,
        ]);
    }
}
