#!/bin/bash
# Runs as root when the plugin is uninstalled from DirectAdmin's Plugin Manager.
#
# Removes the helper and its sudoers rule. Exceptions this plugin added stay in /usr/local/maldetect/ignore_paths:
# removing them silently would let maldet quarantine the restored files again. They are listed in the registry below,
# which is kept together with the action log.

PLUGIN_ID="da_maldet_quarantine_manager"
HELPER="/usr/local/sbin/da-maldet-quarantine"
SUDOERS="/etc/sudoers.d/$PLUGIN_ID"
STATE_DIR="/var/lib/da-maldet-quarantine"

rm -f "$SUDOERS" "$HELPER"
echo "Helper and sudoers rule removed."

if [ -s "$STATE_DIR/exceptions.jsonl" ]; then
    echo "Exceptions added by this plugin remain in /usr/local/maldetect/ignore_paths; see $STATE_DIR/exceptions.jsonl."
fi
echo "Kept: $STATE_DIR and /var/log/da-maldet-quarantine.log."
echo "DA Maldet Quarantine Manager uninstalled."
exit 0
