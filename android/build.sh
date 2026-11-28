#!/bin/bash
# Builds both APKs: ./build.sh  -> out/BulaoJi-Customer.apk, out/BulaoJi-Partner.apk
set -euo pipefail
cd "$(dirname "$0")"
ANDROID_JAR=${ANDROID_JAR:-/opt/android-sdk/platforms/android-35/android.jar}
AAPT_JAR=${AAPT_JAR:-/opt/android-sdk/platforms/android-31/android.jar}
BASE_URL=${BASE_URL:-https://bulaoji.hanzalaarain.online/}
VCODE=${VCODE:-1}; VNAME=${VNAME:-1.0}
source <(grep -E '^(storePassword|keyAlias)=' keystore.properties)
mkdir -p out
build() {
  local flavor=$1 pkg=$2 name=$3 start=$4 outname=$5
  local B=build/$flavor; rm -rf "$B"; mkdir -p "$B"/{gen,classes,res/values}
  sed -e "s/@PACKAGE@/$pkg/g" -e "s/@VCODE@/$VCODE/" -e "s/@VNAME@/$VNAME/" AndroidManifest.template.xml > "$B/AndroidManifest.xml"
  printf '<resources><string name="app_name">%s</string></resources>\n' "$name" > "$B/res/values/strings.xml"
  mkdir -p "$B/gen/com/bulaoji/app"
  cat > "$B/gen/com/bulaoji/app/BuildConfig.java" <<J
package com.bulaoji.app;
public final class BuildConfig {
    public static final String BASE_URL = "$BASE_URL";
    public static final String ROLE = "$flavor";
    public static final String START_PATH = "$start";
    public static final String VERSION_NAME = "$VNAME";
}
J
  aapt package -f -m --auto-add-overlay -M "$B/AndroidManifest.xml" -S "$B/res" -S "flavors/$flavor/res" -S res \
       -I "$AAPT_JAR" -J "$B/gen" --custom-package com.bulaoji.app -F "$B/unsigned.apk" --min-sdk-version 24 --target-sdk-version 35
  javac -nowarn -source 8 -target 8 -encoding UTF-8 -bootclasspath "$ANDROID_JAR" -d "$B/classes" \
       $(find src "$B/gen" -name '*.java') 2>&1 | grep -v -E 'bootstrap|source value 8|target value 8|To suppress|^Picked up|^[0-9]+ warning' || true
  dalvik-exchange --dex --min-sdk-version=24 --output="$B/classes.dex" "$B/classes"
  (cd "$B" && cp unsigned.apk app.apk && zip -q -j app.apk classes.dex)
  zipalign -f 4 "$B/app.apk" "$B/aligned.apk"
  apksigner sign --ks bulaoji-release.jks --ks-key-alias "$keyAlias" --ks-pass "pass:$storePassword" --key-pass "pass:$storePassword" \
       --min-sdk-version 24 --out "out/$outname" "$B/aligned.apk"
  apksigner verify --print-certs "out/$outname" | head -2
}
build customer   com.bulaoji.customer "BulaoJi"         "login.php?as=customer"   BulaoJi-Customer.apk
build technician com.bulaoji.partner  "BulaoJi Partner" "login.php?as=technician" BulaoJi-Partner.apk
ls -la out
