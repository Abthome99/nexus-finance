<?php

/**
 * Bootstrap des tests automatisés NEXUS Finance.
 *
 * Règle d'or : les tests tournent TOUJOURS contre la base dédiée
 * `nexus_finance_test` (jamais la base réelle de l'utilisateur).
 * Création + migration : scripts/setup_test_db.sh (idempotent).
 */

require __DIR__ . '/../vendor/autoload.php';

$app = require_once __DIR__ . '/../bootstrap/app.php';

$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();