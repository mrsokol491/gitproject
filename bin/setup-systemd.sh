#!/usr/bin/env bash
set -e

BASE_DIR="$HOME/gitproject"
mkdir -p ~/.config/systemd/user/

echo "Настройка systemd служб..."

# 1. GitProject
if [ -d "$BASE_DIR" ] && [ -f "$BASE_DIR/router.php" ]; then
    cat > ~/.config/systemd/user/gitproject.service <<EOT
[Unit]
Description=GitProject Workspace Hub
After=network.target

[Service]
Type=simple
WorkingDirectory=$BASE_DIR
ExecStart=/usr/bin/php -S 0.0.0.0:8000 $BASE_DIR/router.php
Restart=on-failure

[Install]
WantedBy=default.target
EOT
    systemctl --user enable gitproject.service
    echo "✅ GitProject (8000) добавлен в автозапуск"
fi

# 2. GitStore
if [ -d "$BASE_DIR/gitstore" ]; then
    cat > ~/.config/systemd/user/gitstore.service <<EOT
[Unit]
Description=GitStore Application
After=network.target

[Service]
Type=simple
WorkingDirectory=$BASE_DIR/gitstore
ExecStart=/usr/bin/php -S 0.0.0.0:8080 router.php
Restart=on-failure

[Install]
WantedBy=default.target
EOT
    systemctl --user enable gitstore.service
    echo "✅ GitStore (8080) добавлен в автозапуск"
fi

# 3. GitID
if [ -d "$BASE_DIR/gitid" ]; then
    cat > ~/.config/systemd/user/gitid.service <<EOT
[Unit]
Description=GitID Identity Provider
After=network.target

[Service]
Type=simple
WorkingDirectory=$BASE_DIR/gitid
ExecStart=/usr/bin/php -S 0.0.0.0:8081 -t public public/index.php
Restart=on-failure

[Install]
WantedBy=default.target
EOT
    systemctl --user enable gitid.service
    echo "✅ GitID (8081) добавлен в автозапуск"
fi

systemctl --user daemon-reload
systemctl --user restart gitproject.service gitstore.service gitid.service 2>/dev/null || true
loginctl enable-linger $USER 2>/dev/null || true
echo "Все службы запущены."
