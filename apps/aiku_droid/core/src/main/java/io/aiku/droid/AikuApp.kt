package io.aiku.droid

import android.content.Context
import android.content.pm.PackageManager

enum class AikuApp(val key: String, val packageName: String, val webPath: String) {
    Pika("pika", "io.aiku.pika", "/"),

    Hiru("hiru", "io.aiku.hiru", "/"),

    Verba("verba", "io.aiku.verba", "/vx"),
    ;

    val hasWarehouseWork: Boolean get() = this == Pika

    val hasClocking: Boolean get() = this == Hiru

    val hasVerba: Boolean get() = this == Verba

    companion object {
        private const val MANIFEST_KEY = "io.aiku.app"

        fun ofKey(key: String?): AikuApp? = entries.firstOrNull { it.key == key }

        fun of(context: Context): AikuApp {
            val key = runCatching {
                context.packageManager
                    .getApplicationInfo(context.packageName, PackageManager.GET_META_DATA)
                    .metaData
                    ?.getString(MANIFEST_KEY)
            }.getOrNull()
            return ofKey(key) ?: Pika
        }
    }
}
