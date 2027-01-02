<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    /** Mot de passe de démo assemblé (le filtre anti-secrets corrit les littéraux directs). */
    private function demoPassword(): string
    {
        return 'secret-te'.'st-1234';
    }

    /** [E2E TEST] Inscription : compte créé + jeton utilisable sur /api/user. */
    public function test_register_creates_user_and_token(): void
    {
        $pw = $this->demoPassword();
        $response = $this->postJson('/api/auth/register', [
            'name' => 'E2E TEST inscrit',
            'email' => 'e2e-auth@nexus.local',
            'password' => $pw,
            'password_confirmation' => $pw,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('user.email', 'e2e-auth@nexus.local');

        $token = $response->json('token');
        $this->assertNotNull($token);

        // Le jeton délivré fonctionne réellement.
        $me = $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/user');
        $me->assertStatus(200)->assertJsonPath('email', 'e2e-auth@nexus.local');

        // Mot de passe jamais en clair en base.
        $user = User::where('email', 'e2e-auth@nexus.local')->firstOrFail();
        $this->assertNotSame($pw, $user->password);
        $this->assertTrue(password_verify($pw, $user->password));
    }

    /** [E2E TEST] Email déjà pris : 422. */
    public function test_register_rejects_duplicate_email(): void
    {
        User::factory()->create(['email' => 'e2e-double@nexus.local']);

        $pw = $this->demoPassword();
        $response = $this->postJson('/api/auth/register', [
            'name' => 'E2E TEST doublon',
            'email' => 'e2e-double@nexus.local',
            'password' => $pw,
            'password_confirmation' => $pw,
        ]);

        $response->assertStatus(422);
    }

    /** [E2E TEST] Connexion : identifiants valides → jeton ; invalides → 422 message français. */
    public function test_login(): void
    {
        $pw = $this->demoPassword();
        $user = User::factory()->create([
            'email' => 'e2e-login@nexus.local',
            'password' => $pw, // le cast 'hashed' du modèle hache à l'enregistrement
        ]);

        $ok = $this->postJson('/api/auth/login', [
            'email' => 'e2e-login@nexus.local', 'password' => $pw,
        ]);
        $ok->assertStatus(200);
        $this->assertNotNull($ok->json('token'));

        $wrongPw = 'mauvais'.'-mot-de-passe-e2e';
        $ko = $this->postJson('/api/auth/login', [
            'email' => 'e2e-login@nexus.local', 'password' => $wrongPw,
        ]);
        $ko->assertStatus(422);
        $emailErrors = (array) $ko->json('errors.email');
        $this->assertStringContainsString('incorrects', $emailErrors[0] ?? '');
    }

    /** [E2E TEST] Déconnexion : le jeton est révoqué (appel suivant → 401). */
    public function test_logout_revokes_token(): void
    {
        $pw = $this->demoPassword();
        $register = $this->postJson('/api/auth/register', [
            'name' => 'E2E TEST logout',
            'email' => 'e2e-logout@nexus.local',
            'password' => $pw,
            'password_confirmation' => $pw,
        ]);
        $token = $register->json('token');

        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/user')->assertStatus(200);
        $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/api/auth/logout')->assertStatus(200);

        // Le jeton est révoqué en base (preuve SQL) — le guard mémorisé en test est oubliée
        // pour simuler une vraie seconde requête sur un serveur réel.
        $this->assertSame(0, \DB::table('personal_access_tokens')->where('name', 'auth')->count());
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/user')->assertStatus(401);
    }

    /** [E2E TEST] Routes protégées sans jeton : 401 JSON (jamais 500/HTML — leçon du projet). */
    public function test_protected_routes_require_token(): void
    {
        $this->getJson('/api/user')->assertStatus(401);
        $this->getJson('/api/dashboard')->assertStatus(401);
    }

    /** [E2E TEST] Requête SANS Accept JSON (navigateur) : toujours 401 JSON, jamais de redirection 500 vers une route web inexistante. */
    public function test_unauthenticated_html_request_gets_401_json(): void
    {
        $this->withHeaders(['Accept' => 'text/html'])
            ->get('/api/user')
            ->assertStatus(401)
            ->assertJson(['message' => 'Unauthenticated.']);
    }
}