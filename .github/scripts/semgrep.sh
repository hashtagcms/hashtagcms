#!/usr/bin/env bash
# Semgrep for CI. Usage: semgrep.sh "<rule packs>"   e.g. "p/php p/secrets"
# Writes every finding to $RUNNER_TEMP/semgrep.sarif (for the Security tab), then fails only on findings that are new
# compared with the pull request's base or, on a push, the commit before the push.
set -uo pipefail

configs=()
for pack in $1; do configs+=(--config "$pack"); done

git config --global --add safe.directory "$PWD"

semgrep scan "${configs[@]}" --metrics=off --sarif --output "${RUNNER_TEMP:-/tmp}/semgrep.sarif" --quiet || true

base=""
if [ "${EVENT:-}" = "pull_request" ]; then
  base="${PR_BASE:-}"
elif [ -n "${BEFORE:-}" ] && [ "$BEFORE" != "0000000000000000000000000000000000000000" ] \
    && git cat-file -e "${BEFORE}^{commit}" 2>/dev/null; then
  base="$BEFORE"
fi

if [ -z "$base" ]; then
  echo "No earlier commit to compare with: findings are reported to the Security tab only."
  exit 0
fi

echo "Checking for findings added since ${base}"
semgrep scan "${configs[@]}" --metrics=off --error --baseline-commit "$base"
