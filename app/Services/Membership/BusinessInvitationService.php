<?php

namespace App\Services\Membership;

use App\Mail\BusinessInvitationMail;
use App\Models\Business;
use App\Models\BusinessInvitation;
use App\Models\MembershipAuditLog;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Owner-driven member invitation lifecycle (DASH-10B1).
 *
 * Invariants enforced here:
 *  - Only the `member` role may be invited.
 *  - A token is random, stored hashed (sha256), single-use, time-limited and
 *    revocable; the plaintext value is only ever handed to the mailer.
 *  - At most one pending invitation per business + email, guaranteed by the
 *    database unique `active_key` constraint and surfaced as a validation
 *    error (never a 500) when concurrent requests race.
 *  - Email is queued only after the database transaction has committed, and
 *    the queued payload is encrypted by {@see BusinessInvitationMail}.
 */
class BusinessInvitationService
{
    public function __construct(
        private readonly MembershipAuditLogger $audit,
    ) {}

    /**
     * Create a pending invitation for the given email.
     *
     * @return array{invitation: BusinessInvitation, token: string}
     *
     * @throws ValidationException
     */
    public function invite(
        User $actor,
        Business $business,
        string $email,
        string $role = BusinessInvitation::ROLE_MEMBER,
        ?int $outletId = null,
    ): array {
        $email = Str::lower(trim($email));
        $this->assertRoleAllowed($role);

        if ($this->emailAlreadyMember($business, $email)) {
            throw ValidationException::withMessages([
                'email' => 'Email ini sudah menjadi anggota bisnis aktif.',
            ]);
        }

        try {
            /** @var array{0: BusinessInvitation, 1: string} $result */
            $result = DB::transaction(function () use ($actor, $business, $email, $role, $outletId): array {
                $this->expireStaleInvitations($business, $email);

                $existing = BusinessInvitation::query()
                    ->forBusiness((int) $business->id)
                    ->where('email', $email)
                    ->where('status', BusinessInvitation::STATUS_PENDING)
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    throw ValidationException::withMessages([
                        'email' => 'Sudah ada undangan yang menunggu untuk email ini. Kirim ulang atau batalkan dulu.',
                    ]);
                }

                $token = BusinessInvitation::generateToken();

                $invitation = BusinessInvitation::create([
                    'business_id' => $business->id,
                    'invited_by' => $actor->id,
                    'outlet_id' => $role === BusinessInvitation::ROLE_CASHIER ? $outletId : null,
                    'email' => $email,
                    'role' => $role,
                    'token_hash' => BusinessInvitation::hashToken($token),
                    'status' => BusinessInvitation::STATUS_PENDING,
                    'active_key' => BusinessInvitation::activeKeyFor((int) $business->id, $email),
                    'expires_at' => now()->addDays(BusinessInvitation::TTL_DAYS),
                ]);

                $this->audit->record(
                    $business,
                    $actor,
                    MembershipAuditLog::ACTION_INVITATION_CREATED,
                    null,
                    $email,
                    ['role' => $role, 'invitation_id' => $invitation->id],
                );

                return [$invitation, $token];
            });
        } catch (UniqueConstraintViolationException $exception) {
            $this->failOnDuplicateActiveInvitation($exception);
        }

        [$invitation, $token] = $result;

        // Queued after commit; the payload is encrypted and the plaintext
        // token never touches the database, session, queue payload or logs.
        $this->queueInvitationMail($invitation, $token);

        return ['invitation' => $invitation, 'token' => $token];
    }

    /**
     * Directly register a new user with password and attach to business.
     *
     * @throws ValidationException
     */
    public function registerDirectly(
        User $actor,
        Business $business,
        string $name,
        string $email,
        string $password,
        string $role = BusinessInvitation::ROLE_MEMBER,
        ?int $outletId = null,
    ): User {
        $email = Str::lower(trim($email));
        $this->assertRoleAllowed($role);

        if ($this->emailAlreadyMember($business, $email)) {
            throw ValidationException::withMessages([
                'email' => 'Pengguna dengan email ini sudah menjadi anggota bisnis aktif.',
            ]);
        }

        $existing = User::query()->where('email', $email)->first();
        if ($existing !== null) {
            throw ValidationException::withMessages([
                'email' => 'Email ini sudah terdaftar di sistem. Silakan gunakan opsi "Kirim Undangan" agar pemilik akun dapat bergabung.',
            ]);
        }

        return DB::transaction(function () use ($actor, $business, $name, $email, $password, $role, $outletId): User {
            $user = User::create([
                'name' => trim($name),
                'email' => $email,
                'password' => $password,
                'password_login_enabled' => true,
            ]);

            $user->forceFill(['email_verified_at' => now()])->save();

            $business->users()->attach($user->id, [
                'role' => $role,
                'outlet_id' => $role === BusinessInvitation::ROLE_CASHIER ? $outletId : null,
            ]);

            BusinessInvitation::query()
                ->forBusiness((int) $business->id)
                ->where('email', $email)
                ->where('status', BusinessInvitation::STATUS_PENDING)
                ->update([
                    'status' => BusinessInvitation::STATUS_ACCEPTED,
                    'active_key' => null,
                ]);

            $this->audit->record(
                $business,
                $actor,
                MembershipAuditLog::ACTION_MEMBER_DIRECTLY_REGISTERED,
                $user,
                $email,
                ['role' => $role],
            );

            return $user;
        });
    }

    /**
     * Create a passwordless cashier account (name + outlet only, no email/password needed).
     * The cashier logs into POS Mobile using a 6-character login code issued by the owner.
     */
    public function createCashierWithoutEmail(
        User $actor,
        Business $business,
        string $name,
        int $outletId,
    ): User {
        return DB::transaction(function () use ($actor, $business, $name, $outletId): User {
            $syntheticEmail = 'kasir.'.strtolower((string) Str::ulid()).'@kasir.local';

            $user = User::create([
                'name' => trim($name),
                'email' => $syntheticEmail,
                'password' => Str::random(40),
                'password_login_enabled' => false,
            ]);

            $user->forceFill(['email_verified_at' => now()])->save();

            $business->users()->attach($user->id, [
                'role' => BusinessInvitation::ROLE_CASHIER,
                'outlet_id' => $outletId,
            ]);

            $this->audit->record(
                $business,
                $actor,
                MembershipAuditLog::ACTION_MEMBER_DIRECTLY_REGISTERED,
                $user,
                $syntheticEmail,
                ['role' => BusinessInvitation::ROLE_CASHIER, 'mode' => 'cashier_code'],
            );

            return $user;
        });
    }

    /**
     * Rotate the token and extend the expiry of a pending invitation.
     *
     * @return array{invitation: BusinessInvitation, token: string}
     *
     * @throws ValidationException
     */
    public function resend(User $actor, BusinessInvitation $invitation): array
    {
        /** @var array{0: BusinessInvitation, 1: string} $result */
        $result = DB::transaction(function () use ($actor, $invitation): array {
            $locked = BusinessInvitation::query()
                ->whereKey($invitation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->effectiveStatus() !== BusinessInvitation::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'invitation' => 'Hanya undangan yang masih menunggu yang dapat dikirim ulang.',
                ]);
            }

            $business = $locked->business;
            if ($business === null) {
                throw ValidationException::withMessages([
                    'invitation' => 'Bisnis undangan tidak ditemukan.',
                ]);
            }

            $token = BusinessInvitation::generateToken();

            $locked->forceFill([
                'token_hash' => BusinessInvitation::hashToken($token),
                'expires_at' => now()->addDays(BusinessInvitation::TTL_DAYS),
                'active_key' => BusinessInvitation::activeKeyFor((int) $locked->business_id, (string) $locked->email),
            ])->save();

            $this->audit->record(
                $business,
                $actor,
                MembershipAuditLog::ACTION_INVITATION_RESENT,
                null,
                (string) $locked->email,
                ['role' => $locked->role, 'invitation_id' => $locked->id],
            );

            return [$locked, $token];
        });

        [$invitation, $token] = $result;

        $this->queueInvitationMail($invitation, $token);

        return ['invitation' => $invitation, 'token' => $token];
    }

    /**
     * Revoke a pending invitation.
     *
     * @throws ValidationException
     */
    public function revoke(User $actor, BusinessInvitation $invitation): void
    {
        DB::transaction(function () use ($actor, $invitation): void {
            $locked = BusinessInvitation::query()
                ->whereKey($invitation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isPending()) {
                throw ValidationException::withMessages([
                    'invitation' => 'Undangan ini tidak dapat dibatalkan.',
                ]);
            }

            $business = $locked->business;
            if ($business === null) {
                throw ValidationException::withMessages([
                    'invitation' => 'Bisnis undangan tidak ditemukan.',
                ]);
            }

            $locked->markRevoked();

            $this->audit->record(
                $business,
                $actor,
                MembershipAuditLog::ACTION_INVITATION_REVOKED,
                null,
                (string) $locked->email,
                ['role' => $locked->role, 'invitation_id' => $locked->id],
            );
        });
    }

    /**
     * Accept an invitation as the authenticated, verified user.
     *
     * Runs inside a transaction with a row lock so the same invitation cannot be
     * accepted twice and duplicate membership rows are impossible.
     *
     * @throws ValidationException
     */
    public function accept(User $user, BusinessInvitation $invitation): Business
    {
        /** @var Business $business */
        $business = DB::transaction(function () use ($user, $invitation): Business {
            $locked = BusinessInvitation::query()
                ->whereKey($invitation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isUsable()) {
                throw ValidationException::withMessages([
                    'invitation' => 'Undangan ini sudah tidak berlaku.',
                ]);
            }

            if (! hash_equals(Str::lower((string) $locked->email), Str::lower((string) $user->email))) {
                throw ValidationException::withMessages([
                    'invitation' => 'Undangan ini ditujukan untuk alamat email yang berbeda.',
                ]);
            }

            $business = $locked->business;
            if ($business === null) {
                throw ValidationException::withMessages([
                    'invitation' => 'Bisnis undangan tidak ditemukan.',
                ]);
            }

            $existingRole = DB::table('business_user')
                ->where('business_id', $business->id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->value('role');

            if ($existingRole === null) {
                $business->users()->attach($user->id, [
                    'role' => $locked->role,
                    'outlet_id' => $locked->outlet_id,
                ]);
            }

            $locked->markAccepted();

            $this->audit->record(
                $business,
                $user,
                MembershipAuditLog::ACTION_INVITATION_ACCEPTED,
                $user,
                (string) $locked->email,
                [
                    'role' => $locked->role,
                    'invitation_id' => $locked->id,
                    'was_verified' => $user->email_verified_at !== null,
                ],
            );

            return $business;
        });

        return $business;
    }

    /**
     * Queue the invitation email. It is encrypted at rest (see
     * {@see BusinessInvitationMail}) and is only queued after the surrounding
     * transaction has committed.
     */
    private function queueInvitationMail(BusinessInvitation $invitation, string $token): void
    {
        Mail::to($invitation->email)->queue(new BusinessInvitationMail($invitation, $token));
    }

    /**
     * Convert a duplicate `active_key` violation (two concurrent requests for
     * the same business + email) into a validation error. Any other unique
     * violation — e.g. the random token hash — is still a genuine failure.
     *
     * @throws ValidationException
     */
    private function failOnDuplicateActiveInvitation(UniqueConstraintViolationException $exception): never
    {
        if (! str_contains($exception->getMessage(), 'active_key')) {
            throw $exception;
        }

        throw ValidationException::withMessages([
            'email' => 'Sudah ada undangan yang menunggu untuk email ini. Kirim ulang atau batalkan dulu.',
        ]);
    }

    /**
     * Persist `expired` for a business/email pair whose pending rows are past
     * their expiry, so a fresh invitation can be issued.
     */
    private function expireStaleInvitations(Business $business, string $email): void
    {
        BusinessInvitation::query()
            ->forBusiness((int) $business->id)
            ->where('email', $email)
            ->where('status', BusinessInvitation::STATUS_PENDING)
            ->where('expires_at', '<=', now())
            ->get()
            ->each(fn (BusinessInvitation $invitation) => $invitation->markExpired());
    }

    private function emailAlreadyMember(Business $business, string $email): bool
    {
        return DB::table('business_user')
            ->join('users', 'users.id', '=', 'business_user.user_id')
            ->where('business_user.business_id', $business->id)
            ->whereRaw('LOWER(users.email) = ?', [$email])
            ->exists();
    }

    /**
     * @throws ValidationException
     */
    private function assertRoleAllowed(string $role): void
    {
        if (! in_array($role, BusinessInvitation::ROLES, true)) {
            throw ValidationException::withMessages([
                'role' => 'Peran undangan yang didukung adalah Anggota atau Kasir.',
            ]);
        }
    }
}
