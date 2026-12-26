#!/usr/bin/env bash
# Test v emulátoru se snímky (spouští .github/workflows/aplikace-android.yml, jde pustit i na počítači s připojeným emulátorem).
set -euo pipefail
cd "$(dirname "$0")"

# Prohlížeč bez uvítacích obrazovek. Ukázka zatím nemá v assetlinks.json podpis této aplikace, proto se jen v emulátoru
# ověření podpisu vypne; test pak hlídá, že je web opravdu na celou obrazovku.
echo 'chrome --disable-fre --no-default-browser-check --no-first-run --disable-digital-asset-link-verification-for-url="https://demo.spolecnyweb.cz"' \
  > /tmp/chrome-command-line
adb push /tmp/chrome-command-line /data/local/tmp/chrome-command-line
adb shell am set-debug-app --persistent com.android.chrome
adb shell settings put global window_animation_scale 0
adb shell settings put global transition_animation_scale 0
adb shell dumpsys package com.android.chrome | grep -m1 versionName || true

./gradlew --console=plain connectedProdukceDebugAndroidTest \
  -Pandroid.testInstrumentationRunnerArguments.celaObrazovka=ano
