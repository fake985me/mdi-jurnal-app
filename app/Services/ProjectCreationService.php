<?php

namespace App\Services;

use App\Models\{Customer, Delivery, Payment, Product, ProjectInvestment, ProjectInvestmentItem, Sale, SaleItem, TaxRate, Warehouse};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProjectCreationService
{
    public function create(array $data, int $userId): ProjectInvestment
    {
        abort_unless(Schema::hasColumn('project_investments', 'customer_id') && Schema::hasColumn('sales', 'project_investment_id'),
            503, 'Pembuatan project belum tersedia pada lingkungan ini.');
        return DB::transaction(function () use ($data, $userId) {
            if (empty($data['customer_id'])) Customer::query()->orderByDesc('id')->lockForUpdate()->first();
            $customer = !empty($data['customer_id']) ? Customer::findOrFail($data['customer_id']) : Customer::create([
                'customer_code' => Customer::generateCode(),
                'name' => $data['client_name'], 'company' => $data['client_company'] ?? null,
                'phone' => $data['client_contact'], 'email' => $data['client_email'] ?? null,
                'address' => $data['client_address'], 'type' => empty($data['client_company']) ? 'individual' : 'company', 'is_active' => true,
            ]);
            if (!$customer->phone || !$customer->address) {
                throw ValidationException::withMessages(['customer_id' => 'Lengkapi nomor kontak dan alamat customer sebelum membuat project.']);
            }
            $type = $data['type'] === 'design_build' ? 'installation' : $data['type'];
            $project = ProjectInvestment::create([
                'project_code' => 'PRJ-'.now()->format('Ymd').'-'.Str::upper(Str::random(8)), 'type' => $type,
                'customer_id' => $customer->id, 'sales_person_id' => $data['sales_person_id'],
                'client_name' => $customer->name, 'client_contact' => $customer->phone, 'client_email' => $customer->email,
                'client_address' => $customer->address, 'project_name' => $data['project_name'],
                'project_location' => $data['project_location'], 'start_date' => $data['start_date'],
                'expected_end_date' => $data['expected_end_date'] ?? null, 'description' => $data['description'] ?? null,
                'po_number' => $data['po_number'] ?? null, 'status' => 'pending', 'user_id' => $userId,
                'delivery_progress' => 0, 'installation_progress' => 0,
                'service_name' => $type === 'maintenance_service' ? $data['service_name'] : null,
                'service_fee' => $type === 'maintenance_service' ? $data['service_fee'] : 0,
            ]);
            if ($type === 'invest') {
                $warehouse = Warehouse::create(['code' => 'WH-PRJ-'.Str::upper(Str::random(10)), 'name' => Str::limit('Warehouse - '.$project->project_name, 255, ''),
                    'address' => $project->project_location, 'description' => $project->project_code, 'is_active' => true, 'is_default' => false]);
                $project->update(['warehouse_id' => $warehouse->id]);
            }
            $total = 0;
            foreach ($data['items'] as $index => $row) {
                $lineTotal = round($row['quantity'] * $row['unit_price'], 2);
                $total = round($total + $lineTotal, 2);
                if ($total > 9999999999999.99) throw ValidationException::withMessages(['items' => 'Total nilai barang terlalu besar.']);
                if (!empty($row['manual_item']) || !empty($row['service_item'])) {
                    $isServiceItem = !empty($row['service_item']);
                    $entry = $isServiceItem ? $row['service_item'] : $row['manual_item'];
                    $project->materials()->create([
                        'name' => $entry['name'], 'unit' => $entry['unit'], 'is_service' => $isServiceItem,
                        'quantity_planned' => $row['quantity'], 'quantity_ordered' => 0, 'quantity_received' => 0, 'quantity_installed' => 0,
                        'unit_price' => $row['unit_price'], 'total_price' => $lineTotal, 'status' => 'pending',
                    ]);
                    continue;
                }
                $product = !empty($row['product_id']) ? Product::findOrFail($row['product_id']) : Product::create([
                    'title' => $row['new_product']['title'], 'sku' => $row['new_product']['sku'] ?? 'PRD-'.Str::upper(Str::random(12)),
                    'slug' => Str::slug($row['new_product']['title']).'-'.Str::lower(Str::random(8)),
                    'category' => $row['new_product']['category'] ?? null, 'brand' => $row['new_product']['brand'] ?? null,
                    'price' => $row['unit_price'], 'stock' => 0, 'minimum_stock' => 0, 'is_asset' => false,
                ]);
                ProjectInvestmentItem::create(['project_investment_id' => $project->id, 'product_id' => $product->id,
                    'quantity' => $row['quantity'], 'unit_price' => $row['unit_price'], 'total_price' => $lineTotal, 'stock_deducted' => false]);
            }
            $project->update(['total_value' => $type === 'maintenance_service' ? $data['service_fee'] : $total]);
            if ($type !== 'invest') $this->createSale($project, $userId, $data['tax_type'] ?? null);
            return $project->load(['customer', 'salesPerson', 'items.product', 'materials', 'warehouse', 'sale.items']);
        }, 3);
    }

    private function createSale(ProjectInvestment $project, int $userId, ?string $taxType = null): void
    {
        $isService = $project->type === 'maintenance_service';
        $subtotal = round((float) $project->total_value, 2);
        $taxRate = $taxType ? TaxRate::getByCode($taxType) : null;
        $resolvedTaxType = $taxRate ? $taxRate->code : null;
        $rate = $taxRate ? (float) $taxRate->rate : 0.0;
        $taxAmount = round($subtotal * $rate / 100, 2);
        $grandTotal = round($subtotal + $taxAmount, 2);

        $sale = Sale::create(['project_investment_id' => $project->id, 'sale_kind' => $isService ? 'service' : 'goods',
            'invoice_number' => 'INV-'.$project->project_code, 'po_number' => $project->po_number,
            'customer_id' => $project->customer_id, 'customer_name' => $project->client_name,
            'customer_email' => $project->client_email, 'customer_phone' => $project->client_contact,
            'customer_address' => $project->client_address, 'sales_person_id' => $project->sales_person_id,
            'warehouse_id' => $isService ? null : Warehouse::getDefault()?->id, 'sale_date' => $project->start_date,
            'status' => 'pending', 'user_id' => $userId, 'total_amount' => $subtotal,
            'subtotal' => $subtotal, 'tax_type' => $resolvedTaxType, 'tax_rate' => $rate, 'tax_amount' => $taxAmount,
            'discount_amount' => 0, 'grand_total' => $grandTotal, 'notes' => 'Project '.$project->project_code,
        ]);
        if ($isService) {
            SaleItem::create(['sale_id' => $sale->id, 'product_id' => null, 'description' => $project->service_name,
                'quantity' => 1, 'unit' => 'jasa', 'unit_price' => $project->service_fee, 'subtotal' => $project->service_fee]);
        } else {
            foreach ($project->items as $item) SaleItem::create(['sale_id' => $sale->id, 'product_id' => $item->product_id,
                'quantity' => $item->quantity, 'unit_price' => $item->unit_price, 'subtotal' => $item->total_price,
                'description' => $item->product->title, 'unit' => 'pcs']);
            foreach ($project->materials as $material) SaleItem::create([
                'sale_id' => $sale->id, 'project_material_id' => $material->id, 'product_id' => null, 'description' => $material->name,
                'quantity' => $material->quantity_planned, 'unit' => $material->unit,
                'unit_price' => $material->unit_price, 'subtotal' => $material->total_price,
            ]);
            if ($project->items->isNotEmpty()) Delivery::create(['sale_id' => $sale->id, 'status' => 'preparing', 'user_id' => $userId,
                'tracking_number' => 'TRK-'.$project->project_code, 'destination' => $project->project_location,
                'from_warehouse_id' => $sale->warehouse_id, 'notes' => $project->project_code]);
        }
        Payment::create(['payable_type' => Sale::class, 'payable_id' => $sale->id, 'payment_type' => 'full',
            'amount' => $grandTotal, 'tax_type' => $resolvedTaxType, 'tax_rate' => $rate, 'tax_amount' => $taxAmount,
            'payment_date' => $project->start_date, 'status' => 'unpaid',
            'reference_number' => $sale->invoice_number, 'user_id' => $userId]);
    }
}
