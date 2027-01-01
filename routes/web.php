<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\KnowledgeFileController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\WebhookController;
use App\Http\Controllers\SystemActivityController;

// Public Auth Routes
Route::get('/', function () {
    return view('welcome');
})->name('login');
Route::get('/login', function () {
    return view('welcome');
});

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,10');
Route::get('/verify-email/{id}/{hash}', [AuthController::class, 'verifyEmail'])->name('verification.verify');

Route::get('/2fa/verify', [AuthController::class, 'show2faForm'])->middleware('auth');
Route::post('/2fa/verify', [AuthController::class, 'verify2fa'])->middleware('auth');
Route::post('/2fa/resend', [AuthController::class, 'resend2fa'])->middleware('auth');

// Public Client-Facing Routes (Secured by dedicated random tokens & anti-bot throttling)
Route::get('/api/public/calendar/{token}.ics', [CalendarController::class, 'export']);
Route::get('/q/{id}', [QuotationController::class, 'showPublic']);
Route::post('/q/{id}/approve', [QuotationController::class, 'approveQuotation'])->middleware('throttle:10,10');
Route::get('/inv/{id}', [\App\Http\Controllers\InvoiceController::class, 'showPublic']);
Route::get('/i/{id}', [\App\Http\Controllers\InvoiceController::class, 'showPublic']);
Route::match(['get', 'post'], '/api/public/wa/{secret}', [WebhookController::class, 'handle']);
Route::get('/progress/{uuid}', [\App\Http\Controllers\ProgressController::class, 'showPublic']);

// Public Client Review
Route::get('/review/{uuid?}', [\App\Http\Controllers\ClientReviewController::class, 'showPublic']);
Route::post('/review/{uuid?}', [\App\Http\Controllers\ClientReviewController::class, 'submitReview'])->middleware('throttle:public-form');

// Public Client Booking Form (BUG-37: rate-limited 5 requests per 10 mins per real IP)
Route::get('/book', [\App\Http\Controllers\PublicBookingController::class, 'showForm']);
Route::get('/book/{token}', [\App\Http\Controllers\PublicBookingController::class, 'showForm']);
Route::post('/book', [\App\Http\Controllers\PublicBookingController::class, 'submitForm'])->middleware('throttle:public-form');
Route::post('/book/{token}', [\App\Http\Controllers\PublicBookingController::class, 'submitForm'])->middleware('throttle:public-form');
Route::get('/booking/form', [\App\Http\Controllers\PublicBookingController::class, 'showForm']);
Route::get('/booking/form/{token}', [\App\Http\Controllers\PublicBookingController::class, 'showForm']);
Route::post('/booking/form', [\App\Http\Controllers\PublicBookingController::class, 'submitForm'])->middleware('throttle:public-form');
Route::post('/booking/form/{token}', [\App\Http\Controllers\PublicBookingController::class, 'submitForm'])->middleware('throttle:public-form');

// Team Invites & Self-Service Password Reset (48h/60m token, single-use)
Route::get('/invite/accept/{token}', [\App\Http\Controllers\TeamController::class, 'showAcceptInvite']);
Route::post('/invite/accept/{token}', [\App\Http\Controllers\TeamController::class, 'processAcceptInvite']);
Route::get('/reset-password/{token}', [\App\Http\Controllers\TeamController::class, 'showAcceptInvite']);
Route::post('/reset-password/{token}', [\App\Http\Controllers\TeamController::class, 'processAcceptInvite']);

// Protected Web Console Routes (Role-Enforced Server-Side RBAC)
Route::middleware(['auth', 'web_console'])->group(function () {
    // Unified WA Status Endpoint (BUG-11)
    Route::get('/api/wa/status', [AuthController::class, 'waStatus']);

    // Dashboard (All console roles; controller filters data by role)
    Route::get('/dashboard', function () { return view('dashboard'); })->middleware('role:owner,admin_cs,production,finance');
    Route::get('/api/dashboard/stats', [DashboardController::class, 'stats'])->middleware('role:owner,admin_cs,production,finance');

    // Leads CRM view & search (Owner, Admin CS, Finance read-only)
    Route::get('/leads', function () { return view('leads'); })->middleware('role:owner,admin_cs,finance');
    Route::get('/api/leads/search', [ChatController::class, 'searchLeads'])->middleware('role:owner,admin_cs,finance');
    Route::get('/api/chats', [ChatController::class, 'getChats'])->middleware('role:owner,admin_cs,finance');

    // Live Chat & Follow-Up (Owner & Admin CS only)
    Route::middleware('role:owner,admin_cs')->group(function () {
        Route::get('/chat', function () { return view('chat'); });
        Route::get('/api/chats/{id}', [ChatController::class, 'getMessages']);
        Route::post('/api/chats/{id}/send', [ChatController::class, 'sendMessage']);
        Route::post('/api/chats/{id}/takeover', [ChatController::class, 'toggleTakeover']);
        Route::post('/api/chats/{id}/clear-history', [ChatController::class, 'clearChatHistory']);
        Route::post('/api/chats/{id}/handler', [ChatController::class, 'setHandler']);
        Route::post('/api/chats', [ChatController::class, 'addChat']);
        Route::post('/api/chats/{id}/edit', [ChatController::class, 'editChat']);
        Route::delete('/api/chats/{id}', [ChatController::class, 'deleteChat']);

        Route::get('/followup', [\App\Http\Controllers\FollowUpController::class, 'index']);
        Route::post('/api/followup/settings', [\App\Http\Controllers\FollowUpController::class, 'saveSettings']);
        Route::post('/api/followup/toggle', [\App\Http\Controllers\FollowUpController::class, 'toggleSettings']);
        Route::get('/api/followup/preview/{level}', [\App\Http\Controllers\FollowUpController::class, 'previewManual']);
        Route::post('/api/followup/process/{level}', [\App\Http\Controllers\FollowUpController::class, 'processManual']);
    });

    // Booking & Production Views
    Route::get('/booking', function () { return view('booking'); })->middleware('role:owner,admin_cs,production,finance');
    Route::get('/api/bookings', [BookingController::class, 'getBookings'])->middleware('role:owner,admin_cs,production,finance');
    Route::get('/api/bookings/packages', [BookingController::class, 'getPackages'])->middleware('role:owner,admin_cs,production,finance');
    Route::post('/api/bookings/packages', [BookingController::class, 'savePackage'])->middleware('role:owner,admin_cs,finance');
    Route::delete('/api/bookings/packages/{id}', [BookingController::class, 'deletePackage'])->middleware('role:owner,admin_cs,finance');
    Route::get('/api/bookings/hpp-templates', [BookingController::class, 'getHppTemplates'])->middleware('role:owner,admin_cs,production,finance');
    Route::post('/api/bookings/hpp-templates', [BookingController::class, 'saveHppTemplates'])->middleware('role:owner,admin_cs,finance');
    Route::get('/api/bookings/crew-tariffs', [\App\Http\Controllers\FinanceController::class, 'getCrewTariffs'])->middleware('role:owner,admin_cs,production,finance');
    Route::post('/api/bookings', [BookingController::class, 'addBooking'])->middleware('role:owner,admin_cs,production');
    Route::delete('/api/bookings/{id}', [BookingController::class, 'deleteBooking'])->middleware('role:owner,admin_cs');
    Route::post('/api/bookings/{id}/verify-dp', [BookingController::class, 'verifyDp'])->middleware('role:owner,finance');

    // Progres Produksi & Evaluasi (Owner, Admin CS view, Production full)
    Route::get('/production', function () { return view('production'); })->middleware('role:owner,admin_cs,production');
    Route::get('/api/reviews', [\App\Http\Controllers\ClientReviewController::class, 'getReviews'])->middleware('role:owner,admin_cs,production');
    Route::post('/api/reviews', [\App\Http\Controllers\ClientReviewController::class, 'storeManual'])->middleware('role:owner,production');
    Route::delete('/api/reviews/{id}', [\App\Http\Controllers\ClientReviewController::class, 'deleteReview'])->middleware('role:owner,production');
    Route::get('/api/reviews/export/csv', [\App\Http\Controllers\ClientReviewController::class, 'exportCsv'])->middleware('role:owner,production');
    Route::get('/api/office-evaluations', [\App\Http\Controllers\OfficeEvaluationController::class, 'getEvaluations'])->middleware('role:owner,admin_cs,production');
    Route::post('/api/office-evaluations', [\App\Http\Controllers\OfficeEvaluationController::class, 'storeEvaluation'])->middleware('role:owner,production');
    Route::delete('/api/office-evaluations/{id}', [\App\Http\Controllers\OfficeEvaluationController::class, 'deleteEvaluation'])->middleware('role:owner,production');
    Route::get('/api/office-evaluations/export/csv', [\App\Http\Controllers\OfficeEvaluationController::class, 'exportCsv'])->middleware('role:owner,production');

    // Quotations (Owner & Admin CS full, Finance read-only)
    Route::get('/quotations', function () { return view('quotation'); })->middleware('role:owner,admin_cs,finance');
    Route::get('/api/quotations', [QuotationController::class, 'getQuotations'])->middleware('role:owner,admin_cs,finance');
    Route::post('/api/quotations', [QuotationController::class, 'addQuotation'])->middleware('role:owner,admin_cs');
    Route::post('/api/quotations/{id}/convert', [QuotationController::class, 'convertToBooking'])->middleware('role:owner,admin_cs');
    Route::post('/api/quotations/{id}/archive', [QuotationController::class, 'archiveQuotation'])->middleware('role:owner,admin_cs');
    Route::delete('/api/quotations/{id}', [QuotationController::class, 'deleteQuotation'])->middleware('role:owner,admin_cs');

    // Invoices (Owner & Finance full, Admin CS create draft/view)
    Route::middleware('role:owner,admin_cs,finance')->group(function () {
        Route::get('/invoice', function () { return view('invoice'); });
        Route::get('/invoices', function () { return view('invoice'); });
        Route::get('/api/invoices', [\App\Http\Controllers\InvoiceController::class, 'getInvoices']);
        Route::get('/api/invoices/settings', [\App\Http\Controllers\InvoiceController::class, 'getSettings']);
        Route::get('/api/invoices/packages', [\App\Http\Controllers\InvoiceController::class, 'getPackages']);
        Route::get('/api/invoices/{id}', [\App\Http\Controllers\InvoiceController::class, 'getInvoice']);
        Route::post('/api/invoices', [\App\Http\Controllers\InvoiceController::class, 'addInvoice']);
        Route::put('/api/invoices/{id}', [\App\Http\Controllers\InvoiceController::class, 'updateInvoice']);
        Route::post('/api/invoices/{id}/duplicate', [\App\Http\Controllers\InvoiceController::class, 'duplicateInvoice']);
    });

    Route::middleware('role:owner,finance')->group(function () {
        Route::get('/api/invoices/export/csv', [\App\Http\Controllers\InvoiceController::class, 'exportCsv']);
        Route::post('/api/invoices/save-package', [\App\Http\Controllers\InvoiceController::class, 'savePackage']);
        Route::delete('/api/invoices/packages/{id}', [\App\Http\Controllers\InvoiceController::class, 'deletePackage']);
        Route::post('/api/invoices/packages/{id}/delete', [\App\Http\Controllers\InvoiceController::class, 'deletePackage']);
        Route::post('/api/invoices/save-bank', [\App\Http\Controllers\InvoiceController::class, 'saveBank']);
        Route::post('/api/invoices/save-terms', [\App\Http\Controllers\InvoiceController::class, 'saveTerms']);
        Route::post('/api/invoices/save-business', [\App\Http\Controllers\InvoiceController::class, 'saveBusiness']);
        Route::post('/api/invoices/save-format', [\App\Http\Controllers\InvoiceController::class, 'saveFormat']);
        Route::delete('/api/invoices/{id}', [\App\Http\Controllers\InvoiceController::class, 'deleteInvoice']);
        Route::post('/api/invoices/{id}/mark-paid', [\App\Http\Controllers\InvoiceController::class, 'markPaid']);
        Route::post('/api/invoices/{id}/revert-paid', [\App\Http\Controllers\InvoiceController::class, 'revertPaid']);
        Route::post('/api/invoices/{id}/payments', [\App\Http\Controllers\InvoiceController::class, 'recordPayment']);
        Route::post('/api/invoices/{id}/record-payment', [\App\Http\Controllers\InvoiceController::class, 'recordPayment']);
        Route::delete('/api/invoices/{id}/payments/{paymentId}', [\App\Http\Controllers\InvoiceController::class, 'deletePayment']);
    });

    // Activity Log (Controller filters per role)
    Route::get('/activity', function () { return view('activity'); })->middleware('role:owner,admin_cs,production,finance');
    Route::get('/api/activities', [SystemActivityController::class, 'getActivities'])->middleware('role:owner,admin_cs,production,finance');
    Route::post('/api/activities', [SystemActivityController::class, 'addActivity'])->middleware('role:owner,admin_cs,production,finance');

    // Stock Opname & Inventaris
    Route::middleware('role:owner,production,finance')->group(function () {
        Route::get('/stock', [\App\Http\Controllers\StockController::class, 'index']);
        Route::get('/api/stock/items', [\App\Http\Controllers\StockController::class, 'getItems']);
        Route::get('/api/stock/opnames', [\App\Http\Controllers\StockController::class, 'getOpnames']);
        Route::get('/api/stock/purchases', [\App\Http\Controllers\StockController::class, 'getPurchases']);
        Route::get('/api/stock/balance', [\App\Http\Controllers\StockController::class, 'getBalance']);
        Route::get('/api/stock/export/csv', [\App\Http\Controllers\StockController::class, 'exportCsv']);
    });
    Route::middleware('role:owner,production')->group(function () {
        Route::post('/api/stock/items', [\App\Http\Controllers\StockController::class, 'saveItem']);
        Route::post('/api/stock/items/{id}', [\App\Http\Controllers\StockController::class, 'saveItem']);
        Route::delete('/api/stock/items/{id}', [\App\Http\Controllers\StockController::class, 'deleteItem']);
        Route::post('/api/stock/opnames', [\App\Http\Controllers\StockController::class, 'submitOpname']);
        Route::post('/api/stock/opnames/{id}/verify', [\App\Http\Controllers\StockController::class, 'verifyOpname']);
        Route::post('/api/stock/purchases', [\App\Http\Controllers\StockController::class, 'submitPurchase']);
    });
    Route::middleware('role:owner,finance')->group(function () {
        Route::post('/api/stock/purchases/{id}/verify', [\App\Http\Controllers\StockController::class, 'verifyPurchase']);
        Route::post('/api/stock/balance/topup', [\App\Http\Controllers\StockController::class, 'topupBalance']);
    });

    // Knowledge Base View FAQ (Admin CS can read FAQ only; Owner full edit)
    Route::get('/knowledge', [KnowledgeFileController::class, 'index'])->middleware('role:owner,admin_cs');
    Route::get('/knowledge/faqs', [KnowledgeFileController::class, 'getFaqs'])->middleware('role:owner,admin_cs');

    // Finance & Accounting + Owner
    Route::middleware('role:owner,finance')->group(function () {
        Route::get('/finance', [\App\Http\Controllers\FinanceController::class, 'index']);
        Route::get('/api/finance/analytics', [\App\Http\Controllers\FinanceController::class, 'getAnalytics']);
        Route::get('/api/finance/export/excel', [\App\Http\Controllers\FinanceController::class, 'exportExcel']);
        Route::get('/api/finance/export/penaplus-excel', [\App\Http\Controllers\FinanceController::class, 'exportPenaplusExcel']);
        Route::get('/api/finance/export/penaplus-csv', [\App\Http\Controllers\FinanceController::class, 'exportPenaplusCsv']);
        Route::get('/api/finance/export/csv', [\App\Http\Controllers\FinanceController::class, 'exportCsv']);
        Route::get('/api/finance/crew-tariffs', [\App\Http\Controllers\FinanceController::class, 'getCrewTariffs']);
        Route::post('/api/finance/crew-tariffs', [\App\Http\Controllers\FinanceController::class, 'storeCrewTariff']);
        Route::delete('/api/finance/crew-tariffs/{id}', [\App\Http\Controllers\FinanceController::class, 'deleteCrewTariff']);
        Route::get('/api/finance/print-config', [\App\Http\Controllers\FinanceController::class, 'getPrintConfig']);
        Route::post('/api/finance/print-config', [\App\Http\Controllers\FinanceController::class, 'savePrintConfig']);
        Route::get('/api/finance/settlements', [\App\Http\Controllers\FinanceController::class, 'getSettlement']);
        Route::post('/api/finance/settlements', [\App\Http\Controllers\FinanceController::class, 'saveSettlement']);
        Route::get('/api/finance/export/payroll', [\App\Http\Controllers\FinanceController::class, 'exportPayroll']);
        Route::get('/api/finance/expenses', [\App\Http\Controllers\FinanceController::class, 'getExpenses']);
        Route::post('/api/finance/expenses', [\App\Http\Controllers\FinanceController::class, 'storeExpense']);
        Route::delete('/api/finance/expenses/{id}', [\App\Http\Controllers\FinanceController::class, 'deleteExpense']);
        Route::get('/api/finance/master-salaries', [\App\Http\Controllers\FinanceController::class, 'getMasterSalaries']);
        Route::post('/api/finance/master-salaries', [\App\Http\Controllers\FinanceController::class, 'saveMasterSalaries']);
        Route::get('/api/finance/monthly-operations', [\App\Http\Controllers\FinanceController::class, 'getMonthlyOperations']);
        Route::post('/api/finance/monthly-operations', [\App\Http\Controllers\FinanceController::class, 'saveMonthlyOperations']);
        Route::get('/api/finance/employees', [\App\Http\Controllers\FinanceController::class, 'getEmployees']);
        Route::post('/api/finance/employees', [\App\Http\Controllers\FinanceController::class, 'storeEmployee']);
        Route::delete('/api/finance/employees/{id}', [\App\Http\Controllers\FinanceController::class, 'deleteEmployee']);
        Route::get('/api/finance/packages', [\App\Http\Controllers\FinanceController::class, 'getPackages']);
        Route::post('/api/finance/packages', [\App\Http\Controllers\FinanceController::class, 'storePackage']);
        Route::delete('/api/finance/packages/{id}', [\App\Http\Controllers\FinanceController::class, 'deletePackage']);
        Route::get('/api/finance/addons', [\App\Http\Controllers\FinanceController::class, 'getAddons']);
        Route::post('/api/finance/addons', [\App\Http\Controllers\FinanceController::class, 'storeAddon']);
        Route::delete('/api/finance/addons/{id}', [\App\Http\Controllers\FinanceController::class, 'deleteAddon']);
        Route::get('/api/finance/operations/settings', [\App\Http\Controllers\FinanceController::class, 'getOperationalSettings']);
        Route::post('/api/finance/operations/settings', [\App\Http\Controllers\FinanceController::class, 'saveOperationalSettings']);
        Route::post('/api/finance/operations/settle-payment/{id}', [\App\Http\Controllers\FinanceController::class, 'settlePayment']);
        Route::post('/api/finance/operations/update-lead-source', [\App\Http\Controllers\FinanceController::class, 'updateLeadSource']);
    });

    // Settings view allowed for Owner (full) and Finance (view bank account)
    Route::get('/settings', [SettingsController::class, 'index'])->middleware('role:owner,finance');
    Route::get('/settings/device', [SettingsController::class, 'getDevice'])->middleware('role:owner,finance');

    // Restricted Owner-Only Features
    Route::middleware('owner_only')->group(function () {
        Route::post('/knowledge/upload', [KnowledgeFileController::class, 'upload']);
        Route::post('/knowledge/update-text', [KnowledgeFileController::class, 'updateText']);
        Route::post('/knowledge/delete', [KnowledgeFileController::class, 'destroy']);
        Route::post('/knowledge/re-extract', [KnowledgeFileController::class, 'reExtract']);
        Route::post('/knowledge/save-ai-limits', [KnowledgeFileController::class, 'saveAiLimits']);
        Route::post('/knowledge/save-links', [KnowledgeFileController::class, 'saveLinks']);
        Route::post('/knowledge/save-calendar', [KnowledgeFileController::class, 'saveCalendar']);
        Route::post('/knowledge/faqs', [KnowledgeFileController::class, 'storeFaq']);
        Route::post('/knowledge/faqs/{id}/update', [KnowledgeFileController::class, 'updateFaq']);
        Route::delete('/knowledge/faqs/{id}', [KnowledgeFileController::class, 'destroyFaq']);
        Route::post('/knowledge/faqs/{id}/delete', [KnowledgeFileController::class, 'destroyFaq']);
        Route::post('/knowledge/save-terms', [KnowledgeFileController::class, 'saveTerms']);
        Route::post('/knowledge/save-ai-prompt', [KnowledgeFileController::class, 'saveAiPrompt']);
        Route::post('/api/simulator/chat', [KnowledgeFileController::class, 'simulateChat']);
        Route::post('/api/simulator/client-name', [KnowledgeFileController::class, 'saveSimulatorClientName']);

        Route::post('/api/finance/reset-sample-data', [\App\Http\Controllers\FinanceController::class, 'resetSampleData']);
        Route::post('/finance/reset-sample-data', [\App\Http\Controllers\FinanceController::class, 'resetSampleData']);

        Route::get('/team', [\App\Http\Controllers\TeamController::class, 'index']);
        Route::get('/teams', [\App\Http\Controllers\TeamController::class, 'index']);
        Route::get('/team-management', [\App\Http\Controllers\TeamController::class, 'index']);
        Route::get('/api/team/members', [\App\Http\Controllers\TeamController::class, 'getMembers']);
        Route::post('/api/team/invite', [\App\Http\Controllers\TeamController::class, 'invite']);
        Route::delete('/api/team/members/{id}', [\App\Http\Controllers\TeamController::class, 'deleteMember']);
        Route::post('/api/team/members/{id}/resend', [\App\Http\Controllers\TeamController::class, 'resendInvite']);
        Route::post('/api/team/members/{id}/reset-password', [\App\Http\Controllers\TeamController::class, 'sendResetPassword']);
        Route::post('/api/team/members/{id}/toggle-status', [\App\Http\Controllers\TeamController::class, 'toggleStatus']);

        Route::post('/settings/token', [SettingsController::class, 'saveToken']);
        Route::post('/settings/disconnect', [SettingsController::class, 'disconnect']);
        Route::post('/settings/notifications', [SettingsController::class, 'saveNotifications']);
        Route::post('/settings/business-profile', [SettingsController::class, 'saveBusinessProfile']);
        Route::post('/settings/theme-color', [SettingsController::class, 'saveThemeColor']);
        Route::post('/settings/password', [SettingsController::class, 'changePassword']);
        Route::post('/settings/regenerate-tokens', [SettingsController::class, 'regeneratePublicTokens']);
        Route::get('/settings/backups', [SettingsController::class, 'listBackups']);
        Route::post('/settings/backups', [SettingsController::class, 'createBackup']);
        Route::get('/settings/backups/{id}/download', [SettingsController::class, 'downloadBackup']);
        Route::post('/settings/backups/{id}/restore', [SettingsController::class, 'restoreBackup']);
    });

    Route::get('/logout', [AuthController::class, 'logout'])->name('logout')->withoutMiddleware(['web_console']);
});

// ========================================================
// HRIS Mobile App (Unified Authentication & Mandatory 2FA)
// ========================================================
Route::get('/hris', [\App\Http\Controllers\HrisController::class, 'index'])
    ->middleware(['auth', 'two_factor_verified'])
    ->name('hris');

Route::middleware(['auth', 'two_factor_verified'])->group(function () {
    Route::get('/hris/payslip/{id}/print', [\App\Http\Controllers\HrisController::class, 'showPayslip']);
    Route::get('/hris/recap/print', [\App\Http\Controllers\HrisController::class, 'printRecap'])->middleware('role:owner,finance');
});

Route::get('/api/hris/csrf-token', function () {
    return response()->json(['csrf_token' => csrf_token()]);
});
Route::post('/api/hris/auth/logout', [\App\Http\Controllers\HrisController::class, 'logout']);

Route::middleware(['auth', 'two_factor_verified'])->group(function () {
    Route::get('/api/hris/initial-data', [\App\Http\Controllers\HrisController::class, 'getInitialData']);
    Route::post('/api/hris/switch-employee', [\App\Http\Controllers\HrisController::class, 'switchEmployee']);
    Route::post('/api/hris/profile/update', [\App\Http\Controllers\HrisController::class, 'updateProfile']);
    Route::post('/api/hris/profile/password', [\App\Http\Controllers\HrisController::class, 'updatePassword']);
    Route::post('/api/hris/attendance/clock-in', [\App\Http\Controllers\HrisController::class, 'clockIn']);
    Route::post('/api/hris/attendance/clock-out', [\App\Http\Controllers\HrisController::class, 'clockOut']);
    Route::get('/api/hris/attendance/history', [\App\Http\Controllers\HrisController::class, 'getAttendanceHistory']);
    Route::get('/api/hris/leaves', [\App\Http\Controllers\HrisController::class, 'getLeaves']);
    Route::post('/api/hris/leaves', [\App\Http\Controllers\HrisController::class, 'submitLeave']);
    Route::get('/api/hris/overtimes', [\App\Http\Controllers\HrisController::class, 'getOvertimes']);
    Route::post('/api/hris/overtimes', [\App\Http\Controllers\HrisController::class, 'submitOvertime']);
    Route::get('/api/hris/payrolls', [\App\Http\Controllers\HrisController::class, 'getPayrolls']);
    Route::get('/api/hris/announcements', [\App\Http\Controllers\HrisController::class, 'getAnnouncements']);

    // HRIS Admin / Payroll Management (Owner & Finance)
    Route::middleware('role:owner,finance')->group(function () {
        Route::get('/api/hris/admin/stats', [\App\Http\Controllers\HrisController::class, 'getAdminStats']);
        Route::post('/api/hris/admin/payroll/save', [\App\Http\Controllers\HrisController::class, 'savePayroll']);
        Route::post('/api/hris/admin/payrolls/generate', [\App\Http\Controllers\HrisController::class, 'generateMonthlyPayroll']);
        Route::get('/api/hris/admin/recap/data', [\App\Http\Controllers\HrisController::class, 'getRecapData']);
    });

    // HRIS Full Admin (Owner only)
    Route::middleware('owner_only')->group(function () {
        Route::post('/api/hris/admin/leaves/{id}/action', [\App\Http\Controllers\HrisController::class, 'actionLeave']);
        Route::post('/api/hris/admin/overtimes/{id}/action', [\App\Http\Controllers\HrisController::class, 'actionOvertime']);
        Route::post('/api/hris/admin/employees', [\App\Http\Controllers\HrisController::class, 'saveEmployee']);
        Route::delete('/api/hris/admin/employees/{id}', [\App\Http\Controllers\HrisController::class, 'deleteEmployee']);
        Route::post('/api/hris/admin/settings', [\App\Http\Controllers\HrisController::class, 'saveSettings']);
        Route::post('/api/hris/admin/announcements', [\App\Http\Controllers\HrisController::class, 'saveAnnouncement']);
        Route::delete('/api/hris/admin/announcements/{id}', [\App\Http\Controllers\HrisController::class, 'deleteAnnouncement']);
    });
});

// Debug Routes (Owner-only)
Route::middleware(['auth', 'owner_only'])->group(function () {
    Route::get('/api/debug/logs', function () {
        $logPath = storage_path('logs/laravel.log');
        if (!file_exists($logPath)) return 'No logs';
        $lines = file($logPath);
        return response('<pre>' . e(implode('', array_slice($lines, -500))) . '</pre>');
    });
    Route::get('/api/debug/users', function () {
        return response()->json([
            'host' => env('DB_HOST'),
            'db' => env('DB_DATABASE'),
            'users' => \App\Models\User::all(),
        ]);
    });
    Route::get('/api/debug/migrate', function () {
        try {
            \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
            return response()->json([
                'status' => 'success',
                'output' => \Illuminate\Support\Facades\Artisan::output(),
            ]);
        } catch (\Throwable $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    });
});
