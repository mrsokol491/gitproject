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
  echo -e "\033[1;33m[!]\033[0m $HUB_ROOT — симлинк на $(readlink -f "$HUB_ROOT"). Убедитесь, что старые данные не мешают установке." >&2
fi
set -euo pipefail

log()  { echo -e "\033[1;32m[+]\033[0m $*"; }
warn() { echo -e "\033[1;33m[!]\033[0m $*" >&2; }
err()  { echo -e "\033[1;31m[x]\033[0m $*" >&2; }

if ! command -v sudo >/dev/null 2>&1; then
  err "sudo не найден. Скрипту нужны права root для установки пакетов и настройки nginx."
  exit 1
fi

IP=$(hostname -I | awk '{print $1}')
[ -z "$IP" ] && IP="localhost"
log "LAN IP: $IP"

# ---------- зависимости ----------
ensure_git() {
  command -v git >/dev/null 2>&1 && return 0
  log "Устанавливаем git..."
  if command -v apt >/dev/null 2>&1; then sudo apt update -q && sudo apt install -y git >/dev/null
  elif command -v dnf >/dev/null 2>&1; then sudo dnf install -y git >/dev/null
  else err "git не найден и пакетный менеджер не распознан"; exit 1; fi
}

ensure_openssl() {
  command -v openssl >/dev/null 2>&1 && return 0
  log "Устанавливаем openssl..."
  if command -v apt >/dev/null 2>&1; then sudo apt install -y openssl >/dev/null
  elif command -v dnf >/dev/null 2>&1; then sudo dnf install -y openssl >/dev/null
  else err "openssl не найден"; exit 1; fi
}

# dnf-шаг с таймаутом и понятной ошибкой (issue #13): не глотаем сбой молча
dnf_step() {
  local t="$1" desc="$2"; shift 2
  local lf="/tmp/gitproject-dnf-install.log" rc=0
  log "  dnf: $desc (таймаут ${t}s)"
  sudo timeout "$t" dnf -y --setopt=timeout=10 --setopt=retries=1 "$@" >>"$lf" 2>&1 || rc=$?
  if [ "$rc" -ne 0 ]; then
    err "dnf-шаг '$desc' прерван (код $rc: таймаут/зеркало/сеть). Лог: $lf и /var/log/dnf.log"
    tail -n 5 "$lf" >&2 || true
    return 1
  fi
  return 0
}

ensure_php() {
  if command -v php >/dev/null 2>&1 && php -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);'; then
    log "PHP $(php -r 'echo PHP_VERSION;') — OK"
    return 0
  fi
  warn "PHP 8.3+ не найден. Устанавливаем..."
  if command -v apt >/dev/null 2>&1; then
    . /etc/os-release || true
    local id="${ID:-}"
  local like="${ID_LIKE:-}"
  # Mint (ID=linuxmint, ID_LIKE="ubuntu debian") раньше падал в else и обрывал установку.
  case " $id $like " in
    *" ubuntu "*) id="ubuntu" ;;
    *" debian "*) id="debian" ;;
  esac
    if [ "$id" = "ubuntu" ]; then
      if ! apt-cache policy php8.3-cli 2>/dev/null | grep -q 'Candidate:'; then
        log "Добавляем PPA ondrej/php..."
        sudo apt update -q
        sudo apt install -y software-properties-common >/dev/null
        sudo add-apt-repository -y ppa:ondrej/php >/dev/null
        sudo apt update -q
      fi
      sudo apt install -y php8.3-cli php8.3-sqlite3 php8.3-mbstring php8.3-curl php8.3-xml >/dev/null
    elif [ "$id" = "debian" ]; then
      log "Добавляем репозиторий sury.org..."
      sudo apt install -y apt-transport-https lsb-release ca-certificates curl >/dev/null
      sudo curl -sSLo /usr/share/keyrings/deb.sury.org-php.gpg https://packages.sury.org/php/apt.gpg
      sudo sh -c 'echo "deb [signed-by=/usr/share/keyrings/deb.sury.org-php.gpg] https://packages.sury.org/php/ $(lsb_release -sc) main" > /etc/apt/sources.list.d/php.list'
      sudo apt update -q
      sudo apt install -y php8.3-cli php8.3-sqlite3 php8.3-mbstring php8.3-curl php8.3-xml >/dev/null
    else
      err "Неизвестный apt-дистрибутив. Установите PHP 8.3 вручную."
      exit 1
    fi
  elif command -v dnf >/dev/null 2>&1; then
    . /etc/os-release 2>/dev/null || true
    if echo "${ID:-} ${NAME:-} ${PRETTY_NAME:-}" | grep -qiE 'redos|red os'; then
      log "RedOS: подключаем репозиторий php83 и обновляем PHP..."
      dnf_step 120 "install php83-release" install php83-release || exit 1
      dnf_step 60 "clean all" clean all || exit 1
      dnf_step 120 "makecache" makecache || exit 1
      dnf_step 120 "update php" update php || exit 1
      if ! php -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);'; then
        dnf_step 120 "install php-cli php-pdo php-mbstring php-xml php-curl" install php-cli php-pdo php-mbstring php-xml php-curl || true
      fi
      if php -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);'; then
        log "PHP $(php -r 'echo PHP_VERSION;') установлен (RedOS)."
        return 0
      fi
      err "PHP 8.3+ не установился на RedOS. Проверьте dnf и повторите."
      exit 1
    fi
    log "Устанавливаем PHP через dnf..."
    sudo dnf install -y php-cli php-pdo php-mbstring php-openssl php-curl php-xml >/dev/null 2>&1 || true
    if ! php -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);'; then
      warn "Версия < 8.3, пробуем remi-8.3..."
      sudo dnf module reset -y php >/dev/null 2>&1 || true
      sudo dnf module enable -y php:remi-8.3 >/dev/null 2>&1 || true
      sudo dnf install -y php-cli php-pdo php-mbstring php-openssl php-curl php-xml >/dev/null 2>&1 || true
    fi
  else
    err "Пакетный менеджер не распознан. Установите PHP 8.3 вручную."
    exit 1
  fi

  if ! php -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);'; then
    err "PHP 8.3+ так и не установлен. Установите вручную и повторите."
    exit 1
  fi
  log "PHP $(php -r 'echo PHP_VERSION;') установлен."
}

ensure_composer() {
  if command -v composer >/dev/null 2>&1; then
    log "composer — OK"
    return 0
  fi
  log "Устанавливаем composer..."
  if command -v curl >/dev/null 2>&1; then
    curl -sS https://getcomposer.org/installer -o /tmp/composer-setup.php
  else
    php -r "copy('https://getcomposer.org/installer', '/tmp/composer-setup.php');"
  fi
  php /tmp/composer-setup.php --install-dir=/tmp --filename=composer >/dev/null
  sudo mv /tmp/composer /usr/local/bin/composer
  sudo chmod +x /usr/local/bin/composer
  rm -f /tmp/composer-setup.php
  command -v composer >/dev/null 2>&1 || { err "composer не установлен"; exit 1; }
  log "composer установлен."
}

ensure_nginx() {
  if command -v nginx >/dev/null 2>&1; then
    log "nginx — OK"
    return 0
  fi
  log "Устанавливаем nginx..."
  if command -v apt >/dev/null 2>&1; then sudo apt update -q && sudo apt install -y nginx >/dev/null
  elif command -v dnf >/dev/null 2>&1; then sudo dnf install -y nginx >/dev/null
  else err "nginx не установлен и пакетный менеджер не распознан"; exit 1; fi
}

ensure_git
ensure_openssl
ensure_php
ensure_composer
ensure_nginx

# ---------- обязательные расширения PHP ----------
# В dnf-ветках pdo_sqlite не ставится явно: без него GitID и GitStore не поднимутся.
_php_mods="$(php -m 2>/dev/null || true)"
for _ext in pdo_sqlite mbstring openssl curl json session xml; do
  case $'\n'"$_php_mods"$'\n' in
    *$'\n'"$_ext"$'\n'*) continue ;;
  esac
  warn "Расширение PHP $_ext отсутствует — пробую доустановить"
  if command -v apt >/dev/null 2>&1; then
    sudo apt install -y "php8.3-$_ext" >/dev/null 2>&1 || true
  elif command -v dnf >/dev/null 2>&1; then
    sudo dnf install -y "php-$_ext" >/dev/null 2>&1 || true
  fi
done
_php_mods="$(php -m 2>/dev/null || true)"
for _ext in pdo_sqlite mbstring openssl curl; do
  case $'\n'"$_php_mods"$'\n' in
    *$'\n'"$_ext"$'\n'*) log "расширение $_ext — OK" ;;
    *) err "Расширение PHP $_ext не установлено. GitID/GitStore не заработают."; exit 1 ;;
  esac
done

# ---------- проверка php.ini ----------
ALLOW=$(php -r 'echo ini_get("allow_url_fopen");' 2>/dev/null || echo "")
if [ "$ALLOW" != "1" ]; then
  warn "allow_url_fopen = Off. GitStore не сможет обменять OAuth-код на токен."
  warn "Включите в php.ini: allow_url_fopen = On"
fi
DISABLED=$(php -r 'echo ini_get("disable_functions");' 2>/dev/null || echo "")
if echo "$DISABLED" | grep -qE 'exec|shell_exec|proc_open'; then
  warn "disable_functions содержит exec/shell_exec/proc_open — GitStore не сможет вызывать git."
fi

# ---------- Apache ----------
for svc in apache2 httpd; do
  if systemctl is-active --quiet "$svc" 2>/dev/null; then
    warn "Останавливаем $svc (освобождаем порт 80)..."
    sudo systemctl stop "$svc" || true
    sudo systemctl disable "$svc" || true
  fi
done

# ---------- репозитории ----------
BASE="$HUB_ROOT"
mkdir -p "$BASE"

ensure_repo() {
  local dir="$1" url="$2"
  if [ -d "$dir/.git" ]; then log "Репозиторий уже есть: $dir"; return 0; fi
  if [ -d "$dir" ] && [ -n "$(ls -A "$dir" 2>/dev/null)" ]; then
    err "$dir существует, не пуст и не является git-репозиторием."
    exit 1
  fi
  log "Клонируем $url → $dir"
  mkdir -p "$(dirname "$dir")"
  git clone "$url" "$dir"
}

ensure_repo "$BASE/gitstore" "https://gitverse.ru/Sokol491/gitstore.git"
ensure_repo "$BASE/gitid"    "https://gitverse.ru/Sokol491/gitid.git"

# ---------- composer install для GitID ----------
if [ ! -f "$BASE/gitid/vendor/autoload.php" ]; then
  log "composer install в gitid..."
  (cd "$BASE/gitid" && composer install --no-dev --optimize-autoloader --no-interaction)
fi

mkdir -p "$BASE/gitid/data/keys" "$BASE/gitstore/data"
chmod 775 "$BASE/gitid/data" "$BASE/gitid/data/keys" "$BASE/gitstore/data" 2>/dev/null || true

# ---------- .env GitID ----------
cat > "$BASE/gitid/.env" <<ENV_EOF
GITID_URL=https://$IP
GITID_BASE_PATH=/gitid
GITID_PORT=8081
GITID_DB_PATH=data/gitid.sqlite
GITID_DATA_DIR=data
GITID_DEBUG=0
ENV_EOF
chmod 600 "$BASE/gitid/.env"

# ---------- .env GitStore ----------
GITSTORE_ENV="$BASE/gitstore/.env"
[ -f "$GITSTORE_ENV" ] || : > "$GITSTORE_ENV"

set_env() {
  local file="$1" key="$2" val="$3"
  if grep -q "^${key}=" "$file" 2>/dev/null; then
    sed -i "s|^${key}=.*|${key}=${val}|" "$file"
  else
    echo "${key}=${val}" >> "$file"
  fi
}
set_env "$GITSTORE_ENV" "GITID_URL" "https://$IP/gitid"
set_env "$GITSTORE_ENV" "GITID_REDIRECT_URI" "https://$IP/store/auth/callback"
grep -q '^STORE_PASSWORD_HASH=' "$GITSTORE_ENV" || echo "STORE_PASSWORD_HASH=" >> "$GITSTORE_ENV"
chmod 600 "$GITSTORE_ENV"

# ---------- инициализация БД GitID ----------
log "Инициализируем БД GitID..."
(cd "$BASE/gitid" && php bin/gitid clients list >/dev/null 2>&1 || true)

# ---------- клиент GitStore ----------
cat > /tmp/gitid_find_client.php << 'PHP_EOF'
<?php
$cid = $argv[1] ?? '';
$env = [];
if (is_file('.env')) {
    foreach (file('.env') as $line) {
        if (strpos($line, '=') !== false) {
            [$k, $v] = explode('=', trim($line), 2);
            $env[$k] = trim($v, "\"'");
        }
    }
}
$db = $env['GITID_DB_PATH'] ?? 'data/gitid.sqlite';
if (!is_file($db)) { echo ''; exit; }
$pdo = new PDO('sqlite:' . $db);
if ($cid !== '') {
    $st = $pdo->prepare('SELECT client_id FROM clients WHERE client_id = ? AND revoked = 0');
    $st->execute([$cid]);
    if ($st->fetchColumn()) { echo $cid; exit; }
}
$st = $pdo->prepare('SELECT client_id FROM clients WHERE name = ? AND revoked = 0 LIMIT 1');
$st->execute(['GitStore']);
echo $st->fetchColumn() ?: '';
PHP_EOF

cat > /tmp/gitid_update_redirects.php << 'PHP_EOF'
<?php
$cid = $argv[1] ?? '';
$ip  = $argv[2] ?? '';
$env = [];
foreach (file('.env') as $line) {
    if (strpos($line, '=') !== false) {
        [$k, $v] = explode('=', trim($line), 2);
        $env[$k] = trim($v, "\"'");
    }
}
$db = $env['GITID_DB_PATH'] ?? 'data/gitid.sqlite';
$pdo = new PDO('sqlite:' . $db);
$uris = json_encode([
    "https://$ip/store/auth/callback",
    "http://$ip/store/auth/callback",
    "http://localhost/store/auth/callback",
    "https://localhost/store/auth/callback",
]);
$st = $pdo->prepare('UPDATE clients SET redirect_uris = ? WHERE client_id = ?');
$st->execute([$uris, $cid]);
PHP_EOF

CLIENT_ID=""
CAND=$(grep '^GITID_CLIENT_ID=' "$GITSTORE_ENV" 2>/dev/null | cut -d= -f2- | tr -d '[:space:]' || true)
if [ -n "$CAND" ]; then
  CLIENT_ID=$(cd "$BASE/gitid" && php /tmp/gitid_find_client.php "$CAND" 2>/dev/null || true)
fi
if [ -z "$CLIENT_ID" ]; then
  CLIENT_ID=$(cd "$BASE/gitid" && php /tmp/gitid_find_client.php "" 2>/dev/null || true)
fi
if [ -z "$CLIENT_ID" ]; then
  log "Создаём клиента GitStore в GitID..."
  OUT=$(cd "$BASE/gitid" && php bin/gitid clients add \
    --name="GitStore" \
    --redirect="https://$IP/store/auth/callback,http://$IP/store/auth/callback,http://localhost/store/auth/callback,https://localhost/store/auth/callback" \
    --scopes="openid,profile" 2>&1) || true
  CLIENT_ID=$(echo "$OUT" | sed -n 's/^client_id: //p')
  if [ -z "$CLIENT_ID" ]; then
    err "Не удалось создать клиента GitStore: $OUT"
    exit 1
  fi
fi
log "GitStore client_id: $CLIENT_ID"
set_env "$GITSTORE_ENV" "GITID_CLIENT_ID" "$CLIENT_ID"

(cd "$BASE/gitid" && php /tmp/gitid_update_redirects.php "$CLIENT_ID" "$IP")
rm -f /tmp/gitid_find_client.php /tmp/gitid_update_redirects.php

# ---------- сертификат ----------
if [ ! -f /etc/ssl/certs/gitproject.crt ] || [ ! -f /etc/ssl/private/gitproject.key ]; then
  log "Генерируем самоподписанный сертификат..."
  sudo mkdir -p /etc/ssl/private /etc/ssl/certs
  sudo openssl req -x509 -nodes -days 3650 -newkey rsa:2048 \
    -keyout /etc/ssl/private/gitproject.key \
    -out /etc/ssl/certs/gitproject.crt \
    -subj "/CN=$IP" \
    -addext "subjectAltName=IP:$IP,IP:127.0.0.1,DNS:localhost" \
    -addext "extendedKeyUsage=serverAuth" >/dev/null 2>&1
  sudo chmod 600 /etc/ssl/private/gitproject.key
fi

# Существующий сертификат мог остаться без SAN — перегенерируем при необходимости.
if [ -x "$BASE/bin/admin/renew-cert.sh" ]; then
  bash "$BASE/bin/admin/renew-cert.sh" || warn "Не удалось обновить сертификат с SAN"
fi

# ---------- nginx ----------
log "Настраиваем Nginx..."
NGINX_CONF_CONTENT=$(cat << 'NGINX_EOF'
# HTTP: только редирект. Basic Auth по открытому HTTP передаёт пароль открытым текстом.
server {
    listen 80;
    server_name _;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl;
    server_name _;

    ssl_certificate /etc/ssl/certs/gitproject.crt;
    ssl_certificate_key /etc/ssl/private/gitproject.key;
    client_max_body_size 64m;

    # HSTS не включаем: самоподписанный сертификат + HSTS = блокировка доступа.

    location /gitid/ {
        proxy_pass http://127.0.0.1:8081;
        include /etc/nginx/snippets/gitproject-proxy.conf;
    }

    location /store/ {
        proxy_pass http://127.0.0.1:8080;
        include /etc/nginx/snippets/gitproject-proxy.conf;
    }

    # Ассеты хаба перечислены явно: у GitStore свои /assets/store.css,
    # /assets/self-update.js, /assets/icon-192.png. Общий /assets/ их перехватит.
    location = /assets/style.css {
        proxy_pass http://127.0.0.1:8000;
        include /etc/nginx/snippets/gitproject-proxy.conf;
    }

    location /assets/css/ {
        proxy_pass http://127.0.0.1:8000;
        include /etc/nginx/snippets/gitproject-proxy.conf;
    }

    location /assets/js/ {
        proxy_pass http://127.0.0.1:8000;
        include /etc/nginx/snippets/gitproject-proxy.conf;
    }

    location /hub/assets/ {
        proxy_pass http://127.0.0.1:8000/assets/;
        include /etc/nginx/snippets/gitproject-proxy.conf;
    }

    location /api/ {
        proxy_pass http://127.0.0.1:8000;
        include /etc/nginx/snippets/gitproject-proxy.conf;
    }

    location /hub/ {
        proxy_pass http://127.0.0.1:8000;
        include /etc/nginx/snippets/gitproject-proxy.conf;
    }

    location / {
        proxy_pass http://127.0.0.1:8080;
        include /etc/nginx/snippets/gitproject-proxy.conf;
    }
}
NGINX_EOF
)

sudo mkdir -p /etc/nginx/snippets
sudo tee /etc/nginx/snippets/gitproject-proxy.conf >/dev/null <<'PROXY_EOF'
# Общие заголовки для всех backend GitProject.
# X-Real-IP обязателен: без него PHP видит 127.0.0.1 и считает любой LAN-запрос локальным.
proxy_set_header Host $host;
proxy_set_header X-Real-IP $remote_addr;
proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
proxy_set_header X-Forwarded-Proto $scheme;
proxy_set_header X-Forwarded-Host $host;
# Долгие git-операции не должны обрываться на дефолтных 60s.
proxy_read_timeout 300s;
proxy_send_timeout 300s;
PROXY_EOF

if [ -d /etc/nginx/sites-available ]; then
  printf '%s\n' "$NGINX_CONF_CONTENT" | sudo tee /etc/nginx/sites-available/gitproject >/dev/null
  sudo ln -sf /etc/nginx/sites-available/gitproject /etc/nginx/sites-enabled/gitproject
  sudo rm -f /etc/nginx/sites-enabled/default
else
  printf '%s\n' "$NGINX_CONF_CONTENT" | sudo tee /etc/nginx/conf.d/gitproject.conf >/dev/null
fi
sudo nginx -t
sudo systemctl restart nginx

# ---------- SELinux (RedOS / RHEL) ----------
if command -v getenforce >/dev/null 2>&1; then
  if [ "$(getenforce)" != "Disabled" ]; then
    log "Настраиваем SELinux для nginx..."
    sudo setsebool -P httpd_can_network_connect 1 || true
    if ! command -v semanage >/dev/null 2>&1; then
      sudo dnf install -y policycoreutils-python-utils >/dev/null 2>&1 \
        || sudo dnf install -y policycoreutils-python >/dev/null 2>&1 || true
    fi
    if command -v semanage >/dev/null 2>&1; then
      for p in 8000 8080 8081; do
        sudo semanage port -a -t http_port_t -p tcp "$p" 2>/dev/null \
          || sudo semanage port -m -t http_port_t -p tcp "$p" 2>/dev/null \
          || true
      done
    fi
  fi
fi
# ---------- systemd ----------
log "Настраиваем systemd..."
mkdir -p "$HOME/.config/systemd/user"

if [ -f "$BASE/router.php" ]; then
cat > "$HOME/.config/systemd/user/gitproject.service" <<SERVICE_EOF
[Unit]
Description=GitProject Workspace Hub
After=network.target
[Service]
Type=simple
WorkingDirectory=$BASE
ExecStart=/usr/bin/php -S 127.0.0.1:8000 $BASE/router.php
Restart=on-failure
[Install]
WantedBy=default.target
SERVICE_EOF
fi

cat > "$HOME/.config/systemd/user/gitstore.service" <<SERVICE_EOF
[Unit]
Description=GitStore
After=network.target
[Service]
Type=simple
WorkingDirectory=$BASE/gitstore
ExecStart=/usr/bin/php -S 127.0.0.1:8080 router.php
Restart=on-failure
[Install]
WantedBy=default.target
SERVICE_EOF

cat > "$HOME/.config/systemd/user/gitid.service" <<SERVICE_EOF
[Unit]
Description=GitID
After=network.target
[Service]
Type=simple
WorkingDirectory=$BASE/gitid
ExecStart=/usr/bin/php -S 127.0.0.1:8081 -t public public/index.php
Restart=on-failure
[Install]
WantedBy=default.target
SERVICE_EOF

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
systemctl --user enable gitstore.service gitid.service 2>/dev/null || true
[ -f "$HOME/.config/systemd/user/gitproject.service" ] && systemctl --user enable gitproject.service 2>/dev/null || true

systemctl --user restart gitstore.service gitid.service
[ -f "$HOME/.config/systemd/user/gitproject.service" ] && systemctl --user restart gitproject.service 2>/dev/null || true

sudo loginctl enable-linger "$USER" 2>/dev/null || true

# ---------- firewall ----------
if command -v ufw >/dev/null 2>&1 && sudo ufw status 2>/dev/null | grep -q 'Status: active'; then
  log "ufw активен — открываем 80/443..."
  sudo ufw allow 80,443/tcp >/dev/null 2>&1 || true
fi
if command -v firewall-cmd >/dev/null 2>&1 && sudo firewall-cmd --state 2>/dev/null | grep -q running; then
  log "firewalld активен — открываем 80/443..."
  sudo firewall-cmd --permanent --add-service=http --add-service=https >/dev/null 2>&1 || true
  sudo firewall-cmd --reload >/dev/null 2>&1 || true
fi

# ---------- итог ----------
echo
log "Установка завершена."
echo "  GitStore:   https://$IP/store/"
echo "  GitID:      https://$IP/gitid/"
[ -f "$BASE/router.php" ] && echo "  GitProject: https://$IP/hub/"
echo
warn "Сертификат самоподписанный: при первом открытии браузер покажет предупреждение."
warn "Нажмите «Дополнительно» → «Перейти на сайт» (или «Посетить этот сайт» в Safari)."

# Финальное применение IP и копирование start.sh
if [ -f "$BASE/gitstore/start.sh" ]; then
  # не подменяем start.sh хаба версией из GitStore: у них разные задачи
  chmod +x "$BASE/start.sh"
  bash "$BASE/start.sh" || true
fi

# ---------- .env хаба (создаётся автоматически) ----------
if [ -f "$BASE/.env.example" ] && [ ! -f "$BASE/.env" ]; then
  cp "$BASE/.env.example" "$BASE/.env"
  chmod 600 "$BASE/.env"
  log "Создан $BASE/.env из .env.example (токены можно добавить через интерфейс «Хосты и токены»)"
fi
# Опционально: настроить git identity (если интерактивно и hub установлен)
if [ -t 0 ] && [ -x "$BASE/bin/install-user.sh" ]; then
  echo
  read -r -p "Настроить git user.name/email сейчас? [y/N]: " ans || true
  case "${ans:-}" in
    [yY]*) bash "$BASE/bin/install-user.sh" || true ;;
  esac
fi
