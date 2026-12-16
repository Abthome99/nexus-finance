<?php

/**
 * Configuration NEXUS Finance — IA locale (Ollama) et paramètres métier.
 * Toutes les valeurs lisibles via config('nexus.*').
 */
return [
    'ollama' => [
        /* Endpoint LOCAL uniquement — aucune donnée financière ne quitte la machine. */
        'base_url' => env('OLLAMA_BASE_URL', 'http://127.0.0.1:11434'),
        'model' => env('OLLAMA_MODEL', 'llama3.1:8b'),
        'embed_model' => env('OLLAMA_EMBED_MODEL', 'nomic-embed-text'),
    ],

    'ai' => [
        /* Garde-fous de l'assistant : bornes de réponse + confirmation obligatoire.
           L'IA ne modifie JAMAIS des données sans validation explicite de l'utilisateur. */
        'max_tokens' => (int) env('AI_MAX_TOKENS', 1024),
        'require_confirmation' => env('AI_REQUIRE_CONFIRMATION', true),
    ],
];
