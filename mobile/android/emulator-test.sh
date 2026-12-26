#!/usr/bin/env bash
# Test v emulátoru se snímky (spouští .github/workflows/aplikace-android.yml, jde pustit i na počítači s připojeným emulátorem).
set -euo pipefail
cd "$(dirname "$0")"

# Prohlížeč bez uvítacích obrazovek. Ukázka zatím nemá v assetlinks.json podpis této aplikace, proto se jen v emulátoru
# ověření podpisu vypne; test pak hlídá, že je web opravdu na celou obrazovku.
echo 'chrome --disable-fre --no-default-browser-check --no-first-run --disable-features=Translate --disable-digital-asset-link-verification-for-url="https://demo.spolecnyweb.cz"' \
  > /tmp/chrome-command-line
adb push /tmp/chrome-command-line /data/local/tmp/chrome-command-line
# Systém po startu ještě chvíli dobíhá; bez správce balíčků by se aplikace nenainstalovala.
timeout 300 bash -c 'until adb shell pm path com.android.chrome 2>/dev/null | grep -q package; do sleep 3; done'
sleep 20
adb shell settings put global window_animation_scale 0
adb shell settings put global transition_animation_scale 0
adb shell dumpsys package com.android.chrome | grep -m1 versionName || true

./gradlew --console=plain connectedProdukceDebugAndroidTest \
  -Pandroid.testInstrumentationRunnerArguments.celaObrazovka=ano

# Gradle skončí úspěchem, i když se aplikace nenainstaluje a neproběhne žádný test. Rozhoduje proto výsledek a snímky.
tests=$(grep -rhoE '<testcase ' app/build/outputs/androidTest-results/connected --include='*.xml' | wc -l)
shots=$(find app/build/outputs/connected_android_test_additional_output -name '[1-6]-*.png' | wc -l)
echo "Proběhlo testů: $tests, snímků: $shots"
if [ "$tests" -lt 2 ] || [ "$shots" -lt 6 ]; then
  echo '::error::Testy v emulátoru neproběhly celé.'
  exit 1
fi
