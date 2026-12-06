#!/bin/bash
# Test suite; runs inside a disposable container as root (see tests/run.sh). Never run this on a real server.
set -uo pipefail
[ -f /.dockerenv ] || [ -f /run/.containerenv ] || { echo "refusing to run outside a container"; exit 1; }

PASS=0; FAIL=0
ok()   { PASS=$((PASS + 1)); echo "  ok    $*"; }
bad()  { FAIL=$((FAIL + 1)); echo "  FAIL  $*"; }
check() { local d=$1; shift; if "$@"; then ok "$d"; else bad "$d"; fi; }
section() { echo; echo "== $*"; }

ID=da_maldet_quarantine_manager
PLUGIN=/usr/local/directadmin/plugins/$ID
HELPER=/usr/local/sbin/da-maldet-quarantine
Q=/usr/local/maldetect/quarantine
HIST=/usr/local/maldetect/sess/quarantine.hist
IGN=/usr/local/maldetect/ignore_paths
WEB=/home/alice/domains/example.com/public_html

section "Setup"
dnf -q -y install php-cli sudo file util-linux tar gzip findutils diffutils >/dev/null 2>&1 || { echo "dnf failed"; exit 1; }
ln -sf /usr/bin/php /usr/local/bin/php
useradd -r -m diradmin; useradd -m alice; useradd -m bob
chmod 711 /home/alice
mkdir -p /usr/local/directadmin/data/users/alice "$Q" /usr/local/maldetect/sess
touch /usr/local/directadmin/data/users/alice/user.conf
printf '%s\n' '/usr/local/maldetect' '^/home/[^/]+/domains/[^/]+/logs/' > "$IGN"
runuser -u alice -- mkdir -p "$WEB/images" "$WEB/up"

# quarantine <owner> <path> <content> <sig>: put a file in place as <owner>, then move it to quarantine like maldet does.
quarantine() {
    local owner=$1 path=$2 content=$3 sig=$4
    runuser -u "$owner" -- bash -c 'umask 022; printf "%s" "$2" > "$1"; touch -m -d "2023-04-15 18:05:14" "$1"' _ "$path" "$content"
    local st q
    st=$(stat -c '%U:%G:%a:%s' "$path")
    q="$Q/$(basename "$path").$RANDOM$RANDOM"
    printf '# owner:group:mode:size(b):hash:atime(epoch):mtime(epoch):ctime(epoch):file(path)\n%s:%s:%s:%s:%s:%s\n' \
        "$st" "$(md5sum < "$path" | cut -c1-32)" "$(stat -c %X "$path")" "$(stat -c %Y "$path")" "$(stat -c %Z "$path")" "$path" > "$q.info"
    mv "$path" "$q"; chown root:root "$q"; chmod 000 "$q"
    printf '%s:%s:%s:%s:%s:%s:%s:%s\n' "$(date +%s)" "$sig$(basename "$path")" "$path" "$owner" "$owner" \
        "$(md5sum < "$q" | cut -c1-32)" "$(stat -c %s "$q")" "$q" >> "$HIST"
    echo "$q"
}
keyof() { printf '%s' "$(basename "$1")" | sha256sum | cut -c1-32; }
H() { runuser -u diradmin -- sudo -n "$HELPER" "$@"; }

XLS="$WEB/images/a+b (1).xls"
Q1=$(quarantine alice "$XLS" "sheet-with-macro" "{YARA}TEST_Maldoc:")
Q2=$(quarantine alice "$WEB/up/exists.php" "one" "{HEX}php.test.1:")
runuser -u alice -- bash -c "printf other > '$WEB/up/exists.php'"
runuser -u alice -- mkdir -p "$WEB/real"
Q3=$(quarantine alice "$WEB/real/evil.php" "x" "{HEX}php.test.2:")
runuser -u alice -- bash -c "rmdir '$WEB/real' && ln -s /etc '$WEB/real'"       # parent dir replaced by a symlink to /etc
Q4=$(quarantine bob /home/bob/notda.php "y" "{HEX}php.test.3:")
Q5=$(quarantine alice "$WEB/up/tampered.php" "orig" "{HEX}php.test.4:")
chmod 600 "$Q5"; printf 'changed' > "$Q5"; chmod 000 "$Q5"
Q6=$(quarantine alice "$WEB/up/plain.txt" "plain" "{HEX}php.test.5:")
Q7=$(quarantine alice "$WEB/up/trav.php" "z" "{HEX}php.test.6:")
sed -i 's#:/home/alice/domains/example.com/public_html/up/trav.php$#:/home/alice/../../etc/trav.php#' "$Q7.info"

section "Build and install as DirectAdmin would"
mkdir -p /tmp/build && cp -r /src /tmp/build/src && BUILD_DIR=/tmp/build/out bash /tmp/build/src/build.sh >/dev/null
mkdir -p "$PLUGIN" && tar -xzf "/tmp/build/out/$ID.tar.gz" -C "$PLUGIN"
check "tarball has no tests or git files" bash -c "! tar -tzf /tmp/build/out/$ID.tar.gz | grep -qE 'tests/|\.git'"
out=$(bash "$PLUGIN/scripts/install.sh" 2>&1); echo "$out" | sed 's/^/        /'
check "install.sh reports helper reachable" grep -q "Helper reachable" <<<"$out"
check "helper is root-owned 0755 outside the plugin dir" [ "$(stat -c '%U %a' "$HELPER")" = "root 755" ]
check "sudoers rule is 0440 and valid" bash -c "[ \"\$(stat -c %a /etc/sudoers.d/$ID)\" = 440 ] && visudo -cq"
check "secret.key is 600 diradmin" [ "$(stat -c '%U %a' "$PLUGIN/data/secret.key")" = "diradmin 600" ]
check "pages are executable" [ -x "$PLUGIN/admin/index.html" ]

section "Helper: access control"
check "alice cannot run the helper via sudo" bash -c "! runuser -u alice -- sudo -n $HELPER list >/dev/null 2>&1"
check "helper refuses a non-root caller" bash -c "runuser -u alice -- $HELPER list | grep -q 'must run as root'"
check "invalid key gives exit 2" bash -c "H() { runuser -u diradmin -- sudo -n $HELPER \"\$@\"; }; H show 'zz;rm' >/dev/null; [ \$? = 2 ]"

section "Helper: list and show"
L=$(H list)
check "list returns 7 entries" bash -c "php -r '\$d=json_decode(stream_get_contents(STDIN),true); exit(count(\$d[\"entries\"])===7?0:1);' <<<'$L'"
check "list has the signature from quarantine.hist" grep -q '{YARA}TEST_Maldoc' <<<"$L"
S=$(H show "$(keyof "$Q1")")
check "show: restorable" grep -q '"restorable":true' <<<"$S"
check "show: hash verified" grep -q 'matches the hash maldet recorded' <<<"$S"
check "show: file type via libmagic" grep -q '"type":"ASCII text' <<<"$S"
for pair in "$Q2|Something already exists" "$Q3|contains a symlink" "$Q4|not a DirectAdmin account" "$Q5|does not match the hash" "$Q7|not a plain absolute path"; do
    q=${pair%%|*}; why=${pair#*|}
    check "show $(basename "$q" | cut -d. -f1): refused ($why)" bash -c "H() { runuser -u diradmin -- sudo -n $HELPER \"\$@\"; }; H show $(keyof "$q") | grep -q '\"restorable\":false' && H show $(keyof "$q") | grep -q '$why'"
done

section "Helper: restore with exception"
R=$(H restore "$(keyof "$Q1")" admin 1); echo "        $R"
check "restore ok" grep -q '"ok":true' <<<"$R"
check "file back, owner alice, mode 644" [ "$(stat -c '%U:%G %a' "$XLS")" = "alice:alice 644" ]
check "content intact" [ "$(cat "$XLS")" = "sheet-with-macro" ]
check "original mtime restored" [ "$(stat -c %Y "$XLS")" = "$(date -d '2023-04-15 18:05:14' +%s)" ]
check "quarantine copy and .info removed" bash -c "[ ! -e '$Q1' ] && [ ! -e '$Q1.info' ]"
LINE='^/home/alice/domains/example\.com/public_html/images/a\+b \(1\)\.xls$'
check "ignore_paths got the escaped exact line" grep -qxF -- "$LINE" "$IGN"
check "the line matches the restored path (grep -E -f, as maldet)" bash -c "printf '%s\n' '$XLS' | grep -E -qf '$IGN'"
check "the line does not match a sibling file" bash -c "! printf '%s\n' '$WEB/images/a+b (1)Xxls' '$XLS.bak' '$WEB/images/aab (1).xls' | grep -E -f <(printf '%s\n' '$LINE') >/dev/null"
check "existing ignore_paths lines kept" grep -qxF '^/home/[^/]+/domains/[^/]+/logs/' "$IGN"
check "log has the restore" grep -q '"action":"restore","result":"ok"' /var/log/da-maldet-quarantine.log

section "Helper: refusals leave the quarantine untouched"
for q in "$Q2" "$Q3" "$Q4" "$Q5" "$Q7"; do
    r=$(H restore "$(keyof "$q")" admin 1)
    check "refused: $(basename "$q" | cut -d. -f1)" bash -c "grep -q '\"ok\":false' <<<'$r' && [ -e '$q' ] && [ -e '$q.info' ]"
done
check "nothing written through the symlink into /etc" [ ! -e /etc/evil.php ]
check "existing file not overwritten" [ "$(cat "$WEB/up/exists.php")" = "other" ]
check "no exception lines for refused files" [ "$(grep -c 'public_html/up\|notda\|trav' "$IGN")" = 0 ]

section "Helper: a failing write rolls the exception back"
runuser -u alice -- mkdir -p "$WEB/ro"
Q9=$(quarantine alice "$WEB/ro/locked.php" "l" "{HEX}php.test.8:")
chmod 555 "$WEB/ro"
R=$(H restore "$(keyof "$Q9")" admin 1)
check "restore into a read-only dir fails" bash -c "grep -q '\"ok\":false' <<<'$R' && grep -q 'still in quarantine' <<<'$R'"
check "quarantine copy kept" bash -c "[ -e '$Q9' ] && [ -e '$Q9.info' ]"
check "exception rolled back" bash -c "! grep -q 'locked' '$IGN' && ! grep -q 'locked' /var/lib/da-maldet-quarantine/exceptions.jsonl"
check "failure logged" grep -q '"result":"failed"' /var/log/da-maldet-quarantine.log
chmod 755 "$WEB/ro"

section "Helper: restore without exception"
R=$(H restore "$(keyof "$Q6")" admin 0)
check "restore ok" grep -q '"ok":true' <<<"$R"
check "no exception line added" bash -c "! grep -q 'plain' '$IGN'"

section "Helper: exceptions"
E=$(H exceptions)
check "one managed exception, active" bash -c "php -r '\$d=json_decode(stream_get_contents(STDIN),true); exit(count(\$d[\"managed\"])===1 && \$d[\"managed\"][0][\"active\"]?0:1);' <<<'$E'"
check "other lines listed" grep -q 'logs' <<<"$E"
OTHERKEY=$(printf '%s' '^/home/[^/]+/domains/[^/]+/logs/' | sha256sum | cut -c1-32)
check "cannot remove a line this plugin did not add" bash -c "runuser -u diradmin -- sudo -n $HELPER remove-exception $OTHERKEY admin | grep -q '\"ok\":false'"
MKEY=$(printf '%s' "$LINE" | sha256sum | cut -c1-32)
check "remove own exception" bash -c "runuser -u diradmin -- sudo -n $HELPER remove-exception $MKEY admin | grep -q '\"ok\":true'"
check "line gone, other lines kept" bash -c "! grep -qxF -- '$LINE' '$IGN' && grep -qxF '^/home/[^/]+/domains/[^/]+/logs/' '$IGN'"

section "Admin pages (CGI as diradmin)"
page() { local p=$1 qs=${2:-} post=${3:-}; runuser -u diradmin -- env -i USERNAME=admin QUERY_STRING="$qs" POST="$post" PATH=/usr/bin:/bin "$PLUGIN/admin/$p" 2>&1; }
noerr() { ! grep -qiE 'php (warning|fatal|notice|deprecated)|^(warning|fatal error|notice|deprecated):' "$1"; }
Q8=$(quarantine alice "$WEB/up/<script>alert(1)<\\script>.php" "s" "{HEX}php.test.7:"); K8=$(keyof "$Q8")
page index.html > /tmp/p-index.html
check "index lists quarantined files" grep -q 'notda.php' /tmp/p-index.html
check "index has no PHP errors" noerr /tmp/p-index.html
check "hostile file name is escaped" bash -c "grep -q '&lt;script&gt;alert' /tmp/p-index.html && ! grep -q '<script>alert(1)' /tmp/p-index.html"
page confirm.html "key=$K8" > /tmp/p-confirm.html
check "confirm shows the restore form" grep -q 'Restore file' /tmp/p-confirm.html
check "confirm has no PHP errors" noerr /tmp/p-confirm.html
page confirm.html "key=$(keyof "$Q3")" > /tmp/p-confirm3.html
check "confirm of a refused file shows no form" bash -c "grep -q 'cannot be restored from the panel' /tmp/p-confirm3.html && ! grep -q 'Restore file' /tmp/p-confirm3.html"
TOKEN=$(runuser -u diradmin -- env USERNAME=admin php -r "require '$PLUGIN/exec/functions.php'; echo mqm_token('restore', '$K8');")
OTHER=$(runuser -u diradmin -- env USERNAME=someoneelse php -r "require '$PLUGIN/exec/functions.php'; echo mqm_token('restore', '$K8');")
page restore.html "" "key=$K8&token=1700000000.${TOKEN#*.}&exception=1" > /tmp/p-r1.html
check "expired/forged token refused" bash -c "grep -q 'ok=0' /tmp/p-r1.html && [ -e '$Q8' ]"
page restore.html "" "key=$K8&token=$OTHER&exception=1" > /tmp/p-r2.html
check "token of another DA user refused" bash -c "grep -q 'ok=0' /tmp/p-r2.html && [ -e '$Q8' ]"
page restore.html "" "key=$(keyof "$Q2")&token=$TOKEN&exception=1" > /tmp/p-r3.html
check "token for another file refused" bash -c "grep -q 'ok=0' /tmp/p-r3.html && [ -e '$Q2' ]"
page restore.html "" "key=$K8&token=$TOKEN&exception=1" > /tmp/p-r4.html
check "restore via the page" bash -c "grep -q 'ok=1' /tmp/p-r4.html && [ ! -e '$Q8' ] && ls '$WEB/up/' | grep -q 'script'"
page index.html "ok=1&flash=Restored+%2Fhome%2Fa%2Bb.php" > /tmp/p-flash.html
check "flash message decoded once (keeps '+')" grep -q 'Restored /home/a+b.php' /tmp/p-flash.html
page exceptions.html > /tmp/p-exc.html
check "exceptions page lists the new exception" grep -q '&lt;script&gt;' /tmp/p-exc.html
check "exceptions page has no PHP errors" noerr /tmp/p-exc.html
page log.html > /tmp/p-log.html
check "log page shows restores and refusals" bash -c "grep -q 'refused' /tmp/p-log.html && grep -q '>ok<' /tmp/p-log.html"
check "log page has no PHP errors" noerr /tmp/p-log.html

section "Update and uninstall"
SECRET=$(cat "$PLUGIN/data/secret.key")
bash "$PLUGIN/scripts/update.sh" >/dev/null 2>&1
check "update keeps the secret and the 600 mode" bash -c "[ \"\$(cat $PLUGIN/data/secret.key)\" = '$SECRET' ] && [ \"\$(stat -c %a $PLUGIN/data/secret.key)\" = 600 ]"
check "sudo still valid after update" visudo -cq
bash "$PLUGIN/scripts/uninstall.sh" >/dev/null 2>&1
check "uninstall removes helper and sudoers rule" bash -c "[ ! -e $HELPER ] && [ ! -e /etc/sudoers.d/$ID ]"
check "uninstall keeps the exceptions in ignore_paths" grep -q 'script' "$IGN"

echo; echo "passed: $PASS  failed: $FAIL"
[ "$FAIL" = 0 ]
