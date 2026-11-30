#!/usr/bin/env bash
# Поднимает e2e-сервисы и готовит чистую БД.
set -euo pipefail

# shellcheck disable=SC1091
. "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

e2e_compose up -d --build web-e2e web-worker-e2e web-temporal-e2e front-e2e mailpit

"$(dirname "${BASH_SOURCE[0]}")/wait.sh"

# В CI ключей нет: генерируем их в контейнере до миграций.
# Локально не включаем, чтобы не инвалидировать dev-токены.
if [ "${E2E_GENERATE_KEYS:-0}" = "1" ]; then
  e2e_php web-e2e php bin/console lexik:jwt:generate-keypair --overwrite --env=dev
fi

"$(dirname "${BASH_SOURCE[0]}")/reset.sh"

echo "E2E-стенд готов: ${E2E_FRONT_URL} -> ${E2E_API_URL}"
