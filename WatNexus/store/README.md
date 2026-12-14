# Publishing WatNexus on Google Play

Everything needed for the Play Store lives here:

- `listing.md`: store listing text and the graphics list.
- `data-safety.md`: Data safety form, permissions and App content answers.
- `graphics/`: icon, feature graphic and phone screenshots.
- This file: how to build a release, and the Play Console checklist.

## App facts

| | |
|---|---|
| Application ID | `com.watnexus.app` (permanent: it can never change after the first upload) |
| Version | `versionName 1.0.0`, `versionCode 1` (in `androidApp/build.gradle.kts`) |
| Target / compile SDK | 37. Play requires API 35+ for new apps today, so this is ahead of the rule. |
| Min SDK | 24 (Android 7.0), with core-library desugaring for `java.time` |
| Release build | not debuggable; R8 shrinking **off** for 1.0.0 (see "Before production") |
| Permissions | `INTERNET` only (see `data-safety.md`) |
| Backups | sign-in token excluded from cloud backup and device transfer |

## The upload key

The release bundle is signed with an **upload key** (`watnexus-upload.jks`, alias `watnexus-upload`, RSA 4096, valid until 2056).
The key and its passwords are **not** in git: `*.jks`, `*.keystore` and `keystore.properties` are ignored.

Upload certificate SHA-256: `E2:70:18:A2:1D:2B:87:5E:69:CA:5A:B4:B8:EA:AE:FF:25:96:55:1E:07:9E:34:58:5C:2C:0E:1E:8F:BD:EA:37`

**Back it up now.** Keep the `.jks` file and its `keystore.properties` (which holds the password) in two places, for example a password manager and an encrypted drive.
With Play App Signing (the default), Google holds the real app-signing key. If the upload key is lost, you can ask Play support to register a new one, but that takes days and blocks updates in the meantime.

## Building a release

1. Put the key somewhere outside the repo, then create `WatNexus/keystore.properties`:
   ```properties
   storeFile=/absolute/path/to/watnexus-upload.jks
   storePassword=...
   keyAlias=watnexus-upload
   keyPassword=...
   ```
   In CI, set `WATNEXUS_KEYSTORE`, `WATNEXUS_KEYSTORE_PASSWORD`, `WATNEXUS_KEY_ALIAS` and `WATNEXUS_KEY_PASSWORD` instead.
2. Raise `versionCode` by 1 for every upload, and set `versionName`.
3. Build:
   ```bash
   ./gradlew :androidApp:bundleRelease
   ```
   The bundle is `androidApp/build/outputs/bundle/release/androidApp-release.aab`. Use `assembleRelease` for an APK to sideload for testing.

Without `keystore.properties`, release builds are produced unsigned, and Play will refuse them.

## Test on real phones first

The app has only been compiled and rendered on a computer so far.
Before the first upload, install the **release** APK (`assembleRelease`, same key) on at least one old phone (Android 7–9) and one new one (Android 14–16), and check:

1. **The server is live.** The mobile API from this repo must be deployed to wat-nexus.com, or sign-in fails. Open `https://wat-nexus.com/api/mobile/v1/me` in a browser: it should answer with JSON saying you are not signed in, not a 404 page.
2. **Splash.** No white flash. On Android 12+ the system splash (logo on navy) hands over smoothly to the animated one. The icon shows correctly on the home screen, in round and squircle launchers and in themed or monochrome icon mode.
3. **Welcome → Sign in → back.** The back button returns to the welcome page, and the "Create an account" link opens the website.
4. **Sign in:**
   - with an agent account, and with an admin account (Campaigns tab shows only for admins);
   - with a wrong password, and with no internet.
5. **Chats:**
   - number chips and filters work, search works, pull-to-refresh works, a new chat can be started;
   - a reply arrives on the customer's WhatsApp;
   - a reply after 24 h is blocked, with the template option offered.
6. **Media:**
   - send a gallery photo, a camera photo, a PDF and a video, and confirm each arrives;
   - open received images, voice notes and documents;
   - try a file over 16 MB (it should be refused with a message).
7. **Campaigns (admin):** create one with "send now" and watch the counts update.
8. **Company switch and sign out.** Signing out returns to the welcome page. A token revoked on the web (or by signing out elsewhere) sends the app back to sign-in.
9. **Device states:**
   - rotate the phone, use dark mode, use split screen;
   - the keyboard must not cover the message box;
   - on Android 15+ (edge-to-edge), nothing sits under the status or navigation bars;
   - try large font sizes.
10. **Old Android (7.x).** Dates and times in chat lists and bubbles show correctly. This is the desugaring check.

Report anything odd and it can be fixed before the closed test.

## Play Console checklist (you)

1. **Developer account.** Register at play.google.com/console ($25 one-time). Choose:
   - **Organization** if WatNexus is a registered business. This needs a D-U-N-S number, and organization accounts skip the 12-tester rule in step 8.
   - **Personal** otherwise.

   Then complete identity verification and verify the contact phone and email.
2. **Create the app.** Name "WatNexus: Team Inbox", default language English, App (not game), Free. Accept the declarations.
3. **Play App Signing.** Keep the default (Google-managed app signing key). The first `.aab` you upload registers your upload key.
4. **Store listing.** Paste from `listing.md` and upload the files in `graphics/`.
5. **App content.** Fill in every item from `data-safety.md`: privacy policy, ads, data safety, content rating questionnaire, target audience 18+, and the rest.
6. **App access.** Create a **reviewer account** on wat-nexus.com in a demo company with a connected test number and some sample chats, contacts and a campaign. Make the reviewer an admin so the Campaigns tab is visible. Enter its email and password under App access → "All or some functionality is restricted". Without this, review is rejected.
7. **Countries.** Pick where to distribute (e.g. Kenya first, or worldwide).
8. **Closed testing.**
   - Create a closed testing track and upload the signed `.aab`. Add testers by email list or Google Group, and share the opt-in link.
   - **New personal accounts:** at least **12 testers** must stay opted in for **14 days in a row**. Only then can you apply for production access, which needs short answers about the test.
   - Use these two weeks for the device checks above. Bump `versionCode` for each fix.
9. **Pre-launch report.** Read it after each upload: crashes, accessibility, screenshots on Google's test devices.
10. **Production.** Apply for access (personal accounts), then create a production release with a staged rollout (e.g. 20% → 100%) and release notes.
11. **After launch.**
    - Keep `targetSdk` within a year of the newest Android release. Play raises the bar every August.
    - Answer reviews, and watch Android vitals (crash rate and ANR rate).

## Before production

- **R8 shrinking** (`isMinifyEnabled = true`) would cut the download size. It is off for 1.0.0 because the app hasn't run on a device yet.
  - Turn it on in a later closed-test build.
  - Re-run the device checks on that build.
  - Upload the `mapping.txt` that Play asks for.
- **iOS / App Store** is a separate process and needs a Mac with Xcode and an Apple Developer account ($99/year).
