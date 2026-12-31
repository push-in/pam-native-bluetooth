<div align="center">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/assets/banner-dark.svg">
  <img src=".github/assets/banner-light.svg" width="880" alt="pam-native-bluetooth: Lifecycle-safe Bluetooth LE scanning, GATT and notifications for PAM Native.">
</picture>

**Typed, lifecycle-safe Bluetooth LE from PHP.**<br>
Discover peripherals, connect to GATT services, exchange characteristics and receive notifications without exposing unbounded radio events to PHP.

[![Packagist](https://img.shields.io/packagist/v/pushinbr/pam-native-bluetooth?label=packagist&color=f53003)](https://packagist.org/packages/pushinbr/pam-native-bluetooth)
[![Latest release](https://img.shields.io/github/v/release/push-in/pam-native-bluetooth?label=release&color=e3a008)](https://github.com/push-in/pam-native-bluetooth/releases/latest)
![PHP 8.5](https://img.shields.io/badge/php-8.5-777bb4)
[![CI](https://img.shields.io/github/actions/workflow/status/push-in/pam-native-bluetooth/ci.yml?branch=main&label=ci)](https://github.com/push-in/pam-native-bluetooth/actions/workflows/ci.yml)
[![License](https://img.shields.io/github/license/push-in/pam-native-bluetooth?color=1f6feb)](LICENSE)

[Documentation](https://pamphp.com/packages/native-bluetooth/) · [Install](#install) · [Quick example](#quick-example) · [Platforms](#platform-support) · [Permissions](#requirements) · [Docs](#docs) · [Issues](https://github.com/push-in/pam-native-bluetooth/issues)

</div>

<a id="install"></a>
## <picture><img src=".github/assets/icons/terminal.svg" width="22" height="22" alt=""></picture> Install

Inside a PAM Native project, add only this capability:

```sh
pam composer require pushinbr/pam-native-bluetooth
pam doctor --fix
```

Composer updates the normal `composer.json` and `composer.lock`; `pam doctor --fix` refreshes the generated native integration when required. Use `pam packages` to list direct requirements and `pam composer remove pushinbr/pam-native-bluetooth` to uninstall. New to PAM? Create a project with `pam init my-app --template native` (see the [PAM Native overview](https://pamphp.com/native/overview/)), then come back here.

<a id="quick-example"></a>
## <picture><img src=".github/assets/icons/code.svg" width="22" height="22" alt=""></picture> Quick example

```php
<?php

use Pam\Native\Bluetooth\Bluetooth;
use Pam\Native\Bluetooth\BluetoothEventKind;

$bluetooth = new Bluetooth();

$bluetooth->scan(['180d'], fn (bool $ok, ?string $error) => null);
$bluetooth->poll(function (array $events) use ($bluetooth) {
    foreach ($events as $event) {
        if ($event->kind === BluetoothEventKind::DeviceFound) {
            $bluetooth->connect($event->deviceId, fn () => null);
        }
    }
});
```

Service and characteristic UUIDs can be 16-bit (`180d`), 32-bit or any 128-bit value (`6E400001-B5A3-F393-E0A9-E50E24DCCA9E`, Nordic UART), in either case. In polled events, `service` and `characteristic` are always 128-bit and lower case, with short UUIDs expanded with the Bluetooth base UUID (`0000180d-0000-1000-8000-00805f9b34fb`), so the same value compares equal on Android and iOS; `Bluetooth::canonicalUuid()` gives the same form for your own constants. A `DeviceFound` event carries the signal strength in `rssi` (dBm).

Device identifiers are platform-specific: on Android, `deviceId` is the Bluetooth address (MAC) of the device; on iOS, it is a UUID that Core Bluetooth assigns to the peripheral on that iPhone or iPad. Pass it back as is, and do not store it as a stable identity across platforms or reinstalls. The native queue holds at most 256 events and drops the oldest event under sustained backpressure: poll regularly, and perform protocol framing, authentication, retry policy and firmware-specific validation at the application layer.

<a id="platform-support"></a>
## <picture><img src=".github/assets/icons/grid.svg" width="22" height="22" alt=""></picture> Platform support

| Platform | Support | Notes |
| --- | --- | --- |
| Android | API 26+ | Android Bluetooth LE |
| iOS | 15.0+ | CoreBluetooth |
| PAM Native | 0.8.0 to < 2.0.0 | From `pam-native.plugin.json`; PHP 8.5+ |

<a id="requirements"></a>
## <picture><img src=".github/assets/icons/shield.svg" width="22" height="22" alt=""></picture> Permissions and requirements

| Platform | Declared by the plugin |
| --- | --- |
| Android | `android.permission.BLUETOOTH_SCAN` (`neverForLocation`), `android.permission.BLUETOOTH_CONNECT`; through Android 11 (max SDK 30), `BLUETOOTH`, `BLUETOOTH_ADMIN` and `ACCESS_FINE_LOCATION` |
| iOS | `NSBluetoothAlwaysUsageDescription` ("Allow this app to connect to nearby Bluetooth devices.") |

Android 12+ requires the Nearby Devices runtime grant (`BLUETOOTH_SCAN`, `BLUETOOTH_CONNECT`) and no location: the plugin declares that scans never derive location (`neverForLocation`), so the system delivers scan results without a location grant. Android 11 and earlier only deliver scan results to an app holding `ACCESS_FINE_LOCATION` with location turned on, so the plugin requests it there and nowhere else. iOS displays the Bluetooth purpose string supplied by this plugin.

**Google Play location declaration.** From 2027-01-27 Google Play asks every app that requests `ACCESS_FINE_LOCATION` for a declaration in the Play Console. The plugin's `ACCESS_FINE_LOCATION` carries `maxSdkVersion="30"`: Android 12 and later never request it, and the plugin never uses it to locate the user, only to receive scan results on Android 11 and earlier.

**Known limitation (Android 12+).** Android merges the plugin's `maxSdkVersion="30"` into the application's own `ACCESS_FINE_LOCATION`, and the `neverForLocation` flag into its `BLUETOOTH_SCAN`. Until PAM Native lets the application's declaration win, an app that installs this plugin cannot hold precise location on Android 12+, even with `ACCESS_FINE_LOCATION` in `android.permissions` (this also affects `pushinbr/pam-native-location`), and it cannot derive location from scan results.

<a id="what-you-can-build"></a>
## <picture><img src=".github/assets/icons/sparkle.svg" width="22" height="22" alt=""></picture> What you can build

- Wearables and fitness sensors
- IoT provisioning and device control
- Medical, retail and industrial BLE accessories

| | |
| --- | --- |
| **Native path** | Android Bluetooth LE · CoreBluetooth |
| **Application model** | Composer package + generated native integration |
| **Design rule** | Independent module; no feed, vertical or application template bundled |

<a id="api-guide"></a>
## <picture><img src=".github/assets/icons/code.svg" width="22" height="22" alt=""></picture> API guide

| API | Responsibility |
| --- | --- |
| `Bluetooth` | Scan, connect, discover, read, write, subscribe and poll. |
| `BluetoothEvent` | Normalized event payload: 128-bit lower-case UUIDs, the platform's device identifier and the scan RSSI. |
| `BluetoothEventKind` | Typed device, connection, value and failure events. |
| `BluetoothState` | Typed adapter and connection state. |

All coded states, kinds and variants are sequential integer-backed enums. Use enum cases in application code; do not depend on raw wire numbers.

<a id="production-checklist"></a>
## <picture><img src=".github/assets/icons/shield.svg" width="22" height="22" alt=""></picture> Production checklist

- Stop scans promptly and disconnect devices no longer in use.
- Poll often enough to avoid pressure on the bounded 256-event queue.
- Implement device protocol framing, authentication, retry and validation in the app.
- Run `pam doctor`, `pam test` and a signed release build on every supported platform.
- Exercise denial, cancellation, backgrounding, process restart and offline behavior before release.

Platform SDKs, credentials, entitlements, physical hardware and store configuration remain application responsibilities. Security vulnerabilities should be reported through the repository security policy or GitHub private vulnerability reporting, not a public issue.

<a id="troubleshooting"></a>
## <picture><img src=".github/assets/icons/bug.svg" width="22" height="22" alt=""></picture> Troubleshooting

- **No devices found:** verify the Nearby Devices grant (Android 12+) or the location grant and location switch (Android 11 and earlier), Bluetooth state and advertised service UUIDs. On Android 12+, scans with versions before 0.3.0 return no results; upgrade.
- **Connection drops:** handle disconnect events and use bounded backoff.
- **Missing notifications:** subscribe only after service discovery completes.
- **Native integration is stale:** run `pam doctor --fix`, rebuild the native host, and inspect the first reported diagnostic.

<a id="docs"></a>
## <picture><img src=".github/assets/icons/book.svg" width="22" height="22" alt=""></picture> Docs

- [PAM Native overview](https://pamphp.com/native/overview/)
- [PAM introduction](https://pamphp.com/introduction/)
- [Plugin and native capability model](https://pamphp.com/native/plugins/)
- [Changelog](CHANGELOG.md)
- [Report an issue](https://github.com/push-in/pam-native-bluetooth/issues)

<a id="pam-ecosystem"></a>
## <picture><img src=".github/assets/icons/plug.svg" width="22" height="22" alt=""></picture> Part of the PAM ecosystem

<p align="center"><picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/assets/pam-wordmark-dark.svg">
  <img src=".github/assets/pam-wordmark-light.svg" height="56" alt="PAM">
</picture></p>

PAM runs PHP natively on servers, desktops and phones. This repository is one piece of it.

| [**PAM**](https://github.com/push-in/pam) | [**PAM Desktop**](https://github.com/push-in/pam-desktop) | [**PAM Native**](https://github.com/push-in/pam-native) | [**Ecosystem**](https://github.com/push-in/pam#ecosystem) |
| --- | --- | --- | --- |
| the runtime and CLI | native desktop apps in PHP | native Android and iOS apps in PHP | every official package and plugin |

<sub>Docs: [pamphp.com](https://pamphp.com/introduction/) · [Issues](https://github.com/push-in/pam-native-bluetooth/issues)</sub>

<p align="center"><sub><a href="LICENSE">Apache License 2.0</a> · Made in Brazil by Pushin</sub></p>
