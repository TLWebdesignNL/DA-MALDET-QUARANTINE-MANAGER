#!/bin/bash
# Runs the test suite in a throw-away AlmaLinux container (Docker or Podman): builds the plugin tarball, installs it the
# way DirectAdmin would (extract + scripts/install.sh as root) on a fake DirectAdmin/maldet layout, and exercises the
# helper, the sudo rule and the admin pages.
#
#   tests/run.sh [image]      default image: almalinux:10
set -euo pipefail
cd "$(dirname "$0")/.."
IMAGE=${1:-almalinux:10}
ENGINE=$(command -v docker || command -v podman) || { echo "docker or podman is required"; exit 1; }
exec "$ENGINE" run --rm -v "$PWD:/src:ro" "$IMAGE" bash /src/tests/inside.sh
