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

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::get('/verify-email/{id}/{hash}', [AuthController::class, 'verifyEmail'])->name('verification.verify');

Route::get('/auth/google/redirect', [AuthController::class, 'redirectToGoogle'])->name('google.redirect');
Route::get('/auth/google/callback', [AuthController::class, 'handleGoogleCallback'])->name('google.callback');

// Public API Routes
Route::get('/api/public/calendar/{token}.ics', [CalendarController::class, 'export']);
Route::get('/q/{id}', [QuotationController::class, 'showPublic']);
Route::post('/q/{id}/approve', [QuotationController::class, 'approveQuotation']);
Route::get('/inv/{id}', [\App\Http\Controllers\InvoiceController::class, 'showPublic']);
Route::get('/i/{id}', [\App\Http\Controllers\InvoiceController::class, 'showPublic']);
Route::match(['get', 'post'], '/api/public/wa/{secret}', [WebhookController::class, 'handle']);
Route::get('/progress/{uuid}', [App\Http\Controllers\ProgressController::class, 'showPublic']);

// Public Client Review (Rating Bintang Kru Lapangan ala Grab)
Route::get('/review/{uuid?}', [\App\Http\Controllers\ClientReviewController::class, 'showPublic']);
Route::post('/review/{uuid?}', [\App\Http\Controllers\ClientReviewController::class, 'submitReview']);

// Public Client Booking Form
Route::get('/book', [\App\Http\Controllers\PublicBookingController::class, 'showForm']);
Route::get('/book/{token}', [\App\Http\Controllers\PublicBookingController::class, 'showForm']);
Route::post('/book', [\App\Http\Controllers\PublicBookingController::class, 'submitForm']);
Route::post('/book/{token}', [\App\Http\Controllers\PublicBookingController::class, 'submitForm']);
Route::get('/booking/form', [\App\Http\Controllers\PublicBookingController::class, 'showForm']);
Route::get('/booking/form/{token}', [\App\Http\Controllers\PublicBookingController::class, 'showForm']);
Route::post('/booking/form', [\App\Http\Controllers\PublicBookingController::class, 'submitForm']);
Route::post('/booking/form/{token}', [\App\Http\Controllers\PublicBookingController::class, 'submitForm']);

Route::get('/invite/accept/{token}', [\App\Http\Controllers\TeamController::class, 'showAcceptInvite']);
Route::post('/invite/accept/{token}', [\App\Http\Controllers\TeamController::class, 'processAcceptInvite']);
Route::get('/reset-password/{token}', [\App\Http\Controllers\TeamController::class, 'showAcceptInvite']);
Route::post('/reset-password/{token}', [\App\Http\Controllers\TeamController::class, 'processAcceptInvite']);

// Protected Routes (Web Console restricted from HRIS-only karyawan accounts)
Route::middleware(['auth', 'web_console'])->group(function () {
    // 9 Permitted Features for Admin CS & Owner
    Route::get('/dashboard', function () { return view('dashboard'); });
    Route::get('/api/dashboard/stats', [DashboardController::class, 'stats']);

    Route::get('/api/bookings', [BookingController::class, 'getBookings']);
    Route::post('/api/bookings', [BookingController::class, 'addBooking']);
    Route::delete('/api/bookings/{id}', [BookingController::class, 'deleteBooking']);

    // Client Reviews & Office Evaluations APIs
    Route::get('/api/reviews', [\App\Http\Controllers\ClientReviewController::class, 'getReviews']);
    Route::post('/api/reviews', [\App\Http\Controllers\ClientReviewController::class, 'storeManual']);
    Route::delete('/api/reviews/{id}', [\App\Http\Controllers\ClientReviewController::class, 'deleteReview']);
    Route::get('/api/reviews/export/csv', [\App\Http\Controllers\ClientReviewController::class, 'exportCsv']);
    Route::get('/api/office-evaluations', [\App\Http\Controllers\OfficeEvaluationController::class, 'getEvaluations']);
    Route::post('/api/office-evaluations', [\App\Http\Controllers\OfficeEvaluationController::class, 'storeEvaluation']);
    Route::delete('/api/office-evaluations/{id}', [\App\Http\Controllers\OfficeEvaluationController::class, 'deleteEvaluation']);
    Route::get('/api/office-evaluations/export/csv', [\App\Http\Controllers\OfficeEvaluationController::class, 'exportCsv']);
    Route::get('/api/finance/analytics', [\App\Http\Controllers\FinanceController::class, 'getAnalytics']);

    Route::get('/api/activities', [SystemActivityController::class, 'getActivities']);
    Route::post('/api/activities', [SystemActivityController::class, 'addActivity']);

    Route::get('/chat', function () { return view('chat'); });
    Route::get('/api/chats', [ChatController::class, 'getChats']);
    Route::get('/api/chats/{id}', [ChatController::class, 'getMessages']);
    Route::post('/api/chats/{id}/send', [ChatController::class, 'sendMessage']);
    Route::post('/api/chats/{id}/takeover', [ChatController::class, 'toggleTakeover']);
    Route::post('/api/chats/{id}/clear-history', [ChatController::class, 'clearChatHistory']);
    Route::post('/api/chats/{id}/handler', [ChatController::class, 'setHandler']);
    Route::post('/api/chats', [ChatController::class, 'addChat']);
    Route::post('/api/chats/{id}/edit', [ChatController::class, 'editChat']);
    Route::delete('/api/chats/{id}', [ChatController::class, 'deleteChat']);

    Route::get('/leads', function () { return view('leads'); });
    Route::get('/followup', [\App\Http\Controllers\FollowUpController::class, 'index']);
    Route::post('/api/followup/settings', [\App\Http\Controllers\FollowUpController::class, 'saveSettings']);
    Route::post('/api/followup/toggle', [\App\Http\Controllers\FollowUpController::class, 'toggleSettings']);
    Route::post('/api/followup/process/{level}', [\App\Http\Controllers\FollowUpController::class, 'processManual']);
    Route::get('/booking', function () { return view('booking'); });
    Route::get('/invoice', function () { return view('invoice'); });
    Route::get('/invoices', function () { return view('invoice'); });

    Route::get('/api/invoices', [\App\Http\Controllers\InvoiceController::class, 'getInvoices']);
    Route::get('/api/invoices/settings', [\App\Http\Controllers\InvoiceController::class, 'getSettings']);
    Route::get('/api/invoices/export/csv', [\App\Http\Controllers\InvoiceController::class, 'exportCsv']);
    Route::get('/api/invoices/packages', [\App\Http\Controllers\InvoiceController::class, 'getPackages']);
    Route::post('/api/invoices/save-package', [\App\Http\Controllers\InvoiceController::class, 'savePackage']);
    Route::delete('/api/invoices/packages/{id}', [\App\Http\Controllers\InvoiceController::class, 'deletePackage']);
    Route::post('/api/invoices/packages/{id}/delete', [\App\Http\Controllers\InvoiceController::class, 'deletePackage']);
    Route::post('/api/invoices/save-bank', [\App\Http\Controllers\InvoiceController::class, 'saveBank']);
    Route::post('/api/invoices/save-terms', [\App\Http\Controllers\InvoiceController::class, 'saveTerms']);
    Route::post('/api/invoices/save-business', [\App\Http\Controllers\InvoiceController::class, 'saveBusiness']);
    Route::post('/api/invoices/save-format', [\App\Http\Controllers\InvoiceController::class, 'saveFormat']);
    Route::get('/api/invoices/{id}', [\App\Http\Controllers\InvoiceController::class, 'getInvoice']);
    Route::post('/api/invoices', [\App\Http\Controllers\InvoiceController::class, 'addInvoice']);
    Route::delete('/api/invoices/{id}', [\App\Http\Controllers\InvoiceController::class, 'deleteInvoice']);
    Route::post('/api/invoices/{id}/mark-paid', [\App\Http\Controllers\InvoiceController::class, 'markPaid']);
    Route::post('/api/invoices/{id}/revert-paid', [\App\Http\Controllers\InvoiceController::class, 'revertPaid']);
    Route::post('/api/invoices/{id}/payments', [\App\Http\Controllers\InvoiceController::class, 'recordPayment']);
    Route::post('/api/invoices/{id}/record-payment', [\App\Http\Controllers\InvoiceController::class, 'recordPayment']);
    Route::delete('/api/invoices/{id}/payments/{paymentId}', [\App\Http\Controllers\InvoiceController::class, 'deletePayment']);
    Route::post('/api/invoices/{id}/duplicate', [\App\Http\Controllers\InvoiceController::class, 'duplicateInvoice']);

    Route::get('/quotations', function () { return view('quotation'); });
    Route::get('/api/quotations', [QuotationController::class, 'getQuotations']);
    Route::post('/api/quotations', [QuotationController::class, 'addQuotation']);
    Route::delete('/api/quotations/{id}', [QuotationController::class, 'deleteQuotation']);

    Route::get('/production', function () { return view('production'); });
    Route::get('/activity', function () { return view('activity'); });

    // Stock Opname & Inventaris (Owner & Divisi Produksi)
    Route::get('/stock', [\App\Http\Controllers\StockController::class, 'index']);
    Route::get('/api/stock/items', [\App\Http\Controllers\StockController::class, 'getItems']);
    Route::post('/api/stock/items', [\App\Http\Controllers\StockController::class, 'saveItem']);
    Route::post('/api/stock/items/{id}', [\App\Http\Controllers\StockController::class, 'saveItem']);
    Route::delete('/api/stock/items/{id}', [\App\Http\Controllers\StockController::class, 'deleteItem']);
    Route::get('/api/stock/opnames', [\App\Http\Controllers\StockController::class, 'getOpnames']);
    Route::post('/api/stock/opnames', [\App\Http\Controllers\StockController::class, 'submitOpname']);
    Route::post('/api/stock/opnames/{id}/verify', [\App\Http\Controllers\StockController::class, 'verifyOpname']);
    Route::get('/api/stock/purchases', [\App\Http\Controllers\StockController::class, 'getPurchases']);
    Route::post('/api/stock/purchases', [\App\Http\Controllers\StockController::class, 'submitPurchase']);
    Route::post('/api/stock/purchases/{id}/verify', [\App\Http\Controllers\StockController::class, 'verifyPurchase']);
    Route::get('/api/stock/balance', [\App\Http\Controllers\StockController::class, 'getBalance']);
    Route::post('/api/stock/balance/topup', [\App\Http\Controllers\StockController::class, 'topupBalance']);
    Route::get('/api/stock/export/csv', [\App\Http\Controllers\StockController::class, 'exportCsv']);

    // Restricted Owner-Only Features (Knowledge Base, Finance, Team Management, Settings)
    Route::middleware('owner_only')->group(function () {
        Route::get('/knowledge', [KnowledgeFileController::class, 'index']);
        Route::post('/knowledge/upload', [KnowledgeFileController::class, 'upload']);
        Route::post('/knowledge/update-text', [KnowledgeFileController::class, 'updateText']);
        Route::post('/knowledge/delete', [KnowledgeFileController::class, 'destroy']);
        Route::post('/knowledge/re-extract', [KnowledgeFileController::class, 'reExtract']);
        Route::post('/knowledge/save-ai-limits', [KnowledgeFileController::class, 'saveAiLimits']);
        Route::post('/knowledge/save-links', [KnowledgeFileController::class, 'saveLinks']);
        Route::post('/knowledge/save-calendar', [KnowledgeFileController::class, 'saveCalendar']);
        Route::get('/knowledge/faqs', [KnowledgeFileController::class, 'getFaqs']);
        Route::post('/knowledge/faqs', [KnowledgeFileController::class, 'storeFaq']);
        Route::post('/knowledge/faqs/{id}/update', [KnowledgeFileController::class, 'updateFaq']);
        Route::delete('/knowledge/faqs/{id}', [KnowledgeFileController::class, 'destroyFaq']);
        Route::post('/knowledge/faqs/{id}/delete', [KnowledgeFileController::class, 'destroyFaq']);
        Route::post('/knowledge/save-terms', [KnowledgeFileController::class, 'saveTerms']);
        Route::post('/knowledge/save-ai-prompt', [KnowledgeFileController::class, 'saveAiPrompt']);
        Route::post('/api/simulator/chat', [KnowledgeFileController::class, 'simulateChat']);

        Route::get('/finance', [\App\Http\Controllers\FinanceController::class, 'index']);
        Route::get('/api/finance/export/excel', [\App\Http\Controllers\FinanceController::class, 'exportExcel']);
        Route::get('/api/finance/export/csv', [\App\Http\Controllers\FinanceController::class, 'exportCsv']);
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
        Route::match(['get', 'post'], '/api/finance/reset-sample-data', [\App\Http\Controllers\FinanceController::class, 'resetSampleData']);
        Route::match(['get', 'post'], '/finance/reset-sample-data', [\App\Http\Controllers\FinanceController::class, 'resetSampleData']);

        Route::get('/team', [\App\Http\Controllers\TeamController::class, 'index']);
        Route::get('/teams', [\App\Http\Controllers\TeamController::class, 'index']);
        Route::get('/team-management', [\App\Http\Controllers\TeamController::class, 'index']);
        Route::get('/api/team/members', [\App\Http\Controllers\TeamController::class, 'getMembers']);
        Route::post('/api/team/invite', [\App\Http\Controllers\TeamController::class, 'invite']);
        Route::delete('/api/team/members/{id}', [\App\Http\Controllers\TeamController::class, 'deleteMember']);
        Route::post('/api/team/members/{id}/resend', [\App\Http\Controllers\TeamController::class, 'resendInvite']);
        Route::post('/api/team/members/{id}/reset-password', [\App\Http\Controllers\TeamController::class, 'sendResetPassword']);
        Route::post('/api/team/members/{id}/toggle-status', [\App\Http\Controllers\TeamController::class, 'toggleStatus']);

        Route::get('/settings', [SettingsController::class, 'index']);
        Route::post('/settings/token', [SettingsController::class, 'saveToken']);
        Route::get('/settings/device', [SettingsController::class, 'getDevice']);
        Route::post('/settings/disconnect', [SettingsController::class, 'disconnect']);
        Route::post('/settings/notifications', [SettingsController::class, 'saveNotifications']);
        Route::post('/settings/business-profile', [SettingsController::class, 'saveBusinessProfile']);
        Route::post('/settings/theme-color', [SettingsController::class, 'saveThemeColor']);
        Route::post('/settings/password', [SettingsController::class, 'changePassword']);
    });

    Route::get('/logout', [AuthController::class, 'logout'])->name('logout')->withoutMiddleware(['web_console']);
});

// ========================================================
// HRIS Mobile App (Photography Studio Attendance & HRIS)
// ========================================================
Route::get('/hris', [\App\Http\Controllers\HrisController::class, 'index'])->name('hris');
Route::get('/hris/payslip/{id}/print', [\App\Http\Controllers\HrisController::class, 'showPayslip']);
Route::get('/hris/recap/print', [\App\Http\Controllers\HrisController::class, 'printRecap']);

// HRIS APIs
Route::post('/api/hris/auth/login', [\App\Http\Controllers\HrisController::class, 'login']);
Route::post('/api/hris/auth/register', [\App\Http\Controllers\HrisController::class, 'register']);
Route::post('/api/hris/auth/logout', [\App\Http\Controllers\HrisController::class, 'logout']);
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

// HRIS Admin APIs
Route::get('/api/hris/admin/stats', [\App\Http\Controllers\HrisController::class, 'getAdminStats']);
Route::post('/api/hris/admin/leaves/{id}/action', [\App\Http\Controllers\HrisController::class, 'actionLeave']);
Route::post('/api/hris/admin/overtimes/{id}/action', [\App\Http\Controllers\HrisController::class, 'actionOvertime']);
Route::post('/api/hris/admin/employees', [\App\Http\Controllers\HrisController::class, 'saveEmployee']);
Route::delete('/api/hris/admin/employees/{id}', [\App\Http\Controllers\HrisController::class, 'deleteEmployee']);
Route::post('/api/hris/admin/settings', [\App\Http\Controllers\HrisController::class, 'saveSettings']);
Route::post('/api/hris/admin/payroll/save', [\App\Http\Controllers\HrisController::class, 'savePayroll']);
Route::post('/api/hris/admin/payrolls/generate', [\App\Http\Controllers\HrisController::class, 'generateMonthlyPayroll']);
Route::get('/api/hris/admin/recap/data', [\App\Http\Controllers\HrisController::class, 'getRecapData']);
Route::get('/api/hris/announcements', [\App\Http\Controllers\HrisController::class, 'getAnnouncements']);
Route::post('/api/hris/admin/announcements', [\App\Http\Controllers\HrisController::class, 'saveAnnouncement']);
Route::delete('/api/hris/admin/announcements/{id}', [\App\Http\Controllers\HrisController::class, 'deleteAnnouncement']);

// Direct Reset DB Route (Can be opened directly in browser or called via cURL)
Route::match(['get', 'post'], '/api/finance/reset-sample-data-force', [\App\Http\Controllers\FinanceController::class, 'resetSampleData']);

// Debug Routes
Route::get('/api/debug/logs', function() {
    $logPath = storage_path('logs/laravel.log');
    if (!file_exists($logPath)) return "No logs";
    $lines = file($logPath);
    $lastLines = array_slice($lines, -500);
    return response("<pre>" . implode("", $lastLines) . "</pre>");
});
Route::get('/api/debug/port-check', function() {
    $results = [];
    $targets = [
        ['smtp.gmail.com', 465],
        ['smtp.gmail.com', 587],
        ['smtp.sendgrid.net', 2525],
        ['smtp.mailgun.org', 2525],
        ['smtp-relay.brevo.com', 2525],
        ['api.resend.com', 443],
    ];
    foreach ($targets as [$host, $port]) {
        $start = microtime(true);
        $fp = @fsockopen($host, $port, $errno, $errstr, 2);
        if ($fp) {
            fclose($fp);
            $results["{$host}:{$port}"] = 'OPEN (' . round((microtime(true) - $start)*1000) . 'ms)';
        } else {
            $results["{$host}:{$port}"] = "BLOCKED/TIMEOUT ($errno: $errstr)";
        }
    }
    return response()->json($results);
});
Route::get('/api/debug/mail-test', function() {
    try {
        $start = microtime(true);
        $mailer = config('mail.default');
        $smtp = config('mail.mailers.smtp');
        if (isset($smtp['password'])) {
            $smtp['password'] = !empty($smtp['password']) ? substr($smtp['password'], 0, 3) . '****' : null;
        }

        $testResult = 'not tested';
        if (request()->has('send')) {
            $targetEmail = request()->input('send') ?: 'admin@studio.com';
            $testResult = \App\Services\MailDeliveryService::send(
                $targetEmail,
                'Tester',
                'Test Delivery CloseMateAI: ' . date('Y-m-d H:i:s'),
                '<h3>Pengiriman Email Berhasil!</h3><p>Ini adalah email konfirmasi dari CloseMateAI.</p>'
            );
        }

        return response()->json([
            'status' => 'ok',
            'duration' => round(microtime(true) - $start, 2) . 's',
            'mailer' => $mailer,
            'smtp' => $smtp,
            'test_result' => $testResult,
            'env_BREVO_API_KEY_set' => !empty(env('BREVO_API_KEY')),
            'env_RESEND_API_KEY_set' => !empty(env('RESEND_API_KEY')),
            'env_MAIL_MAILER' => env('MAIL_MAILER'),
            'env_MAIL_HOST' => env('MAIL_HOST'),
            'env_MAIL_PORT' => env('MAIL_PORT'),
            'env_MAIL_USERNAME' => env('MAIL_USERNAME'),
        ]);
    } catch (\Throwable $e) {
        return response()->json(['fatal' => $e->getMessage()]);
    }
});
Route::middleware(['auth', 'owner_only'])->group(function () {
    Route::get('/api/debug/users', function() {
        $dbHost = env('DB_HOST');
        $dbDatabase = env('DB_DATABASE');
        $users = \App\Models\User::all();
        return response()->json(['host' => $dbHost, 'db' => $dbDatabase, 'users' => $users]);
    });
});
Route::get('/api/debug/ai', function() {
    $groqApiKey = env('GROQ_API_KEY');
    if (!$groqApiKey) return response()->json(['error' => 'No GROQ key']);
    $model = 'llama3-8b-8192';
    $response = Illuminate\Support\Facades\Http::withToken($groqApiKey)
        ->timeout(15)
        ->post('https://api.groq.com/openai/v1/chat/completions', [
            'model' => $model,
            'messages' => [['role' => 'user', 'content' => 'Test 123']],
        ]);
    return response()->json([
        'status' => $response->status(),
        'json' => $response->json(),
        'old_models' => ['qwen/qwen3.8-27b', 'openai/gpt-oss-120b']
    ]);
});
Route::get('/api/debug/auto-login', function() {
    abort(403, 'Akses ditolak: Auto-login dinonaktifkan demi keamanan.');
});
Route::get('/api/debug/migrate', function() {
    try {
        if (config('database.default') === 'sqlite') {
            $dbPath = config('database.connections.sqlite.database');
            if ($dbPath) {
                $dbDir = dirname($dbPath);
                if (is_dir($dbDir)) @chmod($dbDir, 0777);
                if (file_exists($dbPath)) @chmod($dbPath, 0666);
            }
        }
        \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
        $output = \Illuminate\Support\Facades\Artisan::output();
        return response()->json([
            'status' => 'success',
            'connection' => config('database.default'),
            'has_invoices_table' => \Illuminate\Support\Facades\Schema::hasTable('invoices'),
            'has_users_bank' => \Illuminate\Support\Facades\Schema::hasColumn('users', 'bank_name'),
            'has_invoice_payments' => \Illuminate\Support\Facades\Schema::hasColumn('invoices', 'payments'),
            'output' => $output
        ]);
    } catch (\Throwable $e) {
        return response()->json([
            'status' => 'error',
            'message' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ], 500);
    }
});
