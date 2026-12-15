#!/usr/bin/env bash
_detect_hub_root() {
  local d
  d="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)" || return 1
  while [ "$d" != "/" ]; do
    if [ -d "$d/bin/hub" ] && [ -f "$d/router.php" ]; then
      echo "$d"; return 0
    fi
    d="$(dirname "$d")"
  done
  return 1
}
HUB_ROOT="${HUB_ROOT:-$(_detect_hub_root || echo "$HOME/gitproject")}"
if [ -L "$HUB_ROOT" ]; then
  echo -e "3[1;33m[!]3[0m $HUB_ROOT — симлинк на $(readlink -f "$HUB_ROOT"). Убедитесь, что старые данные не мешают установке." >&2
fi
set -e

BASE_DIR="$HUB_ROOT"
mkdir -p "$HOME/.config/systemd/user"

cat > "$HOME/.config/systemd/user/gitproject.service" <<EOT
[Unit]
Description=GitProject Workspace Hub
After=network.target
[Service]
Type=simple
WorkingDirectory=$BASE_DIR
ExecStart=/usr/bin/php -S 127.0.0.1:8000 $BASE_DIR/router.php
Restart=on-failure
[Install]
WantedBy=default.target
EOT

if [ -d "$BASE_DIR/gitstore" ]; then
cat > "$HOME/.config/systemd/user/gitstore.service" <<EOT
[Unit]
Description=GitStore
After=network.target
[Service]
Type=simple
WorkingDirectory=$BASE_DIR/gitstore
ExecStart=/usr/bin/php -S 127.0.0.1:8080 router.php
Restart=on-failure
[Install]
WantedBy=default.target
EOT
fi

if [ -d "$BASE_DIR/gitid" ]; then
cat > "$HOME/.config/systemd/user/gitid.service" <<EOT
[Unit]
Description=GitID
After=network.target
[Service]
Type=simple
WorkingDirectory=$BASE_DIR/gitid
ExecStart=/usr/bin/php -S 127.0.0.1:8081 -t public public/index.php
Restart=on-failure
[Install]
WantedBy=default.target
EOT
fi

# ---------- Очистка legacy-юнитов и портов ----------
if [ -z "${_GITPROJECT_LEGACY_CLEANED:-}" ]; then
  _GITPROJECT_LEGACY_CLEANED=1
  _log_cleanup() { echo -e "\033[1;32m[+]\033[0m $*"; }
  if systemctl --user list-unit-files 2>/dev/null | grep -q '^gitproject-workspace\.service'; then
    _log_cleanup "Останавливаем legacy gitproject-workspace.service"
    systemctl --user stop gitproject-workspace.service 2>/dev/null || true
    systemctl --user disable gitproject-workspace.service 2>/dev/null || true
  fi
  systemctl --user stop gitproject.service gitstore.service gitid.service 2>/dev/null || true
  for _port in 8000 8080 8081; do
    _pids=$(ss -tlnp 2>/dev/null | awk -v p=":${_port}" '$4 ~ p {print $NF}' | sed -n 's/.*pid=\([0-9][0-9]*\).*/\1/p' | sort -u)
    for _pid in $_pids; do
      if ps -p "$_pid" -o args= 2>/dev/null | grep -q 'php -S'; then
        _log_cleanup "Убиваем старый php -S (pid $_pid) на порту $_port"
        kill "$_pid" 2>/dev/null || true
      fi
    done
  done
  sleep 1
fi
systemctl --user daemon-reload
systemctl --user enable gitproject.service gitstore.service gitid.service 2>/dev/null || true

if [ "${1:-}" = "--from-web" ]; then
    systemctl --user restart gitproject.service gitstore.service gitid.service 2>/dev/null || true
else
    systemctl --user restart gitproject.service gitstore.service gitid.service 2>/dev/null || true
fi

loginctl enable-linger "$USER" 2>/dev/null || true
echo "systemd services configured at $(date -Is)"
