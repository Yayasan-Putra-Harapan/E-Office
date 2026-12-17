<?php

namespace Tests\Feature;

use App\Models\OrganizationalUnit;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_only_create_accounts_with_a_strong_password(): void
    {
        $foundation = OrganizationalUnit::query()->where('slug', 'yayasan')->firstOrFail();
        $admin = User::create([
            'name' => 'Admin Yayasan',
            'email' => 'admin@example.test',
            'password' => 'OldPassword1!',
            'role' => User::ROLE_ADMIN,
            'unit_id' => $foundation->id,
        ]);

        $this->actingAs($admin)->post('/users', [
            'name' => 'Staf Baru',
            'email' => 'staf@example.test',
            'password' => 'weakpass',
            'role' => User::ROLE_STAF,
        ])->assertSessionHasErrors('password');

        $this->actingAs($admin)->post('/users', [
            'name' => 'Staf Baru',
            'email' => 'staf@example.test',
            'password' => 'StrongPass1!',
            'role' => User::ROLE_STAF,
        ])->assertRedirect();

        $this->assertTrue(Hash::check('StrongPass1!', User::where('email', 'staf@example.test')->firstOrFail()->password));
    }

    public function test_user_can_request_a_reset_link_and_reset_password(): void
    {
        Notification::fake();

        $foundation = OrganizationalUnit::query()->where('slug', 'yayasan')->firstOrFail();
        $user = User::create([
            'name' => 'Pengguna',
            'email' => 'user@example.test',
            'password' => 'OldPassword1!',
            'role' => User::ROLE_STAF,
            'unit_id' => $foundation->id,
        ]);

        $this->post('/forgot-password', ['email' => $user->email])
            ->assertRedirect()
            ->assertSessionHas('success', 'Jika email terdaftar, link untuk mengatur ulang password akan dikirim.');

        Notification::assertSentTo($user, ResetPassword::class);
        $notification = Notification::sent($user, ResetPassword::class)->first();

        $this->post('/reset-password', [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'weakpass',
            'password_confirmation' => 'weakpass',
        ])->assertSessionHasErrors('password');

        $this->post('/reset-password', [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'NewStrong1!',
            'password_confirmation' => 'NewStrong1!',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('NewStrong1!', $user->refresh()->password));
    }
}
