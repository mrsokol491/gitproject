#!/usr/bin/env bash
# git-credential-multi.sh — credential helper нескольких Git-хостов (GitProject Workspace Hub).
# Портативно: корень репозитория и .env берутся из HUB_ROOT (bin/lib/common.sh).
# Читает запрос git из stdin ЦЕЛИКОМ (protocol/host/path), выбирает токен из .env.
# Схема (fallback, см. common.sh env_get_host_user/env_get_host_token):
#   USER:  <PREFIX>_USER  -> <PREFIX>_PROJECT_USER -> <PREFIX>_HUB_USER
#   TOKEN: <PREFIX>_TOKEN -> <PREFIX>_PROJECT_TOKEN -> <PREFIX>_HUB_TOKEN
# Дополнительный fallback username: owner из path (первый сегмент).
# "placeholder" в .env трактуется как отсутствие значения.
# При пустом токене: подсказка в stderr про API-ТОКЕН, молчаливый выход (git спросит сам).

set -u

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
source "$SCRIPT_DIR/common.sh"

op="${1:-}"
if [ "$op" != "get" ]; then
    cat >/dev/null 2>&1 || true
    exit 0
fi

input="$(cat 2>/dev/null || true)"
host="$(printf '%s\n' "$input" | sed -n 's/^host=//p' | tail -n 1 | tr -d '\r')"
path="$(printf '%s\n' "$input" | sed -n 's/^path=//p' | tail -n 1 | tr -d '\r')"
[ -n "$host" ] || exit 0

env_file="${HUB_ROOT}/.env"
if [ ! -r "$env_file" ]; then
    echo "git-credential-multi: нет читаемого .env ($env_file)" >&2
    exit 0
fi

case "$host" in
    gitverse.ru)         prefix="GITVERSE" ;;
    gitflic.ru)          prefix="GITFLIC" ;;
    git.sourcecraft.dev) prefix="SOURCECRAFT" ;;
    hub.mos.ru)          prefix="MOSHUB" ;;
    altlinux.space)      prefix="ALTLINUX" ;;
    github.com)          prefix="GITHUB" ;;
    gitlab.com)          prefix="GITLAB" ;;
    codeberg.org)        prefix="CODEBERG" ;;
    gitea.com)           prefix="GITEA" ;;
    v17.next.forgejo.org) prefix="FORGEJO" ;;
    *) exit 0 ;;
esac

# Унифицированное чтение (см. common.sh: env_get_host_user/env_get_host_token).
# Порядок: <PREFIX>_USER  -> <PREFIX>_PROJECT_USER -> <PREFIX>_HUB_USER
#          <PREFIX>_TOKEN -> <PREFIX>_PROJECT_TOKEN -> <PREFIX>_HUB_TOKEN
user="$(env_get_host_user "$prefix")"
token="$(env_get_host_token "$prefix")"

# Fallback username: owner из path, который передаёт git (owner/repo.git).
if [ -z "$user" ] && [ -n "$path" ]; then
    user="${path%%/*}"
fi

if [ -z "$token" ]; then
    echo "git-credential-multi: для $host не задан токен в .env (${prefix}_TOKEN / ${prefix}_PROJECT_TOKEN / ${prefix}_HUB_TOKEN)." >&2
    echo "Если git спросит Password — введите API-ТОКЕН $host (Настройки -> Приложения/Access Tokens), НЕ пароль аккаунта." >&2
    exit 0
fi
if [ -z "$user" ]; then
    echo "git-credential-multi: для $host не определён username: задайте ${prefix}_USER (или ${prefix}_PROJECT_USER / ${prefix}_HUB_USER) в .env." >&2
    exit 0
fi

printf 'username=%s\npassword=%s\n' "$user" "$token"