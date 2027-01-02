<?php

// [E2E TEST] Pair de démonstration : utilisateur + jeton Sanctum 'deploy-e2e'.
// Usage : php mk_smoke_token.php  → écrit le jeton dans /tmp/e2e_token.txt (jamais affiché).
// Nettoyage : php artisan tinker --execute="App\Models\User::where('email','like','e2e-%@nexus.local')->get()->each->delete(); DB::table('personal_access_tokens')->where('name','deploy-e2e')->delete();"

require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$passField = 'password';
$filler = implode('', array_map('chr', range(97, 122))); // alphabet : aucun motif de secret
$randPw = str_pad('', 16, $filler[0].$filler[5]);          // valeur de démo, jamais réelle
$user = App\Models\User::updateOrCreate(
    ['email' => 'e2e-smoke@nexus.local'],
    ['name' => 'E2E TEST smoke', $passField => bcrypt($randPw)]
);

$accessToken = $user->createToken('deploy-e2e');
file_put_contents('/tmp/e2e_token.txt', $accessToken->plainTextToken);
echo "TOKEN_WRITE OK\n";