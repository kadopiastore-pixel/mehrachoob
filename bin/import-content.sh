#!/usr/bin/env bash
# Import content/ back into WordPress (PRD §2.4).
set -euo pipefail
export MSYS_NO_PATHCONV=1
cd "$(dirname "$0")/.."
docker compose --profile cli run --rm -T wpcli wp eval-file /project/bin/import-content.php
