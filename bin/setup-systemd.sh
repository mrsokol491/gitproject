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

systemctl --user daemon-reload
systemctl --user enable gitproject.service gitstore.service gitid.service 2>/dev/null || true

if [ "${1:-}" = "--from-web" ]; then
    systemctl --user restart gitproject.service gitid.service 2>/dev/null || true
else
    systemctl --user restart gitproject.service gitstore.service gitid.service 2>/dev/null || true
fi

loginctl enable-linger "$USER" 2>/dev/null || true
echo "systemd services configured at $(date -Is)"
