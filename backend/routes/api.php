<?php

use App\Modules\Accounts\Http\Controllers\AccountController;
use App\Modules\Authentication\Http\Controllers\AuthController;
use App\Modules\Budgets\Http\Controllers\BudgetController;
use App\Modules\Categories\Http\Controllers\CategoryController;
use App\Modules\Ai\Http\Controllers\AssistantController;
use App\Modules\Assets\Http\Controllers\AssetController;
use App\Modules\Automation\Http\Controllers\AutomationController;
use App\Modules\Exports\Http\Controllers\ExportController;
use App\Modules\Family\Http\Controllers\FamilyController;
use App\Modules\Forecasts\Http\Controllers\ForecastController;
use App\Modules\Forecasts\Http\Controllers\RecurrenceController;
use App\Modules\Imports\Http\Controllers\ImportController;
use App\Modules\Investments\Http\Controllers\InvestmentController;
use App\Modules\Loans\Http\Controllers\LoanController;
use App\Modules\Projects\Http\Controllers\ProjectController;
use App\Modules\Projects\Http\Controllers\ProjectResourcesController;
use App\Modules\Savings\Http\Controllers\SavingsController;
use App\Modules\Subscriptions\Http\Controllers\SubscriptionController;
use App\Modules\Accounting\Http\Controllers\JournalController;
use App\Modules\Reports\Http\Controllers\DashboardController;
use App\Modules\Reports\Http\Controllers\ReportController;
use App\Modules\Reports\Http\Controllers\ReportHistoryController;
use App\Modules\Simulations\Http\Controllers\SimulationController;
use App\Modules\Transactions\Http\Controllers\TransactionController;
use App\Modules\Transactions\Http\Controllers\TransactionBulkController;
use App\Modules\Workspaces\Http\Controllers\HouseholdController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Authentification (Module 1)
Route::post('/auth/register', [AuthController::class, 'register']);
Route::post('/auth/login', [AuthController::class, 'login']);
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me']);
});

Route::middleware('auth:sanctum')->group(function () {
    // Foyers (Module 2 — espaces et foyers)
    Route::get('/households', [HouseholdController::class, 'index']);
    Route::post('/households', [HouseholdController::class, 'store']);

    // Comptabilité partie double (Module 3) — isolation foyer systématique
    Route::get('/journals', [JournalController::class, 'index']);
    Route::post('/journals', [JournalController::class, 'store']);

    // Comptes financiers (Module 4) — modification + suppression AVEC GARDE (historique
    // bancaire rattaché : refus 422 tant que des transactions existent).
    Route::get('/accounts', [AccountController::class, 'index']);
    Route::post('/accounts', [AccountController::class, 'store']);
    Route::patch('/accounts/{account}', [AccountController::class, 'update']);
    Route::delete('/accounts/{account}', [AccountController::class, 'destroy']);

    // Transactions (Module 5) — écriture équilibrée auto + virements neutres ;
    // modification/suppression/restauration avec purge comptable (anti double comptage).
    Route::get('/transactions', [TransactionController::class, 'index']);
    Route::post('/transactions', [TransactionController::class, 'store']);
    Route::get('/transactions/trash', [TransactionController::class, 'trash']);
    Route::get('/transactions/stats', [TransactionController::class, 'stats']); // indicateurs §9 (mêmes filtres que la liste)
    // Actions groupées (§4) + création multiple (§2) — sous-cheminks distincts des {transaction}.
    Route::post('/transactions/bulk/create', [TransactionBulkController::class, 'create']);
    Route::post('/transactions/bulk/category', [TransactionBulkController::class, 'category']);
    Route::post('/transactions/bulk/status', [TransactionBulkController::class, 'status']);
    Route::post('/transactions/bulk/account', [TransactionBulkController::class, 'account']);
    Route::post('/transactions/bulk/delete', [TransactionBulkController::class, 'destroy']);
    Route::patch('/transactions/{transaction}', [TransactionController::class, 'update']);
    Route::delete('/transactions/{transaction}', [TransactionController::class, 'destroy']);
    Route::post('/transactions/{transaction}/restore', [TransactionController::class, 'restore']);

    // Catégories (Module 6) — modification + suppression (budgets rattachés → category_id NULL).
    Route::get('/categories', [CategoryController::class, 'index']);
    Route::post('/categories', [CategoryController::class, 'store']);
    Route::patch('/categories/{category}', [CategoryController::class, 'update']);
    Route::delete('/categories/{category}', [CategoryController::class, 'destroy']);

    // Budgets (Module 7) — consommation réelle + seuils d'alerte ; modification/suppression.
    Route::get('/budgets', [BudgetController::class, 'index']);
    Route::post('/budgets', [BudgetController::class, 'store']);
    Route::patch('/budgets/{budget}', [BudgetController::class, 'update']);
    Route::delete('/budgets/{budget}', [BudgetController::class, 'destroy']);

    // Épargne et objectifs (Module 8) — modification/suppression (versements en cascade).
    Route::get('/savings/goals', [SavingsController::class, 'index']);
    Route::post('/savings/goals', [SavingsController::class, 'store']);
    Route::patch('/savings/goals/{goal}', [SavingsController::class, 'update']);
    Route::delete('/savings/goals/{goal}', [SavingsController::class, 'destroy']);
    Route::post('/savings/goals/{goal}/contribute', [SavingsController::class, 'contribute']);

    // Abonnements et récurrences (Module 9) — modification/suppression (échéances en cascade,
    // transactions déjà créées préservées).
    Route::get('/subscriptions', [SubscriptionController::class, 'index']);
    Route::post('/subscriptions', [SubscriptionController::class, 'store']);
    Route::patch('/subscriptions/{subscription}', [SubscriptionController::class, 'update']);
    Route::delete('/subscriptions/{subscription}', [SubscriptionController::class, 'destroy']);
    Route::post('/subscriptions/occurrences/{occurrence}/mark-paid', [SubscriptionController::class, 'markPaid']);

    // Patrimoine (Module 10) — modification/suppression des actifs.
    Route::get('/assets', [AssetController::class, 'index']);
    Route::post('/assets', [AssetController::class, 'store']);
    Route::patch('/assets/{asset}', [AssetController::class, 'update']);
    Route::delete('/assets/{asset}', [AssetController::class, 'destroy']);

    // Crédits et emprunts (Module 11) — modification/suppression.
    Route::get('/loans', [LoanController::class, 'index']);
    Route::post('/loans', [LoanController::class, 'store']);
    Route::get('/loans/{loan}', [LoanController::class, 'show']);
    Route::patch('/loans/{loan}', [LoanController::class, 'update']);
    Route::delete('/loans/{loan}', [LoanController::class, 'destroy']);

    // Investissements (Module 12) — modification/suppression des positions.
    Route::get('/investments/positions', [InvestmentController::class, 'index']);
    Route::post('/investments/positions', [InvestmentController::class, 'store']);
    Route::patch('/investments/positions/{position}', [InvestmentController::class, 'update']);
    Route::delete('/investments/positions/{position}', [InvestmentController::class, 'destroy']);

    // Prévisions financières (Module 13)
    Route::get('/forecasts', [ForecastController::class, 'show']);
    // Rubrique « Prévisions » (§1–§9) : payload riche + détection/CRUD des récurrences (§4).
    Route::get('/forecasts/overview', [ForecastController::class, 'overview']);
    Route::post('/forecasts/recurrences/detect', [RecurrenceController::class, 'detect']);
    Route::get('/forecasts/recurrences', [RecurrenceController::class, 'index']);
    Route::patch('/forecasts/recurrences/{recurrence}', [RecurrenceController::class, 'update']);
    Route::delete('/forecasts/recurrences/{recurrence}', [RecurrenceController::class, 'destroy']);

    // Dashboard Cockpit (Module 19) — KPIs réels + analytique complète (graphiques, alertes, prévisions).
    Route::get('/dashboard', [DashboardController::class, 'show']);
    Route::get('/dashboard/analytics', [DashboardController::class, 'analytics']);

    // Rapports et statistiques (Module 15) — agrégats réels.
    Route::get('/reports/summary', [ReportController::class, 'summary']);
    // Suite de rapports (§1) + filtres/périodes/comparaison (§3) — règles identiques au Dashboard (§7).
    Route::get('/reports/monthly', [ReportController::class, 'monthly']);
    Route::get('/reports/yearly', [ReportController::class, 'yearly']);
    Route::get('/reports/category', [ReportController::class, 'category']);
    Route::get('/reports/income', [ReportController::class, 'income']);
    Route::get('/reports/accounts', [ReportController::class, 'accounts']);
    Route::get('/reports/comparison', [ReportController::class, 'comparison']);
    // Historique des rapports générés (§6) — consultation / enregistrement / suppression (soft).
    Route::get('/reports/history', [ReportHistoryController::class, 'index']);
    Route::post('/reports/history', [ReportHistoryController::class, 'store']);
    Route::get('/reports/history/{history}', [ReportHistoryController::class, 'show']);
    Route::delete('/reports/history/{history}', [ReportHistoryController::class, 'destroy']);

    // Simulations financières (Module 14)
    Route::post('/simulations', [SimulationController::class, 'run']);

    // Imports bancaires CSV/PDF (Module 15 / §21) — file de validation + anti-doublons
    Route::post('/imports', [ImportController::class, 'store']);
    Route::post('/imports/pdf', [ImportController::class, 'storePdf']);
    Route::get('/imports/{job}', [ImportController::class, 'show']);
    Route::post('/imports/{job}/confirm', [ImportController::class, 'confirm']);

    // Exports réels (Module 16) — CSV/XLSX/PDF depuis les données du foyer.
    Route::get('/exports/transactions', [ExportController::class, 'transactions']);
    // Export des RAPPORTS (§4) — bilans/rapports par catégorie/revenus/comptes en CSV/XLSX/PDF.
    Route::get('/exports/reports', [ExportController::class, 'report']);

    // Famille et partage (Module 20) — rôles et retrait des membres
    Route::get('/family', [FamilyController::class, 'index']);
    Route::patch('/family/members/{member}/role', [FamilyController::class, 'updateRole']);
    Route::delete('/family/members/{member}', [FamilyController::class, 'removeMember']);

    // Automatisations et notifications (Module 18)
    Route::get('/automations', [AutomationController::class, 'index']);
    Route::post('/automations', [AutomationController::class, 'store']);
    Route::patch('/automations/{rule}', [AutomationController::class, 'update']);
    Route::post('/automations/{rule}/run', [AutomationController::class, 'runNow']);
    Route::get('/notifications', [AutomationController::class, 'notifications']);
    Route::post('/notifications/{notification}/read', [AutomationController::class, 'markRead']);

    // Assistant IA local (Module 17) — Ollama uniquement, contexte lecture seule
    Route::post('/assistant/ask', [AssistantController::class, 'ask']);
    Route::get('/assistant/conversations/{conversation}', [AssistantController::class, 'history']);

    // Projets (§4A) — CRUD, vue générale, duplication, tâches/sous-tâches/jalons, commentaires
    Route::get('/projects', [ProjectController::class, 'index']);
    Route::get('/projects/overview', [ProjectController::class, 'overview']);
    Route::post('/projects', [ProjectController::class, 'store']);
    Route::get('/projects/{project}', [ProjectController::class, 'show']);
    Route::patch('/projects/{project}', [ProjectController::class, 'update']);
    Route::delete('/projects/{project}', [ProjectController::class, 'destroy']);
    Route::post('/projects/{project}/duplicate', [ProjectController::class, 'duplicate']);
    Route::post('/projects/{project}/tasks', [ProjectController::class, 'storeTask']);
    Route::patch('/projects/{project}/tasks/{task}', [ProjectController::class, 'updateTask']);
    Route::delete('/projects/{project}/tasks/{task}', [ProjectController::class, 'destroyTask']);
    Route::post('/projects/{project}/tasks/{task}/comments', [ProjectController::class, 'storeComment']);
    // §4A volets 4/6/8/9/10/11 — ressources projet (budget détaillé, financements, documents, planning, prévisions, activité, assistant).
    Route::get('/projects/{project}/budget', [ProjectResourcesController::class, 'budgetDetail']);
    Route::post('/projects/{project}/budget-lines', [ProjectResourcesController::class, 'storeLine']);
    Route::patch('/projects/{project}/budget-lines/{line}', [ProjectResourcesController::class, 'updateLine']);
    Route::delete('/projects/{project}/budget-lines/{line}', [ProjectResourcesController::class, 'destroyLine']);
    Route::post('/projects/{project}/financings', [ProjectResourcesController::class, 'storeFinancing']);
    Route::delete('/projects/{project}/financings/{financing}', [ProjectResourcesController::class, 'destroyFinancing']);
    Route::get('/projects/{project}/documents', [ProjectResourcesController::class, 'indexDocuments']);
    Route::post('/projects/{project}/documents', [ProjectResourcesController::class, 'uploadDocument']);
    Route::get('/projects/{project}/documents/{document}', [ProjectResourcesController::class, 'downloadDocument']);
    Route::delete('/projects/{project}/documents/{document}', [ProjectResourcesController::class, 'destroyDocument']);
    Route::get('/projects/{project}/folders', [ProjectResourcesController::class, 'indexFolders']);
    Route::post('/projects/{project}/folders', [ProjectResourcesController::class, 'storeFolder']);
    Route::delete('/projects/{project}/folders/{folder}', [ProjectResourcesController::class, 'destroyFolder']);
    Route::get('/projects/{project}/activities', [ProjectResourcesController::class, 'indexActivities']);
    Route::get('/projects/{project}/forecast', [ProjectResourcesController::class, 'forecast']);
    Route::get('/projects/{project}/planning', [ProjectResourcesController::class, 'planning']);
    Route::post('/projects/{project}/assistant', [ProjectResourcesController::class, 'askAssistant']);
});