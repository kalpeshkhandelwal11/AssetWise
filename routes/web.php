<?php

use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CategoryFieldController;
use App\Http\Controllers\Admin\CategoryDepreciationController;
use App\Http\Controllers\Admin\AssetNamingSettingController;
use App\Http\Controllers\Admin\CompanyController;
use App\Http\Controllers\Admin\DepreciationClassController;
use App\Http\Controllers\Admin\DepreciationMethodController;
use App\Http\Controllers\Admin\EmployeeController;
use App\Http\Controllers\Admin\FieldOverrideController;
use App\Http\Controllers\Admin\KitSettingController;
use App\Http\Controllers\Admin\LocationController;
use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\LoginHistoryController;
use App\Http\Controllers\Admin\MasterController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\TagBatchController;
use App\Http\Controllers\Admin\TagPrintController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\WorkflowController;
use App\Http\Controllers\Admin\WorkflowStepController;
use App\Http\Controllers\Api\ScanController;
use App\Http\Controllers\Approvals\ApprovalController;
use App\Http\Controllers\Audit\AuditReportController;
use App\Http\Controllers\Audit\CampaignController as AuditCampaignController;
use App\Http\Controllers\Audit\VerificationController;
use App\Http\Controllers\Assets\AssetController;
use App\Http\Controllers\Assets\AssetDepreciationController;
use App\Http\Controllers\Assets\AttachmentController;
use App\Http\Controllers\Assets\ExportController;
use App\Http\Controllers\Assets\ImportController;
use App\Http\Controllers\Assets\PhotoController;
use App\Http\Controllers\Assets\TagController;
use App\Http\Controllers\Auth\ForcePasswordChangeController;
use App\Http\Controllers\Disposal\DisposalController;
use App\Http\Controllers\Kits\KitAssignmentController;
use App\Http\Controllers\Kits\KitController;
use App\Http\Controllers\Maintenance\AmcController;
use App\Http\Controllers\Maintenance\MaintenanceController;
use App\Http\Controllers\Maintenance\WarrantyController;
use App\Http\Controllers\Movement\MovementBatchController;
use App\Http\Controllers\Movement\MovementController;
use App\Http\Controllers\Movement\MovementReceiptController;
use App\Http\Controllers\Nhai\HandoverController;
use App\Http\Controllers\Nhai\NhaiController;
use App\Http\Controllers\Nhai\TakeoverController;
use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PwaController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('dashboard'));

// PWA (M15) — public by design: the worker, manifest and offline fallback must all resolve
// for a logged-out or disconnected user. See PwaController for why /sw.js is proxied.
Route::get('/sw.js', [PwaController::class, 'serviceWorker'])->name('pwa.sw');
Route::get('/manifest.webmanifest', [PwaController::class, 'manifest'])->name('pwa.manifest');
Route::get('/offline', [PwaController::class, 'offline'])->name('pwa.offline');

Route::get('/dashboard', DashboardController::class)
    ->middleware(['auth', 'verified', 'force.password.change'])
    ->name('dashboard');

// Force password change (auth required, but exempt from itself)
Route::middleware('auth')->group(function () {
    Route::get('/password/change', [ForcePasswordChangeController::class, 'show'])
        ->name('password.force-change');
    Route::put('/password/change', [ForcePasswordChangeController::class, 'update'])
        ->name('password.force-change.update');
});

// Authenticated routes (all require login + force-change check)
Route::middleware(['auth', 'force.password.change'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    // No self-service account deletion: a hard delete would remove the person behind audit
    // history and approvals. Accounts are deactivated by an admin (UserController).
    Route::patch('/profile/notifications', [ProfileController::class, 'updateNotifications'])->name('profile.notifications.update');

    // Notifications (M12) — per-user resource, scoped by ownership not RBAC permission.
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::patch('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');

    // Assets — bulk import/export (M06) register before the resource route so
    // "assets/import" and "assets/export" aren't swallowed by the "assets/{asset}" show route.
    Route::get('assets/import', [ImportController::class, 'index'])->name('assets.import.index');
    Route::get('assets/import/template/{category}', [ImportController::class, 'template'])->name('assets.import.template');
    Route::post('assets/import', [ImportController::class, 'store'])->name('assets.import.store');
    Route::get('assets/import/{batch}', [ImportController::class, 'show'])->name('assets.import.show');
    Route::post('assets/import/{batch}/resubmit', [ImportController::class, 'resubmit'])->name('assets.import.resubmit');
    Route::get('assets/export', [ExportController::class, 'index'])->name('assets.export.index');
    Route::post('assets/export', [ExportController::class, 'store'])->name('assets.export.store');

    Route::resource('assets', AssetController::class);
    // Literal bulk/* routes must precede the {asset} route so "bulk" isn't captured as an asset id.
    Route::post('assets/bulk/submit-approval', [AssetController::class, 'bulkSubmitForApproval'])->name('assets.bulk-submit-approval');
    Route::post('assets/bulk/print-list', [AssetController::class, 'printList'])->name('assets.print-list');
    Route::post('assets/bulk/delete', [AssetController::class, 'bulkDestroy'])->name('assets.bulk-delete');
    Route::post('assets/bulk/restore', [AssetController::class, 'bulkRestore'])->name('assets.bulk-restore');
    Route::post('assets/{asset}/submit-approval', [AssetController::class, 'submitForApproval'])->name('assets.submit-approval');
    Route::post('assets/{asset}/photos', [PhotoController::class, 'store'])->name('assets.photos.store');
    Route::delete('assets/{asset}/photos/{photo}', [PhotoController::class, 'destroy'])->name('assets.photos.destroy');
    Route::patch('assets/{asset}/photos/{photo}/primary', [PhotoController::class, 'setPrimary'])->name('assets.photos.primary');
    Route::post('assets/{asset}/attachments', [AttachmentController::class, 'store'])->name('assets.attachments.store');
    Route::delete('assets/{asset}/attachments/{attachment}', [AttachmentController::class, 'destroy'])->name('assets.attachments.destroy');

    // Tags (M05)
    Route::post('assets/{asset}/tags/assign', [TagController::class, 'store'])->name('assets.tags.assign');
    Route::get('assets/{asset}/tags/replace', [TagController::class, 'replaceForm'])->name('assets.tags.replace');
    Route::post('assets/{asset}/tags/replace', [TagController::class, 'submitReplacement'])->name('assets.tags.replace.submit');

    // Maintenance / AMC / Warranty (M11) — nested per-asset CRUD
    Route::prefix('assets/{asset}/maintenance')->name('assets.maintenance.')->group(function () {
        Route::get('create', [MaintenanceController::class, 'create'])->name('create');
        Route::post('/', [MaintenanceController::class, 'store'])->name('store');
        Route::get('{maintenance}/edit', [MaintenanceController::class, 'edit'])->name('edit');
        Route::put('{maintenance}', [MaintenanceController::class, 'update'])->name('update');
        Route::delete('{maintenance}', [MaintenanceController::class, 'destroy'])->name('destroy');
    });
    Route::prefix('assets/{asset}/amc')->name('assets.amc.')->group(function () {
        Route::get('create', [AmcController::class, 'create'])->name('create');
        Route::post('/', [AmcController::class, 'store'])->name('store');
        Route::get('{amc}/edit', [AmcController::class, 'edit'])->name('edit');
        Route::put('{amc}', [AmcController::class, 'update'])->name('update');
        Route::delete('{amc}', [AmcController::class, 'destroy'])->name('destroy');
    });
    Route::prefix('assets/{asset}/warranty')->name('assets.warranty.')->group(function () {
        Route::get('create', [WarrantyController::class, 'create'])->name('create');
        Route::post('/', [WarrantyController::class, 'store'])->name('store');
        Route::get('{warranty}/edit', [WarrantyController::class, 'edit'])->name('edit');
        Route::put('{warranty}', [WarrantyController::class, 'update'])->name('update');
        Route::delete('{warranty}', [WarrantyController::class, 'destroy'])->name('destroy');
    });

    // Depreciation (M16) — per-asset override request + schedule view
    Route::prefix('assets/{asset}/depreciation')->name('assets.depreciation.')->group(function () {
        Route::post('revalue', [\App\Http\Controllers\Assets\AssetDepreciationController::class, 'revalue'])->name('revalue');
        Route::get('/', [AssetDepreciationController::class, 'edit'])->name('edit');
        Route::put('/', [AssetDepreciationController::class, 'update'])->name('update');
        Route::get('schedule', [AssetDepreciationController::class, 'schedule'])->name('schedule');
    });

    // Scan (M05 resolver + M15 camera screen) — contract for M10 audit QR verification.
    // "scan" and "scan" POST register before "/scan/{tag_number}" so the wildcard doesn't
    // swallow the scan page itself.
    Route::get('/scan', [ScanController::class, 'index'])->name('scan.index');
    Route::post('/scan', [ScanController::class, 'lookup'])->name('scan.lookup');
    Route::get('/scan/{tag_number}', [ScanController::class, 'resolve'])->name('scan.resolve');

    // Movements (M09) — bulk routes registered before "movements/create" resource-style
    // route so "movements/bulk/create" isn't swallowed by anything wildcard-shaped.
    Route::prefix('movements')->name('movements.')->group(function () {
        Route::get('/', [MovementController::class, 'index'])->name('index');
        Route::get('export', [MovementController::class, 'export'])->name('export');
        Route::get('bulk/create', [MovementBatchController::class, 'create'])->name('bulk.create');
        Route::post('bulk', [MovementBatchController::class, 'store'])->name('bulk.store');
        Route::get('create', [MovementController::class, 'create'])->name('create');
        Route::post('/', [MovementController::class, 'store'])->name('store');
        // Phase 2 — receipt of physical movements (literal paths before the {movement} wildcards)
        Route::get('incoming', [MovementReceiptController::class, 'incoming'])->name('incoming');
        Route::get('short', [MovementReceiptController::class, 'shortIndex'])->name('short.index');
        Route::get('batches/{batch}/receive', [MovementReceiptController::class, 'batchForm'])->name('batches.receive');
        Route::post('batches/{batch}/scan', [MovementReceiptController::class, 'batchScan'])->name('batches.scan');
        Route::post('batches/{batch}/finish', [MovementReceiptController::class, 'batchFinish'])->name('batches.finish');
        Route::get('{movement}/receive', [MovementReceiptController::class, 'receiveForm'])->name('receive.form');
        Route::post('{movement}/receive', [MovementReceiptController::class, 'receive'])->name('receive');
        Route::post('{movement}/short/resolve', [MovementReceiptController::class, 'resolveShort'])->name('short.resolve');
        Route::get('{movement}/verify', [MovementController::class, 'verifyForm'])->name('verify.form');
        Route::post('{movement}/verify', [MovementController::class, 'verify'])->name('verify');
        Route::post('{movement}/cancel', [MovementController::class, 'cancel'])->name('cancel');
        Route::post('{movement}/acknowledge', [MovementController::class, 'acknowledge'])->name('acknowledge');
    });

    // Audit & Verification (M10) — "verify" and "items/{item}/verify" register before the
    // campaigns resource-style routes so they aren't swallowed by "campaigns/{campaign}".
    Route::get('audits/verify', [VerificationController::class, 'index'])->name('audits.verify');
    Route::post('audits/items/{item}/verify', [VerificationController::class, 'store'])->name('audits.items.verify');
    Route::post('audits/items/{item}/report-loss', [VerificationController::class, 'reportLoss'])->name('audits.items.report-loss');
    Route::prefix('audits/campaigns')->name('audits.campaigns.')->group(function () {
        Route::get('/', [AuditCampaignController::class, 'index'])->name('index');
        Route::get('create', [AuditCampaignController::class, 'create'])->name('create');
        Route::post('/', [AuditCampaignController::class, 'store'])->name('store');
        Route::get('{campaign}', [AuditCampaignController::class, 'show'])->name('show');
        Route::get('{campaign}/edit', [AuditCampaignController::class, 'edit'])->name('edit');
        Route::put('{campaign}', [AuditCampaignController::class, 'update'])->name('update');
        Route::delete('{campaign}', [AuditCampaignController::class, 'destroy'])->name('destroy');
        Route::post('{campaign}/activate', [AuditCampaignController::class, 'activate'])->name('activate');
        Route::post('{campaign}/close', [AuditCampaignController::class, 'close'])->name('close');
        Route::get('{campaign}/report', [AuditReportController::class, 'show'])->name('report');
        Route::post('{campaign}/report/export', [AuditReportController::class, 'export'])->name('report.export');
    });

    // Maintenance / AMC / Warranty (M11) — global lists across every asset
    Route::get('maintenance', [MaintenanceController::class, 'index'])->name('maintenance.index');
    Route::get('amc', [AmcController::class, 'index'])->name('amc.index');
    Route::get('warranty', [WarrantyController::class, 'index'])->name('warranty.index');

    // Asset Kits & Bundles (M17)
    Route::resource('kits', KitController::class)->except(['show']);
    Route::post('kits/{kit}/items', [KitController::class, 'storeItem'])->name('kits.items.store');
    Route::delete('kits/{kit}/items/{item}', [KitController::class, 'destroyItem'])->name('kits.items.destroy');
    Route::post('kits/{kit}/items/{item}/assets', [KitController::class, 'linkAsset'])->name('kits.items.assets.store');
    Route::delete('kits/{kit}/items/{item}/assets/{kitAsset}', [KitController::class, 'unlinkAsset'])->name('kits.items.assets.destroy');

    Route::get('kit-assignments', [KitAssignmentController::class, 'index'])->name('kit-assignments.index');
    Route::get('kit-assignments/create', [KitAssignmentController::class, 'create'])->name('kit-assignments.create');
    Route::post('kit-assignments', [KitAssignmentController::class, 'store'])->name('kit-assignments.store');
    Route::get('kit-assignments/{kitAssignment}', [KitAssignmentController::class, 'show'])->name('kit-assignments.show');
    Route::post('kit-assignments/{kitAssignment}/return', [KitAssignmentController::class, 'returnKit'])->name('kit-assignments.return');

    // Disposal & Scrap (M13)
    Route::prefix('disposals')->name('disposals.')->group(function () {
        Route::get('/', [DisposalController::class, 'index'])->name('index');
        Route::get('create', [DisposalController::class, 'create'])->name('create');
        Route::post('/', [DisposalController::class, 'store'])->name('store');
        Route::get('{disposal}', [DisposalController::class, 'show'])->name('show');
        Route::post('{disposal}/write-off', [DisposalController::class, 'writeOff'])->name('write-off');
        Route::post('{disposal}/scrap', [DisposalController::class, 'scrap'])->name('scrap');
    });

    // Reports & Dashboard (M14)
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('{type}', [ReportController::class, 'show'])->name('show');
        Route::post('{type}/export', [ReportController::class, 'export'])->name('export');
    });

    // NHAI / toll plaza (Phase 3) — literal paths before the {takeover}/{handover} wildcards
    Route::prefix('nhai')->name('nhai.')->group(function () {
        Route::get('/', [NhaiController::class, 'index'])->name('index');
        Route::get('export', [NhaiController::class, 'export'])->name('export');

        Route::get('takeovers/create', [TakeoverController::class, 'create'])->name('takeovers.create');
        Route::post('takeovers', [TakeoverController::class, 'store'])->name('takeovers.store');
        Route::get('takeovers/{takeover}', [TakeoverController::class, 'show'])->name('takeovers.show');
        Route::get('takeovers/{takeover}/edit', [TakeoverController::class, 'edit'])->name('takeovers.edit');
        Route::put('takeovers/{takeover}', [TakeoverController::class, 'update'])->name('takeovers.update');
        Route::post('takeovers/{takeover}/lines', [TakeoverController::class, 'storeLine'])->name('takeovers.lines.store');
        Route::delete('takeovers/{takeover}/lines/{line}', [TakeoverController::class, 'destroyLine'])->name('takeovers.lines.destroy');
        Route::get('takeovers/{takeover}/template', [TakeoverController::class, 'template'])->name('takeovers.template');
        Route::post('takeovers/{takeover}/import', [TakeoverController::class, 'import'])->name('takeovers.import');
        Route::post('takeovers/{takeover}/submit', [TakeoverController::class, 'submit'])->name('takeovers.submit');
        Route::post('takeovers/{takeover}/reopen', [TakeoverController::class, 'reopen'])->name('takeovers.reopen');
        Route::get('takeovers/{takeover}/certificate', [TakeoverController::class, 'certificate'])->name('takeovers.certificate');

        Route::get('handovers/create', [HandoverController::class, 'create'])->name('handovers.create');
        Route::post('handovers', [HandoverController::class, 'store'])->name('handovers.store');
        Route::get('handovers/{handover}', [HandoverController::class, 'show'])->name('handovers.show');
        Route::put('handovers/{handover}/lines', [HandoverController::class, 'updateLines'])->name('handovers.lines.update');
        Route::post('handovers/{handover}/refresh', [HandoverController::class, 'refresh'])->name('handovers.refresh');
        Route::post('handovers/{handover}/submit', [HandoverController::class, 'submit'])->name('handovers.submit');
        Route::post('handovers/{handover}/reopen', [HandoverController::class, 'reopen'])->name('handovers.reopen');
        Route::post('handovers/{handover}/retry', [HandoverController::class, 'retry'])->name('handovers.retry');
        Route::get('handovers/{handover}/certificate', [HandoverController::class, 'certificate'])->name('handovers.certificate');
    });

    // Approvals (M08) — the param is {approval_request}, not {request}, so it never
    // shadows the Illuminate\Http\Request that approve/reject also need.
    Route::prefix('approvals')->name('approvals.')->group(function () {
        Route::get('/', [ApprovalController::class, 'index'])->name('index');
        Route::get('{approval_request}', [ApprovalController::class, 'show'])->name('show');
        Route::post('{approval_request}/approve', [ApprovalController::class, 'approve'])->name('approve');
        Route::post('{approval_request}/reject', [ApprovalController::class, 'reject'])->name('reject');
    });

    // Administration
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('login-history', [LoginHistoryController::class, 'index'])->name('login-history.index');

        // Users & Roles (M01)
        Route::resource('users', UserController::class)->except(['show']);
        Route::patch('users/{user}/toggle', [UserController::class, 'toggleActive'])->name('users.toggle');
        Route::patch('users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
        Route::resource('roles', RoleController::class)->except(['show']);

        // Activity log (M01)
        Route::get('activity-log', [ActivityLogController::class, 'index'])->name('activity-log.index');

        // Asset categories
        Route::resource('categories', CategoryController::class)->except(['show']);

        // Depreciation methods master + category defaults (M16)
        Route::get('depreciation-methods', [DepreciationMethodController::class, 'index'])->name('depreciation-methods.index');
        Route::patch('depreciation-methods/{method}/toggle', [DepreciationMethodController::class, 'toggle'])->name('depreciation-methods.toggle');
        Route::get('depreciation-classes', [DepreciationClassController::class, 'index'])->name('depreciation-classes.index');
        Route::post('depreciation-classes', [DepreciationClassController::class, 'store'])->name('depreciation-classes.store');
        Route::put('depreciation-classes/{class}', [DepreciationClassController::class, 'update'])->name('depreciation-classes.update');
        Route::get('categories/{category}/depreciation', [CategoryDepreciationController::class, 'edit'])->name('categories.depreciation.edit');
        Route::put('categories/{category}/depreciation', [CategoryDepreciationController::class, 'update'])->name('categories.depreciation.update');

        // Category custom fields (M04)
        Route::prefix('categories/{category}/fields')->name('categories.fields.')->group(function () {
            Route::get('/', [CategoryFieldController::class, 'index'])->name('index');
            Route::get('create', [CategoryFieldController::class, 'create'])->name('create');
            Route::post('/', [CategoryFieldController::class, 'store'])->name('store');
            Route::get('{field}/edit', [CategoryFieldController::class, 'edit'])->name('edit');
            Route::put('{field}', [CategoryFieldController::class, 'update'])->name('update');
            Route::delete('{field}', [CategoryFieldController::class, 'destroy'])->name('destroy');
            Route::post('{field}/override', [FieldOverrideController::class, 'store'])->name('override.store');
            Route::delete('{field}/override', [FieldOverrideController::class, 'destroy'])->name('override.destroy');
        });

        // Approval workflows (M08)
        Route::resource('workflows', WorkflowController::class)->except(['show']);
        Route::prefix('workflows/{workflow}/steps')->name('workflows.steps.')->group(function () {
            Route::post('/', [WorkflowStepController::class, 'store'])->name('store');
            Route::put('{step}', [WorkflowStepController::class, 'update'])->name('update');
            Route::delete('{step}', [WorkflowStepController::class, 'destroy'])->name('destroy');
        });

        // Tag pool (M05)
        Route::prefix('tags')->name('tags.')->group(function () {
            Route::get('/', [TagBatchController::class, 'index'])->name('index');
            Route::get('/batches/create', [TagBatchController::class, 'create'])->name('batches.create');
            Route::post('/batches', [TagBatchController::class, 'store'])->name('batches.store');
            Route::get('/print/pdf', [TagPrintController::class, 'pdf'])->name('print.pdf');
            Route::get('/print/word', [TagPrintController::class, 'word'])->name('print.word');
        });
        Route::get('/settings/tags', [SettingController::class, 'edit'])->name('settings.tags.edit');
        Route::patch('/settings/tags', [SettingController::class, 'update'])->name('settings.tags.update');
        Route::get('/settings/kits', [KitSettingController::class, 'edit'])->name('settings.kits.edit');
        Route::patch('/settings/kits', [KitSettingController::class, 'update'])->name('settings.kits.update');

        Route::get('/settings/approval-notifications', [\App\Http\Controllers\Admin\ApprovalNotificationSettingController::class, 'edit'])->name('settings.approval-notifications.edit');
        Route::patch('/settings/approval-notifications', [\App\Http\Controllers\Admin\ApprovalNotificationSettingController::class, 'update'])->name('settings.approval-notifications.update');

        Route::get('/settings/asset-naming', [AssetNamingSettingController::class, 'edit'])->name('settings.asset-naming.edit');
        Route::patch('/settings/asset-naming', [AssetNamingSettingController::class, 'update'])->name('settings.asset-naming.update');

        // Companies
        Route::resource('companies', CompanyController::class)->except(['show']);
        Route::patch('companies/{company}/toggle', [CompanyController::class, 'toggleActive'])->name('companies.toggle');

        // Employees — the canonical custodian/assignee master (people who need not be users)
        // No create/store: employees are added from the User screen ("also an employee").
        Route::resource('employees', EmployeeController::class)->except(['show', 'create', 'store']);
        Route::patch('employees/{employee}/toggle', [EmployeeController::class, 'toggleActive'])->name('employees.toggle');
        Route::get('employees/{employee}/clearance', [EmployeeController::class, 'clearance'])->name('employees.clearance');
        Route::post('employees/{employee}/clearance/return', [EmployeeController::class, 'clearanceReturn'])->name('employees.clearance.return');

        // Generic shared masters (statuses, asset-types, priorities, movement-types, etc.)
        Route::get('masters', [MasterController::class, 'landing'])->name('masters.landing');
        Route::get('masters/{entity}', [MasterController::class, 'index'])->name('masters.index');
        Route::post('masters/{entity}', [MasterController::class, 'store'])->name('masters.store');
        Route::put('masters/{entity}/{id}', [MasterController::class, 'update'])->name('masters.update');
        Route::patch('masters/{entity}/{id}/toggle', [MasterController::class, 'toggleActive'])->name('masters.toggle');
        Route::delete('masters/{entity}/{id}', [MasterController::class, 'destroy'])->name('masters.destroy');

        // Location hierarchy
        Route::prefix('locations')->name('locations.')->group(function () {
            Route::get('/', [LocationController::class, 'index'])->name('index');
            Route::post('/', [LocationController::class, 'store'])->name('store');
            Route::put('{location}', [LocationController::class, 'update'])->name('update');
            Route::delete('{location}', [LocationController::class, 'destroy'])->name('destroy');
            Route::post('{location}/buildings', [LocationController::class, 'storeBuilding'])->name('buildings.store');
        });

        Route::prefix('buildings')->name('locations.buildings.')->group(function () {
            Route::put('{building}', [LocationController::class, 'updateBuilding'])->name('update');
            Route::delete('{building}', [LocationController::class, 'destroyBuilding'])->name('destroy');
            Route::post('{building}/floors', [LocationController::class, 'storeFloor'])->name('floors.store');
        });

        Route::prefix('floors')->name('locations.floors.')->group(function () {
            Route::put('{floor}', [LocationController::class, 'updateFloor'])->name('update');
            Route::delete('{floor}', [LocationController::class, 'destroyFloor'])->name('destroy');
            Route::post('{floor}/rooms', [LocationController::class, 'storeRoom'])->name('rooms.store');
        });

        Route::prefix('rooms')->name('locations.rooms.')->group(function () {
            Route::put('{room}', [LocationController::class, 'updateRoom'])->name('update');
            Route::delete('{room}', [LocationController::class, 'destroyRoom'])->name('destroy');
        });
    });
});

require __DIR__.'/auth.php';
