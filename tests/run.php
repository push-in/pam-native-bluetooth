<?php

declare(strict_types=1);

$root = dirname(__DIR__);
if (is_file($root.'/vendor/autoload.php')) {
    require $root.'/vendor/autoload.php';
}
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'Pam\\Native\\Bluetooth\\';
    if (str_starts_with($class, $prefix)) {
        require $root.'/src/'.substr($class, strlen($prefix)).'.php';
    }
});

use Pam\Native\Bluetooth\BluetoothEvent;
use Pam\Native\Bluetooth\BluetoothEventKind;
use Pam\Native\Bluetooth\BluetoothState;

$tests = 0;
$failures = 0;
$check = static function (string $name, bool $passed) use (&$tests, &$failures): void {
    ++$tests;
    if (!$passed) {
        ++$failures;
        fwrite(STDERR, "FAIL {$name}\n");
    }
};

$check('states are sequential', array_map(static fn ($x) => $x->value, BluetoothState::cases()) === [1, 2, 3, 4, 5]);
$check('event kinds are sequential', array_map(static fn ($x) => $x->value, BluetoothEventKind::cases()) === [1, 2, 3, 4, 5, 6, 7]);
$check('event bytes decode', (new BluetoothEvent(BluetoothEventKind::Value, valueBase64: base64_encode("\0BLE")))->bytes() === "\0BLE");

// Android permissions: what the plugin adds to every application that installs it.
$plugin = json_decode((string) file_get_contents($root.'/pam-native.plugin.json'), true, flags: JSON_THROW_ON_ERROR);
$pluginPermissions = $plugin['android']['permissions'] ?? [];
$check(
    'location is declared only in the AAR manifest, which carries its API 30 ceiling',
    !in_array('android.permission.ACCESS_FINE_LOCATION', $pluginPermissions, true)
        && !in_array('android.permission.ACCESS_COARSE_LOCATION', $pluginPermissions, true),
);

$android = 'http://schemas.android.com/apk/res/android';
$manifest = new DOMDocument();
$manifest->load($root.'/android/src/main/AndroidManifest.xml');
$declared = [];
foreach ($manifest->getElementsByTagName('uses-permission') as $element) {
    $declared[$element->getAttributeNS($android, 'name')] = $element;
}
$fine = $declared['android.permission.ACCESS_FINE_LOCATION'] ?? null;
$check(
    'ACCESS_FINE_LOCATION stops at API 30, where BLE scans still need location',
    $fine !== null && $fine->getAttributeNS($android, 'maxSdkVersion') === '30',
);
$check('no ACCESS_COARSE_LOCATION', !isset($declared['android.permission.ACCESS_COARSE_LOCATION']));
$scan = $declared['android.permission.BLUETOOTH_SCAN'] ?? null;
$check(
    'BLUETOOTH_SCAN carries neverForLocation (Android 12+ drops scan results without it or a location grant)',
    $scan !== null && $scan->getAttributeNS($android, 'usesPermissionFlags') === 'neverForLocation',
);
$check('BLUETOOTH_CONNECT has no ceiling', isset($declared['android.permission.BLUETOOTH_CONNECT'])
    && !$declared['android.permission.BLUETOOTH_CONNECT']->hasAttributeNS($android, 'maxSdkVersion'));

// UUIDs: a BLE UUID is any 128-bit number, plus the 16- and 32-bit short forms.
if (class_exists(Pam\Native\Modules\NativeModules::class)) {
    $transport = new class () implements Pam\Native\Modules\NativeModuleTransport {
        /** @var list<array{string, array<string, mixed>}> */
        public array $calls = [];
        public string $reply = '';

        public function invoke(int $requestId, string $module, string $method, string $payload, Closure $complete): void
        {
            $this->calls[] = [$method, Pam\Native\Internal\Wire::decodeMap($payload)];
            $complete(Pam\Native\ModuleResultStatus::Success, $this->reply);
        }
    };
    Pam\Native\Modules\NativeModules::useTransport($transport);
    $bluetooth = new Pam\Native\Bluetooth\Bluetooth();
    $done = static function (): void {};
    $accepted = [
        '6E400001-B5A3-F393-E0A9-E50E24DCCA9E' => '6e400001-b5a3-f393-e0a9-e50e24dcca9e', // Nordic UART Service
        '6e400002-b5a3-f393-e0a9-e50e24dcca9e' => '6e400002-b5a3-f393-e0a9-e50e24dcca9e', // its RX characteristic
        '0000180d-0000-1000-8000-00805f9b34fb' => '0000180d-0000-1000-8000-00805f9b34fb',
        '180D' => '180d',
        '0000180D' => '0000180d',
        'FEDCBA98' => 'fedcba98',
    ];
    foreach ($accepted as $uuid => $sent) {
        $transport->calls = [];
        $bluetooth->read('device', $uuid, $uuid, $done);
        $call = $transport->calls[0] ?? null;
        $check("accepts {$uuid}", $call !== null && $call[1]['service'] === $sent && $call[1]['characteristic'] === $sent);
    }
    $transport->calls = [];
    $bluetooth->scan(['6E400001-B5A3-F393-E0A9-E50E24DCCA9E', '180D'], $done);
    $check('scans for a vendor 128-bit service', ($transport->calls[0][0] ?? null) === 'scan');
    foreach (['zz', '180', '180D0', '18000D0', '{6E400001-B5A3-F393-E0A9-E50E24DCCA9E}', '6E400001B5A3F393E0A9E50E24DCCA9E', '6E400001-B5A3-F393-E0A9-E50E24DCCA9', "180D\n", ''] as $uuid) {
        try {
            $bluetooth->read('device', $uuid, '180D', $done);
            $check('refuses '.json_encode($uuid), false);
        } catch (InvalidArgumentException) {
            $check('refuses '.json_encode($uuid), true);
        }
    }

    // The same notification from iOS (CBUUID: short, upper case) and from
    // Android (java.util.UUID: 128 bits, lower case) reads the same in PHP.
    $events = static function (array $rows) use ($bluetooth, $transport): array {
        $transport->reply = Pam\Native\Internal\Wire::map(['json' => json_encode($rows, JSON_THROW_ON_ERROR)]);
        $polled = [];
        $bluetooth->poll(static function (array $value) use (&$polled): void {
            $polled = $value;
        });
        return $polled;
    };
    [$ios] = $events([['kind' => 5, 'deviceId' => 'D', 'service' => '180D', 'characteristic' => '2A37', 'valueBase64' => 'AQ==', 'message' => '']]);
    [$android] = $events([['kind' => 5, 'deviceId' => 'D', 'service' => '0000180d-0000-1000-8000-00805f9b34fb', 'characteristic' => '00002a37-0000-1000-8000-00805f9b34fb', 'valueBase64' => 'AQ==', 'message' => '']]);
    $check('iOS and Android events carry the same service', $ios->service === '0000180d-0000-1000-8000-00805f9b34fb' && $ios->service === $android->service);
    $check('iOS and Android events carry the same characteristic', $ios->characteristic === '00002a37-0000-1000-8000-00805f9b34fb' && $ios->characteristic === $android->characteristic);
    [$nordic, $short32, $other] = $events([
        ['kind' => 5, 'service' => '6E400001-B5A3-F393-E0A9-E50E24DCCA9E', 'characteristic' => '6E400003-B5A3-F393-E0A9-E50E24DCCA9E'],
        ['kind' => 5, 'service' => 'FEDCBA98', 'characteristic' => ''],
        ['kind' => 7, 'message' => 'Characteristic operation failed (133).'],
    ]);
    $check('a vendor UUID is lower-cased', $nordic->service === '6e400001-b5a3-f393-e0a9-e50e24dcca9e' && $nordic->characteristic === '6e400003-b5a3-f393-e0a9-e50e24dcca9e');
    $check('a 32-bit UUID is expanded with the base UUID', $short32->service === 'fedcba98-0000-1000-8000-00805f9b34fb' && $short32->characteristic === '');
    $check('an event without a UUID keeps empty fields', $other->service === '' && $other->message === 'Characteristic operation failed (133).');
    [$found, $value] = $events([
        ['kind' => 1, 'deviceId' => 'D', 'message' => 'Sensor', 'rssi' => -61],
        ['kind' => 5, 'deviceId' => 'D', 'service' => '180D', 'characteristic' => '2A37', 'valueBase64' => 'AQ=='],
    ]);
    $check('a scan result carries its RSSI', $found->rssi === -61 && $value->rssi === null);
    Pam\Native\Modules\NativeModules::useTransport(null);
} else {
    $check('pushinbr/pam-native is installed (run with -d auto_prepend_file=vendor/autoload.php)', false);
}
// A failed state() completes once with Unknown: the failure is the platform's
// message, not a wire map. App::onError() (PAM Native 1.7+) sees what a callback
// throws; the render after a dispatch fails here only because no app is booted.
$errors = [];
if (method_exists(Pam\Native\App::class, 'onError')) {
    Pam\Native\App::onError(static function (mixed $error) use (&$errors): void {
        if (!$error instanceof LogicException || $error->getMessage() !== 'Pam Native has not been booted.') {
            $errors[] = $error;
        }
    });
}
foreach ([
    [Pam\Native\ModuleResultStatus::Failure, 'Bluetooth is not available.', [BluetoothState::Unknown]],
    [Pam\Native\ModuleResultStatus::Success, Pam\Native\Internal\Wire::map(['state' => BluetoothState::PoweredOn->value]), [BluetoothState::PoweredOn]],
] as [$status, $payload, $expected]) {
    $answers = [];
    $request = (new Pam\Native\Bluetooth\Bluetooth())->state(static function (BluetoothState $state) use (&$answers): void {
        $answers[] = $state;
    });
    Pam\Native\Internal\Runtime::dispatchModuleResult($request, $status->value, $payload);
    $check("state() on {$status->name} completes once with {$expected[0]->name}", $answers === $expected);
}
$check('a failed state() does not reach App::onError()', $errors === []);

if ($failures === 0) {
    echo "PASS bluetooth contracts validate\n";
}
fwrite($failures === 0 ? STDOUT : STDERR, "{$tests} tests, {$failures} failures\n");
exit($failures === 0 ? 0 : 1);
