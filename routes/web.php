<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\AgentRegisterController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\Customer\BookingController as CustomerBooking;
use App\Http\Controllers\Customer\ProfileController as CustomerProfile;
use App\Http\Controllers\Account\PasswordController as AccountPassword;
use App\Http\Controllers\Customer\TicketController as CustomerTicket;
use App\Http\Controllers\Agent\PushController;
use App\Http\Controllers\Agent\DashboardController as AgentDashboard;
use App\Http\Controllers\Customer\DashboardController as CustomerDashboard;
use App\Http\Controllers\Hq\DashboardController as HqDashboard;
use App\Http\Controllers\Admin\DashboardController as AdminDashboard;
use App\Http\Controllers\Provider\DashboardController as ProviderDashboard;
use App\Http\Controllers\Manage\ProviderController as ManageProvider;
use App\Http\Controllers\Manage\PackageController as ManagePackage;
use App\Http\Controllers\Manage\CustomerController as ManageCustomer;
use App\Http\Controllers\Manage\AgentController as ManageAgent;
use App\Http\Controllers\Manage\CompanyController as ManageCompany;
use App\Http\Controllers\Manage\BookingController as ManageBooking;
use App\Http\Controllers\Agent\BookingController as AgentBooking;
use App\Http\Controllers\Agent\CustomerController as AgentCustomer;
use App\Http\Controllers\Provider\BookingController as ProviderBooking;
use App\Http\Controllers\BookingDocumentController;
use App\Http\Controllers\Manage\PaymentController as ManagePayment;
use App\Http\Controllers\Manage\FinanceController as ManageFinance;
use App\Http\Controllers\PaymentGatewayController;
use App\Http\Controllers\Manage\CommissionController as ManageCommission;
use App\Http\Controllers\Manage\WithdrawalController as ManageWithdrawal;
use App\Http\Controllers\Agent\WalletController as AgentWallet;
use App\Http\Controllers\Agent\CardController as AgentCard;
use App\Http\Controllers\CardController as PublicCard;
use App\Http\Controllers\Manage\CardController as ManageCard;
use App\Http\Controllers\Agent\GamificationController as AgentGame;
use App\Http\Controllers\Manage\RedemptionController as ManageRedemption;
use App\Http\Controllers\Manage\CouponController as ManageCoupon;
use App\Http\Controllers\Manage\BannerController as ManageBanner;
use App\Http\Controllers\Manage\MarketingMaterialController as ManageMaterial;
use App\Http\Controllers\Manage\TicketController as ManageTicket;
use App\Http\Controllers\Manage\BroadcastController as ManageBroadcast;
use App\Http\Controllers\Agent\MarketingController as AgentMarketing;
use App\Http\Controllers\Agent\TicketController as AgentTicket;
use App\Http\Controllers\Manage\ReportController as ManageReport;
use App\Http\Controllers\Manage\PaymentGatewayController as ManagePaymentGateway;
use App\Http\Controllers\Manage\AiAssistantController as ManageAiAssistant;
use App\Http\Controllers\Manage\EmailSettingsController as ManageEmailSettings;
use App\Http\Controllers\Manage\EmailLogController as ManageEmailLog;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Manage\AiConversationController as ManageAiConversation;
use App\Http\Controllers\Manage\AiUsageController as ManageAiUsage;
use App\Http\Controllers\AssistantController;
use App\Http\Controllers\NotificationController;

/*
|--------------------------------------------------------------------------
| Public landing
|--------------------------------------------------------------------------
*/
Route::get('/', [CatalogController::class, 'home'])->name('home');

/*
|--------------------------------------------------------------------------
| Customer portal  (public — /login)
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->defaults('portal', 'customer')->name('login');
    Route::post('/login', [LoginController::class, 'login'])->defaults('portal', 'customer')->middleware('throttle:5,1');
    Route::get('/register', [RegisterController::class, 'show'])->name('register');
    Route::post('/register', [RegisterController::class, 'register'])->middleware('throttle:5,1');

    // Forgot password — customer accounts only (agents and staff are reset by HQ).
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:5,1')->name('password.store');
});

// Public package catalog (browsable without an account)
Route::get('/packages', [CatalogController::class, 'index'])->name('catalog.index');
Route::get('/packages/{slug}', [CatalogController::class, 'show'])->name('catalog.show');

// Profile is shared: customers get their passport/address form, agents and staff get a
// name/phone/title form. Same URL and route names; the controller picks the view by account type.
Route::middleware(['auth', 'role:customer,agent,super_admin,hq,admin'])->prefix('account')->name('customer.')->group(function () {
    Route::get('/profile', [CustomerProfile::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [CustomerProfile::class, 'update'])->name('profile.update');

    Route::get('/password', [AccountPassword::class, 'edit'])->name('password.edit');
    Route::put('/password', [AccountPassword::class, 'update'])->name('password.update');
});

Route::middleware(['auth', 'role:customer'])->prefix('account')->name('customer.')->group(function () {
    Route::get('/', [CustomerDashboard::class, 'index'])->name('dashboard');

    Route::get('/bookings', [CustomerBooking::class, 'index'])->name('bookings.index');
    Route::get('/bookings/create', [CustomerBooking::class, 'create'])->name('bookings.create');
    Route::post('/bookings', [CustomerBooking::class, 'store'])->name('bookings.store');
    Route::get('/bookings/{booking}', [CustomerBooking::class, 'show'])->name('bookings.show');
    Route::post('/bookings/{booking}/payment', [CustomerBooking::class, 'uploadPayment'])->name('bookings.payment');

    Route::get('/tickets', [CustomerTicket::class, 'index'])->name('tickets.index');
    Route::get('/tickets/create', [CustomerTicket::class, 'create'])->name('tickets.create');
    Route::post('/tickets', [CustomerTicket::class, 'store'])->name('tickets.store');
    Route::get('/tickets/{ticket}', [CustomerTicket::class, 'show'])->name('tickets.show');
    Route::post('/tickets/{ticket}/reply', [CustomerTicket::class, 'reply'])->name('tickets.reply');
});
Route::post('/logout', [LoginController::class, 'logout'])->defaults('portal', 'customer')->name('logout');

/*
|--------------------------------------------------------------------------
| Agent portal  (/agent/login) — uses blue mobile mockups
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->prefix('agent')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->defaults('portal', 'agent')->name('agent.login');
    Route::post('/login', [LoginController::class, 'login'])->defaults('portal', 'agent')->middleware('throttle:5,1');
    // Self-signup — lands `pending`, HQ approves in /manage/agents before the account can sign in.
    Route::get('/register', [AgentRegisterController::class, 'show'])->name('agent.register');
    Route::post('/register', [AgentRegisterController::class, 'register'])->middleware('throttle:5,1');
});
// Public digital business card — read-only, active agents only (see CardController).
Route::get('/card/{agentCode}', [PublicCard::class, 'show'])->name('card.public')->where('agentCode', '[A-Za-z0-9-]+');
Route::get('/card/{agentCode}/vcard', [PublicCard::class, 'vcard'])->name('card.vcard')->where('agentCode', '[A-Za-z0-9-]+');
Route::get('/card/staff/{user}', [PublicCard::class, 'staff'])->name('card.staff')->whereNumber('user');
Route::get('/card/staff/{user}/vcard', [PublicCard::class, 'staffVcard'])->name('card.staff.vcard')->whereNumber('user');

Route::middleware(['auth', 'role:agent'])->prefix('agent')->name('agent.')->group(function () {
    Route::get('/dashboard', [AgentDashboard::class, 'index'])->name('dashboard');

    // Agents register and manage their own customers
    Route::get('/customers', [AgentCustomer::class, 'index'])->name('customers.index');
    Route::get('/customers/create', [AgentCustomer::class, 'create'])->name('customers.create');
    Route::post('/customers', [AgentCustomer::class, 'store'])->name('customers.store');
    Route::get('/customers/{customer}/edit', [AgentCustomer::class, 'edit'])->name('customers.edit');
    Route::put('/customers/{customer}', [AgentCustomer::class, 'update'])->name('customers.update');

    // Its own path, not /bookings/upcoming — that would be captured by {booking}.
    Route::get('/upcoming', [AgentBooking::class, 'upcoming'])->name('upcoming');
    Route::get('/bookings', [AgentBooking::class, 'index'])->name('bookings.index');
    Route::get('/bookings/create', [AgentBooking::class, 'create'])->name('bookings.create');
    Route::post('/bookings', [AgentBooking::class, 'store'])->name('bookings.store');
    Route::get('/bookings/{booking}', [AgentBooking::class, 'show'])->name('bookings.show');
    Route::post('/bookings/{booking}/payment', [AgentBooking::class, 'uploadPayment'])->name('bookings.payment');
    // A free-text line to admin, kept apart from the customer's special requests.
    Route::post('/bookings/{booking}/note', [AgentBooking::class, 'saveNote'])->name('bookings.note');

    // Revision loop — editable in `draft` + `needs_revision` only (Planning §13.8 Q1).
    Route::get('/bookings/{booking}/edit', [AgentBooking::class, 'edit'])->name('bookings.edit');
    Route::post('/bookings/{booking}/draft', [AgentBooking::class, 'saveDraft'])->name('bookings.draft');
    Route::delete('/bookings/{booking}/draft', [AgentBooking::class, 'discardDraft'])->name('bookings.draft.discard');
    Route::get('/bookings/{booking}/draft-slip', [AgentBooking::class, 'draftSlip'])->name('bookings.draft-slip');
    // POST stages then redirects to the GET, so refreshing the diff never re-posts the form.
    Route::post('/bookings/{booking}/review', [AgentBooking::class, 'stageForReview'])->name('bookings.review');
    Route::get('/bookings/{booking}/review', [AgentBooking::class, 'review'])->name('bookings.review.show');
    Route::get('/bookings/{booking}/confirm', [AgentBooking::class, 'confirm'])->name('bookings.confirm');
    Route::post('/bookings/{booking}/resubmit', [AgentBooking::class, 'resubmit'])->name('bookings.resubmit');
    Route::get('/bookings/{booking}/submitted', [AgentBooking::class, 'submitted'])->name('bookings.submitted');
    // Confirmed bookings are never edited in place — the agent asks, HQ approves.
    Route::post('/bookings/{booking}/amendment', [AgentBooking::class, 'requestAmendment'])->name('bookings.amendment');

    // The agent may cancel; only HQ may pay anything back (see the refund group below).
    Route::post('/bookings/{booking}/cancel', [AgentBooking::class, 'cancel'])->name('bookings.cancel');

    // Wallet / commission / network
    Route::get('/wallet', [AgentWallet::class, 'index'])->name('wallet.index');
    Route::post('/wallet/withdraw', [AgentWallet::class, 'withdraw'])->name('wallet.withdraw');
    Route::get('/commissions', [AgentWallet::class, 'commissions'])->name('commissions');
    Route::get('/network', [AgentWallet::class, 'network'])->name('network');

    // Digital business card — the agent edits title/phone; the public page is /card/{agent_code}.
    Route::get('/card', [AgentCard::class, 'show'])->name('card');
    Route::put('/card', [AgentCard::class, 'update'])->name('card.update');

    // Gamification
    Route::post('/checkin', [AgentGame::class, 'checkin'])->name('checkin');
    Route::post('/missions/{mission}/complete', [AgentGame::class, 'completeMission'])->name('missions.complete');
    Route::post('/redeem', [AgentGame::class, 'redeem'])->name('redeem');
    Route::get('/leaderboard', [AgentGame::class, 'leaderboard'])->name('leaderboard');
    Route::get('/achievements', [AgentGame::class, 'achievements'])->name('achievements');

    // Marketing + support + notifications
    Route::get('/marketing', [AgentMarketing::class, 'index'])->name('marketing.index');
    Route::get('/marketing/{material}/download', [AgentMarketing::class, 'download'])->name('marketing.download');
    Route::get('/tickets', [AgentTicket::class, 'index'])->name('tickets.index');
    Route::get('/tickets/create', [AgentTicket::class, 'create'])->name('tickets.create');
    Route::post('/tickets', [AgentTicket::class, 'store'])->name('tickets.store');
    Route::get('/tickets/{ticket}', [AgentTicket::class, 'show'])->name('tickets.show');
    Route::post('/tickets/{ticket}/reply', [AgentTicket::class, 'reply'])->name('tickets.reply');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications');

    Route::post('/logout', [LoginController::class, 'logout'])->defaults('portal', 'agent')->name('logout');

    // Web push opt-in — the device registers its subscription against the signed-in agent.
    Route::post('/push/subscribe', [PushController::class, 'subscribe'])->name('push.subscribe');
    Route::post('/push/unsubscribe', [PushController::class, 'unsubscribe'])->name('push.unsubscribe');
});

/*
|--------------------------------------------------------------------------
| Provider portal  (/provider/login)
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->prefix('provider')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->defaults('portal', 'provider')->name('provider.login');
    Route::post('/login', [LoginController::class, 'login'])->defaults('portal', 'provider')->middleware('throttle:5,1');
});
Route::middleware(['auth', 'role:provider'])->prefix('provider')->name('provider.')->group(function () {
    Route::get('/dashboard', [ProviderDashboard::class, 'index'])->name('dashboard');

    Route::get('/bookings', [ProviderBooking::class, 'index'])->name('bookings.index');
    Route::get('/bookings/{booking}', [ProviderBooking::class, 'show'])->name('bookings.show');
    Route::post('/bookings/{booking}/respond', [ProviderBooking::class, 'respond'])->name('bookings.respond');

    Route::post('/logout', [LoginController::class, 'logout'])->defaults('portal', 'provider')->name('logout');
});

/*
|--------------------------------------------------------------------------
| Staff back-office — HQ + Admin (/admin/login, /hq/login)
| Single staff guard, separated from Agent/Customer, gated by RBAC role
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->group(function () {
    Route::get('/admin/login', [LoginController::class, 'show'])->defaults('portal', 'staff')->name('admin.login');
    Route::post('/admin/login', [LoginController::class, 'login'])->defaults('portal', 'staff')->middleware('throttle:5,1');
    // /hq/login shares the same staff login screen
    Route::get('/hq/login', [LoginController::class, 'show'])->defaults('portal', 'staff')->name('hq.login');
});

Route::middleware(['auth', 'role:super_admin,hq'])->prefix('hq')->name('hq.')->group(function () {
    Route::get('/dashboard', [HqDashboard::class, 'index'])->name('dashboard');
});

Route::middleware(['auth', 'role:admin,super_admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [AdminDashboard::class, 'index'])->name('dashboard');
});

Route::middleware(['auth', 'role:super_admin,hq,admin'])->group(function () {
    Route::post('/staff/logout', [LoginController::class, 'logout'])->defaults('portal', 'staff')->name('staff.logout');

    // Core Catalog management (shared by HQ + Admin). `perm` enforces per-section RBAC for admin staff.
    Route::middleware('perm')->prefix('manage')->name('manage.')->group(function () {
        // Every staff role has its own card. Not a permissioned section, so no `perm` entry is needed.
        Route::get('card', [ManageCard::class, 'show'])->name('card');
        Route::put('card', [ManageCard::class, 'update'])->name('card.update');

        // Staff & access control — super_admin & hq only (not delegatable).
        Route::middleware('role:super_admin,hq')->group(function () {
            Route::resource('staff', \App\Http\Controllers\Manage\StaffController::class)->except('show');
        });

        Route::get('company', [ManageCompany::class, 'edit'])->name('company.edit');
        Route::put('company', [ManageCompany::class, 'update'])->name('company.update');

        Route::resource('providers', ManageProvider::class)->except('show');
        Route::resource('customers', ManageCustomer::class)->except('show');
        Route::resource('packages', ManagePackage::class);

        // Agents (MLM network)
        Route::get('agents', [ManageAgent::class, 'index'])->name('agents.index');
        Route::get('agents/create', [ManageAgent::class, 'create'])->name('agents.create');
        Route::post('agents', [ManageAgent::class, 'store'])->name('agents.store');
        Route::post('agents/tier-rules', [ManageAgent::class, 'saveTierRules'])->name('agents.tier-rules');
        Route::post('agents/recalculate', [ManageAgent::class, 'recalculate'])->name('agents.recalculate');
        Route::post('agents/push-test', [ManageAgent::class, 'pushTest'])->name('agents.push-test');
        Route::get('agents/{agent}', [ManageAgent::class, 'show'])->name('agents.show');
        Route::put('agents/{agent}', [ManageAgent::class, 'update'])->name('agents.update');
        // Setting another person's password is a credential action — super_admin & hq only, not delegatable.
        Route::put('agents/{agent}/password', [ManageAgent::class, 'resetPassword'])
            ->middleware('role:super_admin,hq')->name('agents.password');

        // Booking engine
        Route::get('bookings', [ManageBooking::class, 'index'])->name('bookings.index');
        Route::get('bookings/create', [ManageBooking::class, 'create'])->name('bookings.create');
        Route::post('bookings', [ManageBooking::class, 'store'])->name('bookings.store');
        Route::get('bookings/{booking}', [ManageBooking::class, 'show'])->name('bookings.show');
        Route::post('bookings/{booking}/submit', [ManageBooking::class, 'submitToProvider'])->name('bookings.submit');
        Route::post('bookings/{booking}/confirm', [ManageBooking::class, 'confirm'])->name('bookings.confirm');
        // Internal — the resort invoice never reaches an agent portal route.
        Route::post('bookings/{booking}/resort-invoice', [ManageBooking::class, 'uploadResortInvoice'])->name('bookings.resort-invoice');
        Route::post('bookings/{booking}/revision', [ManageBooking::class, 'requestRevision'])->name('bookings.revision');
        Route::post('bookings/{booking}/remark', [ManageBooking::class, 'saveRemark'])->name('bookings.remark');
        // Staff price items. Included items move the total and commission; excluded ones don't.
        Route::post('bookings/{booking}/items', [ManageBooking::class, 'addItem'])->name('bookings.items.store');
        Route::patch('bookings/{booking}/items/{item}', [ManageBooking::class, 'updateItem'])->name('bookings.items.update');
        Route::delete('bookings/{booking}/items/{item}', [ManageBooking::class, 'deleteItem'])->name('bookings.items.destroy');
        // Some passengers put their trip off. The booking stays confirmed; they are redated onto their own departure.
        Route::post('bookings/{booking}/postpone-pax', [ManageBooking::class, 'postponePax'])->name('bookings.postpone-pax');
        Route::post('bookings/{booking}/postponements/{postponement}/redate', [ManageBooking::class, 'redatePax'])->name('bookings.postponements.redate');
        // Name stays under `bookings.` — EnsurePermission maps the section off that segment.
        Route::get('bookings/{booking}/versions/{version}', [ManageBooking::class, 'version'])->name('bookings.versions.show');
        Route::post('bookings/{booking}/amendments/{amendment}/approve', [ManageBooking::class, 'approveAmendment'])->name('bookings.amendments.approve');
        Route::post('bookings/{booking}/amendments/{amendment}/reject', [ManageBooking::class, 'rejectAmendment'])->name('bookings.amendments.reject');
        Route::post('bookings/{booking}/reject', [ManageBooking::class, 'reject'])->name('bookings.reject');
        Route::post('bookings/{booking}/complete', [ManageBooking::class, 'complete'])->name('bookings.complete');
        Route::post('bookings/{booking}/cancel', [ManageBooking::class, 'cancel'])->name('bookings.cancel');
        Route::post('bookings/{booking}/note', [ManageBooking::class, 'addNote'])->name('bookings.note');
        Route::post('bookings/{booking}/payment', [ManageBooking::class, 'recordPayment'])->name('bookings.payment');

        // Payments
        Route::get('payments', [ManagePayment::class, 'index'])->name('payments.index');
        Route::post('payments/{payment}/verify', [ManagePayment::class, 'verify'])->name('payments.verify');
        Route::post('payments/{payment}/reject', [ManagePayment::class, 'reject'])->name('payments.reject');

        // Finance
        Route::get('finance', [ManageFinance::class, 'dashboard'])->name('finance.dashboard');

        // Refunds pay money back out, so the whole workflow is HQ/super-admin only —
        // an agent may cancel a booking, but only HQ decides what goes back.
        Route::middleware('role:super_admin,hq')->group(function () {
            Route::get('finance/refunds', [ManageFinance::class, 'refunds'])->name('finance.refunds');
            Route::post('bookings/{booking}/refund', [ManageFinance::class, 'requestRefund'])->name('bookings.refund');
            Route::post('finance/refunds/{refund}/approve', [ManageFinance::class, 'approveRefund'])->name('finance.refunds.approve');
            Route::post('finance/refunds/{refund}/reject', [ManageFinance::class, 'rejectRefund'])->name('finance.refunds.reject');
            Route::post('finance/refunds/{refund}/process', [ManageFinance::class, 'processRefund'])->name('finance.refunds.process');
        });

        // Commission (dynamic-depth MLM)
        Route::get('commission', [ManageCommission::class, 'index'])->name('commission.index');
        Route::post('commission/{commission}/approve', [ManageCommission::class, 'approve'])->name('commission.approve');
        Route::post('commission/{commission}/reject', [ManageCommission::class, 'reject'])->name('commission.reject');
        Route::post('commission/approve-period', [ManageCommission::class, 'approvePeriod'])->name('commission.approve-period');
        Route::get('commission-levels', [ManageCommission::class, 'levels'])->name('commission.levels');
        Route::post('commission-levels', [ManageCommission::class, 'storeLevel'])->name('commission.levels.store');
        Route::put('commission-levels/{level}', [ManageCommission::class, 'updateLevel'])->name('commission.levels.update');
        Route::delete('commission-levels/{level}', [ManageCommission::class, 'destroyLevel'])->name('commission.levels.destroy');
        Route::post('commission-settings', [ManageCommission::class, 'saveSettings'])->name('commission.settings');
        Route::post('commission-hq', [ManageCommission::class, 'saveHqCommission'])->name('commission.hq');

        // Withdrawals
        Route::get('withdrawals', [ManageWithdrawal::class, 'index'])->name('withdrawals.index');
        Route::post('withdrawals/{withdrawal}/approve', [ManageWithdrawal::class, 'approve'])->name('withdrawals.approve');
        Route::post('withdrawals/{withdrawal}/paid', [ManageWithdrawal::class, 'markPaid'])->name('withdrawals.paid');
        Route::post('withdrawals/{withdrawal}/reject', [ManageWithdrawal::class, 'reject'])->name('withdrawals.reject');

        // Reward redemptions
        Route::get('redemptions', [ManageRedemption::class, 'index'])->name('redemptions.index');
        Route::post('redemptions/{redemption}/approve', [ManageRedemption::class, 'approve'])->name('redemptions.approve');
        Route::post('redemptions/{redemption}/fulfill', [ManageRedemption::class, 'fulfill'])->name('redemptions.fulfill');
        Route::post('redemptions/{redemption}/reject', [ManageRedemption::class, 'reject'])->name('redemptions.reject');

        // Marketing
        Route::get('coupons', [ManageCoupon::class, 'index'])->name('coupons.index');
        Route::post('coupons', [ManageCoupon::class, 'store'])->name('coupons.store');
        Route::put('coupons/{coupon}', [ManageCoupon::class, 'update'])->name('coupons.update');
        Route::delete('coupons/{coupon}', [ManageCoupon::class, 'destroy'])->name('coupons.destroy');
        Route::get('banners', [ManageBanner::class, 'index'])->name('banners.index');
        Route::post('banners', [ManageBanner::class, 'store'])->name('banners.store');
        Route::put('banners/{banner}', [ManageBanner::class, 'update'])->name('banners.update');
        Route::delete('banners/{banner}', [ManageBanner::class, 'destroy'])->name('banners.destroy');
        Route::get('materials', [ManageMaterial::class, 'index'])->name('materials.index');
        Route::post('materials', [ManageMaterial::class, 'store'])->name('materials.store');
        Route::put('materials/{material}', [ManageMaterial::class, 'update'])->name('materials.update');
        Route::delete('materials/{material}', [ManageMaterial::class, 'destroy'])->name('materials.destroy');
        Route::get('broadcast', [ManageBroadcast::class, 'create'])->name('broadcast.create');
        Route::post('broadcast', [ManageBroadcast::class, 'send'])->name('broadcast.send');

        // Support tickets
        Route::get('tickets', [ManageTicket::class, 'index'])->name('tickets.index');
        Route::get('tickets/{ticket}', [ManageTicket::class, 'show'])->name('tickets.show');
        Route::post('tickets/{ticket}/reply', [ManageTicket::class, 'reply'])->name('tickets.reply');
        Route::post('tickets/{ticket}/status', [ManageTicket::class, 'status'])->name('tickets.status');

        // Payment gateway configuration — credentials are money-sensitive, so this is
        // HQ/super-admin only, unlike the rest of the /manage area.
        Route::middleware('role:super_admin,hq')->group(function () {
            Route::get('payment-gateway', [ManagePaymentGateway::class, 'edit'])->name('payment-gateway.edit');
            Route::put('payment-gateway', [ManagePaymentGateway::class, 'update'])->name('payment-gateway.update');
            Route::post('payment-gateway/test', [ManagePaymentGateway::class, 'test'])->name('payment-gateway.test');

            // Outgoing email (Resend.com): API key, sender and the on/off switch.
            Route::get('email-settings', [ManageEmailSettings::class, 'edit'])->name('email-settings.edit');
            Route::put('email-settings', [ManageEmailSettings::class, 'update'])->name('email-settings.update');
            Route::post('email-settings/test', [ManageEmailSettings::class, 'test'])
                ->middleware('throttle:5,1')->name('email-settings.test');
            Route::get('email-log', [ManageEmailLog::class, 'index'])->name('email-log.index');

            // AI assistant: provider keys, models, limits and the on/off switch (enhancement/)
            Route::get('ai-assistant', [ManageAiAssistant::class, 'edit'])->name('ai-assistant.edit');
            Route::put('ai-assistant', [ManageAiAssistant::class, 'update'])->name('ai-assistant.update');
            Route::post('ai-assistant/test', [ManageAiAssistant::class, 'test'])->name('ai-assistant.test');
            Route::post('ai-assistant/models/{provider}/refresh', [ManageAiAssistant::class, 'refresh'])->name('ai-assistant.models.refresh');
            Route::get('ai-assistant/conversations', [ManageAiConversation::class, 'index'])->name('ai-assistant.conversations');
            Route::get('ai-assistant/conversations/{conversation}', [ManageAiConversation::class, 'show'])->name('ai-assistant.conversation');
            Route::post('ai-assistant/conversations/{conversation}/draft', [ManageAiConversation::class, 'draft'])->name('ai-assistant.draft');
            Route::get('ai-assistant/usage', [ManageAiUsage::class, 'index'])->name('ai-assistant.usage');
        });

        // Reports & analytics
        Route::get('reports', [ManageReport::class, 'index'])->name('reports.index');
        Route::get('reports/{key}', [ManageReport::class, 'show'])->name('reports.show');
        Route::get('reports/{key}/export/{format}', [ManageReport::class, 'export'])->name('reports.export');
    });

    // Notifications (staff bell)
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('staff/push/subscribe', [PushController::class, 'subscribe'])->name('staff.push.subscribe');

    // Booking document download (staff)
    Route::get('documents/{document}/download', [BookingDocumentController::class, 'download'])->name('documents.download');
});

// Booking document download (agent / provider / customer share the same controller)
Route::middleware(['auth'])->get('my/documents/{document}/download', [BookingDocumentController::class, 'download'])->name('documents.download.portal');
Route::middleware(['auth'])->get('payments/{payment}/slip', [BookingDocumentController::class, 'slip'])->name('payments.slip');
// Date-change evidence — staff review it, the agent who filed it can re-check it.
Route::middleware(['auth'])->get('amendments/{amendment}/attachment', [BookingDocumentController::class, 'amendmentAttachment'])->name('amendments.attachment');

// Notification actions (any authenticated user)
Route::middleware(['auth'])->group(function () {
    Route::get('notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.readAll');
});

/*
|--------------------------------------------------------------------------
| FPX payment gateway (sandbox) — shared by staff / agent / customer
|--------------------------------------------------------------------------
*/
// Vendor webhook: server-to-server, no session, CSRF-exempt — the vendor SIGNATURE
// is the authentication (see bootstrap/app.php). Must sit outside the auth group.
// AI travel assistant: public widget endpoint, for visitors and logged-in customers (enhancement REQ-AI-001)
Route::post('assistant/message', [AssistantController::class, 'message'])
    ->name('assistant.message')->middleware('throttle:30,1');

Route::post('pay/webhook/{driver}', [PaymentGatewayController::class, 'webhook'])
    ->name('gateway.webhook')->middleware('throttle:60,1');
Route::get('pay/return/{driver}', [PaymentGatewayController::class, 'return'])
    ->name('gateway.return')->middleware('throttle:60,1');

Route::middleware(['auth'])->prefix('pay')->name('gateway.')->group(function () {
    Route::post('booking/{booking}/fpx', [PaymentGatewayController::class, 'initiate'])->name('initiate');
    Route::get('checkout/{ref}', [PaymentGatewayController::class, 'checkout'])->name('checkout');
    Route::post('callback/{ref}', [PaymentGatewayController::class, 'callback'])->name('callback')->middleware('throttle:30,1');
});
