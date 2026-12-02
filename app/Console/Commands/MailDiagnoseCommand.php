<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Auth\PasswordRecoveryPolicy;
use App\Services\Auth\PasswordRecoveryService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Throwable;

final class MailDiagnoseCommand extends Command
{
    /** @var string */
    protected $signature = 'auth:mail:diagnose
        {email? : Optional user or recipient email to inspect}
        {--send : Send an actual password reset link (if user exists) or test email}';

    /** @var string */
    protected $description = 'Diagnose mail configuration, password reset delivery safety, and account eligibility.';

    public function handle(
        PasswordRecoveryPolicy $policy,
        PasswordRecoveryService $recovery,
    ): int {
        $ok = true;
        $defaultMailer = (string) config('mail.default', 'log');
        $otpMailer = (string) config('auth_otp.mailer', 'log');
        $fromAddress = (string) config('mail.from.address', '');
        $fromName = (string) config('mail.from.name', '');
        $smtpConfig = (array) config('mail.mailers.smtp', []);

        $appUrl = (string) config('app.url');
        $this->line('Resolved mail configuration');
        $this->line('  APP_ENV: '.(string) config('app.env'));
        $this->line('  APP_URL: '.$appUrl);
        if (! preg_match('/^https?:\/\/[^\/:\s]+/i', $appUrl) || preg_match('/^https?:https?:/i', $appUrl)) {
            $this->warn("  WARNING: APP_URL ('{$appUrl}') has a malformed scheme prefix! Fix APP_URL in .env (e.g. APP_URL=https://pos.eradig.my.id).");
        }
        $this->line('  MAIL_MAILER (default): '.$defaultMailer);
        $this->line('  AUTH_OTP_MAILER: '.$otpMailer);
        $this->line('  MAIL_FROM_ADDRESS: '.($fromAddress !== '' ? $fromAddress : '<fg=red>EMPTY</>'));
        $this->line('  MAIL_FROM_NAME: '.$fromName);

        if ($defaultMailer === 'smtp' || $otpMailer === 'smtp') {
            $scheme = (string) ($smtpConfig['scheme'] ?? '');
            $host = (string) ($smtpConfig['host'] ?? '');
            $port = (string) ($smtpConfig['port'] ?? '');
            $username = (string) ($smtpConfig['username'] ?? '');
            $hasPassword = ((string) ($smtpConfig['password'] ?? '')) !== '';

            $this->line('  SMTP host: '.($host !== '' ? $host : '<fg=red>EMPTY</>'));
            $this->line('  SMTP port: '.($port !== '' ? $port : '<fg=red>EMPTY</>'));
            $this->line('  SMTP scheme: '.($scheme !== '' ? $scheme : '(auto/starttls)'));
            $this->line('  SMTP username: '.($username !== '' ? $username : '<fg=yellow>EMPTY</>'));
            $this->line('  SMTP password set: '.($hasPassword ? 'yes' : '<fg=yellow>no</>'));
        }

        $this->newLine();
        $this->line('Password reset delivery safety check');
        try {
            $recovery->assertSafeDelivery();
            $this->line('  <fg=green>PASS</> Mailer and sender pass PasswordRecoveryService::assertSafeDelivery()');
        } catch (Throwable $exception) {
            $this->error('  FAIL '.$exception->getMessage());
            $this->line('  Hint: In production, set MAIL_MAILER=smtp (and AUTH_OTP_MAILER=smtp) with a valid MAIL_FROM_ADDRESS, then run `php artisan config:clear`.');
            $ok = false;
        }

        $email = trim((string) $this->argument('email'));
        if ($email !== '') {
            $this->newLine();
            $this->line("Account inspection for: {$email}");
            $normalized = mb_strtolower($email);
            $user = User::query()->whereRaw('LOWER(email) = ?', [$normalized])->first();

            if (! $user instanceof User) {
                $this->warn('  User not found in `users` table.');
                if ($this->option('send')) {
                    $ok = $this->sendPlainTestEmail($email) && $ok;
                }
            } else {
                $eligible = $policy->isEligible($user);
                $pwdFlag = $user->password_login_enabled === null
                    ? 'NULL (legacy/backfill eligible)'
                    : ($user->password_login_enabled ? 'true' : 'false (Google-only)');

                $this->line("  User ID: {$user->id}");
                $this->line('  Email verified: '.($user->hasVerifiedEmail() ? 'yes' : 'no'));
                $this->line("  password_login_enabled: {$pwdFlag}");
                $this->line('  Eligible for password reset: '.($eligible ? '<fg=green>YES</>' : '<fg=red>NO</>'));

                if (! $eligible) {
                    $ok = false;
                } elseif ($this->option('send')) {
                    $ok = $this->sendPasswordResetLink($user) && $ok;
                }
            }
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    private function sendPasswordResetLink(User $user): bool
    {
        $this->newLine();
        $this->line('Sending live password reset link...');

        try {
            $status = Password::broker(config('auth.defaults.passwords'))->sendResetLink([
                'email' => $user->getEmailForPasswordReset(),
            ]);

            if ($status === Password::RESET_LINK_SENT) {
                $this->info('  SUCCESS: Password reset email accepted by mail transport.');

                return true;
            }

            $this->error("  FAILED: Broker status = {$status}");

            return false;
        } catch (Throwable $exception) {
            $this->error('  SMTP/Delivery Exception: '.$exception::class.': '.$exception->getMessage());

            return false;
        }
    }

    private function sendPlainTestEmail(string $email): bool
    {
        $this->newLine();
        $this->line("Sending plain SMTP test email to {$email}...");

        try {
            Mail::raw('Ini adalah email tes diagnostik SMTP dari NexaPOS.', function ($message) use ($email): void {
                $message->to($email)->subject('Tes Koneksi Email SMTP - NexaPOS');
            });

            $this->info('  SUCCESS: Test email accepted by mail transport.');

            return true;
        } catch (Throwable $exception) {
            $this->error('  SMTP/Delivery Exception: '.$exception::class.': '.$exception->getMessage());

            return false;
        }
    }
}
