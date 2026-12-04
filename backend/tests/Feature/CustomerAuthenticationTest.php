<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\CustomerResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class CustomerAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_register_and_is_assigned_customer_role(): void
    {
        $this->postJson('/account-api/register', [
            'name' => 'Test Customer',
            'email' => 'CUSTOMER@example.test',
            'password' => 'a-very-strong-password',
            'password_confirmation' => 'a-very-strong-password',
            'role' => 'super_admin',
            'is_active' => false,
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Test Customer')
            ->assertJsonPath('data.email', 'customer@example.test');

        $this->assertDatabaseHas('users', [
            'email' => 'customer@example.test',
            'role' => 'customer',
            'is_active' => true,
        ]);
        $this->assertAuthenticated();
    }

    public function test_customer_can_login_and_logout(): void
    {
        $customer = $this->customer();

        $this->postJson('/account-api/login', [
            'email' => $customer->email,
            'password' => 'a-very-strong-password',
        ])->assertOk()->assertJsonPath('data.id', $customer->id);
        $this->assertAuthenticatedAs($customer);

        $this->postJson('/account-api/logout')->assertOk();
        $this->assertGuest();
    }

    public function test_admin_account_cannot_login_through_customer_login(): void
    {
        User::query()->create([
            'name' => 'Store Admin',
            'email' => 'admin-customer-login@example.test',
            'password' => 'a-very-strong-password',
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $this->postJson('/account-api/login', [
            'email' => 'admin-customer-login@example.test',
            'password' => 'a-very-strong-password',
        ])->assertUnprocessable();

        $this->assertGuest();
    }

    public function test_customer_password_reset_link_is_sent_without_disclosing_unknown_emails(): void
    {
        Notification::fake();
        $customer = $this->customer();

        $this->postJson('/account-api/password/forgot', ['email' => $customer->email])
            ->assertOk()
            ->assertJsonPath('message', 'لو البريد مسجل كحساب عميل، هيوصلك رابط استعادة كلمة المرور.');

        Notification::assertSentTo($customer, CustomerResetPasswordNotification::class);

        $this->postJson('/account-api/password/forgot', ['email' => 'unknown@example.test'])
            ->assertOk()
            ->assertJsonPath('message', 'لو البريد مسجل كحساب عميل، هيوصلك رابط استعادة كلمة المرور.');
        Notification::assertCount(1);
    }

    public function test_customer_can_reset_password_with_a_valid_token(): void
    {
        $customer = $this->customer();
        $token = Password::broker()->createToken($customer);

        $this->postJson('/account-api/password/reset', [
            'email' => $customer->email,
            'token' => $token,
            'password' => 'another-very-strong-password',
            'password_confirmation' => 'another-very-strong-password',
        ])->assertOk()->assertJsonPath('data.id', $customer->id);

        $this->assertAuthenticatedAs($customer->fresh());
        $this->assertTrue(password_verify('another-very-strong-password', $customer->fresh()->password));
    }

    public function test_password_reset_token_cannot_reset_an_admin_account(): void
    {
        $admin = User::query()->create([
            'name' => 'Store Admin',
            'email' => 'admin-reset@example.test',
            'password' => 'a-very-strong-password',
            'role' => 'super_admin',
            'is_active' => true,
        ]);
        $token = Password::broker()->createToken($admin);

        $this->postJson('/account-api/password/reset', [
            'email' => $admin->email,
            'token' => $token,
            'password' => 'another-very-strong-password',
            'password_confirmation' => 'another-very-strong-password',
        ])->assertUnprocessable();

        $this->assertFalse(password_verify('another-very-strong-password', $admin->fresh()->password));
    }


    public function test_inactive_customer_cannot_receive_or_use_a_password_reset_link(): void
    {
        Notification::fake();
        $customer = User::query()->create([
            'name' => 'Inactive Customer',
            'email' => 'inactive-customer@example.test',
            'password' => 'a-very-strong-password',
            'role' => 'customer',
            'is_active' => false,
        ]);

        $this->postJson('/account-api/password/forgot', ['email' => $customer->email])->assertOk();
        Notification::assertNothingSent();

        $token = Password::broker()->createToken($customer);
        $this->postJson('/account-api/password/reset', [
            'email' => $customer->email,
            'token' => $token,
            'password' => 'another-very-strong-password',
            'password_confirmation' => 'another-very-strong-password',
        ])->assertUnprocessable();

        $this->assertGuest();
        $this->assertFalse(password_verify('another-very-strong-password', $customer->fresh()->password));
    }

    private function customer(): User
    {
        return User::query()->create([
            'name' => 'Test Customer',
            'email' => 'customer@example.test',
            'password' => 'a-very-strong-password',
            'role' => 'customer',
            'is_active' => true,
        ]);
    }
}
