#!/usr/bin/env bash
set -e

echo "⚙️  Начинаем установку..."

IP=$(hostname -I | awk '{print $1}')
if [ -z "$IP" ]; then IP="localhost"; fi
echo "✅ Ваш IP: $IP"

if ! command -v nginx >/dev/null 2>&1; then
    echo "⚙️  Устанавливаем Nginx..."
    if command -v apt >/dev/null 2>&1; then
        sudo apt update -q && sudo apt install -y nginx > /dev/null
    elif command -v dnf >/dev/null 2>&1; then
        sudo dnf install -y nginx > /dev/null
    fi
fi

echo "✅ Настраиваем Nginx..."
sudo tee /etc/nginx/sites-available/gitproject > /dev/null << 'NGINX'
server {
    listen 80;
    server_name _;
    location /gitid/ { proxy_pass http://127.0.0.1:8081; proxy_set_header Host $host; }
    location /store/ { proxy_pass http://127.0.0.1:8080; proxy_set_header Host $host; }
    location /hub/ { proxy_pass http://127.0.0.1:8000; proxy_set_header Host $host; }
    location / { proxy_pass http://127.0.0.1:8080; proxy_set_header Host $host; }
}
NGINX
sudo ln -sf /etc/nginx/sites-available/gitproject /etc/nginx/sites-enabled/gitproject
sudo rm -f /etc/nginx/sites-enabled/default
sudo systemctl restart nginx

echo "✅ Настраиваем systemd..."
mkdir -p $HOME/.config/systemd/user

cat > $HOME/.config/systemd/user/gitproject.service <<SERVICE
[Unit]
Description=GitProject
After=network.target
[Service]
Type=simple
WorkingDirectory=$HOME/gitproject
ExecStart=/usr/bin/php -S 127.0.0.1:8000 $HOME/gitproject/router.php
Restart=on-failure
[Install]
WantedBy=default.target
SERVICE

cat > $HOME/.config/systemd/user/gitstore.service <<SERVICE
[Unit]
Description=GitStore
After=network.target
[Service]
Type=simple
WorkingDirectory=$HOME/gitproject/gitstore
ExecStart=/usr/bin/php -S 127.0.0.1:8080 router.php
Restart=on-failure
[Install]
WantedBy=default.target
SERVICE

cat > $HOME/.config/systemd/user/gitid.service <<SERVICE
[Unit]
Description=GitID
After=network.target
[Service]
Type=simple
WorkingDirectory=$HOME/gitproject/gitid
ExecStart=/usr/bin/php -S 127.0.0.1:8081 -t public public/index.php
Restart=on-failure
[Install]
WantedBy=default.target
SERVICE

systemctl --user daemon-reload
systemctl --user enable gitproject.service gitstore.service gitid.service
systemctl --user restart gitproject.service gitstore.service gitid.service
loginctl enable-linger $USER 2>/dev/null || true

echo "✅ Обновляем конфигурацию..."
if [ -f "$HOME/gitproject/gitstore/.env" ]; then
    sed -i "s|^GITID_URL=.*|GITID_URL=http://$IP/gitid|" $HOME/gitproject/gitstore/.env
    sed -i "s|^GITID_REDIRECT_URI=.*|GITID_REDIRECT_URI=http://$IP/store/auth/callback|" $HOME/gitproject/gitstore/.env
fi

if [ -f "$HOME/gitproject/gitid/.env" ]; then
    sed -i "s|^GITID_URL=.*|GITID_URL=http://$IP|" $HOME/gitproject/gitid/.env
fi

if [ -f "$HOME/gitproject/gitid/data/gitid.sqlite" ]; then
    sqlite3 "$HOME/gitproject/gitid/data/gitid.sqlite" "UPDATE clients SET redirect_uris = '[\"http://$IP/store/auth/callback\"]';" 2>/dev/null || true
fi

echo ""
echo "🎉 Установка завершена!"
echo "Откройте в браузере:"
echo "  GitStore:   http://$IP/store/"
echo "  GitID:      http://$IP/gitid/"
echo "  GitProject: http://$IP/hub/"