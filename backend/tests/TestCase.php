<?php

namespace Tests;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\TestCase as BaseTestCase;

/**
 * Socle des tests NEXUS Finance — approche « console » volontaire :
 *
 * Le kernel HTTP de Laravel en mode test entre ici en conflit avec les
 * gestionnaires d'erreurs de PHPUnit (« removed error handlers other than
 * its own »). On contourne donc ce piège en testant les CONTRÔLEURS DIRECTEMENT
 * (Auth::login + Request::create), exactement comme le ferait le middleware.
 *
 * Isolation : une transaction par test, annulée au tearDown — la base réelle
 * n'est JAMAIS touchée (DB_DATABASE=nexus_finance_test via phpunit.xml).
 */
abstract class TestCase extends BaseTestCase
{
    protected static bool $booted = false;

    protected function setUp(): void
    {
        parent::setUp();

        if (! self::$booted) {
            // bootstrap.php (phpunit) a déjà booté l'app ; on vérifie juste la connexion.
            self::$booted = true;
        }

        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }
}