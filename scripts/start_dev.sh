#!/usr/bin/env bash
# Démarrage natif du dev NEXUS Finance (aucun Docker)
set -euo pipefail
cd "$(dirname "$0")/.."

# PostgreSQL natif
pg_lsclusters 2>/dev/null | grep -q '16' || pg_createcluster 16 main --start
systemctl start postgresql 2>/dev/null || service postgresql start || true

# Ollama local (IA financière locale uniquement)
(systemctl is-active ollama 2>/dev/null || ollama serve & ) >/dev/null 2>&1 || true

# Backend Laravel (php natif — PHP 8.3 requis)
[ -d backend/vendor ] || (cd backend && composer install)
cd backend
php artisan key:generate --force --no-interaction 2>/dev/null || true
php artisan migrate --force
php artisan serve --host=0.0.0.0 --port=8000 &
BACK_PID=$!

# Frontend Vue 3 + Vite (Node natif)
cd ../frontend
[ -d node_modules ] || npm install
npm run dev -- --host 0.0.0.0 &
FRONT_PID=$!

echo "Backend API : http://localhost:8000   |  Frontend : http://localhost:5173"
cleanup() { kill $BACK_PID $FRONT_PID 2>/dev/null; exit 0; }
trap cleanup INT TERM
wait
