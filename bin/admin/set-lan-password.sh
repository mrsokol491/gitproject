#!/usr/bin/env bash
# Задать пароль LAN для хаба и GitStore. Ввод скрытый, в чат и в ps не попадает.
set -euo pipefail

H="${HUB_ROOT:-$HOME/gitproject}"
err() { printf '\033[1;31m[x]\033[0m %s\n' "$*" >&2; }

[ -d "$H" ] || { err "Нет каталога: $H"; exit 1; }
[ -t 0 ] || { err "Нужен интерактивный терминал"; exit 1; }

printf 'Пароль для https://<IP>/hub/ и /store/ (имя пользователя любое).\n'
read -r -s -p 'Новый пароль (минимум 8 символов): ' P1; printf '\n'
read -r -s -p 'Повторите пароль: ' P2; printf '\n'

if [ "$P1" != "$P2" ]; then
  err "Пароли не совпали"
  exit 1
fi
if [ "${#P1}" -lt 8 ]; then
  err "Пароль короче 8 символов"
  exit 1
fi

printf '%s' "$P1" | php "$H/bin/admin/set-lan-password.php"
unset P1 P2
