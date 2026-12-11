#!/usr/bin/env bash
# bin/install-user.sh — настройка локального Git-окружения для нового пользователя gitproject
#
# Использование:
#   ./bin/install-user.sh                              # интерактивно
#   ./bin/install-user.sh "Иван Иванов" ivan@example.com

set -euo pipefail

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_ROOT="$(cd -- "$SCRIPT_DIR/.." && pwd)"
HELPER="$PROJECT_ROOT/bin/lib/git-credential-multi.sh"

if [[ ! -f "$HELPER" ]]; then
  echo "Ошибка: не найден helper: $HELPER" >&2
  exit 1
fi

if [[ ! -f "$PROJECT_ROOT/.env" ]]; then
  echo "Предупреждение: не найден $PROJECT_ROOT/.env" >&2
  echo "Helper не сможет прочитать токены, пока вы не создадите .env." >&2
fi

echo "[1/4] Права 700 на helper и файлы bin/*"
chmod 700 "$HELPER"
chmod 700 "$PROJECT_ROOT"/bin/* 2>/dev/null || true

GIT_NAME="${1:-${GIT_USER_NAME:-}}"
GIT_EMAIL="${2:-${GIT_USER_EMAIL:-}}"

current_name="$(git config --global --get user.name || true)"
current_email="$(git config --global --get user.email || true)"

if [[ -z "$GIT_NAME" ]]; then
  if [[ -t 0 ]]; then
    read -r -p "user.name [${current_name}]: " GIT_NAME
    GIT_NAME="${GIT_NAME:-$current_name}"
  else
    GIT_NAME="$current_name"
  fi
fi

if [[ -z "$GIT_EMAIL" ]]; then
  if [[ -t 0 ]]; then
    read -r -p "user.email [${current_email}]: " GIT_EMAIL
    GIT_EMAIL="${GIT_EMAIL:-$current_email}"
  else
    GIT_EMAIL="$current_email"
  fi
fi

if [[ -z "$GIT_NAME" || -z "$GIT_EMAIL" ]]; then
  echo "Ошибка: user.name и user.email не заданы." >&2
  echo "Запустите: $0 \"Ваше Имя\" ваш_email@example.com" >&2
  exit 1
fi

echo "[2/4] credential.helper -> $HELPER"
git config --global credential.helper "$HELPER"

echo "[3/4] Глобальные user.name / user.email"
git config --global user.name  "$GIT_NAME"
git config --global user.email "$GIT_EMAIL"

echo "[4/4] Проверяю, что helper видит токен из .env"
host="${GITPROJECT_TEST_HOST:-gitverse.ru}"
out="$(printf 'protocol=https\nhost=%s\n\n' "$host" | "$HELPER" get || true)"
if grep -q '^password=' <<<"$out"; then
  echo "  OK: helper вернул токен для $host"
else
  echo "  ВНИМАНИЕ: helper не вернул токен для $host." >&2
  echo "  Проверьте переменные в $PROJECT_ROOT/.env." >&2
fi

echo
echo "Готово. Текущие настройки:"
printf '  credential.helper -> %s\n' "$(git config --global --get credential.helper)"
printf '  user.name         -> %s\n' "$(git config --global --get user.name)"
printf '  user.email        -> %s\n' "$(git config --global --get user.email)"
