#!/usr/bin/env bash
# setup-systemd.sh — пересоздание и перезапуск user-юнитов GitProject / GitStore / GitID.
# Вызов вручную или из UI: /api/setup_services.php передаёт --from-web.
set -euo pipefail

_detect_hub_root() {
  local d
  d="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)" || return 1
  while [ "$d" != "/" ]; do
    if [ -d "$d/bin/hub" ] && [ -f "$d/router.php" ]; then
      printf '%s\n' "$d"
      return 0
    fi
    d="$(dirname -- "$d")"
  done
  return 1
}

HUB_ROOT="${HUB_ROOT:-$(_detect_hub_root || printf '%s\n' "$HOME/gitproject")}"
BASE_DIR="$HUB_ROOT"

log()  { printf '\033[1;32m[+]\033[0m %s\n' "$*"; }
warn() { printf '\033[1;33m[!]\033[0m %s\n' "$*" >&2; }
err()  { printf '\033[1;31m[x]\033[0m %s\n' "$*" >&2; }

FROM_WEB=0
if [ "${1:-}" = "--from-web" ]; then FROM_WEB=1; fi

if [ -L "$HUB_ROOT" ]; then
  warn "$HUB_ROOT — симлинк на $(readlink -f "$HUB_ROOT"). Проверь, что старые данные не мешают."
fi

PHP_BIN="$(command -v php || true)"
[ -n "$PHP_BIN" ] || { err "php не найден в PATH"; exit 1; }
PHP_BIN="$(readlink -f "$PHP_BIN")"
log "PHP: $PHP_BIN ($("$PHP_BIN" -r 'echo PHP_VERSION;'))"

# Один worker = пока идёт git clone, весь UI стоит. Откат: HUB_PHP_WORKERS=1
WORKERS="${HUB_PHP_WORKERS:-4}"
case "$WORKERS" in ''|*[!0-9]*) WORKERS=4 ;; esac
if [ "$WORKERS" -lt 1 ]; then WORKERS=1; fi
log "PHP_CLI_SERVER_WORKERS=$WORKERS"

UNIT_DIR="$HOME/.config/systemd/user"
mkdir -p "$UNIT_DIR"

write_unit() {
  local name="$1" desc="$2" workdir="$3" exec_args="$4"
  cat > "$UNIT_DIR/$name.service" <<UNIT
[Unit]
Description=$desc
# В user-менеджере нет network.target — ориентир default.target.
After=default.target

[Service]
Type=simple
WorkingDirectory=$workdir
Environment=PHP_CLI_SERVER_WORKERS=$WORKERS
ExecStart=$PHP_BIN $exec_args
Restart=always
RestartSec=2
TimeoutStopSec=10

[Install]
WantedBy=default.target
UNIT
  log "юнит записан: $name.service"
}

write_unit gitproject "GitProject Workspace Hub" "$BASE_DIR" "-S 127.0.0.1:8000 $BASE_DIR/router.php"
if [ -d "$BASE_DIR/gitstore" ]; then
  write_unit gitstore "GitStore" "$BASE_DIR/gitstore" "-S 127.0.0.1:8080 router.php"
fi
if [ -d "$BASE_DIR/gitid" ]; then
  write_unit gitid "GitID" "$BASE_DIR/gitid" "-S 127.0.0.1:8081 -t public public/index.php"
fi

systemctl --user stop gitproject.service gitstore.service gitid.service 2>/dev/null || true
if command -v ss >/dev/null 2>&1; then
  for port in 8000 8080 8081; do
    pids="$(ss -tlnp 2>/dev/null | awk -v p=":${port}" '$4 ~ p {print $NF}' | sed -n 's/.*pid=\([0-9][0-9]*\).*/\1/p' | sort -u)"
    for pid in $pids; do
      if ps -p "$pid" -o args= 2>/dev/null | grep -q 'php -S'; then
        warn "останавливаю старый php -S (pid $pid) на порту $port"
        kill "$pid" 2>/dev/null || true
      fi
    done
  done
  sleep 1
fi

systemctl --user daemon-reload
# Снимает висячие not-found записи вроде gitflic-workspace.service.
systemctl --user reset-failed 2>/dev/null || true

UNITS=(gitproject.service)
if [ -d "$BASE_DIR/gitstore" ]; then UNITS+=(gitstore.service); fi
if [ -d "$BASE_DIR/gitid" ]; then UNITS+=(gitid.service); fi

systemctl --user enable "${UNITS[@]}" 2>/dev/null || true
systemctl --user restart "${UNITS[@]}"

if loginctl show-user "$USER" -p Linger 2>/dev/null | grep -q 'Linger=yes'; then
  log "linger уже включён"
elif sudo -n loginctl enable-linger "$USER" 2>/dev/null; then
  log "linger включён"
else
  warn "linger выключен: службы умрут при выходе из сессии. Включи: sudo loginctl enable-linger $USER"
fi

for u in "${UNITS[@]}"; do
  printf '  %-22s %s\n' "$u" "$(systemctl --user is-active "$u" 2>/dev/null || echo unknown)"
done

if [ "$FROM_WEB" -eq 1 ]; then
  log "готово (вызов из UI)"
else
  log "готово"
fi
