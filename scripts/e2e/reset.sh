#!/usr/bin/env bash
# Пересоздаёт e2e-БД и прогоняет миграции.
set -euo pipefail

# shellcheck disable=SC1091
. "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

psql_db() {
  e2e_compose exec -T postgres \
    psql -v ON_ERROR_STOP=1 -U "$DB_USER" -d postgres "$@"
}

echo "Пересоздаём БД ${E2E_DB_NAME}"

psql_db -c "SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = '${E2E_DB_NAME}' AND pid <> pg_backend_pid();"
psql_db -c "DROP DATABASE IF EXISTS \"${E2E_DB_NAME}\";"
psql_db -c "CREATE DATABASE \"${E2E_DB_NAME}\";"

e2e_php web-e2e php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration --env=dev
# Часть read-моделей создаётся инициализацией проекций, а не миграциями.
e2e_php web-e2e php bin/console app:projections:rebuild all --env=dev
e2e_php web-e2e php bin/console cache:clear --env=dev

# DROP DATABASE terminates живые соединения PHP-ролей: перезапускаем их,
# иначе первый же запрос получит "terminating connection due to administrator command".
e2e_compose restart web-e2e web-worker-e2e web-temporal-e2e >/dev/null

# Ждём только API: фронт может быть внешним (Vite), его проверяет up.sh/wait.sh.
for _ in $(seq 1 60); do
  if curl -fsS --max-time 2 "${E2E_API_URL}/doc.json" >/dev/null 2>&1; then
    break
  fi
  sleep 2
done

echo "БД ${E2E_DB_NAME} готова"
