<?php

namespace Tests\Feature;

use App\Http\Controllers\DashboardStatsController;
use App\Models\Household;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Endpoint /dashboard/monthly — totaux mensuels calculés en SQL côté serveur.
 *
 * Garantit CE QUE L'UTILISATEUR DEMANDE :
 *  - les imports bancaires comptent EXACTEMENT comme les saisies manuelles ;
 *  - chaque opération tombe dans le mois de SA date réelle ;
 *  - aucune double comptation (voided exclus, virements neutres) ;
 *  - isolation par foyer stricte.
 *
 * Appelle le contrôleur DIRECTEMENT (pas de kernel HTTP en mode test :
 * conflit de gestionnaires d'erreurs avec PHPUnit).
 */
class DashboardMonthlyTest extends TestCase
{
    private string $householdId;
    private string $otherHouseholdId;
    private User $user;
    private string $ymCur;
    private string $ymPrev;

    protected function setUp(): void
    {
        parent::setUp();

        // Les PK sont des UUID SANS défaut en base et 'id' n'est pas dans $fillable :
        // forceCreate() (contournement contrôlé du mass assignment) est donc requis.
        $this->user = User::forceCreate([
            'id' => Str::uuid()->toString(),
            'email' => 'test-mensual@nexus.local',
            'name' => 'Test Mensuel',
            'password' => bcrypt('secret'),
        ]);

        // owner_id est NOT NULL en base : le foyer appartient au user de test.
        $this->householdId = Household::forceCreate(['id' => Str::uuid()->toString(), 'owner_id' => $this->user->id, 'name' => 'FOYER TEST A'])->id;
        $this->otherHouseholdId = Household::forceCreate(['id' => Str::uuid()->toString(), 'owner_id' => $this->user->id, 'name' => 'FOYER TEST B'])->id;

        DB::table('workspace_members')->insert([
            'household_id' => $this->householdId,
            'user_id' => $this->user->id,
            'role' => 'owner',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Mois calculés dynamiquement : tests validables quelle que soit la date.
        $this->ymCur = date('Y-m');
        $this->ymPrev = (new \DateTime)->modify('-1 month')->format('Y-m');

        Auth::setUser($this->user);
    }

    private function tx(string $ym, string $type, float $amount, string $source = 'manual', string $status = 'posted'): void
    {
        DB::table('transactions')->insert([
            'household_id' => $this->householdId,
            'date' => $ym . '-15',
            'type' => $type,
            'amount' => $amount,
            'description' => 'TX TEST ' . $ym . ' ' . $type . ' ' . $source,
            'status' => $status,
            'source' => $source,
            'created_by' => $this->user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Appel direct du contrôleur avec un foyer donné (null = en-tête manquant).
     *
     * NB (leçons apprises sur cette VM) :
     *  - hors kernel HTTP c'est un JsonResponse brut : ni ->json() ni ->assertOk()
     *    n'existent (c'est TestResponse qui les fournit) ;
     *  - et getData() renvoie des stdClass ici — on décode donc le contenu JSON
     *    explicitement en tableaux associatifs pour garantir le type array.
     */
    private function callMonthly(?string $householdId, int $months = 4): array
    {
        $request = Request::create('/api/v1/dashboard/monthly', 'GET', ['months' => $months]);
        if ($householdId !== null) {
            $request->headers->set('X-Household-Id', $householdId);
        }
        $content = app(DashboardStatsController::class)->monthly($request)->getContent();
        return json_decode($content, true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_imports_et_manuels_comptent_identiquement(): void
    {
        // Mois précédent : 1 revenu importé + 1 revenu manuel → même total.
        $this->tx($this->ymPrev, 'income', 500.00, 'pdf_import');
        $this->tx($this->ymPrev, 'income', 120.00, 'manual');

        $data = $this->callMonthly($this->householdId);
        $moisPrec = collect($data['mois'])->firstWhere('mois', $this->ymPrev);

        $this->assertNotNull($moisPrec, 'Le mois précédent doit être présent dans la série.');
        $this->assertEquals(620.00, (float) $moisPrec['revenus'], 'Imports + manuel = revenus du mois corrects.');
    }

    public function test_chaque_transaction_est_dans_le_mois_de_sa_date_reelle(): void
    {
        $this->tx($this->ymPrev, 'expense', 90.00, 'pdf_import');
        $this->tx($this->ymCur, 'expense', 45.50, 'manual');

        $mois = collect($this->callMonthly($this->householdId)['mois'])->keyBy('mois');

        $this->assertEquals(90.00, (float) $mois[$this->ymPrev]['depenses']);
        $this->assertEquals(45.50, (float) $mois[$this->ymCur]['depenses']);
    }

    public function test_voided_et_virements_sont_exclus(): void
    {
        $this->tx($this->ymPrev, 'income', 300.00, 'manual');
        // voided : ne doit RIEN ajouter
        $this->tx($this->ymPrev, 'income', 999.00, 'manual', 'voided');
        // virement interne : neutre (ni revenu ni dépense)
        DB::table('transactions')->insert([
            'household_id' => $this->householdId,
            'date' => $this->ymPrev . '-20',
            'type' => 'transfer',
            'amount' => 500.00,
            'description' => 'Virement interne TEST',
            'status' => 'posted',
            'source' => 'manual',
            'created_by' => $this->user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $mois = collect($this->callMonthly($this->householdId)['mois'])->keyBy('mois');

        $this->assertEquals(300.00, (float) $mois[$this->ymPrev]['revenus'], 'Voided exclu, virement neutre.');
        $this->assertEquals(0.0, (float) $mois[$this->ymPrev]['depenses']);
    }

    public function test_series_complete_mois_vides_a_zero(): void
    {
        $this->tx($this->ymPrev, 'income', 50.00);

        $series = $this->callMonthly($this->householdId)['mois'];
        $this->assertCount(4, $series, 'months=4 doit toujours renvoyer 4 mois (y compris vides).');

        foreach ($series as $m) {
            if ($m['mois'] !== $this->ymPrev) {
                $this->assertEquals(0.0, (float) $m['revenus']);
                $this->assertEquals(0.0, (float) $m['depenses']);
            }
        }
    }

    public function test_isolation_par_foyer(): void
    {
        // Transaction d'un AUTRE foyer : invisible pour le user (membre de A).
        DB::table('transactions')->insert([
            'household_id' => $this->otherHouseholdId,
            'date' => $this->ymPrev . '-05',
            'type' => 'income',
            'amount' => 777.00,
            'description' => 'SECRET FOYER B',
            'status' => 'posted',
            'source' => 'manual',
            'created_by' => $this->user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $total = array_sum(array_column($this->callMonthly($this->householdId)['mois'], 'revenus'));
        $this->assertEquals(0.0, $total, 'Aucune donnée d\'un autre foyer ne doit fuiter.');
    }

    public function test_foyer_sans_membership_ou_manquant_422(): void
    {
        // Foyer B : le user n'en est pas membre → HttpException 403.
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->callMonthly($this->otherHouseholdId);
    }

    public function test_household_manquant_422(): void
    {
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->callMonthly(null);
    }
}