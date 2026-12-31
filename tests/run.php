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
