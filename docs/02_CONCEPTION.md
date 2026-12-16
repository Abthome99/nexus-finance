# ÉTAPE 2 — CONCEPTION TECHNIQUE NEXUS FINANCE

## 1. Architecture globale
**Monolithe modulaire Laravel + SPA Vue 3**, communication via API REST JSON (Sanctum).

```text
nexus-finance/
├── backend/                 # Laravel 11 — API REST, modules métier
│   ├── app/Modules/         # Un dossier = un bounded context
│   ├── app/Shared/          # Services transverses, Enums, DTOs, Traits
│   ├── database/migrations/
│   └── tests/               # Unit / Feature / Accounting
├── frontend/                # Vue 3 + TS + Vite + Tailwind + Pinia
│   ├── src/modules/         # Glue avec les modules backend
│   ├── src/components/      # UI réutilisable (charts, tables, forms)
│   └── src/stores/
├── scripts/                 # install_nexus.sh, start_dev.sh
└── docs/                    # SPECIFICATIONS, DEVELOPMENT, ROADMAP
```

Principes :
- Chaque module backend expose : contrôleurs, services (logique métier), repositories, policies.
- Les écritures comptables passent TOUJOURS par le `AccountingEngine` (module Accounting) — jamais depuis un contrôleur.
- L'IA locale n'accède JAMAIS au SQL : elle passe par des tools backend autorisés et typés.

## 2. Modules (bounded contexts)
| Module | Responsabilité principale |
|---|---|
| Authentication | Users, sessions Sanctum, RBAC |
| Workspaces / Family | Foyers, espaces, rôles de membre, partages |
| Accounting | Plan comptable, écritures partie double, journal, clôture |
| Accounts | Comptes bancaires/cash, rapprochements |
| Transactions | Revenus/dépenses/virements/remboursements |
| Categories / Merchants | Catégories, commerçants, tags |
| Budgets | Budgets période, enveloppes, alertes |
| Savings | Objectifs, versements, progressions |
| Subscriptions | Abonnements, paiements récurrents |
| Assets / Liabilities | Patrimoine immobilier/mobilier, passifs, amortissements |
| Loans | Crédits, tableaux d'amortissement, remboursements anticipés |
| Investments | Portefeuilles, positions, dividendes, valorisation |
| Forecasts | Prévisions 7/30/60/90 j, scénarios |
| Simulations | Simulations d'achat/prêt/projet |
| Reports | Rapports, statistiques, exports CSV/XLSX/PDF |
| Imports | Imports bancaires (CSV/OFX/QFX) avec mapping |
| Automation | Règles auto, alertes, notifications, historique |
| AI Assistant | Chat local Ollama + tools métier contrôlés |
| Administration | Paramètres, audit, données utilisateur/RGPD |

## 3. Modèle de données (PostgreSQL)
### Noyau identité & foyer
```sql
users(id uuid PK, email unique, name, password_hash, timezone, locale,
      theme ENUM('light','dark'), created_at, deleted_at soft)
households(id uuid PK, name, base_currency CHAR(3), owner_id FK users)
workspace_members(id PK, household_id FK, user_id FK,
      role ENUM('owner','admin','member','viewer'), budget DECIMAL, limits jsonb)
```
### Comptabilité (partie double — cœur du système)
```sql
chart_of_accounts(id uuid PK, code VARCHAR(20) unique, name,
      type ENUM('asset','liability','income','expense','equity'),
      parent_id FK self, system BOOL, is_active BOOL)
accounting_books(id PK, household_id FK, name, opened_at DATE, closed_at DATE NULL)
journals(id PK, book_id FK, date DATE, description,
      source ENUM('manual','import','subscription','automation'),
      external_ref VARCHAR, status ENUM('draft','posted','voided'))
journal_lines(id uuid PK BIGSERIAL, journal_id FK,
      account_id FK, debit DECIMAL(18,4), credit DECIMAL(18,4),
      category_id FK NULL, merchant_id FK NULL, CONSTRAINT sum_check)
-- Règle : SUM(debits)=SUM(credits) par journal (contrainte + trigger SQL).
```
### Finance opérationnelle
```sql
accounts(id PK, household_id FK, name,
      type ENUM('cash','bank','savings','investment','loan_account'),
      currency, initial_balance DECIMAL(18,4), is_common BOOL)
categories(id PK, household_id FK, parent_id FK self, name, icon, color, budget_type)
merchants(id PK, household_id FK, name, normalized_name, category_id FK NULL)
transactions(id uuid PK BIGSERIAL, household_id FK, date DATE,
      type ENUM('income','expense','transfer','refund'),
      account_id_from FK NULL, account_id_to FK NULL,
      amount DECIMAL(18,4), description,
      journal_line_id FK NULL, source, created_by FK users)
budgets(id PK, household_id FK, category_id FK NULL, envelope_id FK NULL,
      period_start DATE, period_end DATE, amount LIMIT DECIMAL, warn_at NUMERIC(3,2))
envelopes(id PK, budget_id FK, name, allocation DECIMAL)
savings_goals(id PK, household_id FK, name, target_amount, deadline,
      account_id FK NULL, status)
savings_contributions(id PK, goal_id FK, date, amount, source_type)
subscriptions(id PK, household_id FK, merchant_id FK, name,
      frequency ENUM('daily','weekly','monthly','yearly'),
      amount, next_due DATE, is_active)
assets(id PK, household_id FK, name, kind ENUM('real_estate','vehicle',...),
      acquisition_value, acquired_at, current_value, notes jsonb)
liabilities(id PK, household_id FK, name, kind, total_amount, interest_rate,
      due_date, account_id FK NULL)
loan_amortizations(id PK, liability_id FK, period, principal, interest, balance)
investment_positions(id PK, household_id FK, asset_ref, type,
      quantity NUMERIC(28,10), unit_cost, acquired_at)
forecasts(id PK, household_id FK, horizon ENUM('7d','30d','60d','90d'),
      scenario ENUM('optimistic','realistic','cautious'), data jsonb, generated_at)
simulations(id PK, household_id FK, kind, inputs jsonb, results jsonb, created_by)
automation_rules(id PK, household_id FK, trigger jsonb, actions jsonb, is_active,
      last_run_at, log jsonb)
nnotifications(id PK, user_id FK, type, title, body, read_at NULL)
audit_logs(id BIGSERIAL, actor_id FK, action, entity_type, entity_id,
      before jsonb, after jsonb, ip INET, created_at)
ai_conversations(id PK, user_id FK, message, response, tool_calls jsonb,
      created_at)   -- conversation locale, JAMAIS de données hors machine
```

## 4. Règles comptables
1. Toute transaction opérationnelle génère OU s'imprime dans une écriture partie double équilibrée (dette=crédit).
2. Montants stockés en `DECIMAL(18,4)` — jamais de float ; arrondis bancaires explicites.
3. Un journal posté est figé : correction par writingback uniquement, jamais UPDATE.
4. Clôtures annuelles bloquées pour écriture antérieure (sauf admin + justification).
5. Transaction idempotente (clé `source + external_ref` unique) pour imports sans doublons.

## 5. API REST (extrait, préfixe `/api/v1`)
| Méthode | Route | Rôle |
|---|---|---|
| POST | /auth/register, /auth/login, /auth/logout | Session Sanctum |
| GET/POST | /households, /household-members | Foyers |
| GET | /accounts?period= | Comptes + soldes |
| GET/POST | /transactions | Transactions (validée) |
| POST | /transactions/bulk | Imports |
| GET/POST | /budgets, /enveloppes | Budgets |
| GET | /dashboard/widgets, /reports/{type} | Dashboard & rapports |
| GET/POST | /simulations, /forecasts | Simulations/prévisions |
| POST | /ai/chat | Assistant local (tools contrôlés) |
| GET/POST | /automation/rules | Automatisations |

## 6. Sécurité
- **Auth** : Sanctum, sessions expirables, rate limiting login, hash bcrypt/argon2.
- **RBAC** : policies par foyer ; roles owner/admin/member/viewer ; permissions fines par module.
- **Données financières** : chiffrement at-rest des champs sensibles (notes), HTTPS local recommandé, journal d'audit complet (qui/quoi/quand).
- **IA locale — garde-fous absolus** :
  - LLM uniquement via Ollama `localhost:11434` — aucune sortie réseau possible par défaut.
  - Pas de SQL libre : tools métier typés (`getSpending`, `analyzeBudget`, ...)
    appelés par le backend après validation du schéma JSON du tool-call.
  - Toute action d'écriture (créer budget, catégoriser...) exige une confirmation utilisateur explicite côté UI.
  - Périmètre limité aux données autorisées du foyer de l'utilisateur ; conversation stockée localement.
- **Validation** : FormRequests systématiques, `DECIMAL` + arrondis comptables côté service, jamais de calcul monétaire dans Vue.

## 7. Frontend (Vue 3)
- Vite + TypeScript strict, Tailwind CSS, Pinia (store par module), Vue Router (gardes auth/foyer).
- ECharts pour graphiques ; design tokens mode clair/sombre ; responsive mobile-first.
- Dashboard : widgets drag & drop redimensionnable, dashboards multiples personnalisables.

## 8. Ordre de développement retenu
É3 init → É4 auth/workspaces → É5 moteur comptable (cœur) → É6 comptes/transactions → É7 budgets → É8 dashboard → É9 épargne/abonnés → É10 patrimoine/crédits → É11 investissements → É12 prévisions/sims → É13 IA locale → É14 automations/famille → É15 imports/exports/reports.

Livrables Étape 2 : ce document de conception + modèle SQL ci-dessus.
