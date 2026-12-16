# NEXUS Finance — Application financière personnelle et familiale complète avec IA 100 % locale.

## Stack (tout natif, AUCUN Docker)
- **Backend** : PHP 8.3 + Laravel 11 (API REST Sanctum)
- **Frontend** : Vue 3 + TypeScript + Vite + Tailwind CSS + Pinia + ECharts
- **Base de données** : PostgreSQL 16 natif (comptabilité partie double intégrale)
- **IA** : Ollama local uniquement — aucune donnée financière envoyée au cloud

## Démarrage rapide (Ubuntu 24.04)
```bash
sudo bash scripts/install_nexus.sh   # installation native complète
chmod +x scripts/*.sh
./scripts/start_dev.sh               # API :8000 + frontend :5173
```

## Documentation
| Fichier | Contenu |
|---|---|
| `docs/01_ENVIRONNEMENT.md` | Étape 1 — audit système & décisions |
| `docs/02_CONCEPTION.md` | Étape 2 — architecture, modèle de données, sécurité |
| `backend/.env.example` | Étape 3 — configuration environnement |

## Principes
- Monolithe modulaire (jamais microservices)
- Toute écriture comptable via le moteur partie double équilibré
- L'IA passe exclusivement par des tools métier contrôlés + confirmation utilisateur
- Journal d'audit complet, RBAC par foyer
