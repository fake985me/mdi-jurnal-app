<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProjectRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'type' => 'required|in:installation,maintenance_service,invest,design_build',
            'project_name' => 'required|string|max:255', 'project_location' => 'required|string|max:255',
            'customer_id' => ['nullable', Rule::exists('customers', 'id')->where('is_active', true)],
            'client_name' => 'required_without:customer_id|nullable|string|max:255',
            'client_contact' => 'required_without:customer_id|nullable|string|max:50',
            'client_email' => 'nullable|email|max:255', 'client_address' => 'required_without:customer_id|nullable|string|max:1000',
            'client_company' => 'nullable|string|max:255',
            'sales_person_id' => ['required', Rule::exists('sales_people', 'id')->where('active', true)],
            'start_date' => 'required|date', 'expected_end_date' => 'nullable|date|after_or_equal:start_date',
            'description' => 'nullable|string|max:10000', 'po_number' => 'nullable|string|max:100',
            'tax_type' => ['nullable', 'string', 'max:50', Rule::exists('tax_rates', 'code')->where('is_active', true)],
            'service_name' => 'required_if:type,maintenance_service|nullable|string|max:255',
            'service_fee' => 'required_if:type,maintenance_service|nullable|numeric|min:0.01|max:9999999999.99|decimal:0,2',
            'items' => ['present', 'array', $this->input('type') === 'maintenance_service' ? 'min:0' : 'min:1', 'max:2000'],
            'items.*.product_id' => ['nullable', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'items.*.quantity' => 'required|integer|min:1|max:1000000',
            'items.*.unit_price' => 'required|numeric|min:0|max:9999999999.99|decimal:0,2',
            'items.*.new_product' => 'nullable|array:title,sku,category,brand',
            'items.*.new_product.title' => 'required_with:items.*.new_product|string|max:255',
            'items.*.new_product.sku' => ['nullable', 'string', 'max:100', 'distinct:ignore_case', Rule::unique('products', 'sku')],
            'items.*.new_product.category' => 'nullable|string|max:100', 'items.*.new_product.brand' => 'nullable|string|max:100',
            'items.*.manual_item' => 'nullable|array:name,unit',
            'items.*.manual_item.name' => 'required_with:items.*.manual_item|string|max:255',
            'items.*.manual_item.unit' => 'required_with:items.*.manual_item|string|max:50',
            'items.*.service_item' => 'nullable|array:name,unit',
            'items.*.service_item.name' => 'required_with:items.*.service_item|string|max:255',
            'items.*.service_item.unit' => 'required_with:items.*.service_item|string|max:50',
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            foreach ((array) $this->input('items', []) as $index => $item) {
                if (!is_array($item)) continue;
                $sources = (int) !empty($item['product_id']) + (int) !empty($item['new_product']) + (int) !empty($item['manual_item']) + (int) !empty($item['service_item']);
                if ($sources !== 1) {
                    $validator->errors()->add("items.$index.product_id", 'Pilih satu sumber: produk yang ada, produk baru, barang manual, atau jasa.');
                }
            }
        }];
    }
}
