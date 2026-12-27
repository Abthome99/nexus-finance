<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|----------- API NEXUS Finance v1 (authentification & foyers) ----------|
*/
Route::prefix('v1')->group(function () {

    // --- Auth ---
    Route::post('/auth/register', [App\Http\Controllers\AuthController::class, 'register'])
        ->middleware('throttle:20,1');

    Route::post('/auth/login', [App\Http\Controllers\AuthController::class, 'login'])
        ->middleware('throttle:5,1');

    Route::group(['middleware' => 'auth:sanctum'], function () {
        Route::post('/auth/logout', [App\Http\Controllers\AuthController::class, 'logout']);
        Route::get('/auth/me', [App\Http\Controllers\AuthController::class, 'me']);

        // --- Foyers / espaces ---
        Route::apiResource('households', App\Http\Controllers\HouseholdController::class);

        // --- Famille : foyer courant, membres, rôles, retrait (v1 sans invitation) ---
        Route::get('/family/members', [App\Http\Controllers\FamilyController::class, 'members']);
        Route::patch('/family/members/{member}/role', [App\Http\Controllers\FamilyController::class, 'updateRole']);
        Route::delete('/family/members/{member}', [App\Http\Controllers\FamilyController::class, 'removeMember']);

        // --- IA locale (Ollama) : chat + tools contrôlés ---
        Route::post('/ai/chat', [App\Http\Controllers\AiController::class, 'chat'])->middleware('throttle:30,1');

        // --- Comptes bancaires / espèces ---
        Route::apiResource('accounts', App\Http\Controllers\AccountController::class);

        // --- Transactions (revenus, dépenses, virements) + annulation comptable ---
        Route::get('/transactions', [App\Http\Controllers\TransactionController::class, 'index']);
        Route::post('/transactions', [App\Http\Controllers\TransactionController::class, 'store']);
        Route::delete('/transactions/{transaction}', [App\Http\Controllers\TransactionController::class, 'destroy']);
        Route::put('/transactions/{transaction}', [App\Http\Controllers\TransactionController::class, 'update']);
        // Opérations groupées (sélection multiple côté client).
        Route::post('/transactions/bulk/category', [App\Http\Controllers\TransactionController::class, 'bulkCategory']);
        Route::post('/transactions/bulk/void', [App\Http\Controllers\TransactionController::class, 'bulkVoid']);

        // --- Budgets & enveloppes ---
        Route::apiResource('budgets', App\Http\Controllers\BudgetController::class);

        // --- Catégories (+ seed des catégories standard) ---
        Route::get('/categories', [App\Http\Controllers\CategoryController::class, 'index']);
        Route::post('/categories', [App\Http\Controllers\CategoryController::class, 'store']);
        Route::put('/categories/{category}', [App\Http\Controllers\CategoryController::class, 'update']);
        Route::delete('/categories/{category}', [App\Http\Controllers\CategoryController::class, 'destroy']);
        Route::post('/categories/seed-defaults', [App\Http\Controllers\CategoryController::class, 'seedDefaults']);

        // --- Charges fixes & abonnements (module 9) ---
        Route::get('/subscriptions/summary', [App\Http\Controllers\SubscriptionController::class, 'summary']);
        Route::get('/subscriptions/analytics', [App\Http\Controllers\SubscriptionController::class, 'analytics']);
        Route::get('/subscriptions/dashboard', [App\Http\Controllers\SubscriptionController::class, 'dashboard']);

        // Phase A — échéances récurrentes générées (avant apiResource : chemins littéraux).
        Route::get('/subscriptions/occurrences', [App\Http\Controllers\SubscriptionController::class, 'occurrences']);
        Route::patch('/subscriptions/occurrence/{occurrence}', [App\Http\Controllers\SubscriptionController::class, 'setOccurrenceStatus']);

        // Phase B — paiement d'une échéance (comptabilisation + anti-doublon).
        Route::post('/subscriptions/occurrence/{occurrence}/pay', [App\Http\Controllers\SubscriptionController::class, 'payOccurrence']);

        // Statut (suspendre / résilier / archiver / réactiver) + pièce justificative.
        Route::patch('/subscriptions/{subscription}/status', [App\Http\Controllers\SubscriptionController::class, 'setStatus']);
        Route::post('/subscriptions/{subscription}/document', [App\Http\Controllers\SubscriptionController::class, 'uploadDocument']);
        Route::get('/subscriptions/{subscription}/document', [App\Http\Controllers\SubscriptionController::class, 'getDocument']);
        Route::get('/subscriptions/payment-history', [App\Http\Controllers\SubscriptionController::class, 'paymentHistory']);
        Route::post('/subscriptions/{subscription}/pay', [App\Http\Controllers\SubscriptionController::class, 'markPaid']);
        Route::apiResource('subscriptions', App\Http\Controllers\SubscriptionController::class);

        // Fournisseurs et organismes (module 9).
        Route::apiResource('merchants', App\Http\Controllers\MerchantsController::class);

        // --- Module 10 : PATRIMOINE (actifs, passifs, valorisations datées) ---
        Route::get('/patrimoine/summary', [App\Http\Controllers\PatrimoineController::class, 'summary']);
        Route::get('/patrimoine/assets', [App\Http\Controllers\PatrimoineController::class, 'assetsIndex']);
        Route::get('/patrimoine/liabilities', [App\Http\Controllers\PatrimoineController::class, 'liabilitiesIndex']);
        Route::post('/patrimoine/assets', [App\Http\Controllers\PatrimoineController::class, 'storeAsset']);
        Route::put('/patrimoine/assets/{asset}', [App\Http\Controllers\PatrimoineController::class, 'updateAsset']);
        Route::delete('/patrimoine/assets/{asset}', [App\Http\Controllers\PatrimoineController::class, 'destroyAsset']);
        Route::post('/patrimoine/liabilities', [App\Http\Controllers\PatrimoineController::class, 'storeLiability']);
        Route::put('/patrimoine/liabilities/{liability}', [App\Http\Controllers\PatrimoineController::class, 'updateLiability']);
        Route::delete('/patrimoine/liabilities/{liability}', [App\Http\Controllers\PatrimoineController::class, 'destroyLiability']);
        Route::post('/patrimoine/assets/{asset}/valuations', [App\Http\Controllers\PatrimoineController::class, 'storeValuation']);

        // --- Module 11 : CRÉDITS ET EMPRUNTS (échéancier calculé + simulations) ---
        Route::apiResource('loans', App\Http\Controllers\LoansController::class);
        Route::get('/loans/{loan}/schedule', [App\Http\Controllers\LoansController::class, 'schedule']);
        Route::post('/loans/{loan}/simulate', [App\Http\Controllers\LoansController::class, 'simulate']);

        // --- Module 13 : PRÉVISIONS FINANCIÈRES (7/30/60/90 j, scénarios + incertitude) ---
        Route::get('/forecasts/projections', [App\Http\Controllers\ForecastController::class, 'projections']);

        // --- Module 12 : INVESTISSEMENTS (portefeuille, valorisations tracées, dividendes) ---
        Route::get('/investments/portfolio', [App\Http\Controllers\InvestmentsController::class, 'portfolio']);
        Route::get('/investments/positions', [App\Http\Controllers\InvestmentsController::class, 'indexPositions']);
        Route::post('/investments/positions', [App\Http\Controllers\InvestmentsController::class, 'storePosition']);
        Route::put('/investments/positions/{position}', [App\Http\Controllers\InvestmentsController::class, 'updatePosition']);
        Route::delete('/investments/positions/{position}', [App\Http\Controllers\InvestmentsController::class, 'destroyPosition']);
        Route::post('/investments/positions/{position}/valuation', [App\Http\Controllers\InvestmentsController::class, 'updateValuation']);
        Route::post('/investments/positions/{position}/dividends', [App\Http\Controllers\InvestmentsController::class, 'storeDividend']);

        // --- Phase C : alertes récurrentes configurables + génération ---
        Route::get('/recurring/alerts-settings', [App\Http\Controllers\RecurringAlertsController::class, 'settings']);
        Route::put('/recurring/alerts-settings', [App\Http\Controllers\RecurringAlertsController::class, 'updateSettings']);
        Route::post('/recurring/alerts/run', [App\Http\Controllers\RecurringAlertsController::class, 'run']);
        Route::get('/recurring/notifications', [App\Http\Controllers\RecurringAlertsController::class, 'notifications']);

        // --- Phase D : détection de récurrents + rapports + export CSV ---
        Route::get('/recurring/detect', [App\Http\Controllers\RecurringAnalyticsController::class, 'detect']);
        Route::get('/recurring/reports', [App\Http\Controllers\RecurringAnalyticsController::class, 'reports']);
        Route::get('/recurring/export.csv', [App\Http\Controllers\RecurringAnalyticsController::class, 'exportCsv']);

        // --- Module Rapports : agrégats financiers calculés sur les transactions réelles ---
        Route::get('/reports/summary', [App\Http\Controllers\ReportController::class, 'summary']);
        // Totaux mensuels calculés en SQL côté serveur (aucune limite de lignes).
        Route::get('/dashboard/monthly', [App\Http\Controllers\DashboardStatsController::class, 'monthly']);

        // --- Rapprochement bancaire automatique des mensualités (crédits & charges) ---
        Route::post('/reconciliation/run', [App\Http\Controllers\ReconciliationController::class, 'run']);
        Route::get('/reconciliation/pending', [App\Http\Controllers\ReconciliationController::class, 'pending']);
        Route::post('/reconciliation/logs/{log}/confirm', [App\Http\Controllers\ReconciliationController::class, 'confirm']);
        Route::post('/reconciliation/logs/{log}/reject', [App\Http\Controllers\ReconciliationController::class, 'reject']);
        Route::get('/reconciliation/history', [App\Http\Controllers\ReconciliationController::class, 'history']);

        // --- Épargne : objectifs et contributions ---
        Route::get('/savings', [App\Http\Controllers\SavingsController::class, 'index']);
        Route::post('/savings', [App\Http\Controllers\SavingsController::class, 'store']);
        Route::get('/savings/summary', [App\Http\Controllers\SavingsController::class, 'dashboardSummary']);
        Route::get('/savings/contributions', [App\Http\Controllers\SavingsController::class, 'recent']);
        Route::put('/savings/{goal}', [App\Http\Controllers\SavingsController::class, 'update']);
        Route::delete('/savings/{goal}', [App\Http\Controllers\SavingsController::class, 'destroy']);
        Route::post('/savings/{goal}/contributions', [App\Http\Controllers\SavingsController::class, 'addContribution']);
        Route::delete('/savings/contributions/{contribution}', [App\Http\Controllers\SavingsController::class, 'deleteContribution']);

        // --- Simulations what-if (prêts nouveaux projets) ---
        Route::post('/simulations/compute', [App\Http\Controllers\SimulationController::class, 'compute']);
        Route::get('/simulations', [App\Http\Controllers\SimulationController::class, 'index']);
        Route::post('/simulations', [App\Http\Controllers\SimulationController::class, 'store']);
        Route::delete('/simulations/{simulation}', [App\Http\Controllers\SimulationController::class, 'destroy']);

        // --- Automatisations : règles, exécutions planifiables et notifications ---
        Route::get('/automations', [App\Http\Controllers\AutomationController::class, 'index']);
        Route::post('/automations', [App\Http\Controllers\AutomationController::class, 'store']);
        Route::put('/automations/{rule}', [App\Http\Controllers\AutomationController::class, 'update']);
        Route::patch('/automations/{rule}/toggle', [App\Http\Controllers\AutomationController::class, 'toggle']);
        Route::delete('/automations/{rule}', [App\Http\Controllers\AutomationController::class, 'destroy']);
        Route::post('/automations/run-now', [App\Http\Controllers\AutomationController::class, 'runNow']);
        Route::get('/automations/notifications', [App\Http\Controllers\AutomationController::class, 'notifications']);
        Route::post('/automations/notifications/{id}/read', [App\Http\Controllers\AutomationController::class, 'markRead']);

        // --- Projets : gestion, tâches/jalons, dépenses rattachées ---
        Route::get('/projects', [App\Http\Controllers\ProjectController::class, 'index']);
        Route::post('/projects', [App\Http\Controllers\ProjectController::class, 'store']);
        Route::put('/projects/{project}', [App\Http\Controllers\ProjectController::class, 'update']);
        Route::delete('/projects/{project}', [App\Http\Controllers\ProjectController::class, 'destroy']);
        Route::get('/projects/{project}/tasks', [App\Http\Controllers\ProjectController::class, 'tasksList']);
        Route::post('/projects/{project}/tasks', [App\Http\Controllers\ProjectController::class, 'taskStore']);
        Route::put('/projects/tasks/{task}', [App\Http\Controllers\ProjectController::class, 'taskUpdate']);
        Route::delete('/projects/tasks/{task}', [App\Http\Controllers\ProjectController::class, 'taskDestroy']);
        Route::get('/projects/{project}/expenses', [App\Http\Controllers\ProjectController::class, 'expenses']);
        Route::post('/projects/{project}/expenses/attach', [App\Http\Controllers\ProjectController::class, 'attachExpense']);
        Route::post('/projects/{project}/expenses/detach', [App\Http\Controllers\ProjectController::class, 'detachExpense']);

        // --- Imports, exports et rapports ---
        Route::post('/imports/transactions', [App\Http\Controllers\ImportController::class, 'store']);

        // --- Imports bancaires PDF (§21 addendum) : dépôt + file de validation humaine ---
        Route::get('/imports', [App\Http\Controllers\BankImportController::class, 'index']);
        Route::post('/imports/pdf', [App\Http\Controllers\BankImportController::class, 'uploadPdf']);
        Route::get('/imports/{file}/items', [App\Http\Controllers\BankImportController::class, 'items']);
        Route::post('/imports/items/{item}/decision', [App\Http\Controllers\BankImportController::class, 'decide']);
        // Suppression d'un relevé : file de validation + écritures comptables liées + PDF physique.
        Route::delete('/imports/{file}', [App\Http\Controllers\BankImportController::class, 'destroy']);
        Route::get('/exports/{format}', [App\Http\Controllers\ExportController::class, 'show'])
            ->whereIn('format', ['csv', 'xlsx', 'pdf']);
    });
});
