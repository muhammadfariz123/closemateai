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
}
