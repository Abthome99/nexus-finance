# Installation sur une NOUVELLE VM (depuis Git)

Objectif : reproduire exactement la production actuelle sur une machine Ubuntu 24.04 / Debian 12 vierge.
**Aucun Docker.**

## Prérequis
- VM Ubuntu 24.04 ou Debian 12, accès root/sudo
- Connexion Internet sortante (apt, GitHub, npm, getcomposer)
- ~3 Go d'espace disque

## Étape 1 — Récupérer le code (dépôt PRIVÉ → authentification requise)
```bash
sudo apt update && sudo apt install -y git
# Avec un token Personnel (Fine-grained, scope Contents: Read-only suffit pour cloner) :
git clone https://<TON_TOKEN>@github.com/Abthome99/nexus-finance.git /opt/src-nexus
# OU via une clé SSH deploy (Settings → Deploy keys du dépôt) :
# git clone git@github.com:Abthome99/nexus-finance.git /opt/src-nexus
cd /opt/src-nexus
```
⚠️ Ne jamais commit ton token dans le projet ni l'envoyer par messagerie non chiffrée ; révoque-le après usage.

## Étape 2 — Lancer l'installateur (une seule commande)
```bash
sudo bash scripts/install_production.sh            # sans IA locale
# ou, si la VM doit aussi faire tourner l'assistant IA :
sudo bash scripts/install_production.sh --with-ai   # télécharge le modèle Ollama (~5 Go)
```

L'installateur fait tout, dans cet ordre (idempotent — relançable sans casse) :
1. Paquets système : PHP 8.x + extensions, PostgreSQL, nginx, git, unzip…
2. Composer (getcomposer.org)
3. Node.js 20 LTS (NodeSource)
4. Base `nexus_finance` + utilisateur `nexus` avec **mot de passe aléatoire** (jamais en clair dans les journaux — écrit uniquement dans `.env`, chmod 640)
5. Copie du projet dans `/opt/nexus-app` (user `www-data`, permissions storage correctes)
6. Génération du `.env` (APP_KEY via artisan, DB_PASSWORD aléatoire, APP_URL = IP détectée)
7. `composer install --no-dev` + `migrate --force` + seed du plan comptable système
8. `npm ci` + `npm run build` → frontend déployé dans `/var/www/nexus`
9. Site nginx : SPA fallback + proxy `/api/` → API (port 8000)
10. systemd : service `nexus-api` + timers (échéances lundi 04:15, alertes quotidiennes 07:45, sauvegarde nocturne 03:00)

## Étape 3 — Vérification
```bash
systemctl status nexus-api nginx postgresql --no-pager | grep Active
curl -sS -o /dev/null -w '%{http_code}\n' http://localhost/          # → 200
curl -sS -o /dev/null -w '%{http_code}\n' http://localhost/api/v1/subscriptions/dashboard   # → 401 (normal sans jeton)
```
Puis ouvre `http://<IP-de-la-VM>/` et **crée ton compte** via l'écran d'inscription (le foyer est créé automatiquement).

## Dépannage fréquent
| Symptôme | Cause / solution |
|---|---|
| Clone refuse (403) | Token révoqué/expiré, ou dépôt privé sans accès → générer un nouveau token fine-grained « Contents: Read-only » |
| `composer install` lent/échoué | Vérifier la sortie complète (`--no-dev --optimize-autoloader`) ; relancer l'installateur (idempotent) |
| Build Vue échoue | Node < 18 → réinstaller via NodeSource 20 ; ou vider `/opt/src-nexus/frontend/node_modules` et relancer |
| Port 80 occupé | Another site : modifier le `listen` dans `/etc/nginx/sites-available/nexus-finance` |
| API down (502) | `journalctl -u nexus-api -n 50` ; souvent `.env` manquant ou permissions storage (`chown -R www-data:www-data /opt/nexus-app`) |

## Sauvegarde / restauration
- Sauvegardes nocturnes dans `/var/backups/nexus/` (rétention 14 j) — vérifie `backup.log`.
- Restauration : `gunzip -c <fichier>.sql.gz | sudo -u postgres psql nexus_finance`.
