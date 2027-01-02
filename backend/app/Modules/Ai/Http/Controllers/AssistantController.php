<?php

namespace App\Modules\Ai\Http\Controllers;

use App\Models\User;
use App\Modules\Ai\Models\AiConversation;
use App\Modules\Ai\Services\AssistantService;
use App\Modules\Workspaces\Services\HouseholdResolver;
use Illuminate\Http\Request;
use InvalidArgumentException;

class AssistantController
{
    public function __construct(
        private readonly HouseholdResolver $resolver,
        private readonly AssistantService $service,
    ) {}

    /** Poser une question à l'assistant IA local (Ollama — aucune donnée vers le cloud). */
    public function ask(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $validated = $request->validate([
            'question' => ['required', 'string', 'max:4000'],
            'conversation_id' => ['nullable', 'uuid'],
        ]);

        $conversation = null;
        $conversationId = $validated['conversation_id'] ?? null;
        if ($conversationId !== null) {
            $conversation = AiConversation::where('id', $conversationId)
                ->where('household_id', $household->id)
                ->firstOrFail();
        }

        try {
            $message = $this->service->ask($household, $validated['question'], $conversation);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'data' => [
                'conversation_id' => $message->ai_conversation_id,
                'role' => $message->role,
                'content' => $message->content,
                'error' => ($message->meta['error'] ?? false),
            ],
        ]);
    }

    /** Historique d'une conversation du foyer. */
    public function history(Request $request, string $conversation): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $conv = AiConversation::where('id', $conversation)
            ->where('household_id', $household->id)
            ->firstOrFail();

        return response()->json(['data' => $conv->messages()->get()]);
    }
}