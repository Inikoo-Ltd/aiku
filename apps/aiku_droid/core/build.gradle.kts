import java.util.Properties

plugins {
    alias(libs.plugins.android.library)
    alias(libs.plugins.kotlin.compose)
    alias(libs.plugins.kotlin.serialization)
}

val localProperties = Properties().apply {
    rootProject.file("local.properties").takeIf { it.exists() }?.inputStream()?.use { load(it) }
}

fun localProperty(name: String, fallback: String = ""): String = localProperties.getProperty(name, fallback).trim()

fun String.asBuildConfigString(): String =
    "\"" + replace("\\", "\\\\").replace("\"", "\\\"").replace("\r", "").replace("\n", "\\n") + "\""

val developmentHostAddress: String = localProperty("aiku.devHostAddress", "10.0.2.2").let { configured ->
    if (configured != "wsl") {
        configured
    } else {
        providers.exec { commandLine("wsl.exe", "hostname", "-I") }
            .standardOutput.asText.get()
            .trim()
            .split(Regex("\\s+"))
            .first()
    }
}

val developmentCaCertificate: String = localProperty("aiku.devCaCertPath")
    .takeIf { it.isNotEmpty() }
    ?.let { file(it) }
    ?.takeIf { it.isFile }
    ?.readText()
    .orEmpty()

val aikuVersionName = rootProject.extra["aikuVersionName"] as String
val aikuVersionCode = rootProject.extra["aikuVersionCode"] as Int

android {
    namespace = "io.aiku.droid"
    compileSdk = 37

    defaultConfig {
        minSdk = 26

        buildConfigField("String", "AIKU_APP_KEY", localProperty("aiku.appKey").asBuildConfigString())
        buildConfigField("String", "SENTRY_DSN", localProperty("aiku.sentryDsn").asBuildConfigString())
        buildConfigField("String", "VERSION_NAME", aikuVersionName.asBuildConfigString())
        buildConfigField("int", "VERSION_CODE", aikuVersionCode.toString())
    }

    buildTypes {
        debug {
            buildConfigField("String", "AIKU_API_BASE_URL", localProperty("aiku.apiBaseUrl", "https://app.aiku.test").asBuildConfigString())
            buildConfigField("String", "DEVELOPMENT_HOST_ADDRESS", developmentHostAddress.asBuildConfigString())
            buildConfigField("String", "DEVELOPMENT_CA_CERTIFICATE", developmentCaCertificate.asBuildConfigString())
        }
        release {
            buildConfigField("String", "AIKU_API_BASE_URL", "https://app.aiku.io".asBuildConfigString())
            buildConfigField("String", "DEVELOPMENT_HOST_ADDRESS", "".asBuildConfigString())
            buildConfigField("String", "DEVELOPMENT_CA_CERTIFICATE", "".asBuildConfigString())
        }
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    buildFeatures {
        compose = true
        buildConfig = true
    }
}

dependencies {
    api(libs.androidx.core.ktx)
    api(libs.androidx.activity.compose)
    api(platform(libs.androidx.compose.bom))
    api(libs.androidx.compose.material3)
    implementation(libs.androidx.compose.ui.tooling.preview)
    api(libs.androidx.lifecycle.viewmodel.compose)
    api(libs.androidx.lifecycle.runtime.compose)
    api(libs.androidx.navigation.compose)
    implementation(libs.okhttp)
    implementation(libs.okhttp.tls)
    api(libs.kotlinx.serialization.json)
    implementation(libs.androidx.camera.core)
    implementation(libs.androidx.camera.camera2)
    implementation(libs.androidx.camera.lifecycle)
    implementation(libs.androidx.camera.view)
    implementation(libs.androidx.camera.mlkit.vision)
    implementation(libs.mlkit.barcode.scanning)
    implementation(libs.zxing.core)
    implementation(libs.sentry.android)
    implementation(platform(libs.firebase.bom))
    implementation(libs.firebase.messaging)
    implementation(libs.androidx.work.runtime.ktx)
    implementation(libs.livekit.android)
    implementation(libs.livekit.android.camerax)
    implementation(libs.livekit.android.track.processors)
    debugImplementation(libs.androidx.compose.ui.tooling)

    testImplementation(libs.junit)
    testImplementation(libs.kotlinx.coroutines.test)
}
