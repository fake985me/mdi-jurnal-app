<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{ProjectInvestment, StockTransfer};
use App\Services\ProjectStockTransferService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProjectShipmentRequestController extends Controller
{
    public function store(Request $request, int $id)
    {
        $data = $request->validate(['ticket_reference' => 'required|string|max:255',
            'items' => 'required|array|min:1|max:100', 'items.*.item_id' => 'required|integer|distinct',
            'items.*.quantity' => 'required|integer|min:1']);
        return DB::transaction(function () use ($data, $id) {
            $project = ProjectInvestment::lockForUpdate()->findOrFail($id);
            abort_unless($project->type === 'maintenance_service' && in_array($project->status, ['approved', 'active'], true), 422, 'Permintaan barang hanya untuk project MSA yang disetujui atau aktif.');
            if (StockTransfer::whereHas('projectItem', fn ($q) => $q->where('project_investment_id', $id))
                ->where('client_request_reference', $data['ticket_reference'])->exists()) {
                throw ValidationException::withMessages(['ticket_reference' => 'Referensi tiket sudah digunakan.']);
            }
            $transfers = [];
            foreach ($data['items'] as $index => $row) {
                $item = $project->items()->lockForUpdate()->find($row['item_id']);
                if (!$item) throw ValidationException::withMessages(["items.$index.item_id" => 'Barang tidak termasuk dalam project ini.']);
                $allocated = $item->transfers()->where('status', '!=', 'cancelled')->sum('quantity');
                if ($allocated + $row['quantity'] > $item->quantity) throw ValidationException::withMessages(["items.$index.quantity" => 'Jumlah melebihi sisa rencana barang project.']);
                $transfers[] = app(ProjectStockTransferService::class)->request($item, 'client_request', $row['quantity'], null, $data['ticket_reference']);
            }
            return response()->json(['transfers' => $transfers], 201);
        });
    }
}
