# NEXUS Finance

Application financière personnelle/familiale **premium**, **100 % locale** : aucune donnée
financière ne quitte votre machine. L'assistant IA repose exclusivement sur **Ollama**
(installation locale). Aucun cloud, aucune API externe, **aucun Docker** — installation
native uniquement (Linux/Windows/macOS), services systemd.

## Stack technique

| Couche | Technologie |
|---|---|
| Backend | PHP 8.x / Laravel 13, PostgreSQL natif, Sanctum, API REST sécurisée |
| Frontend | Vue 3.5 + TypeScript strict, Vite 7, Pinia, Tailwind, ECharts — design glassmorphism premium (thèmes Dark/Light, UI en français) |
| Montants | `decimal(18,4)` PostgreSQL + bcmath — **jamais de flottants** |
| IA | Ollama local uniquement ; contexte en lecture seule ; erreurs honnêtes (jamais d'invention) |

## Fonctionnalités

Comptabilité en partie double (virements internes neutres), comptes, catégories, budgets
avec seuils d'alerte, épargne, abonnements idempotents, actifs, crédits à annuité
constante, investissements, prévisions 7/30/60/90 jours, simulations, **imports CSV/PDF**
(extraction locale via pdftotext, classification automatique sur les catégories existantes
du foyer avec validation humaine des cas ambigus, anti-doublons), exports réels
CSV/XLSX/PDF, assistant IA local, automatisations (déclencheurs + cooldown), famille
(rôles owner/admin/member), dashboard KPIs, rapports, et le module **Projets** (11 volets :
budget par catégorie avec financements et imprévus, tâches/sous-tâches/jalons, planning
avec Gantt et calendrier mensuel, documents stockés localement avec dossiers, prévisions
honnêtes à scénarios étiquetés, assistant projet, journal d'activité).

## Installation locale (native, sans Docker)

```bash
# Backend
composer install
cp .env.example .env        # puis renseigner la connexion PostgreSQL
php artisan key:generate
php artisan migrate --force
php artisan serve --port=8899

# Frontend
npm ci
npm run build               # build production (vue-tsc strict + vite)
npm run dev                 # serveur de développement (proxy /api vers le backend)
```

## Tests

- **Backend** : `php artisan test` — base PostgreSQL dédiée (`nexus_finance_test`) — jamais
  la base réelle ; données E2E préfixées `TEST`/`E2E TEST`, nettoyage par motifs SQL nommés.
- **Frontend** : `npm test` (Vitest) et `npm run build` (typage strict + bundling).

## Sécurité

Isolation par foyer systématique (en-tête `X-Household-Id`, vérifié à chaque requête),
validations serveur robustes, stockage local uniquement (jamais de cloud), aucun scraping
ni récupération d'identifiants bancaires non autorisés, pas de double comptabilisation,
toute suppression destructive soumise à confirmation humaine explicite.

## Structure du dépôt

```
backend/   Laravel 13 — app/Modules/* (auth, foyers, comptabilité, projets, imports, …),
           database/migrations, tests/Feature
frontend/  Vue 3 + TS strict — src/views (19 vues), src/api, src/stores, tests
```
