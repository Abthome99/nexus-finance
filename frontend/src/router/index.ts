import { createRouter, createWebHistory } from 'vue-router'
import LoginView from '../views/LoginView.vue'
import TransactionsView from '../views/TransactionsView.vue'
import BudgetsView from '../views/BudgetsView.vue'
import SavingsView from '../views/SavingsView.vue'
import LoansView from '../views/LoansView.vue'
import ImportsView from '../views/ImportsView.vue'
import AssistantView from '../views/AssistantView.vue'
import AccountsView from '../views/AccountsView.vue'
import CategoriesView from '../views/CategoriesView.vue'
import SubscriptionsView from '../views/SubscriptionsView.vue'
import AssetsView from '../views/AssetsView.vue'
import InvestmentsView from '../views/InvestmentsView.vue'
// ForecastsView : chargement paresseux plus bas (isole le chunk ECharts du bundle initial).
import SimulationsView from '../views/SimulationsView.vue'
// ReportsView : chargement paresseux plus bas (isole le chunk ECharts du bundle initial).
import FamilyView from '../views/FamilyView.vue'
import AutomationsView from '../views/AutomationsView.vue'
import ProjectsView from '../views/ProjectsView.vue'

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', name: 'login', component: LoginView },
    // Dashboard : chargement paresseux — le chunk ECharts (lourd) n'est téléchargé
    // que quand l'utilisateur ouvre effectivement le Dashboard (écran d'accueil allégé).
    { path: '/dashboard', name: 'dashboard', component: () => import('../views/DashboardView.vue'), meta: { requiresAuth: true } },
    { path: '/transactions', name: 'transactions', component: TransactionsView, meta: { requiresAuth: true } },
    { path: '/budgets', name: 'budgets', component: BudgetsView, meta: { requiresAuth: true } },
    { path: '/savings', name: 'savings', component: SavingsView, meta: { requiresAuth: true } },
    { path: '/loans', name: 'loans', component: LoansView, meta: { requiresAuth: true } },
    { path: '/imports', name: 'imports', component: ImportsView, meta: { requiresAuth: true } },
    { path: '/assistant', name: 'assistant', component: AssistantView, meta: { requiresAuth: true } },
    { path: '/accounts', name: 'accounts', component: AccountsView, meta: { requiresAuth: true } },
    { path: '/categories', name: 'categories', component: CategoriesView, meta: { requiresAuth: true } },
    { path: '/subscriptions', name: 'subscriptions', component: SubscriptionsView, meta: { requiresAuth: true } },
    { path: '/assets', name: 'assets', component: AssetsView, meta: { requiresAuth: true } },
    { path: '/investments', name: 'investments', component: InvestmentsView, meta: { requiresAuth: true } },
    { path: '/forecasts', name: 'forecasts', component: () => import('../views/ForecastsView.vue'), meta: { requiresAuth: true } },
    { path: '/simulations', name: 'simulations', component: SimulationsView, meta: { requiresAuth: true } },
    { path: '/reports', name: 'reports', component: () => import('../views/ReportsView.vue'), meta: { requiresAuth: true } },
    { path: '/family', name: 'family', component: FamilyView, meta: { requiresAuth: true } },
    { path: '/automations', name: 'automations', component: AutomationsView, meta: { requiresAuth: true } },
    { path: '/projects', name: 'projects', component: ProjectsView, meta: { requiresAuth: true } },
  ],
})

router.beforeEach((to) => {
  const token = localStorage.getItem('nexus_token')
  if (to.meta.requiresAuth && !token) {
    return { name: 'login' }
  }
  return true
})

export default router