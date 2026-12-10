package io.aiku.droid

import android.app.Application
import io.sentry.Sentry
import io.sentry.android.core.SentryAndroid
import io.sentry.protocol.User
import kotlinx.coroutines.MainScope
import kotlinx.coroutines.flow.distinctUntilChanged
import kotlinx.coroutines.flow.map
import kotlinx.coroutines.launch

abstract class AikuApp : Application(), AikuApplication {

    final override lateinit var coreContainer: CoreContainer
        private set

    protected abstract val sentryDsn: String

    protected abstract val buildType: String

    protected abstract fun createContainer(): CoreContainer

    override fun onCreate() {
        super.onCreate()
        val isReportingCrashes = startCrashReporting()
        coreContainer = createContainer()
        coreContainer.startPush()
        if (isReportingCrashes) {
            reportSignedInUser()
        }
    }

    private fun startCrashReporting(): Boolean {
        if (sentryDsn.isBlank()) {
            return false
        }
        SentryAndroid.init(this) { options ->
            options.dsn = sentryDsn
            options.environment = buildType
            options.isAttachScreenshot = false
            options.isAttachViewHierarchy = false
        }
        return true
    }

    private fun reportSignedInUser() {
        MainScope().launch {
            coreContainer.sessions.session
                .map { it?.userId }
                .distinctUntilChanged()
                .collect { userId -> Sentry.setUser(userId?.let { id -> User().apply { this.id = id.toString() } }) }
        }
    }
}
