<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\CashierLoginCode;
use App\Models\Device;
use App\Models\Outlet;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Devices\CashierLoginCodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashierCodeLoginTest extends TestCase
{
    use RefreshDatabase;

    private function createCloudBusinessWithOwner(): array
    {
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $business = Business::create([
            'name' => 'Kedai Kopi Test',
            'slug' => 'kedai-kopi-test-'.uniqid(),
            'status' => 'active',
        ]);
        $business->users()->attach($owner->id, ['role' => Business::ROLE_OWNER]);

        $outlet = Outlet::create([
            'business_id' => $business->id,
            'name' => 'Cabang Utama',
            'code' => 'MAIN-'.strtoupper(substr(uniqid(), -4)),
            'is_primary' => true,
            'status' => 'active',
        ]);

        Subscription::factory()->cloud()->create([
            'business_id' => $business->id,
        ]);

        return [$owner, $business, $outlet];
    }

    public function test_owner_can_create_cashier_without_email_and_cashier_can_login_with_code_and_auto_pair(): void
    {
        [$owner, $business, $outlet] = $this->createCloudBusinessWithOwner();

        $response = $this->actingAs($owner)
            ->withSession(['dashboard.current_business_id' => $business->id])
            ->post(route('users.invitations.store'), [
                'mode' => 'cashier_code',
                'name' => 'Kasir Pagi',
                'outlet_id' => $outlet->id,
            ]);

        $response->assertRedirect(route('users.index'));
        $response->assertSessionHas('cashier_login_code');

        $flashed = session('cashier_login_code');
        $this->assertNotEmpty($flashed['code']);
        $this->assertSame(CashierLoginCode::CODE_LENGTH, strlen($flashed['code']));
        $this->assertSame('Kasir Pagi', $flashed['user_name']);

        $cashier = User::findOrFail($flashed['user_id']);
        $this->assertFalse($cashier->password_login_enabled);
        $this->assertStringEndsWith('@kasir.local', $cashier->email);

        // Reset web session guard from actingAs($owner) before testing mobile Bearer auth.
        $this->app['auth']->forgetGuards();

        // Cashier logs into POS Mobile using ONLY the 6-character code + device info.
        $deviceIdentifier = 'dev-cashier-12345678';
        $loginResponse = $this->postJson('/api/v2/auth/cashier-code', [
            'code' => strtolower($flashed['code']),
            'device_identifier' => $deviceIdentifier,
            'device_name' => 'HP Kasir Depan',
            'platform' => 'android',
            'app_version' => '1.2.0',
        ]);

        $loginResponse->assertOk()
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.id', $cashier->id)
            ->assertJsonPath('data.user.name', 'Kasir Pagi')
            ->assertJsonPath('data.business_id', $business->id)
            ->assertJsonPath('data.outlet_id', $outlet->id)
            ->assertJsonPath('data.device.identifier', $deviceIdentifier)
            ->assertJsonPath('data.device.outlet_id', $outlet->id);

        $token = $loginResponse->json('data.token');
        $this->assertNotEmpty($token);

        // Device is automatically registered & paired in database.
        $this->assertDatabaseHas('devices', [
            'business_id' => $business->id,
            'outlet_id' => $outlet->id,
            'identifier' => $deviceIdentifier,
            'paired_user_id' => $cashier->id,
            'status' => Device::STATUS_ACTIVE,
        ]);

        // Token works immediately on /api/mobile/context and already includes device_context.
        $contextResponse = $this->withToken($token)
            ->getJson('/api/mobile/context?device_identifier='.$deviceIdentifier);

        $contextResponse->assertOk()
            ->assertJsonPath('data.businesses.0.id', $business->id)
            ->assertJsonPath('data.businesses.0.role', Business::ROLE_CASHIER)
            ->assertJsonPath('data.businesses.0.device_context.identifier', $deviceIdentifier)
            ->assertJsonPath('data.businesses.0.device_context.outlet_id', $outlet->id);

        // Reusing the same single-use code is rejected with 409.
        $reuseResponse = $this->postJson('/api/v2/auth/cashier-code', [
            'code' => $flashed['code'],
            'device_identifier' => 'dev-cashier-other-999',
        ]);

        $reuseResponse->assertStatus(409)
            ->assertJsonPath('code', 'CASHIER_CODE_ALREADY_USED');
    }

    public function test_regenerating_code_revokes_previous_code_and_expired_code_is_rejected(): void
    {
        [$owner, $business, $outlet] = $this->createCloudBusinessWithOwner();

        $cashier = User::factory()->create(['email_verified_at' => now()]);
        $business->users()->attach($cashier->id, [
            'role' => Business::ROLE_CASHIER,
            'outlet_id' => $outlet->id,
        ]);

        $service = app(CashierLoginCodeService::class);
        $first = $service->issue($business, $cashier, $outlet->id, $owner);
        $second = $service->issue($business, $cashier, $outlet->id, $owner);

        // First code was automatically revoked.
        $revokedResponse = $this->postJson('/api/v2/auth/cashier-code', [
            'code' => $first['code'],
            'device_identifier' => 'dev-cashier-revoked1',
        ]);
        $revokedResponse->assertStatus(410)
            ->assertJsonPath('code', 'CASHIER_CODE_REVOKED');

        // Expire the second code manually.
        $second['loginCode']->forceFill(['expires_at' => now()->subMinute()])->save();

        $expiredResponse = $this->postJson('/api/v2/auth/cashier-code', [
            'code' => $second['code'],
            'device_identifier' => 'dev-cashier-expired1',
        ]);
        $expiredResponse->assertStatus(410)
            ->assertJsonPath('code', 'CASHIER_CODE_EXPIRED');
    }

    public function test_invalid_code_is_rejected_with_422(): void
    {
        $response = $this->postJson('/api/v2/auth/cashier-code', [
            'code' => 'ABC999',
            'device_identifier' => 'dev-cashier-invalid1',
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('code', 'CASHIER_CODE_INVALID');
    }

    public function test_owner_can_generate_6_char_login_code_for_existing_cashier_via_endpoint(): void
    {
        [$owner, $business, $outlet] = $this->createCloudBusinessWithOwner();

        $cashier = User::factory()->create(['email_verified_at' => now()]);
        $business->users()->attach($cashier->id, [
            'role' => Business::ROLE_CASHIER,
            'outlet_id' => $outlet->id,
        ]);

        $res = $this->actingAs($owner)
            ->withSession(['dashboard.current_business_id' => $business->id])
            ->postJson(route('users.members.device-code', $cashier->id), [
                'outlet_id' => $outlet->id,
            ]);

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('user_id', $cashier->id)
            ->assertJsonPath('outlet_id', $outlet->id);

        $code = $res->json('code');
        $this->assertSame(CashierLoginCode::CODE_LENGTH, strlen((string) $code));
    }
}
