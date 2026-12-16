<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\FinancialExpense;
use App\Models\HrisEmployee;
use App\Models\HrisPayroll;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\ProductionBalance;
use App\Models\Quotation;
use App\Models\StudioPackage;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AuditVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function createOwner(): User
    {
        return User::ensurePenapictOwner();
    }

    public function test_bug01_bug02_bug08_bug10_single_source_payment_and_no_duplicate_invoice_on_update(): void
    {
        $owner = $this->createOwner();
        $this->actingAs($owner);

        // BUG-01 Step 1: Create Booking Rp 10jt with DP Rp 3jt
        $resBooking = $this->postJson('/api/bookings', [
            'client_name' => 'TES Danu',
            'event_date' => '2026-12-20',
            'package_name' => 'Wedding Cinema',
            'package_price' => 10000000,
            'paid_amount' => 3000000,
            'payment_status' => 'DP',
            'lead_source' => 'Instagram',
        ]);
        $resBooking->assertOk()->assertJson(['success' => true]);
        $bookingId = $resBooking->json('booking.id');
        $booking = Booking::findOrFail($bookingId);
        $this->assertEquals(3000000, (float) $booking->paid_amount);
        $this->assertEquals(1, Payment::where('booking_id', $bookingId)->count());

        // Step 2: Save Invoice from Booking (uses month-based sequential INV-202612-001)
        $resInv = $this->postJson('/api/invoices', [
            'booking_id' => $bookingId,
            'invoice_date' => '2026-12-05',
            'client_name' => 'TES Danu',
            'package_name' => 'Wedding Cinema',
            'package_price' => 10000000,
            'dp1_amount' => 3000000,
            'status' => 'DP 1',
        ]);
        $resInv->assertOk()->assertJson(['success' => true]);
        $invoiceId = $resInv->json('id');
        $invoiceNo = $resInv->json('invoice_number');
        $this->assertStringStartsWith('INV-202612-', $invoiceNo);

        // Step 3: Settle remaining balance via Finance -> Booking becomes Lunas Rp 10jt
        $settleRes = $this->postJson("/api/finance/operations/settle-payment/{$bookingId}");
        $settleRes->assertOk()->assertJson(['success' => true]);
        $booking->refresh();
        $this->assertEquals(10000000, (float) $booking->paid_amount);
        $this->assertEquals('Lunas', $booking->payment_status);

        // Step 4: Edit invoice client name via PUT /api/invoices/{id} with stale dp1_amount=3jt
        $updateRes = $this->putJson("/api/invoices/{$invoiceId}", [
            'booking_id' => $bookingId,
            'invoice_date' => '2026-12-05',
            'client_name' => 'TES Danu Revised',
            'package_name' => 'Wedding Cinema',
            'package_price' => 10000000,
            'dp1_amount' => 3000000,
            'status' => 'DP 1',
        ]);
        $updateRes->assertOk()->assertJson(['success' => true]);

        // Assert NO duplicate invoice created, booking stays Lunas Rp 10jt, AND client_name synced across Booking, Lead & Invoice!
        $this->assertEquals(1, Invoice::where('user_id', $owner->id)->count());
        $booking->refresh();
        $this->assertEquals('TES Danu Revised', $booking->client_name);
        $this->assertEquals(10000000, (float) $booking->paid_amount);
        $this->assertEquals('Lunas', $booking->payment_status);

        // Also check reverse sync: updating Booking client name updates linked Invoice without changing payment
        $this->postJson('/api/bookings', [
            'id' => $bookingId,
            'client_name' => 'TES Danu Final',
        ])->assertOk()->assertJson(['success' => true]);

        $inv = Invoice::findOrFail($invoiceId);
        $this->assertEquals('TES Danu Final', $inv->client_name);
        $this->assertEquals(3000000, (float) $inv->dp1_amount);
        $this->assertEquals(7000000, (float) $inv->dp2_amount);
        $this->assertEquals(10000000, (float) $inv->total_dp);
        $this->assertEquals('Lunas', $inv->payment_status);

        // Revert back for public invoice check or assert final synced name
        $pubInv = $this->get('/inv/' . $inv->public_token);
        $pubInv->assertOk()->assertSee('TES Danu Final');

        // Contract price update from Invoice (10jt -> 100jt) syncs Total Omset & Sisa Piutang (90jt) in Booking & Finance
        $priceUpdateRes = $this->putJson("/api/invoices/{$invoiceId}", [
            'booking_id' => $bookingId,
            'invoice_date' => '2026-12-05',
            'event_date' => '2026-12-20',
            'client_name' => 'TES Danu Final',
            'package_name' => 'Wedding Cinema',
            'package_price' => 100000000,
        ]);
        $priceUpdateRes->assertOk()->assertJson(['success' => true]);

        $booking->refresh();
        $this->assertEquals(100000000, (float) $booking->total_income);
        $this->assertEquals(10000000, (float) $booking->paid_amount); // payments preserved
        $this->assertNotEquals('Lunas', $booking->payment_status);

        $finRes = $this->getJson('/api/finance/analytics?start=2026-12-01&end=2026-12-31')->assertOk();
        $this->assertEquals(100000000, (float) $finRes->json('data.operations.gross_revenue'));
        $this->assertEquals(10000000, (float) $finRes->json('data.operations.cash_inflow'));
        $this->assertEquals(90000000, (float) $finRes->json('data.operations.total_receivables'));
        $unpaid = collect($finRes->json('data.operations.unpaid_clients'))->firstWhere('id', $bookingId);
        $this->assertNotNull($unpaid);
        $this->assertEquals(90000000, (float) $unpaid['remaining']);

        // Save-as-copy (POST without id even if same invoice_number) generates next sequential number INV-202612-002
        $copyRes = $this->postJson('/api/invoices', [
            'invoice_number' => $invoiceNo,
            'invoice_date' => '2026-12-05',
            'client_name' => 'TES Danu Copy',
            'package_name' => 'Wedding Cinema',
            'package_price' => 10000000,
        ]);
        $copyRes->assertOk()->assertJson(['success' => true]);
        $this->assertNotEquals($invoiceNo, $copyRes->json('invoice_number'));
        $this->assertStringStartsWith('INV-202612-002', $copyRes->json('invoice_number'));
    }

    public function test_bug05_bug14_quotation_draft_404_approve_lock_and_convert_to_booking(): void
    {
        $owner = $this->createOwner();
        $this->actingAs($owner);

        // Create Draft quotation
        $draftRes = $this->postJson('/api/quotations', [
            'client' => 'Calon Pengantin',
            'phone' => '08123456789',
            'event_date' => '2026-12-28',
            'status' => 'Draft',
            'grandTotal' => 8000000,
            'items' => [['name' => 'Prewedding', 'price' => 8000000]],
        ]);
        $draftRes->assertOk()->assertJson(['client' => 'Calon Pengantin', 'status' => 'Draft']);
        $qId = $draftRes->json('id');
        $q = Quotation::findOrFail($qId);

        // BUG-05: Draft quotation cannot be opened on public /q/{token} (returns 404)
        $this->get('/q/' . $q->public_token)->assertStatus(404);

        // Publish to Terkirim
        $this->postJson('/api/quotations', [
            'id' => $qId,
            'client' => 'Calon Pengantin',
            'status' => 'Terkirim',
            'grandTotal' => 8000000,
            'items' => [['name' => 'Prewedding', 'price' => 8000000]],
        ])->assertOk();

        // Now public /q/{token} returns 200
        $this->get('/q/' . $q->public_token)->assertOk()->assertSee('Calon Pengantin');

        // Approve quotation publicly with approver name
        $appRes = $this->postJson('/q/' . $q->public_token . '/approve', [
            'approved_by_name' => 'Rina & Andi',
        ]);
        $appRes->assertOk()->assertJson(['success' => true]);

        $q->refresh();
        $this->assertEquals('Disetujui', $q->status);
        $this->assertEquals('Rina & Andi', $q->approved_by_name);
        $this->assertNotNull($q->approved_at);

        // Editing approved quotation is rejected (422)
        $this->postJson('/api/quotations', [
            'id' => $qId,
            'client' => 'Diubah Paksa',
            'items' => [['name' => 'Prewedding', 'price' => 8000000]],
        ])->assertStatus(422);

        // Convert approved quotation explicitly to booking (BUG-14)
        $convRes = $this->postJson("/api/quotations/{$qId}/convert");
        $convRes->assertOk()->assertJson(['success' => true]);
        $q->refresh();
        $this->assertNotNull($q->booking_id);
        $this->assertDatabaseHas('bookings', ['id' => $q->booking_id, 'client_name' => 'Calon Pengantin']);
    }

    public function test_bug06_bug07_amb02_amb09_expense_category_profit_payroll_and_sample_reset(): void
    {
        $owner = $this->createOwner();
        $this->actingAs($owner);

        // Real booking & expense
        $bReal = Booking::create([
            'user_id' => $owner->id,
            'client_name' => 'Real Client',
            'event_date' => '2026-12-15',
            'package_name' => 'Paket Gold',
            'package_price' => 10000000,
            'package_qty' => 1,
            'paid_amount' => 5000000,
            'total_operational_cost' => 2000000,
            'payment_status' => 'DP',
            'is_sample' => false,
        ]);

        // Sample booking
        $bSample = Booking::create([
            'user_id' => $owner->id,
            'client_name' => 'Sample Client',
            'event_date' => '2026-12-16',
            'package_price' => 5000000,
            'package_qty' => 1,
            'paid_amount' => 1000000,
            'payment_status' => 'DP',
            'is_sample' => true,
        ]);

        // Add expense with category linked to bReal (BUG-06)
        $expRes = $this->postJson('/api/finance/expenses', [
            'booking_id' => $bReal->id,
            'name' => 'Transport Lokasi',
            'category' => 'Transport',
            'amount' => 500000,
            'date' => '2026-12-15',
        ]);
        $expRes->assertOk()->assertJson(['success' => true]);
        $this->assertDatabaseHas('financial_expenses', [
            'booking_id' => $bReal->id,
            'category' => 'Transport',
            'amount' => 500000,
        ]);

        // BUG-06: GET /api/finance/expenses returns persisted category
        $expList = $this->getJson('/api/finance/expenses')->assertOk();
        $expList->assertJsonFragment(['name' => 'Transport Lokasi', 'category' => 'Transport', 'booking_id' => $bReal->id]);

        // BUG-07 shared profit = 10jt - 2jt - 500rb = 7.5jt across BookingProfit, API booking, edit-save, and Tab 2 Packages
        $bpCalc = \App\Services\BookingProfit::calculate($bReal);
        $this->assertEquals(2500000, (float) $bpCalc['total_cost']);
        $this->assertEquals(7500000, (float) $bpCalc['net_profit']);
        $this->assertEquals(75.0, (float) $bpCalc['margin_pct']);

        $bookingsList = $this->getJson('/api/bookings')->assertOk()->json();
        $realRow = collect($bookingsList)->firstWhere('id', $bReal->id);
        $this->assertNotNull($realRow);
        $this->assertEquals(2000000, (float) $realRow['ops_cost']);
        $this->assertEquals(500000, (float) $realRow['recorded_expenses_total']);
        $this->assertEquals(2500000, (float) $realRow['total_cost']);
        $this->assertEquals(7500000, (float) $realRow['net_profit']);
        $this->assertEquals(75.0, (float) $realRow['margin_pct']);

        // Updating bReal does NOT double-count linked expenses into total_operational_cost
        $this->postJson('/api/bookings', [
            'id' => $bReal->id,
            'client_name' => 'Real Client',
            'package_name' => 'Paket Gold',
            'package_price' => 10000000,
            'package_qty' => 1,
            'total_operational_cost' => 2000000,
        ])->assertOk();
        $bReal->refresh();
        $this->assertEquals(2000000, (float) $bReal->total_operational_cost);
        $this->assertEquals(7500000, (float) $bReal->net_profit);

        // Finance Tab 2 (Paket & Penjualan) uses exact same BookingProfit total_cost & profit
        $pkgAnalytics = $this->getJson('/api/finance/analytics?start=2026-12-01&end=2026-12-31')->assertOk();
        $goldPkg = collect($pkgAnalytics->json('data.packages.list'))->firstWhere('name', 'Paket Gold');
        $this->assertNotNull($goldPkg);
        $this->assertEquals('aktif', $goldPkg['status']);
        $this->assertArrayHasKey('description', $goldPkg);
        $this->assertEquals(2000000, (float) $goldPkg['ops_cost']);
        $this->assertEquals(500000, (float) $goldPkg['linked_expenses']);
        $this->assertEquals(2500000, (float) $goldPkg['total_hpp']);
        $this->assertEquals(7500000, (float) $goldPkg['profit']);
        $this->assertEquals(75.0, (float) $goldPkg['margin']);

        // AMB-02: Paid HRIS Payroll + BUG-32 payroll export CSV works
        $emp = HrisEmployee::first() ?: HrisEmployee::create([
            'user_id' => $owner->id,
            'auth_user_id' => $owner->id,
            'employee_code' => 'ADM-001',
            'name' => 'Penapict Owner',
            'email' => $owner->email,
            'role' => 'owner',
            'status' => 'active',
        ]);
        HrisPayroll::create([
            'user_id' => $owner->id,
            'employee_id' => $emp->id,
            'period_month' => '2026-12',
            'base_salary' => 4000000,
            'allowance' => 500000,
            'net_salary' => 4500000,
            'status' => 'paid',
        ]);
        $csvRes = $this->get('/api/finance/export/payroll');
        $csvRes->assertOk();
        $this->assertStringContainsString('text/csv', strtolower((string) $csvRes->headers->get('content-type')));

        // AMB-09: Sample reset without typed phrase fails (422)
        $this->postJson('/api/finance/reset-sample-data', ['confirmation_text' => 'SALAH'])->assertStatus(422);

        // Valid confirmation deletes ONLY sample rows
        $this->postJson('/api/finance/reset-sample-data', ['confirmation_text' => 'HAPUS DATA SAMPEL'])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseMissing('bookings', ['id' => $bSample->id]);
        $this->assertDatabaseHas('bookings', ['id' => $bReal->id]);

        // Booking packages & HPP templates persist strictly in DB
        $this->postJson('/api/bookings/packages', ['name' => 'Paket Cinematic', 'price' => 12500000])
            ->assertOk()->assertJson(['success' => true]);
        $this->getJson('/api/bookings/packages')
            ->assertOk()->assertJsonFragment(['name' => 'Paket Cinematic', 'price' => 12500000]);

        $this->postJson('/api/bookings/hpp-templates', [
            'templates' => [
                ['name' => 'Template Wedding Full', 'items' => [['name' => 'Kru Foto', 'qty' => 2, 'price' => 500000]]],
            ],
        ])->assertOk()->assertJson(['success' => true]);
        $this->getJson('/api/bookings/hpp-templates')
            ->assertOk()->assertJsonFragment(['name' => 'Template Wedding Full']);
    }

    public function test_rbac_matrix_team_invites_session_revocation_rate_limit_and_public_booking_security(): void
    {
        Mail::fake();
        $owner = $this->createOwner();
        $this->actingAs($owner);

        // BUG-34: Team invite requires non-empty name
        $this->postJson('/api/team/invite', [
            'email' => 'cs@penapict.my.id',
            'role' => 'Admin CS',
        ])->assertStatus(422);

        // Invite Admin CS, Finance & Accounting, Divisi Produksi
        foreach ([
            ['name' => 'CS Maya', 'email' => 'cs@penapict.my.id', 'role' => 'Admin CS'],
            ['name' => 'Finance Budi', 'email' => 'finance@penapict.my.id', 'role' => 'Finance & Accounting'],
            ['name' => 'Produksi Andi', 'email' => 'produksi@penapict.my.id', 'role' => 'Divisi Produksi'],
        ] as $inv) {
            $this->postJson('/api/team/invite', $inv)->assertOk()->assertJson(['success' => true]);
        }

        // Single-use invite accept test
        $csInvite = TeamMember::where('email', 'cs@penapict.my.id')->firstOrFail();
        $token = $csInvite->token;
        $this->assertNotEmpty($token);
        auth()->logout();

        $this->post("/invite/accept/{$token}", [
            'name' => 'CS Maya',
            'password' => 'SecretPass123!',
            'password_confirmation' => 'SecretPass123!',
        ])->assertRedirect('/dashboard');

        // Second visit to same invite token is rejected
        auth()->logout();
        $this->get("/invite/accept/{$token}")->assertSee('sudah pernah digunakan');

        // Admin CS RBAC check: leads ok, finance & settings blocked (403)
        $csUser = User::where('email', 'cs@penapict.my.id')->firstOrFail();
        $this->actingAs($csUser);
        $this->get('/leads')->assertOk();
        $this->getJson('/api/finance/expenses')->assertStatus(403);
        $this->postJson('/settings/business-profile', ['business_name' => 'Hacked'])->assertStatus(403);

        // Create Finance & Production users to check RBAC
        $finUser = User::create([
            'name' => 'Finance Budi',
            'email' => 'finance@penapict.my.id',
            'password' => Hash::make('FinPass123!'),
            'role' => 'finance',
            'owner_id' => $owner->id,
            'email_verified_at' => now(),
        ]);
        $prodUser = User::create([
            'name' => 'Produksi Andi',
            'email' => 'produksi@penapict.my.id',
            'password' => Hash::make('ProdPass123!'),
            'role' => 'production',
            'owner_id' => $owner->id,
            'email_verified_at' => now(),
        ]);

        // Production cannot hit settings (403)
        $this->actingAs($prodUser);
        $this->postJson('/settings/business-profile', ['dp_percentage' => 50])->assertStatus(403);

        // Finance & Accounting has full Owner-level access (can manage finance, settings, team, leads, knowledge, stock)
        $inv = Invoice::create([
            'user_id' => $owner->id,
            'invoice_number' => 'INV-202612-001',
            'client_name' => 'Klien Finance',
            'grand_total' => 4000000,
            'dp1_amount' => 0,
            'total_dp' => 0,
            'remaining_balance' => 4000000,
            'status' => 'DP 1',
        ]);
        $this->actingAs($finUser);
        $this->getJson('/api/finance/expenses')->assertOk();
        $this->get('/team')->assertOk();
        $this->get('/settings')->assertOk();
        $this->get('/leads')->assertOk();
        $this->get('/knowledge')->assertOk();
        $this->postJson("/api/invoices/{$inv->id}/payments", [
            'amount' => 1500000,
            'method' => 'Transfer Bank',
        ])->assertOk()->assertJson(['success' => true]);
        $this->assertDatabaseHas('system_activities', [
            'user_id' => $owner->id,
            'type' => 'invoice_payment_added',
        ]);
        $this->postJson('/settings/business-profile', ['dp_percentage' => 25])->assertOk()->assertJson(['success' => true]);
        $this->assertEquals(25, (int) $owner->fresh()->dp_percentage);
        $this->postJson('/api/team/invite', [
            'name' => 'CS Dari Finance',
            'email' => 'cs.from.finance@penapict.my.id',
            'role' => 'Admin CS',
        ])->assertOk()->assertJson(['success' => true]);
        $this->assertDatabaseHas('team_members', [
            'user_id' => $owner->id,
            'email' => 'cs.from.finance@penapict.my.id',
        ]);

        // Stock insufficient balance test (BUG-33)
        ProductionBalance::create(['user_id' => $owner->id, 'balance' => 100000]);
        $this->actingAs($owner);
        $this->postJson('/api/stock/purchases', [
            'item_name' => 'Kamera Mahal',
            'qty' => 1,
            'unit_price' => 500000,
        ])->assertStatus(422);

        // Deactivating CS revokes access on next request
        $this->postJson("/api/team/members/{$csInvite->id}/toggle-status")->assertOk();
        $this->actingAs($csUser);
        $this->get('/leads')->assertRedirect('/');

        // HRIS clock-in without GPS fails 422 (BUG-25)
        HrisEmployee::firstOrCreate(
            ['user_id' => $owner->id, 'email' => $owner->email],
            [
                'auth_user_id' => $owner->id,
                'employee_code' => 'ADM-001',
                'name' => $owner->name,
                'role' => 'owner',
                'status' => 'active',
            ]
        );
        $this->actingAs($owner);
        $this->postJson('/api/hris/attendance/clock-in', [
            'photo' => 'data:image/jpeg;base64,/9j/4AAQ',
        ])->assertStatus(422);

        // Rate limit on 6 wrong passwords
        auth()->logout();
        for ($i = 0; $i < 6; $i++) {
            $loginAttempt = $this->post('/login', [
                'email' => User::OWNER_EMAIL,
                'password' => 'WrongPassword' . $i,
            ]);
        }
        $loginAttempt->assertSessionHasErrors('email');

        // SEC-08 public booking server price override & SEC-07 XSS strip
        StudioPackage::create([
            'user_id' => $owner->id,
            'name' => 'Paket Gold',
            'price' => 9000000,
        ]);
        $owner->update(['dp_percentage' => 30]);

        $this->get('/book/' . $owner->public_booking_token)->assertOk();
        $captchaAns = session('public_booking_captcha');

        $pubRes = $this->postJson('/book/' . $owner->public_booking_token, [
            'groom_name' => '<img src=x onerror=alert(1)>Bima',
            'bride_name' => 'Sinta',
            'parents_name' => 'Bpk Budi & Ibu Sari',
            'whatsapp' => '081299988877',
            'email' => 'sinta@example.com',
            'event_date' => '2026-12-29',
            'paket' => 'Paket Gold',
            'lead_source' => 'Instagram',
            'captcha_answer' => $captchaAns,
            'package_price' => 100, // tampered by attacker
            'dp_amount' => 10,        // tampered by attacker
            'paid_amount' => 9000000, // tampered by attacker
            'captcha_answer' => $captchaAns,
        ]);
        $pubRes->assertOk()->assertJson(['success' => true]);

        $createdPubBooking = Booking::where('client_wa_number', '6281299988877')->firstOrFail();
        $this->assertEquals('Bima & Sinta', $createdPubBooking->client_name); // XSS stripped
        $this->assertEquals(9000000, (float) $createdPubBooking->package_price); // server price enforced
        $this->assertEquals(2700000, (float) $createdPubBooking->dp_required); // 30% server DP
        $this->assertEquals(0, (float) $createdPubBooking->paid_amount); // always 0 until verified
        $this->assertEquals('Menunggu DP', $createdPubBooking->payment_status);

        // BUG-04: Before verify-dp, Finance cash_inflow for Dec 2026 excludes unverified public booking DP
        $this->actingAs($finUser);
        $finBefore = $this->getJson('/api/finance/analytics?start=2026-12-01&end=2026-12-31')->assertOk();
        $this->assertEquals(0, (float) $finBefore->json('data.operations.cash_inflow'));

        // Finance clicks Verifikasi DP -> Payment row created, booking DP 1, cash_inflow updates
        $this->postJson("/api/bookings/{$createdPubBooking->id}/verify-dp", ['amount' => 2700000])
            ->assertOk()->assertJson(['success' => true]);
        $createdPubBooking->refresh();
        $this->assertEquals(2700000, (float) $createdPubBooking->paid_amount);
        $this->assertEquals('DP 1', $createdPubBooking->payment_status);

        $finAfter = $this->getJson('/api/finance/analytics?start=2026-12-01&end=2026-12-31')->assertOk();
        $this->assertEquals(2700000, (float) $finAfter->json('data.operations.cash_inflow'));

        // BUG-25: Crew (non-manager) GPS validation on Clock In & Clock Out + session-bound employee_id
        $crewUser = User::create([
            'name' => 'Kru Editing',
            'email' => 'kru@penapict.my.id',
            'password' => Hash::make('CrewPass123!'),
            'role' => 'production',
            'owner_id' => $owner->id,
            'email_verified_at' => now(),
        ]);
        $crewEmp = HrisEmployee::create([
            'user_id' => $owner->id,
            'auth_user_id' => $crewUser->id,
            'employee_code' => 'KRY-099',
            'name' => 'Kru Editing',
            'email' => 'kru@penapict.my.id',
            'division' => 'Editing',
            'role' => 'karyawan',
            'status' => 'active',
        ]);
        \App\Models\HrisSetting::updateOrCreate(
            ['user_id' => $owner->id],
            [
                'studio_name' => 'PENAPICT Studio',
                'studio_lat' => -7.672585,
                'studio_lng' => 109.649065,
                'radius_meters' => 100,
                'work_start_time' => '08:00',
                'work_end_time' => '17:00',
            ]
        );

        $this->actingAs($crewUser);
        // Outside studio radius (>100m away) rejected 422
        $this->postJson('/api/hris/attendance/clock-in', [
            'employee_id' => 1, // attempted spoof of owner's employee_id
            'photo' => 'data:image/jpeg;base64,/9j/4AAQ',
            'lat' => -6.200000,
            'lng' => 106.800000,
            'accuracy' => 25,
        ])->assertStatus(422);

        // Inside studio radius succeeds for crewEmp (ignores spoofed employee_id=1)
        $this->postJson('/api/hris/attendance/clock-in', [
            'employee_id' => 1,
            'photo' => 'data:image/jpeg;base64,/9j/4AAQ',
            'lat' => -7.672585,
            'lng' => 109.649065,
            'accuracy' => 12,
        ])->assertOk()->assertJson([
            'success' => true,
            'location_status' => 'inside_radius',
        ]);

        $this->assertDatabaseHas('hris_attendances', [
            'employee_id' => $crewEmp->id,
            'location_status' => 'inside_radius',
        ]);

        // Clock Out outside studio radius rejected 422
        $this->postJson('/api/hris/attendance/clock-out', [
            'photo' => 'data:image/jpeg;base64,/9j/4AAQ',
            'lat' => -6.200000,
            'lng' => 106.800000,
        ])->assertStatus(422);
    }

    public function test_public_booking_transfer_proof_upload_persists_to_db_and_routes_to_studio_profile_whatsapp(): void
    {
        Http::fake([
            'https://api.fonnte.com/send' => Http::response(['status' => true, 'id' => 'msg-1'], 200),
        ]);

        $owner = $this->createOwner();
        $owner->update([
            'business_wa_number' => '0857-1112-2233',
            'wa_number' => '628111111111',
            'fonnte_token' => 'test-fonnte-token',
            'dp_percentage' => 25,
        ]);

        StudioPackage::create([
            'user_id' => $owner->id,
            'name' => 'Paket Platinum',
            'price' => 8000000,
        ]);

        $this->get('/book/' . $owner->public_booking_token)->assertOk();
        $captchaAns = session('public_booking_captcha');

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $fakeProof = UploadedFile::fake()->createWithContent('bukti_dp.png', $pngBytes);

        $res = $this->post('/book/' . $owner->public_booking_token, [
            'paket' => 'Paket Platinum',
            'groom_name' => 'Raka',
            'bride_name' => 'Nadia',
            'parents_name' => 'Bpk Adi & Ibu Rina',
            'event_date' => '2026-12-28',
            'email' => 'nadia@example.com',
            'whatsapp' => '081344556677',
            'lead_source' => 'Instagram',
            'captcha_answer' => $captchaAns,
            'transfer_proof' => $fakeProof,
        ], ['Accept' => 'application/json']);

        $res->assertOk()->assertJson([
            'success' => true,
            'studio_wa_number' => '6285711122233',
            'wa_sent_auto' => true,
        ]);

        $booking = Booking::where('client_wa_number', '6281344556677')->firstOrFail();
        try {
            $this->assertNotEmpty($booking->dp_proof_url);
            $this->assertNotNull($booking->dp_proof_uploaded_at);
            $this->assertStringStartsWith('/uploads/transfer_proofs/', $booking->dp_proof_url);
            $this->assertFileExists(public_path(ltrim($booking->dp_proof_url, '/')));

            // BUG-04 still holds: uploaded proof does NOT count as paid cash until admin verifies DP
            $this->assertEquals(0, (float) $booking->paid_amount);
            $this->assertEquals('Menunggu DP', $booking->payment_status);

            // WA URL uses business_wa_number from Profil Studio (normalized to 62...) and includes proof URL
            $waUrl = (string) $res->json('wa_url');
            $this->assertStringStartsWith('https://wa.me/6285711122233?text=', $waUrl);
            $this->assertStringContainsString(rawurlencode(url($booking->dp_proof_url)), $waUrl);

            // Fonnte automatic notification sent to normalized Profil Studio WA number with proof URL
            Http::assertSent(function ($request) use ($booking) {
                return $request->url() === 'https://api.fonnte.com/send'
                    && ($request['target'] ?? '') === '6285711122233'
                    && ($request['url'] ?? '') === url($booking->dp_proof_url);
            });

            // Finance analytics exposes dp_proof_url on unpaid clients list, and verify-dp links proof_url to Payment
            $this->actingAs($owner);
            $finAnalytics = $this->getJson('/api/finance/analytics?start=2026-12-01&end=2026-12-31')->assertOk();
            $unpaid = collect($finAnalytics->json('data.operations.unpaid_clients'))->firstWhere('id', $booking->id);
            $this->assertNotNull($unpaid);
            $this->assertEquals($booking->dp_proof_url, $unpaid['dp_proof_url']);

            $this->postJson("/api/bookings/{$booking->id}/verify-dp", ['amount' => 2000000])->assertOk();
            $this->assertDatabaseHas('payments', [
                'booking_id' => $booking->id,
                'amount' => 2000000,
                'proof_url' => $booking->dp_proof_url,
            ]);
        } finally {
            if (!empty($booking->dp_proof_url)) {
                @unlink(public_path(ltrim($booking->dp_proof_url, '/')));
            }
        }
    }

    public function test_bug26_bug27_bug29_ai_persona_business_rules_calendar_tool_and_export_dates(): void
    {
        $owner = $this->createOwner();
        $owner->update([
            'name' => 'Dian',
            'business_name' => 'PENAPICT',
            'ai_persona_name' => 'Dian', // tampered/personal owner name
            'ai_prompt' => 'Kamu adalah [NAMA KAMU], mengobrol seperti admin manusia asli (bukan bot otomatis). jangan mengaku-ngaku kamu AI atau asisten virtual, bilang saja memang kecepatan merespon sudah menjadi SOP wajib.',
            'dp_percentage' => 20,
            'pelunasan_days' => 7,
            'reschedule_max' => 1,
            'reschedule_days' => 60,
            'transport_rule' => 'Biaya transport berlaku untuk acara di luar Jabodetabek',
            'default_terms' => '1. DP 30% wajib dibayar di awal.',
        ]);

        // BUG-26: Saving settings with personal owner name normalizes persona name to Asisten PENAPICT
        $this->actingAs($owner);
        $this->postJson('/settings/business-profile', [
            'business_name' => 'PENAPICT',
            'name' => 'Dian',
            'email' => $owner->email,
            'ai_persona_name' => 'Dian',
            'dp_percentage' => 20,
            'pelunasan_days' => 7,
            'reschedule_max' => 1,
            'reschedule_days' => 60,
            'transport_rule' => 'Biaya transport berlaku untuk acara di luar Jabodetabek',
        ])->assertOk()->assertJson(['success' => true]);

        $owner->refresh();
        $this->assertEquals('Asisten PENAPICT', $owner->ai_persona_name);

        // Simulator client_name auto-saves to DB and renders on /knowledge without Kak-duplication
        $this->postJson('/api/simulator/client-name', ['client_name' => 'Kak Rina'])
            ->assertOk()
            ->assertJson(['success' => true, 'client_name' => 'Kak Rina']);
        $this->assertDatabaseHas('users', ['id' => $owner->id, 'sim_client_name' => 'Kak Rina']);
        $this->get('/knowledge')->assertOk()->assertSee('value="Kak Rina"', false);

        $promptWithKak = \App\Services\AiBrainService::buildSystemPrompt($owner->fresh(), 'Kak Rina', 'Halo');
        $this->assertStringContainsString('Kak Rina', $promptWithKak);
        $this->assertStringNotContainsString('Kak Kak Rina', $promptWithKak);

        // BUG-27: Real booking on 2026-12-20 vs open 2026-12-21
        Booking::create([
            'user_id' => $owner->id,
            'client_name' => 'Andi & Maya',
            'client_wa_number' => '628111222333',
            'event_date' => '2026-12-20',
            'package_name' => 'Paket Exclusive',
            'package_price' => 10000000,
            'paid_amount' => 2000000,
            'payment_status' => 'DP 1',
        ]);

        $prompt = \App\Services\AiBrainService::buildSystemPrompt($owner, 'Dinda', 'Tanggal 20 Desember 2026 masih kosong?');
        // BUG-26 assertions
        $this->assertStringContainsString('Asisten PENAPICT', $prompt);
        $this->assertStringNotContainsString('bukan bot otomatis', $prompt);
        $this->assertStringNotContainsString('jangan mengaku-ngaku kamu AI', $prompt);
        $this->assertStringContainsString('WAJIB MENJAWAB JUJUR bahwa kamu adalah asisten virtual otomatis', $prompt);
        // BUG-27 assertions
        $this->assertStringContainsString('Minimal 20%', $prompt);
        $this->assertStringNotContainsString('DP 30%', $prompt);
        $this->assertStringContainsString('Biaya transport berlaku untuk acara di luar Jabodetabek', $prompt);
        $this->assertStringContainsString('2026-12-20', $prompt);
        $this->assertStringContainsString('SUDAH TERISI / BOOKED', $prompt);

        // Direct DB availability check tool helper
        $bookedCheck = \App\Services\AiBrainService::checkDateAvailability($owner, '2026-12-20');
        $this->assertFalse($bookedCheck['available']);
        $this->assertEquals(1, $bookedCheck['booking_count']);

        $openCheck = \App\Services\AiBrainService::checkDateAvailability($owner, '2026-12-21');
        $this->assertTrue($openCheck['available']);
        $this->assertEquals(0, $openCheck['booking_count']);

        // Simulator endpoint exercises Groq tool calling against real DB
        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::sequence()
                ->push([
                    'choices' => [[
                        'message' => [
                            'role' => 'assistant',
                            'content' => null,
                            'tool_calls' => [[
                                'id' => 'call_date_1',
                                'type' => 'function',
                                'function' => [
                                    'name' => 'check_date_availability',
                                    'arguments' => json_encode(['date' => '2026-12-20']),
                                ],
                            ]],
                        ],
                    ]],
                ], 200)
                ->push([
                    'choices' => [[
                        'message' => [
                            'role' => 'assistant',
                            'content' => 'Halo Kak Dinda, tanggal 20 Desember 2026 sudah terisi di sistem kami.',
                        ],
                    ]],
                ], 200),
        ]);

        if (env('GROQ_API_KEY')) {
            $simRes = $this->postJson('/api/simulator/chat', [
                'client_name' => 'Dinda',
                'message' => 'Tanggal 20 Desember 2026 masih kosong?',
                'history' => [],
            ])->assertOk()->assertJson(['success' => true]);
            $this->assertStringContainsString('sudah terisi', (string) $simRes->json('reply'));
        }

        // BUG-29: Timezone is Asia/Jakarta and Dec 1..31 export includes 2026-12-31 & excludes 2026-11-30
        $this->assertEquals('Asia/Jakarta', config('app.timezone'));

        $novBooking = Booking::create([
            'user_id' => $owner->id,
            'client_name' => 'Klien Nov30',
            'client_wa_number' => '628111000111',
            'event_date' => '2026-11-30',
            'package_name' => 'Paket Nov',
            'package_price' => 4000000,
            'paid_amount' => 4000000,
            'payment_status' => 'Lunas',
        ]);
        Payment::create([
            'user_id' => $owner->id,
            'booking_id' => $novBooking->id,
            'amount' => 4000000,
            'payment_date' => '2026-11-30',
            'method' => 'Transfer Bank',
        ]);

        $dec31Booking = Booking::create([
            'user_id' => $owner->id,
            'client_name' => 'Klien Des31',
            'client_wa_number' => '628111000222',
            'event_date' => '2026-12-31',
            'package_name' => 'Paket Des',
            'package_price' => 5000000,
            'paid_amount' => 5000000,
            'payment_status' => 'Lunas',
        ]);
        Payment::create([
            'user_id' => $owner->id,
            'booking_id' => $dec31Booking->id,
            'amount' => 5000000,
            'payment_date' => '2026-12-31',
            'method' => 'Transfer Bank',
        ]);

        $csvResp = $this->get('/api/finance/export/csv?start=2026-12-01&end=2026-12-31')->assertOk();
        $csvContent = $csvResp->streamedContent();
        $this->assertStringContainsString('Klien Des31', $csvContent);
        $this->assertStringNotContainsString('Klien Nov30', $csvContent);

        $xml = (new \App\Services\SpreadsheetMLReportService($owner->id, '2026-12-01', '2026-12-31'))->generateXml();
        $this->assertStringContainsString('Klien Des31', $xml);
        $this->assertStringNotContainsString('Klien Nov30', $xml);
    }

    public function test_bug30_followup_preview_saves_template_and_executes_after_confirmation(): void
    {
        Http::fake([
            'https://api.fonnte.com/device' => Http::response(['device_status' => 'connect'], 200),
            'https://api.fonnte.com/send' => Http::response(['status' => true, 'id' => 'fu-1'], 200),
        ]);

        $owner = $this->createOwner();
        $owner->update([
            'fonnte_token' => 'test-fonnte-fu-token',
            'wa_status' => 'connected',
        ]);
        $this->actingAs($owner);

        $fuChat = \App\Models\Chat::create([
            'user_id' => $owner->id,
            'client_wa_number' => '628123456001',
            'client_name' => 'Sari',
            'package' => 'Paket Exclusive',
            'event_date' => '2026-12-25',
            'status' => 'Follow Up',
        ]);
        \App\Models\Chat::create([
            'user_id' => $owner->id,
            'client_wa_number' => '628123456002',
            'client_name' => 'BookedLead',
            'status' => 'Booked',
        ]);

        $draftTemplate = 'Halo Kak {nama}, promo {paket} tanggal {tanggal} siap dibantu!';
        $prevRes = $this->getJson('/api/followup/preview/1?template=' . urlencode($draftTemplate))->assertOk();
        $prevRes->assertJson([
            'success' => true,
            'count' => 1,
            'sample_message' => 'Halo Kak Sari, promo Paket Exclusive tanggal 2026-12-25 siap dibantu!',
        ]);
        $prevRes->assertJsonFragment([
            'name' => 'Sari',
            'phone' => '628123456001',
            'wa_number' => '628123456001',
        ]);

        $procRes = $this->postJson('/api/followup/process/1', [
            'template' => $draftTemplate,
        ])->assertOk();
        $procRes->assertJson([
            'success' => true,
            'sent_count' => 1,
            'total' => 1,
        ]);

        $this->assertDatabaseHas('users', [
            'id' => $owner->id,
            'fu_1_template' => $draftTemplate,
        ]);
        $this->assertDatabaseHas('chats', [
            'id' => $fuChat->id,
            'status' => 'Done Follow-up 1',
        ]);
    }

    public function test_leads_date_picker_and_consistent_wa_phone_normalization_and_validation(): void
    {
        $owner = $this->createOwner();
        $this->actingAs($owner);

        // Leads page renders date picker (<input type="date">) and tel input for WA
        $leadsPage = $this->get('/leads')->assertOk();
        $leadsPage->assertSee('type="date" id="editLeadEventDate"', false);
        $leadsPage->assertSee('type="tel" inputmode="tel"', false);
        $leadsPage->assertDontSee('Contoh: 12 Dec 2026');

        // Invalid WA numbers are rejected consistently (422)
        $this->postJson('/api/chats', [
            'client_name' => 'Invalid WA',
            'client_wa_number' => 'abc123',
        ])->assertStatus(422);

        $this->postJson('/api/chats', [
            'client_name' => 'Too Short',
            'client_wa_number' => '0812',
        ])->assertStatus(422);

        // Accepts 08... format and normalizes to 62... + stores event_date in Y-m-d in DB
        $this->postJson('/api/chats', [
            'client_name' => 'TES Sari 08',
            'client_wa_number' => '085878067644',
            'event_date' => '2026-12-25',
            'status' => 'Follow Up',
        ])->assertOk()->assertJson(['success' => true]);

        $this->assertDatabaseHas('chats', [
            'user_id' => $owner->id,
            'client_name' => 'TES Sari 08',
            'client_wa_number' => '6285878067644',
            'event_date' => '2026-12-25',
        ]);

        // Accepts +62... and +62 08... formats and normalizes identically to 62...
        $this->postJson('/api/chats', [
            'client_name' => 'TES Sari +62',
            'client_wa_number' => '+62 858-7806-7645',
            'event_date' => '2026-12-26',
            'status' => 'New Inquiry',
        ])->assertOk()->assertJson(['success' => true]);

        $this->assertDatabaseHas('chats', [
            'user_id' => $owner->id,
            'client_name' => 'TES Sari +62',
            'client_wa_number' => '6285878067645',
            'event_date' => '2026-12-26',
        ]);

        // Edit Lead allows updating client_wa_number & event_date cleanly to DB
        $editChat = \App\Models\Chat::where('client_wa_number', '6285878067645')->firstOrFail();
        $this->postJson("/api/chats/{$editChat->id}/edit", [
            'client_name' => 'TES Sari Updated',
            'client_wa_number' => '081122334455',
            'event_date' => '2026-12-30',
        ])->assertOk()->assertJson(['success' => true]);

        $this->assertDatabaseHas('chats', [
            'id' => $editChat->id,
            'client_name' => 'TES Sari Updated',
            'client_wa_number' => '6281122334455',
            'event_date' => '2026-12-30',
        ]);

        $this->assertEquals('6285878067644', \App\Services\StudioHelper::normalizePhone('+62 0858-7806-7644'));
        $this->assertTrue(\App\Services\StudioHelper::isValidPhone('085878067644'));
        $this->assertTrue(\App\Services\StudioHelper::isValidPhone('+6285878067644'));
        $this->assertFalse(\App\Services\StudioHelper::isValidPhone('0812'));
    }

    public function test_bug08_bug09_bug10_invoice_sync_lead_booking_link_and_calendar_defaults(): void
    {
        $owner = $this->createOwner();
        $this->actingAs($owner);

        // BUG-08: Legacy booking with paid_amount=3jt & invoice -> pelunasan via Finance updates BOTH booking and public /i/{uuid} to Lunas!
        $booking = Booking::create([
            'user_id' => $owner->id,
            'client_name' => 'TES Sari Lunas',
            'client_wa_number' => '+62 812-3456-7890',
            'event_date' => '2026-12-22',
            'package_name' => 'Paket Wedding',
            'package_price' => 10000000,
            'package_qty' => 1,
            'paid_amount' => 3000000,
            'total_income' => 10000000,
            'payment_status' => 'DP 1',
        ]);

        // Create invoice with initial DP 3jt (stale status saved on DB column originally)
        $invRes = $this->postJson('/api/invoices', [
            'booking_id' => $booking->id,
            'invoice_date' => '2026-12-02',
            'client_name' => 'TES Sari Lunas',
            'client_wa' => '081234567890',
            'package_name' => 'Paket Wedding',
            'package_price' => 10000000,
            'dp1_amount' => 3000000,
            'total_dp' => 3000000,
            'termin_label' => 'Uang Muka / DP 1',
        ])->assertOk();

        $invId = $invRes->json('id');
        // BUG-10: invoice_date 2026-12-02 produces INV-202612-001 (NOT 202610)
        $this->assertStringStartsWith('INV-202612-', $invRes->json('invoice_number'));

        // Public /i/{uuid} shows Terbayar Sebagian Rp 3.000.000 before pelunasan
        $inv = Invoice::findOrFail($invId);
        $this->get('/i/' . $inv->id)
            ->assertOk()
            ->assertSee('Status: Terbayar Sebagian')
            ->assertSee('3.000.000');

        // Also test /api/invoices/settings?invoice_date=2027-01-15 follows invoice_date month
        $settingsNext = $this->getJson('/api/invoices/settings?invoice_date=2027-01-15')->assertOk();
        $this->assertStringStartsWith('INV-202701-', $settingsNext->json('next_invoice_number'));

        // Pelunasan from Finance updates Payment table, Booking, Invoice, AND public /i/{uuid} immediately
        $this->postJson("/api/finance/operations/settle-payment/{$booking->id}")
            ->assertOk()
            ->assertJson(['success' => true]);

        $booking->refresh();
        $this->assertEquals('Lunas', $booking->payment_status);
        $this->assertEquals(10000000, (float) $booking->paid_amount);

        // API getInvoice & public /i/{uuid} both reflect Lunas and Sisa Rp 0 live
        $this->getJson("/api/invoices/{$invId}")
            ->assertOk()
            ->assertJson([
                'payment_status' => 'Lunas',
                'total_dp' => 10000000,
                'remaining_balance' => 0,
            ]);

        $this->get('/i/' . $inv->id)
            ->assertOk()
            ->assertSee('Status: Lunas')
            ->assertSee('Rp 10.000.000')
            ->assertSee('Sisa Tagihan:')
            ->assertDontSee('Terbayar Sebagian');

        // BUG-09: Autocomplete /api/leads/search case-insensitive + phone variants + booking->lead Booked sync across manual, public, & quotation
        $leadDanu = \App\Models\Chat::create([
            'user_id' => $owner->id,
            'client_name' => 'Danu Wijaya',
            'client_wa_number' => '+62 800-0000-0001',
            'status' => 'New Inquiry',
        ]);

        // Case-insensitive search matches lowercase 'danu' and phone '0800'
        $searchRes = $this->getJson('/api/leads/search?q=danu')->assertOk()->json();
        $this->assertNotEmpty($searchRes);
        $this->assertEquals($leadDanu->id, $searchRes[0]['id']);

        // Manual booking linking leadDanu sets lead_id, normalizes phone to 62..., and changes lead status to Booked
        $manualBookingRes = $this->postJson('/api/bookings', [
            'lead_id' => $leadDanu->id,
            'client_name' => 'Danu Wijaya',
            'client_wa_number' => '080000000001',
            'event_date' => '2026-12-28',
            'package_name' => 'Wedding Cinema',
            'package_price' => 8000000,
        ])->assertOk();
        $this->assertEquals($leadDanu->id, $manualBookingRes->json('booking.lead_id'));
        $this->assertEquals('6280000000001', $manualBookingRes->json('booking.client_wa_number'));
        $leadDanu->refresh();
        $this->assertEquals('Booked', $leadDanu->status);
        $this->assertEquals('6280000000001', $leadDanu->client_wa_number);

        // Follow-up preview & execution skip Booked leads even if another booking wasn't checked
        $previewFu = $this->getJson('/api/followup/preview/1')->assertOk()->json();
        $recipientIds = collect($previewFu['recipients'] ?? [])->pluck('id')->all();
        $this->assertNotContains($leadDanu->id, $recipientIds);

        // Public booking without token (when another earlier owner exists) still resolves to Penapict owner and creates Booked lead
        User::create([
            'name' => 'Old Seed Owner',
            'email' => 'oldseed@example.com',
            'password' => Hash::make('Secret123!'),
            'role' => 'owner',
        ]);
        $this->get('/book')->assertOk();
        $this->post('/book', [
            'paket' => 'Paket Tanpa Token',
            'groom_name' => 'Bagas',
            'bride_name' => 'Lia',
            'parents_name' => 'Bpk & Ibu',
            'event_date' => '2026-12-29',
            'email' => 'bagas@example.com',
            'whatsapp' => '081900001111',
            'lead_source' => 'Instagram',
            'captcha_answer' => session('public_booking_captcha'),
        ])->assertOk()->assertJson(['success' => true, 'lead_status' => 'Booked']);

        // Public booking with token creates normalized Lead with status Booked
        $pubToken = $owner->getPublicBookingToken();
        $this->get('/book/' . $pubToken)->assertOk();
        $this->post('/book/' . $pubToken, [
            'paket' => 'Paket Public',
            'groom_name' => 'Raka',
            'bride_name' => 'Sinta',
            'parents_name' => 'Bpk & Ibu',
            'event_date' => '2026-12-29',
            'email' => 'raka@example.com',
            'whatsapp' => '081987654321',
            'lead_source' => 'Instagram',
            'captcha_answer' => session('public_booking_captcha'),
        ])->assertOk()->assertJson(['success' => true, 'lead_status' => 'Booked']);
        $this->assertDatabaseHas('bookings', [
            'user_id' => $owner->id,
            'client_wa_number' => '6281987654321',
        ]);
        $this->assertDatabaseHas('chats', [
            'user_id' => $owner->id,
            'client_wa_number' => '6281987654321',
            'status' => 'Booked',
        ]);

        // Quotation save creates Proposal Sent lead, then convert upgrades it to Booked
        $qRes = $this->postJson('/api/quotations', [
            'client' => 'Bima & Tara',
            'phone' => '+62 813-5555-7777',
            'event_date' => '2026-12-30',
            'status' => 'Terkirim',
            'grandTotal' => 6000000,
            'items' => [['name' => 'Prewedding', 'price' => 6000000]],
        ])->assertOk();
        $this->assertDatabaseHas('chats', [
            'user_id' => $owner->id,
            'client_wa_number' => '6281355557777',
            'status' => 'Proposal Sent',
        ]);
        $this->postJson('/api/quotations/' . $qRes->json('id') . '/convert')->assertOk();
        $this->assertDatabaseHas('chats', [
            'user_id' => $owner->id,
            'client_wa_number' => '6281355557777',
            'status' => 'Booked',
        ]);

        // Quotation with a distinct client name ('tes') reusing an already-Booked test WA number still creates its own Lead in Leads CRM
        $qSameWa = $this->postJson('/api/quotations', [
            'client' => 'tes',
            'phone' => '080000000001', // same phone as already-Booked Danu Wijaya
            'event_date' => '2026-12-30',
            'venue' => 'JKBJK',
            'status' => 'Terkirim',
            'grandTotal' => 10000000,
            'items' => [['name' => 'Wedding Gold', 'price' => 10000000]],
        ])->assertOk();
        $this->postJson('/api/quotations/' . $qSameWa->json('id') . '/convert')->assertOk();
        $this->assertDatabaseHas('chats', [
            'user_id' => $owner->id,
            'client_name' => 'tes',
            'client_wa_number' => '6280000000001',
            'status' => 'Booked',
        ]);

        // Unlinked booking heals automatically when Leads CRM fetches /api/chats
        $orphanBooking = Booking::create([
            'user_id' => $owner->id,
            'client_name' => 'Orphan Booking Client',
            'client_wa_number' => '082233445566',
            'event_date' => '2026-12-31',
            'package_name' => 'Paket Silver',
            'package_price' => 5000000,
        ]);
        $chatsJson = $this->getJson('/api/chats')->assertOk()->json();
        $chatWaList = collect($chatsJson)->pluck('client_wa_number')->all();
        $chatNameList = collect($chatsJson)->pluck('client_name')->all();
        $this->assertContains('6281987654321', $chatWaList);
        $this->assertContains('6281355557777', $chatWaList);
        $this->assertContains('6282233445566', $chatWaList);
        $this->assertContains('tes', $chatNameList);
        $orphanBooking->refresh();
        $this->assertNotNull($orphanBooking->lead_id);

        // BUG-10: Booking & Invoice views contain no stale hardcoded 202610 / Oktober 2026 defaults
        $bookingHtml = $this->get('/booking')->assertOk()->getContent();
        $this->assertStringNotContainsString('Oktober 2026', $bookingHtml);
        $invoiceHtml = $this->get('/invoice')->assertOk()->getContent();
        $this->assertStringNotContainsString('INV-202610-006', $invoiceHtml);
        $this->assertStringNotContainsString('12 Oktober 2026', $invoiceHtml);
        $this->assertStringNotContainsString('September 2026', $invoiceHtml);
    }

    public function test_bug11_bug12_bug13_wa_status_ai_resolution_rate_and_hris_payslip(): void
    {
        $owner = $this->createOwner();
        $this->actingAs($owner);

        // BUG-11: Unified /api/wa/status + no hardcoded WhatsApp Connected in /chat
        $owner->fonnte_token = null;
        $owner->wa_status = 'connected';
        $owner->save();

        $waRes = $this->getJson('/api/wa/status')->assertOk();
        $waRes->assertJson([
            'connected' => false,
            'status' => 'disconnected',
            'has_token' => false,
            'message' => 'Token Fonnte belum diatur',
        ]);

        $chatHtml = $this->get('/chat')->assertOk()->getContent();
        $this->assertStringContainsString('Memeriksa WhatsApp...', $chatHtml);
        $this->assertStringContainsString('syncWaStatusHeader', $chatHtml);
        $this->assertStringNotContainsString('<div class="status-pill"><div class="status-dot"></div>WhatsApp Connected</div>', $chatHtml);

        $this->postJson('/settings/token', ['fonnte_token' => 'test-token-123'])->assertOk();
        $waAfterToken = $this->getJson('/api/wa/status')->assertOk();
        $waAfterToken->assertJson([
            'has_token' => true,
            'connected' => false,
        ]);

        // BUG-12: Manual lead without client messages does NOT inflate AI Resolution Rate
        $this->postJson('/api/chats', [
            'client_name' => 'Lead Pameran 1',
            'client_wa_number' => '081200001111',
            'status' => 'New Inquiry',
        ])->assertOk();

        $statsEmpty = $this->getJson('/api/dashboard/stats')->assertOk();
        $this->assertEquals(0, $statsEmpty->json('total_chats_all'));
        $this->assertEquals(0, $statsEmpty->json('ai_resolved_chats'));
        $this->assertEquals(0, $statsEmpty->json('resolution_rate'));

        // Chat with incoming client message + AI reply (no takeover) => 100% (1/1)
        $chatAi = \App\Models\Chat::create([
            'user_id' => $owner->id,
            'client_name' => 'Client AI',
            'client_wa_number' => '6281200002222',
            'status' => 'New Inquiry',
            'is_human_takeover' => false,
        ]);
        \App\Models\Message::create(['chat_id' => $chatAi->id, 'sender' => 'client', 'message' => 'Halo kak']);
        \App\Models\Message::create(['chat_id' => $chatAi->id, 'sender' => 'ai', 'message' => 'Halo Kak! Ada yang bisa dibantu?']);

        // Chat with incoming client message + human takeover => 50% (1/2)
        $chatHuman = \App\Models\Chat::create([
            'user_id' => $owner->id,
            'client_name' => 'Client Human',
            'client_wa_number' => '6281200003333',
            'status' => 'New Inquiry',
            'is_human_takeover' => true,
        ]);
        \App\Models\Message::create(['chat_id' => $chatHuman->id, 'sender' => 'client', 'message' => 'Mau ketemu admin']);

        $statsReal = $this->getJson('/api/dashboard/stats')->assertOk();
        $this->assertEquals(2, $statsReal->json('total_chats_all'));
        $this->assertEquals(1, $statsReal->json('ai_resolved_chats'));
        $this->assertEquals(50, $statsReal->json('resolution_rate'));
        $this->assertEquals(1, $statsReal->json('pending_takeovers'));

        // BUG-13: HRIS Payroll slip uses selected period_month & SLIP/{YYYY}/{MM}/{CODE}, and verified note only when paid
        $emp = HrisEmployee::first() ?: HrisEmployee::create([
            'user_id' => $owner->id,
            'auth_user_id' => $owner->id,
            'employee_code' => 'ADM-001',
            'name' => 'Penapict Owner',
            'email' => $owner->email,
            'role' => 'owner',
            'status' => 'active',
        ]);

        $draftPayroll = HrisPayroll::create([
            'user_id' => $owner->id,
            'employee_id' => $emp->id,
            'period_month' => '2026-11',
            'base_salary' => 5000000,
            'allowance' => 500000,
            'net_salary' => 5500000,
            'status' => 'draft',
        ]);
        $this->get("/hris/payslip/{$draftPayroll->id}/print")
            ->assertOk()
            ->assertSee('SLIP/2026/11/ADM-001')
            ->assertSee('November 2026')
            ->assertSee('Status: DRAF')
            ->assertDontSee('Slip gaji telah diverifikasi');

        $savePayRes = $this->postJson('/api/hris/admin/payroll/save', [
            'employee_id' => $emp->id,
            'period_month' => '2026-11',
            'base_salary' => 5000000,
            'allowance' => 500000,
            'overtime_pay' => 0,
            'bonus' => 0,
            'late_deductions' => 0,
            'unexcused_deductions' => 0,
            'other_deductions' => 0,
        ])->assertOk()->assertJson(['success' => true]);

        $paidId = $savePayRes->json('payroll.id');
        $this->get("/hris/payslip/{$paidId}/print")
            ->assertOk()
            ->assertSee('SLIP/2026/11/ADM-001')
            ->assertSee('November 2026')
            ->assertSee('Status: DITERBITKAN')
            ->assertSee('Slip gaji telah diverifikasi')
            ->assertDontSee('SLIP/2026/12/ADM-001');
    }

    public function test_bug14_bug28_bug31_quotation_convert_addons_ai_history_and_dp_validation(): void
    {
        $owner = $this->createOwner();
        $this->actingAs($owner);

        // BUG-14: Quotation convert maps main item + addons using 'harga' without double-counting, status Menunggu DP, paid 0
        $qRes = $this->postJson('/api/quotations', [
            'client' => 'Andi & Maya',
            'phone' => '081277778888',
            'event_date' => '2026-12-27',
            'status' => 'Terkirim',
            'discount' => 500000,
            'grandTotal' => 9000000,
            'items' => [
                ['name' => 'Paket Platinum', 'harga' => 8000000, 'qty' => 1],
                ['name' => 'Drone Aerial', 'harga' => 1500000, 'qty' => 1],
            ],
        ])->assertOk();

        $conv = $this->postJson('/api/quotations/' . $qRes->json('id') . '/convert')->assertOk();
        $conv->assertJson([
            'success' => true,
            'booking' => [
                'package_name' => 'Paket Platinum',
                'package_price' => 8000000,
                'package_qty' => 1,
                'paid_amount' => 0,
                'payment_status' => 'Menunggu DP',
                'total_income' => 9000000,
            ],
        ]);
        $booking = Booking::findOrFail($conv->json('booking.id'));
        $this->assertEquals('Drone Aerial', $booking->addons[0]['name']);
        $this->assertEquals(1500000, (float) $booking->addons[0]['price']);
        $this->assertEquals(9000000, \App\Services\StudioHelper::getBookingContractTotal($booking));

        // BUG-28: Simulator & WhatsApp webhook pass history without duplicating the latest incoming message
        $capturedMessages = [];
        Http::fake([
            'https://api.groq.com/*' => function ($req) use (&$capturedMessages) {
                $capturedMessages[] = $req->data()['messages'] ?? [];
                return Http::response([
                    'choices' => [[
                        'message' => ['content' => 'Tadi Kakak menanyakan Paket Gold untuk tanggal 20 Desember di Bandung ya Kak.'],
                    ]],
                ], 200);
            },
            'https://api.fonnte.com/*' => Http::response(['status' => true], 200),
        ]);

        $this->postJson('/api/simulator/chat', [
            'client_name' => 'Kak Danu',
            'message' => 'Yang tadi saya tanya paket apa ya?',
            'history' => [
                ['role' => 'user', 'content' => 'Halo, saya tanya Paket Gold untuk 20 Desember di Bandung'],
                ['role' => 'assistant', 'content' => 'Halo Kak Danu! Paket Gold Rp 10jt ya.'],
            ],
        ])->assertOk()->assertJson(['success' => true]);

        $simMsgs = $capturedMessages[0] ?? [];
        $this->assertStringContainsString('KONTEKS & RIWAYAT PERCAKAPAN', $simMsgs[0]['content'] ?? '');
        $this->assertEquals('Halo, saya tanya Paket Gold untuk 20 Desember di Bandung', $simMsgs[1]['content'] ?? '');
        $this->assertEquals('Yang tadi saya tanya paket apa ya?', $simMsgs[3]['content'] ?? '');

        // Real WhatsApp webhook with DB messages history
        $owner->webhook_secret = 'wh-sec-bug28';
        $owner->fonnte_token = 'tok-bug28';
        $owner->save();
        $waChat = \App\Models\Chat::create([
            'user_id' => $owner->id,
            'client_name' => 'Danu WA',
            'client_wa_number' => '6281299990000',
            'status' => 'New Inquiry',
            'is_human_takeover' => false,
        ]);
        \App\Models\Message::create(['chat_id' => $waChat->id, 'sender' => 'client', 'message' => 'Tanya Paket Silver tanggal 15 Jan']);
        \App\Models\Message::create(['chat_id' => $waChat->id, 'sender' => 'ai', 'message' => 'Siap Kak, Paket Silver Rp 6jt']);

        $this->postJson('/api/public/wa/wh-sec-bug28', [
            'sender' => '6281299990000',
            'name' => 'Danu WA',
            'message' => 'Jadi paket apa yang tadi saya pilih?',
        ])->assertOk();

        $waMsgs = $capturedMessages[1] ?? [];
        $userContents = array_values(array_map(
            fn ($m) => $m['content'],
            array_filter($waMsgs, fn ($m) => ($m['role'] ?? '') === 'user')
        ));
        $this->assertEquals([
            'Tanya Paket Silver tanggal 15 Jan',
            'Jadi paket apa yang tadi saya pilih?',
        ], $userContents);

        // BUG-31: Server validation rejects dp_percentage=150 or missing, accepts 1..100
        $owner->update(['dp_percentage' => 20]);
        $this->postJson('/settings/business-profile', [
            'business_name' => 'PENAPICT',
            'dp_percentage' => 150,
        ])->assertStatus(422);
        $this->assertEquals(20, (int) $owner->fresh()->dp_percentage);

        $this->postJson('/settings/business-profile', [
            'business_name' => 'PENAPICT',
        ])->assertStatus(422);

        $this->postJson('/settings/business-profile', [
            'name' => 'PENAPICT',
            'email' => $owner->email,
            'business_name' => 'PENAPICT',
            'dp_percentage' => 25,
        ])->assertOk()->assertJson(['success' => true]);
        $this->assertEquals(25, (int) $owner->fresh()->dp_percentage);
    }

    public function test_bug32_bug33_bug34_payroll_export_stock_validation_and_team_invite(): void
    {
        $owner = $this->createOwner();
        $this->actingAs($owner);

        // BUG-32: Finance payroll export uses /api/finance/export/payroll with period filter (distinct from general finance export)
        $emp = HrisEmployee::create([
            'user_id' => $owner->id,
            'employee_code' => 'EMP-099',
            'name' => 'Budi Fotografer',
            'email' => 'budi.fg@example.com',
            'division' => 'Fotografi',
            'role' => 'production',
            'status' => 'active',
        ]);
        HrisPayroll::create([
            'user_id' => $owner->id,
            'employee_id' => $emp->id,
            'period_month' => '2026-12',
            'base_salary' => 5000000,
            'allowance' => 500000,
            'net_salary' => 5500000,
            'status' => 'paid',
        ]);
        HrisPayroll::create([
            'user_id' => $owner->id,
            'employee_id' => $emp->id,
            'period_month' => '2026-11',
            'base_salary' => 4000000,
            'allowance' => 0,
            'net_salary' => 4000000,
            'status' => 'paid',
        ]);

        $payrollCsv = $this->get('/api/finance/export/payroll?start=2026-12-01&end=2026-12-31')->assertOk();
        $csvBody = $payrollCsv->streamedContent();
        $this->assertStringContainsString('LAPORAN PAYROLL RESMI STUDIO', $csvBody);
        $this->assertStringContainsString('Budi Fotografer', $csvBody);
        $this->assertStringContainsString('2026-12', $csvBody);
        $this->assertStringNotContainsString('2026-11', $csvBody);

        $financeHtml = $this->get('/finance')->assertOk()->getContent();
        $this->assertStringContainsString('exportTeamPayrollCsv()', $financeHtml);
        $this->assertStringContainsString('Ekspor Payroll (.csv)', $financeHtml);

        // BUG-33: Stock server validations & insufficient balance guard
        $item = \App\Models\StockItem::create([
            'user_id' => $owner->id,
            'name' => 'Album 20x30',
            'category' => 'Cetak & Album',
            'unit' => 'pcs',
            'stock_system' => 10,
            'min_stock' => 2,
            'price' => 150000,
        ]);

        $this->postJson('/api/stock/opnames', [
            'stock_item_id' => $item->id,
            'physical_stock' => -5,
        ])->assertStatus(422);

        $this->postJson('/api/stock/opnames', [
            'stock_item_id' => $item->id,
            'physical_stock' => 8,
            'notes' => 'Opname fisik valid',
        ])->assertOk()->assertJson(['success' => true]);
        $this->assertEquals(8, (int) $item->fresh()->stock_system);
        $this->assertDatabaseHas('stock_opnames', [
            'stock_item_id' => $item->id,
            'physical_stock' => 8,
            'status' => 'approved',
        ]);

        $this->postJson('/api/stock/purchases', [
            'stock_item_id' => $item->id,
            'qty' => 5,
            'unit_price' => 1000,
        ])->assertStatus(422)->assertJson(['success' => false]);

        $this->postJson('/api/stock/balance/topup', [
            'amount' => 500,
        ])->assertStatus(422);

        $this->postJson('/api/stock/balance/topup', [
            'amount' => 50000,
        ])->assertOk()->assertJson(['success' => true, 'new_balance' => 50000]);

        $this->postJson('/api/stock/purchases', [
            'stock_item_id' => $item->id,
            'qty' => 5,
            'unit_price' => 1000,
        ])->assertOk()->assertJson(['success' => true, 'new_balance' => 45000]);
        $this->assertEquals(13, (int) $item->fresh()->stock_system);

        // BUG-34: Team invite requires non-empty name and supports Finance & Accounting role
        Mail::fake();
        $this->postJson('/api/team/invite', [
            'name' => '',
            'email' => 'noname@example.com',
            'role' => 'Admin CS',
        ])->assertStatus(422);

        $invFin = $this->postJson('/api/team/invite', [
            'name' => 'Rina Keuangan',
            'email' => 'rina.finance@example.com',
            'role' => 'Finance & Accounting',
        ])->assertOk()->assertJson([
            'success' => true,
            'mail_sent' => true,
            'mail_error' => null,
        ]);
        $this->assertNotEmpty($invFin->json('mail_driver'));

        $this->assertDatabaseHas('team_members', [
            'user_id' => $owner->id,
            'name' => 'Rina Keuangan',
            'email' => 'rina.finance@example.com',
            'role' => 'Finance & Accounting',
        ]);

        $memberId = $invFin->json('member.id');
        $resendRes = $this->postJson("/api/team/members/{$memberId}/resend")
            ->assertOk()
            ->assertJson([
                'success' => true,
                'mail_sent' => true,
                'mail_error' => null,
            ]);
        $this->assertNotEmpty($resendRes->json('mail_driver'));
    }

    public function test_bug35_bug37_bug15_delete_logs_public_protection_and_event_workspace(): void
    {
        $owner = User::create([
            'name' => 'Owner Studio',
            'email' => 'owner.b35@penapict.my.id',
            'password' => Hash::make('Secret123!'),
            'role' => 'owner',
            'business_name' => 'PENAPICT',
        ]);
        $pubToken = $owner->getPublicBookingToken();

        // BUG-37: Direct POST without captcha/session or with honeypot is rejected (422)
        $this->postJson("/book/{$pubToken}", [
            'paket' => 'Paket Gold',
            'groom_name' => 'Bot',
            'bride_name' => 'Spam',
            'parents_name' => 'Bpk & Ibu',
            'event_date' => '2026-12-30',
            'email' => 'bot@example.com',
            'whatsapp' => '081234567890',
            'lead_source' => 'Instagram',
        ])->assertStatus(422);

        $this->get("/book/{$pubToken}")->assertOk();
        $captchaAns = session('public_booking_captcha');
        $this->postJson("/book/{$pubToken}", [
            'paket' => 'Paket Gold',
            'groom_name' => 'Bot',
            'bride_name' => 'Honeypot',
            'parents_name' => 'Bpk & Ibu',
            'event_date' => '2026-12-30',
            'email' => 'bot2@example.com',
            'whatsapp' => '081234567891',
            'lead_source' => 'Instagram',
            'website_url' => 'https://spam.example.com',
            'captcha_answer' => $captchaAns,
        ])->assertStatus(422);

        // Legitimate public booking succeeds with Menunggu DP and does NOT lock date before DP verification
        $this->postJson("/book/{$pubToken}", [
            'paket' => 'Paket Gold',
            'groom_name' => 'Ardi',
            'bride_name' => 'Nia',
            'parents_name' => 'Bpk & Ibu',
            'event_date' => '2026-12-30',
            'email' => 'ardi@example.com',
            'whatsapp' => '081234567892',
            'lead_source' => 'Instagram',
            'captcha_answer' => $captchaAns,
        ])->assertOk()->assertJson(['success' => true]);

        $availBefore = \App\Services\AiBrainService::checkDateAvailability($owner, '2026-12-30');
        $this->assertTrue($availBefore['available']);

        $pubBooking = Booking::where('user_id', $owner->id)->firstOrFail();
        $this->actingAs($owner);
        $this->postJson("/api/bookings/{$pubBooking->id}/verify-dp", ['amount' => 1000000])->assertOk();
        $availAfter = \App\Services\AiBrainService::checkDateAvailability($owner, '2026-12-30');
        $this->assertFalse($availAfter['available']);

        // BUG-35: Deleting booking logs booking_deleted and flags prior booking logs as deleted
        $this->deleteJson("/api/bookings/{$pubBooking->id}")->assertOk();
        $this->assertDatabaseHas('system_activities', [
            'user_id' => $owner->id,
            'type' => 'booking_deleted',
        ]);
        $stats = $this->getJson('/api/dashboard/stats')->assertOk()->json();
        $createdFeed = collect($stats['feed'])->firstWhere('type', 'booking_created');
        $this->assertNotNull($createdFeed);
        $this->assertTrue((bool) ($createdFeed['is_deleted_subject'] ?? false));
        $deletedFeed = collect($stats['feed'])->firstWhere('type', 'booking_deleted');
        $this->assertNotNull($deletedFeed);

        // BUG-15: Event Workspace tab handler & details exist in booking view
        $bookingHtml = $this->get('/booking')->assertOk()->getContent();
        $this->assertStringContainsString("switchWorkspaceTab('workspace')", $bookingHtml);
        $this->assertStringContainsString('ws_section_workspace', $bookingHtml);
        $this->assertStringContainsString('ws_workspace_details', $bookingHtml);

        // BUG-37 (Turnstile): When Turnstile keys are configured, /book and /review verify cf-turnstile-response
        config(['services.turnstile.site_key' => 'test-site-key', 'services.turnstile.secret' => 'test-secret']);
        $bookHtml = $this->get("/book/{$pubToken}")->assertOk()->getContent();
        $this->assertStringContainsString('cf-turnstile', $bookHtml);
        $this->postJson("/book/{$pubToken}", [
            'paket' => 'Paket Gold',
            'groom_name' => 'Bot',
            'bride_name' => 'NoToken',
            'parents_name' => 'Bpk & Ibu',
            'event_date' => '2026-12-30',
            'email' => 'bot3@example.com',
            'whatsapp' => '081234567893',
            'lead_source' => 'Instagram',
        ])->assertStatus(422);

        \Illuminate\Support\Facades\Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => \Illuminate\Support\Facades\Http::response(['success' => true], 200),
        ]);
        $this->postJson('/review/general', [
            'client_name' => 'Klien Review',
            'user_id' => $owner->id,
            'rating_overall' => 5,
            'cf-turnstile-response' => 'valid-mock-token',
        ])->assertOk()->assertJson(['success' => true]);
    }

    public function test_bug16_bug17_bug18_production_track_in_production_count_and_activity_logs(): void
    {
        $owner = User::create([
            'name' => 'Owner Studio',
            'email' => 'owner.b16@penapict.my.id',
            'password' => Hash::make('Secret123!'),
            'role' => 'owner',
            'business_name' => 'PENAPICT',
        ]);
        $staff = User::create([
            'name' => 'Sari Admin CS',
            'email' => 'sari.b16@penapict.my.id',
            'password' => Hash::make('Secret123!'),
            'role' => 'admin_cs',
            'owner_id' => $owner->id,
            'email_verified_at' => now(),
        ]);

        // BUG-17: Future booking does NOT count as In-Production; past non-Delivery booking DOES count
        $this->actingAs($owner);
        $futureRes = $this->postJson('/api/bookings', [
            'client_name' => 'Acara Masa Depan',
            'client_wa_number' => '081234560001',
            'event_date' => now()->addDays(30)->format('Y-m-d'),
            'package_name' => 'Paket Gold',
            'package_price' => 5000000,
            'production_status' => 'Pre-Event',
        ])->assertOk();
        $futureId = $futureRes->json('booking.id');

        $statsFutureOnly = $this->getJson('/api/dashboard/stats')->assertOk()->json();
        $this->assertEquals(0, (int) ($statsFutureOnly['production_summary']['in_production'] ?? -1));

        $pastRes = $this->postJson('/api/bookings', [
            'client_name' => 'Acara Sudah Lewat',
            'client_wa_number' => '081234560002',
            'event_date' => now()->subDays(5)->format('Y-m-d'),
            'package_name' => 'Paket Gold',
            'package_price' => 5000000,
            'production_status' => 'Editing',
        ])->assertOk();
        $pastId = $pastRes->json('booking.id');

        $statsWithPast = $this->getJson('/api/dashboard/stats')->assertOk()->json();
        $this->assertEquals(1, (int) ($statsWithPast['production_summary']['in_production'] ?? -1));

        // Marking past booking as 'Selesai & Terkirim' must reduce In-Production to 0 in DB
        $this->postJson('/api/bookings', [
            'id' => $pastId,
            'production_status' => 'Selesai & Terkirim',
        ])->assertOk();
        $statsAfterDone = $this->getJson('/api/dashboard/stats')->assertOk()->json();
        $this->assertEquals(0, (int) ($statsAfterDone['production_summary']['in_production'] ?? -1));

        // Future booking explicitly moved to 'Proses Edit' DOES count as 1 In-Production, and returns to 0 when marked 'Selesai & Terkirim'
        $this->postJson('/api/bookings', [
            'id' => $futureId,
            'production_status' => 'Proses Edit',
        ])->assertOk();
        $statsFutureEditing = $this->getJson('/api/dashboard/stats')->assertOk()->json();
        $this->assertEquals(1, (int) ($statsFutureEditing['production_summary']['in_production'] ?? -1));

        $this->postJson('/api/bookings', [
            'id' => $futureId,
            'production_status' => 'Pre-Event',
        ])->assertOk();

        // BUG-16: Empty track or deadline before event_date is rejected (422); valid track persists & logs
        $this->postJson('/api/bookings', [
            'id' => $futureId,
            'production_tracks' => [['category' => '', 'pic' => '', 'deadline' => '']],
        ])->assertStatus(422);

        $this->postJson('/api/bookings', [
            'id' => $futureId,
            'production_tracks' => [[
                'category' => 'Foto Editing',
                'pic' => 'Bekti',
                'deadline' => now()->addDays(5)->format('Y-m-d'), // before futureId event_date (+30d)
            ]],
        ])->assertStatus(422);

        $this->postJson('/api/bookings', [
            'id' => $futureId,
            'production_tracks' => [[
                'category' => 'Foto Editing',
                'pic' => 'Bekti',
                'deadline' => now()->addDays(35)->format('Y-m-d'),
            ]],
        ])->assertOk()->assertJson(['success' => true]);

        // BUG-18: Actor uses authenticated user's name (not business_name) & logs lead/booking/invoice/quotation/settle
        $this->actingAs($staff);
        $this->postJson('/api/invoices', [
            'client_name' => 'Klien Invoice Sari',
            'client_wa_number' => '081234560003',
            'items' => [['name' => 'Paket Gold', 'qty' => 1, 'price' => 5000000]],
        ])->assertOk();

        $this->assertDatabaseHas('system_activities', [
            'user_id' => $owner->id,
            'type' => 'invoice_created',
            'actor' => 'Sari Admin CS',
            'actor_role' => 'Admin CS',
        ]);
        $this->assertDatabaseHas('system_activities', [
            'user_id' => $owner->id,
            'type' => 'production_updated',
            'actor' => 'Owner Studio',
            'actor_role' => 'Owner',
        ]);

        $acts = $this->actingAs($owner)->getJson('/api/activities')->assertOk()->json();
        $invAct = collect($acts)->firstWhere('type', 'invoice_created');
        $this->assertEquals('Sari Admin CS', $invAct['actor'] ?? null);
        $this->assertEquals('Admin CS', $invAct['actor_role'] ?? null);
    }

    public function test_bug19_to_bug24_closing_pct_loading_modals_plan_hris_and_validation(): void
    {
        $owner = User::create([
            'name' => 'Dian Pemilik',
            'email' => 'dian.b19@penapict.my.id',
            'password' => Hash::make('Secret123!'),
            'role' => 'owner',
            'business_name' => 'PENAPICT',
        ]);

        // BUG-19, 20, 21: Finance view displays closing_rate %, initial Memuat..., and zero native alert/confirm/prompt
        $this->actingAs($owner);
        $financeHtml = $this->get('/finance')->assertOk()->getContent();
        $this->assertStringContainsString('ls.closing_rate', $financeHtml);
        $this->assertStringContainsString('Memuat...', $financeHtml);
        $this->assertStringNotContainsString('alert(', $financeHtml);
        $this->assertStringNotContainsString('confirm(', $financeHtml);
        $this->assertStringNotContainsString('prompt(', $financeHtml);

        // BUG-22: Shared plan name ('Pro Studio') consistent across chat, team, settings; Team shows owner name
        $chatHtml = $this->get('/chat')->assertOk()->getContent();
        $teamHtml = $this->get('/team')->assertOk()->getContent();
        $settingsHtml = $this->get('/settings')->assertOk()->getContent();
        $this->assertStringContainsString('Pro Studio', $chatHtml);
        $this->assertStringContainsString('Pro Studio', $teamHtml);
        $this->assertStringContainsString('Pro Studio', $settingsHtml);
        $this->assertStringContainsString('Dian Pemilik', $teamHtml);

        // BUG-23: HRIS page has back-to-dashboard button, disabled Clock Out initially, and confirm-modal
        $hrisHtml = $this->get('/hris')->assertOk()->getContent();
        $this->assertStringContainsString('btnBackToDashboard', $hrisHtml);
        $this->assertStringContainsString('btnClockOutAction', $hrisHtml);
        $this->assertStringContainsString('confirmModal', $hrisHtml);

        $hrisLogin = $this->postJson('/api/hris/auth/login', [
            'email' => 'dian.b19@penapict.my.id',
            'password' => 'Secret123!',
        ])->assertOk()->assertJson([
            'success' => true,
            'user_role' => 'owner',
        ]);
        $this->assertNotEmpty($hrisLogin->json('employee.id'));
    }
}
