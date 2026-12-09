package io.aiku.droid

import android.content.Context
import android.content.pm.PackageManager

/**
 * Which of the three staff apps this build is. :core holds the code of all three; the app module
 * (:pika, :hiru, :verba) names itself in its manifest (`io.aiku.app`), and the shell reads it here
 * to pick the bottom bar, the start screen and which modules show.
 */
enum class AikuApp(val key: String, val packageName: String, val webPath: String) {
    /** Warehouse work: goods in and out, inventory, locations, fulfilment, scan. */
    Pika("pika", "io.aiku.pika", "/"),

    /** Clocking and HR, for every staff member. */
    Hiru("hiru", "io.aiku.hiru", "/"),

    /** Staff chat: Verbs, V·Ops, V·Desks, activity and calls. */
    Verba("verba", "io.aiku.verba", "/vx"),
    ;

    val hasWarehouseWork: Boolean get() = this == Pika

    val hasClocking: Boolean get() = this == Hiru

    val hasVerba: Boolean get() = this == Verba

    companion object {
        private const val MANIFEST_KEY = "io.aiku.app"

        fun ofKey(key: String?): AikuApp? = entries.firstOrNull { it.key == key }

        /** Reads the app module's `io.aiku.app` meta-data. A build without one is Pika, the old aiku_droid. */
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
