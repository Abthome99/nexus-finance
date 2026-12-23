import { createRouter, createWebHistory } from 'vue-router';
import type { RouteRecordRaw } from 'vue-router';
import AppLayout from '../layouts/AppLayout.vue';
import LoginView from '../views/LoginView.vue';
import RegisterView from '../views/RegisterView.vue';

const routes: RouteRecordRaw[] = [
    { path: '/login', name: 'login', component: LoginView },
    { path: '/register', name: 'register', component: RegisterView },
    {
        path: '/',
        component: AppLayout,
        children: [
            { path: '', redirect: '/dashboard' },
            { path: 'dashboard', name: 'dashboard', component: () => import('../views/DashboardView.vue'), meta: { title: 'Tableau de bord', icon: 'chart' } },
            { path: 'accounts', name: 'accounts', component: () => import('../views/AccountsView.vue'), meta: { title: 'Comptes', icon: 'wallet' } },
            { path: 'transactions', name: 'transactions', component: () => import('../views/TransactionsView.vue'), meta: { title: 'Transactions', icon: 'exchange' } },
            { path: 'imports', name: 'imports', component: () => import('../views/ImportsView.vue'), meta: { title: 'Imports bancaires', icon: 'upload' } },
            { path: 'budgets', name: 'budgets', component: () => import('../views/BudgetsView.vue'), meta: { title: 'Budgets', icon: 'pie' } },
            // Module 9 — Charges fixes & abonnements : dashboard cockpit + page générale + 7 sous-pages.
            { path: 'subscriptions', redirect: { name: 'module9.dashboard' } },
            { path: 'subscriptions/dashboard', name: 'module9.dashboard', component: () => import('../views/Module9DashboardView.vue'), meta: { title: 'Dashboard Charges', icon: 'chart' } },
            { path: 'subscriptions/overview', name: 'module9.overview', component: () => import('../views/Module9OverviewView.vue'), meta: { title: 'Vue générale', icon: 'repeat' } },
            { path: 'subscriptions/charges', name: 'module9.charges', component: () => import('../views/FixedChargesView.vue'), meta: { title: 'Charges fixes', icon: 'wallet' } },
            { path: 'subscriptions/subscriptions', name: 'module9.abonnements', component: () => import('../views/AbonnementsView.vue'), meta: { title: 'Abonnements', icon: 'repeat' } },
            { path: 'subscriptions/upcoming', name: 'module9.upcoming', component: () => import('../views/UpcomingDueView.vue'), meta: { title: 'Échéances à venir', icon: 'clock' } },
            { path: 'subscriptions/calendar', name: 'module9.calendar', component: () => import('../views/RecurringCalendarView.vue'), meta: { title: 'Calendrier des échéances', icon: 'pie' } },
            { path: 'subscriptions/detection', name: 'module9.detection', component: () => import('../views/RecurringDetectionView.vue'), meta: { title: 'Détection & rapports', icon: 'tag' } },
            { path: 'subscriptions/reconciliation', name: 'module9.reconciliation', component: () => import('../views/ReconciliationView.vue'), meta: { title: 'Rapprochement bancaire', icon: 'link' } },
            { path: 'subscriptions/history', name: 'module9.history', component: () => import('../views/PaymentHistoryView.vue'), meta: { title: 'Historique des paiements', icon: 'history' } },
            { path: 'subscriptions/providers', name: 'module9.providers', component: () => import('../views/ProvidersView.vue'), meta: { title: 'Fournisseurs et organismes', icon: 'building' } },
            { path: 'subscriptions/stats', name: 'module9.stats', component: () => import('../views/StatsView.vue'), meta: { title: 'Statistiques et analyses', icon: 'bars' } },
            { path: 'subscriptions/settings', name: 'module9.settings', component: () => import('../views/Module9SettingsView.vue'), meta: { title: 'Paramètres et alertes', icon: 'gear' } },
            { path: 'categories', name: 'categories', component: () => import('../views/CategoriesView.vue'), meta: { title: 'Catégories', icon: 'tag' } },
            { path: 'assistant', name: 'assistant', component: () => import('../views/AiView.vue'), meta: { title: 'Assistant IA', icon: 'chip' } },

            // Modules en construction — page honnête « bientôt disponible » (aucune fausse fonctionnalité).
            { path: 'epargne', name: 'savings', component: () => import('../views/SavingsView.vue'), meta: { title: 'Épargne', icon: 'piggy' } },
            { path: 'patrimoine', name: 'patrimoine', component: () => import('../views/PatrimoineView.vue'), meta: { title: 'Patrimoine', icon: 'building2' } },
            { path: 'credits', name: 'credits', component: () => import('../views/CreditsView.vue'), meta: { title: 'Crédits & emprunts', icon: 'banknotes' } },
            { path: 'investissements', name: 'investissements', component: () => import('../views/InvestissementsView.vue'), meta: { title: 'Investissements', icon: 'trend' } },
            { path: 'previsions', name: 'previsions', component: () => import('../views/PrevisionsView.vue'), meta: { title: 'Prévisions', icon: 'crystal' } },
            { path: 'rapports', name: 'reports.summary', component: () => import('../views/RapportsView.vue'), meta: { title: 'Rapports', icon: 'doc', module: 'Rapports & statistiques' } },
            // Nouveau : Projet et Simulations — pages honnêtes « En construction » (même pattern que Épargne/Famille).
            { path: 'projets', name: 'projects', component: () => import('../views/ProjectsView.vue'), meta: { title: 'Projets', icon: 'folder' } },
            { path: 'projet', redirect: { name: 'projects' } },
            { path: 'simulations', name: 'simulations', component: () => import('../views/SimulationsView.vue'), meta: { title: 'Simulations', icon: 'calculator' } },
            { path: 'automations', name: 'automations', component: () => import('../views/AutomationsView.vue'), meta: { title: 'Automatisations', icon: 'zap' } },
            { path: 'famille', name: 'family', component: () => import('../views/FamilleView.vue'), meta: { title: 'Famille', icon: 'users' } },
        ],
    },
    { path: '/:pathMatch(.*)*', redirect: '/' },
];

const router = createRouter({ history: createWebHistory(), routes });

router.beforeEach((to) => {
    const token = localStorage.getItem('nexus_token');
    if (!token && !['login', 'register'].includes(String(to.name))) {
        return { name: 'login' };
    }
    if (token && ['login', 'register'].includes(String(to.name))) {
        return { name: 'dashboard' };
    }
});

export default router;
