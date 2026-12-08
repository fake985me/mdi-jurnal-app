<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ProjectInvestment;
use App\Services\ProjectFinancialHistoryService;

class ProjectFinancialHistoryController extends Controller
{
    public function show(ProjectInvestment $project, ProjectFinancialHistoryService $service)
    {
        return response()->json($service->report($project));
    }
}
