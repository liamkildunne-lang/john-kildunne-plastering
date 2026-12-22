#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "$SCRIPT_DIR/.." && pwd)"
APP_DIR="$SCRIPT_DIR/app/src/main"
BUILD_DIR="$SCRIPT_DIR/build/direct"
KEYSTORE="$SCRIPT_DIR/keystore/release.jks"
OUT_APK="$REPO_ROOT/JohnKildunnePlastering.apk"

SDK_ROOT="${ANDROID_HOME:-${ANDROID_SDK_ROOT:-/opt/android-sdk}}"
BUILD_TOOLS="${BUILD_TOOLS_DIR:-$SDK_ROOT/build-tools/35.0.0}"
PLATFORM_JAR="$SDK_ROOT/platforms/android-35/android.jar"

STORE_PASS="${JKP_STORE_PASSWORD:-jkp-plastering-2026}"
KEY_PASS="${JKP_KEY_PASSWORD:-jkp-plastering-2026}"
KEY_ALIAS="${JKP_KEY_ALIAS:-jkp}"

for tool in aapt2 d8 zipalign apksigner; do
  if [[ ! -x "$BUILD_TOOLS/$tool" ]]; then
    echo "ERROR: Missing $BUILD_TOOLS/$tool" >&2
    exit 1
  fi
done
if [[ ! -f "$PLATFORM_JAR" ]]; then
  echo "ERROR: Missing $PLATFORM_JAR" >&2
  exit 1
fi
if [[ ! -f "$KEYSTORE" ]]; then
  echo "ERROR: Missing keystore at $KEYSTORE" >&2
  exit 1
fi

rm -rf "$BUILD_DIR"
mkdir -p "$BUILD_DIR/gen" "$BUILD_DIR/obj" "$BUILD_DIR/dex" "$BUILD_DIR/res_zip"

echo "[1/6] Compiling resources with aapt2..."
"$BUILD_TOOLS/aapt2" compile --dir "$APP_DIR/res" -o "$BUILD_DIR/res_zip/res.zip"

echo "[2/6] Linking APK & generating R.java..."
"$BUILD_TOOLS/aapt2" link \
  -o "$BUILD_DIR/unaligned.apk" \
  -I "$PLATFORM_JAR" \
  --manifest "$APP_DIR/AndroidManifest.xml" \
  --java "$BUILD_DIR/gen" \
  --auto-add-overlay \
  "$BUILD_DIR/res_zip/res.zip"

echo "[3/6] Compiling Java sources (release 17)..."
mapfile -t JAVA_FILES < <(find "$APP_DIR/java" "$BUILD_DIR/gen" -name '*.java')
javac --release 17 \
  -classpath "$PLATFORM_JAR" \
  -d "$BUILD_DIR/obj" \
  "${JAVA_FILES[@]}"

echo "[4/6] Dexing bytecode with d8..."
mapfile -t CLASS_FILES < <(find "$BUILD_DIR/obj" -name '*.class')
"$BUILD_TOOLS/d8" \
  --release \
  --min-api 26 \
  --lib "$PLATFORM_JAR" \
  --output "$BUILD_DIR/dex" \
  "${CLASS_FILES[@]}"

echo "[5/6] Adding classes.dex and aligning..."
cp "$BUILD_DIR/dex/classes.dex" "$BUILD_DIR/classes.dex"
(
  cd "$BUILD_DIR"
  zip -qj unaligned.apk classes.dex
)
"$BUILD_TOOLS/zipalign" -f -p 4 "$BUILD_DIR/unaligned.apk" "$BUILD_DIR/aligned.apk"

echo "[6/6] Signing APK..."
"$BUILD_TOOLS/apksigner" sign \
  --ks "$KEYSTORE" \
  --ks-key-alias "$KEY_ALIAS" \
  --ks-pass "pass:$STORE_PASS" \
  --key-pass "pass:$KEY_PASS" \
  --out "$OUT_APK" \
  "$BUILD_DIR/aligned.apk"

echo "Built signed APK: $OUT_APK ($(du -h "$OUT_APK" | cut -f1))"
