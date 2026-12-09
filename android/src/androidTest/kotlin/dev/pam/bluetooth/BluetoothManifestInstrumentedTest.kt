package dev.pam.bluetooth

import android.Manifest
import android.content.pm.PackageInfo
import android.content.pm.PackageManager
import android.os.Build
import androidx.test.ext.junit.runners.AndroidJUnit4
import androidx.test.platform.app.InstrumentationRegistry
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertTrue
import org.junit.Assume.assumeTrue
import org.junit.Test
import org.junit.runner.RunWith

/**
 * What the device's package parser makes of the plugin's manifest, merged into this test APK the
 * way it is merged into an application.
 *
 * On Android 12+ the Bluetooth stack drops every scan result of an app whose BLUETOOTH_SCAN does
 * not carry neverForLocation, unless the app holds ACCESS_FINE_LOCATION and location is on
 * (ScanController.hasScanResultPermission in packages/modules/Bluetooth). The plugin's
 * ACCESS_FINE_LOCATION stops at API 30, so without the flag a scan finds nothing on Android 12+.
 */
@RunWith(AndroidJUnit4::class)
class BluetoothManifestInstrumentedTest {
    private val context = InstrumentationRegistry.getInstrumentation().targetContext

    private fun requested(): Map<String, Int> {
        val info: PackageInfo = if (Build.VERSION.SDK_INT >= 33) {
            context.packageManager.getPackageInfo(
                context.packageName,
                PackageManager.PackageInfoFlags.of(PackageManager.GET_PERMISSIONS.toLong()),
            )
        } else {
            @Suppress("DEPRECATION")
            context.packageManager.getPackageInfo(context.packageName, PackageManager.GET_PERMISSIONS)
        }
        val names = info.requestedPermissions.orEmpty()
        val flags = info.requestedPermissionsFlags ?: IntArray(names.size)
        return names.indices.associate { names[it] to flags[it] }
    }

    @Test
    fun scanningDisavowsLocationFromAndroid12() {
        assumeTrue(Build.VERSION.SDK_INT >= 31)
        val flags = requested()[Manifest.permission.BLUETOOTH_SCAN]
        assertNotNull("BLUETOOTH_SCAN is requested", flags)
        assertTrue(
            "BLUETOOTH_SCAN carries neverForLocation, or Android 12+ drops every scan result",
            flags!! and PackageInfo.REQUESTED_PERMISSION_NEVER_FOR_LOCATION != 0,
        )
    }

    @Test
    fun fineLocationIsRequestedOnlyWhereScanningNeedsIt() {
        assertEquals(
            "ACCESS_FINE_LOCATION is requested through API 30 only",
            Build.VERSION.SDK_INT <= 30,
            Manifest.permission.ACCESS_FINE_LOCATION in requested(),
        )
    }
}
