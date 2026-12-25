#!/usr/bin/env bash
# Живой smoke: сравнивает фактический рендер бейджа, а не строку URL.
# Запуск: bash tests/badge_live_check.sh
# Против локального контейнера: BADGE_BASE=http://127.0.0.1:8090 bash tests/badge_live_check.sh
set -u
BASE="${BADGE_BASE:-https://badge.containerapps.ru}"
fail=0

render() {
  curl -s --max-time 15 "$BASE/$1" \
    | grep -o '<text[^>]*>[^<]*</text>' \
    | sed -e 's/<[^>]*>//g' \
    | paste -sd'|' -
}

check() {
  local path="$1" want="$2" got
  got="$(render "$path")"
  if [ "$got" = "$want" ]; then
    printf 'PASS  %s -> %s\n' "$path" "$got"
  else
    printf 'FAIL  %s\n  want %s\n  got  %s\n' "$path" "$want" "$got"
    fail=$((fail + 1))
  fi
}

xfail() {
  local path="$1" want="$2" got
  got="$(render "$path")"
  if [ "$got" = "$want" ]; then
    printf 'XPASS %s -> %s (сервис исправлен, можно поднимать флаг)\n' "$path" "$got"
  else
    printf 'XFAIL %s (известное ограничение): got %s\n' "$path" "$got"
  fi
}

check 'License-Apache_2.0-green' 'License|Apache 2.0'
check 'PHP-8.3%2B-blue-php' 'PHP|8.3+'
check 'Git-2.30%2B-orange' 'Git|2.30+'
check 'SOKOL491-blue-vk' 'SOKOL491'
check 'channel-sokol491-gitverse-max?style=plastic' 'channel|sokol491'
check 'GitProject-v0.1.18-green?style=plastic' 'GitProject|v0.1.18'
check 'Test-x-purple' 'Test|x'
check 'TEST-%D0%A0%D0%A3%D0%A1%D0%A1%D0%9A%D0%98%D0%99-%23007700?style=for-the-badge&labelColor=rfblue' 'TEST|РУССКИЙ'

xfail 'License-Apache%2D2.0-green' 'License|Apache-2.0'
xfail 'A%5FB-C-blue' 'A_B|C'

if [ "$fail" -eq 0 ]; then
  echo "LIVE ALL PASS"
  exit 0
fi
echo "LIVE FAILURES: $fail"
exit 1
