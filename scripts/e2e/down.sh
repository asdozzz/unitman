#!/usr/bin/env bash
# Останавливает e2e-сервисы, не трогая dev-стек и его БД.
set -euo pipefail

# shellcheck disable=SC1091
. "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

e2e_compose stop web-e2e web-worker-e2e web-temporal-e2e front-e2e mailpit
e2e_compose rm -f web-e2e web-worker-e2e web-temporal-e2e front-e2e mailpit
