#!/usr/bin/env bash
# Renders telegram-band.html → telegram-band.png with headless Chrome (GD cannot shape Persian text).
set -e
cd "$(dirname "$0")"
chrome="/c/Program Files/Google/Chrome/Application/chrome.exe"
"$chrome" --headless=new --disable-gpu --hide-scrollbars --force-device-scale-factor=1 \
  --window-size=1600,220 --screenshot="$(cygpath -w "$PWD/telegram-band.png")" \
  "file:///$(cygpath -m "$PWD/telegram-band.html")" 2>/dev/null
ls -la telegram-band.png
