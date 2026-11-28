# Android apps (BulaoJi, BulaoJi Partner) – Play Store build

`build-aab.sh SRC_DIR TOOLS_DIR OUT_DIR KEYDIR` builds both release AABs (target SDK 36).
TOOLS_DIR needs: android.jar (platforms;android-36), aapt2 (com.android.tools.build:aapt2, your OS),
bundletool.jar (com.android.tools.build:bundletool). KEYDIR holds the upload keystore and keystore.properties
(never commit these). Version: `VCODE=3 VNAME=1.2`.
