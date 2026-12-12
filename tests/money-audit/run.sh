#!/bin/sh
# Money audit for the party admin (public/tamils-christmas). Made-up data only; never touches the live site.
# Needs php 8, node and playwright. Usage: sh tests/money-audit/run.sh
set -e
HERE=$(cd "$(dirname "$0")" && pwd); REPO=$(cd "$HERE/../.." && pwd)
T=/tmp/money-audit; rm -rf "$T"; mkdir -p "$T/site"
cp -r "$REPO/public/tamils-christmas" "$T/site/public"
# A test admin code instead of the real one, and a small hook so the test can read the page's own numbers.
CODE=aaaabbbbccccddddeeeeffff00001111
H=$(printf %s $CODE | sha256sum | cut -d' ' -f1)
sed -i "s/const ADMIN_HASH = '[0-9a-f]*'/const ADMIN_HASH = '$H'/" "$T/site/public/api.php"
python3 - "$T/site/public/admin.html" <<'PY'
import sys;p=sys.argv[1];s=open(p).read()
s=s.replace("\n})();\n</script>","\nwindow.__T={get S(){return S},get payRows(){return payRows},load};\n})();\n</script>")
open(p,'w').write(s)
PY
(cd "$T/site/public" && PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8765 >"$T/server.log" 2>&1) & PID=$!
sleep 1
AUDIT_SITE="$T/site" NODE_PATH=${NODE_PATH:-$(npm root -g)} node "$HERE/${TEST_SCRIPT:-run.js}"; RC=$?
if [ -z "$TEST_SCRIPT" ] && grep -q "v:3" "$T/site/public/admin.html"; then node "$HERE/t15.js" || RC=1; fi
kill $PID 2>/dev/null; pkill -f "php -S 127.0.0.1:8765" 2>/dev/null || true
exit $RC
