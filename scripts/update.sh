#!/bin/bash
# Runs as root when the plugin is updated from DirectAdmin's Plugin Manager. The install steps are idempotent, and the
# root-owned helper copy must be refreshed on every update, so this simply runs install.sh again.
exec /bin/bash "$(dirname "$0")/install.sh"
