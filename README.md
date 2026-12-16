# NEXUS Finance — Application financière personnelle et familiale complète avec IA 100 % locale.

## Stack (tout natif, AUCUN Docker)
- **Backend** : PHP 8.3 + Laravel 11 (API REST Sanctum)
- **Frontend** : Vue 3 + TypeScript + Vite + Tailwind CSS + Pinia + ECharts
- **Base de données** : PostgreSQL 16 natif (comptabilité partie double intégrale)
- **IA** : Ollama local uniquement — aucune donnée financière envoyée au cloud

## Installation sur une nouvelle VM (Ubuntu 24.04 / Debian 12)
**Le dépôt est privé** : clonez avec un token Personnel (Fine-grained, « Contents: Read-only » suffit) ou une clé SSH deploy.
```bash
sudo apt install -y git
git clone https://<TOKEN>@github.com/Abthome99/nexus-finance.git /opt/src-nexus
cd /opt/src-nexus && sudo bash scripts/install_production.sh   # + --with-ai pour Ollama
```
L'installateur automatisse les 10 étapes : paquets natifs (PHP/PostgreSQL/nginx/Node 20), base + utilisateur à mot de passe aléatoire, `.env` sécurisé, migrations + plan comptable, build Vue déployé, site nginx, service API systemd et timers (échéances/alertes/sauvegardes). Voir `docs/INSTALLATION_NOUVELLE_VM.md` pour le détail et le dépannage.

## Développement local
```bash
./scripts/start_dev.sh   # API :8000 + frontend Vite :5173 (legacy install_nexus.sh pour l'environnement seul)
```

## Documentation
| Fichier | Contenu |
|---|---|
| `docs/INSTALLATION_NOUVELLE_VM.md` | **Installation depuis Git sur une VM vierge** (10 étapes + dépannage) |
| `docs/PRODUCTION.md` | Exploitation : timers, sauvegardes, restauration, déploiement d'une version |
| `docs/02_CONCEPTION.md` | Architecture, modèle de données, sécurité |
| `scripts/systemd/` | Unités systemd + timers livrées (installées automatiquement) |

## Principes
- Monolithe modulaire (jamais microservices)
- Toute écriture comptable via le moteur partie double équilibré
- L'IA passe exclusivement par des tools métier contrôlés + confirmation utilisateur
- Journal d'audit complet, RBAC par foyer
