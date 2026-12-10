package io.aiku.droid.update

import android.content.Context

fun Context.installedVersionName(): String = packageManager.getPackageInfo(packageName, 0).versionName.orEmpty()
