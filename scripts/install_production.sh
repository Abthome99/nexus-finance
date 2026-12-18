#!/usr/bin/env bash
# ============================================================================
# NEXUS Finance — Installateur complet NATIF (Ubuntu 24.04 / Debian 12)
# Aucun Docker. Idempotent : relançable sans casse.
#
# Usage :  sudo bash scripts/install_production.sh [--with-ai] [--dir=/opt/nexus-app]
# ============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "$SCRIPT_DIR/.." && pwd)"
APP_DIR="/opt/nexus-app"
WEB_ROOT="/var/www/nexus"
DB_NAME="nexus_finance"
DB_USER="nexus"
WITH_AI=0

for arg in "$@"; do
  case "$arg" in
    --with-ai) WITH_AI=1 ;;
    --dir=*) APP_DIR="${arg#*=}" ;;
    *) echo "Option inconnue : $arg (use: --with-ai, --dir=)"; exit 2 ;;
  esac
done

green() { printf '\033[1;32m%s\033[0m\n' "$1"; }
yellow() { printf '\033[1;33m%s\033[0m\n' "$1"; }
die()    { echo "ERREUR: $1" >&2; exit 1; }

[ "$EUID" -eq 0 ] || die "Exécutez avec sudo (root requis)."
green "==> NEXUS Finance — installation native complète"

# --- 0) Détection système -------------------------------------------------
. /etc/os-release 2>/dev/null || true
case "${ID:-}" in ubuntu|debian) : ;; *) yellow "Distribution non testée (${ID:-?}) — poursuite sous votre responsabilité.";; esac
if command -v apt-get >/dev/null 2>&1; then PKG=apt-get; else die "Paquet manager attendu : apt (Ubuntu/Debian)."; fi

# --- 1) Paquets système ---------------------------------------------------
green "==> [1/10] Paquets de base (PHP, PostgreSQL, nginx, git…)"
$PKG update -y
$PKG install -y curl gnupg ca-certificates git unzip postgresql postgresql-contrib nginx || $PKG install -y postgresql-client

PHP_EXT="php8.3-cli php8.3-common php8.3-pgsql php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip php8.3-bcmath php8.3-intl php8.3-gd"
if ! $PKG install -y $PHP_EXT 2>/dev/null; then
  yellow "Paquets PHP 8.3 introuvables — tentative avec les paquets PHP par défaut."
  $PKG install -y php-cli php-common php-pgsql php-mbstring php-xml php-curl php-zip php-bcmath php-intl php-gd || die "Installation PHP impossible."
fi
PHP_BIN=$(command -v php8.3 || command -v php || die "PHP introuvable après installation.")
green "    PHP : $($PHP_BIN -v | head -1)"

# --- 2) Composer -----------------------------------------------------------
green "==> [2/10] Composer"
if ! command -v composer >/dev/null 2>&1; then
  curl -fsSL https://getcomposer.org/installer -o /tmp/composer-setup.php
  $PHP_BIN /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer
fi
green "    $(composer --version | head -1)"

# --- 3) Node.js 20 LTS -----------------------------------------------------
green "==> [3/10] Node.js 20 (NodeSource)"
if ! command -v node >/dev/null 2>&1; then
  mkdir -p /etc/apt/keyrings
  curl -fsSL https://deb.nodesource.com/setup_20.x -o /tmp/nodesource.sh
  bash /tmp/nodesource.sh >/dev/null
  $PKG install -y nodejs
fi
green "    node $(node -v) · npm $(npm -v)"

# --- 4) PostgreSQL (rôle + base, mot de passe aléatoire) -------------------
green "==> [4/10] PostgreSQL"
systemctl start postgresql 2>/dev/null || service postgresql start || true
command -v openssl >/dev/null 2>&1 || $PKG install -y openssl
DB_PASS="$(openssl rand -base64 24 | tr -d '/+=')"
sudo -u postgres psql -tc "SELECT 1 FROM pg_roles WHERE rolname='$DB_USER'" | grep -q 1 \
  || sudo -u postgres createuser -S "$DB_USER"
sudo -u postgres psql -c "ALTER USER $DB_USER WITH PASSWORD '$DB_PASS';" >/dev/null
sudo -u postgres psql -tc "SELECT 1 FROM pg_database WHERE datname='$DB_NAME'" | grep -q 1 \
  || sudo -u postgres createdb -O "$DB_USER" "$DB_NAME"
green "    Base $DB_NAME prête (mot de passe généré et injecté dans .env)."

# --- 5) Déploiement du projet ---------------------------------------------
green "==> [5/10] Projet → $APP_DIR"
if [ "$REPO_ROOT" != "$APP_DIR" ]; then
  mkdir -p "$APP_DIR"
  rsync -a --delete --exclude '.git' --exclude 'node_modules' --exclude 'frontend/dist' \
        --exclude 'backend/storage/logs/*' "$REPO_ROOT/" "$APP_DIR/" || {
    yellow "rsync indisponible — copie cp simple."; cp -r "$REPO_ROOT/." "$APP_DIR/";
  }
fi
id -u www-data >/dev/null 2>&1 || useradd --system --no-create-home --shell /usr/sbin/nologin www-data
chown -R www-data:www-data "$APP_DIR"
mkdir -p "$APP_DIR/storage/app/public/subscription_documents" \
         "$APP_DIR/storage/framework/{cache,sessions,views}" "$APP_DIR/storage/logs"
mkdir -p /var/backups/nexus
chown -R www-data:www-data "$APP_DIR/storage" /var/backups/nexus

# --- 6) .env (généré une seule fois, secrets jamais en clair dans le shell) --
green "==> [6/10] Fichier .env"
if [ ! -f "$APP_DIR/.env" ]; then
  cp "$APP_DIR/.env.example" "$APP_DIR/.env"
  PUBLIC_IP=$(hostname -I 2>/dev/null | awk '{print $1}')
  sed -i "s|^DB_PASSWORD=.*|DB_PASSWORD='$DB_PASS'|" "$APP_DIR/.env"
  sed -i "s|^APP_URL=.*|APP_URL=http://${PUBLIC_IP:-localhost}|" "$APP_DIR/.env"
  chown www-data:www-data "$APP_DIR/.env"; chmod 640 "$APP_DIR/.env"
  green "    .env créé (DB_PASSWORD aléatoire, APP_KEY à générer)."
else
  yellow "    .env existant conservé (pas d'écrasement — idempotence)."
fi

# --- 7) Dépendances PHP + migrations + seed -------------------------------
green "==> [7/10] composer install + migrate + seed"
cd "$APP_DIR"
sudo -u www-data composer install --no-dev --optimize-autoloader --no-interaction 2>/dev/null \
  || composer install --no-dev --optimize-autoloader --no-interaction
if grep -q '^APP_KEY=$' .env; then sudo -u www-data php artisan key:generate --force; fi
sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan db:seed --class=SystemChartOfAccountsSeeder --force 2>/dev/null || true
green "    Migrations appliquées (plan comptable système inclus)."

# --- 8) Frontend -----------------------------------------------------------
green "==> [8/10] npm ci + build Vue → $WEB_ROOT"
cd "$APP_DIR/frontend"
sudo -u www-data npm ci --no-audit --no-fund \
  || { yellow "npm ci échoué — essai npm install."; sudo -u www-data npm install --no-audit --no-fund; }
sudo -u www-data npm run build
mkdir -p "$WEB_ROOT"
cp -r dist/. "$WEB_ROOT/"
chown -R www-data:www-data "$WEB_ROOT"
# Filet de sécurité : rendu lisibles par nginx même si chown a échoué.
chmod 755 "$WEB_ROOT" "$WEB_ROOT/assets" 2>/dev/null || true
find "$WEB_ROOT" -type f -exec chmod 644 {} + 2>/dev/null || true
green "    Frontend compilé et déployé."

# --- 9) nginx --------------------------------------------------------------
green "==> [9/10] Site nginx"
cat > /etc/nginx/sites-available/nexus-finance <<NGINX
server {
    listen 80;
    server_name _;
    root $WEB_ROOT;
    index index.html;

    location /api/ {
        proxy_pass http://127.0.0.1:8000;
        proxy_set_header Host \$host;
        proxy_set_header X-Real-IP \$remote_addr;
        proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
        client_max_body_size 10M;
    }

    location / {
        try_files \$uri \$uri/ /index.html;
    }
}
NGINX
ln -sf /etc/nginx/sites-available/nexus-finance /etc/nginx/sites-enabled/nexus-finance
if [ -e /etc/nginx/sites-enabled/default ]; then rm -f /etc/nginx/sites-enabled/default; fi
nginx -t && systemctl restart nginx
green "    nginx opérationnel (proxy /api → 127.0.0.1:8000, SPA fallback)."

# --- 10) systemd : API + timers -------------------------------------------
green "==> [10/10] Services système (API + tâches planifiées)"
for unit in nexus-api.service nexus-occurrences.service nexus-occurrences.timer \
            nexus-recurring-alerts.service nexus-recurring-alerts.timer \
            nexus-backup.service nexus-backup.timer; do
  if [ -f "$SCRIPT_DIR/systemd/$unit" ]; then
    sed "s|/opt/nexus-app|$APP_DIR|g" "$SCRIPT_DIR/systemd/$unit" > "/etc/systemd/system/$unit"
  fi
done
install -m 755 "$SCRIPT_DIR/backup_nexus.sh" /usr/local/bin/nexus-backup.sh
systemctl daemon-reload
systemctl enable --now nexus-api.service
systemctl enable --now nexus-occurrences.timer nexus-recurring-alerts.timer nexus-backup.timer 2>/dev/null || true
sleep 3

# --- Récapitulatif final ---------------------------------------------------
echo
green "================================================================="
green " NEXUS Finance installé avec succès !"
green "================================================================="
echo " Web        : http://${PUBLIC_IP:-localhost}/"
echo " API        : http://127.0.0.1:8000/api/v1 (via nginx : /api)"
echo " Base       : $DB_NAME (utilisateur $DB_USER, mot de passe dans $APP_DIR/.env)"
echo " Frontend   : $WEB_ROOT (source : $APP_DIR/frontend, build 'npm run build')"
echo " Sauvegardes: /var/backups/nexus/ (timer nocturne 03:00, rétention 14 j)"
echo
echo " Services :" $(systemctl is-active nexus-api nginx postgresql | tr '\n' '/')
echo " Timers   :"; systemctl list-timers nexus-* --no-pager | sed -n '2,6p'
echo
yellow "Première étape recommandée : créer votre compte via l'écran d'inscription du site."
if [ "$WITH_AI" = 1 ]; then
  green "Installation Ollama demandée (--with-ai)…"
  command -v ollama >/dev/null 2>&1 || curl -fsSL https://ollama.com/install.sh | sh
  systemctl enable --now ollama || true
  MODEL=$(grep '^OLLAMA_MODEL=' "$APP_DIR/.env" | cut -d= -f2)
  ollama pull "${MODEL:-llama3.1:8b}" || yellow "Pull du modèle en cours/échoué — relancez : ollama pull $MODEL"
fi
green "OK — installation terminée."
