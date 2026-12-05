<?php

use App\Http\Controllers\Modules\Acl\ApprovalPolicyController;
use App\Http\Controllers\Modules\Acl\AuditLogController;
use App\Http\Controllers\Modules\Acl\RoleController;
use App\Http\Controllers\Modules\Acl\UserController;
use App\Http\Controllers\Modules\Inventory\SerialNumberController;
use App\Http\Controllers\Modules\Inventory\StockAdjustmentController;
use App\Http\Controllers\Modules\Inventory\StockLedgerController;
use App\Http\Controllers\Modules\Inventory\StockOperationController;
use App\Http\Controllers\Modules\Inventory\StockSummaryController;
use App\Http\Controllers\Modules\Inventory\WarehouseController;
use App\Http\Controllers\Modules\Item\BrandController;
use App\Http\Controllers\Modules\Item\CategoryController;
use App\Http\Controllers\Modules\Item\AttributeSetController;
use App\Http\Controllers\Modules\Item\ItemController;
use App\Http\Controllers\Modules\Item\ItemReviewController;
use App\Http\Controllers\Modules\Item\QualityDashboardController;
use App\Http\Controllers\Modules\Item\QualityIssueController;
use App\Http\Controllers\Modules\Item\QualityRuleController;
use App\Http\Controllers\Modules\Item\SpecificationTemplateController;
use App\Http\Controllers\Modules\Item\UnitController;
use App\Http\Controllers\Modules\Customer\CustomerController;
use App\Http\Controllers\Modules\Customer\CustomerTypeController;
use App\Http\Controllers\Modules\Pos\CounterController;
use App\Http\Controllers\Modules\Pos\EndOfDayController;
use App\Http\Controllers\Modules\Pos\OutletController;
use App\Http\Controllers\Modules\Pos\SessionController;
use App\Http\Controllers\Modules\Pos\TerminalController;
use App\Http\Controllers\Modules\Purchase\GoodsReceiptController;
use App\Http\Controllers\Modules\Purchase\PurchaseOrderController;
use App\Http\Controllers\Modules\Purchase\RequisitionController;
use App\Http\Controllers\Modules\Purchase\SupplierController;
use App\Http\Controllers\Modules\Sale\InvoiceController;
use App\Http\Controllers\Modules\Sale\SaleReturnController;
use Illuminate\Support\Facades\Route;

/*
 | Every route names the permission it needs; the `permission` middleware enforces it on the server.
 | Permission slugs come from App\Support\ModuleRegistry (module.screen.action).
 */
Route::middleware(['auth'])->prefix('modules')->group(function () {

    // ── ACL ────────────────────────────────────────────────────────────────
    Route::prefix('acl')->name('acl.')->group(function () {
        Route::get('role-management', [RoleController::class, 'index'])->middleware('permission:acl.role-management.view')->name('roles.index');
        Route::get('role-management/create', [RoleController::class, 'create'])->middleware('permission:acl.role-management.create')->name('roles.create');
        Route::post('role-management', [RoleController::class, 'store'])->middleware('permission:acl.role-management.create')->name('roles.store');
        Route::get('role-management/{role}/edit', [RoleController::class, 'edit'])->middleware('permission:acl.role-management.update')->name('roles.edit');
        Route::put('role-management/{role}', [RoleController::class, 'update'])->middleware('permission:acl.role-management.update')->name('roles.update');
        Route::delete('role-management/{role}', [RoleController::class, 'destroy'])->middleware('permission:acl.role-management.delete')->name('roles.destroy');

        Route::get('user-management', [UserController::class, 'index'])->middleware('permission:acl.user-management.view')->name('users.index');
        Route::post('user-management', [UserController::class, 'store'])->middleware('permission:acl.user-management.create')->name('users.store');
        Route::put('user-management/{user}', [UserController::class, 'update'])->middleware('permission:acl.user-management.update')->name('users.update');
        Route::delete('user-management/{user}', [UserController::class, 'destroy'])->middleware('permission:acl.user-management.delete')->name('users.destroy');

        Route::get('approval-policies', [ApprovalPolicyController::class, 'index'])->middleware('permission:acl.approval-policies.view')->name('policies.index');
        Route::put('approval-policies/{policy}', [ApprovalPolicyController::class, 'update'])->middleware('permission:acl.approval-policies.update')->name('policies.update');

        Route::get('audit-logs', [AuditLogController::class, 'index'])->middleware('permission:acl.audit-logs.view')->name('audit.index');
    });

    // ── Item ───────────────────────────────────────────────────────────────
    Route::prefix('item')->name('item.')->group(function () {
        Route::get('brand', [BrandController::class, 'index'])->middleware('permission:item.brand.view')->name('brands.index');
        Route::post('brand', [BrandController::class, 'store'])->middleware('permission:item.brand.create')->name('brands.store');
        Route::put('brand/{brand}', [BrandController::class, 'update'])->middleware('permission:item.brand.update')->name('brands.update');
        Route::delete('brand/{brand}', [BrandController::class, 'destroy'])->middleware('permission:item.brand.delete')->name('brands.destroy');

        Route::get('category', [CategoryController::class, 'index'])->middleware('permission:item.category.view')->name('categories.index');
        Route::post('category', [CategoryController::class, 'store'])->middleware('permission:item.category.create')->name('categories.store');
        Route::put('category/{category}', [CategoryController::class, 'update'])->middleware('permission:item.category.update')->name('categories.update');
        Route::delete('category/{category}', [CategoryController::class, 'destroy'])->middleware('permission:item.category.delete')->name('categories.destroy');

        Route::get('units', [UnitController::class, 'index'])->middleware('permission:item.units.view')->name('units.index');
        Route::post('units', [UnitController::class, 'store'])->middleware('permission:item.units.create')->name('units.store');
        Route::put('units/{unit}', [UnitController::class, 'update'])->middleware('permission:item.units.update')->name('units.update');
        Route::delete('units/{unit}', [UnitController::class, 'destroy'])->middleware('permission:item.units.delete')->name('units.destroy');

        Route::get('attribute-sets', [AttributeSetController::class, 'index'])->middleware('permission:item.attribute-sets.view')->name('attribute-sets.index');
        Route::post('attribute-sets', [AttributeSetController::class, 'store'])->middleware('permission:item.attribute-sets.create')->name('attribute-sets.store');
        Route::put('attribute-sets/{attributeSet}', [AttributeSetController::class, 'update'])->middleware('permission:item.attribute-sets.update')->name('attribute-sets.update');
        Route::delete('attribute-sets/{attributeSet}', [AttributeSetController::class, 'destroy'])->middleware('permission:item.attribute-sets.delete')->name('attribute-sets.destroy');

        Route::get('specification-templates', [SpecificationTemplateController::class, 'index'])->middleware('permission:item.specification-templates.view')->name('specification-templates.index');
        Route::post('specification-templates', [SpecificationTemplateController::class, 'store'])->middleware('permission:item.specification-templates.create')->name('specification-templates.store');
        Route::put('specification-templates/{specificationTemplate}', [SpecificationTemplateController::class, 'update'])->middleware('permission:item.specification-templates.update')->name('specification-templates.update');
        Route::delete('specification-templates/{specificationTemplate}', [SpecificationTemplateController::class, 'destroy'])->middleware('permission:item.specification-templates.delete')->name('specification-templates.destroy');

        Route::get('items', [ItemController::class, 'index'])->middleware('permission:item.items.view')->name('items.index');
        Route::get('items/create', [ItemController::class, 'create'])->middleware('permission:item.items.create')->name('items.create');
        Route::post('items', [ItemController::class, 'store'])->middleware('permission:item.items.create')->name('items.store');
        Route::get('items/{item}/edit', [ItemController::class, 'edit'])->middleware('permission:item.items.update')->name('items.edit');
        Route::put('items/{item}', [ItemController::class, 'update'])->middleware('permission:item.items.update')->name('items.update');
        Route::delete('items/{item}', [ItemController::class, 'destroy'])->middleware('permission:item.items.delete')->name('items.destroy');
        Route::get('items/{item}', [ItemController::class, 'show'])->middleware('permission:item.items.view')->name('items.show');
        Route::post('items/{item}/images', [ItemController::class, 'storeImages'])->middleware('permission:item.items.update')->name('items.images.store');
        Route::put('items/{item}/images/{image}', [ItemController::class, 'updateImage'])->middleware('permission:item.items.update')->name('items.images.update');
        Route::delete('items/{item}/images/{image}', [ItemController::class, 'destroyImage'])->middleware('permission:item.items.update')->name('items.images.destroy');

        // Review workflow and publish gate
        Route::post('items/{item}/review/submit', [ItemReviewController::class, 'submit'])->middleware('permission:item.items.update')->name('items.review.submit');
        Route::post('items/{item}/review/publish-direct', [ItemReviewController::class, 'publishDirect'])->middleware('permission:item.items.publish-direct')->name('items.review.publish-direct');
        Route::post('items/{item}/review/approve', [ItemReviewController::class, 'approve'])->middleware('permission:item.items.approve')->name('items.review.approve');
        Route::post('items/{item}/review/request-changes', [ItemReviewController::class, 'requestChanges'])->middleware('permission:item.items.approve')->name('items.review.request-changes');
        Route::post('items/{item}/publish', [ItemReviewController::class, 'publish'])->middleware('permission:item.items.update')->name('items.publish');
        Route::post('items/{item}/unpublish', [ItemReviewController::class, 'unpublish'])->middleware('permission:item.items.update')->name('items.unpublish');

        Route::post('items/{item}/price-changes/{change}/approve', [ItemReviewController::class, 'approvePrice'])->middleware('permission:item.items.approve')->name('items.price-changes.approve');
        Route::post('items/{item}/price-changes/{change}/reject', [ItemReviewController::class, 'rejectPrice'])->middleware('permission:item.items.approve')->name('items.price-changes.reject');

        // Item Quality (CQARS port)
        Route::get('quality-dashboard', [QualityDashboardController::class, 'index'])->middleware('permission:item.quality-dashboard.view')->name('quality-dashboard.index');
        Route::get('quality-dashboard/export/{type}', [QualityDashboardController::class, 'export'])->middleware('permission:item.quality-dashboard.export')->name('quality-dashboard.export');
        Route::get('quality-rules', [QualityRuleController::class, 'index'])->middleware('permission:item.quality-rules.view')->name('quality-rules.index');
        Route::post('quality-rules', [QualityRuleController::class, 'store'])->middleware('permission:item.quality-rules.create')->name('quality-rules.store');
        Route::post('quality-rules/run', [QualityRuleController::class, 'run'])->middleware('permission:item.quality-rules.run')->name('quality-rules.run');
        Route::put('quality-rules/{qualityRule}', [QualityRuleController::class, 'update'])->middleware('permission:item.quality-rules.update')->name('quality-rules.update');
        Route::delete('quality-rules/{qualityRule}', [QualityRuleController::class, 'destroy'])->middleware('permission:item.quality-rules.delete')->name('quality-rules.destroy');

        Route::get('quality-issues', [QualityIssueController::class, 'index'])->middleware('permission:item.quality-issues.view')->name('quality-issues.index');
        Route::middleware('permission:item.quality-issues.update')->group(function () {
            Route::post('quality-issues/{issue}/assign', [QualityIssueController::class, 'assign'])->name('quality-issues.assign');
            Route::post('quality-issues/{issue}/resolve', [QualityIssueController::class, 'resolve'])->name('quality-issues.resolve');
            Route::post('quality-issues/{issue}/dismiss', [QualityIssueController::class, 'dismiss'])->name('quality-issues.dismiss');
            Route::post('quality-issues/{issue}/reopen', [QualityIssueController::class, 'reopen'])->name('quality-issues.reopen');
            Route::post('quality-issues/{issue}/recheck', [QualityIssueController::class, 'recheck'])->name('quality-issues.recheck');
        });
    });

    // ── Inventory ──────────────────────────────────────────────────────────
    Route::prefix('inventory')->name('inventory.')->group(function () {
        Route::get('stock-summary', [StockSummaryController::class, 'index'])->middleware('permission:inventory.stock-summary.view')->name('summary.index');

        Route::get('warehouses', [WarehouseController::class, 'index'])->middleware('permission:inventory.warehouses.view')->name('warehouses.index');
        Route::post('warehouses', [WarehouseController::class, 'store'])->middleware('permission:inventory.warehouses.create')->name('warehouses.store');
        Route::put('warehouses/{warehouse}', [WarehouseController::class, 'update'])->middleware('permission:inventory.warehouses.update')->name('warehouses.update');
        Route::delete('warehouses/{warehouse}', [WarehouseController::class, 'destroy'])->middleware('permission:inventory.warehouses.delete')->name('warehouses.destroy');

        Route::get('stock-adjustments', [StockAdjustmentController::class, 'index'])->middleware('permission:inventory.stock-adjustments.view')->name('adjustments.index');
        Route::get('stock-adjustments/create', [StockAdjustmentController::class, 'create'])->middleware('permission:inventory.stock-adjustments.create')->name('adjustments.create');
        Route::post('stock-adjustments', [StockAdjustmentController::class, 'store'])->middleware('permission:inventory.stock-adjustments.create')->name('adjustments.store');

        Route::get('stock-operations', [StockOperationController::class, 'index'])->middleware('permission:inventory.stock-operations.view')->name('operations.index');
        Route::get('stock-operations/create', [StockOperationController::class, 'create'])->middleware('permission:inventory.stock-operations.create')->name('operations.create');
        Route::post('stock-operations', [StockOperationController::class, 'store'])->middleware('permission:inventory.stock-operations.create')->name('operations.store');
        Route::get('stock-operations/{movement}', [StockOperationController::class, 'show'])->middleware('permission:inventory.stock-operations.view')->name('operations.show');
        Route::post('stock-operations/{movement}/approve', [StockOperationController::class, 'approve'])->middleware('permission:inventory.stock-operations.approve')->name('operations.approve');
        Route::post('stock-operations/{movement}/ship', [StockOperationController::class, 'ship'])->middleware('permission:inventory.stock-operations.ship')->name('operations.ship');
        Route::post('stock-operations/{movement}/receive', [StockOperationController::class, 'receive'])->middleware('permission:inventory.stock-operations.receive')->name('operations.receive');
        Route::post('stock-operations/{movement}/cancel', [StockOperationController::class, 'cancel'])->middleware('permission:inventory.stock-operations.cancel')->name('operations.cancel');

        Route::get('stock-ledger', [StockLedgerController::class, 'index'])->middleware('permission:inventory.stock-ledger.view')->name('ledger.index');

        Route::get('serial-numbers', [SerialNumberController::class, 'index'])->middleware('permission:inventory.serial-numbers.view')->name('serials.index');
        Route::post('serial-numbers', [SerialNumberController::class, 'store'])->middleware('permission:inventory.serial-numbers.create')->name('serials.store');
        Route::put('serial-numbers/{serial}', [SerialNumberController::class, 'update'])->middleware('permission:inventory.serial-numbers.update')->name('serials.update');
        Route::delete('serial-numbers/{serial}', [SerialNumberController::class, 'destroy'])->middleware('permission:inventory.serial-numbers.delete')->name('serials.destroy');
    });

    // ── Customer ───────────────────────────────────────────────────────────
    Route::prefix('customer')->name('customer.')->group(function () {
        Route::get('customers', [CustomerController::class, 'index'])->middleware('permission:customer.customers.view')->name('customers.index');
        Route::post('customers', [CustomerController::class, 'store'])->middleware('permission:customer.customers.create')->name('customers.store');
        Route::get('customers/{customer}', [CustomerController::class, 'show'])->middleware('permission:customer.customers.view')->name('customers.show');
        Route::put('customers/{customer}', [CustomerController::class, 'update'])->middleware('permission:customer.customers.update')->name('customers.update');
        Route::delete('customers/{customer}', [CustomerController::class, 'destroy'])->middleware('permission:customer.customers.delete')->name('customers.destroy');
        Route::get('customer-types', [CustomerTypeController::class, 'index'])->middleware('permission:customer.customer-types.view')->name('types.index');
        Route::post('customer-types', [CustomerTypeController::class, 'store'])->middleware('permission:customer.customer-types.create')->name('types.store');
        Route::put('customer-types/{type}', [CustomerTypeController::class, 'update'])->middleware('permission:customer.customer-types.update')->name('types.update');
        Route::delete('customer-types/{type}', [CustomerTypeController::class, 'destroy'])->middleware('permission:customer.customer-types.delete')->name('types.destroy');
    });

    // ── Sale ───────────────────────────────────────────────────────────────
    Route::prefix('sale')->name('sale.')->group(function () {
        Route::get('direct-invoices', [InvoiceController::class, 'index'])->middleware('permission:sale.direct-invoices.view')->name('invoices.index');
        Route::get('direct-invoices/create', [InvoiceController::class, 'create'])->middleware('permission:sale.direct-invoices.create')->name('invoices.create');
        Route::post('direct-invoices', [InvoiceController::class, 'store'])->middleware('permission:sale.direct-invoices.create')->name('invoices.store');
        Route::get('direct-invoices/{invoice}', [InvoiceController::class, 'show'])->middleware('permission:sale.direct-invoices.view')->name('invoices.show');
        Route::post('direct-invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->middleware('permission:sale.direct-invoices.cancel')->name('invoices.cancel');
        Route::get('returns', [SaleReturnController::class, 'index'])->middleware('permission:sale.returns.view')->name('returns.index');
        Route::get('returns/create', [SaleReturnController::class, 'create'])->middleware('permission:sale.returns.create')->name('returns.create');
        Route::post('returns', [SaleReturnController::class, 'store'])->middleware('permission:sale.returns.create')->name('returns.store');
        Route::post('returns/{return}/approve', [SaleReturnController::class, 'approve'])->middleware('permission:sale.returns.approve')->name('returns.approve');
        Route::post('returns/{return}/reject', [SaleReturnController::class, 'reject'])->middleware('permission:sale.returns.reject')->name('returns.reject');
    });

    // ── Purchase ───────────────────────────────────────────────────────────
    Route::prefix('purchase')->name('purchase.')->group(function () {
        Route::get('suppliers', [SupplierController::class, 'index'])->middleware('permission:purchase.suppliers.view')->name('suppliers.index');
        Route::post('suppliers', [SupplierController::class, 'store'])->middleware('permission:purchase.suppliers.create')->name('suppliers.store');
        Route::put('suppliers/{supplier}', [SupplierController::class, 'update'])->middleware('permission:purchase.suppliers.update')->name('suppliers.update');
        Route::delete('suppliers/{supplier}', [SupplierController::class, 'destroy'])->middleware('permission:purchase.suppliers.delete')->name('suppliers.destroy');
        Route::get('requisitions', [RequisitionController::class, 'index'])->middleware('permission:purchase.requisitions.view')->name('requisitions.index');
        Route::get('requisitions/create', [RequisitionController::class, 'create'])->middleware('permission:purchase.requisitions.create')->name('requisitions.create');
        Route::post('requisitions', [RequisitionController::class, 'store'])->middleware('permission:purchase.requisitions.create')->name('requisitions.store');
        Route::post('requisitions/{requisition}/approve', [RequisitionController::class, 'approve'])->middleware('permission:purchase.requisitions.approve')->name('requisitions.approve');
        Route::post('requisitions/{requisition}/reject', [RequisitionController::class, 'reject'])->middleware('permission:purchase.requisitions.reject')->name('requisitions.reject');
        Route::get('orders', [PurchaseOrderController::class, 'index'])->middleware('permission:purchase.orders.view')->name('orders.index');
        Route::get('orders/create', [PurchaseOrderController::class, 'create'])->middleware('permission:purchase.orders.create')->name('orders.create');
        Route::post('orders', [PurchaseOrderController::class, 'store'])->middleware('permission:purchase.orders.create')->name('orders.store');
        Route::get('orders/{order}', [PurchaseOrderController::class, 'show'])->middleware('permission:purchase.orders.view')->name('orders.show');
        Route::post('orders/{order}/approve', [PurchaseOrderController::class, 'approve'])->middleware('permission:purchase.orders.approve')->name('orders.approve');
        Route::post('orders/{order}/cancel', [PurchaseOrderController::class, 'cancel'])->middleware('permission:purchase.orders.cancel')->name('orders.cancel');
        Route::post('orders/{order}/receive', [PurchaseOrderController::class, 'receive'])->middleware('permission:purchase.orders.receive')->name('orders.receive');
        Route::get('receipts', [GoodsReceiptController::class, 'index'])->middleware('permission:purchase.receipts.view')->name('receipts.index');
    });

    // ── POS ────────────────────────────────────────────────────────────────
    Route::prefix('pos')->name('pos.')->group(function () {
        Route::get('outlets', [OutletController::class, 'index'])->middleware('permission:pos.outlets.view')->name('outlets.index');
        Route::post('outlets', [OutletController::class, 'store'])->middleware('permission:pos.outlets.create')->name('outlets.store');
        Route::put('outlets/{outlet}', [OutletController::class, 'update'])->middleware('permission:pos.outlets.update')->name('outlets.update');
        Route::delete('outlets/{outlet}', [OutletController::class, 'destroy'])->middleware('permission:pos.outlets.delete')->name('outlets.destroy');
        Route::get('counters', [CounterController::class, 'index'])->middleware('permission:pos.counters.view')->name('counters.index');
        Route::post('counters', [CounterController::class, 'store'])->middleware('permission:pos.counters.create')->name('counters.store');
        Route::put('counters/{counter}', [CounterController::class, 'update'])->middleware('permission:pos.counters.update')->name('counters.update');
        Route::delete('counters/{counter}', [CounterController::class, 'destroy'])->middleware('permission:pos.counters.delete')->name('counters.destroy');
        Route::get('sessions', [SessionController::class, 'index'])->middleware('permission:pos.sessions.view')->name('sessions.index');
        Route::post('sessions', [SessionController::class, 'store'])->middleware('permission:pos.sessions.create')->name('sessions.store');
        Route::post('sessions/{session}/close', [SessionController::class, 'close'])->middleware('permission:pos.sessions.close')->name('sessions.close');
        Route::get('terminal', [TerminalController::class, 'show'])->middleware('permission:pos.terminal.view')->name('terminal');
        Route::post('terminal', [TerminalController::class, 'checkout'])->middleware('permission:pos.terminal.create')->name('terminal.checkout');
        Route::get('end-of-day', [EndOfDayController::class, 'index'])->middleware('permission:pos.end-of-day.view')->name('eod.index');
    });
});
