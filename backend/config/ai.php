<?php

return [
    // Assistant IA 100 % LOCAL : Ollama uniquement, jamais de cloud (règle absolue).
    'ollama_url' => env('OLLAMA_URL', 'http://127.0.0.1:11434'),
    'model' => env('OLLAMA_MODEL', 'llama3.1'),
];