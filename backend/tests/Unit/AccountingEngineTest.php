<?php

namespace Tests\Unit;

use App\Services\AccountingEngine;
use Mockery;

class AccountingEngineTest extends \PHPUnit\Framework\TestCase
{
    public function test_rejects_unbalanced_entry(): void
    {
        $engine = new AccountingEngine($this->createMock(\Illuminate\Database\DatabaseManager::class));

        // 100 débit vs 95 crédit → déséquilibre volontaire
        $this->expectException(\InvalidArgumentException::class);
        \App\Services\AccountingEngine::assertBalanced('100.0000', '95.0000');
    }

    public function test_rejects_line_with_both_signs(): void
    {
        $engine = new AccountingEngine($this->createMock(\Illuminate\Database\DatabaseManager::class));

        $this->expectException(\InvalidArgumentException::class);
        \App\Services\AccountingEngine::normalizeAmounts(['debit' => 50, 'credit' => 50]);
    }
}
