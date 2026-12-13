<?php

use App\Domain\Tenant\Enums\MembershipStatus;
use App\Domain\Tenant\Enums\TenantStatus;
use App\Http\Controllers\Auth\EmailVerificationOtpController;
use App\Http\Controllers\Billing\SubscriptionBillingController;
use App\Http\Controllers\Billing\WorkspaceFeatureInvoiceController;
use App\Http\Controllers\Booking\BookingCashMovementController;
use App\Http\Controllers\Booking\BookingManagementController;
use App\Http\Controllers\Business\BusinessModuleController;
use App\Http\Controllers\Business\BusinessProfileController;
use App\Http\Controllers\Business\ModulePurchaseController;
use App\Http\Controllers\Business\WhatsAppIntegrationController;
use App\Http\Controllers\Business\WhatsAppTeamInboxController;
use App\Http\Controllers\Calendar\CalendarController;
use App\Http\Controllers\Customer\CustomerManagementController;
use App\Http\Controllers\CustomerPortal\CustomerPortalAuthController;
use App\Http\Controllers\CustomerPortal\CustomerPortalClaimController;
use App\Http\Controllers\CustomerPortal\CustomerPortalController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Inventory\InventoryController;
use App\Http\Controllers\Inventory\InventoryPurchaseOrderController;
use App\Http\Controllers\Inventory\InventoryStockTransferController;
use App\Http\Controllers\Inventory\InventoryStockCountController;
use App\Http\Controllers\Inventory\InventorySupplierController;
use App\Http\Controllers\Inventory\InventoryWarehouseController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Onboarding\BusinessOnboardingController;
use App\Http\Controllers\Payment\KashierReturnController;
use App\Http\Controllers\Payment\KashierWebhookController;
use App\Http\Controllers\Payment\PaymentManagementController;
use App\Http\Controllers\Platform\PlanAdminController;
use App\Http\Controllers\Platform\PlatformAuditController;
use App\Http\Controllers\Platform\PlatformAuditExportController;
use App\Http\Controllers\Platform\PlatformBroadcastController;
use App\Http\Controllers\Platform\PlatformBusinessController;
use App\Http\Controllers\Platform\PlatformCommercialCatalogController;
use App\Http\Controllers\Platform\PlatformCommissionController;
use App\Http\Controllers\Platform\PlatformCustomerController;
use App\Http\Controllers\Platform\PlatformDashboardController;
use App\Http\Controllers\Platform\PlatformEntitlementController;
use App\Http\Controllers\Platform\PlatformFinanceController;
use App\Http\Controllers\Platform\PlatformGlobalModuleController;
use App\Http\Controllers\Platform\PlatformGlobalModulePricingController;
use App\Http\Controllers\Platform\PlatformHealthController;
use App\Http\Controllers\Platform\PlatformImpersonationController;
use App\Http\Controllers\Platform\PlatformModuleController;
use App\Http\Controllers\Platform\PlatformPaymentController;
use App\Http\Controllers\Platform\PlatformSalesController;
use App\Http\Controllers\Platform\PlatformSecurityController;
use App\Http\Controllers\Platform\PlatformSettingsController;
use App\Http\Controllers\Platform\PlatformUserController;
use App\Http\Controllers\Platform\PlatformUserOperationsController;
use App\Http\Controllers\Platform\SupportTicketController;
use App\Http\Controllers\PublicAssistantController;
use App\Http\Controllers\PublicBookingController;
use App\Http\Controllers\PublicContactController;
use App\Http\Controllers\PublicPricingController;
use App\Http\Controllers\Report\ReportController;
use App\Http\Controllers\SalesReferralController;
use App\Http\Controllers\SalesRepresentativePortalController;
use App\Http\Controllers\Scheduling\SchedulingManagementController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\Service\ServiceManagementController;
use App\Http\Controllers\Staff\StaffManagementController;
use App\Http\Controllers\Support\TenantSupportController;
use App\Http\Controllers\WhatsApp\WhatsAppWebhookController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
})->name('home');

Route::prefix('customer-portal')->name('customer.portal.')->group(function (): void {
    Route::middleware('guest:customer')->group(function (): void {
        Route::get('/login', [CustomerPortalAuthController::class, 'showLogin'])->name('login');
        Route::post('/login', [CustomerPortalAuthController::class, 'login'])
            ->middleware('throttle:5,1')
            ->name('login.store');
    });

    Route::get('/forgot-password', [CustomerPortalAuthController::class, 'showForgotPassword'])
        ->name('password.request');
    Route::post('/forgot-password', [CustomerPortalAuthController::class, 'sendPasswordResetLink'])
        ->middleware('throttle:5,1')
        ->name('password.email');
    Route::get('/reset-password/{token}', [CustomerPortalAuthController::class, 'showResetPassword'])
        ->name('password.reset');
    Route::post('/reset-password', [CustomerPortalAuthController::class, 'resetPassword'])
        ->middleware('throttle:5,1')
        ->name('password.update');

    Route::get('/claim/{tenant:slug}/{booking}', [CustomerPortalClaimController::class, 'show'])
        ->middleware(['signed', 'throttle:10,1'])
        ->name('claim');
    Route::post('/claim/{tenant:slug}/{booking}', [CustomerPortalClaimController::class, 'store'])
        ->middleware(['signed', 'throttle:10,1'])
        ->name('claim.submit');

    Route::middleware('auth:customer')->group(function (): void {
        Route::get('/claim/resume', [CustomerPortalClaimController::class, 'resume'])
            ->name('claim.resume');
        Route::get('/', [CustomerPortalController::class, 'dashboard'])
            ->name('dashboard');
        Route::get('/bookings', [CustomerPortalController::class, 'bookings'])
            ->name('bookings');
        Route::post('/logout', [CustomerPortalAuthController::class, 'logout'])
            ->name('logout');
    });
});

Route::view('/features', 'public.site', ['page' => 'features'])->name('features');
Route::get('/pricing', PublicPricingController::class)->name('pricing');
Route::view('/solutions', 'public.site', ['page' => 'solutions'])->name('solutions');
Route::view('/about', 'public.site', ['page' => 'about'])->name('about');
Route::get('/contact', [PublicContactController::class, 'show'])->name('contact');
Route::post('/contact', [PublicContactController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('contact.store');
Route::view('/faq', 'public.faq')->name('faq');
Route::get('/r/{code}', SalesReferralController::class)
    ->where('code', '[A-Za-z0-9-]{6,24}')
    ->middleware('throttle:30,1')
    ->name('sales.referral');

// The previous ENCAP site used localized path prefixes. BookResa uses
// ?locale=... instead, so retire the old localized URLs permanently.
$legacyLocalizedContentGone = static fn () => response('', 410)
    ->header('X-Robots-Tag', 'noindex, nofollow');

Route::get('/{legacyLocale}', $legacyLocalizedContentGone)
    ->where('legacyLocale', 'en|ar|fr|ru|tr')
    ->name('legacy.localized-home.gone');

Route::get('/{legacyLocale}/{legacyPath}', $legacyLocalizedContentGone)
    ->where([
        'legacyLocale' => 'en|ar|fr|ru|tr',
        'legacyPath' => '(?:farms|packing-stations|about|companies|products(?:/[^/]+)?|frozen-products|contact|export)',
    ])
    ->name('legacy.localized-content.gone');

Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('robots.txt');

Route::middleware(['auth', 'throttle:10,1'])
    ->post('/email/verify-otp', [EmailVerificationOtpController::class, 'verify'])
    ->name('verification.otp.verify');

Route::middleware(['auth', 'throttle:6,1'])
    ->post('/email/verification-code/resend', [EmailVerificationOtpController::class, 'resend'])
    ->name('verification.otp.resend');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/onboarding/business', [BusinessOnboardingController::class, 'create'])
        ->name('onboarding.business.create');

    Route::post('/onboarding/business', [BusinessOnboardingController::class, 'store'])
        ->name('onboarding.business.store');

    Route::get('/sales/portal', [SalesRepresentativePortalController::class, 'index'])
        ->middleware('throttle:60,1')
        ->name('sales.portal.index');
});

Route::middleware(['auth', 'verified'])->get('/dashboard', function (Request $request): RedirectResponse {
    $membership = $request->user()
        ->tenantMemberships()
        ->where('status', MembershipStatus::Active->value)
        ->whereHas('tenant', fn ($query) => $query->where('status', TenantStatus::Active->value))
        ->with('tenant')
        ->orderByDesc('is_primary')
        ->orderBy('id')
        ->first();

    abort_unless($membership?->tenant !== null, 403, 'No active workspace is available for this account.');

    return redirect()->route('dashboard', ['tenant' => $membership->tenant->slug]);
})->name('dashboard.legacy');

Route::middleware(['auth', 'verified'])->get('/dashboard/{legacyPath}', function (Request $request, string $legacyPath): RedirectResponse {
    $membership = $request->user()
        ->tenantMemberships()
        ->where('status', MembershipStatus::Active->value)
        ->whereHas('tenant', fn ($query) => $query->where('status', TenantStatus::Active->value))
        ->with('tenant')
        ->orderByDesc('is_primary')
        ->orderBy('id')
        ->first();

    abort_unless($membership?->tenant !== null, 403, 'No active workspace is available for this account.');

    $url = route('dashboard', ['tenant' => $membership->tenant->slug]).'/'.ltrim($legacyPath, '/');

    if ($request->getQueryString() !== null) {
        $url .= '?'.$request->getQueryString();
    }

    return redirect()->to($url);
})->where('legacyPath', '.*')->name('dashboard.legacy.path');

Route::middleware(['auth', 'verified', 'tenant', 'demo.readonly'])
    ->prefix('workspace/{tenant:slug}/dashboard')
    ->group(function (): void {
        Route::get('/', [DashboardController::class, 'index'])
            ->name('dashboard');
        Route::get('/modules', [BusinessModuleController::class, 'index'])
            ->middleware('permission:settings.manage|billing.view')
            ->name('business.modules.index');

        Route::post('/modules/configuration-preview', [BusinessModuleController::class, 'previewConfiguration'])
            ->middleware(['permission:subscription.manage', 'throttle:15,1'])
            ->name('business.modules.configuration.preview');

        Route::put('/modules', [BusinessModuleController::class, 'update'])
            ->middleware('permission:settings.manage')
            ->name('business.modules.update');

        Route::post('/modules/{module}/activate-free', [BusinessModuleController::class, 'activateFree'])
            ->middleware(['permission:settings.manage', 'throttle:10,1'])
            ->name('business.modules.free.activate');

        Route::post('/modules/{module}/select-feature', [BusinessModuleController::class, 'selectFeature'])
            ->middleware(['permission:subscription.manage', 'throttle:10,1'])
            ->name('business.modules.features.select');

        Route::post('/modules/{module}/cancel-feature', [BusinessModuleController::class, 'cancelFeature'])
            ->middleware(['permission:subscription.manage', 'throttle:5,1'])
            ->name('business.modules.features.cancel');

        Route::post('/modules/{module}/purchase', [ModulePurchaseController::class, 'store'])
            ->middleware(['permission:subscription.manage', 'throttle:5,1'])
            ->name('business.modules.purchases.store');

        Route::post('/billing/feature-invoices/{invoice}/checkout', [WorkspaceFeatureInvoiceController::class, 'checkout'])
            ->whereNumber('invoice')
            ->middleware(['permission:subscription.manage', 'throttle:5,1'])
            ->name('billing.features.invoices.checkout');

        Route::get('/whatsapp', [WhatsAppIntegrationController::class, 'index'])
            ->middleware('permission:settings.manage')
            ->name('business.whatsapp.index');
        Route::get('/whatsapp/inbox', [WhatsAppTeamInboxController::class, 'index'])
            ->middleware('permission:whatsapp.inbox.view')
            ->name('business.whatsapp.inbox.index');

        Route::get('/whatsapp/inbox/{conversation}', [WhatsAppTeamInboxController::class, 'show'])
            ->middleware('permission:whatsapp.inbox.view')
            ->whereNumber('conversation')
            ->name('business.whatsapp.inbox.show');

        Route::post('/whatsapp/inbox/{conversation}/claim', [WhatsAppTeamInboxController::class, 'claim'])
            ->middleware('permission:whatsapp.inbox.reply')
            ->whereNumber('conversation')
            ->name('business.whatsapp.inbox.claim');

        Route::delete('/whatsapp/inbox/{conversation}/claim', [WhatsAppTeamInboxController::class, 'release'])
            ->middleware('permission:whatsapp.inbox.reply')
            ->whereNumber('conversation')
            ->name('business.whatsapp.inbox.release');

        Route::post('/whatsapp/inbox/{conversation}/reply', [WhatsAppTeamInboxController::class, 'reply'])
            ->middleware(['permission:whatsapp.inbox.reply', 'throttle:30,1'])
            ->whereNumber('conversation')
            ->name('business.whatsapp.inbox.reply');

        Route::post('/whatsapp/inbox/{conversation}/close', [WhatsAppTeamInboxController::class, 'close'])
            ->middleware('permission:whatsapp.inbox.reply')
            ->whereNumber('conversation')
            ->name('business.whatsapp.inbox.close');

        Route::post('/whatsapp/embedded-signup', [WhatsAppIntegrationController::class, 'completeEmbeddedSignup'])
            ->middleware(['permission:settings.manage', 'throttle:5,1'])
            ->name('business.whatsapp.embedded-signup');

        Route::delete('/whatsapp', [WhatsAppIntegrationController::class, 'destroy'])
            ->middleware('permission:settings.manage')
            ->name('business.whatsapp.destroy');

        Route::get('/support/create', [TenantSupportController::class, 'create'])
            ->middleware('permission:support.create')
            ->name('support.create');

        Route::get('/support', [TenantSupportController::class, 'index'])
            ->middleware('permission:support.view')
            ->name('support.index');

        Route::post('/support', [TenantSupportController::class, 'store'])
            ->middleware('permission:support.create')
            ->name('support.store');

        Route::get('/support/{ticket}', [TenantSupportController::class, 'show'])
            ->middleware('permission:support.view')
            ->name('support.show');

        Route::post('/support/{ticket}/reply', [TenantSupportController::class, 'reply'])
            ->middleware('permission:support.reply')
            ->name('support.reply');

        Route::get('/notifications', [NotificationController::class, 'index'])
            ->middleware('permission:notifications.view')
            ->name('notifications.index');

        Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])
            ->middleware('permission:notifications.view')
            ->name('notifications.read-all');

        Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])
            ->middleware('permission:notifications.view')
            ->name('notifications.read');

        Route::get('/reports', [ReportController::class, 'business'])
            ->middleware('permission:reports.view')
            ->name('reports.business');

        Route::get('/business', [BusinessProfileController::class, 'edit'])
            ->middleware('permission:business.view')
            ->name('business.profile.edit');

        Route::put('/business', [BusinessProfileController::class, 'update'])
            ->middleware('permission:business.update')
            ->name('business.profile.update');

        Route::get('/services', [ServiceManagementController::class, 'index'])
            ->middleware(['module:services', 'permission:services.view'])
            ->name('services.index');

        Route::post('/services', [ServiceManagementController::class, 'store'])
            ->middleware(['module:services', 'permission:services.create'])
            ->name('services.store');

        Route::put('/services/{service}', [ServiceManagementController::class, 'update'])
            ->middleware(['module:services', 'permission:services.update'])
            ->name('services.update');

        Route::delete('/services/{service}', [ServiceManagementController::class, 'destroy'])
            ->middleware(['module:services', 'permission:services.delete'])
            ->name('services.destroy');

        Route::middleware(['module:customers'])->prefix('customers')->group(function (): void {
            Route::get('/create', [CustomerManagementController::class, 'create'])
                ->middleware('permission:customers.create')
                ->name('customers.create');
            Route::get('/', [CustomerManagementController::class, 'index'])
                ->middleware('permission:customers.view')
                ->name('customers.index');
            Route::post('/', [CustomerManagementController::class, 'store'])
                ->middleware('permission:customers.create')
                ->name('customers.store');
            Route::get('/{customer}', [CustomerManagementController::class, 'show'])
                ->middleware('permission:customers.view')
                ->name('customers.show');
            Route::put('/{customer}', [CustomerManagementController::class, 'update'])
                ->middleware('permission:customers.update')
                ->name('customers.update');
        });

        Route::get('/staff', [StaffManagementController::class, 'index'])
            ->middleware(['module:staff', 'permission:staff.view'])
            ->name('staff.index');

        Route::post('/staff', [StaffManagementController::class, 'store'])
            ->middleware(['module:staff', 'permission:staff.manage'])
            ->name('staff.store');

        Route::put('/staff/{staff}', [StaffManagementController::class, 'update'])
            ->middleware(['module:staff', 'permission:staff.manage'])
            ->name('staff.update');

        Route::patch('/staff/{staff}/status', [StaffManagementController::class, 'status'])
            ->middleware(['module:staff', 'permission:staff.manage'])
            ->name('staff.status');

        Route::middleware(['module:calendar'])->prefix('scheduling')->group(function (): void {
            Route::get('/', [SchedulingManagementController::class, 'index'])
                ->middleware('permission:calendar.view')
                ->name('scheduling.index');

            Route::put('/business-hours', [SchedulingManagementController::class, 'updateBusinessHours'])
                ->middleware('permission:settings.manage')
                ->name('scheduling.business-hours.update');

            Route::post('/breaks', [SchedulingManagementController::class, 'storeBreak'])
                ->middleware('permission:settings.manage')
                ->name('scheduling.breaks.store');

            Route::delete('/breaks/{break}', [SchedulingManagementController::class, 'destroyBreak'])
                ->middleware('permission:settings.manage')
                ->name('scheduling.breaks.destroy');

            Route::post('/holidays', [SchedulingManagementController::class, 'storeHoliday'])
                ->middleware('permission:settings.manage')
                ->name('scheduling.holidays.store');

            Route::delete('/holidays/{holiday}', [SchedulingManagementController::class, 'destroyHoliday'])
                ->middleware('permission:settings.manage')
                ->name('scheduling.holidays.destroy');

            Route::post('/special-hours', [SchedulingManagementController::class, 'storeSpecialWorkingHour'])
                ->middleware('permission:settings.manage')
                ->name('scheduling.special-hours.store');

            Route::delete('/special-hours/{specialWorkingHour}', [SchedulingManagementController::class, 'destroySpecialWorkingHour'])
                ->middleware('permission:settings.manage')
                ->name('scheduling.special-hours.destroy');

            Route::post('/staff-hours/bulk', [SchedulingManagementController::class, 'bulkUpdateStaffHours'])
                ->middleware('permission:settings.manage')
                ->name('scheduling.staff-hours.bulk');

            Route::put('/staff/{staff}/hours', [SchedulingManagementController::class, 'updateStaffHours'])
                ->middleware('permission:settings.manage')
                ->name('scheduling.staff-hours.update');

            Route::post('/staff/{staff}/days-off', [SchedulingManagementController::class, 'storeDayOff'])
                ->middleware('permission:settings.manage')
                ->name('scheduling.staff-days-off.store');

            Route::delete('/staff/{staff}/days-off/{dayOff}', [SchedulingManagementController::class, 'destroyDayOff'])
                ->middleware('permission:settings.manage')
                ->name('scheduling.staff-days-off.destroy');

            Route::post('/staff/{staff}/availability', [SchedulingManagementController::class, 'storeAvailability'])
                ->middleware('permission:settings.manage')
                ->name('scheduling.staff-availability.store');

            Route::delete('/staff/{staff}/availability/{availability}', [SchedulingManagementController::class, 'destroyAvailability'])
                ->middleware('permission:settings.manage')
                ->name('scheduling.staff-availability.destroy');
        });
    });

Route::middleware(['auth', 'verified', 'tenant', 'demo.readonly', 'module:inventory'])
    ->prefix('workspace/{tenant:slug}/dashboard/inventory')
    ->name('inventory.')
    ->group(function (): void {
        Route::get('/', [InventoryController::class, 'index'])
            ->middleware('permission:inventory.view')
            ->name('index');

        Route::get('/products', [InventoryController::class, 'products'])
            ->middleware('permission:inventory.view')
            ->name('products.index');
        Route::get('/products/create', [InventoryController::class, 'create'])
            ->middleware('permission:inventory.products.manage')
            ->name('products.create');
        Route::post('/products', [InventoryController::class, 'store'])
            ->middleware('permission:inventory.products.manage')
            ->name('products.store');
        Route::get('/products/{product}', [InventoryController::class, 'edit'])
            ->whereNumber('product')
            ->middleware('permission:inventory.view')
            ->name('products.edit');
        Route::put('/products/{product}', [InventoryController::class, 'update'])
            ->whereNumber('product')
            ->middleware('permission:inventory.products.manage')
            ->name('products.update');

        Route::get('/warehouses', [InventoryWarehouseController::class, 'index'])
            ->middleware('permission:inventory.view')
            ->name('warehouses.index');
        Route::get('/warehouses/create', [InventoryWarehouseController::class, 'create'])
            ->middleware('permission:inventory.products.manage')
            ->name('warehouses.create');
        Route::post('/warehouses', [InventoryWarehouseController::class, 'store'])
            ->middleware('permission:inventory.products.manage')
            ->name('warehouses.store');
        Route::get('/warehouses/{warehouse}/edit', [InventoryWarehouseController::class, 'edit'])
            ->whereNumber('warehouse')
            ->middleware('permission:inventory.products.manage')
            ->name('warehouses.edit');
        Route::put('/warehouses/{warehouse}', [InventoryWarehouseController::class, 'update'])
            ->whereNumber('warehouse')
            ->middleware('permission:inventory.products.manage')
            ->name('warehouses.update');
        Route::get('/warehouses/{warehouse}', [InventoryWarehouseController::class, 'show'])
            ->whereNumber('warehouse')
            ->middleware('permission:inventory.view')
            ->name('warehouses.show');

        Route::get('/categories', [InventoryController::class, 'categories'])
            ->middleware('permission:inventory.view')
            ->name('categories.index');
        Route::get('/categories/create', [InventoryController::class, 'createCategory'])
            ->middleware('permission:inventory.categories.manage')
            ->name('categories.create');
        Route::post('/categories', [InventoryController::class, 'storeCategory'])
            ->middleware('permission:inventory.categories.manage')
            ->name('categories.store');
        Route::get('/categories/{category}/edit', [InventoryController::class, 'editCategory'])
            ->whereNumber('category')
            ->middleware('permission:inventory.categories.manage')
            ->name('categories.edit');
        Route::put('/categories/{category}', [InventoryController::class, 'updateCategory'])
            ->whereNumber('category')
            ->middleware('permission:inventory.categories.manage')
            ->name('categories.update');
        Route::delete('/categories/{category}', [InventoryController::class, 'destroyCategory'])
            ->whereNumber('category')
            ->middleware('permission:inventory.categories.manage')
            ->name('categories.destroy');

        Route::get('/suppliers', [InventorySupplierController::class, 'index'])->middleware('permission:inventory.view')->name('suppliers.index');
        Route::get('/suppliers/create', [InventorySupplierController::class, 'create'])->middleware('permission:inventory.products.manage')->name('suppliers.create');
        Route::post('/suppliers', [InventorySupplierController::class, 'store'])->middleware('permission:inventory.products.manage')->name('suppliers.store');
        Route::get('/suppliers/{supplier}/edit', [InventorySupplierController::class, 'edit'])->whereNumber('supplier')->middleware('permission:inventory.products.manage')->name('suppliers.edit');
        Route::put('/suppliers/{supplier}', [InventorySupplierController::class, 'update'])->whereNumber('supplier')->middleware('permission:inventory.products.manage')->name('suppliers.update');
        Route::get('/suppliers/{supplier}', [InventorySupplierController::class, 'show'])->whereNumber('supplier')->middleware('permission:inventory.view')->name('suppliers.show');
        Route::post('/suppliers/{supplier}/contacts', [InventorySupplierController::class, 'storeContact'])->whereNumber('supplier')->middleware('permission:inventory.products.manage')->name('suppliers.contacts.store');
        Route::put('/suppliers/{supplier}/contacts/{contact}', [InventorySupplierController::class, 'updateContact'])->whereNumber('supplier')->whereNumber('contact')->middleware('permission:inventory.products.manage')->name('suppliers.contacts.update');
        Route::delete('/suppliers/{supplier}/contacts/{contact}', [InventorySupplierController::class, 'destroyContact'])->whereNumber('supplier')->whereNumber('contact')->middleware('permission:inventory.products.manage')->name('suppliers.contacts.destroy');
        Route::post('/suppliers/{supplier}/prices', [InventorySupplierController::class, 'storePrice'])->whereNumber('supplier')->middleware('permission:inventory.products.manage')->name('suppliers.prices.store');

        Route::get('/purchase-orders', [InventoryPurchaseOrderController::class, 'index'])->middleware('permission:inventory.view')->name('purchase-orders.index');
        Route::get('/purchase-orders/create', [InventoryPurchaseOrderController::class, 'create'])->middleware('permission:inventory.products.manage')->name('purchase-orders.create');
        Route::post('/purchase-orders', [InventoryPurchaseOrderController::class, 'store'])->middleware(['permission:inventory.products.manage', 'throttle:20,1'])->name('purchase-orders.store');
        Route::get('/purchase-orders/{purchaseOrder}/edit', [InventoryPurchaseOrderController::class, 'edit'])->whereNumber('purchaseOrder')->middleware('permission:inventory.products.manage')->name('purchase-orders.edit');
        Route::put('/purchase-orders/{purchaseOrder}', [InventoryPurchaseOrderController::class, 'update'])->whereNumber('purchaseOrder')->middleware('permission:inventory.products.manage')->name('purchase-orders.update');
        Route::get('/purchase-orders/{purchaseOrder}', [InventoryPurchaseOrderController::class, 'show'])->whereNumber('purchaseOrder')->middleware('permission:inventory.view')->name('purchase-orders.show');
        Route::post('/purchase-orders/{purchaseOrder}/approve', [InventoryPurchaseOrderController::class, 'approve'])->whereNumber('purchaseOrder')->middleware('permission:inventory.products.manage')->name('purchase-orders.approve');
        Route::post('/purchase-orders/{purchaseOrder}/cancel', [InventoryPurchaseOrderController::class, 'cancel'])->whereNumber('purchaseOrder')->middleware('permission:inventory.products.manage')->name('purchase-orders.cancel');
        Route::get('/purchase-orders/{purchaseOrder}/receive', [InventoryPurchaseOrderController::class, 'receiveForm'])->whereNumber('purchaseOrder')->middleware('permission:inventory.stock.receive')->name('purchase-orders.receive');
        Route::post('/purchase-orders/{purchaseOrder}/receipts', [InventoryPurchaseOrderController::class, 'receive'])->whereNumber('purchaseOrder')->middleware(['permission:inventory.stock.receive', 'throttle:20,1'])->name('purchase-orders.receipts.store');

        Route::get('/transfers', [InventoryStockTransferController::class, 'index'])
            ->middleware('permission:inventory.view')
            ->name('transfers.index');
        Route::get('/transfers/create', [InventoryStockTransferController::class, 'create'])
            ->middleware('permission:inventory.stock.transfer')
            ->name('transfers.create');
        Route::post('/transfers', [InventoryStockTransferController::class, 'store'])
            ->middleware(['permission:inventory.stock.transfer', 'throttle:20,1'])
            ->name('transfers.store');
        Route::get('/transfers/{transfer}', [InventoryStockTransferController::class, 'show'])
            ->whereNumber('transfer')
            ->middleware('permission:inventory.view')
            ->name('transfers.show');
        Route::post('/transfers/{transfer}/dispatch', [InventoryStockTransferController::class, 'dispatch'])
            ->whereNumber('transfer')
            ->middleware(['permission:inventory.stock.transfer', 'throttle:20,1'])
            ->name('transfers.dispatch');
        Route::post('/transfers/{transfer}/cancel', [InventoryStockTransferController::class, 'cancel'])
            ->whereNumber('transfer')
            ->middleware('permission:inventory.stock.transfer')
            ->name('transfers.cancel');
        Route::get('/transfers/{transfer}/receive', [InventoryStockTransferController::class, 'receiveForm'])
            ->whereNumber('transfer')
            ->middleware('permission:inventory.stock.receive')
            ->name('transfers.receive');
        Route::post('/transfers/{transfer}/receipts', [InventoryStockTransferController::class, 'receive'])
            ->whereNumber('transfer')
            ->middleware(['permission:inventory.stock.receive', 'throttle:20,1'])
            ->name('transfers.receipts.store');

        Route::get('/stock-counts', [InventoryStockCountController::class, 'index'])->middleware('permission:inventory.view')->name('stock-counts.index');
        Route::get('/stock-counts/create', [InventoryStockCountController::class, 'create'])->middleware('permission:inventory.stock.adjust')->name('stock-counts.create');
        Route::post('/stock-counts', [InventoryStockCountController::class, 'store'])->middleware(['permission:inventory.stock.adjust', 'throttle:10,1'])->name('stock-counts.store');
        Route::get('/stock-counts/{count}', [InventoryStockCountController::class, 'show'])->whereNumber('count')->middleware('permission:inventory.view')->name('stock-counts.show');
        Route::put('/stock-counts/{count}/lines/{line}', [InventoryStockCountController::class, 'updateLine'])->whereNumber('count')->whereNumber('line')->middleware('permission:inventory.stock.adjust')->name('stock-counts.lines.update');
        Route::post('/stock-counts/{count}/submit', [InventoryStockCountController::class, 'submit'])->whereNumber('count')->middleware('permission:inventory.stock.adjust')->name('stock-counts.submit');
        Route::post('/stock-counts/{count}/approve', [InventoryStockCountController::class, 'approve'])->whereNumber('count')->middleware('permission:inventory.stock.count.approve')->name('stock-counts.approve');
        Route::post('/stock-counts/{count}/post', [InventoryStockCountController::class, 'post'])->whereNumber('count')->middleware(['permission:inventory.stock.count.approve', 'throttle:10,1'])->name('stock-counts.post');
        Route::post('/stock-counts/{count}/cancel', [InventoryStockCountController::class, 'cancel'])->whereNumber('count')->middleware('permission:inventory.stock.adjust')->name('stock-counts.cancel');

        Route::get('/stock/{type}', [InventoryController::class, 'stockForm'])
            ->whereIn('type', ['receipt', 'issue', 'adjustment'])
            ->name('stock.create');
        Route::post('/stock/{type}', [InventoryController::class, 'storeStockMovement'])
            ->whereIn('type', ['receipt', 'issue', 'adjustment'])
            ->middleware('throttle:30,1')
            ->name('stock.store');

        Route::get('/movements', [InventoryController::class, 'movements'])
            ->middleware('permission:inventory.reports.view')
            ->name('movements.index');
        Route::post('/products/{product}/movements', [InventoryController::class, 'storeMovement'])
            ->whereNumber('product')
            ->middleware('throttle:30,1')
            ->name('movements.store');

        Route::get('/reports', [InventoryController::class, 'reports'])
            ->middleware('permission:inventory.reports.view')
            ->name('reports.index');
    });

Route::middleware(['auth', 'verified', 'tenant', 'demo.readonly', 'module:appointments', 'permission:bookings.view'])
    ->prefix('workspace/{tenant:slug}/dashboard/bookings')
    ->group(function (): void {
        Route::get('/', [BookingManagementController::class, 'index'])
            ->name('booking.management.index');

        Route::get('/create', [BookingManagementController::class, 'create'])
            ->middleware('permission:bookings.create')
            ->name('booking.management.create');

        Route::get('/availability', [BookingManagementController::class, 'availability'])
            ->middleware('permission:bookings.create')
            ->name('booking.management.availability');

        Route::post('/', [BookingManagementController::class, 'store'])
            ->middleware('permission:bookings.create')
            ->name('booking.management.store');

        Route::get('/{booking}', [BookingManagementController::class, 'show'])
            ->name('booking.management.show');

        Route::post('/{booking}/status', [BookingManagementController::class, 'status'])
            ->name('booking.management.status');

        Route::post('/{booking}/reschedule', [BookingManagementController::class, 'reschedule'])
            ->name('booking.management.reschedule');

        Route::post('/{booking}/cash-movements', [BookingCashMovementController::class, 'store'])
            ->middleware('permission:bookings.update')
            ->name('booking.management.cash-movements.store');
    });

Route::middleware(['auth', 'verified', 'tenant', 'demo.readonly', 'module:calendar', 'permission:calendar.view'])
    ->get('/workspace/{tenant:slug}/dashboard/calendar', [CalendarController::class, 'index'])
    ->name('calendar.index');

Route::middleware(['auth', 'verified', 'tenant', 'demo.readonly'])->group(function (): void {
    Route::get('/workspace/{tenant:slug}/dashboard/payments', [PaymentManagementController::class, 'index'])
        ->middleware(['module:payments', 'permission:billing.view'])
        ->name('payments.index');
});

Route::middleware(['auth', 'verified', 'tenant', 'demo.readonly'])->prefix('workspace/{tenant:slug}/dashboard/billing')->group(function (): void {
    Route::get('/subscription', [SubscriptionBillingController::class, 'index'])
        ->middleware('permission:billing.view')
        ->name('billing.subscription');

    Route::post('/plans/{plan}/subscribe', [SubscriptionBillingController::class, 'subscribe'])
        ->middleware('permission:subscription.manage')
        ->name('billing.subscribe');

    Route::post('/subscription/{subscription}/checkout', [SubscriptionBillingController::class, 'checkout'])
        ->middleware('permission:subscription.manage')
        ->name('billing.subscription.checkout');

    Route::post('/subscription/{subscription}/renew', [SubscriptionBillingController::class, 'renew'])
        ->middleware('permission:subscription.manage')
        ->name('billing.subscription.renew');

    Route::post('/subscription/{subscription}/plan', [SubscriptionBillingController::class, 'changePlan'])
        ->middleware('permission:subscription.manage')
        ->name('billing.subscription.plan');

    Route::post('/subscription/{subscription}/cancel', [SubscriptionBillingController::class, 'cancel'])
        ->middleware('permission:subscription.manage')
        ->name('billing.subscription.cancel');

    Route::post('/subscription/{subscription}/reactivate', [SubscriptionBillingController::class, 'reactivate'])
        ->middleware('permission:subscription.manage')
        ->name('billing.subscription.reactivate');

    Route::post('/subscription/{subscription}/plan/clear', [SubscriptionBillingController::class, 'clearPlanChange'])
        ->middleware('permission:subscription.manage')
        ->name('billing.subscription.plan.clear');
});

Route::middleware(['auth', 'verified', 'platform'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function (): void {
        Route::get('/', [PlatformDashboardController::class, 'index'])->name('dashboard');
        Route::get('/two-factor', fn (Request $request) => view('admin.security.two-factor', [
            'user' => $request->user(),
        ]))->middleware('password.confirm')->name('two-factor.index');
        Route::get('/audit', [PlatformAuditController::class, 'index'])->name('audit.index');
        Route::get('/audit/export', PlatformAuditExportController::class)->name('audit.export');
        Route::get('/security', [PlatformSecurityController::class, 'index'])->name('security.index');
        Route::get('/businesses', [PlatformBusinessController::class, 'index'])->name('businesses.index');
        Route::get('/businesses/create', [PlatformBusinessController::class, 'create'])->name('businesses.create');
        Route::post('/businesses', [PlatformBusinessController::class, 'store'])->name('businesses.store');
        Route::get('/businesses/{tenant}/edit', [PlatformBusinessController::class, 'edit'])->name('businesses.edit');
        Route::post('/businesses/{tenantId}/restore', [PlatformBusinessController::class, 'restore'])->name('businesses.restore');
        Route::put('/businesses/{tenant}', [PlatformBusinessController::class, 'update'])->name('businesses.update');
        Route::delete('/businesses/{tenant}', [PlatformBusinessController::class, 'destroy'])->name('businesses.destroy');
        Route::get('/businesses/{tenant}', [PlatformBusinessController::class, 'show'])->name('businesses.show');
        Route::post('/businesses/{tenant}/members', [PlatformBusinessController::class, 'addMember'])->name('businesses.members.store');
        Route::patch('/businesses/{tenant}/members/{membership}', [PlatformBusinessController::class, 'updateMember'])->name('businesses.members.update');
        Route::delete('/businesses/{tenant}/members/{membership}', [PlatformBusinessController::class, 'removeMember'])->name('businesses.members.destroy');
        Route::get('/businesses/{tenant}/modules', [PlatformModuleController::class, 'index'])->name('businesses.modules.index');
        Route::post('/businesses/{tenant}/modules/grants', [PlatformModuleController::class, 'storeGrant'])
            ->middleware('throttle:10,1')
            ->name('businesses.modules.grants.store');
        Route::delete('/businesses/{tenant}/modules/entitlements/{entitlement}/revoke', [PlatformModuleController::class, 'destroyGrant'])
            ->middleware('throttle:10,1')
            ->name('businesses.modules.grants.destroy');
        Route::post('/businesses/{tenant}/impersonate/{user}', [PlatformImpersonationController::class, 'start'])
            ->name('businesses.impersonate');
        Route::put('/businesses/{tenant}/modules', [PlatformModuleController::class, 'update'])->name('businesses.modules.update');
        Route::get('/customers', [PlatformCustomerController::class, 'index'])->name('customers.index');
        Route::get('/customers/{tenant}/{customer}', [PlatformCustomerController::class, 'show'])->name('customers.show');
        Route::put('/customers/{tenant}/{customer}', [PlatformCustomerController::class, 'update'])->name('customers.update');
        Route::patch('/customers/{tenant}/{customer}/vip', [PlatformCustomerController::class, 'toggleVip'])->name('customers.vip-toggle');
        Route::get('/users', [PlatformUserController::class, 'index'])->name('users.index');
        Route::get('/users/{user}', [PlatformUserOperationsController::class, 'show'])->name('users.show');
        Route::put('/users/{user}', [PlatformUserOperationsController::class, 'updateProfile'])->name('users.update');
        Route::post('/users/{user}/password', [PlatformUserOperationsController::class, 'resetPassword'])->name('users.reset-password');
        Route::post('/users/{user}/verify-email', [PlatformUserOperationsController::class, 'forceVerify'])->name('users.verify-email');
        Route::post('/users/{user}/disable-two-factor', [PlatformUserOperationsController::class, 'disableTwoFactor'])->name('users.disable-two-factor');
        Route::post('/users/{user}/revoke-sessions', [PlatformUserOperationsController::class, 'revokeSessions'])->name('users.revoke-sessions');
        Route::patch('/users/{user}/platform-admin-access', [PlatformUserOperationsController::class, 'updatePlatformAdminAccess'])->name('users.platform-admin-access');
        Route::patch('/users/memberships/{membership}/toggle', [PlatformUserController::class, 'toggleMembership'])
            ->name('users.membership-toggle');
        Route::patch('/users/{user}/platform-admin/toggle', [PlatformUserController::class, 'togglePlatformAdmin'])
            ->name('users.platform-admin-toggle');
        Route::get('/subscriptions', [PlatformFinanceController::class, 'subscriptions'])->name('subscriptions.index');
        Route::patch('/subscriptions/{subscription}/toggle-status', [PlatformFinanceController::class, 'toggleSubscriptionStatus'])
            ->name('subscriptions.toggle-status');
        Route::get('/payments', [PlatformFinanceController::class, 'payments'])->name('payments.index');
        Route::get('/feature-invoices', [PlatformFinanceController::class, 'featureInvoices'])->name('feature-invoices.index');
        Route::get('/entitlements', [PlatformEntitlementController::class, 'index'])->name('entitlements.index');
        Route::get('/commissions', [PlatformCommissionController::class, 'index'])->name('commissions.index');
        Route::post('/commissions/payouts', [PlatformCommissionController::class, 'storePayout'])->name('commissions.payouts.store');
        Route::post('/commissions/cash-remittances/{allocation}', [PlatformCommissionController::class, 'storeCashRemittance'])
            ->name('commissions.cash-remittances.store');
        Route::get('/sales', [PlatformSalesController::class, 'index'])->name('sales.index');
        Route::get('/sales/agreements/create', [PlatformSalesController::class, 'createRepresentativeCommissionPolicy'])->name('sales.agreements.create');
        Route::post('/sales/representatives', [PlatformSalesController::class, 'storeRepresentative'])->name('sales.representatives.store');
        Route::patch('/sales/representatives/{representative}/portal-access', [PlatformSalesController::class, 'updateRepresentativePortalAccess'])->name('sales.representatives.portal-access');
        Route::patch('/sales/representatives/{representative}/status', [PlatformSalesController::class, 'updateRepresentativeStatus'])->name('sales.representatives.status');
        Route::patch('/sales/representatives/{representative}/level', [PlatformSalesController::class, 'updateRepresentativeLevel'])->name('sales.representatives.level');
        Route::post('/sales/leads', [PlatformSalesController::class, 'storeLead'])->name('sales.leads.store');
        Route::patch('/sales/leads/{lead}/status', [PlatformSalesController::class, 'updateLeadStatus'])->name('sales.leads.status');
        Route::patch('/sales/leads/{lead}/workspace', [PlatformSalesController::class, 'attachWorkspace'])->name('sales.leads.workspace');
        Route::post('/sales/policy', [PlatformSalesController::class, 'storeCommissionPolicy'])->name('sales.policy.store');
        Route::post('/sales/representatives/{representative}/commission-policy', [PlatformSalesController::class, 'storeRepresentativeCommissionPolicy'])->name('sales.representatives.commission-policy');
        Route::post('/sales/payouts', [PlatformSalesController::class, 'storePayout'])->name('sales.payouts.store');
        Route::post('/sales/payables', [PlatformSalesController::class, 'storePayable'])->name('sales.payables.store');
        Route::patch('/sales/payouts/{payout}/proof', [PlatformSalesController::class, 'updatePayoutProof'])->name('sales.payouts.proof.update');
        Route::patch('/sales/payouts/{payout}/review', [PlatformSalesController::class, 'reviewPayout'])->name('sales.payouts.review');
        Route::get('/sales/payouts/{payout}/proof', [PlatformSalesController::class, 'downloadPayoutProof'])->name('sales.payouts.proof');
        Route::patch('/commissions/payouts/{payout}/paid', [PlatformCommissionController::class, 'markPayoutPaid'])->name('commissions.payouts.paid');
        Route::patch('/commissions/payouts/{payout}/cancel', [PlatformCommissionController::class, 'cancelPayout'])->name('commissions.payouts.cancel');
        Route::get('/payments/{paymentId}', [PlatformPaymentController::class, 'show'])->name('payments.show');
        Route::post('/payments/{paymentId}/verify', [PlatformPaymentController::class, 'verify'])->name('payments.verify');
        Route::post('/payments/{paymentId}/refund', [PlatformPaymentController::class, 'refund'])->name('payments.refund');
        Route::get('/usage', [PlatformFinanceController::class, 'usage'])->name('usage.index');
        Route::get('/reports', [ReportController::class, 'platform'])->name('reports.index');
        Route::get('/support', [SupportTicketController::class, 'index'])->name('support.index');
        Route::get('/support/{ticketId}', [SupportTicketController::class, 'show'])->name('support.show');
        Route::get('/settings', [PlatformSettingsController::class, 'index'])->name('settings.index');
        Route::put('/settings/kashier', [PlatformSettingsController::class, 'updateKashier'])->name('settings.kashier.update');
        Route::get('/health', [PlatformHealthController::class, 'index'])->name('health.index');
        Route::get('/modules', [PlatformGlobalModuleController::class, 'index'])->name('modules.index');
        Route::get('/global-module-pricing', [PlatformGlobalModulePricingController::class, 'index'])->name('global-module-pricing.index');
        Route::post('/global-module-pricing/versions', [PlatformGlobalModulePricingController::class, 'captureVersion'])
            ->middleware('throttle:10,1')
            ->name('global-module-pricing.versions.store');
        Route::post('/global-module-pricing/versions/{version}/modules/{moduleKey}/mode', [PlatformGlobalModulePricingController::class, 'storeDraftPricingMode'])
            ->whereNumber('version')->where('moduleKey', '[a-z0-9_-]+')
            ->middleware('throttle:15,1')
            ->name('global-module-pricing.versions.modules.mode');
        Route::post('/global-module-pricing/versions/{version}/modules/{moduleKey}/prices', [PlatformGlobalModulePricingController::class, 'storeDraftPrice'])
            ->whereNumber('version')->where('moduleKey', '[a-z0-9_-]+')
            ->middleware('throttle:15,1')
            ->name('global-module-pricing.versions.modules.prices.store');
        Route::post('/global-module-pricing/versions/{version}/modules/{moduleKey}/prices/replace', [PlatformGlobalModulePricingController::class, 'replaceDraftPrice'])
            ->whereNumber('version')->where('moduleKey', '[a-z0-9_-]+')
            ->middleware('throttle:15,1')
            ->name('global-module-pricing.versions.modules.prices.replace');
        Route::post('/global-module-pricing/versions/{version}/modules/{moduleKey}/prices/deactivate', [PlatformGlobalModulePricingController::class, 'deactivateDraftPrice'])
            ->whereNumber('version')->where('moduleKey', '[a-z0-9_-]+')
            ->middleware('throttle:15,1')
            ->name('global-module-pricing.versions.modules.prices.deactivate');
        Route::post('/global-module-pricing/versions/{version}/validate', [PlatformGlobalModulePricingController::class, 'validateVersion'])
            ->whereNumber('version')->middleware('throttle:15,1')
            ->name('global-module-pricing.versions.validate');
        Route::post('/global-module-pricing/versions/{version}/submit', [PlatformGlobalModulePricingController::class, 'submitVersion'])
            ->whereNumber('version')->middleware('throttle:10,1')
            ->name('global-module-pricing.versions.submit');
        Route::post('/global-module-pricing/versions/{version}/review-preview', [PlatformGlobalModulePricingController::class, 'reviewPreview'])
            ->whereNumber('version')->middleware('throttle:10,1')
            ->name('global-module-pricing.versions.review-preview');
        Route::post('/global-module-pricing/versions/{version}/approve', [PlatformGlobalModulePricingController::class, 'approveVersion'])
            ->whereNumber('version')->middleware('throttle:5,1')
            ->name('global-module-pricing.versions.approve');
        Route::post('/global-module-pricing/versions/{version}/publish', [PlatformGlobalModulePricingController::class, 'publishVersion'])
            ->whereNumber('version')->middleware('throttle:3,1')
            ->name('global-module-pricing.versions.publish');
        Route::post('/global-module-pricing/versions/{version}/rollback', [PlatformGlobalModulePricingController::class, 'rollbackVersion'])
            ->whereNumber('version')->middleware('throttle:3,1')
            ->name('global-module-pricing.versions.rollback');
        Route::post('/global-module-pricing/versions/{version}/reject', [PlatformGlobalModulePricingController::class, 'rejectVersion'])
            ->whereNumber('version')->middleware('throttle:5,1')
            ->name('global-module-pricing.versions.reject');
        Route::get('/commercial-catalog', [PlatformCommercialCatalogController::class, 'index'])->name('commercial-catalog.index');
        Route::post('/commercial-catalog/{businessType}/baseline', [PlatformCommercialCatalogController::class, 'bootstrapBaseline'])
            ->middleware('throttle:3,1')
            ->name('commercial-catalog.baseline');
        Route::post('/commercial-catalog/{businessType}/versions', [PlatformCommercialCatalogController::class, 'captureVersion'])
            ->middleware('throttle:10,1')
            ->name('commercial-catalog.versions.store');
        Route::post('/commercial-catalog/{businessType}/versions/{version}/price-rules', [PlatformCommercialCatalogController::class, 'storeDraftPriceRule'])
            ->whereNumber('version')
            ->middleware('throttle:10,1')
            ->name('commercial-catalog.versions.price-rules.store');
        Route::post('/commercial-catalog/{businessType}/versions/{version}/price-rules/replace', [PlatformCommercialCatalogController::class, 'replaceDraftPriceRule'])
            ->whereNumber('version')
            ->middleware('throttle:10,1')
            ->name('commercial-catalog.versions.price-rules.replace');
        Route::post('/commercial-catalog/{businessType}/versions/{version}/price-rules/deactivate', [PlatformCommercialCatalogController::class, 'deactivateDraftPriceRule'])
            ->whereNumber('version')
            ->middleware('throttle:10,1')
            ->name('commercial-catalog.versions.price-rules.deactivate');
        Route::post('/commercial-catalog/{businessType}/versions/{version}/base-prices', [PlatformCommercialCatalogController::class, 'storeDraftBasePrice'])
            ->whereNumber('version')
            ->middleware('throttle:10,1')
            ->name('commercial-catalog.versions.base-prices.store');
        Route::post('/commercial-catalog/{businessType}/versions/{version}/modules/{module}/prices', [PlatformCommercialCatalogController::class, 'storeDraftModulePrice'])
            ->whereNumber('version')
            ->whereNumber('module')
            ->middleware('throttle:10,1')
            ->name('commercial-catalog.versions.modules.prices.store');
        Route::post('/commercial-catalog/{businessType}/versions/{version}/modules/{module}/prices/replace', [PlatformCommercialCatalogController::class, 'replaceDraftModulePrice'])
            ->whereNumber('version')
            ->whereNumber('module')
            ->middleware('throttle:10,1')
            ->name('commercial-catalog.versions.modules.prices.replace');
        Route::post('/commercial-catalog/{businessType}/versions/{version}/modules/{module}/rule', [PlatformCommercialCatalogController::class, 'storeDraftModuleRule'])
            ->whereNumber('version')
            ->whereNumber('module')
            ->middleware('throttle:15,1')
            ->name('commercial-catalog.versions.modules.rule');
        Route::post('/commercial-catalog/{businessType}/versions/{version}/validate', [PlatformCommercialCatalogController::class, 'validateVersion'])
            ->whereNumber('version')
            ->middleware('throttle:15,1')
            ->name('commercial-catalog.versions.validate');
        Route::post('/commercial-catalog/{businessType}/versions/{version}/submit', [PlatformCommercialCatalogController::class, 'submitVersion'])
            ->whereNumber('version')
            ->middleware('throttle:10,1')
            ->name('commercial-catalog.versions.submit');
        Route::post('/commercial-catalog/{businessType}/versions/{version}/approve', [PlatformCommercialCatalogController::class, 'approveVersion'])
            ->whereNumber('version')
            ->middleware('throttle:5,1')
            ->name('commercial-catalog.versions.approve');
        Route::post('/commercial-catalog/{businessType}/versions/{version}/publish', [PlatformCommercialCatalogController::class, 'publishVersion'])
            ->whereNumber('version')
            ->middleware('throttle:3,1')
            ->name('commercial-catalog.versions.publish');
        Route::post('/commercial-catalog/{businessType}/versions/{version}/reject', [PlatformCommercialCatalogController::class, 'rejectVersion'])
            ->whereNumber('version')
            ->middleware('throttle:5,1')
            ->name('commercial-catalog.versions.reject');
        Route::post('/commercial-catalog/{businessType}/versions/{version}/renewal-preview', [PlatformCommercialCatalogController::class, 'previewRenewalImpact'])
            ->whereNumber('version')
            ->middleware('throttle:5,1')
            ->name('commercial-catalog.versions.renewal-preview');
        Route::post('/commercial-catalog/{businessType}/preview', [PlatformCommercialCatalogController::class, 'previewQuote'])->name('commercial-catalog.preview');
        Route::post('/commercial-catalog/{businessType}/base-prices', [PlatformCommercialCatalogController::class, 'storeBasePrice'])->name('commercial-catalog.base-prices.store');
        Route::delete('/commercial-catalog/{businessType}/base-prices/{price}', [PlatformCommercialCatalogController::class, 'deactivateBasePrice'])->name('commercial-catalog.base-prices.destroy');
        Route::put('/commercial-catalog/{businessType}/modules/{module}/rule', [PlatformCommercialCatalogController::class, 'storeModuleRule'])->name('commercial-catalog.modules.rule');
        Route::post('/commercial-catalog/{businessType}/modules/{module}/prices', [PlatformCommercialCatalogController::class, 'storeModulePrice'])->name('commercial-catalog.modules.prices.store');
        Route::delete('/commercial-catalog/{businessType}/module-prices/{price}', [PlatformCommercialCatalogController::class, 'deactivateModulePrice'])->name('commercial-catalog.modules.prices.destroy');
        Route::post('/commercial-catalog/{businessType}/price-rules', [PlatformCommercialCatalogController::class, 'storePriceRule'])->name('commercial-catalog.price-rules.store');
        Route::delete('/commercial-catalog/{businessType}/price-rules/{rule}', [PlatformCommercialCatalogController::class, 'deactivatePriceRule'])->name('commercial-catalog.price-rules.destroy');
        Route::put('/modules/{module}', [PlatformGlobalModuleController::class, 'update'])->name('modules.update');
        Route::post('/modules/{module}/prices', [PlatformGlobalModuleController::class, 'storePrice'])->name('modules.prices.store');
        Route::delete('/modules/{module}/prices/{price}', [PlatformGlobalModuleController::class, 'destroyPrice'])->name('modules.prices.destroy');
        Route::get('/broadcasts', [PlatformBroadcastController::class, 'index'])->name('broadcasts.index');
        Route::post('/broadcasts', [PlatformBroadcastController::class, 'store'])->name('broadcasts.store');
        Route::put('/settings', [PlatformSettingsController::class, 'update'])->name('settings.update');
        Route::patch('/support/{ticket}', [SupportTicketController::class, 'update'])->name('support.update');
        Route::post('/support/{ticketId}/reply', [SupportTicketController::class, 'reply'])->name('support.reply');
        Route::patch('/businesses/{tenant}/status', [PlatformBusinessController::class, 'toggleStatus'])
            ->name('businesses.toggle-status');
        Route::get('/plans', [PlanAdminController::class, 'index'])->name('plans.index');
        Route::get('/plans/create', [PlanAdminController::class, 'create'])->name('plans.create');
        Route::post('/plans', [PlanAdminController::class, 'store'])->name('plans.store');
        Route::get('/plans/{plan}/edit', [PlanAdminController::class, 'edit'])->name('plans.edit');
        Route::put('/plans/{plan}', [PlanAdminController::class, 'update'])->name('plans.update');
        Route::patch('/plans/{plan}/toggle', [PlanAdminController::class, 'toggle'])->name('plans.toggle');
    });

Route::middleware(['auth', 'verified', 'platform'])
    ->get('/public/admin', fn (Request $request): RedirectResponse => redirect()->route(
        'admin.dashboard',
        $request->only('locale'),
    ))
    ->name('admin.public-alias');

Route::middleware(['auth', 'verified', 'platform'])
    ->get('/public/admin/two-factor', fn (Request $request): RedirectResponse => redirect()->route(
        'admin.two-factor.index',
        $request->only('locale'),
    ))
    ->name('admin.public-two-factor-alias');

Route::middleware(['auth', 'verified', 'platform'])
    ->get('/public/admin/businesses', fn (Request $request): RedirectResponse => redirect()->route(
        'admin.businesses.index',
        $request->only('locale', 'search', 'archived', 'page'),
    ))
    ->name('admin.public-businesses-alias');

Route::middleware(['auth', 'verified', 'platform'])
    ->get('/public/admin/users', fn (Request $request): RedirectResponse => redirect()->route(
        'admin.users.index',
        $request->only('locale', 'search', 'filter', 'page'),
    ))
    ->name('admin.public-users-alias');

Route::middleware(['auth', 'verified', 'platform'])
    ->get('/public/admin/subscriptions', fn (Request $request): RedirectResponse => redirect()->route(
        'admin.subscriptions.index',
        $request->only('locale', 'search', 'status', 'page'),
    ))
    ->name('admin.public-subscriptions-alias');

Route::middleware(['auth', 'verified', 'platform'])
    ->get('/public/admin/payments', fn (Request $request): RedirectResponse => redirect()->route(
        'admin.payments.index',
        $request->only('locale', 'search', 'status', 'provider', 'page'),
    ))
    ->name('admin.public-payments-alias');

Route::middleware(['auth', 'verified'])->post('/impersonation/stop', [PlatformImpersonationController::class, 'stop'])
    ->name('platform.impersonation.stop');

Route::post('/webhooks/kashier', KashierWebhookController::class)
    ->middleware('throttle:60,1')
    ->name('webhooks.kashier');

Route::match(['get', 'post'], '/webhooks/whatsapp', WhatsAppWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('webhooks.whatsapp');

Route::match(['get', 'post'], '/payments/kashier/return', KashierReturnController::class)
    ->name('payments.kashier.return');

Route::middleware('module:appointments')->prefix('{tenant:slug}/book')->group(function (): void {
    Route::get('/', [PublicBookingController::class, 'show'])
        ->name('public.booking.canonical.show');

    Route::post('/assistant/conversations', [PublicAssistantController::class, 'start'])
        ->middleware('throttle:5,1')
        ->name('public.booking.assistant.start');

    Route::post('/assistant/conversations/{conversation}/messages', [PublicAssistantController::class, 'message'])
        ->whereUuid('conversation')
        ->middleware('throttle:20,1')
        ->name('public.booking.assistant.message');

    Route::get('/availability', [PublicBookingController::class, 'availability'])
        ->middleware('throttle:60,1')
        ->name('public.booking.canonical.availability');

    Route::post('/', [PublicBookingController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('public.booking.canonical.store');

    Route::get('/confirmation/{booking}', [PublicBookingController::class, 'confirmation'])
        ->middleware('signed')
        ->name('public.booking.canonical.confirmation');

    Route::post('/retry-payment/{booking}', [PublicBookingController::class, 'retryPayment'])
        ->middleware(['signed', 'throttle:5,1'])
        ->name('public.booking.canonical.retry-payment');
});

Route::middleware('module:appointments')->prefix('book/{tenant:slug}')->group(function (): void {
    Route::get('/', [PublicBookingController::class, 'show'])
        ->name('public.booking.show');

    Route::get('/availability', [PublicBookingController::class, 'availability'])
        ->middleware('throttle:60,1')
        ->name('public.booking.availability');

    Route::post('/bookings', [PublicBookingController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('public.booking.store');

    Route::get('/confirmation/{booking}', [PublicBookingController::class, 'confirmation'])
        ->middleware('signed')
        ->name('public.booking.confirmation');
});
