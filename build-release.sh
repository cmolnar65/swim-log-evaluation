#!/usr/bin/env bash
set -euo pipefail

# Compatibility entry point for existing staging and release workflows.
SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
exec bash "$SCRIPT_DIR/scripts/build-plugin.sh" "$@"
