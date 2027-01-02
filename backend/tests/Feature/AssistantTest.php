<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Ai\Models\AiMessage;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AssistantTest extends TestCase
{
    use RefreshDatabase;

    private function foyer(): array
    {
        $user = User::factory()->create(['email' => 'e2e-ia@nexus.local', 'name' => 'E2E TEST ia']);
        $household = Household::create(['name' => 'E2E TEST Foyer IA']);
        HouseholdMember::create([
            'household_id' => $household->id, 'user_id' => $user->id, 'role' => 'owner',
        ]);

        return [$user, $household];
    }

    /** [E2E TEST] Question → Ollama simulé (Http::fake) : réponse persistée dans la conversation. */
    public function test_question_is_answered_and_persisted(): void
    {
        [$user, $household] = $this->foyer();

        Http::fake([
            '*/api/chat' => Http::response([
                'message' => ['role' => 'assistant', 'content' => 'Vos dépenses du mois s\'élèvent à 120.30 EUR.'],
            ], 200),
        ]);

        $response = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/assistant/ask', ['question' => 'E2E TEST Combien ai-je dépensé ce mois-ci ?']);

        $response->assertStatus(200);
        $this->assertStringContainsString('120.30', $response->json('data.content'));
        $this->assertFalse($response->json('data.error'));

        // Conversation + messages persistés (traçabilité Module 17).
        $messages = AiMessage::where('ai_conversation_id', $response->json('data.conversation_id'))->get();
        $this->assertCount(2, $messages); // user + assistant
        $this->assertSame('user', $messages[0]->role);
        $this->assertSame('assistant', $messages[1]->role);
    }

    /** [E2E TEST] Ollama indisponible : réponse HONNÊTE (error=true), jamais d'invention. */
    public function test_ollama_unavailable_returns_honest_error(): void
    {
        [$user, $household] = $this->foyer();

        Http::fake([
            '*/api/chat' => Http::response('serveur absent', 500),
        ]);

        $response = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/assistant/ask', ['question' => 'E2E TEST Ping']);

        $response->assertStatus(200); // l'endpoint répond honnêtement, pas de 500 masqué
        $this->assertTrue($response->json('data.error'));
        $this->assertStringContainsString('indisponible', $response->json('data.content'));
    }

    /** [E2E TEST] Le contexte envoyé à Ollama est LECTURE SEULE : agrégats, jamais de SQL ni de données brutes. */
    public function test_context_is_readonly_and_local(): void
    {
        [$user, $household] = $this->foyer();

        $capturedSystemPrompt = null;
        Http::fake([
            '*/api/chat' => function ($request) use (&$capturedSystemPrompt) {
                $payload = $request->data();
                foreach ($payload['messages'] as $m) {
                    if (($m['role'] ?? null) === 'system') {
                        $capturedSystemPrompt = $m['content'];
                    }
                }

                return Http::response(['message' => ['role' => 'assistant', 'content' => 'OK contextualisé']], 200);
            },
        ]);

        $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/assistant/ask', ['question' => 'E2E TEST Contexte'])
            ->assertStatus(200);

        $this->assertNotNull($capturedSystemPrompt, 'Le prompt système doit être capturé');
        // Le contexte contient les agrégats métier réels du foyer.
        $this->assertStringContainsString('Solde total', $capturedSystemPrompt);
        $this->assertStringContainsString('Revenus du mois', $capturedSystemPrompt);
        // Garde-fous : aucune instruction SQL, aucune donnée brute de transactions.
        $this->assertStringNotContainsString('SELECT', $capturedSystemPrompt);
        $this->assertStringNotContainsString('DROP', $capturedSystemPrompt);
    }

    /** [E2E TEST] Question vide : 422. */
    public function test_empty_question_rejected(): void
    {
        [$user, $household] = $this->foyer();

        $response = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/assistant/ask', ['question' => '   ']);

        $this->assertContains($response->status(), [422]);
    }

    /** [E2E TEST] Isolation : conversation d'un autre foyer inaccessible (404). */
    public function test_conversation_isolation(): void
    {
        Http::fake(['*/api/chat' => Http::response(['message' => ['content' => 'x']], 200)]);

        [, $household] = $this->foyer();

        $other = User::factory()->create(['email' => 'e2e-ia-autre@nexus.local']);
        $otherHousehold = Household::create(['name' => 'E2E TEST Foyer IA Autre']);
        HouseholdMember::create([
            'household_id' => $otherHousehold->id, 'user_id' => $other->id, 'role' => 'owner',
        ]);
        $askOther = $this->actingAs($other)
            ->withHeader('X-Household-Id', $otherHousehold->id)
            ->postJson('/api/assistant/ask', ['question' => 'E2E TEST Privé IA']);
        $convId = $askOther->json('data.conversation_id');

        $user = User::where('email', 'e2e-ia@nexus.local')->firstOrFail();
        $response = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson("/api/assistant/conversations/{$convId}");

        $this->assertSame(404, $response->status());
    }
}