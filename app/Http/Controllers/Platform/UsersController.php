<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\User;
use App\Services\Platform\PlatformAuditLogger;
use App\Support\PlatformAuditAction;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class UsersController extends Controller
{
    /**
     * Display a listing of platform users with search, filtering, and pagination.
     */
    public function index(Request $request): View
    {
        $query = User::query()
            ->withCount('businesses')
            ->with(['businesses' => function ($bQuery) {
                $bQuery->select('businesses.id', 'businesses.name', 'businesses.slug', 'businesses.status', 'businesses.business_type')
                    ->withPivot('role', 'created_at')
                    ->orderBy('name');
            }]);

        // Search by user name, email, or associated business name
        $search = trim((string) $request->input('q', ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhereHas('businesses', function ($bQuery) use ($search) {
                        $bQuery->where('name', 'like', "%{$search}%");
                    });
            });
        }

        // Filter by user account type
        $type = $request->input('type');
        if ($type === 'platform_admin') {
            $query->where('is_platform_admin', true);
        } elseif ($type === 'business_user') {
            $query->where('is_platform_admin', false)->whereHas('businesses');
        } elseif ($type === 'unconnected') {
            $query->where('is_platform_admin', false)->whereDoesntHave('businesses');
        }

        // Filter by email verification status
        $verification = $request->input('verification');
        if ($verification === 'verified') {
            $query->whereNotNull('email_verified_at');
        } elseif ($verification === 'unverified') {
            $query->whereNull('email_verified_at');
        }

        $users = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('platform.users.index', [
            'users' => $users,
            'filters' => [
                'q' => $search,
                'type' => $type,
                'verification' => $verification,
            ],
        ]);
    }

    /**
     * Store a newly created platform user.
     */
    public function store(
        Request $request,
        PlatformAuditLogger $auditLogger,
    ): RedirectResponse {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'is_platform_admin' => ['nullable', 'boolean'],
            'verify_email' => ['nullable', 'boolean'],
        ]);

        $isPlatformAdmin = (bool) ($validated['is_platform_admin'] ?? false);
        $verifyEmail = (bool) ($validated['verify_email'] ?? true);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'password_login_enabled' => true,
        ]);

        $user->forceFill([
            'is_platform_admin' => $isPlatformAdmin,
            'email_verified_at' => $verifyEmail ? now() : null,
        ])->save();

        /** @var User $actor */
        $actor = $request->user();
        $auditLogger->record(
            actor: $actor,
            action: PlatformAuditAction::USER_CREATED,
            targetType: PlatformAuditAction::TARGET_USER,
            targetId: $user->id,
            targetLabel: $user->name,
            businessId: null,
            before: null,
            after: [
                'name' => $user->name,
                'email' => $user->email,
                'is_platform_admin' => $user->is_platform_admin,
                'email_verified' => $user->email_verified_at !== null,
            ],
        );

        return redirect()->route('platform.users.index')
            ->with('status', "Akun pengguna '{$user->name}' ({$user->email}) berhasil dibuat.");
    }

    /**
     * Return JSON details for quick modal preview.
     */
    public function detail(User $user): JsonResponse
    {
        $user->load([
            'businesses' => function ($query) {
                $query->select('businesses.id', 'businesses.name', 'businesses.slug', 'businesses.status', 'businesses.business_type')
                    ->withPivot('role', 'created_at')
                    ->orderBy('name');
            },
        ]);
        $user->loadCount('businesses');

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'initials' => $user->initials(),
            'is_platform_admin' => (bool) $user->is_platform_admin,
            'email_verified_at' => $user->email_verified_at ? $user->email_verified_at->format('d M Y, H:i') : null,
            'is_email_verified' => $user->email_verified_at !== null,
            'businesses_count' => $user->businesses_count,
            'created_at' => $user->created_at ? $user->created_at->format('d M Y, H:i') : '-',
            'updated_at' => $user->updated_at ? $user->updated_at->format('d M Y, H:i') : '-',
            'show_url' => route('platform.users.show', $user),
            'businesses' => $user->businesses->map(function (Business $b): array {
                $pivot = $b->getRelationValue('pivot');
                $role = $pivot instanceof Pivot && is_string($pivot->getAttribute('role'))
                    ? $pivot->getAttribute('role')
                    : '';
                $joinedAtRaw = $pivot instanceof Pivot ? $pivot->getAttribute('created_at') : null;
                $joinedAt = ($joinedAtRaw instanceof \DateTimeInterface || is_string($joinedAtRaw))
                    ? Carbon::parse($joinedAtRaw)->format('d M Y')
                    : '-';

                return [
                    'id' => $b->id,
                    'name' => $b->name,
                    'slug' => $b->slug,
                    'status' => $b->status,
                    'business_type' => $b->businessTypeLabel(),
                    'role' => $role,
                    'role_label' => Business::roleLabel($role),
                    'joined_at' => $joinedAt,
                    'url' => route('platform.businesses.show', $b),
                ];
            }),
        ]);
    }

    /**
     * Display the specified user detail with business memberships.
     */
    public function show(User $user): View
    {
        $user->load([
            'businesses' => function ($query) {
                $query->select('businesses.id', 'businesses.name', 'businesses.slug', 'businesses.status', 'businesses.business_type')
                    ->withPivot('role', 'created_at')
                    ->orderBy('name');
            },
        ]);

        $user->loadCount('businesses');

        return view('platform.users.show', [
            'user' => $user,
        ]);
    }

    /**
     * Update platform-managed account fields.
     */
    public function update(
        Request $request,
        User $user,
        PlatformAuditLogger $auditLogger,
    ): RedirectResponse {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user)],
            'is_platform_admin' => ['required', 'boolean'],
        ]);

        if ($user->is($request->user()) && ! (bool) $validated['is_platform_admin']) {
            return back()->with('error', 'Akun Platform Admin yang sedang digunakan tidak boleh menurunkan hak akses dirinya sendiri.');
        }

        if ($user->is_platform_admin && ! (bool) $validated['is_platform_admin']
            && User::query()->where('is_platform_admin', true)->count() <= 1) {
            return back()->with('error', 'Platform harus memiliki minimal satu Platform Admin.');
        }

        $before = [
            'name' => $user->name,
            'email' => $user->email,
            'is_platform_admin' => $user->is_platform_admin,
        ];

        $user->forceFill([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'is_platform_admin' => (bool) $validated['is_platform_admin'],
            'email_verified_at' => $user->email === $validated['email'] ? $user->email_verified_at : null,
        ])->save();

        /** @var User $actor */
        $actor = $request->user();
        $auditLogger->record(
            actor: $actor,
            action: PlatformAuditAction::USER_UPDATED,
            targetType: PlatformAuditAction::TARGET_USER,
            targetId: $user->id,
            targetLabel: $user->name,
            businessId: null,
            before: $before,
            after: [
                'name' => $user->name,
                'email' => $user->email,
                'is_platform_admin' => $user->is_platform_admin,
            ],
        );

        return redirect()->route('platform.users.show', $user)
            ->with('status', 'Data pengguna berhasil diperbarui.');
    }

    /**
     * Manually mark a user's email address as verified (Platform Admin only).
     */
    public function verifyEmail(
        Request $request,
        User $user,
        PlatformAuditLogger $auditLogger,
    ): RedirectResponse {
        if ($user->email_verified_at !== null) {
            return back()->with('status', "Email {$user->email} sudah terverifikasi.");
        }

        $user->forceFill([
            'email_verified_at' => now(),
        ])->save();

        /** @var User $actor */
        $actor = $request->user();
        $auditLogger->record(
            actor: $actor,
            action: PlatformAuditAction::USER_UPDATED,
            targetType: PlatformAuditAction::TARGET_USER,
            targetId: $user->id,
            targetLabel: $user->name,
            businessId: null,
            before: ['email_verified' => false],
            after: ['email_verified' => true],
        );

        return back()->with('status', "Email {$user->email} berhasil diverifikasi.");
    }

    /**
     * Delete an unassigned user. Business memberships are blocked to prevent
     * accidentally orphaning a business owner or staff history.
     */
    public function destroy(
        Request $request,
        User $user,
        PlatformAuditLogger $auditLogger,
    ): RedirectResponse {
        if ($user->is($request->user())) {
            return back()->with('error', 'Akun Platform Admin yang sedang digunakan tidak boleh dihapus.');
        }

        if ($user->businesses()->exists()) {
            return back()->with('error', 'Pengguna masih terhubung ke bisnis. Lepaskan semua keanggotaan terlebih dahulu.');
        }

        if ($user->is_platform_admin && User::query()->where('is_platform_admin', true)->count() <= 1) {
            return back()->with('error', 'Platform harus memiliki minimal satu Platform Admin.');
        }

        $before = [
            'name' => $user->name,
            'email' => $user->email,
            'is_platform_admin' => $user->is_platform_admin,
        ];
        $userId = $user->id;
        $userName = $user->name;

        /** @var User $actor */
        $actor = $request->user();
        DB::transaction(function () use ($user, $auditLogger, $actor, $userId, $userName, $before): void {
            $auditLogger->record(
                actor: $actor,
                action: PlatformAuditAction::USER_DELETED,
                targetType: PlatformAuditAction::TARGET_USER,
                targetId: $userId,
                targetLabel: $userName,
                businessId: null,
                before: $before,
                after: null,
                metadata: ['destructive_action' => true],
            );
            $user->delete();
        });

        return redirect()->route('platform.users.index')
            ->with('status', "Pengguna '{$userName}' berhasil dihapus.");
    }
}
