<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{InstallationEntry, Product, StockTransfer};
use App\Services\ProjectShipmentWorkbookService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Facades\Excel;

class ProjectShipmentWorkbookController extends Controller
{
    public function installationTemplate(Request $request, int $id) { return $this->template($request, $id, true); }
    public function transferTemplate(Request $request, int $stockTransfer) { return $this->template($request, $stockTransfer, false); }
    public function installationImport(Request $request, int $id) { return $this->import($request, $id, true); }
    public function transferImport(Request $request, int $stockTransfer) { return $this->import($request, $stockTransfer, false); }

    private function source(int $id, bool $installation, ?int $selectedProduct): array
    {
        $data = $installation ? app(InstallationShipmentSerialController::class)->show($id)->getData(true)
            : StockTransfer::with('product')->findOrFail($id)->toArray();
        $productId = $data['product']['id'] ?? null;
        if ($selectedProduct) {
            abort_if($productId && $productId !== $selectedProduct && (!($data['product_selectable'] ?? false) || !empty($data['serial_numbers'])), 422, 'Produk harus sesuai pengiriman.');
            $productId = $selectedProduct;
        }
        $product = $productId ? Product::find($productId) : null;
        abort_unless($product && !$product->is_asset && $data['quantity'] > 0 && floor((float) $data['quantity']) === (float) $data['quantity'],
            422, 'Pilih produk terdaftar dengan jumlah unit bilangan bulat.');
        return [$data, $product];
    }

    private function template(Request $request, int $id, bool $installation)
    {
        $input = $request->validate(['product_id' => 'nullable|integer|exists:products,id', 'box_sizes' => 'sometimes|array', 'box_sizes.*' => 'integer|min:1|max:100000']);
        [$data, $product] = $this->source($id, $installation, isset($input['product_id']) ? (int) $input['product_id'] : null);
        $export = app(ProjectShipmentWorkbookService::class)->template($product, (int) $data['quantity'], $data['serial_numbers'] ?? [],
            $data['product_numbers'] ?? [], $data['serial_packing'] ?? [], $input['box_sizes'] ?? []);
        return Excel::download($export, 'serial_template_'.($installation ? 'installation-' : 'transfer-').$id.'.xlsx');
    }

    private function import(Request $request, int $id, bool $installation)
    {
        $input = $request->validate(['file' => 'required|mimes:xlsx,xls,csv|max:61440', 'product_id' => 'nullable|integer|exists:products,id']);
        try {
            return DB::transaction(function () use ($request, $id, $installation, $input) {
                $model = $installation ? InstallationEntry::findOrFail($id) : StockTransfer::findOrFail($id);
                if ($installation) $model->project()->lockForUpdate()->firstOrFail();
                elseif ($model->projectItem) $model->projectItem->project()->lockForUpdate()->firstOrFail();
                $model = $model->newQuery()->lockForUpdate()->findOrFail($id);
                [$data, $product] = $this->source($id, $installation, isset($input['product_id']) ? (int) $input['product_id'] : null);
                $sheets = Excel::toArray(new class implements WithHeadingRow {}, $request->file('file'));
                $parsed = app(ProjectShipmentWorkbookService::class)->parse($sheets[0] ?? [], $product, (int) $data['quantity'],
                    $data['serial_numbers'] ?? [], $data['product_numbers'] ?? [], $data['serial_packing'] ?? []);
                $save = Request::create('/', 'POST', ['product_id' => $product->id] + $parsed);
                $save->setUserResolver(fn () => $request->user());
                $response = $installation ? app(InstallationShipmentSerialController::class)->save($save, $id, true)
                    : app(StockTransferController::class)->serials($save, $model, true);
                if ($response->getStatusCode() !== 200) throw new \RuntimeException($response->getData(true)['message'] ?? 'Gagal menyimpan SN.');
                return response()->json(['delivery' => $response->getData(true), 'imported_count' => $parsed['imported_count'],
                    'message' => $parsed['imported_count'].' serial number berhasil diimport.', 'errors' => []]);
            }, 3);
        } catch (\RuntimeException $error) { return response()->json(['message' => $error->getMessage()], 422); }
    }
}
