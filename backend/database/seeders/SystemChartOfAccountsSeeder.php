<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Plan comptable système standard NEXUS Finance (partie double).
 */
class SystemChartOfAccountsSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            ['code' => '512', 'name' => 'Banques', 'type' => 'asset'],
            ['code' => '530', 'name' => 'Livret A / LEP', 'type' => 'asset'],
            ['code' => '573', 'name' => 'Caisse (espèces)', 'type' => 'asset'],
            ['code' => '612', 'name' => 'Investissements', 'type' => 'asset'],
            ['code' => '404', 'name' => 'Emprunts immobiliers', 'type' => 'liability'],
            ['code' => '405', 'name' => 'Crédits consommation', 'type' => 'liability'],
            ['code' => '721', 'name' => 'Salaires nets', 'type' => 'income'],
            ['code' => '726', 'name' => 'Intérêts et dividendes', 'type' => 'income'],
            ['code' => '740', 'name' => 'Remboursements', 'type' => 'income'],
            ['code' => '622', 'name' => 'Alimentation', 'type' => 'expense'],
            ['code' => '623', 'name' => 'Restaurants & sorties', 'type' => 'expense'],
            ['code' => '611', 'name' => 'Transport & carburant', 'type' => 'expense'],
            ['code' => '631', 'name' => 'Logement & charges', 'type' => 'expense'],
            ['code' => '625', 'name' => 'Abonnements', 'type' => 'expense'],
            ['code' => '670', 'name' => 'Santé', 'type' => 'expense'],
            ['code' => '615', 'name' => 'Crédits & assurances', 'type' => 'expense'],
        ];

        foreach ($accounts as $a) {
            \App\Models\ChartOfAccount::firstOrCreate(['code' => $a['code']], $a);
        }
    }
}
