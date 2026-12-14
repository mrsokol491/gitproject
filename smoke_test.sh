#!/usr/bin/env bash
set +H
BASE="https://<IP>"
fail=0

echo "=== 1. Discovery ==="
DISC=$(curl -sk "$BASE/gitid/.well-known/openid-configuration")
echo "$DISC" | grep -q '"issuer": "https://<IP>/gitid"' && echo "PASS issuer" || { echo "FAIL issuer"; fail=1; }

echo "=== 2. JWKS ==="
curl -sk "$BASE/gitid/.well-known/jwks.json" | grep -q '"kty":"RSA"' && echo "PASS jwks" || { echo "FAIL jwks"; fail=1; }

echo "=== 3. GitStore root ==="
CODE=$(curl -sk -o /dev/null -w '%{http_code}' "$BASE/store/")
[ "$CODE" = "200" ] && echo "PASS store root ($CODE)" || { echo "FAIL store root ($CODE)"; fail=1; }

echo "=== 4. Auth login redirect ==="
LOC=$(curl -sk -D - -o /dev/null "$BASE/store/auth/login" | grep -i '^Location:' | tr -d '\r')
echo "$LOC" | grep -q 'redirect_uri=https%3A%2F%2F<IP>%2Fstore%2Fauth%2Fcallback' && echo "PASS redirect_uri https" || { echo "FAIL redirect_uri: $LOC"; fail=1; }
echo "$LOC" | grep -q 'client_id=gid_' && echo "PASS client_id" || { echo "FAIL client_id"; fail=1; }

echo "=== 5. Token endpoint on bad code ==="
TOK=$(curl -sk -X POST "$BASE/gitid/oauth/token" -d 'grant_type=authorization_code&code=bad&client_id=bad&redirect_uri=http://localhost/store/auth/callback&code_verifier=bad')
echo "$TOK" | grep -q '"error"' && echo "PASS token error JSON" || { echo "FAIL token: $TOK"; fail=1; }

echo "=== 6. Auth.php syntax ==="
php -l "$HOME/gitproject/gitstore/src/Auth.php" >/dev/null && echo "PASS Auth syntax" || { echo "FAIL Auth syntax"; fail=1; }

echo
[ $fail -eq 0 ] && echo "✅ ALL PASS" || echo "❌ SOME FAILED"
exit $fail
