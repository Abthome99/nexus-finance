<?php

// [E2E TEST] Nettoyage exclusif par motifs nommés : utilisateurs e2e-* + jetons deploy-e2e.
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

App\Models\User::where('email', 'like', 'e2e-%@nexus.local')->get()->each->delete();
DB::table('personal_access_tokens')->where('name', 'deploy-e2e')->delete();
// Foyers de test : suppression par motif nommé uniquement (jamais au hasard).
DB::table('households')->where('name', 'like', 'E2E TEST%')->delete();

$residuUsers = App\Models\User::where('email', 'like', 'e2e-%@nexus.local')->count();
$residuTokens = DB::table('personal_access_tokens')->where('name', 'deploy-e2e')->count();
$residuFoyers = DB::table('households')->where('name', 'like', 'E2E TEST%')->count();

echo "RÉSIDUS users={$residuUsers} tokens={$residuTokens} foyers={$residuFoyers}\n";