<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Password;

class AuthSecurityTest extends AuthTestCase
{
    public function test_protected_routes_require_a_token_and_answer_json_401(): void
    {
        $this->getJson('/api/user/current')
            ->assertStatus(401)
            ->assertJson(['message' => 'Requires authentication']);
    }

    public function test_forged_unsigned_token_is_rejected(): void
    {
        $alice = $this->makeUser('alice@example.com');
        $admin = $this->makeUser('admin@example.com', true);

        // Take a real token and swap the payload for the admin's id, keeping the old signature.
        [$header, , $signature] = explode('.', $this->tokenFor($alice));
        $payload = rtrim(strtr(base64_encode(json_encode([
            'sub' => (string) $admin->id,
            'tv' => 0,
            'exp' => time() + 3600,
        ])), '+/', '-_'), '=');
        $forged = "$header.$payload.$signature";

        $this->withJwt($forged)->getJson('/api/user/all')->assertStatus(401);
        $this->withJwt($forged)->getJson('/api/user/current')->assertStatus(401);
    }

    public function test_user_list_does_not_leak_password_or_remember_token(): void
    {
        $admin = $this->makeUser('admin@example.com', true);
        $this->makeUser('alice@example.com');

        $response = $this->actingAsJwt($admin)->getJson('/api/user/all')->assertOk();

        $this->assertCount(2, $response->json());
        $this->assertArrayNotHasKey('password', $response->json()[0]);
        $this->assertArrayNotHasKey('remember_token', $response->json()[0]);
        $this->assertArrayNotHasKey('token_version', $response->json()[0]);
        $this->assertStringNotContainsString('$2y$', $response->getContent());
    }

    public function test_create_user_does_not_return_password_hash_and_validates(): void
    {
        $admin = $this->makeUser('admin@example.com', true);

        $response = $this->actingAsJwt($admin)->postJson('/api/user', [
            'email' => 'new@example.com',
            'name' => 'New Artist',
            'password' => 'long-enough-password',
        ])->assertCreated();

        $this->assertArrayNotHasKey('password', $response->json('user'));
        $this->assertStringNotContainsString('$2y$', $response->getContent());

        $this->actingAsJwt($admin)->postJson('/api/user', ['email' => 'not-an-email'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'name', 'password']);
    }

    public function test_admin_routes_reject_non_admins(): void
    {
        $alice = $this->makeUser('alice@example.com');

        $this->actingAsJwt($alice)->getJson('/api/user/all')->assertStatus(403)->assertJsonStructure(['message']);
    }

    public function test_get_and_update_user_return_404_when_missing(): void
    {
        $admin = $this->makeUser('admin@example.com', true);

        $this->actingAsJwt($admin)->getJson('/api/user/999')->assertNotFound()->assertJsonStructure(['message']);
        $this->actingAsJwt($admin)->putJson('/api/user/999', ['user' => ['name' => 'X']])->assertNotFound();
    }

    public function test_update_user_returns_the_updated_user(): void
    {
        $admin = $this->makeUser('admin@example.com', true);
        $alice = $this->makeUser('alice@example.com');

        $this->actingAsJwt($admin)->putJson("/api/user/{$alice->id}", ['user' => ['name' => 'Alice Renamed']])
            ->assertOk()
            ->assertJson(['id' => $alice->id, 'name' => 'Alice Renamed'])
            ->assertJsonMissingPath('password');

        $this->actingAsJwt($admin)->putJson("/api/user/{$alice->id}", ['user' => []])->assertStatus(422);
    }

    public function test_change_password_returns_new_token_and_revokes_the_old_one(): void
    {
        $alice = $this->makeUser('alice@example.com', false, 'old-password-1');
        $oldToken = $this->tokenFor($alice);
        $otherSession = $this->tokenFor($alice);

        $response = $this->withJwt($oldToken)->putJson('/api/user/change-password', [
            'current_password' => 'old-password-1',
            'new_password' => 'new-password-1',
            'new_password_confirmation' => 'new-password-1',
        ])->assertOk()->assertJsonStructure(['message', 'token']);

        $newToken = $response->json('token');
        $this->assertNotSame($oldToken, $newToken);

        $this->withJwt($oldToken)->getJson('/api/user/current')->assertStatus(401);
        $this->withJwt($otherSession)->getJson('/api/user/current')->assertStatus(401);
        $this->withJwt($newToken)->getJson('/api/user/current')->assertOk()->assertJson(['id' => $alice->id]);

        $this->withJwt($oldToken)->getJson('/api/check-token-validity')->assertJson(['isValid' => false]);
        $this->withJwt($oldToken)->getJson('/api/refresh-token')->assertStatus(401);
    }

    public function test_change_password_rejects_wrong_current_password(): void
    {
        $alice = $this->makeUser('alice@example.com', false, 'old-password-1');

        $this->actingAsJwt($alice)->putJson('/api/user/change-password', [
            'current_password' => 'wrong-password',
            'new_password' => 'new-password-1',
            'new_password_confirmation' => 'new-password-1',
        ])->assertStatus(422)->assertJsonValidationErrors(['current_password']);
    }

    public function test_password_reset_revokes_existing_tokens(): void
    {
        $alice = $this->makeUser('alice@example.com');
        $oldToken = $this->tokenFor($alice);

        $this->resetAuthState();
        $this->flushHeaders();
        $this->postJson('/api/password/reset', [
            'token' => Password::createToken($alice),
            'email' => $alice->email,
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
        ])->assertOk();

        $this->withJwt($oldToken)->getJson('/api/user/current')->assertStatus(401);
    }

    public function test_login_is_rate_limited(): void
    {
        $this->makeUser('alice@example.com');

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/login', ['email' => 'alice@example.com', 'password' => 'wrong'])->assertStatus(401);
        }

        $this->postJson('/api/login', ['email' => 'alice@example.com', 'password' => 'secret-password'])
            ->assertStatus(429);
    }

    public function test_login_token_is_accepted(): void
    {
        $this->makeUser('alice@example.com');

        $token = $this->postJson('/api/login', ['email' => 'alice@example.com', 'password' => 'secret-password'])
            ->assertOk()
            ->json('token');

        $this->withJwt($token)->getJson('/api/user/current')->assertOk();
    }

    public function test_check_token_validity_returns_the_verified_user(): void
    {
        $alice = $this->makeUser('alice@example.com');

        $this->actingAsJwt($alice)->getJson('/api/check-token-validity')
            ->assertOk()
            ->assertJson(['isValid' => true, 'user' => ['id' => $alice->id]])
            ->assertJsonMissingPath('user.password');

        $this->withJwt('garbage.token.value')->getJson('/api/check-token-validity')
            ->assertJson(['isValid' => false]);
    }

    public function test_request_user_resolves_through_the_api_guard(): void
    {
        $alice = $this->makeUser('alice@example.com');

        // changePassword relies on auth()->user(): it used to be null (500).
        $this->actingAsJwt($alice)->putJson('/api/user/change-password', [
            'current_password' => 'secret-password',
            'new_password' => 'new-password-1',
            'new_password_confirmation' => 'new-password-1',
        ])->assertOk();
    }

    public function test_impersonation_round_trip(): void
    {
        $admin = $this->makeUser('admin@example.com', true);
        $alice = $this->makeUser('alice@example.com');
        $adminToken = $this->tokenFor($admin);

        $impersonationToken = $this->withJwt($adminToken)->postJson("/api/user/{$alice->id}/impersonate")
            ->assertOk()
            ->json('token');

        $this->withJwt($impersonationToken)->getJson('/api/user/current')
            ->assertOk()
            ->assertJson(['id' => $alice->id, 'impersonator' => ['id' => $admin->id]]);

        $backToAdmin = $this->withJwt($impersonationToken)->postJson('/api/user/stop-impersonation')
            ->assertOk()
            ->json('token');

        $this->withJwt($backToAdmin)->getJson('/api/user/current')
            ->assertOk()
            ->assertJson(['id' => $admin->id, 'impersonator' => null]);

        // The impersonation token is blacklisted once stopped.
        $this->withJwt($impersonationToken)->getJson('/api/user/current')->assertStatus(401);
    }

    public function test_impersonation_token_dies_with_the_impersonated_users_password(): void
    {
        $admin = $this->makeUser('admin@example.com', true);
        $alice = $this->makeUser('alice@example.com');
        $alice->token_version = 3;
        $alice->save();

        $impersonationToken = $this->actingAsJwt($admin)->postJson("/api/user/{$alice->id}/impersonate")->json('token');
        $this->withJwt($impersonationToken)->getJson('/api/user/current')->assertOk();

        $alice->bumpTokenVersion();
        $alice->save();

        $this->withJwt($impersonationToken)->getJson('/api/user/current')->assertStatus(401);
    }

    public function test_stop_impersonation_requires_the_impersonator_to_still_be_admin(): void
    {
        $admin = $this->makeUser('admin@example.com', true);
        $alice = $this->makeUser('alice@example.com');
        $impersonationToken = $this->tokenFor($alice, ['impersonator_id' => $admin->id]);

        User::whereKey($admin->id)->update(['is_admin' => false]);

        $this->withJwt($impersonationToken)->postJson('/api/user/stop-impersonation')->assertStatus(403);
    }

    public function test_stop_impersonation_without_impersonation_is_rejected(): void
    {
        $alice = $this->makeUser('alice@example.com');

        $this->actingAsJwt($alice)->postJson('/api/user/stop-impersonation')->assertStatus(400);
    }
}
