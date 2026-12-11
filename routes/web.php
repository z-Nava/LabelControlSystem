<?php

use App\Http\Controllers\Admin\DummyQrTemplateController;
use App\Http\Controllers\Admin\KioskOptionController;
use App\Http\Controllers\Admin\LabelSkuController;
use App\Http\Controllers\Admin\MasterAssemblyClassificationRuleController;
use App\Http\Controllers\Admin\MasterModelMappingController;
use App\Http\Controllers\Admin\ProductionLineController;
use App\Http\Controllers\Admin\RatingAssemblyMappingController;
use App\Http\Controllers\Admin\SkuSerialFormatController;
use App\Http\Controllers\Admin\SkuTemplateConfigurationController;
use App\Http\Controllers\Admin\StockLocatorController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Dashboard\DashboardController;
use App\Http\Controllers\Dashboard\MasterMetricsController;
use App\Http\Controllers\Auth\RatingSsoController;
use App\Http\Middleware\AuthenticateRatingSsoClient;
use App\Http\Controllers\Dummies\DummyPrintController;
use App\Http\Controllers\Dummies\DummyReprintController;
use App\Http\Controllers\Dummies\DummyRequestController;
use App\Http\Controllers\Kiosk\KioskDashboardController;
use App\Http\Controllers\Kiosk\KioskDummyRequestController;
use App\Http\Controllers\Kiosk\KioskLabelRequestController;
use App\Http\Controllers\Kiosk\KioskMasterActionRequestController;
use App\Http\Controllers\Kiosk\KioskMasterRequestController;
use App\Http\Controllers\Kiosk\KioskOracleJobController;
use App\Http\Controllers\Kiosk\KioskReceiptHistoryController;
use App\Http\Controllers\Kiosk\KioskReceiptReprintController;
use App\Http\Controllers\Kiosk\KioskRequisitionPrintController;
use App\Http\Controllers\Kiosk\KioskSessionController;
use App\Http\Controllers\Labels\LabelRequestController;
use App\Http\Controllers\Labels\LabelRoomAdministrationController;
use App\Http\Controllers\Masters\ManualMasterRequestController;
use App\Http\Controllers\Masters\MasterActionRequestController;
use App\Http\Controllers\Masters\MasterPrintController;
use App\Http\Controllers\Masters\MasterReprintController;
use App\Http\Controllers\Masters\MasterRequestController;
use App\Http\Controllers\Masters\MasterReworkController;
use App\Http\Controllers\Oracle\OracleJobController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/', function () {
        return redirect()->route('login');
    });
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
    Route::get('/admin/login', [AuthController::class, 'showAdminLogin'])->name('admin.login');
    Route::post('/admin/login', [AuthController::class, 'adminLogin'])->name('admin.login.attempt');
});

Route::get('/kiosk/login', [KioskSessionController::class, 'create'])->name('kiosk.login');
Route::post('/kiosk/login', [KioskSessionController::class, 'store'])
    ->middleware('throttle:20,1')
    ->name('kiosk.login.attempt');
Route::get('/kiosk/register', [KioskSessionController::class, 'createRegistration'])->name('kiosk.register');
Route::post('/kiosk/register', [KioskSessionController::class, 'storeRegistration'])
    ->middleware('throttle:10,1')
    ->name('kiosk.register.store');
Route::post('/kiosk/logout', [KioskSessionController::class, 'destroy'])->name('kiosk.logout');

Route::prefix('sso/rating')->group(function () {
    Route::post('/exchange', [RatingSsoController::class, 'exchange'])->middleware(['throttle:rating-sso-exchange', AuthenticateRatingSsoClient::class]);
    Route::post('/status', [RatingSsoController::class, 'status'])->middleware(['throttle:rating-sso-status', AuthenticateRatingSsoClient::class]);
});

Route::middleware('kiosk.session')->prefix('kiosk')->name('kiosk.')->group(function () {
    Route::get('/', KioskDashboardController::class)->name('dashboard');
    Route::middleware('kiosk.option:receipts')->group(function () {
        Route::get('/receipts', KioskReceiptHistoryController::class)->name('receipts.index');
        Route::post('/receipts/{printJob}/reprint', [KioskReceiptReprintController::class, 'reprint'])->name('receipts.reprint');
    });
    Route::post('/receipts/{printJob}/confirm-reprint', [KioskReceiptReprintController::class, 'confirm'])->name('receipts.confirm_reprint');

    Route::middleware('kiosk.option:master')->group(function () {
        Route::get('/master-requests/lookup-job', [KioskMasterRequestController::class, 'lookup'])->name('master_requests.lookup_job');
        Route::get('/master-requests/create', [KioskMasterRequestController::class, 'create'])->name('master_requests.create');
        Route::post('/master-requests', [KioskMasterRequestController::class, 'store'])->name('master_requests.store');
        Route::get('/master-action-requests', [KioskMasterActionRequestController::class, 'index'])->name('master_action_requests.index');
        Route::get('/master-action-requests/po-destinations', [KioskMasterActionRequestController::class, 'lookupPoDestinations'])->name('master_action_requests.po_destinations');
        Route::get('/master-action-requests/create', [KioskMasterActionRequestController::class, 'create'])->name('master_action_requests.create');
        Route::post('/master-action-requests/rework/{master_request}', [KioskMasterActionRequestController::class, 'storeRework'])->name('master_action_requests.rework.store');
        Route::post('/master-action-requests', [KioskMasterActionRequestController::class, 'store'])->name('master_action_requests.store');
    });
    Route::post('/master-action-requests/{master_action_request}/requisition-label/claim', [KioskRequisitionPrintController::class, 'claimMasterAction'])->name('master_action_requests.requisition_label.claim');
    Route::post('/master-action-requests/{master_action_request}/requisition-label/confirm', [KioskRequisitionPrintController::class, 'confirmMasterAction'])->name('master_action_requests.requisition_label.confirm');
    Route::post('/master-action-requests/{master_action_request}/requisition-label/fail', [KioskRequisitionPrintController::class, 'failMasterAction'])->name('master_action_requests.requisition_label.fail');
    Route::post('/master-requests/{master_request}/requisition-label/claim', [KioskRequisitionPrintController::class, 'claimMaster'])->name('master_requests.requisition_label.claim');
    Route::post('/master-requests/{master_request}/requisition-label/confirm', [KioskRequisitionPrintController::class, 'confirmMaster'])->name('master_requests.requisition_label.confirm');
    Route::post('/master-requests/{master_request}/requisition-label/fail', [KioskRequisitionPrintController::class, 'failMaster'])->name('master_requests.requisition_label.fail');

    Route::middleware('kiosk.option:labels')->group(function () {
        Route::get('/label-requests/lookup-job', [KioskLabelRequestController::class, 'lookup'])->name('label_requests.lookup_job');
        Route::get('/label-requests/rework', [KioskLabelRequestController::class, 'rework'])->name('label_requests.rework');
        Route::get('/label-requests/rework/po-destinations', [KioskLabelRequestController::class, 'reworkPoDestinations'])->name('label_requests.rework.po_destinations');
        Route::get('/label-requests/rework/{source}', [KioskLabelRequestController::class, 'editRework'])->whereNumber('source')->name('label_requests.rework.edit');
        Route::post('/label-requests/rework/{source}', [KioskLabelRequestController::class, 'storeRework'])->whereNumber('source')->name('label_requests.rework.store');
        Route::get('/label-requests/create', [KioskLabelRequestController::class, 'createStandard'])->name('label_requests.create');
        Route::post('/label-requests', [KioskLabelRequestController::class, 'storeStandard'])->name('label_requests.store');
    });
    Route::post('/label-requests/{label_request}/requisition-label/claim', [KioskRequisitionPrintController::class, 'claim'])->name('label_requests.requisition_label.claim');
    Route::post('/label-requests/{label_request}/requisition-label/confirm', [KioskRequisitionPrintController::class, 'confirm'])->name('label_requests.requisition_label.confirm');
    Route::post('/label-requests/{label_request}/requisition-label/fail', [KioskRequisitionPrintController::class, 'fail'])->name('label_requests.requisition_label.fail');

    Route::middleware('kiosk.option:lpk')->group(function () {
        Route::get('/lpk-label-requests/lookup-job', [KioskLabelRequestController::class, 'lookup'])->name('lpk_label_requests.lookup_job');
        Route::get('/lpk-label-requests/rework', [KioskLabelRequestController::class, 'rework'])->name('lpk_label_requests.rework');
        Route::get('/lpk-label-requests/rework/po-destinations', [KioskLabelRequestController::class, 'reworkPoDestinations'])->name('lpk_label_requests.rework.po_destinations');
        Route::get('/lpk-label-requests/rework/{source}', [KioskLabelRequestController::class, 'editRework'])->whereNumber('source')->name('lpk_label_requests.rework.edit');
        Route::post('/lpk-label-requests/rework/{source}', [KioskLabelRequestController::class, 'storeRework'])->whereNumber('source')->name('lpk_label_requests.rework.store');
        Route::get('/lpk-label-requests/create', [KioskLabelRequestController::class, 'createLpk'])->name('lpk_label_requests.create');
        Route::post('/lpk-label-requests', [KioskLabelRequestController::class, 'storeLpk'])->name('lpk_label_requests.store');
    });

    Route::middleware('kiosk.option:dummy')->group(function () {
        Route::get('/dummy-requests/lookup-job', [KioskDummyRequestController::class, 'lookup'])->name('dummy_requests.lookup_job');
        Route::get('/dummy-requests/create', [KioskDummyRequestController::class, 'create'])->name('dummy_requests.create');
        Route::post('/dummy-requests', [KioskDummyRequestController::class, 'store'])->name('dummy_requests.store');
    });
    Route::post('/dummy-requests/{dummy_request}/requisition-label/claim', [KioskRequisitionPrintController::class, 'claimDummy'])->name('dummy_requests.requisition_label.claim');
    Route::post('/dummy-requests/{dummy_request}/requisition-label/confirm', [KioskRequisitionPrintController::class, 'confirmDummy'])->name('dummy_requests.requisition_label.confirm');
    Route::post('/dummy-requests/{dummy_request}/requisition-label/fail', [KioskRequisitionPrintController::class, 'failDummy'])->name('dummy_requests.requisition_label.fail');

    Route::middleware('kiosk.option:oracle')->group(function () {
        Route::get('/oracle-jobs', [KioskOracleJobController::class, 'index'])->name('oracle_jobs.index');
        Route::get('/oracle-jobs/lookup', [KioskOracleJobController::class, 'lookup'])->name('oracle_jobs.lookup');
    });
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/sso/rating/authorize', [RatingSsoController::class, 'authorize'])->middleware('throttle:rating-sso-authorize')->name('rating_sso.authorize');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    // Admin-only
    Route::middleware('role:admin')->prefix('admin')->group(function () {
        Route::get('/kiosk-options', [KioskOptionController::class, 'index'])->name('admin.kiosk_options.index');
        Route::put('/kiosk-options/{option}', [KioskOptionController::class, 'update'])->name('admin.kiosk_options.update');
        Route::get('/master-metrics', MasterMetricsController::class)->name('admin.master_metrics.index');

        Route::get('/admin', function () {
            return 'Admin Area';
        })->name('admin.home');

        Route::get('/production-lines', [ProductionLineController::class, 'index'])->name('production_lines.index');
        Route::get('/production-lines/create', [ProductionLineController::class, 'create'])->name('production_lines.create');
        Route::post('/production-lines', [ProductionLineController::class, 'store'])->name('production_lines.store');
        Route::get('/production-lines/{production_line}/edit', [ProductionLineController::class, 'edit'])->name('production_lines.edit');
        Route::put('/production-lines/{production_line}', [ProductionLineController::class, 'update'])->name('production_lines.update');
        Route::post('/production-lines/{production_line}/toggle', [ProductionLineController::class, 'toggle'])->name('production_lines.toggle');

        Route::get('/stock-locators', [StockLocatorController::class, 'index'])->name('stock_locators.index');
        Route::get('/stock-locators/create', [StockLocatorController::class, 'create'])->name('stock_locators.create');
        Route::post('/stock-locators', [StockLocatorController::class, 'store'])->name('stock_locators.store');
        Route::get('/stock-locators/{stock_locator}/edit', [StockLocatorController::class, 'edit'])->name('stock_locators.edit');
        Route::put('/stock-locators/{stock_locator}', [StockLocatorController::class, 'update'])->name('stock_locators.update');
        Route::post('/stock-locators/{stock_locator}/toggle', [StockLocatorController::class, 'toggle'])->name('stock_locators.toggle');

        Route::get('/master-assembly-classification-rules', [MasterAssemblyClassificationRuleController::class, 'index'])->name('admin.master_assembly_classification_rules.index');
        Route::get('/master-assembly-classification-rules/create', [MasterAssemblyClassificationRuleController::class, 'create'])->name('admin.master_assembly_classification_rules.create');
        Route::post('/master-assembly-classification-rules', [MasterAssemblyClassificationRuleController::class, 'store'])->name('admin.master_assembly_classification_rules.store');
        Route::get('/master-assembly-classification-rules/{assembly_rule}/edit', [MasterAssemblyClassificationRuleController::class, 'edit'])->name('admin.master_assembly_classification_rules.edit');
        Route::put('/master-assembly-classification-rules/{assembly_rule}', [MasterAssemblyClassificationRuleController::class, 'update'])->name('admin.master_assembly_classification_rules.update');
        Route::post('/master-assembly-classification-rules/{assembly_rule}/toggle', [MasterAssemblyClassificationRuleController::class, 'toggle'])->name('admin.master_assembly_classification_rules.toggle');

        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::post('/users/{user}/toggle', [UserController::class, 'toggle'])->name('users.toggle');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');

        Route::get('/label-skus', [LabelSkuController::class, 'index'])->name('label_skus.index');
        Route::get('/label-skus/create', [LabelSkuController::class, 'create'])->name('label_skus.create');
        Route::post('/label-skus', [LabelSkuController::class, 'store'])->name('label_skus.store');
        Route::get('/label-skus/{label_sku}/edit', [LabelSkuController::class, 'edit'])->name('label_skus.edit');
        Route::put('/label-skus/{label_sku}', [LabelSkuController::class, 'update'])->name('label_skus.update');
        Route::post('/label-skus/{label_sku}/toggle', [LabelSkuController::class, 'toggle'])->name('label_skus.toggle');

        Route::get('/sku-serial-formats', [SkuSerialFormatController::class, 'index'])->name('sku_serial_formats.index');
        Route::get('/sku-serial-formats/create', [SkuSerialFormatController::class, 'create'])->name('sku_serial_formats.create');
        Route::get('/sku-serial-formats/create/ul', [SkuSerialFormatController::class, 'createUl'])->name('sku_serial_formats.create_ul');
        Route::get('/sku-serial-formats/create/emea', [SkuSerialFormatController::class, 'createEmea'])->name('sku_serial_formats.create_emea');
        Route::get('/sku-serial-formats/create/anz', [SkuSerialFormatController::class, 'createAnz'])->name('sku_serial_formats.create_anz');
        Route::post('/sku-serial-formats', [SkuSerialFormatController::class, 'store'])->name('sku_serial_formats.store');
        Route::get('/sku-serial-formats/{sku_serial_format}/edit', [SkuSerialFormatController::class, 'edit'])->name('sku_serial_formats.edit');
        Route::put('/sku-serial-formats/{sku_serial_format}', [SkuSerialFormatController::class, 'update'])->name('sku_serial_formats.update');
        Route::post('/sku-serial-formats/{sku_serial_format}/toggle', [SkuSerialFormatController::class, 'toggle'])->name('sku_serial_formats.toggle');

        Route::get('/sku-template-configurations', [SkuTemplateConfigurationController::class, 'index'])->name('admin.sku_template_configurations.index');
        Route::get('/sku-template-configurations/create', [SkuTemplateConfigurationController::class, 'create'])->name('admin.sku_template_configurations.create');
        Route::get('/sku-template-configurations/create/{standard}', [SkuTemplateConfigurationController::class, 'createByStandard'])
            ->whereIn('standard', ['UL', 'EMEA', 'ANZ'])
            ->name('admin.sku_template_configurations.create_by_standard');
        Route::post('/sku-template-configurations', [SkuTemplateConfigurationController::class, 'store'])->name('admin.sku_template_configurations.store');
        Route::get('/sku-template-configurations/{configuration}/edit', [SkuTemplateConfigurationController::class, 'edit'])->name('admin.sku_template_configurations.edit');
        Route::put('/sku-template-configurations/{configuration}', [SkuTemplateConfigurationController::class, 'update'])->name('admin.sku_template_configurations.update');
        Route::post('/sku-template-configurations/{configuration}/toggle', [SkuTemplateConfigurationController::class, 'toggle'])->name('admin.sku_template_configurations.toggle');

        Route::get('/dummy-qr-templates', [DummyQrTemplateController::class, 'index'])->name('admin.dummy_qr_templates.index');
        Route::get('/dummy-qr-templates/create', [DummyQrTemplateController::class, 'create'])->name('admin.dummy_qr_templates.create');
        Route::post('/dummy-qr-templates', [DummyQrTemplateController::class, 'store'])->name('admin.dummy_qr_templates.store');
        Route::get('/dummy-qr-templates/{dummy_qr_template}/edit', [DummyQrTemplateController::class, 'edit'])->name('admin.dummy_qr_templates.edit');
        Route::put('/dummy-qr-templates/{dummy_qr_template}', [DummyQrTemplateController::class, 'update'])->name('admin.dummy_qr_templates.update');
        Route::post('/dummy-qr-templates/{dummy_qr_template}/toggle', [DummyQrTemplateController::class, 'toggle'])->name('admin.dummy_qr_templates.toggle');

        Route::get('/master-model-mappings', [MasterModelMappingController::class, 'types'])->name('master_model_mappings.types');

        Route::prefix('master-model-mappings/{type}')->whereIn('type', ['assembly', 'assembly_packaging', 'batteries_assembly', 'motors_molding'])->group(function () {
            Route::get('/', [MasterModelMappingController::class, 'index'])->name('master_model_mappings.index');
            Route::get('/create', [MasterModelMappingController::class, 'create'])->name('master_model_mappings.create');
            Route::post('/', [MasterModelMappingController::class, 'store'])->name('master_model_mappings.store');
            Route::get('/{master_model_mapping}/edit', [MasterModelMappingController::class, 'edit'])->name('master_model_mappings.edit');
            Route::put('/{master_model_mapping}', [MasterModelMappingController::class, 'update'])->name('master_model_mappings.update');
            Route::post('/{master_model_mapping}/toggle', [MasterModelMappingController::class, 'toggle'])->name('master_model_mappings.toggle');
            Route::post('/import', [MasterModelMappingController::class, 'import'])->name('master_model_mappings.import');
        });

        Route::get('/rating-assembly-mappings', [RatingAssemblyMappingController::class, 'index'])->name('rating_assembly_mappings.index');
        Route::get('/rating-assembly-mappings/create', [RatingAssemblyMappingController::class, 'create'])->name('rating_assembly_mappings.create');
        Route::post('/rating-assembly-mappings', [RatingAssemblyMappingController::class, 'store'])->name('rating_assembly_mappings.store');
        Route::get('/rating-assembly-mappings/{rating_assembly_mapping}/edit', [RatingAssemblyMappingController::class, 'edit'])->name('rating_assembly_mappings.edit');
        Route::put('/rating-assembly-mappings/{rating_assembly_mapping}', [RatingAssemblyMappingController::class, 'update'])->name('rating_assembly_mappings.update');
        Route::post('/rating-assembly-mappings/{rating_assembly_mapping}/toggle', [RatingAssemblyMappingController::class, 'toggle'])->name('rating_assembly_mappings.toggle');
        Route::post('/rating-assembly-mappings/import', [RatingAssemblyMappingController::class, 'import'])->name('rating_assembly_mappings.import');

    });

    // Label Room-only (operación)
    Route::middleware('role:label_room')->group(function () {
        Route::get('/label-room', function () {
            return 'Label Room Area';
        })->name('labelroom.home');

        Route::middleware('module_access:master')->group(function () {
            Route::get('/master-action-requests', [MasterActionRequestController::class, 'index'])->name('master_action_requests.index');
            Route::get('/master-action-requests/{master_action_request}/rework', [MasterActionRequestController::class, 'createRework'])->name('master_action_requests.rework.create');
            Route::post('/master-action-requests/{master_action_request}/rework', [MasterActionRequestController::class, 'storeRework'])->name('master_action_requests.rework.store');
            Route::get('/master-action-requests/{master_action_request}', [MasterActionRequestController::class, 'show'])->name('master_action_requests.show');
            Route::post('/master-action-requests/{master_action_request}/approve', [MasterActionRequestController::class, 'approve'])->name('master_action_requests.approve');
            Route::post('/master-action-requests/{master_action_request}/print', [MasterActionRequestController::class, 'printReprint'])->name('master_action_requests.print');
            Route::post('/master-action-requests/{master_action_request}/reject', [MasterActionRequestController::class, 'reject'])->name('master_action_requests.reject');
            Route::get('/master-requests', [MasterRequestController::class, 'index'])->name('master_requests.index');
            Route::get('/master-requests/create', [MasterRequestController::class, 'create'])->name('master_requests.create');
            Route::post('/master-requests', [MasterRequestController::class, 'store'])->name('master_requests.store');
            Route::middleware('module_access:master_manual')->group(function () {
                Route::get('/manual-master-requests/create', [ManualMasterRequestController::class, 'create'])->name('manual_master_requests.create');
                Route::post('/manual-master-requests', [ManualMasterRequestController::class, 'store'])->name('manual_master_requests.store');
            });
            Route::get('/master-requests/{id}', [MasterRequestController::class, 'show'])->name('master_requests.show');
            Route::post('/master-requests/{master_request}/cancel', [MasterRequestController::class, 'cancel'])->name('master_requests.cancel');

            Route::get('/master-requests/{master_request}/print', [MasterPrintController::class, 'create'])->name('master_requests.print.create');
            Route::post('/master-requests/{master_request}/print', [MasterPrintController::class, 'store'])->name('master_requests.print.store');
            Route::post('/master-requests/{master_request}/print-pending', [MasterPrintController::class, 'printPending'])->name('master_requests.print.pending');
            Route::get('/master-requests/{master_request}/reprints', [MasterReprintController::class, 'index'])->name('master_requests.reprints.index');
            Route::get('/master-reprints', [MasterReprintController::class, 'search'])->name('master_reprints.search');
            Route::get('/master-reprints/{master_request}/rework', [MasterReworkController::class, 'create'])->name('master_reworks.create');
            Route::post('/master-reprints/{master_request}/rework', [MasterReworkController::class, 'store'])->name('master_reworks.store');
            Route::get('/master-reworks/{master_request}', [MasterReworkController::class, 'show'])->name('master_reworks.show');
            Route::post('/master-reworks/{master_request}/print', [MasterReworkController::class, 'print'])->name('master_reworks.print');
            Route::get('/master-print-batches/{batch}/print', [MasterPrintController::class, 'print'])->name('master_print_batches.print');
            Route::post('/master-print-batches/{batch}/confirm', [MasterPrintController::class, 'confirm'])->name('master_print_batches.confirm');
        });
        Route::middleware('module_access:dummy')->group(function () {
            Route::get('/dummy-requests/lookup-job', [DummyRequestController::class, 'lookup'])->name('dummy_requests.lookup_job');
            Route::get('/dummy-requests', [DummyRequestController::class, 'index'])->name('dummy_requests.index');
            Route::get('/dummy-requests/create', [DummyRequestController::class, 'create'])->name('dummy_requests.create');
            Route::post('/dummy-requests', [DummyRequestController::class, 'store'])->name('dummy_requests.store');
            Route::get('/dummy-requests/{id}', [DummyRequestController::class, 'show'])->name('dummy_requests.show');
            Route::post('/dummy-requests/{dummy_request}/cancel', [DummyRequestController::class, 'cancel'])->name('dummy_requests.cancel');
            Route::post('/dummy-requests/{dummy_request}/complete', [DummyRequestController::class, 'complete'])->name('dummy_requests.complete');

            Route::get('/dummy-requests/{dummy_request}/print', [DummyPrintController::class, 'create'])->name('dummy_requests.print.create');
            Route::post('/dummy-requests/{dummy_request}/print', [DummyPrintController::class, 'store'])->name('dummy_requests.print.store');
            Route::get('/dummy-requests/{dummy_request}/print-batches/{batch}/print', [DummyPrintController::class, 'print'])->name('dummy_requests.print_batches.print');
            Route::post('/dummy-requests/{dummy_request}/print-batches/{batch}/confirm', [DummyPrintController::class, 'confirm'])->name('dummy_requests.print_batches.confirm');

            Route::get('/dummy-reprints', [DummyReprintController::class, 'search'])->name('dummy_reprints.search');
            Route::get('/dummy-reprints/{dummy_request}', [DummyReprintController::class, 'show'])->name('dummy_reprints.show');
            Route::post('/dummy-reprints/{dummy_request}/reprint', [DummyReprintController::class, 'store'])->name('dummy_reprints.store');
        });

        Route::middleware('module_access:labels')->group(function () {
            Route::get('/label-requests/weeks', [LabelRoomAdministrationController::class, 'weeks'])->name('label_requests.weeks');
            Route::get('/label-requests/weeks/register', [LabelRoomAdministrationController::class, 'registerPeriod'])->name('label_requests.weeks.register');
            Route::get('/label-requests/weeks/status', [LabelRoomAdministrationController::class, 'periodStatus'])->name('label_requests.weeks.status');
            Route::post('/label-requests/weeks/initialize', [LabelRoomAdministrationController::class, 'initializeWeek'])->name('label_requests.weeks.initialize');
            Route::get('/label-requests/jobs', [LabelRoomAdministrationController::class, 'jobs'])->name('label_requests.jobs');
            Route::get('/label-requests/{label_request}/review', [LabelRoomAdministrationController::class, 'review'])->name('label_requests.review');
            Route::get('/label-requests/{label_request}/preview', [LabelRoomAdministrationController::class, 'previewRedirect'])->name('label_requests.preview.redirect');
            Route::post('/label-requests/{label_request}/preview', [LabelRoomAdministrationController::class, 'preview'])->name('label_requests.preview');
            Route::post('/label-requests/{label_request}/release', [LabelRoomAdministrationController::class, 'release'])->name('label_requests.release');
            Route::post('/label-requests/{label_request}/classification', [LabelRoomAdministrationController::class, 'classify'])->name('label_requests.classify');
            Route::post('/label-requests/{label_request}/tasks/{task}/assign', [LabelRoomAdministrationController::class, 'assign'])->name('label_requests.tasks.assign');
            Route::post('/label-requests/{label_request}/tasks/{task}/complete', [LabelRoomAdministrationController::class, 'complete'])->name('label_requests.tasks.complete');
            Route::get('/label-requests', [LabelRequestController::class, 'index'])->name('label_requests.index');
            Route::get('/label-requests/{id}', [LabelRequestController::class, 'show'])->whereNumber('id')->name('label_requests.show');
            Route::get('/label-requests/{label_request}/requisition-sheet', [LabelRequestController::class, 'requisitionSheet'])->name('label_requests.requisition_sheet');
            Route::post('/label-requests/{label_request}/start-preparation', [LabelRequestController::class, 'startPreparation'])->name('label_requests.start_preparation');
            Route::post('/label-requests/{label_request}/ready-for-delivery', [LabelRequestController::class, 'readyForDelivery'])->name('label_requests.ready_for_delivery');
            Route::post('/label-requests/{label_request}/cancel', [LabelRequestController::class, 'cancel'])->name('label_requests.cancel');
            Route::post('/label-requests/{label_request}/deliver', [LabelRequestController::class, 'deliver'])->name('label_requests.deliver');
        });

        Route::middleware('module_access:master')->group(function () {
            Route::get('/oracle/lookup-job', [MasterRequestController::class, 'lookup'])->name('oracle.lookup_job');
        });

    });

    Route::middleware(['role_any:admin,label_room', 'module_access:oracle'])->group(function () {
        Route::get('/oracle-jobs', [OracleJobController::class, 'index'])->name('oracle_jobs.index');
        Route::get('/oracle-jobs/import', [OracleJobController::class, 'importView'])->name('oracle_jobs.import_view');
        Route::post('/oracle-jobs/import', [OracleJobController::class, 'import'])->name('oracle_jobs.import');
    });

});
