<?php

namespace Tests\Feature;

use App\Http\Controllers\TransactionController;
use App\Models\Category;
use App\Models\Household;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Opérations groupées sur transactions (bulk category / bulk void).
 *
 * Appelle les contrôleurs DIRECTEMENT (pas de kernel HTTP en mode test :
 * conflit de gestionnaires d'erreurs avec PHPUnit — lesson apprise le 27/12).
 * Garantit : isolation foyer, mise à jour effective, audit préservé (jamais de
 * suppression dure), refus des références hors foyer.
 */
class BulkTransactionTest extends TestCase
{
    private string $householdId;
    private User $user;
    private string $catA;

    protected function setUp(): void
    {
        parent::setUp();

        // Les PK sont des UUID SANS défaut en base et 'id' n'est pas dans $fillable :
        // forceCreate() (contournement contrôlé du mass assignment) est donc requis.
        $this->user = User::forceCreate([
            'id' => Str::uuid()->toString(),
            'email' => 'test-bulk@nexus.local',
            'name' => 'Test Bulk',
            'password' => bcrypt('secret'),
        ]);

        // owner_id est NOT NULL en base : le foyer appartient au user de test.
        $this->householdId = Household::forceCreate(['id' => Str::uuid()->toString(), 'owner_id' => $this->user->id, 'name' => 'FOYER BULK'])->id;
        DB::table('workspace_members')->insert([
            'household_id' => $this->householdId,
            'user_id' => $this->user->id,
            'role' => 'owner',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->catA = Category::forceCreate(['id' => Str::uuid()->toString(), 'household_id' => $this->householdId, 'name' => 'CAT A'])->id;

        Auth::setUser($this->user);
    }

    private function tx(float $amount, string $desc, ?string $householdId = null): int
    {
        // transactions.id est auto-incrémenté (bigint) — insertGetId OK ici ;
        // seuls users/households/categories ont un PK uuid fourni par le schéma.
        return DB::table('transactions')->insertGetId([
            'household_id' => $householdId ?? $this->householdId,
            'date' => '2026-11-15',
            'type' => 'expense',
            'amount' => $amount,
            'description' => $desc,
            'status' => 'posted',
            'source' => 'manual',
            'created_by' => $this->user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Appel direct du contrôleur → [status HTTP, données décodées].
     * NB : hors kernel HTTP c'est un JsonResponse brut (pas de TestResponse) :
     * ni ->json() ni ->assertOk() n'existent ici — d'où ce format explicite.
     */
    private function post(string $uri, array $body, ?string $householdId = null): array
    {
        $request = Request::create($uri, 'POST', $body);
        $request->headers->set('X-Household-Id', $householdId ?? $this->householdId);
        // Dispatcher vers la méthode du contrôleur (pas de routing HTTP).
        $controller = app(TransactionController::class);
        $response = match (basename($uri)) {
            'category' => $controller->bulkCategory($request),
            'void' => $controller->bulkVoid($request),
            default => throw new \InvalidArgumentException('Endpoint inconnu : ' . $uri),
        };
        return [$response->getStatusCode(), (array) $response->getData()];
    }

    public function test_bulk_category_attribue_toutes_les_transactions(): void
    {
        $ids = [$this->tx(10.0, 'TX1'), $this->tx(20.0, 'TX2'), $this->tx(30.0, 'TX3')];

        [$status, $data] = $this->post('/api/v1/transactions/bulk/category', [
            'transaction_ids' => $ids,
            'category_id' => $this->catA,
        ]);

        $this->assertSame(200, $status);
        $this->assertEquals(3, $data['updated']);
        $this->assertEquals(3, $data['requested']);

        $counts = DB::table('transactions')->whereIn('id', $ids)->where('category_id', $this->catA)->count();
        $this->assertEquals(3, $counts, 'Les 3 transactions portent la catégorie demandée.');
    }

    public function test_bulk_category_rejette_une_categorie_hors_foyer(): void
    {
        $other = Household::forceCreate(['id' => Str::uuid()->toString(), 'owner_id' => $this->user->id, 'name' => 'AUTRE FOYER'])->id;
        $catHors = Category::forceCreate(['id' => Str::uuid()->toString(), 'household_id' => $other, 'name' => 'HORS'])->id;

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->post('/api/v1/transactions/bulk/category', [
            'transaction_ids' => [$this->tx(5.0, 'X')],
            'category_id' => $catHors,
        ]);
    }

    public function test_bulk_void_annule_les_transactions_sans_rien_supprimer(): void
    {
        $ids = [$this->tx(12.5, 'VOID1'), $this->tx(7.0, 'VOID2')];

        [$status, $data] = $this->post('/api/v1/transactions/bulk/void', ['transaction_ids' => $ids]);

        $this->assertSame(200, $status);
        $this->assertEquals(2, $data['voided']);

        // Marquées annulées (audit préservé), jamais supprimées de la table.
        $nbVoided = DB::table('transactions')->whereIn('id', $ids)->where('status', 'voided')->count();
        $this->assertEquals(2, $nbVoided);
        $this->assertEquals(2, DB::table('transactions')->whereIn('id', $ids)->count(), 'Aucune ligne supprimée.');
    }

    public function test_bulk_ne_touche_rien_en_dehors_du_foyer(): void
    {
        $other = Household::forceCreate(['id' => Str::uuid()->toString(), 'owner_id' => $this->user->id, 'name' => 'FOYER ETRANGER'])->id;
        $autreId = $this->tx(99.0, 'INACCESSIBLE', $other);

        // Cas 1 : le user tente d'utiliser l'en-tête du FOYER ÉTRANGER (il n'en est pas
        // membre) → resolveHousehold doit refuser avec 403 HttpException.
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->post('/api/v1/transactions/bulk/void', ['transaction_ids' => [$autreId]], $other);
    }

    public function test_bulk_avec_foyer_autorise_ne_pas_toucher_aux_ids_d_un_autre_foyer(): void
    {
        $other = Household::forceCreate(['id' => Str::uuid()->toString(), 'owner_id' => $this->user->id, 'name' => 'FOYER VOISIN 2'])->id;
        $autreId = $this->tx(99.0, 'VOISIN INTACT', $other);
        $propIds = [$this->tx(1.0, 'PROP1'), $this->tx(2.0, 'PROP2')];

        // Le user envoie son PROPRE foyer mais inclut l'ID d'un transaction du voisin :
        // la bulk ne doit annuler QUE les siennes (filtrage household_id côté SQL).
        [$status, $data] = $this->post('/api/v1/transactions/bulk/void', ['transaction_ids' => array_merge($propIds, [$autreId])]);

        $this->assertSame(200, $status);
        $this->assertEquals(2, $data['voided'], 'Seules les 2 transactions du foyer sont annulées.');
        $this->assertEquals(
            'posted',
            DB::table('transactions')->where('id', $autreId)->value('status'),
            'La transaction du foyer voisin est INTACTE.'
        );
    }
}