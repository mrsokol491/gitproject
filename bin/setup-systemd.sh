#!/usr/bin/env bash
BASE_DIR="$HOME/gitproject"
mkdir -p ~/.config/systemd/user/
echo "Настройка systemd служб..."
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
systemctl --user daemon-reload
systemctl --user restart gitproject.service gitstore.service gitid.service
loginctl enable-linger $USER 2>/dev/null || true
echo "Готово. Все службы запущены."
