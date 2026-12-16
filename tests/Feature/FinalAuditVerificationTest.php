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

        // Owner can trigger backup, list it from DB, and download gzipped archive
        $this->actingAs($owner);
        $res = $this->postJson('/settings/backups');
        $res->assertOk()->assertJson(['success' => true]);
        $backupId = $res->json('backups.0.id');
        $filename = $res->json('backups.0.filename');
        $this->assertNotNull($backupId);

        $download = $this->get("/settings/backups/{$backupId}/download");
        $download->assertOk();
        $download->assertHeader('Content-Type', 'application/gzip');

        $diskPath = storage_path('app/backups/daily/' . $filename);
        if (File::exists($diskPath)) {
            File::delete($diskPath);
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

        // Real Owner logging in from a different IP (198.51.100.20) is NOT locked out
        $ownerLogin = $this->withServerVariables(['REMOTE_ADDR' => '10.10.2.8'])
            ->withHeaders(['CF-Connecting-IP' => '198.51.100.20'])
            ->post('/login', [
                'email' => User::OWNER_EMAIL,
                'password' => User::DEFAULT_OWNER_PASSWORD,
            ]);
        $ownerLogin->assertRedirect('/dashboard');
        $this->assertAuthenticated();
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
}
