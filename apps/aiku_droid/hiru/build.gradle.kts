plugins {
    alias(libs.plugins.android.application)
}

// Hiru: Clocking and HR: clock in and out, timesheets, leave, overtime, adjustments and the holiday calendar.
// Everything shared by the three apps (SDK levels, version, signing, Firebase) is set in the root build.gradle.kts.

android {
    namespace = "io.aiku.hiru"

    defaultConfig {
        applicationId = "io.aiku.hiru"
    }
}

dependencies {
    implementation(project(":core"))
}
