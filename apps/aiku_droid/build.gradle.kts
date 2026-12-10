import com.android.build.api.dsl.ApplicationExtension
import com.google.firebase.appdistribution.gradle.AppDistributionExtension
import java.util.Properties

plugins {
    alias(libs.plugins.android.application) apply false
    alias(libs.plugins.android.library) apply false
    alias(libs.plugins.kotlin.android) apply false
    alias(libs.plugins.kotlin.compose) apply false
    alias(libs.plugins.kotlin.serialization) apply false
    alias(libs.plugins.google.services) apply false
    alias(libs.plugins.firebase.appdistribution) apply false
}

// Pika, Hiru and Verba share :core, one version and one release keystore. Each app module sets only its
// name, package and icon; everything else every app needs is set here (see "Three apps" in CLAUDE.md).

val localProperties = Properties().apply {
    rootProject.file("local.properties").takeIf { it.exists() }?.inputStream()?.use { load(it) }
}

fun localProperty(name: String, fallback: String = ""): String = localProperties.getProperty(name, fallback).trim()

fun localOrGradleProperty(name: String, fallback: String): String =
    localProperty(name)
        .ifEmpty { providers.gradleProperty(name).orNull.orEmpty().trim() }
        .ifEmpty { fallback }

val aikuVersionCode: Int = localOrGradleProperty("aiku.versionCode", "1").let { configured ->
    configured.toIntOrNull()?.takeIf { it > 0 }
        ?: throw GradleException("aiku.versionCode must be a positive whole number, not \"$configured\".")
}

val aikuVersionName: String = localOrGradleProperty("aiku.versionName", "0.1.0")

extra["aikuVersionCode"] = aikuVersionCode
extra["aikuVersionName"] = aikuVersionName

val releaseSigningKeys = listOf("aiku.releaseStoreFile", "aiku.releaseStorePassword", "aiku.releaseKeyAlias", "aiku.releaseKeyPassword")

val releaseStoreFile: File? = localProperty("aiku.releaseStoreFile").takeIf { it.isNotEmpty() }?.let { file(it) }

val releaseSigningProblem: String? = releaseSigningKeys.filter { localProperty(it).isEmpty() }.let { missingKeys ->
    when {
        missingKeys.isNotEmpty() -> "local.properties has no ${missingKeys.joinToString(", ")}"
        releaseStoreFile?.isFile != true -> "aiku.releaseStoreFile in local.properties points to no file"
        else -> null
    }
}

subprojects {
    pluginManager.withPlugin("com.android.application") {
        val appKey: String = project.name
        val firebaseConfigured = listOf("google-services.json", "src/debug/google-services.json", "src/release/google-services.json")
            .any { file(it).exists() }

        extensions.configure<ApplicationExtension> {
            compileSdk = 37

            defaultConfig {
                minSdk = 26
                targetSdk = 37
                versionCode = aikuVersionCode
                versionName = aikuVersionName
                manifestPlaceholders["aikuApp"] = appKey
            }

            signingConfigs {
                if (releaseSigningProblem == null) {
                    create("release") {
                        storeFile = releaseStoreFile
                        storePassword = localProperty("aiku.releaseStorePassword")
                        keyAlias = localProperty("aiku.releaseKeyAlias")
                        keyPassword = localProperty("aiku.releaseKeyPassword")
                    }
                }
            }

            buildTypes {
                getByName("release") {
                    signingConfig = signingConfigs.findByName("release")
                }
            }

            compileOptions {
                sourceCompatibility = JavaVersion.VERSION_17
                targetCompatibility = JavaVersion.VERSION_17
            }

            bundle {
                language {
                    enableSplit = false
                }
            }
        }

        if (firebaseConfigured) {
            apply(plugin = "com.google.gms.google-services")
            apply(plugin = "com.google.firebase.appdistribution")
            extensions.configure<com.google.gms.googleservices.GoogleServicesPlugin.GoogleServicesPluginConfig> {
                missingGoogleServicesStrategy = com.google.gms.googleservices.GoogleServicesPlugin.MissingGoogleServicesStrategy.WARN
            }
            extensions.configure<ApplicationExtension> {
                buildTypes.getByName("release") {
                    extensions.configure<AppDistributionExtension> {
                        artifactType = "APK"
                        groups = localProperty("aiku.appDistributionGroups").ifEmpty { "warehouse-pilot" }
                        localProperty("aiku.appDistributionCredentials").takeIf { it.isNotEmpty() }?.let { serviceCredentialsFile = it }
                        file("release-notes.txt").takeIf { it.isFile }?.let { releaseNotesFile = it.path }
                    }
                }
            }
        }

        releaseSigningProblem?.let { problem ->
            val unsignedReleaseMessage = "Release signing is off ($problem): the release APK is unsigned, so it cannot be installed or sent to App Distribution. See Release in CLAUDE.md."
            tasks.named { it == "assembleRelease" }.configureEach {
                doLast { logger.warn(unsignedReleaseMessage) }
            }
            tasks.named { it == "appDistributionUploadRelease" }.configureEach {
                doFirst { throw GradleException(unsignedReleaseMessage) }
            }
        }
    }
}
