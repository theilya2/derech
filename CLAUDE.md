# דרך (Derech)

A ride-hailing app for Israel, in Hebrew (RTL). Original product, own name and design: never use Uber, Gett or any other brand's names, logos or look.

## Working with the owner

- The owner (ilya) writes in Hebrew and is not technical. Reply in plain Hebrew, one simple step at a time, and avoid jargon.
- Merge your own PRs yourself once CI is green and the PR is mergeable (squash). Ask first only for big or risky changes.
- Ask before anything that touches the live server, spends money, or changes another project on the VPS.
- Never commit secrets. This repository is public.

## Product decisions

- Native mobile apps first (not a web app): a passenger app and a driver app from one codebase.
- Nationwide launch with licensed taxis only. Private drivers are built in but switched off (admin setting `private_drivers_enabled`) until the "Uber law" passes in Israel.
- Approved design ("version 3", 2026-12-23, replaces version 2): one dark look for both apps, in the style of paygate.bio but our own. Ground `#05080F`, cards `#0E1118` with thin borders, text `#F1F5F9`, muted `#94A3B8`, one accent as a pink-to-cyan gradient (`#D97CF9` → `#5DD4F2`) with a soft glow, Rubik font (heavy headings), dark Google map style, small pill tags above headings, gentle rise-in animations that respect reduced motion. RTL, controls in the thumb zone, slide to book, big countdown and ride stage bar. Tokens live in `mobile/src/theme.ts`.

## Layout

| Folder     | What                                                                    |
|------------|-------------------------------------------------------------------------|
| `backend/` | Laravel 13 API (`/api/v1`), Sanctum tokens, Reverb realtime, Filament admin at `/admin` |
| `mobile/`  | Expo (SDK 58, expo-router) apps; `EXPO_PUBLIC_APP_VARIANT=driver` builds the driver app |
| `deploy/`  | Docker Compose stack and deploy script for the VPS (see `deploy/README.md`) |

Backend checks: `cd backend && php artisan test`. Mobile checks: `cd mobile && npx tsc --noEmit`.

## Live server

- URL: https://derech.185-250-36-27.sslip.io (admin: `/admin`).
- The VPS also runs the owner's live LIITSHOP and LIITPOS sites behind a shared Caddy proxy. They must keep working: touch only the `derech-*` containers and `derech.caddy`, and nothing server-wide without approval.
- SSH access exists only from the owner's Windows PC, so server work goes through a Remote Control session on that PC.
- Update: `cd /srv/projects/derech && bash deploy/deploy.sh`.
- No SMS provider yet: login codes are only written to the server log (`docker compose -f deploy/compose.yaml logs web`).

## Mobile builds

- Expo project `derech`, owned by the team `theilya2s-team`. Builds run with `eas-cli` from the owner's PC (the expo.dev website flow didn't work for the owner).
- Profiles in `mobile/eas.json`: `passenger-test` and `driver-test` (APK, arm64 only, pointed at the live server).
- Over-the-air updates (`expo-updates`) are on, with channels `passenger` and `driver`. JS-only fixes should ship as an update instead of a new APK. Native changes need a new build.
- Publish updates only with `npm run ota:passenger -- "message"` / `npm run ota:driver -- "message"` (in `mobile/`). Plain `eas update` does not read the `env` of eas.json build profiles, so the app ends up pointed at localhost.
- Test an update on the emulator before or right after publishing, and roll back (`eas update:republish` of the previous group) if it crashes.
- `runtimeVersion` follows the app version. Any build that adds a native module or a new native config (Google Maps key, image picker) must bump `expo.version` in `mobile/app.json`, so updates built for it never reach older APKs that lack it.
- No Google Maps key yet (`GOOGLE_MAPS_ANDROID_KEY`, an EAS environment variable, never in the repo), so maps are blank.

**Rule: never send the owner a build you haven't seen launch.** Install it on an Android emulator (or a connected phone), confirm the first screen appears, and check `adb logcat` for crashes before sharing any link.

## Known build pitfalls

- arm64-only APKs crash on the x86_64 emulator (no x86_64 native libs). For launch checks build `passenger-emulator` / `driver-emulator` (arm64 + x86_64); the APKs sent to the owner stay arm64-only.
- Release builds minify with R8. WorkManager (from react-native-maps) needs its Room classes kept; the keep rules live in the `expo-build-properties` plugin in `mobile/app.json`. Without them both apps crash at launch with `Failed to create an instance of class androidx.work.impl.WorkDatabase`.
