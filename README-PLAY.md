# Android apps (BulaoJi, BulaoJi Partner) – Play Store build

`build-aab.sh SRC_DIR TOOLS_DIR OUT_DIR KEYDIR` builds both release AABs (target SDK 36).
TOOLS_DIR needs: android.jar (platforms;android-36), aapt2 (com.android.tools.build:aapt2, your OS),
bundletool.jar (com.android.tools.build:bundletool). KEYDIR holds the upload keystore and keystore.properties
(never commit these). Version: `VCODE=3 VNAME=1.2`.

## v1.3 (version code 4)
- 2 second opening loader (logo, progress bar, chime). Silent / vibrate mode = no sound.
- Order alerts: every new request, offer and booking update is its own notification on the "Naye orders"
  channel with a cha-ching sound, stacked under one "Orders" group. Inside the app the same sound plays.
  Messages / account updates use a short ding. The same server notification never rings twice.
- Closed app: a background check about every 15 minutes (plus every 8 s while a technician is online or an
  order is running). Instant alerts with the app fully closed need Firebase (FCM) keys.
- Security: JavaScript bridge needs a per-launch secret (third-party frames can't use it), HTTPS only with system
  CAs only (no user / proxy certificates), no cloud backup or device transfer of app data, Safe Browsing, no
  WebView debugging, screenshots blocked on login / sign-up / OTP / payment screens, tapjacking protection,
  only safe link types opened outside the app.

Sounds are in `res/raw/` (original, generated). APK build here: `build.sh` (aapt, javac, dx). AAB build:
GitHub Actions "Android AAB (unsigned)" or `build-aab.sh`; sign the AAB with the upload key afterwards
(`jarsigner -sigalg SHA256withRSA -digestalg SHA-256 -keystore bulaoji-release.jks APP.aab ALIAS`).
