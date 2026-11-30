#!/usr/bin/env bash
# Общие функции e2e-скриптов: compose-команда и проверка окружения.
set -euo pipefail

E2E_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$E2E_ROOT"

if [ ! -f .env ]; then
  echo "Не найден .env в $E2E_ROOT" >&2
  exit 1
fi

if [ ! -f .env.e2e ]; then
  echo "Не найден .env.e2e в $E2E_ROOT" >&2
  exit 1
fi

# Читаем только присваивания KEY=VALUE и не трогаем readonly-переменные
# оболочки (UID/GID): обычный `source .env` падает на них в bash.
load_env() {
  local file="$1"
  local line key value

  while IFS= read -r line || [ -n "$line" ]; do
    case "$line" in
      ''|'#'*) continue ;;
    esac

    key="${line%%=*}"
    value="${line#*=}"

    case "$key" in
      UID|GID|HOME|PATH|SHELL|USER|PWD|OLDPWD|SHLVL|HOSTNAME|_) continue ;;
    esac

    export "$key=$value"
  done < "$file"
}

load_env .env
load_env .env.e2e

: "${E2E_DB_NAME:?E2E_DB_NAME не задан}"

case "$E2E_DB_NAME" in
  *_e2e) ;;
  *)
    echo "Отказ: E2E_DB_NAME должен оканчиваться на _e2e, получено '$E2E_DB_NAME'" >&2
    exit 1
    ;;
esac

if ! printf '%s' "$E2E_DB_NAME" | grep -Eq '^[A-Za-z0-9_]+$'; then
  echo "Отказ: E2E_DB_NAME содержит недопустимые символы: '$E2E_DB_NAME'" >&2
  exit 1
fi

e2e_compose() {
  docker compose \
    --env-file .env \
    --env-file .env.e2e \
    -f docker-compose.yml \
    -f compose.e2e.yaml \
    "$@"
}

e2e_php() {
  local service="$1"
  shift
  e2e_compose exec -T "$service" "$@"
}
