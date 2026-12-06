#!/bin/bash
# Runs as root when the plugin is installed (and, via update.sh, when it is updated) from DirectAdmin's Plugin Manager.
#
# The admin pages run as diradmin. Everything that needs root goes through one helper that is copied OUT of the
# plugin directory (diradmin owns that directory, so a helper there could be edited into anything) to a root-owned
# path, with a sudoers rule that allows diradmin to run exactly that helper.

PLUGIN_ID="da_maldet_quarantine_manager"
PLUGIN_PATH="/usr/local/directadmin/plugins/$PLUGIN_ID"
HELPER_SRC="$PLUGIN_PATH/exec/da-maldet-quarantine"
HELPER="/usr/local/sbin/da-maldet-quarantine"
SUDOERS="/etc/sudoers.d/$PLUGIN_ID"
STATE_DIR="/var/lib/da-maldet-quarantine"
LOG="/var/log/da-maldet-quarantine.log"

fail() { echo "Error: $*"; exit 1; }

[ "$(id -u)" = 0 ] || fail "install.sh must run as root."
id diradmin >/dev/null 2>&1 || fail "user diradmin not found."
[ -x /usr/local/bin/php ] || fail "/usr/local/bin/php not found (CustomBuild PHP is required for DirectAdmin plugins)."
command -v sudo >/dev/null 2>&1 && command -v visudo >/dev/null 2>&1 || fail "sudo is not installed."
command -v runuser >/dev/null 2>&1 || fail "runuser (util-linux) is not installed."
[ -f "$HELPER_SRC" ] || fail "helper missing in the plugin package: $HELPER_SRC"
[ -d /usr/local/maldetect ] || echo "Warning: /usr/local/maldetect not found; the plugin shows an empty quarantine until maldet is installed."

# Plugin files: owned by diradmin, pages executable (DirectAdmin runs them as CGI).
chown -R diradmin:diradmin "$PLUGIN_PATH"
find "$PLUGIN_PATH" -type d -exec chmod 755 {} +
find "$PLUGIN_PATH" -type f -exec chmod 644 {} +
chmod 755 "$PLUGIN_PATH"/scripts/*.sh "$PLUGIN_PATH"/admin/*

# Per-install secret for the form tokens (CSRF protection), readable by diradmin only.
mkdir -p "$PLUGIN_PATH/data"
if [ ! -s "$PLUGIN_PATH/data/secret.key" ]; then
    head -c 32 /dev/urandom | od -An -tx1 | tr -d ' \n' > "$PLUGIN_PATH/data/secret.key"
fi
chown -R diradmin:diradmin "$PLUGIN_PATH/data"
chmod 700 "$PLUGIN_PATH/data"
chmod 600 "$PLUGIN_PATH/data/secret.key"

# Root-owned copy of the helper.
install -o root -g root -m 0755 "$HELPER_SRC" "$HELPER" || fail "could not install $HELPER"

# sudoers rule, validated before it is put in place (a broken file in sudoers.d disables sudo entirely).
tmp=$(mktemp) || fail "mktemp failed"
cat > "$tmp" <<EOF
# Managed by the DirectAdmin plugin $PLUGIN_ID (scripts/install.sh); removed by its uninstall.sh.
# The plugin's admin pages run as diradmin; they may run only this root-owned helper as root, which validates
# every argument itself.
Defaults!$HELPER !requiretty
diradmin ALL=(root) NOPASSWD: $HELPER
EOF
if visudo -cqf "$tmp"; then
    install -o root -g root -m 0440 "$tmp" "$SUDOERS"
    rm -f "$tmp"
else
    rm -f "$tmp"
    fail "the generated sudoers rule did not validate; nothing installed in /etc/sudoers.d."
fi

# Registry of exceptions this plugin added, and its action log: root only (the pages read them via the helper).
mkdir -p "$STATE_DIR"
chown root:root "$STATE_DIR"
chmod 700 "$STATE_DIR"
touch "$LOG"
chown root:root "$LOG"
chmod 600 "$LOG"

# Self-test: diradmin can reach the helper and it answers.
if out=$(runuser -u diradmin -- sudo -n "$HELPER" list 2>&1) && [[ $out == '{"ok":true'* ]]; then
    echo "Helper reachable for diradmin via sudo."
else
    echo "Warning: diradmin could not run the helper via sudo: ${out:0:200}"
fi

echo "DA Maldet Quarantine Manager installed."
exit 0
