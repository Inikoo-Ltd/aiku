package io.aiku.droid.update

import android.content.Context
import android.content.pm.ApplicationInfo
import androidx.core.content.pm.PackageInfoCompat

fun Context.installedVersionName(): String = packageManager.getPackageInfo(packageName, 0).versionName.orEmpty()

fun Context.installedVersionCode(): Int = PackageInfoCompat.getLongVersionCode(packageManager.getPackageInfo(packageName, 0)).toInt()

fun Context.isDebugBuild(): Boolean = (applicationInfo.flags and ApplicationInfo.FLAG_DEBUGGABLE) != 0
