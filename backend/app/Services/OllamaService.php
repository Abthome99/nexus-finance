<?php

namespace App\Services;

class OllamaService
{
    /**
     * Client HTTP vers Ollama LOCAL (http://127.0.0.1:11434).
     * Aucune donnée financière ne sort de la machine : pas d'endpoint cloud.
     */
    public function __construct(private string $baseUrl = 'http://127.0.0.1:11434')
    {
    }

    /**
     * Appel chat completions avec tools structurés (function calling).
     *
     * @param array  $messages Historique [{role, content}]
     * @param array  $tools   Schémas de tools autorisés (ToolRegistry)
     */
    public function chat(array $messages, array $tools = [], string $context = ''): array
    {
        $payload = [
            'model' => config('nexus.ollama.model', 'llama3.2:1b'),
            'messages' => $this->systemPrompt($messages, $context),
            'tools' => $tools,
            'stream' => false,
            // Garde le modèle chargé en RAM entre deux messages (UX : réponse instantanée).
            // 2 h par défaut : le modèle est léger (1.4 Go) face à 13 Go de RAM —
            // un rechargement à froid après inactivité était une source d'indisponibilité.
            'keep_alive' => env('OLLAMA_KEEP_ALIVE', '2h'),
            'options' => [
                'temperature' => 0.2, // déterminisme requis pour des données financières
                'num_predict' => config('nexus.ai.max_tokens', 1024),
                // CRITIQUE : sans cette limite explicite, llama.cpp peut lancer ~20 threads
                // spin-lock sur une VM à 2 vCPU → effondrement du débit mesuré :
                // 0.13 tok/s (défaut) contre 41 tok/s avec num_thread=2.
                'num_thread' => (int) env('OLLAMA_NUM_THREADS', 2),
            ],
        ];

        $ch = curl_init($this->baseUrl . '/api/chat');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 300, // inférence CPU lente possible ; borne maximale
        ]);

        $response = curl_exec($ch);
        $error = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($error) {
            // Ollama indisponible → message dégradé, jamais de crash du chat.
            $this->debugLog(['curl_error' => $error]);
            return ['content' => '⚠️ L\'assistant IA local est momentanément indisponible. Vérifiez qu\'Ollama est lancé (ollama serve).', 'tool_calls' => []];
        }

        $data = json_decode($response, true);

        if ($httpCode >= 400 || !is_array($data) || isset($data['error'])) {
            // Réponse Ollama invalide : on journalise le détail pour diagnostic.
            $this->debugLog(['http_code' => $httpCode, 'raw_body_head' => substr((string) $response, 0, 500)]);
            return [
                'content' => "⚠️ L'assistant IA local a renvoyé une erreur (HTTP {$httpCode}). Détails consultables dans storage/logs/ai-debug.log.",
                'tool_calls' => [],
            ];
        }

        return [
            'content' => $data['message']['content'] ?? '',
            'tool_calls' => $this->normalizeToolCalls($data['message']['tool_calls'] ?? []),
        ];
    }

    /** Journal de diagnostic IA (storage/logs/ai-debug.log) — erreurs uniquement. */
    private function debugLog(array $context): void
    {
        $line = json_encode(['ts' => date('Y-m-d H:i:s')] + $context, JSON_UNESCAPED_UNICODE) . "\n";
        @file_put_contents(storage_path('logs/ai-debug.log'), $line, FILE_APPEND);
    }

    /** Systèmes : règles strictes + contexte financier réel injecté par le backend uniquement. */
    private function systemPrompt(array $messages, string $context = ''): array
    {
        $base = <<<TXT
Tu es l'assistant financier de NEXUS Finance, 100% local (Ollama).
RÈGLES ABSOLUES :
- Tu ne peux JAMAIS exécuter de SQL ni accéder directement à la base de données.
- Les chiffres te concernant proviennent EXCLUSIVEMENT du « CONTEXTE FINANCIER ACTUEL » fourni ci-dessous par le backend (lecture seule, calculé depuis la base). Si une information n'y figure pas, dis-le honnêtement au lieu d'inventer un chiffre.
- Toute action qui modifie des données doit être confirmée explicitement par l'utilisateur avant exécution.
- Tu réponds en français, de façon concise et professionnelle. N'affiche JAMAIS de JSON, schéma ou code technique : uniquement du texte naturel.
- Tu n'envoies aucune donnée vers l'extérieur : tu vis uniquement dans ce serveur local.
TXT;

        if ($context !== '') {
            $base .= "\n\nCONTEXTE FINANCIER ACTUEL (réel, calculé à la date du jour) :\n" . $context;
        }

        return array_merge([
            ['role' => 'system', 'content' => $base],
        ], $messages);
    }

    /** Normalisation défensive du format tool_calls (selon versions Ollama). */
    private function normalizeToolCalls(array $raw): array
    {
        return array_map(fn ($c) => [
            'id' => $c['id'] ?? uniqid('tc_'),
            'type' => 'function',
            'function' => [
                'name' => $c['function']['name'] ?? '',
                'arguments' => is_string($c['function']['arguments'] ?? null)
                    ? (json_decode($c['function']['arguments'], true) ?? [])
                    : ($c['function']['arguments'] ?? []),
            ],
        ], $raw);
    }
}
