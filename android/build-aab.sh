#!/bin/bash
# Usage: build-aab.sh SRC_DIR TOOLS_DIR OUT_DIR KEYDIR
set -euo pipefail
SRC=$1; T=$2; OUT=$3; KD=$4
VCODE=${VCODE:-3}; VNAME=${VNAME:-1.2}
BASE_URL=https://bulaoji.hanzalaarain.online/
AJ=$T/android.jar; AAPT2=$T/aapt2; BT="java -jar $T/bundletool.jar"
storePassword=$(grep '^storePassword=' $KD/keystore.properties | cut -d= -f2-)
keyPassword=$(grep '^keyPassword=' $KD/keystore.properties | cut -d= -f2-)
keyAlias=$(grep '^keyAlias=' $KD/keystore.properties | cut -d= -f2-)
mkdir -p $OUT
build() {
  local flavor=$1 pkg=$2 name=$3 start=$4 outname=$5
  local B=/tmp/build/w/$flavor; rm -rf $B; mkdir -p $B/{gen,classes,res/values,flat,mod/manifest,mod/dex}
  sed -e "s/@PACKAGE@/$pkg/g" -e "s/@VCODE@/$VCODE/" -e "s/@VNAME@/$VNAME/" $SRC/AndroidManifest.template.xml > $B/AndroidManifest.xml
  printf '<resources><string name="app_name">%s</string></resources>\n' "$name" > $B/res/values/strings.xml
  mkdir -p $B/gen/com/bulaoji/app
  cat > $B/gen/com/bulaoji/app/BuildConfig.java <<J
package com.bulaoji.app;
public final class BuildConfig {
    public static final String BASE_URL = "$BASE_URL";
    public static final String ROLE = "$flavor";
    public static final String START_PATH = "$start";
    public static final String VERSION_NAME = "$VNAME";
}
J
  $AAPT2 compile --dir $SRC/res -o $B/flat/base.zip
  $AAPT2 compile --dir $SRC/flavors/$flavor/res -o $B/flat/flavor.zip
  $AAPT2 compile --dir $B/res -o $B/flat/gen.zip
  $AAPT2 link --proto-format --auto-add-overlay -I $AJ --manifest $B/AndroidManifest.xml \
     --min-sdk-version 24 --target-sdk-version 36 --version-code $VCODE --version-name $VNAME \
     --java $B/gen --custom-package com.bulaoji.app -o $B/proto.apk \
     $B/flat/base.zip -R $B/flat/flavor.zip -R $B/flat/gen.zip
  javac -nowarn -source 8 -target 8 -encoding UTF-8 -bootclasspath $AJ -d $B/classes $(find $SRC/src $B/gen -name '*.java') 2>&1 | grep -vE 'bootstrap|source value 8|target value 8|suppress|Picked up|warning|deprecat' || true
  dalvik-exchange --dex --min-sdk-version=24 --output=$B/mod/dex/classes.dex $B/classes
  (cd $B && unzip -q proto.apk -d unz && mv unz/AndroidManifest.xml mod/manifest/ && mv unz/resources.pb mod/ && mv unz/res mod/ && cd mod && zip -q -r ../base.zip .)
  rm -f $OUT/$outname
  $BT build-bundle --modules=$B/base.zip --output=$B/unsigned.aab
  cp $B/unsigned.aab $OUT/$outname
  jarsigner -sigalg SHA256withRSA -digestalg SHA-256 -keystore $KD/bulaoji-release.jks -storepass "$storePassword" -keypass "$keyPassword" $OUT/$outname "$keyAlias" >/dev/null
  jarsigner -verify $OUT/$outname | tail -1
  $BT validate --bundle=$OUT/$outname | head -3
}
build customer   com.bulaoji.customer "BulaoJi"         "login.php?as=customer"   BulaoJi-Customer.aab
build technician com.bulaoji.partner  "BulaoJi Partner" "login.php?as=technician" BulaoJi-Partner.aab
ls -la $OUT
