<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

// Public routes — strict rate limiting on auth endpoints to prevent brute-force
Route::post('/login', [AuthController::class, 'login'])->middleware([\App\Http\Middleware\RequireBrowserSession::class, 'throttle:5,1']);
Route::post('/verify-2fa', [AuthController::class, 'verify2fa'])->middleware([\App\Http\Middleware\RequireBrowserSession::class, 'throttle:10,1']);
Route::post('/resend-2fa', [AuthController::class, 'resend2fa'])->middleware([\App\Http\Middleware\RequireBrowserSession::class, 'throttle:3,1']);

// Guest routes for public product and CMS content
Route::prefix('guest')->group(function () {
    // Endpoint katalog lama dinonaktifkan untuk mencegah
    // akses publik ke informasi inventaris internal.
    // Route::get('/products', [\App\Http\Controllers\Api\GuestController::class, 'products']);
    // Route::get('/products/{id}', [\App\Http\Controllers\Api\GuestController::class, 'show']);
    Route::get('/categories', [\App\Http\Controllers\Api\GuestController::class, 'categories']);

    // CMS Content - Public Access
    Route::get('/solutions', [\App\Http\Controllers\Api\SolutionController::class, 'publicIndex']);
    Route::get('/projects', [\App\Http\Controllers\Api\ProjectController::class, 'publicIndex']);
    // Route guest site-settings dinonaktifkan untuk mencegah paparan konfigurasi.
    // Route::get('/site-settings', [\App\Http\Controllers\Api\SiteSettingController::class, 'index']);
    Route::get('/contact-info', [\App\Http\Controllers\Api\ContactInfoController::class, 'index']);
    Route::get('/carousel-slides', [\App\Http\Controllers\Api\CarouselController::class, 'index']);

    // Public Products - Website Content
    Route::get('/public-products', [\App\Http\Controllers\Api\PublicProductController::class, 'index']);
    Route::get('/public-products/{id}', [\App\Http\Controllers\Api\PublicProductController::class, 'show']);

    // Page Builder - Public Pages
    Route::get('/pages/slug/{slug}', [\App\Http\Controllers\Api\PageController::class, 'showBySlug']);
    Route::get('/navigation', [\App\Http\Controllers\Api\PageController::class, 'getNavigation']);
});

// Protected routes
Route::middleware(['auth:sanctum', \App\Http\Middleware\AuthorizeInternalApi::class])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->middleware(\App\Http\Middleware\RequireBrowserSession::class);
    Route::get('/user', [AuthController::class, 'user']);

    // Dashboard
    Route::prefix('dashboard')->group(function () {
        Route::get('/stats', [App\Http\Controllers\Api\DashboardController::class, 'stats']);
        Route::get('/stock-chart', [App\Http\Controllers\Api\DashboardController::class, 'stockChart']);
        Route::get('/top-products', [App\Http\Controllers\Api\DashboardController::class, 'topProducts']);
        Route::get('/sales-trend', [App\Http\Controllers\Api\DashboardController::class, 'salesTrend']);
        Route::get('/stock-report', [App\Http\Controllers\Api\DashboardController::class, 'stockReport']);
        Route::get('/top-selling-stock', [App\Http\Controllers\Api\DashboardController::class, 'topSellingStock']);
    });

    // DropX Workspace Apps (Kanban & Calendar)
    Route::prefix('workspace')->group(function () {
        Route::get('/kanban', [App\Http\Controllers\Api\WorkspaceAppController::class, 'kanban']);
        Route::post('/kanban/tasks', [App\Http\Controllers\Api\WorkspaceAppController::class, 'storeKanbanTask']);
        Route::get('/calendar', [App\Http\Controllers\Api\WorkspaceAppController::class, 'calendar']);
        Route::post('/calendar/events', [App\Http\Controllers\Api\WorkspaceAppController::class, 'storeCalendarEvent']);
        Route::put('/calendar/events/{event}', [App\Http\Controllers\Api\WorkspaceAppController::class, 'updateCalendarEvent']);
        Route::delete('/calendar/events/{event}', [App\Http\Controllers\Api\WorkspaceAppController::class, 'destroyCalendarEvent']);
    });

    // Payroll & Attendance System (Format Absen.xlsx + Indonesian Labor Law)
    Route::prefix('employees')->group(function () {
        Route::post('/quick-register/{run}', [App\Http\Controllers\Api\EmployeeController::class, 'quickRegisterFromRun']);
    });
    Route::apiResource('employees', App\Http\Controllers\Api\EmployeeController::class);

    Route::prefix('payroll')->group(function () {
        Route::get('/settings', [App\Http\Controllers\Api\PayrollController::class, 'settings']);
        Route::put('/settings', [App\Http\Controllers\Api\PayrollController::class, 'updateSettings']);
        Route::get('/runs', [App\Http\Controllers\Api\PayrollController::class, 'index']);
        Route::post('/runs', [App\Http\Controllers\Api\PayrollController::class, 'storeRun']);
        Route::get('/runs/{run}', [App\Http\Controllers\Api\PayrollController::class, 'showRun']);
        Route::post('/runs/{run}/import-attendance', [App\Http\Controllers\Api\PayrollController::class, 'importAttendance']);
        Route::post('/runs/{run}/recalculate', [App\Http\Controllers\Api\PayrollController::class, 'recalculateRun']);
        Route::post('/runs/{run}/finalize', [App\Http\Controllers\Api\PayrollController::class, 'finalizeRun']);
        Route::post('/runs/{run}/reopen', [App\Http\Controllers\Api\PayrollController::class, 'reopenRun']);
        Route::post('/runs/{run}/pay', [App\Http\Controllers\Api\PayrollController::class, 'payRun']);
        Route::delete('/runs/{run}', [App\Http\Controllers\Api\PayrollController::class, 'destroyRun']);
        Route::put('/items/{item}', [App\Http\Controllers\Api\PayrollController::class, 'updateItem']);
    });

    // Categories
    Route::apiResource('categories', App\Http\Controllers\Api\CategoryController::class);

    // Subcategories
    Route::apiResource('subcategories', App\Http\Controllers\Api\SubCategoryController::class);

    // Products
    Route::get('/products/filter-options', [App\Http\Controllers\Api\ProductController::class, 'filterOptions']);
    Route::apiResource('products', App\Http\Controllers\Api\ProductController::class);
    Route::post('/products/{product}/images', [App\Http\Controllers\Api\ProductController::class, 'uploadImages']);

    // Product → Public Sync
    Route::post('/products/{product}/sync-to-public', [App\Http\Controllers\Api\ProductController::class, 'syncToPublic']);
    Route::post('/products/bulk-sync-to-public', [App\Http\Controllers\Api\ProductController::class, 'bulkSyncToPublic']);
    Route::post('/products/sync-all-to-public', [App\Http\Controllers\Api\ProductController::class, 'syncAllToPublic']);
    Route::get('/products/{product}/export/template', [App\Http\Controllers\Api\ProductController::class, 'exportTemplate']);

    // Stock Management
    Route::prefix('stock')->group(function () {
        Route::get('/', [App\Http\Controllers\Api\StockController::class, 'index']);
        Route::get('/transactions', [App\Http\Controllers\Api\StockController::class, 'transactions']);
        Route::post('/transaction', [App\Http\Controllers\Api\StockController::class, 'store']);
        Route::get('/rma-inventory', [App\Http\Controllers\Api\StockController::class, 'rmaStock']);
        Route::get('/investment-inventory', [App\Http\Controllers\Api\StockController::class, 'investmentStock']);
        Route::get('/msa-inventory', [App\Http\Controllers\Api\StockController::class, 'msaStock']);
        Route::get('/defective', [App\Http\Controllers\Api\StockController::class, 'defectiveStock']);
    });
    // Legacy routes for backwards compatibility
    Route::get('/current-stocks', [App\Http\Controllers\Api\StockController::class, 'index']);
    Route::get('/stock-transactions', [App\Http\Controllers\Api\StockController::class, 'transactions']);
    Route::post('/stock-transactions', [App\Http\Controllers\Api\StockController::class, 'store']);

    // Stock Adjustments
    Route::prefix('stock-adjustments')->group(function () {
        Route::get('/reasons', [App\Http\Controllers\Api\StockAdjustmentController::class, 'reasons']);
        Route::get('/stats', [App\Http\Controllers\Api\StockAdjustmentController::class, 'stats']);
        Route::get('/product/{productId}', [App\Http\Controllers\Api\StockAdjustmentController::class, 'byProduct']);
    });
    Route::apiResource('stock-adjustments', App\Http\Controllers\Api\StockAdjustmentController::class)->only(['index', 'store', 'show']);

    // Sales
    Route::get('/sales/{id}/export', [App\Http\Controllers\Api\SaleController::class, 'exportInvoice']);
    Route::post('/sales/non-product-invoices', [App\Http\Controllers\Api\NonProductInvoiceController::class, 'store']);
    Route::get('/sales/{id}/pdf', [App\Http\Controllers\Api\SaleController::class, 'downloadPdf']);
    Route::apiResource('sales', App\Http\Controllers\Api\SaleController::class);
    Route::get('/sales-statistics', [App\Http\Controllers\Api\SaleController::class, 'statistics']);

    // Purchases
    Route::post('/purchases/{purchase}/convert-request', [App\Http\Controllers\Api\PurchaseController::class, 'convertRequest']);
    Route::apiResource('purchases', App\Http\Controllers\Api\PurchaseController::class);

    Route::get('/expense-categories', [App\Http\Controllers\Api\ExpenseController::class, 'categories']);
    Route::post('/expense-categories', [App\Http\Controllers\Api\ExpenseController::class, 'storeCategory']);
    Route::post('/expenses/pay-selected', [App\Http\Controllers\Api\ExpenseController::class, 'paySelected']);
    Route::post('/expenses/request-purchase', [App\Http\Controllers\Api\ExpenseController::class, 'requestPurchase']);
    Route::put('/expenses/{expense}/recipient', [App\Http\Controllers\Api\ExpenseController::class, 'updateRecipient']);
    Route::post('/expenses/{expense}/pay', [App\Http\Controllers\Api\ExpenseController::class, 'pay']);
    Route::post('/expenses/{expense}/attachments', [App\Http\Controllers\Api\ExpenseController::class, 'uploadAttachments']);
    Route::post('/expenses/{expense}/cancel', [App\Http\Controllers\Api\ExpenseController::class, 'cancel']);
    Route::get('/expenses/{expense}/attachments/{attachment}', [App\Http\Controllers\Api\ExpenseController::class, 'attachment']);
    Route::apiResource('expenses', App\Http\Controllers\Api\ExpenseController::class);

    // Sales People
    Route::apiResource('sales-people', App\Http\Controllers\Api\SalesPersonController::class);

    // Assets
    Route::get('/assets/filter-options', [App\Http\Controllers\Api\AssetController::class, 'filterOptions']);
    Route::post('/assets/create-product', [App\Http\Controllers\Api\AssetController::class, 'createAssetProduct']);
    Route::post('/assets/{asset}/depreciate', [App\Http\Controllers\Api\AssetController::class, 'depreciate']);
    Route::post('/assets/{asset}/dispose', [App\Http\Controllers\Api\AssetController::class, 'dispose']);
    Route::apiResource('assets', App\Http\Controllers\Api\AssetController::class);

    // Warranties
    Route::get('/warranties/batch-edit', [App\Http\Controllers\Api\WarrantyController::class, 'batchEdit']);
    Route::put('/warranties/batch-edit', [App\Http\Controllers\Api\WarrantyController::class, 'batchUpdate']);
    Route::post('/warranties/batch', [App\Http\Controllers\Api\WarrantyController::class, 'batchStore']);
    Route::apiResource('warranties', App\Http\Controllers\Api\WarrantyController::class);

    // Lendings
    Route::apiResource('lendings', App\Http\Controllers\Api\LendingController::class)->except(['update']);
    Route::post('/lendings/{lending}/return', [App\Http\Controllers\Api\LendingController::class, 'processReturn']);
    Route::post('/lendings/{id}/serials', [App\Http\Controllers\Api\LendingController::class, 'saveSerialNumbers']);
    Route::get('/lendings/{id}/serial-template', [App\Http\Controllers\Api\LendingController::class, 'serialTemplate']);
    Route::post('/lendings/{id}/import-serials', [App\Http\Controllers\Api\LendingController::class, 'importSerialNumbers']);

    // RMAs (Return Merchandise Authorization)
    Route::get('/rmas/sales-with-warranty', [App\Http\Controllers\Api\RMAController::class, 'getSalesWithWarranty']);
    Route::post('/rmas/check-eligibility', [App\Http\Controllers\Api\RMAController::class, 'checkEligibility']);
    Route::post('/rmas/batch', [App\Http\Controllers\Api\RMAController::class, 'batchStore']);
    Route::get('/rmas/batch-inspection', [App\Http\Controllers\Api\WarrantyClaimController::class, 'inspectionBatch']);
    Route::post('/rmas/batch-inspection', [App\Http\Controllers\Api\WarrantyClaimController::class, 'inspectBatch']);
    Route::apiResource('rmas', App\Http\Controllers\Api\RMAController::class);
    Route::post('/warranties/{id}/claim', [App\Http\Controllers\Api\WarrantyClaimController::class, 'store']);
    Route::post('/rmas/{id}/inspect', [App\Http\Controllers\Api\WarrantyClaimController::class, 'inspect']);
    Route::post('/rmas/{id}/replacement-serials', [App\Http\Controllers\Api\WarrantyClaimController::class, 'correctReplacement']);
    Route::post('/rmas/{rma}/mark-received', [App\Http\Controllers\Api\RMAController::class, 'markReceived']);
    Route::post('/rmas/{rma}/process', [App\Http\Controllers\Api\RMAController::class, 'process']);
    Route::get('/rmas/{rma}/evidence', [App\Http\Controllers\Api\RMAController::class, 'getEvidence']);
    
    // RMA Shipments
    Route::post('/rma-shipment-groups', [App\Http\Controllers\Api\RMAShipmentGroupController::class, 'store']);
    Route::get('/rma-shipment-groups/{id}', [App\Http\Controllers\Api\RMAShipmentGroupController::class, 'show']);
    Route::post('/rma-shipment-groups/{id}/serials', [App\Http\Controllers\Api\RMAShipmentGroupController::class, 'saveSerials']);
    Route::get('/rma-shipment-groups/{id}/serial-template', [App\Http\Controllers\Api\RMAShipmentGroupController::class, 'template']);
    Route::post('/rma-shipment-groups/{id}/import-serials', [App\Http\Controllers\Api\RMAShipmentGroupController::class, 'import']);
    Route::apiResource('rma-shipments', App\Http\Controllers\Api\RMAShipmentController::class)->except(['update', 'destroy']);
    Route::post('/rma-shipments/{id}/ship', [App\Http\Controllers\Api\RMAShipmentController::class, 'ship']);
    Route::post('/rma-shipments/{id}/mark-delivered', [App\Http\Controllers\Api\RMAShipmentController::class, 'markDelivered']);
    Route::get('/rma-shipments/{id}/serial-template', [App\Http\Controllers\Api\RMAShipmentController::class, 'downloadSerialTemplate']);
    Route::post('/rma-shipments/{id}/import-serials', [App\Http\Controllers\Api\RMAShipmentController::class, 'importSerialNumbers']);
    Route::post('/rma-shipments/{id}/serials', [App\Http\Controllers\Api\RMAShipmentController::class, 'saveSerialNumbers']);

    // Project Investments
    Route::get('/project-investments/{id}/export', [App\Http\Controllers\Api\ProjectInvestmentController::class, 'export']);
    Route::post('/project-investments/{id}/shipment-requests', [App\Http\Controllers\Api\ProjectShipmentRequestController::class, 'store']);
    Route::post('/project-investments/{id}/approve', [App\Http\Controllers\Api\ProjectInvestmentController::class, 'approve']);
    Route::put('/project-investments/{id}/tax', [App\Http\Controllers\Api\ProjectInvestmentController::class, 'updateTax']);
    Route::post('/project-investments/{id}/start', [App\Http\Controllers\Api\ProjectInvestmentController::class, 'start']);
    Route::post('/project-investments/{id}/complete', [App\Http\Controllers\Api\ProjectInvestmentController::class, 'complete']);
    Route::post('/project-investments/{id}/cancel', [App\Http\Controllers\Api\ProjectInvestmentController::class, 'cancel']);
    Route::get('/project-investments/{id}/installation', [App\Http\Controllers\Api\InstallationController::class, 'show']);
    Route::get('/installation-shipments/{id}', [App\Http\Controllers\Api\InstallationShipmentSerialController::class, 'show']);
    Route::post('/installation-shipments/{id}/serials', [App\Http\Controllers\Api\InstallationShipmentSerialController::class, 'save']);
    Route::get('/installation-shipments/{id}/serial-template', [App\Http\Controllers\Api\ProjectShipmentWorkbookController::class, 'installationTemplate']);
    Route::post('/installation-shipments/{id}/import-serials', [App\Http\Controllers\Api\ProjectShipmentWorkbookController::class, 'installationImport']);
    Route::get('/stock-transfers/{stockTransfer}/serial-template', [App\Http\Controllers\Api\ProjectShipmentWorkbookController::class, 'transferTemplate']);
    Route::post('/stock-transfers/{stockTransfer}/import-serials', [App\Http\Controllers\Api\ProjectShipmentWorkbookController::class, 'transferImport']);
    Route::get('/project-investments/{id}/installation/stock-options', [App\Http\Controllers\Api\InstallationController::class, 'stockOptions']);
    Route::post('/project-investments/{id}/installation/lines', [App\Http\Controllers\Api\InstallationController::class, 'saveLine']);
    Route::post('/project-investments/{id}/installation/import-budget', [App\Http\Controllers\Api\InstallationController::class, 'importBudget']);
    Route::put('/project-investments/{id}/installation/lines/{lineId}', [App\Http\Controllers\Api\InstallationController::class, 'saveLine']);
    Route::put('/project-investments/{id}/installation/lines/{lineId}/progress-source', [App\Http\Controllers\Api\InstallationController::class, 'progressSource']);
    Route::delete('/project-investments/{id}/installation/lines/{lineId}', [App\Http\Controllers\Api\InstallationController::class, 'deleteLine']);
    Route::put('/project-investments/{id}/installation/weights', [App\Http\Controllers\Api\InstallationController::class, 'settings']);
    Route::post('/project-investments/{id}/installation/entries', [App\Http\Controllers\Api\InstallationController::class, 'storeEntry']);
    Route::post('/project-investments/{id}/installation/entries/{entryId}/stock-source', [App\Http\Controllers\Api\InstallationController::class, 'assignStock']);
    Route::post('/project-investments/{id}/installation/import-entries', [App\Http\Controllers\Api\InstallationController::class, 'importEntries']);
    Route::post('/project-investments/{id}/installation/adjustments', [App\Http\Controllers\Api\InstallationAdjustmentController::class, 'store']);
    Route::post('/project-investments/{id}/installation/entries/{entryId}/attachments', [App\Http\Controllers\Api\InstallationController::class, 'uploadEntryAttachments']);
    Route::get('/project-investments/{id}/installation/entries/{entryId}/attachments/{attachment}', [App\Http\Controllers\Api\InstallationController::class, 'downloadEntryAttachment']);
    Route::post('/project-investments/{id}/installation/entries/{entryId}/void', [App\Http\Controllers\Api\InstallationController::class, 'voidEntry']);
    Route::apiResource('project-investments', App\Http\Controllers\Api\ProjectInvestmentController::class);
    Route::get('/project-investments/{id}/items-detail', [App\Http\Controllers\Api\ProjectItemController::class, 'show']);
    Route::post('/project-investments/{id}/items', [App\Http\Controllers\Api\ProjectItemController::class, 'store']);
    Route::put('/project-investments/{id}/items/{itemId}/valuation', [App\Http\Controllers\Api\ProjectItemController::class, 'valuation']);
    Route::post('/project-investments/{id}/items/{itemId}/replace', [App\Http\Controllers\Api\ProjectItemController::class, 'replace']);
    Route::post('/project-investments/{id}/items/{itemId}/serials', [App\Http\Controllers\Api\ProjectItemController::class, 'serials']);
    Route::post('/returned-items/{id}/inspect', [App\Http\Controllers\Api\ReturnedItemController::class, 'inspect']);

    // Project Contracts
    Route::apiResource('project-contracts', App\Http\Controllers\Api\ProjectContractController::class);

    // Project Tasks
    Route::prefix('project-investments/{project}')->group(function () {
        Route::get('/tasks', [App\Http\Controllers\Api\ProjectTaskController::class, 'index']);
        Route::post('/tasks', [App\Http\Controllers\Api\ProjectTaskController::class, 'store']);
        Route::post('/tasks/reorder', [App\Http\Controllers\Api\ProjectTaskController::class, 'reorder']);
    });
    Route::put('/project-tasks/{task}', [App\Http\Controllers\Api\ProjectTaskController::class, 'update']);
    Route::delete('/project-tasks/{task}', [App\Http\Controllers\Api\ProjectTaskController::class, 'destroy']);
    Route::post('/project-tasks/{task}/status', [App\Http\Controllers\Api\ProjectTaskController::class, 'updateStatus']);

    // Project Progress & Materials
    Route::post('/project-investments/{id}/update-progress', [App\Http\Controllers\Api\ProjectInvestmentController::class, 'updateProgress']);
    Route::get('/project-investments/{id}/progress-history', [App\Http\Controllers\Api\ProjectInvestmentController::class, 'progressHistory']);
    Route::get('/project-investments/{project}/financial-history', [App\Http\Controllers\Api\ProjectFinancialHistoryController::class, 'show']);
    Route::prefix('project-investments/{project}')->group(function () {
        Route::get('/materials', [App\Http\Controllers\Api\ProjectMaterialController::class, 'index']);
        Route::post('/materials', [App\Http\Controllers\Api\ProjectMaterialController::class, 'store']);
        Route::post('/materials/reorder', [App\Http\Controllers\Api\ProjectMaterialController::class, 'reorder']);
    });
    Route::put('/project-materials/{material}', [App\Http\Controllers\Api\ProjectMaterialController::class, 'update']);
    Route::post('/project-materials/{material}/quantities', [App\Http\Controllers\Api\ProjectMaterialController::class, 'updateQuantities']);
    Route::delete('/project-materials/{material}', [App\Http\Controllers\Api\ProjectMaterialController::class, 'destroy']);

    // MSA Projects (Maintenance Service Agreement)
    Route::post('/msa-projects/{id}/start-repair', [App\Http\Controllers\Api\MSAProjectController::class, 'startRepair']);
    Route::post('/msa-projects/{id}/mark-returned', [App\Http\Controllers\Api\MSAProjectController::class, 'markReturned']);
    Route::post('/msa-projects/{id}/replace', [App\Http\Controllers\Api\MSAProjectController::class, 'replaceItem']);
    Route::post('/msa-projects/{id}/close', [App\Http\Controllers\Api\MSAProjectController::class, 'close']);
    Route::apiResource('msa-projects', App\Http\Controllers\Api\MSAProjectController::class);

    // MSA Contracts
    Route::apiResource('msa-contracts', App\Http\Controllers\Api\MsaContractController::class);

    // Warehouse Management
    Route::prefix('warehouses')->group(function () {
        Route::get('/statistics', [App\Http\Controllers\Api\WarehouseController::class, 'statistics']);
        Route::get('/products', [App\Http\Controllers\Api\WarehouseController::class, 'products']);
        Route::get('/default-stocks', [App\Http\Controllers\Api\WarehouseController::class, 'defaultWarehouseStocks']);
        Route::post('/add-product-stock', [App\Http\Controllers\Api\WarehouseController::class, 'addProductStock']);
        Route::post('/{warehouse}/set-default', [App\Http\Controllers\Api\WarehouseController::class, 'setDefault']);
        Route::get('/{warehouse}/locations', [App\Http\Controllers\Api\WarehouseController::class, 'locations']);
        Route::post('/{warehouse}/locations', [App\Http\Controllers\Api\WarehouseController::class, 'storeLocation']);
    });
    Route::apiResource('warehouses', App\Http\Controllers\Api\WarehouseController::class);
    Route::put('/warehouse-locations/{location}', [App\Http\Controllers\Api\WarehouseController::class, 'updateLocation']);
    Route::delete('/warehouse-locations/{location}', [App\Http\Controllers\Api\WarehouseController::class, 'destroyLocation']);

    // Stock Transfers
    Route::prefix('stock-transfers')->group(function () {
        Route::get('/statistics', [App\Http\Controllers\Api\StockTransferController::class, 'statistics']);
        Route::post('/{stockTransfer}/serials', [App\Http\Controllers\Api\StockTransferController::class, 'serials']);
        Route::post('/{stockTransfer}/start', [App\Http\Controllers\Api\StockTransferController::class, 'startTransfer']);
        Route::post('/{stockTransfer}/complete', [App\Http\Controllers\Api\StockTransferController::class, 'completeTransfer']);
        Route::post('/{stockTransfer}/cancel', [App\Http\Controllers\Api\StockTransferController::class, 'cancelTransfer']);
    });
    Route::apiResource('stock-transfers', App\Http\Controllers\Api\StockTransferController::class)->except(['update', 'destroy']);

    // Tax Rates
    Route::get('/tax-rates/active', [App\Http\Controllers\Api\TaxRateController::class, 'active']);
    Route::post('/tax-rates/{taxRate}/toggle', [App\Http\Controllers\Api\TaxRateController::class, 'toggle']);
    Route::apiResource('tax-rates', App\Http\Controllers\Api\TaxRateController::class);

    // Invoices & Accounting
    Route::get('/invoices/tax-report', [App\Http\Controllers\Api\InvoiceController::class, 'taxReport']);
    Route::get('/invoices/monthly-summary', [App\Http\Controllers\Api\InvoiceController::class, 'monthlySummary']);
    Route::get('/invoices/{invoice}/pdf', [App\Http\Controllers\Api\InvoiceController::class, 'downloadPdf']);
    Route::post('/invoices/{invoice}/mark-paid', [App\Http\Controllers\Api\InvoiceController::class, 'markAsPaid']);
    Route::post('/invoices/{invoice}/mark-sent', [App\Http\Controllers\Api\InvoiceController::class, 'markAsSent']);
    Route::apiResource('invoices', App\Http\Controllers\Api\InvoiceController::class);

    // Customers
    Route::get('/customers/summary', [App\Http\Controllers\Api\CustomerController::class, 'summary']);
    Route::apiResource('customers', App\Http\Controllers\Api\CustomerController::class);

    // Suppliers
    Route::get('/suppliers/summary', [App\Http\Controllers\Api\SupplierController::class, 'summary']);
    Route::apiResource('suppliers', App\Http\Controllers\Api\SupplierController::class);

    // Bank Accounts
    Route::get('/bank-accounts/summary', [App\Http\Controllers\Api\BankAccountController::class, 'summary']);
    Route::post('/bank-accounts/{bankAccount}/set-default', [App\Http\Controllers\Api\BankAccountController::class, 'setDefault']);
    Route::get('/bank-accounts/{bankAccount}/transactions', [App\Http\Controllers\Api\BankAccountController::class, 'transactions']);
    Route::apiResource('bank-accounts', App\Http\Controllers\Api\BankAccountController::class);

    // Payments
    Route::get('/payments/summary', [App\Http\Controllers\Api\PaymentController::class, 'summary']);
    Route::post('/payments/{payment}/settle', [App\Http\Controllers\Api\PaymentController::class, 'settle']);
    Route::apiResource('payments', App\Http\Controllers\Api\PaymentController::class);

    // Deliveries
    Route::post('/deliveries/{id}/import-serials', [App\Http\Controllers\Api\DeliveryController::class, 'importSerialNumbers']);
    Route::get('/deliveries/{id}/serial-template', [App\Http\Controllers\Api\DeliveryController::class, 'downloadSerialTemplate']);
    Route::post('/delivery-groups', [App\Http\Controllers\Api\DeliveryGroupController::class, 'store']);
    Route::get('/delivery-groups/{id}', [App\Http\Controllers\Api\DeliveryGroupController::class, 'show']);
    Route::put('/delivery-groups/{id}', [App\Http\Controllers\Api\DeliveryGroupController::class, 'update']);
    Route::post('/delivery-groups/{id}/dissolve', [App\Http\Controllers\Api\DeliveryGroupController::class, 'dissolve']);
    Route::get('/delivery-requests', [App\Http\Controllers\Api\DeliveryRequestController::class, 'index']);
    Route::get('/delivery-requests/{key}', [App\Http\Controllers\Api\DeliveryRequestController::class, 'show']);
    Route::get('/delivery-requests/{key}/print-data', [App\Http\Controllers\Api\DeliveryNoteController::class, 'show']);
    Route::get('/delivery-requests/{key}/attachments/{attachment}', [App\Http\Controllers\Api\DeliveryRequestController::class, 'downloadAttachment']);
    Route::put('/delivery-requests/{key}', [App\Http\Controllers\Api\DeliveryRequestController::class, 'update']);
    Route::put('/delivery-requests/{key}/status', [App\Http\Controllers\Api\DeliveryRequestController::class, 'updateStatus']);
    Route::apiResource('deliveries', App\Http\Controllers\Api\DeliveryController::class);

    // History
    Route::get('/history', [App\Http\Controllers\Api\HistoryController::class, 'index']);
    Route::get('/history/stats', [App\Http\Controllers\Api\HistoryController::class, 'stats']);

    // Excel Import/Export for Products
    Route::get('/products/export/all', [App\Http\Controllers\Api\ProductController::class, 'exportProducts']);
    Route::get('/products/export/template', [App\Http\Controllers\Api\ProductController::class, 'exportTemplate']);
    Route::post('/products/import', [App\Http\Controllers\Api\ProductController::class, 'importProducts']);

    // Other Excel exports (keep if needed)
    Route::get('/export/sales', [App\Http\Controllers\Api\ExcelController::class, 'exportSales']);

    // CMS Content Management - Admin Only
    Route::apiResource('solutions', App\Http\Controllers\Api\SolutionController::class);
    Route::apiResource('projects', App\Http\Controllers\Api\ProjectController::class);
    Route::apiResource('site-settings', App\Http\Controllers\Api\SiteSettingController::class);
    Route::post('/site-settings/bulk-update', [App\Http\Controllers\Api\SiteSettingController::class, 'bulkUpdate']);
    Route::apiResource('contact-info', App\Http\Controllers\Api\ContactInfoController::class);
    Route::apiResource('carousel-slides', App\Http\Controllers\Api\CarouselController::class);

    // Public Products Management
    // IMPORTANT: Specific routes MUST come BEFORE apiResource
    Route::get('/public-products/filters/categories', [App\Http\Controllers\Api\PublicProductController::class, 'categories']);
    Route::get('/public-products/filters/subcategories', [App\Http\Controllers\Api\PublicProductController::class, 'subCategories']);
    Route::get('/public-products/filters/brands', [App\Http\Controllers\Api\PublicProductController::class, 'brands']);
    Route::get('/public-products/export/all', [App\Http\Controllers\Api\PublicProductController::class, 'exportProducts']);
    Route::get('/public-products/export/template', [App\Http\Controllers\Api\PublicProductController::class, 'exportTemplate']);
    Route::post('/public-products/import', [App\Http\Controllers\Api\PublicProductController::class, 'importProducts']);
    Route::post('/public-products/sync-from-products', [App\Http\Controllers\Api\PublicProductController::class, 'syncFromProducts']);
    Route::post('/public-products/{id}/toggle-active', [App\Http\Controllers\Api\PublicProductController::class, 'toggleActive']);
    Route::apiResource('public-products', App\Http\Controllers\Api\PublicProductController::class);

    // Page Builder - Admin Only
    Route::apiResource('pages', App\Http\Controllers\Api\PageController::class);
    Route::post('/pages/{id}/publish', [App\Http\Controllers\Api\PageController::class, 'publish']);
    Route::post('/pages/{id}/unpublish', [App\Http\Controllers\Api\PageController::class, 'unpublish']);
    Route::post('/pages/{id}/duplicate', [App\Http\Controllers\Api\PageController::class, 'duplicate']);
    Route::post('/pages/{pageId}/sections/reorder', [App\Http\Controllers\Api\PageSectionController::class, 'reorder']);
    Route::apiResource('page-sections', App\Http\Controllers\Api\PageSectionController::class)->except(['index', 'show']);
    Route::apiResource('page-templates', App\Http\Controllers\Api\PageTemplateController::class);

    // User Management (Superadmin only)
    Route::middleware('can:manage-users')->group(function () {
        Route::apiResource('users', App\Http\Controllers\Api\UserController::class);
    });
});
