package io.aiku.droid

import io.aiku.pika.BuildConfig

class AikuDroidApplication : AikuApp() {

    val container: AppContainer
        get() = coreContainer as AppContainer

    override val sentryDsn: String = BuildConfig.SENTRY_DSN

    override val buildType: String = BuildConfig.BUILD_TYPE

    override fun createContainer(): CoreContainer = AppContainer(this)
}
