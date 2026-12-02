<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Features;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::resetPasswords());
    }

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get(route('password.request'));

        $response->assertOk();
    }

    public function test_reset_password_link_can_be_requested(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.request'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.request'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
            $response = $this->get(route('password.reset', $notification->token));

            $response->assertOk();

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.request'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $response = $this->post(route('password.update'), [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login', absolute: false));

            return true;
        });
    }

    public function test_reset_password_notification_contains_custom_mail_and_30_minute_expiry(): void
    {
        Notification::fake();

        $user = User::factory()->create(['name' => 'Budi POS']);

        $this->post(route('password.request'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
            $mail = $notification->toMail($user);

            $this->assertSame('Reset Kata Sandi Akun - NexaPOS', $mail->subject);
            $this->assertSame('emails.auth.reset-password', $mail->view);
            $this->assertSame(30, $mail->viewData['count']);
            $this->assertSame($user, $mail->viewData['user']);
            $this->assertStringContainsString('reset-password/'.$notification->token, $mail->viewData['url']);

            $rendered = (string) $mail->render();
            $this->assertStringContainsString('NexaPOS', $rendered);
            $this->assertStringContainsString('30 menit', $rendered);
            $this->assertStringContainsString(htmlspecialchars($user->name), $rendered);

            return true;
        });
    }

    public function test_password_reset_token_expires_after_30_minutes(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.request'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            // Travel 31 minutes into the future (past 30-minute expiration)
            $this->travel(31)->minutes();

            $response = $this->post(route('password.update'), [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ]);

            $response->assertSessionHasErrors('email');

            return true;
        });
    }

    public function test_reset_password_url_sanitizes_malformed_double_scheme_app_url(): void
    {
        Notification::fake();
        config(['app.url' => 'http:https://pos.eradig.my.id/']);

        $user = User::factory()->create(['email' => 'sawalinto@gmail.com']);

        $this->post(route('password.request'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
            $mail = $notification->toMail($user);
            $url = (string) $mail->viewData['url'];

            $this->assertStringStartsWith('https://pos.eradig.my.id/reset-password/'.$notification->token, $url);
            $this->assertStringNotContainsString('http:https://', $url);

            return true;
        });
    }
}
