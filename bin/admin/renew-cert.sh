#!/usr/bin/env bash
# Перегенерация самоподписанного сертификата с SAN под текущий LAN IP.
# Браузеры (Chrome/Safari) не принимают сертификат только с CN.
set -euo pipefail

CRT=/etc/ssl/certs/gitproject.crt
KEY=/etc/ssl/private/gitproject.key
IP="${LAN_IP:-$(hostname -I | awk '{print $1}')}"
[ -n "$IP" ] || IP="localhost"

log()  { printf '\033[1;32m[+]\033[0m %s\n' "$*"; }
warn() { printf '\033[1;33m[!]\033[0m %s\n' "$*" >&2; }

log "LAN IP: $IP"

NEED=1
if [ -f "$CRT" ]; then
  SAN="$(openssl x509 -in "$CRT" -noout -ext subjectAltName 2>/dev/null || true)"
  case "$SAN" in
    *"IP Address:$IP"*) NEED=0 ;;
  esac
fi

if [ "$NEED" -eq 0 ]; then
  log "Сертификат уже содержит SAN IP:$IP — перегенерация не нужна"
  exit 0
fi

warn "Генерирую сертификат с subjectAltName (потребуется пароль sudo)"
sudo openssl req -x509 -nodes -days 3650 -newkey rsa:2048 \
  -keyout "$KEY" -out "$CRT" \
  -subj "/CN=$IP" \
  -addext "subjectAltName=IP:$IP,IP:127.0.0.1,DNS:localhost" \
  -addext "extendedKeyUsage=serverAuth" >/dev/null 2>&1

sudo chmod 600 "$KEY"
sudo chmod 644 "$CRT"

openssl x509 -in "$CRT" -noout -subject -ext subjectAltName

if sudo nginx -t; then
  sudo systemctl reload nginx
  log "nginx перечитал сертификат"
else
  warn "nginx -t не прошёл — конфиг не перечитан"
  exit 1
fi
