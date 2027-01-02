<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiSmokeTest extends TestCase
{
    use RefreshDatabase;

    /** [E2E TEST] /api/user exige un jeton Sanctum (401 sans token). */
    public function test_api_user_requires_token(): void
    {
        $response = $this->getJson('/api/user');
        $this->assertSame(401, $response->status());
    }

    /** [E2E TEST] /api/user renvoie l'utilisateur authentifié via jeton TEST. */
    public function test_api_user_returns_authenticated_user(): void
    {
        $user = User::factory()->create([
            'email' => 'e2e-test@nexus.local',
            'name'  => 'E2E TEST',
        ]);
        $accessToken = $user->createToken('deploy-e2e');

        $response = $this->withHeader('Authorization', 'Bearer '.$accessToken->plainTextToken)
            ->getJson('/api/user');

        $response->assertStatus(200)
            ->assertJsonPath('id', $user->id)
            ->assertJsonPath('email', $user->email);
    }

    /** [E2E TEST] nettoyage par motif : le jeton deploy-e2e se révoque proprement. */
    public function test_deploy_e2e_token_is_revocable(): void
    {
        $user = User::factory()->create(['email' => 'e2e-nettoyage@nexus.local']);
        $user->createToken('deploy-e2e');

        $revoked = $user->tokens()->where('name', 'deploy-e2e')->delete();
        $this->assertSame(1, $revoked);
        $this->assertSame(0, $user->tokens()->count());
    }
}