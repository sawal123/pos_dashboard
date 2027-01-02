<?php

namespace Tests\Feature\Api;

use App\Models\Business;
use App\Models\BusinessInvitation;
use App\Models\CashierLoginCode;
use App\Models\Outlet;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileBusinessMembersAndVersionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: Business, 1: User, 2: User, 3: User, 4: Outlet, 5: Outlet}
     */
    private function setupBusinessTeam(): array
    {
        $owner = User::factory()->create(['name' => 'Owner Utama', 'email_verified_at' => now()]);
        $member = User::factory()->create(['name' => 'Staf Admin', 'email_verified_at' => now()]);
        $cashier = User::factory()->create(['name' => 'Kasir Laksana', 'email_verified_at' => now()]);

        $business = Business::factory()->create(['name' => 'Temuan Space']);
        Subscription::factory()->cloud()->create(['business_id' => $business->id]);

        $primaryOutlet = Outlet::factory()->create([
            'business_id' => $business->id,
            'name' => 'Temuan Space Laksana',
            'is_primary' => true,
            'status' => 'active',
        ]);
        $secondOutlet = Outlet::factory()->create([
            'business_id' => $business->id,
            'name' => 'USU',
            'is_primary' => false,
            'status' => 'active',
        ]);
        Subscription::factory()->cloud()->create([
            'business_id' => $business->id,
            'outlet_id' => $secondOutlet->id,
        ]);

        $business->users()->attach($owner->id, ['role' => Business::ROLE_OWNER, 'outlet_id' => null]);
        $business->users()->attach($member->id, ['role' => Business::ROLE_MEMBER, 'outlet_id' => null]);
        $business->users()->attach($cashier->id, ['role' => Business::ROLE_CASHIER, 'outlet_id' => $primaryOutlet->id]);

        return [$business, $owner, $member, $cashier, $primaryOutlet, $secondOutlet];
    }

    public function test_public_mobile_version_endpoint_returns_expected_contract(): void
    {
        $this->getJson('/api/mobile/version?platform=android')
            ->assertOk()
            ->assertJsonStructure([
                'latest_version',
                'latest_version_code',
                'min_version_code',
                'force_update',
                'download_url',
                'release_notes',
            ])
            ->assertJsonPath('latest_version', config('mobile.android.latest_version'))
            ->assertJsonPath('latest_version_code', config('mobile.android.latest_version_code'))
            ->assertJsonPath('min_version_code', config('mobile.android.min_version_code'))
            ->assertJsonPath('force_update', false);
    }

    public function test_only_owner_with_mobile_token_can_list_members_invitations_and_outlets(): void
    {
        [$business, $owner, $member, $cashier, $primaryOutlet] = $this->setupBusinessTeam();

        BusinessInvitation::create([
            'business_id' => $business->id,
            'invited_by' => $owner->id,
            'outlet_id' => $primaryOutlet->id,
            'email' => 'kasirbaru@gmail.com',
            'role' => BusinessInvitation::ROLE_CASHIER,
            'token_hash' => BusinessInvitation::hashToken(BusinessInvitation::generateToken()),
            'status' => BusinessInvitation::STATUS_PENDING,
            'active_key' => BusinessInvitation::activeKeyFor((int) $business->id, 'kasirbaru@gmail.com'),
            'expires_at' => now()->addDays(7),
        ]);

        // Unauthenticated -> 401
        $this->getJson("/api/mobile/businesses/{$business->id}/members")
            ->assertStatus(401);

        // Cashier -> 403
        Sanctum::actingAs($cashier, ['mobile']);
        $this->getJson("/api/mobile/businesses/{$business->id}/members")
            ->assertStatus(403)
            ->assertJsonPath('code', 'FORBIDDEN_CASHIER');

        // Member -> 403
        Sanctum::actingAs($member, ['mobile']);
        $this->getJson("/api/mobile/businesses/{$business->id}/members")
            ->assertStatus(403);

        // Owner -> 200
        Sanctum::actingAs($owner, ['mobile']);
        $response = $this->getJson("/api/mobile/businesses/{$business->id}/members")
            ->assertOk();

        $this->assertCount(3, $response->json('data.members'));
        $this->assertCount(1, $response->json('data.invitations'));
        $this->assertCount(2, $response->json('data.outlets'));
        $response->assertJsonPath('data.invitations.0.email', 'kasirbaru@gmail.com');
        $response->assertJsonPath('data.invitations.0.outlet_name', 'Temuan Space Laksana');
    }

    public function test_owner_can_issue_cashier_login_code_from_mobile_api(): void
    {
        [$business, $owner, $member, $cashier, $primaryOutlet, $secondOutlet] = $this->setupBusinessTeam();

        Sanctum::actingAs($owner, ['mobile']);

        $response = $this->postJson("/api/mobile/businesses/{$business->id}/members/{$cashier->id}/login-code", [
            'outlet_id' => $secondOutlet->id,
        ])->assertOk();

        $response->assertJsonPath('success', true)
            ->assertJsonPath('user_id', $cashier->id)
            ->assertJsonPath('user_name', 'Kasir Laksana')
            ->assertJsonPath('outlet_id', $secondOutlet->id)
            ->assertJsonPath('outlet_name', 'USU')
            ->assertJsonPath('ttl_minutes', CashierLoginCode::TTL_MINUTES);

        $code = (string) $response->json('code');
        $this->assertSame(CashierLoginCode::CODE_LENGTH, strlen($code));

        // Non-cashier member rejected with 422
        $this->postJson("/api/mobile/businesses/{$business->id}/members/{$member->id}/login-code")
            ->assertStatus(422)
            ->assertJsonPath('code', 'CASHIER_ROLE_REQUIRED');
    }

    public function test_owner_can_invite_change_role_and_remove_member_from_mobile_api(): void
    {
        Mail::fake();

        [$business, $owner, $member, $cashier, $primaryOutlet, $secondOutlet] = $this->setupBusinessTeam();

        Sanctum::actingAs($owner, ['mobile']);

        // 1. Invite new cashier
        $this->postJson("/api/mobile/businesses/{$business->id}/invitations", [
            'email' => 'kasir2@example.com',
            'role' => 'cashier',
            'outlet_id' => $primaryOutlet->id,
        ])->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.email', 'kasir2@example.com')
            ->assertJsonPath('data.role', 'cashier')
            ->assertJsonPath('data.outlet_id', $primaryOutlet->id)
            ->assertJsonPath('data.status', 'pending');

        // 2. Change role member -> cashier with outlet
        $this->patchJson("/api/mobile/businesses/{$business->id}/members/{$member->id}/role", [
            'role' => 'cashier',
            'outlet_id' => $secondOutlet->id,
        ])->assertOk()
            ->assertJsonPath('success', true);

        $updatedPivot = $business->users()->where('users.id', $member->id)->firstOrFail()->pivot;
        $this->assertSame(Business::ROLE_CASHIER, $updatedPivot->role);
        $this->assertSame($secondOutlet->id, (int) $updatedPivot->outlet_id);

        // 3. Owner cannot remove self -> 422
        $this->deleteJson("/api/mobile/businesses/{$business->id}/members/{$owner->id}")
            ->assertStatus(422);

        // 4. Owner can remove cashier -> 200
        $this->deleteJson("/api/mobile/businesses/{$business->id}/members/{$cashier->id}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertFalse($business->users()->where('users.id', $cashier->id)->exists());
    }
}
