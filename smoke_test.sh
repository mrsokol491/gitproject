#!/usr/bin/env bash
# smoke_test.sh — проверка работоспособности GitProject / GitStore / GitID.
# Только чтение: ничего не создаёт, не удаляет, не перезапускает.
# Код возврата: 0 — всё зелёное, 1 — есть FAIL.
set -u  # pipefail снят: grep -q рвёт pipe (SIGPIPE 141) и даёт ложные FAIL

HUB="${HUB_ROOT:-$HOME/gitproject}"
IP="${LAN_IP:-$(hostname -I | awk '{print $1}')}"
[ -n "$IP" ] || IP="localhost"
BASE="https://$IP"
RESOLVE=(--resolve "$IP:443:127.0.0.1")
FAILED=0
WARNED=0

C_OK=$'\033[32m'; C_BAD=$'\033[31m'; C_WARN=$'\033[33m'; C_H=$'\033[1m'; C_0=$'\033[0m'
pass() { printf '  %sPASS%s %s\n' "$C_OK" "$C_0" "$1"; }
bad()  { printf '  %sFAIL%s %s\n' "$C_BAD" "$C_0" "$1"; FAILED=$((FAILED + 1)); }
wrn()  { printf '  %sWARN%s %s\n' "$C_WARN" "$C_0" "$1"; WARNED=$((WARNED + 1)); }
sec()  { printf '\n%s== %s ==%s\n' "$C_H" "$1" "$C_0"; }

jget() {
  php -r '
    $d = json_decode(stream_get_contents(STDIN), true);
    if (!is_array($d)) { exit(1); }
    $v = $d;
    foreach (explode(".", $argv[1]) as $p) {
      if (!is_array($v) || !array_key_exists($p, $v)) { exit(1); }
      $v = $v[$p];
    }
    echo is_scalar($v) ? (string) $v : json_encode($v);
  ' "$1"
}
urlenc() { php -r 'echo rawurlencode($argv[1]);' "$1"; }
body()   { curl -sk -m 10 "${RESOLVE[@]}" "$1"; }
code()   { curl -sk -m 10 "${RESOLVE[@]}" -o /dev/null -w '%{http_code}' "$1"; }

printf '%sGitProject smoke test%s  IP=%s  HUB=%s\n' "$C_H" "$C_0" "$IP" "$HUB"

sec "1. Службы и порты"
PHPV="$(dpkg-query -W -f='${Version}' php8.3-cli 2>/dev/null || echo 0)"
if dpkg --compare-versions "$PHPV" ge "8.3.6-0ubuntu0.24.04.14"; then
  pass "php8.3-cli $PHPV — ноябрьские CVE бэкпортированы"
else
  bad "php8.3-cli $PHPV ниже 8.3.6-0ubuntu0.24.04.14 — нет ноябрьских патчей"
fi
for s in gitproject gitstore gitid; do
  if [ "$(systemctl --user is-active "$s.service" 2>/dev/null)" = "active" ]; then
    pass "$s.service active"
  else
    bad "$s.service не active"
  fi
done
for p in 8000 8080 8081; do
  if ss -tln 2>/dev/null | grep -q "127.0.0.1:$p"; then
    pass "порт $p слушает loopback"
  else
    bad "порт $p не слушает"
  fi
done
if ss -tln 2>/dev/null | grep -qE '0\.0\.0\.0:(8000|8080|8081)'; then
  bad "PHP-порт торчит наружу на 0.0.0.0"
else
  pass "PHP-порты наружу не торчат"
fi

sec "2. Хаб"
HUB_HTML="$(body "$BASE/hub/")"
if printf '%s' "$HUB_HTML" | grep -q '<title>'; then
  pass "/hub/ отдаёт HTML"
else
  bad "/hub/ не отдаёт HTML"
fi
if printf '%s' "$HUB_HTML" | grep -q 'href="/hub/?view=hosts"'; then
  pass "сайдбар через nginx содержит префикс /hub/"
else
  bad "сайдбар без префикса /hub/"
fi
API="$(body "$BASE/api/projects.php")"
if [ "$(printf '%s' "$API" | jget ok)" = "1" ]; then
  pass "/api/projects.php ok=true"
else
  bad "/api/projects.php не ok=true"
fi
if [[ $HUB_HTML == *'href="/?view='* ]]; then
  bad "в HTML хаба есть ссылки без префикса /hub/"
else
  pass "все ссылки хаба с префиксом /hub/"
fi
PROJ_URL="$(printf '%s' "$HUB_HTML" | grep -oE '/hub/project/[^"]+/' | head -n 1)"
if [ -n "$PROJ_URL" ]; then
  PROJ_HTML="$(body "$BASE$PROJ_URL")"
  if [[ $PROJ_HTML == *'href="/?view='* ]]; then
    bad "страница проекта: ссылки без префикса /hub/"
  else
    pass "страница проекта: ссылки с префиксом /hub/"
  fi
else
  wrn "нет проектов для проверки страницы проекта"
fi

sec "3. GitStore"
if [ "$(code "$BASE/store/")" = "200" ]; then
  pass "/store/ = 200"
else
  bad "/store/ != 200"
fi
if [ "$(body "$BASE/store/api/list" | jget ok)" = "1" ]; then
  pass "/store/api/list отвечает JSON"
else
  bad "/store/api/list не отвечает JSON"
fi

sec "4. GitID / OAuth"
DISC="$(body "$BASE/gitid/.well-known/openid-configuration")"
ISS="$(printf '%s' "$DISC" | jget issuer)"
if [ "$ISS" = "$BASE/gitid" ]; then
  pass "issuer = $ISS"
else
  bad "issuer = '${ISS:-пусто}', ожидался $BASE/gitid"
fi
AE="$(printf '%s' "$DISC" | jget authorization_endpoint)"
if [ "$AE" = "$BASE/gitid/oauth/authorize" ]; then
  pass "authorization_endpoint корректен"
else
  bad "authorization_endpoint = '${AE:-пусто}'"
fi
if [ "$(body "$BASE/gitid/.well-known/jwks.json" | jget keys.0.kty)" = "RSA" ]; then
  pass "JWKS содержит RSA-ключ"
else
  bad "JWKS без RSA-ключа"
fi
LOC="$(curl -sk -m 10 "${RESOLVE[@]}" -D - -o /dev/null "$BASE/store/auth/login" \
  | tr -d '\r' | awk 'tolower($1)=="location:"{print $2}')"
RU="$(urlenc "$BASE/store/auth/callback")"
case "$LOC" in
  *"redirect_uri=$RU"*) pass "redirect_uri = $BASE/store/auth/callback" ;;
  *) bad "redirect_uri не совпал: ${LOC:-нет Location}" ;;
esac
case "$LOC" in
  *client_id=gid_*) pass "client_id присутствует в Location" ;;
  *) bad "client_id отсутствует в Location" ;;
esac
TOK="$(curl -sk -m 10 "${RESOLVE[@]}" -X POST "$BASE/gitid/oauth/token" \
  -d 'grant_type=authorization_code&code=bad&client_id=bad&redirect_uri=http://localhost/store/auth/callback&code_verifier=bad')"
TE="$(printf '%s' "$TOK" | jget error)"
if [ -n "$TE" ]; then
  pass "token endpoint отдаёт error=$TE"
else
  bad "token endpoint без error: $TOK"
fi
CID="$(sed -n 's/^GITID_CLIENT_ID=//p' "$HUB/gitstore/.env" 2>/dev/null | head -1 | tr -d '[:space:]')"
if [ -z "$CID" ]; then
  bad "GITID_CLIENT_ID не найден в gitstore/.env"
else
  AB="$(body "$BASE/gitid/oauth/authorize?client_id=$CID&redirect_uri=$RU&response_type=code&scope=openid+profile&code_challenge=E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM&code_challenge_method=S256&state=smoke")"
  if printf '%s' "$AB" | grep -q 'invalid_client'; then
    bad "authorize: invalid_client для $CID"
  elif printf '%s' "$AB" | grep -q 'invalid_redirect'; then
    bad "authorize: invalid_redirect для $BASE/store/auth/callback"
  else
    pass "authorize принимает client_id и redirect_uri"
  fi
fi

sec "5. GitStore: карточки приложений (сторонние приложения не тестируем)"
for app in archive krestiki-noliki; do
  if [ -d "$HUB/gitstore/apps/$app" ]; then
    C="$(code "$BASE/store/app/$app")"
    if [ "$C" = "200" ]; then
      pass "карточка /store/app/$app = 200"
    else
      bad "карточка /store/app/$app = $C"
    fi
  else
    wrn "$app не установлен"
  fi
done
sec "6. Безопасность (регресс-проверки)"
if grep -q '^NETWORK_PASSWORD_HASH=.\+' "$HUB/.env" 2>/dev/null; then
  pass "NETWORK_PASSWORD_HASH задан"
else
  wrn "NETWORK_PASSWORD_HASH не задан"
fi
if grep -q '^STORE_PASSWORD_HASH=.\+' "$HUB/gitstore/.env" 2>/dev/null; then
  pass "STORE_PASSWORD_HASH задан"
else
  bad "STORE_PASSWORD_HASH пуст — GitStore без пароля"
fi
if [ "$(curl -sk -m 10 -X POST "$BASE/store/api/list" | jget ok)" = "1" ]; then
  bad "POST /store/api/list принят без CSRF и без пароля"
else
  pass "POST без CSRF отклонён"
fi
if [ "$(curl -sk -m 10 -o /dev/null -w '%{http_code}' "$BASE/api/projects.php")" = "200" ]; then
  bad "API хаба доступен без пароля"
else
  pass "API хаба требует авторизацию"
fi
SAN="$(openssl x509 -in /etc/ssl/certs/gitproject.crt -noout -ext subjectAltName 2>/dev/null)"
if printf '%s' "$SAN" | grep -q "IP Address:$IP"; then
  pass "сертификат содержит SAN IP:$IP"
else
  bad "сертификат без SAN IP:$IP"
fi
for p in .env data/version.txt config/hosts.json bin/lib/common.sh; do
  C="$(code "$BASE/$p")"
  case "$C" in
    403|404) pass "/$p закрыт ($C)" ;;
    *) bad "/$p открыт ($C)" ;;
  esac
done

sec "7. Синтаксис"
for f in "$HUB/router.php" "$HUB/index.php" "$HUB/gitstore/router.php" \
         "$HUB/gitstore/src/Auth.php" "$HUB/gitid/public/index.php"; do
  if [ -f "$f" ] && php -l "$f" >/dev/null 2>&1; then
    pass "php -l $(basename "$f")"
  else
    bad "php -l $f"
  fi
done
if bash -n "$HUB/install.sh" 2>/dev/null; then
  pass "bash -n install.sh"
else
  bad "bash -n install.sh"
fi

sec "8. nginx"
if sudo -n nginx -t >/dev/null 2>&1; then
  pass "nginx -t"
else
  wrn "nginx -t требует пароль sudo — проверь вручную: sudo nginx -t"
fi

printf '\n%sИтог:%s FAIL=%d WARN=%d\n' "$C_H" "$C_0" "$FAILED" "$WARNED"
if [ "$FAILED" -eq 0 ]; then
  printf '%sВСЁ ЗЕЛЁНОЕ%s\n' "$C_OK" "$C_0"
else
  printf '%sЕСТЬ ПАДЕНИЯ%s\n' "$C_BAD" "$C_0"
fi
exit $(( FAILED > 0 ? 1 : 0 ))
