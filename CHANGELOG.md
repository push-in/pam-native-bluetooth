# Changelog

## Unreleased

- `state()` completes when the platform call fails. The PHP side used to decode the failure
  message as a wire map, so the callback never ran and the app got a "Wire payload is
  truncated." error instead. A failure now completes with `Unknown`.

## 0.3.0 - 2026-12-09

### Fixed

- Android 12+: scans found no devices. `BLUETOOTH_SCAN` did not carry `neverForLocation`, so the Bluetooth stack
  dropped every scan result of an app without `ACCESS_FINE_LOCATION`, which the plugin only requests through
  Android 11 (`maxSdkVersion="30"`). `BLUETOOTH_SCAN` now declares `android:usesPermissionFlags="neverForLocation"`:
  scans need only the Nearby Devices grant and deliver results without a location grant.
- `tests/run.php` exits with status 1 when a contract fails, and writes the failure to STDERR. It used
  `exit("FAIL …")`, which exits with status 0, so CI passed with failing contracts.

### Changed

- Android: `ACCESS_FINE_LOCATION` is declared only in the plugin's `AndroidManifest.xml`, with its Android 11 ceiling,
  and no longer in `pam-native.plugin.json`. The packaged permissions do not change: the merged manifest already
  carried the ceiling.
- The Android module has a standalone Gradle harness (`android/`) for compiling, linting and its instrumented tests.

### Upgrading

1. Nothing to change in the app. On Android 12+, scans that returned nothing now return devices.
2. Scan results can no longer be used to derive the user's location on Android 12+ (some beacon advertisements are
   filtered by the system). An app that needs that cannot opt out yet; see "Known limitation" in the README.
3. An app that also needs precise location on Android 12+ is still capped by the plugin's `ACCESS_FINE_LOCATION`
   ceiling until PAM Native lets the app's declaration win; see "Known limitation" in the README.

## 0.2.1 - 2026-12-08

- Installs with PAM Native 1.x: `pushinbr/pam-native` accepts `^0.8 || ^0.9 || ^0.10 || ^1.0`,
  and the plugin manifest accepts cores below 2.0.0. No code change since 0.2.0.

## 0.2.0 - 2026-08-23

- Supports PAM Native 0.8 on PHP 8.5.

## 0.1.0 - 2026-08-01

- Initial public release of the documented PAM Native package contract.
- Add bounded input validation, sequential integer protocol enums, automated
  package tests, and PHP 8.4/8.5 continuous integration.

