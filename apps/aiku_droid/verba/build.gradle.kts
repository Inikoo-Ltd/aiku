plugins {
    alias(libs.plugins.android.application)
}

// Verba: Staff chat: Verbs, V·Ops, V·Desks, activity and calls.
// Everything shared by the three apps (SDK levels, version, signing, Firebase) is set in the root build.gradle.kts.

android {
    namespace = "io.aiku.verba"

    defaultConfig {
        applicationId = "io.aiku.verba"
    }
}

dependencies {
    implementation(project(":core"))
}
