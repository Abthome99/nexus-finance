# NEXUS Finance — Guide de production (VM)

Dernière mise à jour : 2026-12-16 · Cible : `10.30.0.145` / `/opt/nexus-app`

## Architecture d'exploitation (100 % natif, aucun Docker)

| Service | Rôle | État attendu |
|---|---|---|
| `nexus-api.service` | API Laravel (`artisan serve`, port 8000) via nginx | active/enabled |
| `nginx` | Frontend Vue (`/var/www/nexus`) + proxy `/api/v1/*` | active/enabled |
| `postgresql` | Base `nexus_finance` | active/enabled |

## Tâches planifiées (systemd timers)

| Timer | Horaire | Commande |
|---|---|---|
| `nexus-backup.timer` | chaque nuit 03:00 | `/usr/local/bin/nexus-backup.sh` → `/var/backups/nexus/` (rétention 14 j) |
| `nexus-recurring-alerts.timer` | chaque jour 07:45 | `php artisan nexus:recurring-alerts` |
| `nexus-occurrences.timer` | chaque lundi 04:15 | `php artisan nexus:occurrences:generate` (horizon 12 mois) |

Tous les timers sont `Persistent=true` : rattrapent l'exécution manquée après un arrêt.

## Opérations courantes

```bash
# Vérifier l'état général
systemctl status nexus-api nginx postgresql --no-pager | grep Active
systemctl list-timers nexus-* --no-pager

# Logs
journalctl -u nexus-api -n 50 --no-pager
tail -50 /opt/nexus-app/storage/logs/laravel.log
tail -20 /var/backups/nexus/backup.log

# Sauvegarder / restaurer manuellement
bash /usr/local/bin/nexus-backup.sh
gunzip -c /var/backups/nexus/<fichier>.sql.gz | psql -U <dbuser> nexus_finance

# Reconstruire le frontend après modification
cd nexus-finance/frontend && npm run build   # puis copier dist/ vers /var/www/nexus
```

## Fonctionnalités « récurrentes » en production

- Échéances générées à horizon 12 mois (contrainte UNIQUE anti-doublon SQL).
- Paiement d'échéance avec comptabilisation partie double et détection anti-double-comptabilisation (UNIQUE `occurrence_id`, refus 409).
- Alertes : seuils 30/15/7/3 j + jour J + manqué + fin d'essai + hausse tarifaire + double prélèvement suspecté + abonnement oublié — configurables via Paramètres.
- Détection de charges récurrentes dans les transactions (suggestions, jamais de création automatique).
- Rapports consolidés + export CSV (`/api/v1/recurring/export.csv`).
- Assistant IA local : contexte charges/échéances injecté automatiquement (aucune donnée financière vers l'extérieur).

## Déploiement d'une nouvelle version (backend)

```bash
scp <fichiers>.php root@10.30.0.145:/opt/nexus-app/...
cd /opt/nexus-app && php artisan migrate --force   # si migration
php artisan optimize:clear && systemctl restart nexus-api
curl -sS -o /dev/null -w '%{http_code}\n' http://127.0.0.1/api/v1/subscriptions/dashboard  # 401 attendu sans jeton
```
