#!/usr/bin/env bash
# Ждёт готовности API и фронта, не дольше 120 секунд.
set -euo pipefail

# shellcheck disable=SC1091
. "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

wait_for() {
  local url="$1"
  local name="$2"
  local attempts=60

  for _ in $(seq 1 "$attempts"); do
    if curl -fsS --max-time 2 "$url" >/dev/null 2>&1; then
      echo "$name готов: $url"
      return 0
    fi
    sleep 2
  done

  echo "Не дождались $name ($url) за $((attempts * 2)) секунд" >&2
  return 1
}

wait_for "${E2E_API_URL}/doc.json" "API"
wait_for "${E2E_FRONT_URL}/" "Фронт"
