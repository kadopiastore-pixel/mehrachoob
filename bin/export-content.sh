#!/usr/bin/env bash
# Export pages and UX Blocks to content/ (PRD §2.4). Run after editing in UX Builder, then commit.
set -euo pipefail
export MSYS_NO_PATHCONV=1
cd "$(dirname "$0")/.."
docker compose --profile cli run --rm -T wpcli wp eval-file /project/bin/export-content.php
