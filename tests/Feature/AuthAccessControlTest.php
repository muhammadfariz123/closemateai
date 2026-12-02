<?php

namespace Tests\Feature;

use App\Models\HrisEmployee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Tests\TestCase;

class AuthAccessControlTest extends TestCase
{
    use RefreshDatabase;

    public function test_welcome_and_hris_pages_do_not_expose_registration_forms(): void
    {
        $welcome = $this->get('/');
        $welcome->assertOk();
        $welcome->assertDontSee('Daftar Vendor');
        $welcome->assertDontSee('Buat Akun Vendor');

        $hris = $this->get('/hris');
        $hris->assertOk();
        $hris->assertDontSee('Buat Akun Baru');
        $hris->assertDontSee('tabAuthRegister');
    }

    public function test_public_registration_endpoints_are_blocked(): void
    {
        $webReg = $this->postJson('/register', [
            'bisnis' => 'Stranger Studio',
            'email' => 'stranger@gmail.com',
            'password' => 'Secret123!',
            'kategori' => 'dokumentasi',
        ]);
        $webReg->assertStatus(403);

        $hrisReg = $this->postJson('/api/hris/auth/register', [
            'name' => 'Stranger',
            'email' => 'stranger@gmail.com',
            'password' => 'Secret123!',
            'role' => 'owner',
        ]);
        $hrisReg->assertStatus(403);

        $this->assertNull(User::where('email', 'stranger@gmail.com')->first());
    }

    public function test_studio_reset_creates_only_penapict_owner(): void
    {
        $this->artisan('studio:reset')->assertExitCode(0);

        $this->assertEquals(1, User::count());
        $owner = User::where('email', 'penapict@gmail.com')->first();
        $this->assertNotNull($owner);
        $this->assertEquals('owner', $owner->role);
        $this->assertTrue($owner->isOwner());
        $this->assertEquals(1, HrisEmployee::count());
    }

    public function test_owner_can_login_web_and_hris_and_create_employee(): void
    {
        User::ensurePenapictOwner();

        // Web login with penapict@gmail.com
        $webLogin = $this->post('/login', [
            'email' => 'Penapict@gmail.com',
            'password' => User::DEFAULT_OWNER_PASSWORD,
        ]);
        $webLogin->assertRedirect('/dashboard');
        $this->assertAuthenticated();

        // Owner adds a karyawan via HRIS
        $empRes = $this->postJson('/api/hris/admin/employees', [
            'name' => 'Raka Fotografer',
            'email' => 'raka@penapict.my.id',
            'password' => 'RakaPass123!',
            'division' => 'Fotografer',
            'position' => 'Lead Photographer',
            'role' => 'EMPLOYEE',
            'status' => 'active',
        ]);
        $empRes->assertOk()->assertJson(['success' => true]);

        // Logout owner
        $this->postJson('/api/hris/auth/logout')->assertOk();
        $this->get('/logout')->assertRedirect('/');

        // Karyawan wrong password fails
        $this->postJson('/api/hris/auth/login', [
            'email' => 'raka@penapict.my.id',
            'password' => 'WrongPassword',
        ])->assertStatus(401);

        // Karyawan valid password succeeds in HRIS
        $this->postJson('/api/hris/auth/login', [
            'email' => 'raka@penapict.my.id',
            'password' => 'RakaPass123!',
        ])->assertOk()->assertJson([
            'success' => true,
            'is_admin' => false,
            'role' => 'karyawan',
        ]);

        // Karyawan cannot access HRIS admin API or web console
        $this->getJson('/api/hris/admin/stats')->assertStatus(403);
        $this->get('/dashboard')->assertRedirect('/hris');
        $this->get('/team')->assertRedirect('/hris');
        $this->get('/settings')->assertRedirect('/hris');
    }

    public function test_google_login_blocks_unregistered_gmail_and_allows_penapict(): void
    {
        User::ensurePenapictOwner();

        // Unauthorized Gmail
        $strangerSocialite = new class {
            public function getEmail() { return 'orangluar@gmail.com'; }
            public function getName() { return 'Orang Luar'; }
            public function getId() { return 'google-999'; }
        };
        Socialite::shouldReceive('driver->user')->once()->andReturn($strangerSocialite);

        $strangerResp = $this->get('/auth/google/callback');
        $strangerResp->assertRedirect('/');
        $strangerResp->assertSessionHasErrors('google');
        $this->assertGuest();
        $this->assertNull(User::where('email', 'orangluar@gmail.com')->first());

        // Authorized Owner Gmail
        $ownerSocialite = new class {
            public function getEmail() { return 'Penapict@gmail.com'; }
            public function getName() { return 'Penapict Owner'; }
            public function getId() { return 'google-111'; }
        };
        Socialite::shouldReceive('driver->user')->once()->andReturn($ownerSocialite);

        $ownerResp = $this->get('/auth/google/callback');
        $ownerResp->assertRedirect('/dashboard');
        $this->assertAuthenticated();
        $this->assertEquals('penapict@gmail.com', auth()->user()->email);
    }

    public function test_auto_login_debug_route_is_blocked(): void
    {
        $this->assertContains($this->get('/api/debug/auto-login')->status(), [403, 404]);
        $this->get('/api/debug/users')->assertRedirect('/');
    }
}
