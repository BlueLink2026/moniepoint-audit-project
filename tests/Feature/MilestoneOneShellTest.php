<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use Tests\TestCase;

class MilestoneOneShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_renders_google_sso_without_demo_logins(): void
    {
        $this->withoutVite();
        config([
            'services.google.client_id' => 'test-client-id.apps.googleusercontent.com',
            'services.google.client_secret' => '',
        ]);

        $response = $this->get(route('login'));

        $response->assertOk();
        $response->assertSee('RedHotDealz');
        $response->assertSee('Continuous audit');
        $response->assertSee('accounts.google.com/gsi/client', false);
        $response->assertDontSee('Instant Demo Access');
    }

    public function test_credential_login_authenticates_all_three_rbac_roles(): void
    {
        $this->withoutVite();

        foreach ([UserRole::Admin, UserRole::Auditor, UserRole::Viewer] as $role) {
            $user = User::factory()->create([
                'role' => $role,
                'password' => Hash::make('AuditSecret!2026'),
            ]);

            $response = $this->post(route('login.attempt'), [
                'email' => $user->email,
                'password' => 'AuditSecret!2026',
            ]);

            $response->assertRedirect(route('overview.exposure'));
            $this->assertAuthenticatedAs($user);

            $this->post(route('logout'))->assertRedirect(route('login'));
            $this->assertGuest();
        }
    }

    public function test_google_sso_callback_authenticates_and_provisions_user(): void
    {
        $this->withoutVite();
        config([
            'services.google.client_id' => 'test-client-id.apps.googleusercontent.com',
            'services.google.client_secret' => 'test-secret',
        ]);

        $socialiteUser = Mockery::mock(SocialiteUser::class);
        $socialiteUser->shouldReceive('getId')->andReturn('google-uid-12345');
        $socialiteUser->shouldReceive('getEmail')->andReturn('john.offiong@redhotdealz.com');
        $socialiteUser->shouldReceive('getName')->andReturn('John Offiong');
        $socialiteUser->shouldReceive('getAvatar')->andReturn('https://example.com/avatar.png');

        $driver = Mockery::mock();
        $driver->shouldReceive('redirectUrl')->andReturnSelf();
        $driver->shouldReceive('user')->andReturn($socialiteUser);

        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);

        $response = $this->get(route('auth.google.callback'));

        $response->assertRedirect(route('overview.exposure'));
        $this->assertAuthenticated();
        $this->assertSame('john.offiong@redhotdealz.com', auth()->user()->email);
        $this->assertDatabaseHas('audit_trail_events', [
            'category' => 'LOGIN',
            'action' => 'Google SSO Login',
        ]);
    }

    public function test_all_eight_navigation_sections_and_subpages_load_for_admin(): void
    {
        $this->withoutVite();

        $admin = User::factory()->admin()->create();

        $routes = [
            'overview.exposure',
            'overview.priorities',
            'overview.ratios',
            'revenue.fee-leakage',
            'revenue.cost-to-serve',
            'fraud.alerts',
            'fraud.velocity',
            'reconciliation.aging',
            'reconciliation.breaks',
            'compliance.realtime',
            'compliance.kyc',
            'compliance.gl-doa',
            'operations.uptime',
            'operations.people',
            'geography.map',
            'geography.cx',
            'audit.planning',
            'audit.ai',
            'audit.reports',
            'audit.trail',
            'audit.users',
        ];

        foreach ($routes as $routeName) {
            $response = $this->actingAs($admin)->get(route($routeName));

            $response->assertOk();
            $response->assertSee('RedHotDealz');
            $response->assertSee('Continuous audit');
            $response->assertSee('Ask Audit AI');
            $response->assertSee('Executive Overview');
            $response->assertSee('Audit &amp; Remediation', false);
        }
    }

    public function test_currency_switcher_persists_supported_currencies_in_session(): void
    {
        $this->withoutVite();

        $auditor = User::factory()->auditor()->create();

        $this->actingAs($auditor)
            ->post(route('preferences.currency'), ['currency' => 'NGN'])
            ->assertRedirect();

        $this->assertSame('NGN', session('audit_currency'));

        $this->actingAs($auditor)
            ->get(route('overview.exposure'))
            ->assertOk()
            ->assertSee('NGN')
            ->assertSee('₦');
    }

    public function test_pii_masking_toggle_works_for_auditor_and_is_locked_for_viewer(): void
    {
        $this->withoutVite();

        $auditor = User::factory()->auditor()->create();
        $viewer = User::factory()->viewer()->create();

        $this->actingAs($auditor)
            ->postJson(route('preferences.pii'), ['masked' => false])
            ->assertOk()
            ->assertJson(['piiMasked' => false, 'locked' => false]);

        $this->actingAs($viewer)
            ->postJson(route('preferences.pii'), ['masked' => false])
            ->assertForbidden()
            ->assertJson(['piiMasked' => true, 'locked' => true]);
    }

    public function test_user_management_is_restricted_to_admin_role(): void
    {
        $this->withoutVite();

        $admin = User::factory()->admin()->create();
        $auditor = User::factory()->auditor()->create();
        $viewer = User::factory()->viewer()->create();

        $this->actingAs($viewer)->get(route('audit.users'))->assertForbidden();
        $this->actingAs($auditor)->get(route('audit.users'))->assertForbidden();
        $this->actingAs($admin)->get(route('audit.users'))->assertOk();

        $this->actingAs($admin)
            ->post(route('audit.users.store'), [
                'name' => 'Nnamdi Richards',
                'email' => 'nnamdi.richards@redhotdealz.com',
                'department' => 'Compliance Assurance',
                'role' => UserRole::Auditor->value,
                'password' => 'SecurePass!2026',
            ])
            ->assertRedirect(route('audit.users'));

        $created = User::where('email', 'nnamdi.richards@redhotdealz.com')->firstOrFail();
        $this->assertSame(UserRole::Auditor, $created->role);

        $this->actingAs($admin)
            ->patch(route('audit.users.update', $created), [
                'role' => UserRole::Viewer->value,
                'is_active' => true,
                'department' => 'Board Observer',
            ])
            ->assertRedirect(route('audit.users'));

        $created->refresh();
        $this->assertSame(UserRole::Viewer, $created->role);
        $this->assertSame('Board Observer', $created->department);
    }
}
