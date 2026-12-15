#!/usr/bin/env bash
set -euo pipefail

log()  { echo -e "\033[1;32m[+]\033[0m $*"; }
warn() { echo -e "\033[1;33m[!]\033[0m $*" >&2; }
err()  { echo -e "\033[1;31m[x]\033[0m $*" >&2; }

BASE="$HOME/gitproject"
GITID_ENV="$BASE/gitid/.env"
GITSTORE_ENV="$BASE/gitstore/.env"

if [ ! -f "$GITID_ENV" ] || [ ! -f "$GITSTORE_ENV" ]; then
  err "Не найдены .env GitID/GitStore. Сначала запустите install.sh."
  exit 1
fi

IP=$(hostname -I | awk '{print $1}')
[ -z "$IP" ] && IP="localhost"
log "Текущий LAN IP: $IP"

set_env() {
  local file="$1" key="$2" val="$3"
  if grep -q "^${key}=" "$file" 2>/dev/null; then
    sed -i "s|^${key}=.*|${key}=${val}|" "$file"
  else
    echo "${key}=${val}" >> "$file"
  fi
}

set_env "$GITID_ENV" "GITID_URL" "https://$IP"
set_env "$GITSTORE_ENV" "GITID_URL" "https://$IP/gitid"
set_env "$GITSTORE_ENV" "GITID_REDIRECT_URI" "https://$IP/store/auth/callback"

if [ -f "$BASE/gitid/data/gitid.sqlite" ]; then
  CID=$(grep '^GITID_CLIENT_ID=' "$GITSTORE_ENV" 2>/dev/null | cut -d= -f2- | tr -d '[:space:]' || true)
  php -r '
    $ip = $argv[1] ?? "";
    $db = $argv[2] ?? "";
    $cid = $argv[3] ?? "";
    if (!is_file($db)) exit(0);
    $pdo = new PDO("sqlite:" . $db);
    if ($cid === "") {
      $st = $pdo->prepare("SELECT client_id FROM clients WHERE name = ? LIMIT 1");
      $st->execute(["GitStore"]);
      $cid = $st->fetchColumn();
    }
    if (!$cid) exit(0);
    $uris = json_encode([
      "https://$ip/store/auth/callback",
      "http://$ip/store/auth/callback",
      "http://localhost/store/auth/callback",
      "https://localhost/store/auth/callback",
    ]);
    $st = $pdo->prepare("UPDATE clients SET redirect_uris = ? WHERE client_id = ?");
    $st->execute([$uris, $cid]);
  ' "$IP" "$BASE/gitid/data/gitid.sqlite" "$CID"
fi

systemctl --user restart gitid.service gitstore.service 2>/dev/null || true

log "Готово. Откройте: https://$IP/store/"
