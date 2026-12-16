# ÉTAPE 1 — RAPPORT D'ENVIRONNEMENT NEXUS FINANCE

## Système détecté
| Élément | Valeur |
|---|---|
| OS | Ubuntu 24.04.5 LTS (Noble) x86_64, kernel 6.8.0-155 |
| CPU / RAM | 10 cœurs / 62 GiB — conforme aux exigences Ollama + PostgreSQL |
| Node.js | v20.18.1 ✅ (compatible Vue 3 / Vite) |
| npm | 10.8.2 ✅ |
| Git | 2.43.0 ✅ |
| PostgreSQL | Binaires 16 présents côté client ; cluster serveur à initialiser ⚠️ |
| PHP | ❌ Absent → installation native PHP 8.3 requise |
| Composer | ❌ Absent |
| Ollama | ❌ Absent (port 11434 inactif) |

## Contraintes de la session de développement
L'environnement d'exécution est un bac à sable en lecture seule côté système :
PHP/Composer/Ollama ne peuvent y être installés. Le projet est donc livré :
1. En code source complet et structuré dans `nexus-finance/` ;
2. Avec `scripts/install_nexus.sh` (installation native Ubuntu cible, aucun Docker) ;
3. Frontend outillée directement ici (Node 20 disponible).

## Décisions techniques actées
- PHP **8.3** + extensions (pdo_pgsql, mbstring, intl, bcmath, gd, xml, curl, zip, sodium)
- PostgreSQL **16**, cluster `main`, base `nexus_finance`, rôle applicatif `nexus`
- Node **20 LTS** + Vite + TypeScript + Tailwind + Pinia + Vue Router
- Ollama natif (service systemd), modèle initial `llama3.1:8b`
- **Aucun Docker** — uniquement paquets système et binaires natifs

Livrables Étape 1 : ce rapport + `scripts/install_nexus.sh`.
