#!/usr/bin/env bash
# ============================================================
# NEXUS FINANCE — Script d'installation native Ubuntu 24.04
# Aucun Docker. Installation 100% native.
# Usage: sudo bash install_nexus.sh
# ============================================================
set -euo pipefail

echo "==> [1/5] Mise a jour des paquets"
apt update && apt upgrade -y

echo "==> [2/5] PHP 8.3 + extensions Laravel/PostgreSQL"
apt install -y \
  php8.3-cli php8.3-common php8.3-pgsql php8.3-mbstring \
  php8.3-xml php8.3-curl php8.3-zip php8.3-bcmath \
  php8.3-intl php8.3-gd php8.3-sqlite3

echo "==> [3/5] Composer"
if ! command -v composer &>/dev/null; then
  php -r "copy('https://getcomposer.org/installer', 'composer-setup.php');"
  php composer-setup.php --install-dir=/usr/local/bin --filename=composer
fi

echo "==> [4/5] PostgreSQL 16 serveur + cluster + base"
apt install -y postgresql-16 postgresql-contrib
if ! pg_lsclusters | grep -q '16'; then
  pg_createcluster 16 main --start
else
  systemctl start postgresql || service postgresql start
fi
sudo -u postgres psql -tc "SELECT 1 FROM pg_roles WHERE rolname='nexus'" | grep -q 1 \
  || sudo -u postgres createuser -S nexus
sudo -u postgres psql -tc "SELECT 1 FROM pg_database WHERE datname='nexus_finance'" | grep -q 1 \
  || sudo -u postgres createdb -O nexus nexus_finance

echo "==> [5/5] Ollama natif + service"
if ! command -v ollama &>/dev/null; then
  curl -fsSL https://ollama.com/install.sh | sh
fi
systemctl enable --now ollama || true
ollama pull llama3.1:8b || true

echo ""
echo "================ VERIFICATIONS ================"
php -v | head -2
composer --version
psql --version
pg_lsclusters
ollama --version 2>/dev/null | head -1
ollama list 2>/dev/null | head -5
echo "============================================"
echo "OK - Environnement NEXUS Finance pret."
