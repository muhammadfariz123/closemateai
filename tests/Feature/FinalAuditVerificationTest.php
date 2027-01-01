<?php

namespace Tests\Feature;

use App\Console\Commands\RestoreDatabaseCommand;
use App\Models\Booking;
use App\Models\DatabaseBackup;
use App\Models\Quotation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class FinalAuditVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_rt05_studio_reset_is_blocked_without_force_and_backup_restore_roundtrip_works(): void
    {
        // 1. studio:reset must fail without --force
        $this->artisan('studio:reset')->assertExitCode(1);

        // 2. Seed Owner + operational records (Booking & Quotation)
        $owner = User::ensurePenapictOwner();
        $originalOwnerId = $owner->id;

        $booking = Booking::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $owner->id,
            'client_name' => 'Mempelai Backup Test',
            'client_wa_number' => '6281234567890',
            'event_date' => '2026-12-28',
            'package_name' => 'Paket Gold',
            'package_price' => 10000000,
            'dp_required' => 3000000,
            'paid_amount' => 3000000,
            'payment_status' => 'DP 1',
            'lead_source' => 'Instagram',
        ]);

        $quotation = Quotation::create([
            'id' => (string) Str::uuid(),
            'user_id' => $owner->id,
            'q_no' => 'QT-20261216-001',
            'client' => 'Calon Klien Backup',
            'phone' => '6281299988877',
            'event_date' => '2026-12-29',
            'status' => 'Draft',
            'items' => [['name' => 'Dokumentasi Akad', 'qty' => 1, 'satuan' => 'Paket', 'harga' => 5000000]],
            'termins' => [['name' => 'DP 1', 'type' => 'Persentase (%)', 'value' => 30]],
            'grandTotal' => 5000000,
            'discount' => 0,
        ]);

        // 3. Create daily backup and assert --if-missing-today avoids duplicates
        $this->artisan('db:backup-daily')->assertExitCode(0);
        $this->assertEquals(1, DatabaseBackup::count());
        $this->artisan('db:backup-daily', ['--if-missing-today' => true])->assertExitCode(0);
        $this->assertEquals(1, DatabaseBackup::count());

        $backup = DatabaseBackup::firstOrFail();
        $this->assertEquals(1, $backup->summary['bookings'] ?? 0);
        $this->assertEquals(1, $backup->summary['quotations'] ?? 0);

        // Clean up disk file created in test run
        $diskPath = storage_path('app/backups/daily/' . $backup->filename);
        $this->assertTrue(File::exists($diskPath));

        // 4. Simulate accidental data deletion and restore via db:restore
        Booking::where('id', $booking->id)->delete();
        Quotation::where('id', $quotation->id)->delete();
        $this->assertDatabaseMissing('bookings', ['id' => $booking->id]);
        $this->assertDatabaseMissing('quotations', ['id' => $quotation->id]);

        $this->artisan('db:restore', ['backup_id' => $backup->id, '--force' => true])->assertExitCode(0);

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'user_id' => $originalOwnerId,
            'client_name' => 'Mempelai Backup Test',
        ]);
        $this->assertDatabaseHas('quotations', [
            'id' => $quotation->id,
            'user_id' => $originalOwnerId,
            'q_no' => 'QT-20261216-001',
        ]);

        if (File::exists($diskPath)) {
            File::delete($diskPath);
        }
    }

    public function test_rt05_backup_endpoints_require_owner_and_allow_download(): void
    {
        $owner = User::ensurePenapictOwner();
        $cs = User::create([
            'name' => 'CS Admin',
            'email' => 'cs@penapict.com',
            'password' => bcrypt('Secret123!'),
            'role' => 'admin_cs',
            'owner_id' => $owner->id,
        ]);

        // Admin CS must be denied
        $this->actingAs($cs)->getJson('/settings/backups')->assertStatus(403);
        $this->actingAs($cs)->postJson('/settings/backups')->assertStatus(403);
        $this->actingAs($cs)->postJson('/settings/backups/1/restore', ['confirm_phrase' => 'PULIHKAN BACKUP'])->assertStatus(403);

        // Owner seeds booking, triggers backup, deletes booking, then tests restore endpoint
        $this->actingAs($owner);
        $bk = Booking::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $owner->id,
            'client_name' => 'Restore Endpoint Test',
            'event_date' => '2026-12-30',
            'package_name' => 'Paket Gold',
            'package_price' => 5000000,
        ]);

        $res = $this->postJson('/settings/backups');
        $res->assertOk()->assertJson(['success' => true]);
        $backupId = $res->json('backups.0.id');
        $filename = $res->json('backups.0.filename');
        $this->assertNotNull($backupId);

        $download = $this->get("/settings/backups/{$backupId}/download");
        $download->assertOk();
        $download->assertHeader('Content-Type', 'application/gzip');

        // Missing/wrong confirmation phrase must fail 422
        $this->postJson("/settings/backups/{$backupId}/restore", ['confirm_phrase' => 'SALAH'])->assertStatus(422);

        // Delete booking & restore cleanly via Settings endpoint
        $bkId = $bk->id;
        $bk->delete();
        $this->assertDatabaseMissing('bookings', ['id' => $bkId]);

        $restoreRes = $this->postJson("/settings/backups/{$backupId}/restore", [
            'confirm_phrase' => 'PULIHKAN BACKUP',
        ])->assertOk()->assertJson(['success' => true]);
        $this->assertGreaterThan(0, (int) $restoreRes->json('restored_rows'));
        $this->assertDatabaseHas('bookings', ['id' => $bkId, 'client_name' => 'Restore Endpoint Test']);

        foreach (DatabaseBackup::pluck('filename') as $fn) {
            $diskPath = storage_path('app/backups/daily/' . $fn);
            if (File::exists($diskPath)) {
                File::delete($diskPath);
            }
        }
    }

    public function test_rt18_quotation_page_and_api_create_and_edit_flow(): void
    {
        $owner = User::ensurePenapictOwner();
        $this->actingAs($owner);

        $page = $this->get('/quotations');
        $page->assertOk();
        $page->assertSee('openQuotationModal()');
        $page->assertSee('btn-create-quotation');
        $page->assertSee('btn-save-quotation');

        // Create quotation with 1 item
        $create = $this->postJson('/api/quotations', [
            'status' => 'Draft',
            'client' => 'Raka & Dinda',
            'phone' => '081234567890',
            'event_date' => '2026-12-30',
            'venue' => 'Pendopo Purwokerto',
            'valid_until' => '2026-12-25',
            'discount' => 0,
            'grandTotal' => 7500000,
            'items' => [[
                'id' => 1,
                'section' => 'Paket Utama',
                'name' => 'Wedding Full Day',
                'desc' => 'Foto & Video',
                'qty' => 1,
                'satuan' => 'Paket',
                'harga' => 7500000,
            ]],
            'termins' => [
                ['id' => 1, 'name' => 'DP 1', 'type' => 'Persentase (%)', 'value' => 30],
            ],
        ]);
        $create->assertOk();
        $qId = $create->json('id');
        $this->assertNotEmpty($qId);

        // Edit the saved quotation
        $edit = $this->postJson('/api/quotations', [
            'id' => $qId,
            'q_no' => $create->json('q_no'),
            'status' => 'Terkirim',
            'client' => 'Raka & Dinda (Edited)',
            'phone' => '081234567890',
            'event_date' => '2026-12-30',
            'venue' => 'Grand Ballroom Purwokerto',
            'valid_until' => '2026-12-25',
            'discount' => 500000,
            'grandTotal' => 8000000,
            'items' => [[
                'id' => 1,
                'section' => 'Paket Utama',
                'name' => 'Wedding Full Day + Drone',
                'desc' => 'Foto, Video & Drone',
                'qty' => 1,
                'satuan' => 'Paket',
                'harga' => 8500000,
            ]],
            'termins' => [
                ['id' => 1, 'name' => 'DP 1', 'type' => 'Persentase (%)', 'value' => 30],
            ],
        ]);
        $edit->assertOk();

        $this->assertDatabaseHas('quotations', [
            'id' => $qId,
            'user_id' => $owner->id,
            'client' => 'Raka & Dinda (Edited)',
            'status' => 'Terkirim',
        ]);
    }

    public function test_rt20_empty_quotation_payload_returns_422_and_status_defaults_to_draft(): void
    {
        $owner = User::ensurePenapictOwner();
        $this->actingAs($owner);

        // Empty payload returns 422 validation error (never 500 Undefined array key "status")
        $emptyRes = $this->postJson('/api/quotations', []);
        $emptyRes->assertStatus(422)
            ->assertJsonValidationErrors(['client', 'items']);

        // Missing status defaults cleanly to Draft when client & items are supplied
        $defaultStatusRes = $this->postJson('/api/quotations', [
            'client' => 'Klien Default Status',
            'items' => [['name' => 'Paket Prewed', 'qty' => 1, 'harga' => 3500000]],
            'grandTotal' => 3500000,
        ]);
        $defaultStatusRes->assertOk()
            ->assertJson(['client' => 'Klien Default Status', 'status' => 'Draft']);
    }

    public function test_rt21_booking_custom_package_does_not_create_official_package_or_leak_to_ai(): void
    {
        $owner = User::ensurePenapictOwner();
        $this->actingAs($owner);

        \App\Models\StudioPackage::create([
            'user_id' => $owner->id,
            'name' => 'Paket Resmi Diamond',
            'category' => 'Wedding',
            'price' => 12000000,
            'status' => 'aktif',
        ]);
        \App\Models\StudioPackage::create([
            'user_id' => $owner->id,
            'name' => 'Paket Draft Internal',
            'category' => 'Studio',
            'price' => 4000000,
            'status' => 'draft',
        ]);

        // Create booking with custom price/package name
        $this->postJson('/api/bookings', [
            'client_name' => 'Saudara Owner',
            'event_date' => '2026-12-30',
            'package_name' => 'Paket Keluarga',
            'package_price' => 3000000,
            'lead_source' => 'Referensi',
        ])->assertOk();

        // Trigger Finance analytics & package endpoints
        $analytics = $this->getJson('/api/finance/analytics');
        $analytics->assertOk()->assertJson(['success' => true]);

        // Custom booking package must NOT be inserted into studio_packages table
        $this->assertDatabaseMissing('studio_packages', ['name' => 'Paket Keluarga']);
        $this->assertEquals(2, \App\Models\StudioPackage::where('user_id', $owner->id)->count());

        // Booking package selector & Public booking form & AI prompt must ONLY see active official packages
        $bookingPkgs = $this->getJson('/api/bookings/packages')->assertOk()->json('data');
        $names = array_column($bookingPkgs, 'name');
        $this->assertContains('Paket Resmi Diamond', $names);
        $this->assertNotContains('Paket Draft Internal', $names);
        $this->assertNotContains('Paket Keluarga', $names);

        $publicHtml = $this->get('/book/' . $owner->public_booking_token)->assertOk()->getContent();
        $this->assertStringContainsString('Paket Resmi Diamond', $publicHtml);
        $this->assertStringNotContainsString('Paket Draft Internal', $publicHtml);
        $this->assertStringNotContainsString('Paket Keluarga', $publicHtml);

        $aiPrompt = app(\App\Services\AiBrainService::class)->buildSystemPrompt($owner);
        $this->assertStringContainsString('Paket Resmi Diamond', $aiPrompt);
        $this->assertStringNotContainsString('Paket Draft Internal', $aiPrompt);
        $this->assertStringNotContainsString('Paket Keluarga', $aiPrompt);
    }

    public function test_rt22_real_client_ip_from_cloudflare_trusted_proxy_and_combined_email_ip_lockout(): void
    {
        $owner = User::ensurePenapictOwner();

        // Simulate attacker at 203.0.113.55 behind Render internal IP 10.10.2.8 + Cloudflare CF-Connecting-IP
        for ($i = 0; $i < 5; $i++) {
            $fail = $this->withServerVariables(['REMOTE_ADDR' => '10.10.2.8'])
                ->withHeaders([
                    'CF-Connecting-IP' => '203.0.113.55',
                    'X-Forwarded-For' => '203.0.113.55, 172.68.10.2',
                ])
                ->postJson('/login', [
                    'email' => User::OWNER_EMAIL,
                    'password' => 'WrongPassword' . $i,
                ]);
            $fail->assertStatus(401);
        }

        // Logged IP must be real client IP 203.0.113.55, never internal 10.10.2.8
        $this->assertDatabaseHas('system_activities', [
            'user_id' => $owner->id,
            'type' => 'login_failed',
        ]);
        $latestFailLog = \App\Models\SystemActivity::where('user_id', $owner->id)
            ->where('type', 'login_failed')
            ->latest('id')
            ->firstOrFail();
        $this->assertStringContainsString('203.0.113.55', (string) $latestFailLog->desc);
        $this->assertStringNotContainsString('10.10.2.8', (string) $latestFailLog->desc);

        // Attacker IP + email is locked on 6th attempt (429)
        $this->withServerVariables(['REMOTE_ADDR' => '10.10.2.8'])
            ->withHeaders(['CF-Connecting-IP' => '203.0.113.55'])
            ->postJson('/login', [
                'email' => User::OWNER_EMAIL,
                'password' => 'WrongPasswordFinal',
            ])
            ->assertStatus(429);

        // Real Owner logging in from a different IP (198.51.100.20) is NOT locked out (redirects to mandatory 2FA step)
        $ownerLogin = $this->withServerVariables(['REMOTE_ADDR' => '10.10.2.8'])
            ->withHeaders(['CF-Connecting-IP' => '198.51.100.20'])
            ->post('/login', [
                'email' => User::OWNER_EMAIL,
                'password' => User::DEFAULT_OWNER_PASSWORD,
            ]);
        $ownerLogin->assertRedirect('/2fa/verify');
        $this->assertAuthenticated();
        $owner->refresh();
        $this->assertNotNull($owner->two_factor_code);
        $this->assertDatabaseHas('system_activities', [
            'user_id' => $owner->id,
            'type' => 'login_success',
        ]);
        $latestSuccessLog = \App\Models\SystemActivity::where('user_id', $owner->id)
            ->where('type', 'login_success')
            ->latest('id')
            ->firstOrFail();
        $this->assertStringContainsString('198.51.100.20', (string) $latestSuccessLog->desc);
    }

    public function test_rt23_service_worker_restricted_to_hris_scope_with_offline_reload_page(): void
    {
        $owner = User::ensurePenapictOwner();
        $this->actingAs($owner);

        // HRIS registers sw.js strictly with scope /hris and cleans up root registrations
        $hrisHtml = $this->get('/hris')->assertOk()->getContent();
        $this->assertStringContainsString("navigator.serviceWorker.register('/sw.js', { scope: '/hris' })", $hrisHtml);

        // Non-HRIS dashboard unregisters stale root / registrations
        $dashHtml = $this->get('/dashboard')->assertOk()->getContent();
        $this->assertStringContainsString("reg.unregister()", $dashHtml);

        // sw.js itself restricts intercepting to /hris and renders HTML Koneksi terputus + Muat Ulang
        $swContent = File::get(public_path('sw.js'));
        $this->assertStringContainsString("url.pathname.startsWith('/hris')", $swContent);
        $this->assertStringNotContainsString("new Response('Network offline'", $swContent);
        $this->assertStringContainsString('Koneksi terputus', $swContent);
        $this->assertStringContainsString('Muat Ulang', $swContent);
    }

    public function test_bug04_public_booking_with_proof_keeps_paid_amount_zero_until_verified(): void
    {
        $owner = User::ensurePenapictOwner();
        $owner->dp_percentage = 30;
        $owner->save();

        \App\Models\StudioPackage::create([
            'user_id' => $owner->id,
            'name' => 'Paket Platinum',
            'category' => 'Wedding',
            'price' => 8000000,
            'status' => 'aktif',
        ]);

        // 1. Public user submits booking form with uploaded transfer proof & tampered browser price
        $this->get('/book/' . $owner->public_booking_token)->assertOk();
        $captchaAns = session('public_booking_captcha');

        $fakeImg = \Illuminate\Http\UploadedFile::fake()->create('bukti_transfer.jpg', 50, 'image/jpeg');
        $pubRes = $this->post('/book/' . $owner->public_booking_token, [
            'groom_name' => 'Rizky',
            'bride_name' => 'Putri',
            'parents_name' => 'Bpk Hendra',
            'whatsapp' => '081234561234',
            'email' => 'putri@example.com',
            'event_date' => '2026-12-28',
            'paket' => 'Paket Platinum',
            'package_price' => 80000, // tampered by DevTools
            'lead_source' => 'Instagram',
            'captcha_answer' => $captchaAns,
            'transfer_proof' => $fakeImg,
        ]);
        $pubRes->assertOk();

        // DB booking must use server price (8jt), paid_amount = 0, payment_status = Menunggu DP, and NO Payment row
        $booking = Booking::where('user_id', $owner->id)->latest('id')->firstOrFail();
        $this->assertEquals(8000000.0, (float) $booking->package_price);
        $this->assertEquals(2400000.0, (float) $booking->dp_required);
        $this->assertEquals(0.0, (float) $booking->paid_amount);
        $this->assertEquals('Menunggu DP', $booking->payment_status);
        $this->assertEquals(0, \App\Models\Payment::where('booking_id', $booking->id)->count());

        // Finance Uang Masuk must remain 0 & calendar feed must NOT lock date before DP verification
        $calToken = $owner->public_calendar_token ?: $owner->getPublicBookingToken();
        $calBefore = $this->get('/api/public/calendar/' . $calToken . '.ics')->assertOk()->getContent();
        $this->assertStringNotContainsString('Rizky & Putri', $calBefore);

        $this->actingAs($owner);
        $financeBefore = $this->getJson('/api/finance/analytics?start=2026-12-01&end=2026-12-31')->assertOk();
        $this->assertEquals(0.0, (float) $financeBefore->json('data.operations.cash_inflow'));
        $unpaidBefore = collect($financeBefore->json('data.operations.unpaid_clients'))->firstWhere('id', $booking->id);
        $this->assertEquals('Menunggu DP', $unpaidBefore['payment_status'] ?? null);
        $this->assertNull($unpaidBefore['verified_by'] ?? null);

        // 2. Owner verifies DP transfer -> records paid_amount, verified_by, verified_at, unlocks calendar event, and increases Uang Masuk
        $verifyRes = $this->postJson("/api/bookings/{$booking->uuid}/verify-dp");
        $verifyRes->assertOk()->assertJson(['success' => true]);

        $booking->refresh();
        $this->assertEquals(2400000.0, (float) $booking->paid_amount);
        $this->assertEquals('DP 1', $booking->payment_status);
        $this->assertEquals($owner->name, $booking->verified_by);
        $this->assertNotNull($booking->verified_at);

        $calAfter = $this->get('/api/public/calendar/' . $calToken . '.ics')->assertOk()->getContent();
        $this->assertStringContainsString('Rizky & Putri', $calAfter);

        $financeAfter = $this->getJson('/api/finance/analytics?start=2026-12-01&end=2026-12-31')->assertOk();
        $this->assertEquals(2400000.0, (float) $financeAfter->json('data.operations.cash_inflow'));
        $unpaidAfter = collect($financeAfter->json('data.operations.unpaid_clients'))->firstWhere('id', $booking->id);
        $this->assertEquals($owner->name, $unpaidAfter['verified_by'] ?? null);
        $this->assertNotEmpty($unpaidAfter['verified_at'] ?? null);

        if ($booking->dp_proof_url && File::exists(public_path(ltrim($booking->dp_proof_url, '/')))) {
            File::delete(public_path(ltrim($booking->dp_proof_url, '/')));
        }
    }

    public function test_sec07_finance_view_escapes_all_dynamic_render_expressions(): void
    {
        $owner = User::ensurePenapictOwner();
        $this->actingAs($owner);

        $financeView = File::get(resource_path('views/finance.blade.php'));
        $mustNotExistUnescaped = [
            '${b.client_name',
            '${b.package_name',
            '${p.name',
            '${m.name',
            '${m.full_name',
            '${item.name',
            '${item.position',
        ];
        foreach ($mustNotExistUnescaped as $needle) {
            $this->assertStringNotContainsString($needle, $financeView, "Found unescaped expression {$needle} in finance.blade.php");
        }
        $this->assertStringContainsString('${escapeHtml(b.client_name', $financeView);
        $this->assertStringContainsString('${escapeHtml(p.name', $financeView);
        $this->assertStringContainsString('${escapeHtml(item.name', $financeView);
        $this->assertStringContainsString('${escapeHtml(item.position', $financeView);
    }

    public function test_rt15_deleting_converted_quotation_is_rejected_422_and_booking_remains(): void
    {
        $owner = User::ensurePenapictOwner();
        $this->actingAs($owner);

        $qRes = $this->postJson('/api/quotations', [
            'client' => 'Client Konversi RT15',
            'phone' => '081234560015',
            'event_date' => '2026-12-28',
            'status' => 'Terkirim',
            'grandTotal' => 9000000,
            'items' => [['name' => 'Paket Gold', 'qty' => 1, 'harga' => 9000000]],
        ])->assertOk();
        $qId = $qRes->json('id');
        $q = Quotation::findOrFail($qId);

        $this->postJson('/q/' . $q->public_token . '/approve', [
            'approved_by_name' => 'Client Konversi RT15',
        ])->assertOk();

        $conv = $this->postJson("/api/quotations/{$qId}/convert")->assertOk();
        $bookingId = $conv->json('booking.id');
        $this->assertNotNull($bookingId);

        // API delete on converted quotation must return 422 and keep booking intact
        $this->deleteJson("/api/quotations/{$qId}")
            ->assertStatus(422)
            ->assertJson(['success' => false]);
        $this->assertDatabaseHas('quotations', ['id' => $qId]);
        $this->assertDatabaseHas('bookings', [
            'id' => $bookingId,
            'client_name' => 'Client Konversi RT15',
        ]);

        // Archiving converted quotation preserves booking & archived converted quotation still cannot be deleted (422)
        $this->postJson("/api/quotations/{$qId}/archive")->assertOk()->assertJson(['success' => true]);
        $this->deleteJson("/api/quotations/{$qId}")->assertStatus(422);
        $this->assertDatabaseHas('bookings', ['id' => $bookingId]);

        // Deleting an unconverted Draft quotation works cleanly and logs to activity history
        $draftRes = $this->postJson('/api/quotations', [
            'client' => 'Draft Hapus Aman',
            'phone' => '081234560099',
            'event_date' => '2026-12-29',
            'status' => 'Draft',
            'grandTotal' => 4000000,
            'items' => [['name' => 'Paket Silver', 'qty' => 1, 'harga' => 4000000]],
        ])->assertOk();
        $draftId = $draftRes->json('id');
        $this->deleteJson("/api/quotations/{$draftId}")->assertOk()->assertJson(['success' => true]);
        $this->assertDatabaseMissing('quotations', ['id' => $draftId]);
        $this->assertDatabaseHas('system_activities', [
            'user_id' => $owner->id,
            'type' => 'quotation_deleted',
        ]);
    }

    public function test_bug25_no_monas_fallback_and_server_enforces_studio_geofence_and_auth_employee(): void
    {
        $hrisBlade = File::get(resource_path('views/hris/index.blade.php'));
        $this->assertStringNotContainsString('-6.175392', $hrisBlade);
        $this->assertStringNotContainsString('106.827153', $hrisBlade);

        $owner = User::ensurePenapictOwner();
        $crewUser = User::create([
            'name' => 'Crew Kebumen',
            'email' => 'crew.kebumen@penapict.com',
            'password' => bcrypt('Secret123!'),
            'role' => 'karyawan',
            'owner_id' => $owner->id,
        ]);
        $crewEmp = \App\Models\HrisEmployee::create([
            'user_id' => $owner->id,
            'auth_user_id' => $crewUser->id,
            'employee_code' => 'CRW-01',
            'name' => 'Crew Kebumen',
            'email' => 'crew.kebumen@penapict.com',
            'division' => 'Produksi',
            'position' => 'Videographer',
            'role' => 'staff',
            'status' => 'active',
        ]);
        $otherEmp = \App\Models\HrisEmployee::create([
            'user_id' => $owner->id,
            'employee_code' => 'CRW-02',
            'name' => 'Karyawan Lain',
            'email' => 'other@penapict.com',
            'division' => 'Editing',
            'position' => 'Editor',
            'role' => 'staff',
            'status' => 'active',
        ]);

        // Unconfigured studio (0,0) rejects attendance
        \App\Models\HrisSetting::create([
            'user_id' => $owner->id,
            'studio_name' => 'PENAPICT Studio',
            'studio_lat' => 0,
            'studio_lng' => 0,
            'radius_meters' => 100,
        ]);

        $this->actingAs($crewUser);
        $this->postJson('/api/hris/attendance/clock-in', [
            'lat' => -7.672585,
            'lng' => 109.649065,
            'photo' => 'data:image/jpeg;base64,/9j/4AAQ',
        ])->assertStatus(422)->assertJson(['location_status' => 'studio_not_configured']);

        // Configure studio at Kebumen & test outside radius (~15km away) -> rejected 422
        \App\Models\HrisSetting::where('user_id', $owner->id)->update([
            'studio_lat' => -7.672585,
            'studio_lng' => 109.649065,
            'radius_meters' => 100,
        ]);
        $this->postJson('/api/hris/attendance/clock-in', [
            'lat' => -7.800000,
            'lng' => 109.700000,
            'photo' => 'data:image/jpeg;base64,/9j/4AAQ',
        ])->assertStatus(422)->assertJson(['location_status' => 'outside_radius']);

        // Clock in without coordinates or (0,0) -> rejected 422
        $this->postJson('/api/hris/attendance/clock-in', [
            'photo' => 'data:image/jpeg;base64,/9j/4AAQ',
        ])->assertStatus(422)->assertJson(['location_status' => 'unknown_location']);
        $this->postJson('/api/hris/attendance/clock-in', [
            'lat' => 0,
            'lng' => 0,
            'photo' => 'data:image/jpeg;base64,/9j/4AAQ',
        ])->assertStatus(422)->assertJson(['location_status' => 'unknown_location']);

        // Clock in at studio with tampered employee_id -> accepted & strictly records logged-in employee + GPS telemetry
        $ok = $this->postJson('/api/hris/attendance/clock-in', [
            'employee_id' => $otherEmp->id,
            'lat' => -7.672585,
            'lng' => 109.649065,
            'accuracy' => 12,
            'photo' => 'data:image/jpeg;base64,/9j/4AAQ',
        ])->assertOk()->assertJson(['success' => true, 'location_status' => 'inside_radius']);

        $this->assertEquals($crewEmp->id, $ok->json('attendance.employee_id'));
        $this->assertEquals(-7.672585, (float) $ok->json('attendance.clock_in_lat'));
        $this->assertEquals(109.649065, (float) $ok->json('attendance.clock_in_lng'));
        $this->assertEquals(12.0, (float) $ok->json('attendance.accuracy'));

        // Clock out outside radius -> rejected 422, inside radius -> accepted 200
        $this->postJson('/api/hris/attendance/clock-out', [
            'lat' => -7.800000,
            'lng' => 109.700000,
            'photo' => 'data:image/jpeg;base64,/9j/4AAQ',
        ])->assertStatus(422)->assertJson(['location_status' => 'outside_radius']);

        $this->postJson('/api/hris/attendance/clock-out', [
            'employee_id' => $otherEmp->id,
            'lat' => -7.672585,
            'lng' => 109.649065,
            'photo' => 'data:image/jpeg;base64,/9j/4AAQ',
        ])->assertOk()->assertJson(['success' => true, 'location_status' => 'inside_radius']);
    }

    public function test_sec09_owner_2fa_blocks_bypass_and_admin_cs_gets_403_on_finance_analytics(): void
    {
        $owner = User::ensurePenapictOwner();
        $cs = User::create([
            'name' => 'CS Admin Test',
            'email' => 'cs.sec09@penapict.com',
            'password' => bcrypt('Secret123!'),
            'role' => 'admin_cs',
            'owner_id' => $owner->id,
        ]);

        // 1. Admin CS gets 403 on /api/finance/analytics
        $this->actingAs($cs)->getJson('/api/finance/analytics')->assertStatus(403);

        // 2. Owner enables 2FA in DB via Settings (and invalid dp_percentage like 150 is still rejected 422)
        $this->actingAs($owner)->postJson('/settings/business-profile', [
            'dp_percentage' => 150,
        ])->assertStatus(422);

        $this->actingAs($owner)->postJson('/settings/business-profile', [
            'two_factor_enabled' => 1,
        ])->assertOk();
        $owner->refresh();
        $this->assertTrue((bool) $owner->two_factor_enabled);

        auth()->logout();
        \Illuminate\Support\Facades\Mail::fake();

        // Owner logs in -> redirected to /2fa/verify and OTP stored
        $login = $this->post('/login', [
            'email' => User::OWNER_EMAIL,
            'password' => User::DEFAULT_OWNER_PASSWORD,
        ]);
        $login->assertRedirect('/2fa/verify');

        // Unverified pending-2FA session cannot bypass to /dashboard or /api/finance/analytics
        $this->get('/dashboard')->assertRedirect('/2fa/verify');
        $this->getJson('/api/finance/analytics')->assertStatus(401);

        // Wrong 2FA code fails cleanly
        $this->from('/2fa/verify')->post('/2fa/verify', ['code' => '000000'])
            ->assertRedirect('/2fa/verify')
            ->assertSessionHasErrors('code');

        // Valid 2FA code unlocks dashboard & finance analytics
        $owner->refresh();
        $owner->two_factor_code = \Illuminate\Support\Facades\Hash::make('654321');
        $owner->two_factor_expires_at = now()->addMinutes(10);
        $owner->save();
        app('auth')->forgetGuards();

        $this->from('/2fa/verify')->post('/2fa/verify', ['code' => '654321'])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk();
        $this->getJson('/api/finance/analytics')->assertOk();
    }

    public function test_rt07_ai_ignores_booking_custom_packages_and_formats_whatsapp_bold(): void
    {
        $owner = User::ensurePenapictOwner();
        $this->actingAs($owner);

        \App\Models\StudioPackage::create([
            'user_id' => $owner->id,
            'name' => 'Wedding Official Gold',
            'category' => 'Wedding',
            'price' => 10000000,
            'status' => 'aktif',
        ]);

        // CS creates custom booking package "Paket Teman" Rp 2 juta
        $this->postJson('/api/bookings', [
            'client_name' => 'Teman CS',
            'event_date' => '2026-12-30',
            'package_name' => 'Paket Teman',
            'package_price' => 2000000,
            'lead_source' => 'Referensi',
        ])->assertOk();

        // Refresh finance analytics & verify DB + AI prompt strictly exclude "Paket Teman"
        $this->getJson('/api/finance/analytics')->assertOk();
        $this->assertDatabaseMissing('studio_packages', ['name' => 'Paket Teman']);

        $prompt = app(\App\Services\AiBrainService::class)->buildSystemPrompt($owner);
        $this->assertStringContainsString('Wedding Official Gold', $prompt);
        $this->assertStringNotContainsString('Paket Teman', $prompt);

        // AI final output formatter converts Markdown **bold** into WhatsApp single-star *bold*
        $ref = new \ReflectionMethod(\App\Services\AiBrainService::class, 'formatFinalAiOutput');
        $ref->setAccessible(true);
        $formatted = $ref->invoke(null, $owner, 'Untuk paket ini DP minimal adalah **20%** dari harga paket.');
        $this->assertStringContainsString('*20%*', $formatted['reply']);
        $this->assertStringNotContainsString('**20%**', $formatted['reply']);
    }

    public function test_bug31_dp_percentage_outside_1_to_100_rejected_by_server_preserving_db(): void
    {
        $owner = User::ensurePenapictOwner();
        $owner->dp_percentage = 25;
        $owner->save();

        $this->actingAs($owner);

        foreach ([0, -10, 101, 150, 200, '12.5', 'abc'] as $invalidDp) {
            $this->postJson('/settings/business-profile', [
                'dp_percentage' => $invalidDp,
            ])->assertStatus(422)->assertJsonValidationErrors('dp_percentage');
        }

        // Plain non-JSON POST (e.g. curl / form submission without Accept: application/json) MUST also return 422
        $this->post('/settings/business-profile', [
            'dp_percentage' => 150,
        ])->assertStatus(422)->assertJsonValidationErrors('dp_percentage');

        $owner->refresh();
        $this->assertEquals(25, (int) $owner->dp_percentage);

        // Valid boundaries (1 and 100) succeed and persist in DB, then restore 25
        $this->postJson('/settings/business-profile', ['dp_percentage' => 1])->assertOk();
        $this->assertEquals(1, (int) $owner->fresh()->dp_percentage);
        $this->postJson('/settings/business-profile', ['dp_percentage' => 100])->assertOk();
        $this->assertEquals(100, (int) $owner->fresh()->dp_percentage);
        $this->postJson('/settings/business-profile', ['dp_percentage' => 25])->assertOk();
        $this->assertEquals(25, (int) $owner->fresh()->dp_percentage);
    }

    public function test_bug33_stock_api_rejects_negative_stock_and_insufficient_balance_purchases(): void
    {
        $owner = User::ensurePenapictOwner();
        $this->actingAs($owner);

        // Negative stock_system, min_stock, price on saveItem rejected 422 (JSON & plain POST without Accept header)
        $this->postJson('/api/stock/items', [
            'name' => 'Kertas Foto',
            'stock_system' => -5,
            'min_stock' => 2,
            'price' => 50000,
        ])->assertStatus(422)->assertJsonValidationErrors('stock_system');

        $this->post('/api/stock/items', [
            'name' => 'Kertas Foto Plain',
            'stock_system' => 1,
            'min_stock' => -1,
            'price' => 50000,
        ])->assertStatus(422)->assertJsonValidationErrors('min_stock');

        $this->post('/api/stock/items', [
            'name' => 'Kertas Foto Price Neg',
            'stock_system' => 1,
            'min_stock' => 1,
            'price' => -1000,
        ])->assertStatus(422)->assertJsonValidationErrors('price');

        $itemRes = $this->postJson('/api/stock/items', [
            'name' => 'Roll Film',
            'stock_system' => 10,
            'min_stock' => 2,
            'price' => 1000,
        ])->assertOk();
        $itemId = $itemRes->json('data.id');
        $itemUuid = $itemRes->json('data.uuid');

        // Negative physical_stock on opname rejected 422 (JSON & plain POST)
        $this->postJson('/api/stock/opnames', [
            'stock_item_id' => $itemId,
            'physical_stock' => -5,
        ])->assertStatus(422)->assertJsonValidationErrors('physical_stock');

        $this->post('/api/stock/opnames', [
            'stock_item_id' => $itemUuid,
            'physical_stock' => -5,
        ])->assertStatus(422)->assertJsonValidationErrors('physical_stock');

        // Invalid qty / unit_price on purchase rejected 422 (plain POST)
        $this->post('/api/stock/purchases', [
            'stock_item_id' => $itemId,
            'qty' => 0,
            'unit_price' => 1000,
        ])->assertStatus(422)->assertJsonValidationErrors('qty');

        $this->post('/api/stock/purchases', [
            'stock_item_id' => $itemId,
            'qty' => 2,
            'unit_price' => -500,
        ])->assertStatus(422)->assertJsonValidationErrors('unit_price');

        // Production balance is Rp 0 -> purchase 5 x Rp 1.000 rejected 422 (JSON & plain POST) and DB balance/stock untouched
        \App\Models\ProductionBalance::updateOrCreate(
            ['user_id' => $owner->id],
            ['balance' => 0]
        );

        $this->postJson('/api/stock/purchases', [
            'stock_item_id' => $itemId,
            'item_name' => 'Roll Film',
            'qty' => 5,
            'unit_price' => 1000,
        ])->assertStatus(422);

        $this->post('/api/stock/purchases', [
            'stock_item_id' => $itemUuid,
            'item_name' => 'Roll Film',
            'qty' => 5,
            'unit_price' => 1000,
        ])->assertStatus(422);

        $this->assertEquals(0.0, (float) \App\Models\ProductionBalance::where('user_id', $owner->id)->value('balance'));
        $this->assertEquals(10, (int) \App\Models\StockItem::find($itemId)->stock_system);
        $this->assertDatabaseMissing('stock_transactions', [
            'user_id' => $owner->id,
            'type' => 'purchase',
            'total_price' => 5000,
        ]);

        // Production crew member also rejected 422 when balance is insufficient
        $crew = User::factory()->create([
            'role' => 'production',
            'owner_id' => $owner->id,
        ]);
        $this->actingAs($crew);

        $this->post('/api/stock/purchases', [
            'stock_item_id' => $itemId,
            'qty' => 5,
            'unit_price' => 1000,
        ])->assertStatus(422);

        $this->assertEquals(0.0, (float) \App\Models\ProductionBalance::where('user_id', $owner->id)->value('balance'));
        $this->assertEquals(10, (int) \App\Models\StockItem::find($itemId)->stock_system);

        // Invalid topup amount rejected 422
        $this->actingAs($owner);
        $this->post('/api/stock/balance/topup', [
            'amount' => -5000,
        ])->assertStatus(422)->assertJsonValidationErrors('amount');

        // Double verification of a crew purchase cannot double-deduct balance into negative
        $this->postJson('/api/stock/balance/topup', ['amount' => 5000])->assertOk();
        $this->actingAs($crew);
        $pendingTrx = $this->postJson('/api/stock/purchases', [
            'stock_item_id' => $itemId,
            'qty' => 5,
            'unit_price' => 1000,
        ])->assertOk()->json('data.id');

        $this->actingAs($owner);
        $this->postJson("/api/stock/purchases/{$pendingTrx}/verify", ['action' => 'approve'])->assertOk();
        $this->postJson("/api/stock/purchases/{$pendingTrx}/verify", ['action' => 'approve'])->assertStatus(422);
        $this->assertEquals(0.0, (float) \App\Models\ProductionBalance::where('user_id', $owner->id)->value('balance'));
    }

    public function test_bug37_public_booking_throttle_5_per_10_min_and_captcha_enforcement(): void
    {
        $owner = User::ensurePenapictOwner();

        \App\Models\StudioPackage::create([
            'user_id' => $owner->id,
            'name' => 'Paket Gold',
            'category' => 'Wedding',
            'price' => 9000000,
            'status' => 'aktif',
        ]);

        // 1. Missing/wrong captcha returns 422 JSON (even on plain POST without Accept: application/json) and rotates question
        $formRes = $this->get('/book/' . $owner->public_booking_token)->assertOk();
        $formRes->assertSee('<meta name="csrf-token"', false);
        $firstAnswer = session('public_booking_captcha');
        $this->assertNotNull($firstAnswer);

        $wrongRes = $this->post('/book/' . $owner->public_booking_token, [
            'groom_name' => 'Andi',
            'bride_name' => 'Maya',
            'parents_name' => 'Bpk Agus',
            'whatsapp' => '081234560099',
            'email' => 'maya@example.com',
            'event_date' => '2026-12-29',
            'paket' => 'Paket Gold',
            'lead_source' => 'Instagram',
            'captcha_answer' => 999999,
        ])->assertStatus(422);
        $this->assertNotEmpty($wrongRes->json('captcha_question'));

        // 2. Honeypot filled -> rejected 422 even with valid captcha
        $rotatedAnswer = session('public_booking_captcha');
        $this->post('/book/' . $owner->public_booking_token, [
            'groom_name' => 'Bot',
            'bride_name' => 'Spam',
            'parents_name' => 'Bpk Bot',
            'whatsapp' => '081234560098',
            'email' => 'bot@example.com',
            'event_date' => '2026-12-30',
            'paket' => 'Paket Gold',
            'lead_source' => 'Instagram',
            'captcha_answer' => $rotatedAnswer,
            'website_url' => 'https://spam.example.com',
        ])->assertStatus(422);

        // 3. Valid captcha works once, then replaying same captcha answer returns 422 (single-use)
        $validPayload = [
            'groom_name' => 'Rafi',
            'bride_name' => 'Nadia',
            'parents_name' => 'Bpk Hendra',
            'whatsapp' => '081234560077',
            'email' => 'nadia@example.com',
            'event_date' => '2026-12-31',
            'paket' => 'Paket Gold',
            'lead_source' => 'Instagram',
            'captcha_answer' => $rotatedAnswer,
        ];
        $this->withServerVariables(['REMOTE_ADDR' => '10.10.1.2'])
            ->withHeaders(['CF-Connecting-IP' => '203.0.113.77'])
            ->post('/book/' . $owner->public_booking_token, $validPayload)
            ->assertOk();
        $this->assertNull(session('public_booking_captcha'));

        // Replay with exact same captcha answer -> rejected 422
        $this->withServerVariables(['REMOTE_ADDR' => '10.10.1.2'])
            ->withHeaders(['CF-Connecting-IP' => '203.0.113.77'])
            ->post('/book/' . $owner->public_booking_token, $validPayload)
            ->assertStatus(422);

        // 4. 6 consecutive POST submissions from same real IP within 10 mins -> 6th returns 429
        $headers = ['CF-Connecting-IP' => '203.0.113.88'];
        $server = ['REMOTE_ADDR' => '10.10.1.2'];
        for ($i = 1; $i <= 5; $i++) {
            $this->withServerVariables($server)
                ->withHeaders($headers)
                ->postJson('/book/' . $owner->public_booking_token, [])
                ->assertStatus(422);
        }

        $res429 = $this->withServerVariables($server)
            ->withHeaders($headers)
            ->post('/book/' . $owner->public_booking_token, [])
            ->assertStatus(429);
        $this->assertFalse((bool) $res429->json('success'));
        $this->assertNotEmpty($res429->json('message'));

        // Different real IP is not locked out
        $this->withServerVariables($server)
            ->withHeaders(['CF-Connecting-IP' => '203.0.113.99'])
            ->postJson('/book/' . $owner->public_booking_token, [])
            ->assertStatus(422);
    }

    public function test_bug18_activity_logs_record_team_actor_single_booking_log_and_tracks_and_quotation_events(): void
    {
        $owner = User::ensurePenapictOwner();
        $cs = User::create([
            'name' => 'CS Rina Wijaya',
            'email' => 'rina.cs@penapict.com',
            'password' => bcrypt('Secret123!'),
            'role' => 'admin_cs',
            'owner_id' => $owner->id,
        ]);

        // 1. Admin CS creates a booking -> exactly ONE booking log with actor = CS Rina Wijaya
        $this->actingAs($cs);
        $beforeCount = \App\Models\SystemActivity::where('user_id', $owner->id)->count();
        $createRes = $this->postJson('/api/bookings', [
            'client_name' => 'Client Bug18',
            'event_date' => '2026-12-30',
            'package_name' => 'Paket Gold',
            'package_price' => 8000000,
            'lead_source' => 'WhatsApp',
        ])->assertOk();
        $bookingId = $createRes->json('booking.id');

        $afterCreateCount = \App\Models\SystemActivity::where('user_id', $owner->id)->count();
        $this->assertEquals($beforeCount + 1, $afterCreateCount);

        // 2. Admin CS edits that booking -> logs booking_updated with actor = CS Rina Wijaya (not PENAPICT)
        $this->postJson('/api/bookings', [
            'id' => $bookingId,
            'client_name' => 'Client Bug18 Updated',
            'event_date' => '2026-12-30',
            'package_name' => 'Paket Gold',
            'package_price' => 8500000,
        ])->assertOk();

        $this->assertDatabaseHas('system_activities', [
            'user_id' => $owner->id,
            'type' => 'booking_updated',
            'actor' => 'CS Rina Wijaya',
            'actor_role' => 'Admin CS',
        ]);

        // 3. Updating production track logs production_updated
        $this->postJson('/api/bookings', [
            'id' => $bookingId,
            'production_tracks' => [[
                'category' => 'Color Grading',
                'pic' => 'Editor Budi',
                'deadline' => '2026-12-31',
                'status' => 'In Progress',
            ]],
        ])->assertOk();

        $this->assertDatabaseHas('system_activities', [
            'user_id' => $owner->id,
            'type' => 'production_updated',
            'actor' => 'CS Rina Wijaya',
        ]);

        // 4. Client quotation approval & CS conversion both log activity
        $qRes = $this->postJson('/api/quotations', [
            'client' => 'Client Bug18 Quote',
            'status' => 'Terkirim',
            'grandTotal' => 7000000,
            'items' => [['name' => 'Prewedding', 'qty' => 1, 'harga' => 7000000]],
        ])->assertOk();
        $q = Quotation::findOrFail($qRes->json('id'));

        $this->postJson('/q/' . $q->public_token . '/approve', [
            'approved_by_name' => 'Budi Santoso',
        ])->assertOk();
        $this->assertDatabaseHas('system_activities', [
            'user_id' => $owner->id,
            'type' => 'quotation_approved',
            'actor' => 'Budi Santoso',
        ]);

        $this->actingAs($cs)->postJson('/api/quotations/' . $q->id . '/convert')->assertOk();
        $this->assertDatabaseHas('system_activities', [
            'user_id' => $owner->id,
            'type' => 'quotation_converted',
            'actor' => 'CS Rina Wijaya',
            'actor_role' => 'Admin CS',
        ]);

        // 5. Divisi Produksi crew updates deadline & submits stock opname -> logs exact actor name & role (not PENAPICT)
        $prod = User::create([
            'name' => 'Kru Dito Produksi',
            'email' => 'dito.prod@penapict.com',
            'password' => bcrypt('Secret123!'),
            'role' => 'production',
            'owner_id' => $owner->id,
        ]);
        $this->actingAs($prod);

        $beforeProdCount = \App\Models\SystemActivity::where('user_id', $owner->id)->count();
        $this->postJson('/api/bookings', [
            'id' => $bookingId,
            'production_deadline' => '2027-01-05',
            'production_status' => 'Editing',
        ])->assertOk();
        $this->assertEquals($beforeProdCount + 1, \App\Models\SystemActivity::where('user_id', $owner->id)->count());
        $this->assertDatabaseHas('system_activities', [
            'user_id' => $owner->id,
            'type' => 'production_updated',
            'actor' => 'Kru Dito Produksi',
            'actor_role' => 'Divisi Produksi',
        ]);

        $stockItem = \App\Models\StockItem::create([
            'user_id' => $owner->id,
            'name' => 'SD Card 128GB',
            'category' => 'Perlengkapan',
            'stock_system' => 5,
            'min_stock' => 2,
            'price' => 250000,
            'unit' => 'pcs',
        ]);
        $this->postJson('/api/stock/opnames', [
            'stock_item_id' => $stockItem->id,
            'physical_stock' => 4,
            'notes' => 'Cek fisik rutin',
        ])->assertOk();
        $this->assertDatabaseHas('system_activities', [
            'user_id' => $owner->id,
            'type' => 'stock_opname_submitted',
            'actor' => 'Kru Dito Produksi',
            'actor_role' => 'Divisi Produksi',
        ]);

        // 6. Finance settles payment -> records Finance actor & role, and /api/activities returns team actor names
        $finance = User::create([
            'name' => 'Finance Dewi',
            'email' => 'dewi.fin@penapict.com',
            'password' => bcrypt('Secret123!'),
            'role' => 'finance',
            'owner_id' => $owner->id,
        ]);
        $this->actingAs($finance);
        $this->postJson("/api/finance/operations/settle-payment/{$bookingId}")->assertOk();
        $this->assertDatabaseHas('system_activities', [
            'user_id' => $owner->id,
            'type' => 'payment_verified',
            'actor' => 'Finance Dewi',
            'actor_role' => 'Finance & Accounting',
        ]);

        // Verify /api/activities returns CS Rina Wijaya (not PENAPICT) and no duplicate browser logSysActivity in chat/production
        $actList = $this->actingAs($cs)->getJson('/api/activities')->assertOk()->json();
        $bookingUpdatedActors = collect($actList)->where('type', 'booking_updated')->pluck('actor')->all();
        $this->assertContains('CS Rina Wijaya', $bookingUpdatedActors);

        $this->assertStringNotContainsString('window.logSysActivity', file_get_contents(resource_path('views/production.blade.php')));
        $this->assertStringNotContainsString('window.logSysActivity', file_get_contents(resource_path('views/chat.blade.php')));
    }

    public function test_bug24_all_save_endpoints_return_422_on_empty_payloads(): void
    {
        $owner = User::ensurePenapictOwner();
        $this->actingAs($owner);

        $endpoints = [
            '/api/bookings',
            '/api/invoices',
            '/api/chats',
            '/api/finance/expenses',
            '/api/quotations',
        ];

        foreach ($endpoints as $endpoint) {
            $this->postJson($endpoint, [])->assertStatus(422);
        }
    }

    public function test_sec03_csp_script_src_has_no_unsafe_inline_and_uses_nonce_and_apache_hardening(): void
    {
        $res = $this->get('/login')->assertOk();

        $csp = (string) $res->headers->get('Content-Security-Policy');
        $this->assertNotEmpty($csp);
        $this->assertStringContainsString('script-src ', $csp);
        if (preg_match('/script-src\s+([^;]+)/i', $csp, $m)) {
            $scriptSrc = $m[1];
            $this->assertStringNotContainsString("'unsafe-inline'", $scriptSrc);
            $this->assertMatchesRegularExpression("/'nonce-[A-Za-z0-9+\/=]+'/", $scriptSrc, 'CSP script-src must contain cryptographic nonce');
            preg_match("/'nonce-([A-Za-z0-9+\/=]+)'/", $scriptSrc, $nm);
            $nonce = $nm[1];
            $this->assertStringContainsString('nonce="' . $nonce . '"', $res->getContent());
        } else {
            $this->fail('Missing script-src directive in CSP');
        }

        $this->assertFalse($res->headers->has('X-Powered-By'));
        $this->assertEquals('DENY', $res->headers->get('X-Frame-Options'));
        $this->assertEquals('nosniff', $res->headers->get('X-Content-Type-Options'));

        $dockerfile = File::get(base_path('Dockerfile'));
        $this->assertStringContainsString('ServerTokens Prod', $dockerfile);
        $this->assertStringContainsString('z-security-hardening.conf', $dockerfile);
    }

    public function test_rt10_draft_cannot_convert_and_approved_or_archived_approved_cannot_delete(): void
    {
        $owner = User::ensurePenapictOwner();
        $this->actingAs($owner);

        // Draft quotation cannot convert to booking (422)
        $draftRes = $this->postJson('/api/quotations', [
            'client' => 'Client Draft RT10',
            'status' => 'Draft',
            'grandTotal' => 5000000,
            'items' => [['name' => 'Paket Prewed', 'qty' => 1, 'harga' => 5000000]],
        ])->assertOk();
        $qId = $draftRes->json('id');
        $this->postJson("/api/quotations/{$qId}/convert")->assertStatus(422);

        // Publish -> Client Approve
        $this->postJson('/api/quotations', [
            'id' => $qId,
            'client' => 'Client Draft RT10',
            'status' => 'Terkirim',
            'grandTotal' => 5000000,
            'items' => [['name' => 'Paket Prewed', 'qty' => 1, 'harga' => 5000000]],
        ])->assertOk();
        $q = Quotation::findOrFail($qId);
        $this->postJson('/q/' . $q->public_token . '/approve', [
            'approved_by_name' => 'Budi Penyetuju',
        ])->assertOk();

        // Approved quotation cannot be deleted (422 on both JSON and plain DELETE) or edited back to Draft
        $this->deleteJson("/api/quotations/{$qId}")->assertStatus(422);
        $this->delete("/api/quotations/{$qId}")->assertStatus(422);
        $this->postJson('/api/quotations', [
            'id' => $qId,
            'client' => 'Client Draft RT10',
            'status' => 'Draft',
            'grandTotal' => 5000000,
            'items' => [['name' => 'Paket Prewed', 'qty' => 1, 'harga' => 5000000]],
        ])->assertStatus(422);

        // Even after archiving, approved quotation preserves approval proof and still cannot be edited or deleted (422)
        $this->postJson("/api/quotations/{$qId}/archive")->assertOk();
        $this->deleteJson("/api/quotations/{$qId}")->assertStatus(422);
        $this->delete("/api/quotations/{$qId}")->assertStatus(422);
        $this->postJson('/api/quotations', [
            'id' => $qId,
            'client' => 'Client Draft RT10',
            'status' => 'Draft',
            'grandTotal' => 5000000,
            'items' => [['name' => 'Paket Prewed', 'qty' => 1, 'harga' => 5000000]],
        ])->assertStatus(422);
        $this->assertDatabaseHas('quotations', [
            'id' => $qId,
            'approved_by_name' => 'Budi Penyetuju',
            'status' => 'Arsip',
        ]);
    }

    public function test_rt14_indonesian_validation_attributes_for_expenses_nominal_and_kategori(): void
    {
        $owner = User::ensurePenapictOwner();
        $this->actingAs($owner);

        $res = $this->postJson('/api/finance/expenses', []);
        $res->assertStatus(422);

        $body = $res->getContent();
        $this->assertStringContainsString('Nominal wajib diisi', $body);
        $this->assertStringContainsString('Kategori wajib diisi', $body);
        $this->assertStringNotContainsString('amount wajib diisi', $body);
        $this->assertStringNotContainsString('category wajib diisi', $body);
    }

    public function test_ui11_calendar_ics_and_google_calendar_emit_timed_events_for_08_to_10(): void
    {
        $owner = User::ensurePenapictOwner();
        $owner->public_calendar_token = 'caltok_' . Str::random(24);
        $owner->save();

        // Range "08.00–10.00" inside akad_time
        Booking::create([
            'user_id' => $owner->id,
            'client_name' => 'Rafi & Nisa',
            'event_date' => '2026-12-28',
            'akad_time' => '08.00–10.00',
            'package_name' => 'Paket Akad',
            'package_price' => 5000000,
            'paid_amount' => 1500000,
            'payment_status' => 'DP 1',
            'lead_source' => 'Instagram',
        ]);

        // Separate start_time + end_time
        Booking::create([
            'user_id' => $owner->id,
            'client_name' => 'Doni & Tia',
            'event_date' => '2026-12-29',
            'start_time' => '08:00',
            'end_time' => '10:00',
            'package_name' => 'Paket Resepsi',
            'package_price' => 8000000,
            'paid_amount' => 2000000,
            'payment_status' => 'DP 1',
            'lead_source' => 'WhatsApp',
        ]);

        $icsRes = $this->get('/api/public/calendar/' . $owner->public_calendar_token . '.ics')->assertOk();
        $ics = $icsRes->getContent();

        $this->assertStringContainsString('X-WR-CALNAME:PENAPICT', $ics);
        $this->assertStringContainsString('X-WR-TIMEZONE:Asia/Jakarta', $ics);
        $this->assertStringContainsString("BEGIN:VTIMEZONE\r\nTZID:Asia/Jakarta", $ics);
        $this->assertStringContainsString('DTSTART;TZID=Asia/Jakarta:20261228T080000', $ics);
        $this->assertStringContainsString('DTEND;TZID=Asia/Jakarta:20261228T100000', $ics);
        $this->assertStringContainsString('DTSTART;TZID=Asia/Jakarta:20261229T080000', $ics);
        $this->assertStringContainsString('DTEND;TZID=Asia/Jakarta:20261229T100000', $ics);
        $this->assertStringNotContainsString('DTSTART;VALUE=DATE:20261228', $ics);
        $this->assertStringNotContainsString('DTSTART;VALUE=DATE:20261229', $ics);
    }

    public function test_ui04_zero_mixed_case_penapict_and_closemateai_in_views_and_js(): void
    {
        $this->assertEquals('PENAPICT App', config('app.name'));
        $this->assertStringNotContainsStringIgnoringCase('closemate', (string) config('mail.from.name'));

        $roots = [
            resource_path('views'),
            public_path('js'),
            public_path('css'),
            app_path('Mail'),
        ];
        foreach ($roots as $root) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));
            foreach ($it as $file) {
                if (!$file->isFile() || !in_array($file->getExtension(), ['php', 'js', 'css'], true)) {
                    continue;
                }
                $content = File::get($file->getPathname());
                $this->assertFalse(
                    str_contains($content, 'Penapict'),
                    "Found mixed-case 'Penapict' in " . $file->getPathname()
                );
                $this->assertFalse(
                    (bool) preg_match('/closemate\s*ai/i', $content),
                    "Found 'CloseMateAI / CloseMate AI' in " . $file->getPathname()
                );
            }
        }

        // Dockerfile & services must never ship CloseMateAI in headers/metadata
        $this->assertStringNotContainsStringIgnoringCase('CloseMate', File::get(base_path('Dockerfile')));
        $this->assertFalse((bool) preg_match('/closemate\s*ai/i', File::get(app_path('Services/MailDeliveryService.php'))));
        $this->assertStringNotContainsStringIgnoringCase('CloseMate', File::get(app_path('Services/SpreadsheetMLReportService.php')));

        // Email subjects & HTML bodies use PENAPICT / business_name, never CloseMateAI
        $owner = User::ensurePenapictOwner();
        $member = \App\Models\TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'UI04 Member',
            'email' => 'ui04-member@penapict.my.id',
            'role' => 'admin_cs',
            'token' => Str::random(32),
            'status' => 'pending',
            'invited_at' => now(),
        ]);

        $inviteMail = new \App\Mail\TeamInvitationEmail($member, $owner);
        $this->assertStringNotContainsStringIgnoringCase('closemate', $inviteMail->envelope()->subject);
        $this->assertStringContainsString('PENAPICT', $inviteMail->envelope()->subject);
        $this->assertStringNotContainsStringIgnoringCase('closemate', $inviteMail->render());

        $activatedMail = new \App\Mail\TeamAccountActivatedEmail($member, $owner);
        $this->assertStringNotContainsStringIgnoringCase('closemate', $activatedMail->envelope()->subject);
        $this->assertStringContainsString('PENAPICT', $activatedMail->envelope()->subject);
        $this->assertStringNotContainsStringIgnoringCase('closemate', $activatedMail->render());

        // Browser tab titles across authenticated routes render PENAPICT App (no CloseMateAI)
        $this->actingAs($owner);
        foreach (['/dashboard', '/booking', '/invoices', '/quotations', '/finance', '/knowledge', '/stock', '/team', '/settings', '/hris'] as $route) {
            $html = $this->get($route)->assertOk()->getContent();
            $this->assertStringContainsString('PENAPICT App</title>', $html, "Missing PENAPICT App title on {$route}");
            $this->assertStringNotContainsStringIgnoringCase('closemateai', $html, "Found closemateai on {$route}");
        }
    }

    public function test_sec05_review_page_rejects_booking_uuid_and_only_accepts_public_review_token(): void
    {
        $owner = User::ensurePenapictOwner();
        $booking = Booking::create([
            'user_id' => $owner->id,
            'client_name' => 'Mempelai SEC05',
            'event_date' => '2026-12-28',
            'package_name' => 'Paket Gold',
            'package_price' => 8000000,
            'paid_amount' => 2000000,
            'payment_status' => 'DP 1',
            'lead_source' => 'Instagram',
        ]);

        // Accessing /review/{booking.uuid} must return 404 (even if public_review_token exists or is null)
        $this->get('/review/' . $booking->uuid)->assertStatus(404);
        $this->postJson('/review/' . $booking->uuid, ['rating_overall' => 5])->assertStatus(404);

        // Accessing via dedicated public_review_token works (200)
        $this->get('/review/' . $booking->public_review_token)->assertOk()->assertSee('Mempelai SEC05');

        // Progress UUID also cannot open review, and review token cannot open progress
        $this->get('/progress/' . $booking->public_review_token)->assertStatus(404);
        $this->get('/review/' . $booking->public_progress_token)->assertStatus(404);
    }

    public function test_ui02_toast_position_simulator_no_whatsapp_widget_overlap_and_calendar_max_width(): void
    {
        $owner = User::ensurePenapictOwner();

        // 1. Authenticated admin pages must NOT render the WhatsApp "Chat with us" widget over "Tes AI Simulator"
        $knowledgeHtml = $this->actingAs($owner)->get('/knowledge')->assertOk()->getContent();
        $this->assertStringContainsString('Tes AI Simulator', $knowledgeHtml);
        $this->assertStringNotContainsString('waGlobalWidget', $knowledgeHtml);
        $this->assertStringNotContainsString('Chat with us', $knowledgeHtml);
        $this->assertStringContainsString('top: 76px;', $knowledgeHtml);
        $this->assertStringContainsString('top: 72px !important;', $knowledgeHtml);

        // 2. Quotation toast container must clear header without duplicate top: 20px rule and stay inside 375px mobile viewport
        $quotationHtml = $this->actingAs($owner)->get('/quotations')->assertOk()->getContent();
        $this->assertStringContainsString('#toast-container { position: fixed; top: 76px;', $quotationHtml);
        $this->assertStringContainsString('#toast-container { top: 76px !important; left: 16px !important; right: 16px !important;', $quotationHtml);
        $this->assertStringNotContainsString('#toast-container { position: fixed; top: 20px;', $quotationHtml);

        // 3. Custom Range calendar pickers must clamp width cleanly to viewport (375px mobile & desktop)
        $financeHtml = $this->actingAs($owner)->get('/finance')->assertOk()->getContent();
        $this->assertStringContainsString('max-width: calc(100vw - 32px) !important;', $financeHtml);
        $this->assertStringContainsString('showMonths: window.innerWidth <= 768 ? 1 : 2', $financeHtml);
        $this->assertStringContainsString('.flatpickr-calendar.open { left: 16px !important; right: 16px !important;', $financeHtml);
        $this->assertStringContainsString('overflow-x: auto !important;', $financeHtml);

        $invoiceHtml = $this->actingAs($owner)->get('/invoices')->assertOk()->getContent();
        $this->assertStringContainsString('max-width: calc(100vw - 32px);', $invoiceHtml);
        $this->assertStringContainsString('max-width: calc(100vw - 32px) !important;', $invoiceHtml);

        // 4. Settings & Stock toasts clear topbar/user profile
        $settingsHtml = $this->actingAs($owner)->get('/settings')->assertOk()->getContent();
        $this->assertStringNotContainsString('.toast { top: 20px;', $settingsHtml);

        $stockHtml = $this->actingAs($owner)->get('/stock')->assertOk()->getContent();
        $this->assertStringContainsString('top: 76px;', $stockHtml);
        $this->assertStringNotContainsString('.toast-notif { display: none; position: fixed; top: 28px;', $stockHtml);
        $this->assertStringNotContainsString('waGlobalWidget', $stockHtml);

        $this->assertStringContainsString('overflow-x: auto; box-sizing: border-box;', $invoiceHtml);
        $this->assertStringContainsString('flex-wrap: wrap;', $invoiceHtml);

        // 5. Public landing page still displays WhatsApp widget for unauthenticated guests
        auth()->logout();
        $welcomeHtml = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('Chat with us', $welcomeHtml);
    }

    public function test_sec04_strict_cross_vendor_isolation_across_sequential_and_uuid_apis(): void
    {
        $vendorA = User::ensurePenapictOwner();
        $vendorB = User::create([
            'name' => 'Vendor B Owner',
            'business_name' => 'VENDOR B',
            'email' => 'vendorb@studio.test',
            'password' => bcrypt('SecretB123!'),
            'role' => 'owner',
            'email_verified_at' => now(),
        ]);

        // Seed Vendor B records across every module using sequential & UUID IDs
        $bookingB = Booking::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $vendorB->id,
            'client_name' => 'Klien Rahasia Vendor B',
            'client_wa_number' => '6281234560000',
            'event_date' => '2026-12-30',
            'package_name' => 'Paket Rahasia B',
            'package_price' => 12000000,
            'paid_amount' => 3000000,
            'payment_status' => 'DP 1',
            'lead_source' => 'Instagram',
        ]);

        $quoteB = Quotation::create([
            'id' => (string) Str::uuid(),
            'user_id' => $vendorB->id,
            'q_no' => 'QUO-VB-001',
            'client' => 'Klien Quote B',
            'status' => 'Draft',
            'items' => [['name' => 'Foto B', 'qty' => 1, 'harga' => 5000000]],
            'grandTotal' => 5000000,
        ]);

        $invoiceB = \App\Models\Invoice::create([
            'id' => (string) Str::uuid(),
            'user_id' => $vendorB->id,
            'booking_id' => $bookingB->id,
            'invoice_number' => 'INV-VB-001',
            'client_name' => 'Klien Invoice B',
            'grand_total' => 12000000,
            'total_dp' => 3000000,
            'remaining_balance' => 9000000,
            'payment_status' => 'DP 1',
            'status' => 'saved',
        ]);

        $chatB = \App\Models\Chat::create([
            'user_id' => $vendorB->id,
            'client_name' => 'Lead Rahasia B',
            'client_wa_number' => '628111112222',
            'status' => 'New Inquiry',
        ]);

        $expenseB = \App\Models\FinancialExpense::create([
            'user_id' => $vendorB->id,
            'expense_date' => '2026-12-15',
            'name' => 'Sewa Lensa B',
            'category' => 'Operasional',
            'amount' => 750000,
        ]);

        $stockB = \App\Models\StockItem::create([
            'user_id' => $vendorB->id,
            'code' => 'STK-B-01',
            'name' => 'Album Khusus Vendor B',
            'category' => 'Album',
            'stock_system' => 10,
            'unit' => 'unit',
            'price' => 200000,
            'min_stock' => 2,
        ]);

        $reviewB = \App\Models\ClientReview::create([
            'user_id' => $vendorB->id,
            'booking_id' => $bookingB->id,
            'client_name' => 'Reviewer B',
            'rating_overall' => 5,
            'comment' => 'Rahasia B',
        ]);

        $evalB = \App\Models\OfficeWorkEvaluation::create([
            'user_id' => $vendorB->id,
            'booking_id' => $bookingB->id,
            'eval_date' => '2026-12-15',
            'evaluator_name' => 'Owner B',
            'staff_name' => 'Crew B',
            'score_discipline' => 90,
            'score_communication' => 90,
            'score_quality' => 90,
            'score_teamwork' => 90,
            'average_score' => 90,
        ]);

        $faqB = \App\Models\Faq::create([
            'user_id' => $vendorB->id,
            'question' => 'Harga B?',
            'answer' => 'Rahasia B',
            'category' => 'General',
        ]);

        $empB = \App\Models\HrisEmployee::create([
            'user_id' => $vendorB->id,
            'employee_code' => 'EMP-B01',
            'name' => 'Crew Vendor B',
            'email' => 'crewb@studio.test',
            'role' => 'karyawan',
            'base_salary' => 5000000,
            'status' => 'active',
        ]);

        $leaveB = \App\Models\HrisLeave::create([
            'user_id' => $vendorB->id,
            'employee_id' => $empB->id,
            'type' => 'Cuti Tahunan',
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-21',
            'total_days' => 2,
            'reason' => 'Acara keluarga B',
            'status' => 'pending',
        ]);

        $otB = \App\Models\HrisOvertime::create([
            'user_id' => $vendorB->id,
            'employee_id' => $empB->id,
            'date' => '2026-12-15',
            'start_time' => '18:00',
            'end_time' => '20:00',
            'duration_hours' => 2,
            'description' => 'Lembur B',
            'estimated_pay' => 50000,
            'status' => 'pending',
        ]);

        $payB = \App\Models\HrisPayroll::create([
            'user_id' => $vendorB->id,
            'employee_id' => $empB->id,
            'period_month' => '2026-12',
            'base_salary' => 5000000,
            'net_salary' => 5000000,
            'status' => 'paid',
        ]);

        // Act as Vendor A and attempt cross-tenant read/update/delete on Vendor B's sequential & UUID IDs
        $this->actingAs($vendorA);

        // Bookings
        $this->postJson('/api/bookings', [
            'id' => $bookingB->id,
            'client_name' => 'Hijack A',
            'event_date' => '2026-12-30',
            'package_name' => 'Paket',
            'package_price' => 1000000,
        ])->assertStatus(404);
        $this->deleteJson('/api/bookings/' . $bookingB->id)->assertStatus(404);
        $this->postJson('/api/bookings/' . $bookingB->id . '/verify-dp', ['amount' => 1000000])->assertStatus(404);

        // Quotations
        $this->postJson('/api/quotations', [
            'id' => $quoteB->id,
            'client' => 'Hijack Quote',
            'status' => 'Draft',
            'items' => [['name' => 'X', 'qty' => 1, 'harga' => 100000]],
        ])->assertStatus(404);
        $this->postJson('/api/quotations/' . $quoteB->id . '/archive')->assertStatus(404);
        $this->deleteJson('/api/quotations/' . $quoteB->id)->assertStatus(404);

        // Invoices (including PUT hijack & cross-vendor booking_id reference)
        $this->getJson('/api/invoices/' . $invoiceB->id)->assertStatus(404);
        $this->putJson('/api/invoices/' . $invoiceB->id, [
            'client_name' => 'Hijack Invoice',
            'package_price' => 5000000,
        ])->assertStatus(404);
        $this->postJson('/api/invoices', [
            'id' => $invoiceB->id,
            'client_name' => 'Hijack Invoice Body',
            'package_price' => 5000000,
        ])->assertStatus(404);
        $this->postJson('/api/invoices', [
            'booking_id' => $bookingB->id,
            'client_name' => 'Cross Booking Invoice',
            'package_price' => 5000000,
        ])->assertStatus(404);
        $this->deleteJson('/api/invoices/' . $invoiceB->id)->assertStatus(404);
        $this->postJson('/api/invoices/' . $invoiceB->id . '/pay')->assertStatus(404);
        $this->postJson('/api/invoices/' . $invoiceB->id . '/record-payment', ['amount' => 500000])->assertStatus(404);

        // Chats / Leads
        $this->getJson('/api/chats/' . $chatB->id)->assertStatus(404);
        $this->postJson('/api/chats/' . $chatB->id . '/edit', ['client_name' => 'Hijack Lead'])->assertStatus(404);
        $this->deleteJson('/api/chats/' . $chatB->id)->assertStatus(404);

        // Finance & Stock & Reviews & Evaluations & FAQs
        $this->deleteJson('/api/finance/expenses/' . $expenseB->id)->assertStatus(404);
        $this->postJson('/api/finance/operations/settle-payment/' . $bookingB->id)->assertStatus(404);
        $this->postJson('/api/stock/items/' . $stockB->id, ['name' => 'Hijack Stock'])->assertStatus(404);
        $this->deleteJson('/api/stock/items/' . $stockB->id)->assertStatus(404);
        $this->deleteJson('/api/reviews/' . $reviewB->id)->assertStatus(404);
        $this->deleteJson('/api/office-evaluations/' . $evalB->id)->assertStatus(404);
        $this->postJson('/knowledge/faqs/' . $faqB->id . '/update', ['question' => 'H?', 'answer' => 'A'])->assertStatus(404);
        $this->deleteJson('/knowledge/faqs/' . $faqB->id)->assertStatus(404);

        // HRIS Cross-Tenant Isolation
        $this->get('/hris/payslip/' . $payB->id . '/print')->assertStatus(404);
        $this->postJson('/api/hris/switch-employee', ['employee_id' => $empB->id])->assertStatus(404);
        $this->getJson('/api/hris/attendance/history?employee_id=' . $empB->id)->assertStatus(404);
        $this->getJson('/api/hris/leaves?employee_id=' . $empB->id)->assertStatus(404);
        $this->getJson('/api/hris/overtimes?employee_id=' . $empB->id)->assertStatus(404);
        $this->getJson('/api/hris/payrolls?employee_id=' . $empB->id)->assertStatus(404);
        $this->postJson('/api/hris/admin/payroll/save', [
            'employee_id' => $empB->id,
            'period_month' => '2026-12',
            'base_salary' => 9999999,
        ])->assertStatus(404);
        $this->postJson('/api/hris/admin/leaves/' . $leaveB->id . '/action', ['action' => 'approved'])->assertStatus(404);
        $this->postJson('/api/hris/admin/overtimes/' . $otB->id . '/action', ['action' => 'approved'])->assertStatus(404);
        $this->deleteJson('/api/hris/admin/employees/' . $empB->id)->assertStatus(404);

        // Verify Vendor B's DB rows remain completely untouched
        $this->assertEquals('Klien Rahasia Vendor B', $bookingB->fresh()->client_name);
        $this->assertEquals('Draft', $quoteB->fresh()->status);
        $this->assertEquals($vendorB->id, $invoiceB->fresh()->user_id);
        $this->assertEquals('Klien Invoice B', $invoiceB->fresh()->client_name);
        $this->assertEquals('Lead Rahasia B', $chatB->fresh()->client_name);
        $this->assertNotNull($expenseB->fresh());
        $this->assertEquals('Album Khusus Vendor B', $stockB->fresh()->name);
        $this->assertNotNull($reviewB->fresh());
        $this->assertNotNull($evalB->fresh());
        $this->assertNotNull($faqB->fresh());
        $this->assertEquals('pending', $leaveB->fresh()->status);
        $this->assertEquals('pending', $otB->fresh()->status);
        $this->assertEquals(5000000.0, (float) $payB->fresh()->net_salary);

        // Same-tenant non-admin staff cannot query another crew's employee_id or print studio recap
        $crewA = User::create([
            'name' => 'Crew A',
            'business_name' => 'PENAPICT',
            'email' => 'crewa@studio.test',
            'password' => bcrypt('SecretCrew123!'),
            'role' => 'admin_cs',
            'owner_id' => $vendorA->id,
            'email_verified_at' => now(),
        ]);
        $empA1 = \App\Models\HrisEmployee::create([
            'user_id' => $vendorA->id,
            'auth_user_id' => $crewA->id,
            'employee_code' => 'EMP-A01',
            'name' => 'Crew A',
            'email' => 'crewa@studio.test',
            'role' => 'karyawan',
            'base_salary' => 4000000,
            'status' => 'active',
        ]);
        $empA2 = \App\Models\HrisEmployee::create([
            'user_id' => $vendorA->id,
            'employee_code' => 'EMP-A02',
            'name' => 'Crew A Lain',
            'email' => 'crewa2@studio.test',
            'role' => 'karyawan',
            'base_salary' => 4500000,
            'status' => 'active',
        ]);
        $payA2 = \App\Models\HrisPayroll::create([
            'user_id' => $vendorA->id,
            'employee_id' => $empA2->id,
            'period_month' => '2026-12',
            'base_salary' => 4500000,
            'net_salary' => 4500000,
            'status' => 'paid',
        ]);

        $this->actingAs($crewA);
        $this->getJson('/hris/recap/print')->assertStatus(403);
        $this->get('/hris/recap/print')->assertStatus(302);
        $this->get('/hris/payslip/' . $payA2->id . '/print')->assertStatus(403);
        $payRes = $this->getJson('/api/hris/payrolls?employee_id=' . $empA2->id)->assertOk();
        $this->assertCount(0, $payRes->json('payrolls'));
    }

    public function test_rt02_invoice_duplicate_supports_optional_booking_link_and_shows_link_badge(): void
    {
        $owner = User::ensurePenapictOwner();
        $this->actingAs($owner);

        $booking = Booking::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $owner->id,
            'client_name' => 'Mempelai Termin RT02',
            'client_wa_number' => '6281234500099',
            'event_date' => '2026-12-30',
            'package_name' => 'Paket Gold',
            'package_price' => 10000000,
            'dp_required' => 2000000,
            'paid_amount' => 0,
            'payment_status' => 'Menunggu DP',
            'lead_source' => 'Instagram',
        ]);

        $inv = \App\Models\Invoice::create([
            'id' => (string) Str::uuid(),
            'user_id' => $owner->id,
            'booking_id' => $booking->id,
            'invoice_number' => 'INV-202612-RT02',
            'client_name' => 'Mempelai Termin RT02',
            'package_name' => 'Paket Gold',
            'package_price' => 10000000,
            'grand_total' => 10000000,
            'remaining_balance' => 10000000,
            'payment_status' => 'Belum Dibayar',
            'status' => 'saved',
        ]);

        // Unlinked duplicate -> booking_id is null, and payment on it does NOT change original booking
        $unlinkedRes = $this->postJson('/api/invoices/' . $inv->id . '/duplicate', ['link_booking' => false])->assertOk();
        $unlinkedId = $unlinkedRes->json('invoice.id');
        $this->assertNull($unlinkedRes->json('invoice.booking_id'));

        // Explicit booking link from unlinked source (via "Hubungkan ke booking" dropdown option)
        $relinkedCopyRes = $this->postJson('/api/invoices/' . $unlinkedId . '/duplicate', [
            'link_booking' => true,
            'booking_id' => $booking->id,
        ])->assertOk();
        $this->assertEquals($booking->id, $relinkedCopyRes->json('invoice.booking_id'));

        // Linked duplicate (same booking, next payment term)
        $linkedRes = $this->postJson('/api/invoices/' . $inv->id . '/duplicate', ['link_booking' => true])->assertOk();
        $linkedId = $linkedRes->json('invoice.id');
        $this->assertEquals($booking->id, $linkedRes->json('invoice.booking_id'));
        $this->assertDatabaseHas('invoices', [
            'id' => $linkedId,
            'booking_id' => $booking->id,
        ]);

        // Recording DP + final settlement on the linked copy updates the booking status (DP 1 -> Lunas) & Finance Uang Masuk
        $this->postJson('/api/invoices/' . $linkedId . '/record-payment', [
            'amount' => 2000000,
            'method' => 'Transfer Bank',
            'note' => 'Termin DP via Salinan Terhubung',
        ])->assertOk();

        $booking->refresh();
        $this->assertEquals(2000000.0, (float) $booking->paid_amount);
        $this->assertEquals('DP 1', $booking->payment_status);

        $this->postJson('/api/invoices/' . $linkedId . '/mark-paid')->assertOk();
        $booking->refresh();
        $this->assertEquals(10000000.0, (float) $booking->paid_amount);
        $this->assertEquals('Lunas', $booking->payment_status);

        // Saving an unlinked copy keeps booking unchanged and displays both badges + Hubungkan ke booking modal in UI
        $invoiceHtml = $this->get('/invoices')->assertOk()->getContent();
        $this->assertStringContainsString('Tidak terhubung ke booking', $invoiceHtml);
        $this->assertStringContainsString('Terhubung ke Booking', $invoiceHtml);
        $this->assertStringContainsString('Hubungkan Salinan ke Booking?', $invoiceHtml);
        $this->assertStringContainsString('id="copyLinkBookingModal"', $invoiceHtml);
        $this->assertStringContainsString('id="copyBookingSelect"', $invoiceHtml);
        $this->assertStringContainsString('Hubungkan ke booking', $invoiceHtml);
        $this->assertStringContainsString('link_booking: linkBooking', $invoiceHtml);
    }

    public function test_amb09_sample_data_reset_is_owner_only_requires_phrase_backs_up_and_preserves_real_data(): void
    {
        $owner = User::ensurePenapictOwner();
        $finance = User::create([
            'name' => 'Finance Staff',
            'business_name' => 'PENAPICT',
            'email' => 'finance.amb09@penapict.my.id',
            'password' => bcrypt('SecretFin123!'),
            'role' => 'finance',
            'owner_id' => $owner->id,
            'email_verified_at' => now(),
        ]);

        $realBooking = Booking::create([
            'user_id' => $owner->id,
            'client_name' => 'Real Booking Asli',
            'event_date' => '2026-12-28',
            'package_name' => 'Paket Real',
            'package_price' => 10000000,
            'is_sample' => false,
        ]);
        $realExpense = \App\Models\FinancialExpense::create([
            'user_id' => $owner->id,
            'name' => 'Expense Asli Produksi',
            'category' => 'Operasional',
            'amount' => 250000,
            'date' => '2026-12-14',
            'is_sample' => false,
        ]);
        $realEmployee = \App\Models\HrisEmployee::create([
            'user_id' => $owner->id,
            'employee_code' => 'EMP-REAL-01',
            'name' => 'Kru Asli Studio',
            'is_sample' => false,
        ]);
        $sampleBooking = Booking::create([
            'user_id' => $owner->id,
            'client_name' => 'Sample Booking Uji',
            'event_date' => '2026-12-29',
            'package_name' => 'Paket Sample',
            'package_price' => 5000000,
            'is_sample' => true,
        ]);
        $sampleExpense = \App\Models\FinancialExpense::create([
            'user_id' => $owner->id,
            'name' => 'Expense Sampel',
            'category' => 'Operasional',
            'amount' => 100000,
            'date' => '2026-12-15',
            'is_sample' => true,
        ]);
        $sampleEmployee = \App\Models\HrisEmployee::create([
            'user_id' => $owner->id,
            'employee_code' => 'EMP-SMP-01',
            'name' => 'Kru Sampel',
            'is_sample' => true,
        ]);
        $sampleReview = \App\Models\ClientReview::create([
            'user_id' => $owner->id,
            'booking_id' => $sampleBooking->id,
            'client_name' => 'Review Sampel',
            'is_sample' => true,
        ]);
        $sampleEval = \App\Models\OfficeWorkEvaluation::create([
            'user_id' => $owner->id,
            'booking_id' => $sampleBooking->id,
            'editor_name' => 'Editor Sampel',
            'is_sample' => true,
        ]);

        // Finance role must NOT access reset-sample-data or see reset button
        $this->actingAs($finance);
        $this->postJson('/api/finance/reset-sample-data', ['confirmation_text' => 'HAPUS DATA SAMPEL'])->assertStatus(403);
        $finHtml = $this->get('/finance')->assertOk()->getContent();
        $this->assertStringNotContainsString('id="btnResetSampleData"', $finHtml);

        // Owner sees reset button (initially hidden until sample_counts.total > 0) + per-type counts in modal
        $this->actingAs($owner);
        $ownerFinHtml = $this->get('/finance')->assertOk()->getContent();
        $this->assertStringContainsString('id="btnResetSampleData"', $ownerFinHtml);
        $this->assertStringContainsString('style="display: none;', $ownerFinHtml);
        $this->assertStringContainsString('Ulasan klien sampel:', $ownerFinHtml);
        $this->assertStringContainsString('Evaluasi kerja sampel:', $ownerFinHtml);

        // Analytics exposes accurate per-type sample counts before deletion
        $preAnalytics = $this->getJson('/api/finance/analytics')->assertOk();
        $this->assertEquals(1, (int) $preAnalytics->json('data.sample_counts.bookings'));
        $this->assertEquals(1, (int) $preAnalytics->json('data.sample_counts.expenses'));
        $this->assertEquals(1, (int) $preAnalytics->json('data.sample_counts.employees'));
        $this->assertEquals(1, (int) $preAnalytics->json('data.sample_counts.reviews'));
        $this->assertEquals(1, (int) $preAnalytics->json('data.sample_counts.evaluations'));
        $this->assertEquals(5, (int) $preAnalytics->json('data.sample_counts.total'));

        // Wrong or lowercase confirmation rejected 422
        $this->postJson('/api/finance/reset-sample-data', ['confirmation_text' => 'SALAH'])->assertStatus(422);
        $this->postJson('/api/finance/reset-sample-data', ['confirmation_text' => 'hapus data sampel'])->assertStatus(422);
        $this->assertDatabaseHas('bookings', ['id' => $sampleBooking->id]);

        // Exact "HAPUS DATA SAMPEL" backs up first and deletes ONLY is_sample = true rows across all 5 tables
        $res = $this->postJson('/api/finance/reset-sample-data', ['confirmation_text' => 'HAPUS DATA SAMPEL'])->assertOk();
        $backupFile = $res->json('backup_file');
        $this->assertNotEmpty($backupFile);
        $this->assertTrue(File::exists(storage_path('app/backups/' . $backupFile)));

        $this->assertDatabaseMissing('bookings', ['id' => $sampleBooking->id]);
        $this->assertDatabaseMissing('financial_expenses', ['id' => $sampleExpense->id]);
        $this->assertDatabaseMissing('hris_employees', ['id' => $sampleEmployee->id]);
        $this->assertDatabaseMissing('client_reviews', ['id' => $sampleReview->id]);
        $this->assertDatabaseMissing('office_work_evaluations', ['id' => $sampleEval->id]);

        // Real production records remain completely intact
        $this->assertDatabaseHas('bookings', ['id' => $realBooking->id]);
        $this->assertDatabaseHas('financial_expenses', ['id' => $realExpense->id]);
        $this->assertDatabaseHas('hris_employees', ['id' => $realEmployee->id]);

        $analytics = $this->getJson('/api/finance/analytics')->assertOk();
        $this->assertEquals(0, (int) $analytics->json('data.sample_counts.total'));

        // Calling reset again when sample count is 0 is rejected cleanly (422) without creating empty backups
        $this->postJson('/api/finance/reset-sample-data', ['confirmation_text' => 'HAPUS DATA SAMPEL'])->assertStatus(422);

        File::delete(storage_path('app/backups/' . $backupFile));
    }

    public function test_amb01_finance_page_labels_laba_nilai_kontrak_and_kas_bersih_distinctly(): void
    {
        $owner = User::ensurePenapictOwner();
        $html = $this->actingAs($owner)->get('/finance')->assertOk()->getContent();

        $this->assertStringContainsString('LABA (NILAI KONTRAK)', $html);
        $this->assertStringContainsString('Rumus: Nilai kontrak paket - biaya HPP & pengeluaran acara', $html);
        $this->assertStringContainsString('Kas Bersih', $html);
        $this->assertStringContainsString('Rumus: Uang masuk aktual dikurangi total pengeluaran', $html);
        $this->assertStringContainsString('Rumus: Uang masuk &minus; pengeluaran', $html);
        $this->assertStringContainsString('Laba (Nilai Kontrak)', $html);
        $this->assertStringContainsString("const kasBersih = uangMasuk - totalPengeluaran;", $html);
        $this->assertStringContainsString("document.getElementById('tooltip_profit').innerText = (kasBersih < 0 ? '- Rp ' : 'Rp ') + formatRupiah(Math.abs(kasBersih));", $html);

        // CSV export also distinguishes Kas Bersih vs Laba (Nilai Kontrak)
        $csvRes = $this->actingAs($owner)->get('/api/finance/export/csv')->assertOk();
        $csvContent = $csvRes->streamedContent();
        $this->assertStringContainsString('Kas Bersih (Uang Masuk - Pengeluaran)', $csvContent);
        $this->assertStringContainsString('Laba (Nilai Kontrak)', $csvContent);
    }

    public function test_amb02_hris_payroll_is_single_official_source_in_expenses_team_csv_and_excel(): void
    {
        $owner = User::ensurePenapictOwner();
        $this->actingAs($owner);

        $emp = \App\Models\HrisEmployee::create([
            'user_id' => $owner->id,
            'employee_code' => 'EMP-AMB02',
            'name' => 'Raka Resmi HRIS',
            'division' => 'Fotografer',
            'position' => 'Lead Photographer',
            'base_salary' => 6000000,
            'status' => 'active',
        ]);

        \App\Models\HrisPayroll::create([
            'user_id' => $owner->id,
            'employee_id' => $emp->id,
            'period_month' => '2026-12',
            'base_salary' => 6000000,
            'allowance' => 500000,
            'overtime_pay' => 250000,
            'bonus' => 250000,
            'net_salary' => 7000000,
            'status' => 'paid',
            'payment_date' => '2026-12-15',
        ]);

        // 1. /api/finance/expenses includes published HRIS Payroll as category "Gaji" without leaking user_id
        $expRes = $this->getJson('/api/finance/expenses?start=2026-12-01&end=2026-12-31')->assertOk();
        $gajiItem = collect($expRes->json('data'))->firstWhere('category', 'Gaji');
        $this->assertNotNull($gajiItem);
        $this->assertEquals(7000000.0, (float) $gajiItem['amount']);
        $this->assertTrue((bool) $gajiItem['is_hris_payroll']);
        $this->assertArrayNotHasKey('user_id', $gajiItem);

        // 2. Analytics & Tim/Gaji panel prioritize HRIS Payroll (Rp 7.000.000, not master Rp 6.000.000)
        $analytics = $this->getJson('/api/finance/analytics?start=2026-12-01&end=2026-12-31')->assertOk();
        $this->assertEquals(7000000.0, (float) $analytics->json('data.team.total_salary'));
        $crewRow = collect($analytics->json('data.team.crew_list'))->firstWhere('id', $emp->id);
        $this->assertNotNull($crewRow);
        $this->assertEquals(7000000.0, (float) $crewRow['net_salary']);
        $this->assertEquals('HRIS Payroll', $crewRow['payroll_source']);
        $this->assertEquals(7000000.0, (float) $analytics->json('data.operations.hris_payroll_cost'));
        $this->assertEquals(7000000.0, (float) $analytics->json('data.team.hris_payroll_cost'));

        // 3. Finance CSV export includes HRIS Payroll in Section 1, Section 3 (Gaji), and Section 4
        $csvRes = $this->get('/api/finance/export/csv?start=2026-12-01&end=2026-12-31')->assertOk();
        $csvContent = $csvRes->streamedContent();
        $this->assertStringContainsString('Biaya Gaji Karyawan (HRIS Payroll)', $csvContent);
        $this->assertStringContainsString('Gaji HRIS: Raka Resmi HRIS (2026-12)', $csvContent);
        $this->assertStringContainsString(',Gaji,', $csvContent);
        $this->assertStringContainsString('7000000', $csvContent);

        // 4. Excel report service includes HRIS Payroll in Expenses, PAYROLL PER CREW sheet, and valid styles
        $xml = (new \App\Services\SpreadsheetMLReportService($owner->id, '2026-12-01', '2026-12-31'))->generateXml();
        $this->assertStringContainsString('Gaji HRIS: Raka Resmi HRIS (2026-12)', $xml);
        $this->assertStringContainsString('7000000', $xml);
        $this->assertStringContainsString('LAPORAN REKAPITULASI PAYROLL &amp; GAJI CREW (SUMBER RESMI HRIS PAYROLL)', $xml);
        $this->assertStringNotContainsString('HeaderTitle', $xml);

        // 5. Bulk HRIS payroll publish sets payment_date & published_at so it appears in Keuangan & Profit
        $emp2 = \App\Models\HrisEmployee::create([
            'user_id' => $owner->id,
            'employee_code' => 'EMP-AMB02-B',
            'name' => 'Dika HRIS Batch',
            'division' => 'Videografi',
            'position' => 'Videographer',
            'base_salary' => 3000000,
            'allowance' => 500000,
            'status' => 'active',
        ]);
        $this->postJson('/api/hris/admin/payrolls/generate', ['month' => '2026-12'])->assertOk();
        $this->assertDatabaseHas('hris_payrolls', [
            'user_id' => $owner->id,
            'employee_id' => $emp2->id,
            'period_month' => '2026-12',
            'status' => 'paid',
        ]);
        $batchExpRes = $this->getJson('/api/finance/expenses?start=2026-12-01&end=2026-12-31')->assertOk();
        $batchGaji = collect($batchExpRes->json('data'))->firstWhere('name', 'Gaji HRIS: Dika HRIS Batch (2026-12)');
        $this->assertNotNull($batchGaji);
        $this->assertEquals(3500000.0, (float) $batchGaji['amount']);

        // 6. Finance Tim & Gaji UI is read-only & filter dropdown includes Gaji & Master links to HRIS Payroll
        $financeHtml = $this->get('/finance')->assertOk()->getContent();
        $this->assertStringContainsString('<option value="Gaji">Gaji</option>', $financeHtml);
        $this->assertStringContainsString('Kelola di HRIS Payroll', $financeHtml);
        $this->assertStringContainsString('Sumber gaji resmi karyawan dikelola di HRIS Payroll.', $financeHtml);
        $this->assertStringNotContainsString('+ Tambah Kru &amp; Gaji', $financeHtml);
    }

    public function test_amb03_central_business_rules_from_settings_propagate_to_booking_invoice_quotation_kb_and_ai(): void
    {
        $owner = User::ensurePenapictOwner();
        $this->actingAs($owner);

        // First open Knowledge Base under initial rules (20%, H-7, 1x, H-60) so DB seeds old defaults
        $this->get('/knowledge')->assertOk();
        $this->assertDatabaseHas('faqs', [
            'user_id' => $owner->id,
            'question' => 'Berapa DP untuk booking tanggal?',
        ]);

        // Owner updates all rules via Settings endpoint (/settings/business-profile)
        $this->postJson('/settings/business-profile', [
            'dp_percentage' => 25,
            'pelunasan_days' => 10,
            'reschedule_max' => 2,
            'reschedule_days' => 45,
            'transport_rule' => 'Gratis area Purwokerto & Kebumen; luar area Rp 300.000',
        ])->assertOk();
        $owner->refresh();

        // 1. Public Booking Form reads DB Settings rules
        $publicHtml = $this->get('/book/' . $owner->getPublicBookingToken())->assertOk()->getContent();
        $this->assertStringContainsString('DP 25%', $publicHtml);
        $this->assertStringContainsString('Maksimal H-10', $publicHtml);
        $this->assertStringContainsString('Maksimal 2x', $publicHtml);
        $this->assertStringContainsString('H-45', $publicHtml);
        $this->assertStringContainsString('Gratis area Purwokerto &amp; Kebumen; luar area Rp 300.000', $publicHtml);

        $this->actingAs($owner);

        // 2. Invoice Generator reads DB Settings rules (no localStorage stale copy)
        $invoiceHtml = $this->get('/invoices')->assertOk()->getContent();
        $this->assertStringContainsString('DP minimal 25%', $invoiceHtml);
        $this->assertStringContainsString('H-10', $invoiceHtml);
        $this->assertStringContainsString('maksimal 2x', $invoiceHtml);
        $this->assertStringContainsString('H-45', $invoiceHtml);
        $this->assertStringNotContainsString('tersimpan otomatis di perangkat ini', $invoiceHtml);

        // 3. Quotation Generator reads DB Settings rules cleanly (no stale H-7/H-14 or broken textarea)
        $quotationHtml = $this->get('/quotations')->assertOk()->getContent();
        $this->assertStringContainsString('DP 25%', $quotationHtml);
        $this->assertStringContainsString('H-10', $quotationHtml);
        $this->assertStringContainsString('Reschedule maksimal 2x', $quotationHtml);
        $this->assertStringContainsString('H-45', $quotationHtml);
        $this->assertStringNotContainsString('maksimal H-14 sebelum acara.</textarea>', $quotationHtml);
        $this->assertStringContainsString('window.STUDIO_BUSINESS_RULES', $quotationHtml);

        // 4. Knowledge Base (T&C + FAQs + synced header) reflects updated Settings values, NOT old 20% / H-7
        $kbHtml = $this->get('/knowledge')->assertOk()->getContent();
        $this->assertStringContainsString('DP 25%', $kbHtml);
        $this->assertStringContainsString('H-10', $kbHtml);
        $this->assertStringContainsString('2x reschedule', $kbHtml);
        $this->assertStringContainsString('H-45', $kbHtml);
        $this->assertStringNotContainsString('DP 20%', $kbHtml);

        // 5. AI System Prompt uses single source of truth from Settings with zero conflicting 20%/H-7 numbers
        $aiPrompt = \App\Services\AiBrainService::buildSystemPrompt($owner);
        $this->assertStringContainsString('Minimal 25%', $aiPrompt);
        $this->assertStringContainsString('H-10', $aiPrompt);
        $this->assertStringContainsString('Maksimal 2x', $aiPrompt);
        $this->assertStringContainsString('H-45', $aiPrompt);
        $this->assertStringContainsString('Gratis area Purwokerto & Kebumen; luar area Rp 300.000', $aiPrompt);
        $this->assertStringNotContainsString('DP 20%', $aiPrompt);

        // 6. Settings page displays centralized Aturan Bisnis section
        $settingsHtml = $this->get('/settings')->assertOk()->getContent();
        $this->assertStringContainsString('id="aturan-bisnis"', $settingsHtml);
        $this->assertStringContainsString('Aturan Bisnis Terpusat', $settingsHtml);
    }

    public function test_amb04_receivables_due_date_uses_pelunasan_days_and_flags_overdue(): void
    {
        $owner = User::ensurePenapictOwner();
        $owner->update(['pelunasan_days' => 7]);

        $today = \Carbon\Carbon::today('Asia/Jakarta');

        // Event in 3 days => pelunasan due = today - 4 days (Overdue!)
        $overdueBooking = Booking::create([
            'user_id' => $owner->id,
            'client_name' => 'Klien Telat Pelunasan',
            'event_date' => $today->copy()->addDays(3)->format('Y-m-d'),
            'package_name' => 'Paket Silver',
            'package_price' => 8000000,
            'paid_amount' => 2000000,
            'payment_status' => 'DP 1',
            'lead_source' => 'Instagram',
        ]);

        // Event in 20 days => pelunasan due = today + 13 days (Upcoming H-13)
        $upcomingBooking = Booking::create([
            'user_id' => $owner->id,
            'client_name' => 'Klien H-13 Pelunasan',
            'event_date' => $today->copy()->addDays(20)->format('Y-m-d'),
            'package_name' => 'Paket Gold',
            'package_price' => 10000000,
            'paid_amount' => 2000000,
            'payment_status' => 'DP 1',
            'lead_source' => 'Instagram',
        ]);

        $this->actingAs($owner);

        $analytics = $this->getJson('/api/finance/analytics')->assertOk();
        $unpaid = collect($analytics->json('data.operations.unpaid_clients'));

        $overdueRow = $unpaid->firstWhere('id', $overdueBooking->id);
        $this->assertNotNull($overdueRow);
        $this->assertTrue((bool) $overdueRow['is_overdue']);
        $this->assertStringContainsString('Lewat Jatuh Tempo 4 Hari', $overdueRow['due_status']);

        $upcomingRow = $unpaid->firstWhere('id', $upcomingBooking->id);
        $this->assertNotNull($upcomingRow);
        $this->assertFalse((bool) $upcomingRow['is_overdue']);
        $this->assertEquals(13, (int) $upcomingRow['days_diff']);
        $this->assertStringContainsString('Jatuh tempo H-13', $upcomingRow['due_status']);

        // Overdue booking sorts first before upcoming booking
        $this->assertEquals($overdueBooking->id, $unpaid->first()['id']);

        // Changing Settings pelunasan_days (e.g. 10) recalculates due dates: event in 7 days becomes overdue 3 days (even before event date)
        $dueTodayBooking = Booking::create([
            'user_id' => $owner->id,
            'client_name' => 'Klien Batas H-10',
            'event_date' => $today->copy()->addDays(10)->format('Y-m-d'),
            'package_name' => 'Paket Gold',
            'package_price' => 10000000,
            'paid_amount' => 2000000,
            'payment_status' => 'DP 1',
            'lead_source' => 'Instagram',
        ]);
        $owner->update(['pelunasan_days' => 10]);

        $analytics10 = $this->getJson('/api/finance/analytics')->assertOk();
        $unpaid10 = collect($analytics10->json('data.operations.unpaid_clients'));
        $dueTodayRow = $unpaid10->firstWhere('id', $dueTodayBooking->id);
        $this->assertNotNull($dueTodayRow);
        $this->assertTrue((bool) $dueTodayRow['is_overdue']);
        $this->assertEquals(0, (int) $dueTodayRow['days_diff']);
        $this->assertStringContainsString('Jatuh tempo HARI INI', $dueTodayRow['due_status']);

        $overdueAt10 = $unpaid10->firstWhere('id', $overdueBooking->id);
        $this->assertEquals(-7, (int) $overdueAt10['days_diff']);
        $this->assertStringContainsString('Lewat Jatuh Tempo 7 Hari', $overdueAt10['due_status']);

        // Restore 7 days and check CSV + Finance UI column header & red overdue warning
        $owner->update(['pelunasan_days' => 7]);
        $csvRes = $this->get('/api/finance/export/csv')->assertOk();
        $csv = $csvRes->streamedContent();
        $this->assertStringContainsString('Jatuh Tempo Pelunasan', $csv);
        $this->assertStringContainsString('Lewat Jatuh Tempo 4 Hari', $csv);

        $financeHtml = $this->get('/finance')->assertOk()->getContent();
        $this->assertStringContainsString('Jatuh Tempo Pelunasan</th>', $financeHtml);
        $this->assertStringContainsString('#dc2626', $financeHtml);
        $this->assertStringContainsString('fa-triangle-exclamation', $financeHtml);
    }

    public function test_amb05_lead_status_has_only_pipeline_stages_and_no_temperature_values(): void
    {
        $owner = User::ensurePenapictOwner();
        $this->actingAs($owner);

        $leadsHtml = $this->get('/leads')->assertOk()->getContent();
        $this->assertStringContainsString('<option value="Negosiasi">Negosiasi</option>', $leadsHtml);
        $this->assertStringContainsString('id="tempFilterSelect"', $leadsHtml);
        $this->assertStringNotContainsString('<option value="Hot Lead">', $leadsHtml);
        $this->assertStringNotContainsString('<option value="Warm Lead">', $leadsHtml);

        $chatHtml = $this->get('/chat')->assertOk()->getContent();
        $this->assertStringContainsString('<option value="Negosiasi">Negosiasi</option>', $chatHtml);
        $this->assertStringContainsString('id="leadScoreSelect"', $chatHtml);
        $this->assertStringNotContainsString('<option value="Hot Lead">', $chatHtml);
        $this->assertStringNotContainsString('<option value="Warm Lead">', $chatHtml);

        $legacyChat = \App\Models\Chat::create([
            'user_id' => $owner->id,
            'client_name' => 'Lead Legacy Warm',
            'client_wa_number' => '6281234500111',
            'status' => 'Warm Lead',
            'lead_score' => 'Hot',
        ]);

        // API normalizes legacy temperature status cleanly across /api/chats, /api/chats/{id}, & /api/leads/search while keeping Temperature intact
        $chatsRes = $this->getJson('/api/chats')->assertOk();
        $fetched = collect($chatsRes->json())->firstWhere('id', $legacyChat->id);
        $this->assertEquals('New Inquiry', $fetched['status']);
        $this->assertEquals('Hot', $fetched['lead_score']);

        $singleRes = $this->getJson('/api/chats/' . $legacyChat->uuid)->assertOk();
        $this->assertEquals('New Inquiry', $singleRes->json('chat.status'));
        $this->assertEquals('Hot', $singleRes->json('chat.lead_score'));

        $searchRes = $this->getJson('/api/leads/search?q=Legacy')->assertOk();
        $searched = collect($searchRes->json())->firstWhere('id', $legacyChat->id);
        $this->assertEquals('New Inquiry', $searched['status']);
        $this->assertEquals('Hot', $searched['lead_score']);

        // Editing to valid stage persists in DB; sending Hot Lead/Warm into status or stage into lead_score is normalized
        $this->postJson('/api/chats/' . $legacyChat->id . '/edit', ['status' => 'Negosiasi'])->assertOk();
        $this->assertEquals('Negosiasi', $legacyChat->fresh()->status);

        $this->postJson('/api/chats/' . $legacyChat->id . '/edit', ['status' => 'Hot Lead'])->assertOk();
        $this->assertEquals('New Inquiry', $legacyChat->fresh()->status);

        // Creating lead with mixed temperature in status or stage in lead_score normalizes both cleanly
        $addRes = $this->postJson('/api/chats', [
            'client_name' => 'Lead Baru Campur',
            'client_wa_number' => '081234500222',
            'status' => 'Warm Lead',
            'lead_score' => 'Booked',
        ])->assertOk();
        $createdLeadId = $addRes->json('chat.id');
        $this->assertDatabaseHas('chats', [
            'id' => $createdLeadId,
            'status' => 'New Inquiry',
            'lead_score' => 'Warm',
        ]);
    }

    public function test_amb08_ai_prompt_hydrates_placeholders_and_includes_official_packages(): void
    {
        $owner = User::ensurePenapictOwner();
        $owner->update([
            'name' => 'Fariz Hidayat',
            'business_name' => 'PENAPICT',
            'ai_persona_name' => 'Vira CS',
            'vendor_address' => 'Jl. Studio No. 9 Purwokerto',
            'category' => 'Fotografi & Videografi',
            'ai_prompt' => "Nama Bisnis: [Nama Bisnis/Vendor]\nHalo aku [NAMA KAMU] dari [NAMA BRAND ANDA] di [Alamat Lengkap] ([Jenis Jasa]).",
            'ai_require_data_before_price' => true,
            'ai_required_data' => null,
            'ai_custom_questions' => null,
        ]);

        \App\Models\StudioPackage::create([
            'user_id' => $owner->id,
            'name' => 'Paket Signature',
            'category' => 'Wedding',
            'price' => 9500000,
            'status' => 'aktif',
            'is_active' => true,
            'is_sample' => false,
        ]);

        // Migration hydrates stale DB template prompt and switches unconfigured leads filter to Modus Cepat
        $migration = require database_path('migrations/2026_12_20_000001_hydrate_ai_prompts_and_quick_price_mode_for_amb08.php');
        $migration->up();

        $owner->refresh();
        $this->assertFalse((bool) $owner->ai_require_data_before_price);
        $this->assertStringContainsString('PENAPICT', (string) $owner->ai_prompt);
        $this->assertStringContainsString('Vira CS', (string) $owner->ai_prompt);
        $this->assertStringNotContainsString('[Nama Bisnis/Vendor]', (string) $owner->ai_prompt);
        $this->assertStringNotContainsString('[NAMA KAMU]', (string) $owner->ai_prompt);

        $this->actingAs($owner);

        // Saving custom template with owner personal name & placeholders via Knowledge Base persists hydrated value
        $this->postJson('/knowledge/save-ai-prompt', [
            'ai_personality_type' => 'casual',
            'ai_prompt' => 'Halo, aku Fariz Hidayat alias [NAMA KAMU] dari [Nama Bisnis/Vendor] ([Jenis Jasa]) di [Alamat Lengkap].',
        ])->assertOk()->assertJson(['success' => true]);

        $owner->refresh();
        $this->assertStringNotContainsString('Fariz Hidayat', (string) $owner->ai_prompt);
        $this->assertStringNotContainsString('[NAMA KAMU]', (string) $owner->ai_prompt);
        $this->assertStringNotContainsString('[Nama Bisnis/Vendor]', (string) $owner->ai_prompt);
        $this->assertStringContainsString('Vira CS', (string) $owner->ai_prompt);

        $kbHtml = $this->get('/knowledge')->assertOk()->getContent();
        $this->assertStringContainsString('Vira CS', $kbHtml);
        $this->assertStringContainsString('Jl. Studio No. 9 Purwokerto', $kbHtml);
        $this->assertStringContainsString('Fotografi &amp; Videografi', $kbHtml);
        $this->assertStringContainsString('Daftar Paket Resmi Terhubung ke AI (Database)', $kbHtml);
        $this->assertStringContainsString('Paket Signature', $kbHtml);
        $this->assertStringContainsString('Rp 9.500.000', $kbHtml);
        $this->assertStringNotContainsString('[Nama Bisnis/Vendor]', $kbHtml);
        $this->assertStringNotContainsString('[NAMA KAMU]', $kbHtml);
        $this->assertStringNotContainsString('[NAMA BRAND ANDA]', $kbHtml);
        $this->assertStringNotContainsString('[Nama AI]', $kbHtml);
        $this->assertStringNotContainsString('[Nama Brand/Perusahaan]', $kbHtml);

        $systemPrompt = \App\Services\AiBrainService::buildSystemPrompt($owner, 'Sinta', 'Kak harga paket berapa?');
        $this->assertStringContainsString('Vira CS', $systemPrompt);
        $this->assertStringContainsString('PENAPICT', $systemPrompt);
        $this->assertStringContainsString('Paket Signature: Rp 9.500.000', $systemPrompt);
        $this->assertStringContainsString('LANGSUNG sebutkan nama paket resmi beserta angka harga Rupiah', $systemPrompt);
        $this->assertStringNotContainsString('Fariz Hidayat', $systemPrompt);
        $this->assertStringNotContainsString('[Link Price List belum diisi]', $systemPrompt);
        $this->assertStringNotContainsString('[Nama Bisnis/Vendor]', $systemPrompt);
        $this->assertStringNotContainsString('[NAMA KAMU]', $systemPrompt);
        $this->assertStringNotContainsString('[NAMA BRAND ANDA]', $systemPrompt);

        // Even if Filter Leads is intentionally enabled, AI can still quote official DB prices rather than withholding numbers
        $owner->update(['ai_require_data_before_price' => true]);
        $filteredPrompt = \App\Services\AiBrainService::buildSystemPrompt($owner->fresh(), 'Sinta', 'Harga paketnya berapa?');
        $this->assertStringContainsString('JANGAN hanya meminta data diri tanpa angka', $filteredPrompt);
    }

    public function test_sec09_and_sec04_policies_uuids_non_json_403_and_hris_no_browser_employee_id(): void
    {
        $owner = User::ensurePenapictOwner();

        // 1. SEC-09: Verify migration activates 2FA on existing penapict@gmail.com Owner row in DB
        $owner->two_factor_enabled = false;
        $owner->save();
        $migration = require database_path('migrations/2026_12_19_000001_enable_owner_2fa_and_add_public_uuids.php');
        $migration->up();
        $this->assertTrue((bool) $owner->fresh()->two_factor_enabled);

        // 2. SEC-09: Server RBAC returns 403 even on plain browser request (without Accept: application/json)
        $cs = User::create([
            'name' => 'CS Audit',
            'email' => 'cs.audit18@penapict.my.id',
            'password' => bcrypt('SecretCS123!'),
            'role' => 'admin_cs',
            'owner_id' => $owner->id,
            'email_verified_at' => now(),
        ]);
        $this->actingAs($cs);
        $this->get('/api/finance/analytics')->assertStatus(403);
        $this->post('/settings/business-profile', ['dp_percentage' => 50])->assertStatus(403);
        $this->post('/knowledge/save-ai-prompt', ['ai_prompt' => 'hack'])->assertStatus(403);

        // 3. SEC-04: Verify Laravel Policies are registered cleanly for tenant-owned models
        $this->assertInstanceOf(\App\Policies\BookingPolicy::class, \Illuminate\Support\Facades\Gate::getPolicyFor(Booking::class));
        $this->assertInstanceOf(\App\Policies\HrisPayrollPolicy::class, \Illuminate\Support\Facades\Gate::getPolicyFor(\App\Models\HrisPayroll::class));
        $this->assertInstanceOf(\App\Policies\TenantOwnedPolicy::class, \Illuminate\Support\Facades\Gate::getPolicyFor(\App\Models\StockItem::class));
        $this->assertInstanceOf(\App\Policies\TenantOwnedPolicy::class, \Illuminate\Support\Facades\Gate::getPolicyFor(Quotation::class));

        // 4. SEC-04: UUIDs auto-populate on models & work in API URLs while rejecting cross-vendor access (404)
        $vendorB = User::create([
            'name' => 'Vendor B',
            'business_name' => 'VENDOR B',
            'email' => 'vendorb.uuid@studio.test',
            'password' => bcrypt('SecretB123!'),
            'role' => 'owner',
            'email_verified_at' => now(),
        ]);
        $bookingA = Booking::create([
            'user_id' => $owner->id,
            'client_name' => 'Klien UUID A',
            'event_date' => '2026-12-30',
            'package_name' => 'Paket UUID',
            'package_price' => 5000000,
        ]);
        $bookingB = Booking::create([
            'user_id' => $vendorB->id,
            'client_name' => 'Klien UUID B',
            'event_date' => '2026-12-30',
            'package_name' => 'Paket UUID B',
            'package_price' => 6000000,
        ]);
        $stockB = \App\Models\StockItem::create([
            'user_id' => $vendorB->id,
            'code' => 'STK-U1',
            'name' => 'Stock B UUID',
            'category' => 'Album',
            'stock_system' => 5,
            'unit' => 'unit',
            'price' => 100000,
        ]);
        $stockA = \App\Models\StockItem::create([
            'user_id' => $owner->id,
            'code' => 'STK-A1',
            'name' => 'Stock A UUID',
            'category' => 'Album',
            'stock_system' => 5,
            'unit' => 'unit',
            'price' => 100000,
        ]);
        $expB = \App\Models\FinancialExpense::create([
            'user_id' => $vendorB->id,
            'name' => 'Exp B',
            'category' => 'Operasional',
            'amount' => 50000,
            'date' => '2026-12-15',
        ]);
        $empB = \App\Models\HrisEmployee::create([
            'user_id' => $vendorB->id,
            'employee_code' => 'EMP-UB1',
            'name' => 'Emp B',
            'email' => 'empb.uuid@studio.test',
            'status' => 'active',
        ]);
        $payB = \App\Models\HrisPayroll::create([
            'user_id' => $vendorB->id,
            'employee_id' => $empB->id,
            'period_month' => '2026-12',
            'net_salary' => 4000000,
            'status' => 'paid',
        ]);

        $this->assertTrue(Str::isUuid((string) $bookingA->uuid));
        $this->assertTrue(Str::isUuid((string) $stockA->uuid));
        $this->assertTrue(Str::isUuid((string) $stockB->uuid));
        $this->assertTrue(Str::isUuid((string) $expB->uuid));
        $this->assertTrue(Str::isUuid((string) $payB->uuid));

        // Vendor A trying Vendor B's UUIDs gets 404
        $this->actingAs($owner);
        $this->deleteJson('/api/bookings/' . $bookingB->uuid)->assertStatus(404);
        $this->postJson('/api/stock/items/' . $stockB->uuid, ['name' => 'Hijack'])->assertStatus(404);
        $this->deleteJson('/api/stock/items/' . $stockB->uuid)->assertStatus(404);
        $this->deleteJson('/api/finance/expenses/' . $expB->uuid)->assertStatus(404);
        $this->get('/hris/payslip/' . $payB->uuid . '/print')->assertStatus(404);

        // Vendor A deleting own resources by UUID works (200)
        $this->deleteJson('/api/stock/items/' . $stockA->uuid)->assertOk();
        $this->deleteJson('/api/bookings/' . $bookingA->uuid)->assertOk();

        // 5. SEC-04: POST /api/bookings syncs new lead in chats with valid UUID and handles unmigrated column safely
        $bookRes = $this->postJson('/api/bookings', [
            'client_name' => 'Mempelai Baru Postgres',
            'client_wa_number' => '6285878067644',
            'event_date' => '2026-12-20',
            'package_name' => 'Paket Gold',
            'package_price' => 5000000,
        ])->assertOk()->assertJson(['success' => true]);
        $createdLead = \App\Models\Chat::where('user_id', $owner->id)
            ->where('client_wa_number', '6285878067644')
            ->first();
        $this->assertNotNull($createdLead);
        $this->assertTrue(Str::isUuid((string) $createdLead->uuid));

        // 6. SEC-04: HRIS submitLeave & submitOvertime no longer transmit employee_id from browser
        $hrisHtml = $this->get('/hris')->assertOk()->getContent();
        $this->assertStringNotContainsString("employee_id: state.employee.id", $hrisHtml);
        $this->assertStringContainsString("active.uuid || active.id", $hrisHtml);
    }

    public function test_sec09_2fa_mandatory_for_all_roles_web_and_hris(): void
    {
        $owner = User::ensurePenapictOwner();
        $this->assertTrue((bool) $owner->two_factor_enabled);

        // Create all workspace roles + active team memberships + HRIS employee
        $teamConfigs = [
            ['email' => 'cs-2fa@penapict.my.id', 'name' => 'CS 2FA', 'user_role' => 'admin_cs', 'member_role' => 'Admin CS', 'expected_redirect' => '/dashboard'],
            ['email' => 'prod-2fa@penapict.my.id', 'name' => 'Produksi 2FA', 'user_role' => 'production', 'member_role' => 'Divisi Produksi', 'expected_redirect' => '/stock'],
            ['email' => 'fin-2fa@penapict.my.id', 'name' => 'Finance 2FA', 'user_role' => 'finance', 'member_role' => 'Finance & Accounting', 'expected_redirect' => '/dashboard'],
        ];

        $roleUsers = [];
        foreach ($teamConfigs as $cfg) {
            \App\Models\TeamMember::create([
                'user_id' => $owner->id,
                'name' => $cfg['name'],
                'email' => $cfg['email'],
                'role' => $cfg['member_role'],
                'status' => 'active',
                'joined_at' => now(),
            ]);

            $u = User::create([
                'name' => $cfg['name'],
                'email' => $cfg['email'],
                'password' => \Illuminate\Support\Facades\Hash::make('SecretRole123!'),
                'role' => $cfg['user_role'],
                'owner_id' => $owner->id,
                'business_name' => 'PENAPICT',
                'two_factor_enabled' => true,
                'email_verified_at' => now(),
            ]);
            $roleUsers[$cfg['user_role']] = ['user' => $u, 'expected_redirect' => $cfg['expected_redirect']];
        }

        // Create HRIS employee via Owner API (must inherit 2FA enabled)
        $this->actingAs($owner);
        $this->postJson('/api/hris/admin/employees', [
            'employee_code' => 'EMP-2FA',
            'name' => 'Karyawan 2FA',
            'email' => 'karyawan-2fa@penapict.my.id',
            'password' => 'SecretRole123!',
            'division' => 'Fotografer',
            'position' => 'Fotografer',
            'role' => 'EMPLOYEE',
            'status' => 'active',
        ])->assertOk();
        $karyawan = User::where('email', 'karyawan-2fa@penapict.my.id')->firstOrFail();
        $this->assertTrue((bool) $karyawan->two_factor_enabled);
        auth()->logout();
        session()->invalidate();

        // 1. Every web role (owner, admin_cs, production, finance) MUST stop at /2fa/verify and cannot bypass /hris or /dashboard
        $webCases = [
            ['email' => User::OWNER_EMAIL, 'password' => User::DEFAULT_OWNER_PASSWORD, 'user' => $owner, 'redirect' => '/dashboard'],
            ['email' => 'cs-2fa@penapict.my.id', 'password' => 'SecretRole123!', 'user' => $roleUsers['admin_cs']['user'], 'redirect' => '/dashboard'],
            ['email' => 'prod-2fa@penapict.my.id', 'password' => 'SecretRole123!', 'user' => $roleUsers['production']['user'], 'redirect' => '/stock'],
            ['email' => 'fin-2fa@penapict.my.id', 'password' => 'SecretRole123!', 'user' => $roleUsers['finance']['user'], 'redirect' => '/dashboard'],
        ];

        foreach ($webCases as $case) {
            $loginRes = $this->post('/login', [
                'email' => $case['email'],
                'password' => $case['password'],
            ]);
            $loginRes->assertRedirect('/2fa/verify');

            // Pending 2FA blocks both Web Console AND HRIS
            $this->get('/dashboard')->assertRedirect('/2fa/verify');
            $this->get('/hris')->assertRedirect('/2fa/verify');
            $this->getJson('/api/hris/initial-data')->assertStatus(401)->assertJson(['two_factor_required' => true]);

            // Set known 6-digit OTP and verify
            $u = $case['user']->fresh();
            $this->assertNotNull($u->two_factor_code);
            $u->two_factor_code = \Illuminate\Support\Facades\Hash::make('123456');
            $u->two_factor_expires_at = now()->addMinutes(10);
            $u->save();
            app('auth')->forgetGuards();

            $this->from('/2fa/verify')->post('/2fa/verify', ['code' => '999999'])
                ->assertRedirect('/2fa/verify')
                ->assertSessionHasErrors('code');

            $this->from('/2fa/verify')->post('/2fa/verify', ['code' => '123456'])
                ->assertRedirect($case['redirect']);

            // Verify RBAC remains enforced for Admin CS after 2FA completes
            if ($u->role === 'admin_cs') {
                $this->getJson('/api/finance/analytics')->assertStatus(403);
            }

            $this->get('/logout')->assertRedirect('/');
        }

        // 2. HRIS JSON login for Karyawan MUST return two_factor_required=true and redirect back to /hris after OTP
        $hrisLogin = $this->postJson('/login', [
            'email' => 'karyawan-2fa@penapict.my.id',
            'password' => 'SecretRole123!',
            'source' => 'hris',
        ]);
        $hrisLogin->assertOk()->assertJson([
            'success' => true,
            'two_factor_required' => true,
            'redirect' => '/2fa/verify',
        ]);

        // Unverified pending-2FA session is blocked from HRIS page and HRIS API
        $this->get('/hris')->assertRedirect('/2fa/verify');
        $this->getJson('/api/hris/initial-data')->assertStatus(401)->assertJson(['two_factor_required' => true]);

        // Enter valid 6-digit OTP -> unlocks HRIS
        $karyawan->refresh();
        $karyawan->two_factor_code = \Illuminate\Support\Facades\Hash::make('778899');
        $karyawan->two_factor_expires_at = now()->addMinutes(10);
        $karyawan->save();
        app('auth')->forgetGuards();

        $this->from('/2fa/verify')->post('/2fa/verify', ['code' => '778899'])
            ->assertRedirect('/hris');
        $this->getJson('/api/hris/initial-data')->assertOk()->assertJson(['is_logged_in' => true]);

        // 3. Verify 2026_12_15_000001 (PostgreSQL havingRaw fix) & 2026_12_19_000002 (all-role 2FA backfill) run cleanly
        $mQuot = require database_path('migrations/2026_12_15_000001_add_unique_user_q_no_index_to_quotations_table.php');
        $mQuot->up();
        $owner->update(['two_factor_enabled' => false]);
        $karyawan->update(['two_factor_enabled' => false]);
        $m2fa = require database_path('migrations/2026_12_19_000002_enable_2fa_all_roles.php');
        $m2fa->up();
        $this->assertTrue((bool) $owner->fresh()->two_factor_enabled);
        $this->assertTrue((bool) $karyawan->fresh()->two_factor_enabled);
    }

    public function test_sec04_no_user_id_leak_and_full_cross_vendor_isolation_across_endpoints(): void
    {
        $vendorA = User::ensurePenapictOwner();
        $vendorB = User::create([
            'name' => 'Vendor B Audit',
            'business_name' => 'VENDOR B AUDIT',
            'email' => 'vendorb.sec04@studio.test',
            'password' => bcrypt('SecretB123!'),
            'role' => 'owner',
            'two_factor_enabled' => true,
            'email_verified_at' => now(),
        ]);

        // Seed Vendor A & Vendor B resources
        $bookingA = Booking::create([
            'user_id' => $vendorA->id,
            'client_name' => 'Klien A Sec04',
            'event_date' => '2026-12-30',
            'package_name' => 'Gold A',
            'package_price' => 5000000,
            'dp_required' => 1000000,
            'payment_status' => 'Menunggu DP',
        ]);
        $bookingB = Booking::create([
            'user_id' => $vendorB->id,
            'client_name' => 'Klien B Sec04',
            'event_date' => '2026-12-30',
            'package_name' => 'Gold B',
            'package_price' => 8000000,
            'dp_required' => 2000000,
            'payment_status' => 'Menunggu DP',
        ]);

        $stockA = \App\Models\StockItem::create([
            'user_id' => $vendorA->id,
            'code' => 'STK-SA1',
            'name' => 'Kamera A',
            'category' => 'Kamera',
            'stock_system' => 3,
            'unit' => 'unit',
            'price' => 15000000,
        ]);
        $pkgA = \App\Models\StudioPackage::create([
            'user_id' => $vendorA->id,
            'name' => 'Paket Resmi A',
            'category' => 'Wedding',
            'price' => 5000000,
            'status' => 'aktif',
        ]);
        $pkgB = \App\Models\StudioPackage::create([
            'user_id' => $vendorB->id,
            'name' => 'Paket Resmi B',
            'category' => 'Wedding',
            'price' => 7000000,
            'status' => 'aktif',
        ]);
        $addonB = \App\Models\StudioAddon::create([
            'user_id' => $vendorB->id,
            'name' => 'Addon B',
            'category' => 'Cetak',
            'price' => 500000,
        ]);
        $invPkgB = \App\Models\InvoicePackage::create([
            'user_id' => $vendorB->id,
            'name' => 'Inv Pkg B',
            'price' => 3000000,
            'discount' => 0,
        ]);
        $invB = \App\Models\Invoice::create([
            'user_id' => $vendorB->id,
            'invoice_number' => 'INV-VB-001',
            'client_name' => 'Client B Inv',
            'grand_total' => 4000000,
            'payment_status' => 'Belum Dibayar',
        ]);
        $chatB = \App\Models\Chat::create([
            'user_id' => $vendorB->id,
            'client_name' => 'Lead B Secret',
            'client_wa_number' => '628123000999',
            'status' => 'New Inquiry',
        ]);
        $empA = \App\Models\HrisEmployee::create([
            'user_id' => $vendorA->id,
            'employee_code' => 'EMP-VA1',
            'name' => 'Kru A',
            'email' => 'krua@penapict.my.id',
            'status' => 'active',
        ]);
        $empB = \App\Models\HrisEmployee::create([
            'user_id' => $vendorB->id,
            'employee_code' => 'EMP-VB1',
            'name' => 'Kru B Secret',
            'email' => 'krub@studio.test',
            'status' => 'active',
        ]);
        $leaveB = \App\Models\HrisLeave::create([
            'user_id' => $vendorB->id,
            'employee_id' => $empB->id,
            'type' => 'Cuti Tahunan',
            'start_date' => '2026-12-25',
            'end_date' => '2026-12-25',
            'total_days' => 1,
            'reason' => 'Cuti acara keluarga',
            'status' => 'pending',
        ]);
        $evalB = \App\Models\OfficeWorkEvaluation::create([
            'user_id' => $vendorB->id,
            'booking_id' => $bookingB->id,
            'editor_name' => 'Editor B',
            'quality_score' => 5,
        ]);

        // 1. Verify API responses expose UUIDs and NEVER serialize sequential user_id
        $this->actingAs($vendorA);
        $bookingsJson = $this->getJson('/api/bookings')->assertOk()->json();
        $firstBooking = collect($bookingsJson)->firstWhere('uuid', $bookingA->uuid);
        $this->assertNotNull($firstBooking);
        $this->assertArrayNotHasKey('user_id', $firstBooking);

        $stockJson = $this->getJson('/api/stock/items')->assertOk()->json('data');
        $firstStock = collect($stockJson)->firstWhere('uuid', $stockA->uuid);
        $this->assertNotNull($firstStock);
        $this->assertArrayNotHasKey('user_id', $firstStock);

        $pkgJson = $this->getJson('/api/finance/packages')->assertOk()->json('data');
        $firstPkg = collect($pkgJson)->firstWhere('uuid', $pkgA->uuid);
        $this->assertNotNull($firstPkg);
        $this->assertArrayNotHasKey('user_id', $firstPkg);

        // SEC-04: /api/activities must NOT leak user_id in JSON response
        \App\Services\StudioHelper::logActivity($vendorA->id, 'test_audit', 'Audit Log', 'Cek tanpa user_id', 'fa-bolt', 'blue', null, null, $vendorA->name);
        $activitiesJson = $this->getJson('/api/activities')->assertOk()->json();
        $this->assertNotEmpty($activitiesJson);
        foreach ($activitiesJson as $actRow) {
            $this->assertArrayNotHasKey('user_id', $actRow);
        }

        // 2. Vendor A requesting Vendor B data by BOTH sequential ID and UUID MUST return 403/404 and leave Vendor B untouched
        $this->postJson('/api/bookings/' . $bookingB->id . '/verify-dp', ['amount' => 1000000])->assertStatus(404);
        $this->postJson('/api/bookings/' . $bookingB->uuid . '/verify-dp', ['amount' => 1000000])->assertStatus(404);
        $this->postJson('/api/finance/operations/settle-payment/' . $bookingB->uuid)->assertStatus(404);
        $this->deleteJson('/api/bookings/packages/' . $pkgB->id)->assertStatus(404);
        $this->deleteJson('/api/bookings/packages/' . $pkgB->uuid)->assertStatus(404);
        $this->deleteJson('/api/finance/packages/' . $pkgB->uuid)->assertStatus(404);
        $this->deleteJson('/api/finance/addons/' . $addonB->uuid)->assertStatus(404);
        $this->deleteJson('/api/finance/employees/' . $empB->uuid)->assertStatus(404);
        $this->deleteJson('/api/invoices/packages/' . $invPkgB->uuid)->assertStatus(404);
        $this->postJson('/api/invoices/' . $invB->id . '/mark-paid')->assertStatus(404);
        $this->postJson('/api/invoices/' . $invB->id . '/duplicate')->assertStatus(404);
        $this->getJson('/api/chats/' . $chatB->uuid)->assertStatus(404);
        $this->deleteJson('/api/chats/' . $chatB->uuid)->assertStatus(404);
        $this->deleteJson('/api/office-evaluations/' . $evalB->uuid)->assertStatus(404);
        $this->postJson('/api/office-evaluations', ['booking_id' => $bookingB->uuid, 'editor_name' => 'Hack'])->assertStatus(404);
        $this->postJson('/api/hris/switch-employee', ['employee_uuid' => $empB->uuid])->assertStatus(404);
        $this->postJson('/api/hris/admin/payroll/save', ['employee_uuid' => $empB->uuid, 'period_month' => '2026-12', 'base_salary' => 999])->assertStatus(404);
        $this->postJson('/api/hris/admin/leaves/' . $leaveB->uuid . '/action', ['action' => 'approved'])->assertStatus(404);

        $this->assertDatabaseHas('bookings', ['id' => $bookingB->id, 'payment_status' => 'Menunggu DP']);
        $this->assertDatabaseHas('studio_packages', ['id' => $pkgB->id]);
        $this->assertDatabaseHas('studio_addons', ['id' => $addonB->id]);
        $this->assertDatabaseHas('invoice_packages', ['id' => $invPkgB->id]);
        $this->assertDatabaseHas('hris_leaves', ['id' => $leaveB->id, 'status' => 'pending']);

        // 3. Vendor A operating on OWN records using UUID succeeds cleanly (200)
        $this->postJson('/api/bookings/' . $bookingA->uuid . '/verify-dp', ['amount' => 1000000])->assertOk();
        $this->postJson('/api/hris/switch-employee', ['employee_uuid' => $empA->uuid])->assertOk();
        $this->postJson('/api/hris/admin/payroll/save', [
            'employee_uuid' => $empA->uuid,
            'period_month' => '2026-12',
            'base_salary' => 4500000,
        ])->assertOk();
        $this->assertDatabaseHas('system_activities', [
            'user_id' => $vendorA->id,
            'type' => 'payroll_published',
        ]);
    }

    public function test_rt24_quotation_dates_never_shift_backward_on_repeated_saves(): void
    {
        $owner = User::ensurePenapictOwner();
        $this->actingAs($owner);

        // 1. Create quotation with exact dates 2027-05-15 & 2026-12-31
        $createRes = $this->postJson('/api/quotations', [
            'client' => 'Client RT24 Tanggal',
            'phone' => '081234560024',
            'event_date' => '2027-05-15',
            'valid_until' => '2026-12-31',
            'status' => 'Draft',
            'grandTotal' => 7500000,
            'items' => [['name' => 'Paket Gold', 'qty' => 1, 'harga' => 7500000]],
        ])->assertOk();

        $qId = $createRes->json('id');
        $this->assertSame('2027-05-15', $createRes->json('event_date'));
        $this->assertSame('2026-12-31', $createRes->json('valid_until'));

        // 2. Fetch list and re-save 3 times with unchanged dates (simulating repeated Edit -> Save cycles)
        for ($i = 1; $i <= 3; $i++) {
            $list = $this->getJson('/api/quotations')->assertOk()->json();
            $fetched = collect($list)->firstWhere('id', $qId);
            $this->assertNotNull($fetched);
            $this->assertSame('2027-05-15', $fetched['event_date']);
            $this->assertSame('2026-12-31', $fetched['valid_until']);

            $resave = $this->postJson('/api/quotations', [
                'id' => $qId,
                'client' => 'Client RT24 Tanggal',
                'phone' => '081234560024',
                'event_date' => $fetched['event_date'],
                'valid_until' => $fetched['valid_until'],
                'status' => 'Draft',
                'grandTotal' => 7500000 + ($i * 500000),
                'items' => [['name' => 'Paket Gold', 'qty' => 1, 'harga' => 7500000 + ($i * 500000)]],
            ])->assertOk();

            $this->assertSame('2027-05-15', $resave->json('event_date'));
            $this->assertSame('2026-12-31', $resave->json('valid_until'));
        }

        // 3. Frontend quotation.js uses timezone-safe extractor & formatter without UTC shift
        $qJs = File::get(public_path('js/quotation.js'));
        $this->assertStringContainsString('extractQuotationDateYmd(q.event_date)', $qJs);
        $this->assertStringContainsString('extractQuotationDateYmd(q.valid_until)', $qJs);
        $this->assertStringContainsString('formatIndonesianDate(q.event_date)', $qJs);
        $this->assertStringNotContainsString('new Date(q.event_date)', $qJs);
        $this->assertStringNotContainsString('new Date(q.valid_until)', $qJs);
    }

    public function test_rt25_ai_prompt_and_output_block_invented_packages_and_handover_to_admin(): void
    {
        $owner = User::ensurePenapictOwner();
        $owner->webhook_secret = 'rt25-secret-token';
        $owner->dp_percentage = 20;
        $owner->ai_prompt = null;
        $owner->save();

        // 1. Default prompts contain zero sample package names/prices and require official-only + empty handover rule
        foreach (['casual', 'friendly', 'jaksel'] as $type) {
            $tpl = \App\Services\AiBrainService::getDefaultPrompt($type);
            $this->assertStringNotContainsString('Paket Silver', $tpl);
            $this->assertStringNotContainsString('Paket Gold', $tpl);
            $this->assertStringNotContainsString('8.000.000', $tpl);
            $this->assertStringContainsString('Untuk daftar paket, admin kami akan mengirimkannya.', $tpl);
        }

        // 2. When packages, Knowledge Base, and FAQs are all empty, system prompt explicitly forbids hallucination
        $promptEmpty = \App\Services\AiBrainService::buildSystemPrompt($owner, 'Dinda', 'paket apa saja yang tersedia?');
        $this->assertStringContainsString('KOSONG', $promptEmpty);
        $this->assertStringContainsString('Untuk daftar paket, admin kami akan mengirimkannya.', $promptEmpty);

        // 3. Programmatic check holds fabricated Rupiah/package reply and hands over to admin
        $blockedEmpty = \App\Services\AiBrainService::validateAndGroundReply(
            $owner,
            "Halo Kak! Berikut pilihan paket kami:\n• Paket Silver Rp 8.000.000\n• Paket Gold Rp 12 juta"
        );
        $this->assertTrue($blockedEmpty['handover_to_admin']);
        $this->assertTrue($blockedEmpty['blocked_unverified_price']);
        $this->assertStringContainsString('Untuk daftar paket, admin kami akan mengirimkannya', $blockedEmpty['reply']);
        $this->assertStringNotContainsString('8.000.000', $blockedEmpty['reply']);
        $this->assertStringNotContainsString('Paket Silver', $blockedEmpty['reply']);

        // 4. End-to-end Simulator + Webhook with mocked Groq returning hallucinated package/price -> held & handed over to admin
        $prevGroq = env('GROQ_API_KEY');
        putenv('GROQ_API_KEY=rt25-fake-groq-key');
        $_ENV['GROQ_API_KEY'] = 'rt25-fake-groq-key';
        \Illuminate\Support\Facades\Http::fake([
            'api.groq.com/*' => \Illuminate\Support\Facades\Http::response([
                'choices' => [[
                    'message' => [
                        'content' => "Halo Kak! Tersedia Paket Silver Rp 8.000.000 dan Paket Gold dengan 2 fotografer ya Kak.",
                    ],
                ]],
            ], 200),
            'api.fonnte.com/*' => \Illuminate\Support\Facades\Http::response(['status' => true], 200),
        ]);

        try {
            $this->actingAs($owner);
            $simRes = $this->postJson('/api/simulator/chat', [
                'message' => 'paket apa saja yang tersedia?',
            ])->assertOk()->json();
            $this->assertTrue((bool) ($simRes['handover_to_admin'] ?? false));
            $this->assertTrue((bool) ($simRes['blocked_unverified_price'] ?? false));
            $this->assertStringContainsString('Untuk daftar paket, admin kami akan mengirimkannya', (string) ($simRes['reply'] ?? ''));
            $this->assertStringNotContainsString('Paket Silver', (string) ($simRes['reply'] ?? ''));
            $this->assertStringNotContainsString('8.000.000', (string) ($simRes['reply'] ?? ''));

            // Webhook WhatsApp switches chat to human takeover (is_human_takeover = true)
            $this->postJson('/api/public/wa/rt25-secret-token', [
                'sender' => '6281234567899',
                'name' => 'Calon Klien RT25',
                'message' => 'paket apa saja yang tersedia?',
            ])->assertOk();

            $waChat = \App\Models\Chat::where('user_id', $owner->id)
                ->where('client_wa_number', '6281234567899')
                ->firstOrFail();
            $this->assertTrue((bool) $waChat->is_human_takeover);
            $lastAiMsg = \App\Models\Message::where('chat_id', $waChat->id)->where('sender', 'ai')->latest('id')->firstOrFail();
            $this->assertStringContainsString('Untuk daftar paket, admin kami akan mengirimkannya', $lastAiMsg->message);
            $this->assertStringNotContainsString('8.000.000', $lastAiMsg->message);
        } finally {
            if ($prevGroq === false || $prevGroq === null || $prevGroq === '') {
                putenv('GROQ_API_KEY');
                unset($_ENV['GROQ_API_KEY']);
            } else {
                putenv("GROQ_API_KEY={$prevGroq}");
                $_ENV['GROQ_API_KEY'] = $prevGroq;
            }
        }

        // 5. With an official package in DB: matching price passes cleanly, mismatched Rupiah price is blocked
        \App\Models\StudioPackage::create([
            'user_id' => $owner->id,
            'name' => 'Wedding Crystal',
            'category' => 'Wedding',
            'price' => 6500000,
            'status' => 'aktif',
        ]);

        $validPass = \App\Services\AiBrainService::validateAndGroundReply(
            $owner,
            "Untuk *Wedding Crystal* harganya Rp 6.500.000 dengan DP minimal Rp 1.300.000 ya Kak."
        );
        $this->assertFalse($validPass['handover_to_admin']);
        $this->assertFalse($validPass['blocked_unverified_price']);

        $fakePrice = \App\Services\AiBrainService::validateAndGroundReply(
            $owner,
            "Untuk *Wedding Crystal* harganya Rp 9.000.000 ya Kak."
        );
        $this->assertTrue($fakePrice['handover_to_admin']);
        $this->assertTrue($fakePrice['blocked_unverified_price']);
        $this->assertContains(9000000, $fakePrice['unverified_amounts']);
    }

    public function test_rt27_master_package_crud_logs_activity_with_old_and_new_prices(): void
    {
        $owner = User::ensurePenapictOwner();
        $financeUser = User::create([
            'name' => 'Rani Finance',
            'email' => 'rani.finance.rt27@penapict.my.id',
            'password' => bcrypt('Finance123!'),
            'role' => 'finance',
            'owner_id' => $owner->id,
            'email_verified_at' => now(),
        ]);

        // 1. Finance creates a Master Paket -> logs "Paket Baru: Paket Elegant" with real actor name
        $this->actingAs($financeUser);
        $createRes = $this->postJson('/api/finance/packages', [
            'name' => 'Paket Elegant',
            'category' => 'Wedding',
            'price' => 2300000,
            'status' => 'aktif',
            'cost_cetak' => 200000,
            'cost_kru' => 300000,
        ])->assertOk()->assertJson(['success' => true])->json();

        $pkgId = $createRes['data']['id'] ?? null;
        $pkgUuid = $createRes['data']['uuid'] ?? $pkgId;
        $this->assertNotNull($pkgId);

        $createdAct = \App\Models\SystemActivity::where('user_id', $owner->id)
            ->where('type', 'package_created')
            ->latest('id')
            ->firstOrFail();
        $this->assertSame('Rani Finance', $createdAct->actor);
        $this->assertSame('Finance & Accounting', $createdAct->actor_role);
        $this->assertSame('Paket Baru: Paket Elegant', $createdAct->title);
        $this->assertStringContainsString('Rp 2.300.000', $createdAct->desc);

        // 2. Owner edits the package price (2.300.000 -> 1.300.000) -> logs old & new prices with Owner actor
        $this->actingAs($owner);
        $this->postJson('/api/finance/packages', [
            'id' => $pkgUuid,
            'name' => 'Paket Elegant',
            'category' => 'Wedding',
            'price' => 1300000,
            'status' => 'aktif',
            'cost_cetak' => 200000,
            'cost_kru' => 300000,
        ])->assertOk()->assertJson(['success' => true]);

        $updatedAct = \App\Models\SystemActivity::where('user_id', $owner->id)
            ->where('type', 'package_updated')
            ->latest('id')
            ->firstOrFail();
        $this->assertSame($owner->name, $updatedAct->actor);
        $this->assertSame('Paket Diperbarui: Paket Elegant', $updatedAct->title);
        $this->assertStringContainsString('Rp 2.300.000', $updatedAct->desc);
        $this->assertStringContainsString('Rp 1.300.000', $updatedAct->desc);

        // 3. Delete Master Paket -> logs deletion & flags earlier activities as deleted subject
        $this->deleteJson("/api/finance/packages/{$pkgUuid}")
            ->assertOk()
            ->assertJson(['success' => true]);

        $deletedAct = \App\Models\SystemActivity::where('user_id', $owner->id)
            ->where('type', 'package_deleted')
            ->latest('id')
            ->firstOrFail();
        $this->assertSame('Paket Dihapus: Paket Elegant', $deletedAct->title);
        $this->assertStringContainsString('Rp 1.300.000', $deletedAct->desc);

        $activities = $this->getJson('/api/activities')->assertOk()->json();
        $types = collect($activities)->pluck('type')->all();
        $this->assertContains('package_created', $types);
        $this->assertContains('package_updated', $types);
        $this->assertContains('package_deleted', $types);

        $createdInFeed = collect($activities)->firstWhere('id', $createdAct->id);
        $this->assertTrue((bool) ($createdInFeed['is_deleted_subject'] ?? false));

        // 4. Booking & Invoice package save/update/delete routes also log via StudioHelper::logActivity
        $cs = User::create([
            'name' => 'Dina CS',
            'email' => 'dina.cs.rt27@penapict.my.id',
            'password' => bcrypt('CsPass123!'),
            'role' => 'admin_cs',
            'owner_id' => $owner->id,
            'email_verified_at' => now(),
        ]);
        $this->actingAs($cs);
        $bkPkgCreate = $this->postJson('/api/bookings/packages', [
            'name' => 'Paket Intimate',
            'price' => 3500000,
        ])->assertOk()->json();
        $this->postJson('/api/bookings/packages', [
            'name' => 'Paket Intimate',
            'price' => 3900000,
        ])->assertOk();

        $bkUpdateAct = \App\Models\SystemActivity::where('user_id', $owner->id)
            ->where('type', 'package_updated')
            ->latest('id')
            ->firstOrFail();
        $this->assertSame('Dina CS', $bkUpdateAct->actor);
        $this->assertStringContainsString('Rp 3.500.000', $bkUpdateAct->desc);
        $this->assertStringContainsString('Rp 3.900.000', $bkUpdateAct->desc);

        $this->deleteJson('/api/bookings/packages/' . ($bkPkgCreate['data']['uuid'] ?? $bkPkgCreate['data']['id']))
            ->assertOk();

        $this->actingAs($financeUser);
        $this->postJson('/api/invoices/save-package', [
            'name' => 'Paket Prewed Outdoor',
            'price' => 4500000,
            'discount' => 0,
        ])->assertOk();
        $invPkg = \App\Models\InvoicePackage::where('user_id', $owner->id)
            ->where('name', 'Paket Prewed Outdoor')
            ->firstOrFail();
        $this->postJson('/api/invoices/save-package', [
            'name' => 'Paket Prewed Outdoor',
            'price' => 5000000,
            'discount' => 0,
        ])->assertOk();

        $invUpdateAct = \App\Models\SystemActivity::where('user_id', $owner->id)
            ->where('type', 'package_updated')
            ->latest('id')
            ->firstOrFail();
        $this->assertStringContainsString('Rp 4.500.000', $invUpdateAct->desc);
        $this->assertStringContainsString('Rp 5.000.000', $invUpdateAct->desc);

        $this->deleteJson('/api/invoices/packages/' . ($invPkg->uuid ?? $invPkg->id))
            ->assertOk();

        // /activity view includes Master Paket filter pill
        $this->actingAs($owner);
        $this->get('/activity')->assertOk()->assertSee('Master Paket');
    }

    public function test_rt29_remember_me_and_first_request_require_2fa_before_quotations(): void
    {
        $owner = User::ensurePenapictOwner();
        $owner->update(['two_factor_enabled' => true]);
        \Illuminate\Support\Facades\Mail::fake();

        $recallerName = \Illuminate\Support\Facades\Auth::guard('web')->getRecallerName();

        // 1. Password login before 2FA OTP MUST NOT issue remember-me cookie or allow /quotations
        $loginRes = $this->post('/login', [
            'email' => User::OWNER_EMAIL,
            'password' => User::DEFAULT_OWNER_PASSWORD,
        ]);
        $loginRes->assertRedirect('/2fa/verify');
        $loginRes->assertCookieMissing($recallerName);

        $this->get('/quotations')->assertRedirect('/2fa/verify');
        $this->getJson('/api/quotations')->assertStatus(401);

        // 2. Verify OTP -> issues remember-me cookie and unlocks /quotations with no-store cache headers
        $owner->refresh();
        $owner->two_factor_code = \Illuminate\Support\Facades\Hash::make('246810');
        $owner->two_factor_expires_at = now()->addMinutes(10);
        $owner->save();
        app('auth')->forgetGuards();

        $verifyRes = $this->from('/2fa/verify')->post('/2fa/verify', ['code' => '246810']);
        $verifyRes->assertRedirect('/dashboard');
        $verifyRes->assertCookie($recallerName);
        $encryptedRecaller = $verifyRes->getCookie($recallerName, false)?->getValue();
        $this->assertNotEmpty($encryptedRecaller);

        $quotOk = $this->get('/quotations')->assertOk();
        $this->assertStringContainsString('no-store', strtolower((string) $quotOk->headers->get('Cache-Control')));

        // 3. RT-29 exact scenario: delete session (logout guard state & invalidate session cookie) leaving ONLY remember-me cookie
        app('auth')->forgetGuards();
        session()->flush();
        session()->invalidate();
        cache()->forget('2fa-remember-otp:' . $owner->id);

        // First request to /quotations with remember-me cookie MUST redirect immediately to /2fa/verify (never 200 OK)
        $firstReq = $this->withUnencryptedCookie($recallerName, (string) $encryptedRecaller)->get('/quotations');
        $firstReq->assertRedirect('/2fa/verify');

        // Second request to /quotations and /api/quotations BEFORE OTP MUST still remain blocked
        $this->get('/quotations')->assertRedirect('/2fa/verify');
        $this->getJson('/api/quotations')->assertStatus(401)->assertJson(['two_factor_required' => true]);
        $this->get('/2fa/verify')->assertOk();

        // New OTP was generated & persisted to DB for that remember-me session
        $owner->refresh();
        $this->assertNotNull($owner->two_factor_code);
        $owner->two_factor_code = \Illuminate\Support\Facades\Hash::make('112233');
        $owner->two_factor_expires_at = now()->addMinutes(10);
        $owner->save();
        app('auth')->forgetGuards();

        $this->from('/2fa/verify')->post('/2fa/verify', ['code' => '112233'])->assertRedirect('/dashboard');
        $this->get('/quotations')->assertOk();

        // 4. Verify remember-me on /hris also redirects immediately to /2fa/verify on first request
        app('auth')->forgetGuards();
        session()->flush();
        session()->invalidate();
        cache()->forget('2fa-remember-otp:' . $owner->id);

        $hrisFirstReq = $this->withUnencryptedCookie($recallerName, (string) $encryptedRecaller)->get('/hris');
        $hrisFirstReq->assertRedirect('/2fa/verify');

        // 5. ALL internal pages & HRIS MUST redirect to login (/) when completely unauthenticated (guest)
        auth()->logout();
        app('auth')->forgetGuards();
        session()->flush();
        session()->invalidate();

        $internalPages = [
            '/hris',
            '/dashboard',
            '/leads',
            '/chat',
            '/followup',
            '/booking',
            '/production',
            '/quotations',
            '/invoice',
            '/activity',
            '/stock',
            '/knowledge',
            '/finance',
            '/settings',
            '/team',
        ];
        foreach ($internalPages as $pageUrl) {
            $this->get($pageUrl)->assertRedirect('/');
        }

        $internalApis = [
            '/api/hris/initial-data',
            '/api/quotations',
            '/api/bookings',
            '/api/invoices',
            '/api/finance/analytics',
            '/api/activities',
        ];
        foreach ($internalApis as $apiUrl) {
            $this->getJson($apiUrl)->assertStatus(401);
        }

        // 6. When logged in but OTP NOT verified yet, EVERY internal page MUST redirect to /2fa/verify
        $this->post('/login', [
            'email' => User::OWNER_EMAIL,
            'password' => User::DEFAULT_OWNER_PASSWORD,
        ])->assertRedirect('/2fa/verify');

        foreach ($internalPages as $pageUrl) {
            $this->get($pageUrl)->assertRedirect('/2fa/verify');
        }
        foreach ($internalApis as $apiUrl) {
            $this->getJson($apiUrl)->assertStatus(401);
        }
    }

    public function test_rt28_quotation_auto_lead_logged_and_cleanup_choices_on_draft_delete(): void
    {
        $owner = User::ensurePenapictOwner();
        $cs = User::create([
            'name' => 'Maya CS RT28',
            'email' => 'maya.cs.rt28@penapict.my.id',
            'password' => bcrypt('SecretCS123!'),
            'role' => 'admin_cs',
            'owner_id' => $owner->id,
            'email_verified_at' => now(),
        ]);

        $this->actingAs($cs);

        // 1. Save Draft quotation with phone -> auto-creates lead with source_quotation_id and logs "Lead Baru dari Penawaran"
        $q1Res = $this->postJson('/api/quotations', [
            'client' => 'Klien Salah Nama RT28',
            'phone' => '081299988877',
            'venue' => 'Hotel Santika',
            'event_date' => '2027-06-15',
            'status' => 'Draft',
            'items' => [
                ['name' => 'Paket Wedding Silver', 'qty' => 1, 'satuan' => 'Paket', 'harga' => 7500000],
            ],
            'grandTotal' => 7500000,
        ])->assertOk()->json();

        $q1Id = $q1Res['id'];
        $lead1 = \App\Models\Chat::where('user_id', $owner->id)
            ->where('source_quotation_id', $q1Id)
            ->firstOrFail();
        $this->assertSame('Proposal Sent', $lead1->status);
        $this->assertDatabaseHas('quotations', ['id' => $q1Id, 'lead_id' => $lead1->id]);

        $autoLeadLog = \App\Models\SystemActivity::where('user_id', $owner->id)
            ->where('type', 'lead_created')
            ->where('subject_id', (string) $lead1->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertStringContainsString('Lead Baru dari Penawaran', $autoLeadLog->title);
        $this->assertSame('Maya CS RT28', $autoLeadLog->actor);

        // API /api/quotations exposes auto_lead metadata for confirmation modal
        $list1 = $this->getJson('/api/quotations')->assertOk()->json();
        $item1 = collect($list1)->firstWhere('id', $q1Id);
        $this->assertNotNull($item1['auto_lead']);
        $this->assertSame($lead1->id, $item1['auto_lead']['id']);

        // 2. Deleting Draft quotation with lead_action=mark marks lead status as "Penawaran dihapus" & logs it
        $this->deleteJson("/api/quotations/{$q1Id}?lead_action=mark")
            ->assertOk()
            ->assertJson([
                'success' => true,
                'lead_action' => 'marked',
                'affected_lead_status' => 'Penawaran dihapus',
            ]);
        $this->assertSame('Penawaran dihapus', $lead1->fresh()->status);
        $this->get('/leads')->assertOk()->assertSee('Penawaran dihapus');

        // 3. Second Draft quotation deleted with lead_action=delete removes both quotation and auto-created lead from DB
        $q2Res = $this->postJson('/api/quotations', [
            'client' => 'Klien Uji Hapus Total',
            'phone' => '081277766655',
            'status' => 'Draft',
            'items' => [
                ['name' => 'Paket Dokumentasi', 'qty' => 1, 'satuan' => 'Paket', 'harga' => 4500000],
            ],
            'grandTotal' => 4500000,
        ])->assertOk()->json();

        $q2Id = $q2Res['id'];
        $lead2 = \App\Models\Chat::where('user_id', $owner->id)
            ->where('source_quotation_id', $q2Id)
            ->firstOrFail();

        $this->deleteJson("/api/quotations/{$q2Id}?lead_action=delete")
            ->assertOk()
            ->assertJson([
                'success' => true,
                'lead_action' => 'deleted',
            ]);

        $this->assertDatabaseMissing('quotations', ['id' => $q2Id]);
        $this->assertDatabaseMissing('chats', ['id' => $lead2->id]);

        // Activity log records deletion of both lead and quotation, and /api/activities flags deleted lead log
        $delLeadAct = \App\Models\SystemActivity::where('user_id', $owner->id)
            ->where('type', 'lead_deleted')
            ->where('subject_id', (string) $lead2->id)
            ->firstOrFail();
        $this->assertStringContainsString('Klien Uji Hapus Total', $delLeadAct->title);
    }

    public function test_temporary_2fa_disable_allows_direct_login_while_keeping_guest_auth_locked_and_settings_reenable_works(): void
    {
        $owner = User::ensurePenapictOwner();
        $cs = User::create([
            'name' => 'CS No2FA',
            'email' => 'cs.no2fa@penapict.my.id',
            'password' => bcrypt('SecretCS123!'),
            'role' => 'admin_cs',
            'owner_id' => $owner->id,
            'two_factor_enabled' => true,
            'email_verified_at' => now(),
        ]);

        // Run temporary disable migration
        $disableMig = require database_path('migrations/2026_12_28_000002_temporarily_disable_2fa_for_audit.php');
        $disableMig->up();

        $this->assertFalse((bool) $owner->fresh()->two_factor_enabled);
        $this->assertFalse((bool) $cs->fresh()->two_factor_enabled);

        // Guest still cannot access /dashboard or /hris without login
        auth()->logout();
        $this->get('/dashboard')->assertRedirect('/');
        $this->get('/hris')->assertRedirect('/');

        // Owner logs in directly with password -> lands straight on /dashboard (no /2fa/verify)
        $this->post('/login', [
            'email' => User::OWNER_EMAIL,
            'password' => User::DEFAULT_OWNER_PASSWORD,
        ])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk();
        $this->get('/hris')->assertOk();
        $this->get('/logout')->assertRedirect('/');

        // Team member also logs in directly without /2fa/verify
        $this->post('/login', [
            'email' => 'cs.no2fa@penapict.my.id',
            'password' => 'SecretCS123!',
        ])->assertRedirect('/dashboard');
        $this->get('/logout')->assertRedirect('/');

        // Re-enabling 2FA via Settings immediately restores OTP enforcement for Owner & Team
        $this->actingAs($owner->fresh())->postJson('/settings/business-profile', [
            'two_factor_enabled' => 1,
        ])->assertOk();
        $this->assertTrue((bool) $owner->fresh()->two_factor_enabled);
        $this->assertTrue((bool) $cs->fresh()->two_factor_enabled);

        auth()->logout();
        $this->post('/login', [
            'email' => User::OWNER_EMAIL,
            'password' => User::DEFAULT_OWNER_PASSWORD,
        ])->assertRedirect('/2fa/verify');
    }

    public function test_reenable_2fa_migration_locks_all_roles_and_routes_with_login_and_otp(): void
    {
        $owner = User::ensurePenapictOwner();
        $owner->update(['two_factor_enabled' => false, 'remember_token' => 'stale-token']);
        $cs = User::create([
            'name' => 'CS Reenable',
            'email' => 'cs.reenable@penapict.my.id',
            'password' => bcrypt('SecretCS123!'),
            'role' => 'admin_cs',
            'owner_id' => $owner->id,
            'two_factor_enabled' => false,
            'email_verified_at' => now(),
        ]);

        // Run re-enable migration -> restores 2FA for ALL accounts & clears stale remember tokens
        $mig = require database_path('migrations/2026_12_28_000003_reenable_2fa_for_all_roles.php');
        $mig->up();

        $owner->refresh();
        $cs->refresh();
        $this->assertTrue((bool) $owner->two_factor_enabled);
        $this->assertTrue((bool) $cs->two_factor_enabled);
        $this->assertNull($owner->remember_token);

        // Unauthenticated guest is blocked from every page and API
        auth()->logout();
        session()->invalidate();
        $allPages = [
            '/hris', '/hris/payslip/1/print', '/hris/recap/print',
            '/dashboard', '/leads', '/chat', '/followup', '/booking', '/production',
            '/quotations', '/invoice', '/invoices', '/activity', '/stock', '/knowledge',
            '/finance', '/settings', '/team', '/teams',
        ];
        foreach ($allPages as $url) {
            $this->get($url)->assertRedirect('/');
        }
        foreach ([
            '/api/dashboard/stats', '/api/leads/search', '/api/chats', '/api/bookings',
            '/api/quotations', '/api/invoices', '/api/activities', '/api/stock/items',
            '/api/finance/analytics', '/api/team/members', '/api/hris/initial-data', '/api/debug/users',
        ] as $api) {
            $this->getJson($api)->assertStatus(401);
        }

        // After password login, BEFORE OTP, every single internal page & API redirects to /2fa/verify (401 on JSON)
        $this->post('/login', [
            'email' => User::OWNER_EMAIL,
            'password' => User::DEFAULT_OWNER_PASSWORD,
        ])->assertRedirect('/2fa/verify');

        foreach ($allPages as $url) {
            $this->get($url)->assertRedirect('/2fa/verify');
        }
        foreach ([
            '/api/dashboard/stats', '/api/leads/search', '/api/chats', '/api/bookings',
            '/api/quotations', '/api/invoices', '/api/activities', '/api/stock/items',
            '/api/finance/analytics', '/api/team/members', '/api/hris/initial-data', '/api/debug/users',
        ] as $api) {
            $this->getJson($api)->assertStatus(401);
        }
    }

    public function test_staging_setup_command_seeds_isolated_multi_role_accounts_and_blocks_production(): void
    {
        // 1. Must refuse to run if APP_URL points to penapict.my.id
        $origUrl = config('app.url');
        config(['app.url' => 'https://penapict.my.id']);
        try {
            $this->artisan('staging:setup')->assertExitCode(1);
            $this->artisan('staging:otp')->assertExitCode(1);
        } finally {
            config(['app.url' => $origUrl]);
        }

        // 2. Runs cleanly in staging/testing URL and populates all staging roles, packages & HRIS studio GPS
        config(['app.url' => 'http://127.0.0.1:8088']);
        $this->artisan('staging:setup')->assertExitCode(0);

        foreach ([
            User::OWNER_EMAIL => 'owner',
            'cs.staging@penapict.my.id' => 'admin_cs',
            'produksi.staging@penapict.my.id' => 'production',
            'finance.staging@penapict.my.id' => 'finance',
            'crew.staging@penapict.my.id' => 'karyawan',
            'vendorb.staging@penapict.my.id' => 'owner',
        ] as $email => $role) {
            $this->assertDatabaseHas('users', [
                'email' => $email,
                'role' => $role,
                'two_factor_enabled' => 0,
            ]);
        }

        // Passing --with-2fa turns 2FA back ON across all staging test accounts
        $this->artisan('staging:setup', ['--with-2fa' => true])->assertExitCode(0);
        $this->assertTrue((bool) User::where('email', 'cs.staging@penapict.my.id')->firstOrFail()->two_factor_enabled);

        // New testing migration cleanly disables 2FA across accounts
        $disable2fa = require database_path('migrations/2026_12_29_000001_temporarily_disable_2fa_for_testing.php');
        $disable2fa->up();
        $this->assertFalse((bool) User::where('email', User::OWNER_EMAIL)->firstOrFail()->two_factor_enabled);
        $this->assertFalse((bool) User::where('email', 'cs.staging@penapict.my.id')->firstOrFail()->two_factor_enabled);

        // Latest re-enable migration restores mandatory 2FA across all roles (Owner, CS, Produksi, Finance, Karyawan, Vendor B)
        $reenable2fa = require database_path('migrations/2026_12_29_000002_reenable_2fa_for_all_roles.php');
        $reenable2fa->up();
        foreach ([
            User::OWNER_EMAIL,
            'cs.staging@penapict.my.id',
            'produksi.staging@penapict.my.id',
            'finance.staging@penapict.my.id',
            'crew.staging@penapict.my.id',
            'vendorb.staging@penapict.my.id',
        ] as $email) {
            $u = User::where('email', $email)->firstOrFail();
            $this->assertTrue((bool) $u->two_factor_enabled);
            $this->assertNull($u->remember_token);
        }

        $owner = User::where('email', User::OWNER_EMAIL)->firstOrFail();
        $this->assertDatabaseHas('studio_packages', [
            'user_id' => $owner->id,
            'name' => 'Wedding Signature',
            'status' => 'aktif',
        ]);
        $this->assertDatabaseHas('studio_packages', [
            'user_id' => $owner->id,
            'name' => 'Paket Promo Lama (Nonaktif)',
            'status' => 'nonaktif',
        ]);

        // --with-sample seeds sample records + protected real record for AMB-09 verification
        $this->artisan('staging:setup', ['--with-sample' => true])->assertExitCode(0);
        $this->assertDatabaseHas('bookings', ['user_id' => $owner->id, 'client_name' => 'Data Asli Studio (Jangan Dihapus)', 'is_sample' => false]);
        $this->assertDatabaseHas('bookings', ['user_id' => $owner->id, 'client_name' => 'Booking Sampel Uji AMB-09', 'is_sample' => true]);

        // RT-26 check: inactive 80jt package must NOT leak to AI prompt
        $prompt = \App\Services\AiBrainService::buildSystemPrompt($owner, 'Calon Klien');
        $this->assertStringContainsString('Wedding Signature', $prompt);
        $this->assertStringNotContainsString('Paket Promo Lama', $prompt);
        $this->assertStringNotContainsString('80.000.000', $prompt);

        // AI Simulator drawer sits above topbar profile badge (z-index: 9999) and does not leak file paths when APP_DEBUG=false
        $simBlade = File::get(resource_path('views/components/ai-simulator.blade.php'));
        $this->assertStringContainsString('z-index: 10050', $simBlade);
        $this->assertStringContainsString('z-index: 10060', $simBlade);

        $origDebug = config('app.debug');
        $origGemini = $_ENV['GEMINI_API_KEY'] ?? $_SERVER['GEMINI_API_KEY'] ?? env('GEMINI_API_KEY');
        $origGroq = $_ENV['GROQ_API_KEY'] ?? $_SERVER['GROQ_API_KEY'] ?? env('GROQ_API_KEY');
        config(['app.debug' => false]);
        unset($_ENV['GEMINI_API_KEY'], $_SERVER['GEMINI_API_KEY'], $_ENV['GROQ_API_KEY'], $_SERVER['GROQ_API_KEY']);
        putenv('GEMINI_API_KEY');
        putenv('GROQ_API_KEY');
        try {
            $simRes = $this->actingAs($owner)->postJson('/api/simulator/chat', [
                'message' => 'Paket apa saja yang tersedia?',
            ])->assertOk()->json();
            $this->assertFalse((bool) ($simRes['success'] ?? true));
            $this->assertStringNotContainsString('KnowledgeFileController.php', (string) ($simRes['message'] ?? ''));
            $this->assertStringContainsString('API Key belum diatur', (string) ($simRes['message'] ?? ''));
        } finally {
            config(['app.debug' => $origDebug]);
            if ($origGemini !== null && $origGemini !== '') {
                $_ENV['GEMINI_API_KEY'] = $origGemini;
                $_SERVER['GEMINI_API_KEY'] = $origGemini;
                putenv('GEMINI_API_KEY=' . $origGemini);
            }
            if ($origGroq !== null && $origGroq !== '') {
                $_ENV['GROQ_API_KEY'] = $origGroq;
                $_SERVER['GROQ_API_KEY'] = $origGroq;
                putenv('GROQ_API_KEY=' . $origGroq);
            }
        }

        // SEC-09 check on seeded Admin CS
        $cs = User::where('email', 'cs.staging@penapict.my.id')->firstOrFail();
        $this->actingAs($cs)->getJson('/api/finance/analytics')->assertStatus(403);

        // Verify staging:otp command parses log mailer entries cleanly, newest-first, numbered, with timestamps and no duplicate name-only rows
        $logPath = storage_path('logs/laravel.log');
        $hadLog = \Illuminate\Support\Facades\File::exists($logPath);
        $prevLog = $hadLog ? \Illuminate\Support\Facades\File::get($logPath) : null;
        try {
            \Illuminate\Support\Facades\File::append($logPath, "\n[2026-12-29 14:20:00] staging.INFO: Staging Log Mail [cs.staging@penapict.my.id] Subject: Kode Verifikasi 2FA PENAPICT: 847291\n");
            \Illuminate\Support\Facades\File::append($logPath, "[2026-12-30 08:30:28] staging.DEBUG: From: PENAPICT App <notifsistem19@gmail.com>\nTo: \"Sinta CS (Staging)\" <cs.staging@penapict.my.id>\nSubject: Kode Verifikasi 2FA PENAPICT: 462436\n");
            \Illuminate\Support\Facades\File::append($logPath, "[2026-12-30 08:30:28] staging.INFO: Staging Log Mail [cs.staging@penapict.my.id] Subject: Kode Verifikasi 2FA PENAPICT: 462436\n");

            \Illuminate\Support\Facades\Artisan::call('staging:otp', ['email' => 'cs.staging@penapict.my.id']);
            $otpOut = \Illuminate\Support\Facades\Artisan::output();
            $this->assertStringContainsString('Waktu (WIB)', $otpOut);
            $this->assertStringContainsString('TERBARU', $otpOut);
            $this->assertStringContainsString('30/12/2026 08:30:28 WIB', $otpOut);
            $this->assertStringContainsString('462436', $otpOut);
            $this->assertStringContainsString('847291', $otpOut);
            $this->assertStringNotContainsString('"Sinta CS (Staging)"', $otpOut);
            // Newest code (462436) must appear before older code (847291)
            $this->assertLessThan(strpos($otpOut, '847291'), strpos($otpOut, '462436'));
        } finally {
            if ($hadLog) {
                \Illuminate\Support\Facades\File::put($logPath, (string) $prevLog);
            } elseif (\Illuminate\Support\Facades\File::exists($logPath)) {
                \Illuminate\Support\Facades\File::delete($logPath);
            }
        }
    }

    public function test_penaplus_financial_sync_and_november_benchmark_verification(): void
    {
        $owner = User::ensurePenapictOwner();
        $this->actingAs($owner);

        // 1. Setup PrintPriceConfig (4R = 1200, 10R = 8500, 12R Cetak = 24000, 12R Frame = 48000, Wedding Book = 395000)
        $this->postJson('/api/finance/print-config', [
            'business_unit' => 'Penapict',
            'period_month' => '2026-11',
            'price_4r_sheet' => 1200,
            'price_10r' => 8500,
            'price_12r_cetak' => 24000,
            'price_12r_frame' => 48000,
            'price_16r_cetak' => 50000,
            'price_16r_frame' => 65000,
            'price_wedding_book' => 395000,
        ])->assertOk();

        // 2. Setup StudioPackage with print_composition (4) -> auto HPP cetak 4R = 120 * 1200 = 144.000, Jumbo = 8500 + 24000 + 48000 = 80.500
        $this->postJson('/api/finance/packages', [
            'name' => 'Wedding Photo Elegant',
            'category' => 'Wedding',
            'business_unit' => 'Penapict',
            'price' => 2300000,
            'print_composition' => [
                'qty_4r' => 120,
                'qty_10r' => 1,
                'qty_12r_jumbo' => 1,
                'qty_16r' => 0,
                'qty_20r' => 0,
                'wedding_book' => 0,
                'item_4r_label' => 'Wedding Elegant/Premium package',
                'item_jumbo_label' => 'Paket 10R + 12R Jumbo Frame',
            ],
        ])->assertOk();

        // 3. Setup CrewFeeTariff (3) -> Itah 400.000, Dika WCC 150.000
        $this->postJson('/api/finance/crew-tariffs', [
            'crew_name' => 'Itah',
            'role' => 'Fotografer',
            'business_unit' => 'Penapict',
            'standard_fee' => 400000,
        ])->assertOk();
        $this->postJson('/api/finance/crew-tariffs', [
            'crew_name' => 'Dika',
            'role' => 'Wedding Content Creator',
            'business_unit' => 'Penapict',
            'standard_fee' => 150000,
        ])->assertOk();

        // 4. Create Booking #1 using auto print composition & crew assignment
        $b1Res = $this->postJson('/api/bookings', [
            'business_unit' => 'Penapict',
            'client_name' => 'Klien Nov Auto',
            'client_wa_number' => '081234567890',
            'event_date' => '2026-11-05',
            'package_name' => 'Wedding Photo Elegant',
            'package_price' => 2300000,
            'cost_packaging' => 200000,
            'cost_album' => 120000,
            'sales_fee' => 230000,
            'extras_detail' => ['cetak' => 0, 'drive' => 100000, 'transport' => 0, 'jumlah' => 100000, 'keterangan' => 'Google Drive'],
            'crew_assignments' => [
                ['crew_name' => 'Itah', 'role' => 'Fotografer'], // uses standard_fee 400.000
                ['crew_name' => 'Dika', 'role' => 'Wedding Content Creator', 'custom_fee' => 75000], // overrides to 75.000
            ],
        ])->assertOk();

        $b1 = $b1Res->json('booking');
        $this->assertEquals('Penapict', $b1['business_unit']);
        $this->assertEquals(144000.0, (float) $b1['cost_cetak_4r']);
        $this->assertEquals(80500.0, (float) $b1['cost_cetak_jumbo']);
        $this->assertEquals(400000.0, (float) $b1['cost_crew_foto']);
        $this->assertEquals(75000.0, (float) $b1['cost_crew_konten']);
        $this->assertEquals(100000.0, (float) $b1['extras_amount']);

        // 5. Create Booking #2 matching remaining November Penapict totals from PENAPLUS_2026.xlsb:
        // Total Nov Omzet = 183.566.000, HPP = 117.001.000, Extras = 2.710.000
        // B1 already has Omzet = 2.300.000, HPP = 1.249.500 (400k+144k+200k+120k+80.5k+75k+230k), Extras = 100.000
        $this->postJson('/api/bookings', [
            'business_unit' => 'Penapict',
            'client_name' => 'Rekap Klien Nov 2..61',
            'client_wa_number' => '081234567891',
            'event_date' => '2026-11-20',
            'package_name' => 'Paket Nov Gabungan',
            'package_price' => 183566000 - 2300000,
            'cost_crew_foto' => 36750000 - 400000,
            'cost_cetak_4r' => 8544000 - 144000,
            'cost_packaging' => 10900000 - 200000,
            'cost_album' => 13940000 - 120000,
            'cost_cetak_jumbo' => 5138000 - 80500,
            'cost_crew_cinema' => 16400000,
            'cost_crew_liputan' => 650000,
            'cost_crew_konten' => 6450000 - 75000,
            'sales_fee' => 18229000 - 230000,
            'extras_detail' => ['cetak' => 0, 'drive' => 0, 'transport' => 2610000, 'jumlah' => 2610000, 'keterangan' => 'Extras Nov'],
        ])->assertOk();

        // Also create a Teras Studio booking in Nov to verify business unit isolation (1)
        $this->postJson('/api/bookings', [
            'business_unit' => 'Teras Studio',
            'client_name' => 'Klien Teras Studio Nov',
            'client_wa_number' => '081234567892',
            'event_date' => '2026-11-15',
            'package_name' => 'Self Happy',
            'package_price' => 500000,
        ])->assertOk();

        // Fixed costs for November: Gaji 7.255.000, Ops Bulanan 8.183.535, Ops Lainnya 1.304.000 => Total Biaya Tetap 16.742.535
        \App\Models\FinancialMasterSalary::create([
            'user_id' => $owner->id,
            'division' => 'studio',
            'name' => 'Gaji Studio & Sosmed Nov',
            'position' => 'Studio',
            'qty' => 1,
            'price' => 7255000,
            'total' => 7255000,
        ]);
        \App\Models\FinancialMonthlyOperation::create([
            'user_id' => $owner->id,
            'name' => 'Operasional Bulanan Nov',
            'qty' => 1,
            'price' => 8183535,
            'total' => 8183535,
        ]);
        \App\Models\FinancialExpense::create([
            'user_id' => $owner->id,
            'name' => 'Operasional Lainnya Nov',
            'category' => 'Operasional',
            'amount' => 1304000,
            'date' => '2026-11-25',
        ]);

        // Settlement Nov: Saldo Awal 0, Saldo Cetak & Frame 20.000.000, Kasbon 500.000,
        // Album Magnetik Setoran 6.830.000, Tagihan Cetak 17.894.000, Tagihan Frame 2.898.000
        $this->postJson('/api/finance/settlements', [
            'business_unit' => 'Penapict',
            'period_month' => '2026-11',
            'saldo_awal' => 0,
            'saldo_cetak_frame' => 20000000,
            'kasbon_owner' => 500000,
            'album_magnetik_setoran' => 6830000,
            'koreksi_cetak' => 17894000,
            'koreksi_frame' => 2898000,
        ])->assertOk();

        $analytics = $this->getJson('/api/finance/analytics?business_unit=Penapict&start=2026-11-01&end=2026-11-30')->assertOk();
        $pp = $analytics->json('data.penaplus');

        // Exact November benchmark assertions matching PENAPLUS_2026.xlsb!
        $this->assertEquals(183566000.0, (float) $pp['omzet']);
        $this->assertEquals(117001000.0, (float) $pp['hpp']['total']);
        $this->assertEquals(49822465.0, (float) $pp['laba_bersih']);
        $this->assertEquals(2710000.0, (float) $pp['extras']); // Extras masuk setoran, bukan omzet
        $this->assertEquals(77946000.0, (float) $pp['setoran']['jumlah_setoran_fix']);
        $this->assertEquals(-792000.0, (float) $pp['setoran']['sisa_saldo_cetak_frame']);
        $this->assertEquals(77154000.0, (float) $pp['setoran']['setoran_plus_sisa_saldo']);

        // Profit sharing assertions
        $shares = collect($pp['profit_sharing']['rules']);
        $this->assertEquals(498225.0, (float) $shares->firstWhere('name', 'Insentif Edit Cetak')['amount']);
        $this->assertEquals(4982247.0, (float) $shares->firstWhere('name', 'Saham Umi')['amount']);

        // Teras Studio unit isolation check
        $tsAnalytics = $this->getJson('/api/finance/analytics?business_unit=Teras%20Studio&start=2026-11-01&end=2026-11-30')->assertOk();
        $this->assertEquals(500000.0, (float) $tsAnalytics->json('data.penaplus.omzet'));

        // Monthly PENAPLUS CSV & Excel export checks
        $csvRes = $this->get('/api/finance/export/penaplus-csv?business_unit=Penapict&start=2026-11-01&end=2026-11-30')->assertOk();
        $csvText = $csvRes->streamedContent();
        $this->assertStringContainsString('Paket utama', $csvText);
        $this->assertStringContainsString('PENGELUARAN (HPP)', $csvText);
        $this->assertStringContainsString('183566000', $csvText);
        $this->assertStringContainsString('117001000', $csvText);
        $this->assertStringContainsString('49822465', $csvText);

        $xlsxRes = $this->get('/api/finance/export/penaplus-excel?business_unit=Penapict&start=2026-11-01&end=2026-11-30')->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $xlsxRes->headers->get('content-type'));
    }
}
