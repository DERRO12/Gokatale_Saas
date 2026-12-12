# Gokatale POS apps

Both apps open the Gokatale website (same features, plans and staff rights as the web) and add what a
browser cannot do well on a till. New versions are published in Super admin > App versions, and the apps
offer them by themselves (`/api/v1/app/update`).

## Windows (`apps/desktop`, Electron)
- Silent printing: receipts to the receipt printer, kitchen tickets (KOT) to the kitchen printer, chosen in
  the app menu > Printers and settings (Ctrl+Shift+P). Kitchen tickets print when the kitchen has a printer
  in the back office (Kitchens).
- No-internet screen that reconnects by itself; outside links (WhatsApp, maps) open in the browser.
- Build: `cd apps/desktop && npm install && npm run dist` -> `dist/Gokatale-POS-Setup-<version>.exe`.
  Raise `version` in package.json first.

## Android (`apps/android`, Java WebView)
- Printing through Android print (Wi-Fi, Bluetooth or USB printers via their print service), WhatsApp and
  phone links open their apps, photo and file pick, downloads, no-internet screen, update prompt.
- Build: JDK 17 + Android SDK (platform 35), then `gradlew assembleRelease` ->
  `app/build/outputs/apk/release/app-release.apk`. Raise versionCode and versionName in app/build.gradle first.
- Signing: `keystore.properties` (not in git) points at the release key. Keep the key and its password
  backed up: Android only installs updates signed with the same key.
