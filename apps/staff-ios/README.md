# Aiku staff apps for iOS

Three native SwiftUI apps for the Aiku Laravel backend, built from one Xcode project. iOS 17+, Swift 6.

- **Pika** (`io.aiku.pika`): the warehouse: goods in and out, picking, packing, inventory, locations, fulfilment, My work, scan, search and the offline queue.
- **Hiru** (`io.aiku.hiru`): clocking and attendance: clocking, timesheets, leave, clocking adjustments, overtime and the calendar.
- **Verba** (`io.aiku.verba`): staff chat. For now it signs in and shows a placeholder.

The Xcode project is generated from `project.yml` by [XcodeGen](https://github.com/yonaskolb/XcodeGen). `Aiku.xcodeproj` is not committed; regenerate it after pulling or after editing `project.yml`.

## Setup

```bash
brew install xcodegen
```

Set your signing team (find it in Xcode > Settings > Accounts, or developer.apple.com > Membership). The file is gitignored:

```bash
cd apps/staff-ios && cp Config/Signing.xcconfig.example Config/Signing.xcconfig
```

```bash
xcodegen generate
```

```bash
open Aiku.xcodeproj
```

## Layout

```
Shared/         compiled into all three apps
  App/          StaffRootView: update gate, sign in, language, theme, sign out
  Core/         theme, UI components, auth, offline, live updates, models
  Features/     Login, Account (profile, appearance, language, password), Report a problem
  Networking/   APIClient and the endpoints the apps share
  Resources/    Localizable.xcstrings and the shared assets
Pika/           the warehouse app (App, Core, Features, Resources with its icon)
Hiru/           the clocking and attendance app (App, Features, Networking, Resources)
Verba/          the staff chat app (App, Features, Resources)
PikaTests/      Pika unit tests (Swift Testing)
HiruTests/      Hiru unit tests (Swift Testing)
PikaUITests/    Pika UI tests (XCTest)
Config/         per-configuration xcconfig files
```

Each target compiles `Shared` plus its own folder. Code only one app needs stays in that app's folder.

The screens follow the Aiku Mobile design canvas and run on in-memory sample data; nothing is connected to the API yet. Debug builds have a Developer card at the bottom of Profile with the permission sync status and a gallery of the error, empty and loading states.

## Configurations

| | Debug | Release |
| --- | --- | --- |
| Bundle ids | `io.aiku.pika.dev`, `io.aiku.hiru.dev`, `io.aiku.verba.dev` | `io.aiku.pika`, `io.aiku.hiru`, `io.aiku.verba` |
| API base URL | `http://aiku.test/app/api` | `https://aiku.io/app/api` |

The signing team comes from `Config/Signing.xcconfig` (`DEVELOPMENT_TEAM`), which each developer creates locally. A free Personal Team is enough to run on your own iPhone; use the company team when archiving for the App Store. Debug adds `.dev` to the bundle id so a personal team never claims a release id.

An iPhone cannot resolve `aiku.test`. To reach your local Laravel server from the phone, copy the example and point it at your Mac's LAN IP (the file is gitignored):

```bash
cp Config/Local.xcconfig.example Config/Local.xcconfig
```

Every mobile API route needs the `X-Aiku-App-Key` header (one of the backend's `MOBILE_APP_KEYS`). Put it in the gitignored secrets file:

```bash
cp Config/Secrets.xcconfig.example Config/Secrets.xcconfig
```

Write `//` as `/$()/` inside xcconfig values, otherwise the rest of the line is treated as a comment.

## Build and run

Compile for any iOS device without signing:

```bash
xcodebuild build -scheme Pika -destination 'generic/platform=iOS' -derivedDataPath build CODE_SIGNING_ALLOWED=NO
```

Install and run on a connected iPhone (Developer Mode on, phone unlocked):

```bash
xcrun devicectl list devices
```

```bash
xcodebuild build -scheme Pika -destination 'platform=iOS,name=<your iPhone name>' -derivedDataPath build -allowProvisioningUpdates
```

```bash
xcrun devicectl device install app --device <UDID> build/Build/Products/Debug-iphoneos/Pika.app
```

```bash
xcrun devicectl device process launch --device <UDID> io.aiku.pika.dev
```

Use the `Hiru` or `Verba` scheme for the other apps. Or select the phone in Xcode and press Cmd+R.

## Tests

Unit tests on a connected iPhone:

```bash
xcodebuild test -scheme Pika -destination 'platform=iOS,name=<your iPhone name>' -only-testing:PikaTests -derivedDataPath build -allowProvisioningUpdates
```

```bash
xcodebuild test -scheme Hiru -destination 'platform=iOS,name=<your iPhone name>' -only-testing:HiruTests -derivedDataPath build -allowProvisioningUpdates
```

Drop `-only-testing:PikaTests` to run the Pika UI tests too.

## API client

`APIClient` builds requests against `AikuAPIBaseURL` from Info.plist, sends `Accept: application/json`, and adds `Authorization: Bearer <token>` when its `tokenProvider` returns a Sanctum token. Add endpoints as static members on `Endpoint`:

```swift
static func shop(_ id: Int) -> Endpoint { Endpoint(path: "shops/\(id)") }
```

