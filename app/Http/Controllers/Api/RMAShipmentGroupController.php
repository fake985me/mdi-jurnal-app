<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\RMAShipmentGroupService;
use Illuminate\Http\Request;

class RMAShipmentGroupController extends Controller
{
    public function store(Request $request, RMAShipmentGroupService $groups)
    {
        $data = $request->validate(['shipment_ids' => 'required|array|min:2|max:50', 'shipment_ids.*' => 'required|integer|min:1|distinct']);
        try { return response()->json($groups->create($data['shipment_ids']), 201); }
        catch (\RuntimeException $error) { return response()->json(['message' => $error->getMessage()], 422); }
    }

    public function show(int $id, RMAShipmentGroupService $groups)
    {
        return response()->json($groups->data($id));
    }

    public function saveSerials(Request $request, int $id, RMAShipmentGroupService $groups)
    {
        $data = $request->validate([
            'items' => 'required|array|min:2|max:50', 'items.*.id' => 'required|integer|distinct',
            'items.*.damaged_serial_numbers' => 'required|array|min:1',
            'items.*.damaged_serial_numbers.*' => 'required|string|max:255',
            'items.*.damage_notes' => 'required|string|max:5000',
            'items.*.serial_numbers' => 'sometimes|array|min:1', 'items.*.serial_numbers.*' => 'required|string|max:255',
            'items.*.product_numbers' => 'sometimes|array', 'items.*.product_numbers.*' => 'nullable|string|max:255',
            'courier' => 'nullable|string|max:100', 'tracking_number' => 'nullable|string|max:100', 'notes' => 'nullable|string|max:2000',
        ]);
        return response()->json($groups->saveSerials($id, $data['items'], collect($data)->except('items')->all()));
    }

    public function template(int $id)
    {
        return \Maatwebsite\Excel\Facades\Excel::download(new \App\Exports\RMAGroupSerialTemplate($id), 'serial_template_rma_group_'.$id.'.xlsx');
    }

    public function import(Request $request, int $id, RMAShipmentGroupService $groups)
    {
        $request->validate(['file' => 'required|mimes:xlsx,xls,csv|max:5120']);
        try {
            \Maatwebsite\Excel\Facades\Excel::import(new \App\Imports\RMAGroupSerialImport($id), $request->file('file'));
            return response()->json($groups->data($id));
        } catch (\RuntimeException $error) { return response()->json(['message' => $error->getMessage()], 422); }
    }
}
