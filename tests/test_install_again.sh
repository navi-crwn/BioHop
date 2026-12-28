#!/usr/bin/env bash
# install.sh run again over an install: name, port, address, hub, database and app key stay, unless a flag says otherwise.
# Runs in a scratch folder with stand-ins for php, composer, node and npm. Nothing is downloaded and no hub is asked.
set -eu
root=$(cd "$(dirname "$0")/.." && pwd)
tmp=$(mktemp -d); trap 'rm -rf "$tmp"' EXIT
bad=0
check() { if [ "$2" = 1 ]; then echo "ok   $1"; else echo "FAIL $1"; sed 's/^/     /' "$tmp/log"; bad=1; fi; }
is() { if "$@" >/dev/null 2>&1; then echo 1; else echo 0; fi; }
stub() { printf '#!/bin/sh\n%s\n' "$2" >"$tmp/bin/$1"; chmod +x "$tmp/bin/$1"; }
secret=0123456789012345678901234567890123456789
modules='mbstring openssl pdo tokenizer xml ctype fileinfo curl dom gd intl'

installed() {   # an install that belongs to the hub in $tmp/hub and runs on port 18931
  rm -rf "$tmp/bin" "$tmp/app" "$tmp/hub" "$tmp/hel-hub" "$tmp/asked" "$tmp/cloned"; mkdir -p "$tmp/bin" "$tmp/app/public" "$tmp/hub"
  stub node 'echo v24.0.0'; stub npm :; stub composer 'echo Composer version 2.9.0'
  stub git 'case "$*" in *clone*) echo "$*" >>"'"$tmp"'/cloned"; exit 1;; esac'
  stub php 'case "$*" in
    "-r echo PHP_VERSION;") echo 8.3.14;; -m) printf "%s\n" '"$modules"';; *"list --raw"*) echo "hop:app-add x";;
    *hop:app-add*) echo "$*" >>"'"$tmp"'/asked"; echo '"$secret"';; esac'
  cp "$root/install.sh" "$root/.env.example" "$tmp/app/"; : >"$tmp/app/artisan"; : >"$tmp/hub/artisan"; : >"$tmp/hub/db.sqlite"
  printf 'APP_URL=http://localhost:18930\nAPP_KEY=base64:aHVi\nDB_CONNECTION=sqlite\nDB_DATABASE=%s\n' "$tmp/hub/db.sqlite" >"$tmp/hub/.env"
  printf 'php artisan serve --host=127.0.0.1 --port=18931 &\n' >"$tmp/app/start.sh"
  cat >"$tmp/app/.env" <<ENV
APP_NAME="My pages"
APP_KEY=base64:b2xk
APP_URL=http://localhost:18931
PUBLIC_URL=http://localhost:18931
DB_CONNECTION=sqlite
DB_DATABASE=$tmp/hub/db.sqlite
HOP_HUB_URL=http://localhost:18930
HOP_SSO_SECRET=$secret
HOP_HUB_DIR=$tmp/hub
ENV
}
again() { rc=0; (cd "$tmp/app" && PATH="$tmp/bin:$PATH" PHP_BIN=php HOP_SSO_SECRET='' bash ./install.sh --yes --no-star "$@" </dev/null) >"$tmp/log" 2>&1 || rc=$?; }
has() { grep -qxF "$1" "$tmp/app/.env"; }
all() { local l; [ "$rc" = 0 ] || { echo 0; return; }; for l in "$@"; do has "$l" || { echo "missing: $l" >>"$tmp/log"; echo 0; return; }; done; echo 1; }

installed; again
check "again with no flags: the settings are the same as before" "$(all 'APP_NAME="My pages"' APP_KEY=base64:b2xk APP_URL=http://localhost:18931 "DB_DATABASE=$tmp/hub/db.sqlite" HOP_HUB_URL=http://localhost:18930 "HOP_SSO_SECRET=$secret" "HOP_HUB_DIR=$tmp/hub")"
check "no second hub is installed" "$([ ! -e "$tmp/cloned" ] && [ ! -e "$tmp/hel-hub" ] && echo 1 || echo 0)"
check "the hub hears the port that is really used" "$(is grep -q -- 'hop:app-add biohop --url http://localhost:18931 .*--port 18931' "$tmp/asked")"
check "start.sh keeps that port" "$(is grep -q -- '--port=18931' "$tmp/app/start.sh")"
check "start.sh gives the built-in server the upload limits of public/.user.ini" "$(is grep -q 'PHP_INI_SCAN_DIR=":$PWD/public" php artisan serve' "$tmp/app/start.sh")"

installed; rm -r "$tmp/hub/artisan"; again
check "a hub on another computer: kept, with its secret and database" "$([ ! -e "$tmp/cloned" ] && all HOP_HUB_URL=http://localhost:18930 "HOP_SSO_SECRET=$secret" "DB_DATABASE=$tmp/hub/db.sqlite" || echo 0)"

installed; sed -i.bak -e '/^HOP_HUB_DIR/d' -e 's/^DB_CONNECTION.*/DB_CONNECTION=mysql/' -e 's/^DB_DATABASE.*/DB_DATABASE=hub_db/' "$tmp/app/.env"
printf 'DB_HOST=db.example\nDB_PORT=3307\nDB_USERNAME=pages\nDB_PASSWORD=pw\n' >>"$tmp/app/.env"; again
check "a MySQL database of that hub: kept" "$(all DB_CONNECTION=mysql DB_HOST=db.example DB_PORT=3307 DB_DATABASE=hub_db DB_USERNAME=pages DB_PASSWORD=pw)"

installed; again --port 18941 --name Pages
check "--port and --name change the server, its address and what the hub knows" "$([ "$(all APP_NAME=Pages APP_URL=http://localhost:18941 PUBLIC_URL=http://localhost:18941)" = 1 ] && grep -q -- '--port=18941' "$tmp/app/start.sh" && is grep -q -- '--port 18941' "$tmp/asked" || echo 0)"

installed; mkdir "$tmp/hel-hub"; again --hub new
check "--hub new still asks for a new hub" "$(is grep -q 'HEL.ink' "$tmp/cloned")"; rm -rf "$tmp/hel-hub"

# a password with signs that mean something in .env comes back as it was, in all three scripts
for s in install.sh update.sh uninstall.sh; do
  sed -n '/^set_env()/,/^}/p;/^get_env()/,/^}/p' "$root/$s" >"$tmp/fn"; : >"$tmp/log"; ok_=1
  for v in 'pa$$w"or\d' '"quoted"' '\$HOME #1' "it's"; do
    for line in DB_PASSWORD= OTHER=1; do
      echo "$line" >"$tmp/env"
      got=$(bash -c '. "$1"; set_env "$2" DB_PASSWORD "$3"; get_env "$2" DB_PASSWORD' _ "$tmp/fn" "$tmp/env" "$v")
      [ "$got" = "$v" ] || { echo "$v became $got" >>"$tmp/log"; ok_=0; }
    done
  done
  check "$s reads back the password it wrote" "$ok_"
  # a sentence about a setting is not the setting
  printf '%s\n' '# KEY=off goes without it' 'KEY=true' >"$tmp/env"
  bash -c '. "$1"; set_env "$2" KEY false' _ "$tmp/fn" "$tmp/env"
  check "$s changes the line in use, not the sentence above it" "$([ "$(cat "$tmp/env")" = "$(printf '%s\n' '# KEY=off goes without it' 'KEY=false')" ] && echo 1 || echo 0)"
  echo '#KEY=' >"$tmp/env"; bash -c '. "$1"; set_env "$2" KEY on' _ "$tmp/fn" "$tmp/env"
  check "$s takes the place of a setting that is switched off with a #" "$([ "$(cat "$tmp/env")" = KEY=on ] && echo 1 || echo 0)"
  check "$s: no settings file yet is no value, not an end" "$(bash -c 'set -eu -o pipefail; . "$1"; X="$(get_env "$2" KEY)"; echo "1$X"' _ "$tmp/fn" "$tmp/none" 2>/dev/null || echo 0)"
done

installed; again
check "without captcha keys the check on the forms is switched off on purpose" "$(all TURNSTILE_ENABLED=false)"
sed -i.bak 's/^TURNSTILE_ENABLED.*/TURNSTILE_ENABLED=true/' "$tmp/app/.env"; again
check "a second run keeps that choice" "$(all TURNSTILE_ENABLED=true)"
sed -i.bak '/^TURNSTILE_ENABLED/d' "$tmp/app/.env"; again
check "settings from before that choice existed get it" "$(all TURNSTILE_ENABLED=false)"

for o in --port --hub-url; do
  installed; again "$o"
  check "$o without a value: says so and stops" "$([ "$rc" = 2 ] && is grep -q -- "$o needs a value" "$tmp/log" || echo 0)"
done

for m in gd intl; do
  installed; sed -i.bak "s/ $m//" "$tmp/bin/php"; again
  check "without the PHP extension $m: says so before anything is installed" "$([ "$rc" != 0 ] && is grep -q "extensions missing: $m" "$tmp/log" || echo 0)"
done

# a hub with many commands: the line that is looked for comes first and a long list follows
installed; sed -i.bak 's/echo "hop:app-add x";;/echo "hop:app-add x"; i=0; while [ $i -lt 20000 ]; do echo "hop:other-$i does something"; i=$((i+1)); done;;/' "$tmp/bin/php"; again
check "a hub with a long list of commands is not called too old" "$([ "$rc" = 0 ] && ! grep -q 'too old' "$tmp/log" && echo 1 || echo 0)"

# the lines to copy work in a folder with a space
installed; rm -rf "$tmp/my app"; mv "$tmp/app" "$tmp/my app"
(cd "$tmp/my app" && PATH="$tmp/bin:$PATH" PHP_BIN=php HOP_SSO_SECRET='' bash ./install.sh --yes --no-star </dev/null) >"$tmp/log" 2>&1 || true
line=$(sed -n 's/.*Start it:.*   \(cd .*\) && .*/\1/p' "$tmp/log"); cron=$(sed -n 's/.* \* \* \* \* \* \(cd .*\) && .*/\1/p' "$tmp/log")
check "the printed cd and cron lines reach a folder with a space" "$([ "$(eval "$line"; pwd)" = "$tmp/my app" ] && [ "$(eval "$cron"; pwd)" = "$tmp/my app" ] && echo 1 || echo 0)"
: >"$tmp/log"; for s in install.sh update.sh uninstall.sh; do grep -nE '(say|warn|bad|die) .*(cd|cp|rm -rf) \$[A-Za-z_]|(say|warn|bad|die) .*\$PHP_BIN artisan' "$root/$s" >>"$tmp/log" || true; done
check "no script prints a folder without quotes in a command" "$([ ! -s "$tmp/log" ] && echo 1 || echo 0)"

# an old BioHop that still runs is not passed over in silence
if command -v python3 >/dev/null; then
  installed; python3 -m http.server 18931 --bind 127.0.0.1 --directory "$tmp/hub" >/dev/null 2>&1 & old=$!
  for _ in 1 2 3 4 5 6 7 8 9 10; do (exec 3<>/dev/tcp/127.0.0.1/18931) 2>/dev/null && break; sleep 0.3; done
  again; check "something runs on the port already: it says so" "$(is grep -q 'already runs on port 18931' "$tmp/log")"
  rc=0; (cd "$tmp/app" && PATH="$tmp/bin:$PATH" bash ./start.sh </dev/null) >"$tmp/log" 2>&1 || rc=$?
  check "start.sh does not start a second worker and scheduler next to it" "$([ "$rc" = 1 ] && grep -q 'already answers on port 18931' "$tmp/log" && echo 1 || echo 0)"
  kill "$old"; wait "$old" 2>/dev/null || true
  again; check "nothing runs there: no such warning" "$([ "$rc" = 0 ] && ! grep -q 'already runs on port' "$tmp/log" && echo 1 || echo 0)"
fi
exit "$bad"
