#!/usr/bin/env bash
# gitproject-tag-message.sh <tag> — автогенерация сообщения аннотированного тега.
# Формат:
#   Release <tag>
#   <пустая строка>
#   - <subject> (<short_hash>)
#   ...
# Диапазон: от предыдущего тега (git describe --tags --abbrev=0) до HEAD.
# Если предыдущего тега нет — весь git log HEAD. Лимит — последние 50 коммитов.
# Если диапазон пуст — только "Release <tag>".
set -euo pipefail

TAG="${1:-}"
[ -n "$TAG" ] || { echo "usage: $0 <tag>" >&2; exit 2; }

HUB="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd)"
cd -- "$HUB"
git rev-parse --is-inside-work-tree >/dev/null 2>&1 || { echo "not a git repo" >&2; exit 1; }

PREV="$(git describe --tags --abbrev=0 2>/dev/null || true)"
if [ -n "$PREV" ]; then
    RANGE="${PREV}..HEAD"
else
    RANGE="HEAD"
fi

LOG="$(git log --pretty=format:'- %s (%h)' -n 50 "$RANGE" 2>/dev/null || true)"

if [ -z "$LOG" ]; then
    printf 'Release %s\n' "$TAG"
else
    printf 'Release %s\n\n%s\n' "$TAG" "$LOG"
fi
