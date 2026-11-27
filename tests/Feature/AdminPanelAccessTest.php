<?php

namespace Tests\Feature;

use App\Domain\Platform\Enums\StaffRole;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Filament\Auth\Notifications\ResetPassword;
use Filament\Auth\Pages\PasswordReset\RequestPasswordReset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AdminPanelAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    #[Test]
    public function guests_are_sent_to_the_login_page(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    #[Test]
    public function users_without_a_staff_role_are_forbidden(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/admin')
            ->assertForbidden();
    }

    #[Test]
    public function inactive_staff_are_forbidden(): void
    {
        $user = User::factory()->create(['is_active' => false]);
        $user->assignRole(StaffRole::Admin->value);

        $this->actingAs($user)->get('/admin')->assertForbidden();
    }

    #[Test]
    public function active_staff_without_mfa_are_sent_to_the_mfa_set_up(): void
    {
        $user = User::factory()->create();
        $user->assignRole(StaffRole::Admin->value);

        $response = $this->actingAs($user)->get('/admin');

        $response->assertRedirect();
        $this->assertStringContainsString('multi-factor-authentication', $response->headers->get('Location'));
    }

    #[Test]
    public function the_password_reset_mail_for_staff_opens_the_reset_screen(): void
    {
        Notification::fake();

        $user = User::factory()->create(['email' => 'medewerker@example.test']);
        $user->assignRole(StaffRole::Admin->value);

        Livewire::test(RequestPasswordReset::class)
            ->fillForm(['email' => 'medewerker@example.test'])
            ->call('request');

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
            $url = $notification->toMail($user)->actionUrl;

            $this->get($url)->assertOk();

            // Zonder handtekening weigert het scherm; zo'n link stond tot 27 nov 2026 in de mail.
            $this->get(url('/admin/password-reset/reset?token='.$notification->token.'&email='.urlencode($user->email)))->assertForbidden();

            return true;
        });
    }
}
