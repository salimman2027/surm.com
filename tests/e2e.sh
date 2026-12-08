#!/usr/bin/env bash
# End-to-end test: run the site on files, then switch to MySQL and check that
# everything carried over and keeps working. Needs php and a MySQL server.
set -u
curl(){ command curl --max-time 20 "$@"; }
mysql(){ command mysql --connect-timeout=10 "$@"; }
DB_HOST=${DB_HOST:-127.0.0.1}; DB_NAME=${DB_NAME:-sudais}; DB_USER=${DB_USER:-root}; DB_PASS=${DB_PASS:-root}
W=$(mktemp -d); ROOT="$W/public_html"; DATA="$W/sudais_data"
cp -r site "$ROOT"; rm -f "$ROOT/inc/db-config.php"; mkdir -p "$DATA"
B=http://127.0.0.1:8098; J="$W/cookies"; fails=0
ok(){ echo "PASS: $1"; }; bad(){ echo "::error::FAIL: $1"; fails=$((fails+1)); }
mkdir -p "$W/sess"
start(){ (cd "$ROOT" && php -d session.save_path="$W/sess" -d display_errors=0 -d log_errors=1 -d error_log="$W/php-errors.log" -S 127.0.0.1:8098 >"$W/php.log" 2>&1 &) ; sleep 1; }
stop(){ pkill -f "127.0.0.1:8098" || true; sleep 1; }
csrf(){ curl -s -b "$J" -c "$J" "$B/sudais-admin/${1:-}" | grep -o 'name="csrf" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//'; }
login(){
  rm -f "$J"; T=$(csrf)
  curl -s -b "$J" -c "$J" -o /dev/null -d action=login -d csrf="$T" -d user=tester -d pass=TestPass12345 "$B/sudais-admin/"
  if curl -s -b "$J" "$B/sudais-admin/" | grep -q 'طلبات العملاء'; then ok "admin login"; else
    bad "admin login (csrf='${T:0:6}')"
    echo "::error::page: $(curl -s -b "$J" "$B/sudais-admin/" | grep -oE '<h1>[^<]*|alert (ok|err)">[^<]*' | tr '\n' ' ' | head -c 200)"
    [ -f "$W/php-errors.log" ] && echo "::error::php: $(tail -3 "$W/php-errors.log" | tr '\n' ' ' | head -c 300)"
  fi
}

# Admin account created directly (the real setup code is secret)
php -r 'file_put_contents($argv[1]."/admin.json", json_encode(["user"=>"tester","hash"=>password_hash("TestPass12345", PASSWORD_DEFAULT)]));' "$DATA"

echo "== 1. files mode"
start
curl -s "$B/api/health.php" | grep -q '"files"' && ok "health says files" || bad "health (files)"
curl -s -F name="عميل قديم" -F phone=0551112222 -F qty=30 "$B/api/inquiry.php" | grep -q '"ok":true' && ok "inquiry saved to file" || bad "inquiry (files)"
login; T=$(csrf "?tab=content")
curl -s -b "$J" -c "$J" -o /dev/null --data-urlencode "c[phone]=+966 11 000 1111" -d action=content_fields -d csrf="$T" "$B/sudais-admin/"
curl -s "$B/content.php" | grep -q '000 1111' && ok "content saved to file" || bad "content (files)"
stop

echo "== 2. switch to MySQL"
php -r 'echo "<?php return " . var_export(["host"=>$argv[1],"name"=>$argv[2],"user"=>$argv[3],"pass"=>$argv[4]], true) . ";";' "$DB_HOST" "$DB_NAME" "$DB_USER" "$DB_PASS" > "$ROOT/inc/db-config.php"
start
curl -s "$B/api/health.php" | grep -q '"mysql"' && ok "health says mysql" || { bad "health (mysql)"; cat "$W/php.log"; }
login
curl -s -b "$J" "$B/sudais-admin/" | grep -q 'عميل قديم' && ok "old inquiry imported into MySQL" || bad "old inquiry import"
curl -s "$B/content.php" | grep -q '000 1111' && ok "content carried over" || bad "content carry-over"
curl -s -F name="عميل جديد" -F phone=0553334444 -F email=a@b.co "$B/api/inquiry.php" | grep -q '"ok":true' && ok "new inquiry saved" || bad "new inquiry (mysql)"
N=$(mysql -h"$DB_HOST" -u"$DB_USER" -p"$DB_PASS" -N -e "SELECT COUNT(*) FROM $DB_NAME.inquiries" 2>/dev/null)
[ "$N" = "2" ] && ok "2 rows in inquiries table" || bad "inquiries table count=$N"
ID=$(mysql -h"$DB_HOST" -u"$DB_USER" -p"$DB_PASS" -N -e "SELECT id FROM $DB_NAME.inquiries WHERE name='عميل جديد'" 2>/dev/null)
T=$(csrf); curl -s -b "$J" -c "$J" -o /dev/null -d action=status -d csrf="$T" -d id="$ID" -d to=done "$B/sudais-admin/"
S=$(mysql -h"$DB_HOST" -u"$DB_USER" -p"$DB_PASS" -N -e "SELECT status FROM $DB_NAME.inquiries WHERE id='$ID'" 2>/dev/null)
[ "$S" = "done" ] && ok "status update" || bad "status update ($S)"
curl -s -b "$J" "$B/sudais-admin/?export=csv" | grep -q 'عميل جديد' && ok "CSV export" || bad "CSV export"
T=$(csrf "?tab=content"); curl -s -b "$J" -c "$J" -o /dev/null --data-urlencode "fleet[0][ar]=خلاطات" -d "fleet[0][count]=60" -d action=fleet_save -d csrf="$T" "$B/sudais-admin/"
curl -s "$B/content.php" | grep -q '"60"' && ok "fleet saved in MySQL" || bad "fleet (mysql)"
T=$(csrf); curl -s -b "$J" -c "$J" -o /dev/null -d action=delete -d csrf="$T" -d id="$ID" "$B/sudais-admin/"
N=$(mysql -h"$DB_HOST" -u"$DB_USER" -p"$DB_PASS" -N -e "SELECT COUNT(*) FROM $DB_NAME.inquiries" 2>/dev/null)
[ "$N" = "1" ] && ok "delete" || bad "delete (count=$N)"
curl -s -b "$J" "$B/sudais-admin/?tab=settings" | grep -q 'MySQL' && ok "admin shows MySQL" || bad "admin storage card"
grep -iE 'fatal|warning|error' "$W/php.log" | grep -v 'database unavailable' && bad "PHP errors in log" || ok "no PHP errors"
stop
echo "== $fails failure(s)"
[ $fails = 0 ]
