import com.android.build.api.dsl.ApplicationExtension
import com.google.firebase.appdistribution.gradle.AppDistributionExtension
import groovy.json.JsonOutput
import java.net.URI
import java.net.URLEncoder
import java.net.http.HttpClient
import java.net.http.HttpRequest
import java.net.http.HttpResponse
import java.time.Duration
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

val sentryAuthToken: String = localProperty("aiku.sentryAuthToken")

fun postToSentry(url: String, body: Map<String, Any>) {
    val timeout = Duration.ofSeconds(15)
    val request = HttpRequest.newBuilder(URI(url))
        .timeout(timeout)
        .header("Authorization", "Bearer $sentryAuthToken")
        .header("Content-Type", "application/json")
        .POST(HttpRequest.BodyPublishers.ofString(JsonOutput.toJson(body)))
        .build()
    val response = HttpClient.newBuilder().connectTimeout(timeout).build().send(request, HttpResponse.BodyHandlers.ofString())
    check(response.statusCode() in 200..299) { "HTTP ${response.statusCode()} ${response.body().take(300)}" }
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

        val applicationExtension = extensions.getByType(ApplicationExtension::class.java)
        val uploadTasks = tasks.named { it == "appDistributionUploadRelease" }
        val sentryDeployRelease = tasks.register("sentryDeployRelease") {
            group = "publishing"
            description = "Records a deploy of this app's release version in Sentry."
            mustRunAfter(uploadTasks)
            onlyIf { uploadTasks.none { gradle.taskGraph.hasTask(it) && !(it.state.executed && it.state.failure == null) } }
            doLast {
                val release = "${applicationExtension.defaultConfig.applicationId}@$aikuVersionName+$aikuVersionCode"
                if (sentryAuthToken.isEmpty()) {
                    logger.warn("local.properties has no aiku.sentryAuthToken: no Sentry deploy recorded for $release.")
                    return@doLast
                }
                val releasesUrl = "https://sentry.io/api/0/organizations/inikoo-ltd/releases/"
                val encodedRelease = URLEncoder.encode(release, "UTF-8").replace("+", "%20")
                val failures = listOf(
                    releasesUrl to mapOf("version" to release, "projects" to listOf("aiku-droid")),
                    "$releasesUrl$encodedRelease/deploys/" to mapOf("environment" to "release"),
                ).mapNotNull { (url, body) -> runCatching { postToSentry(url, body) }.exceptionOrNull() }
                if (failures.isEmpty()) {
                    logger.lifecycle("Sentry deploy recorded for $release.")
                } else {
                    val reasons = failures.joinToString("; ").replace(sentryAuthToken, "***")
                    logger.warn("Sentry deploy of $release may not be recorded: $reasons")
                }
            }
        }
        uploadTasks.configureEach { finalizedBy(sentryDeployRelease) }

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
