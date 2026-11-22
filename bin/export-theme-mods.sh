#!/usr/bin/env bash
# Export current theme mods (Customizer / Flatsome options) to config/theme-mods.json (PRD §2.4).
# Run after every change made in the Customizer, then commit the JSON.
set -euo pipefail
export MSYS_NO_PATHCONV=1
cd "$(dirname "$0")/.."
mkdir -p config
docker compose --profile cli run --rm -T wpcli wp eval \
  'echo wp_json_encode( get_theme_mods(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );' \
  > config/theme-mods.json
echo "✓ config/theme-mods.json updated"
