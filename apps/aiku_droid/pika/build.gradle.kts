plugins {
    alias(libs.plugins.android.application)
}

// Pika: Warehouse: goods in, goods out, inventory, locations, fulfilment, scan and the offline queue.
// Everything shared by the three apps (SDK levels, version, signing, Firebase) is set in the root build.gradle.kts.

android {
    namespace = "io.aiku.pika"

    defaultConfig {
        applicationId = "io.aiku.pika"
    }
}

dependencies {
    implementation(project(":core"))
}
