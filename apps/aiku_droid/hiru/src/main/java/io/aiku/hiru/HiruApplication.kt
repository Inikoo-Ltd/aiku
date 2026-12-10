package io.aiku.hiru

import android.content.Context
import androidx.compose.runtime.Composable
import io.aiku.droid.AikuActivity
import io.aiku.droid.AikuApp
import io.aiku.droid.AppIdentity
import io.aiku.droid.CoreContainer
import io.aiku.droid.data.api.ClockingApi
import io.aiku.droid.data.api.HrApi
import io.aiku.droid.data.session.StaffSession

fun hiruIdentity(): AppIdentity = AppIdentity(
    code = "hiru",
    versionName = BuildConfig.VERSION_NAME,
    versionCode = BuildConfig.VERSION_CODE,
    apiBaseUrl = BuildConfig.AIKU_API_BASE_URL,
    appKey = BuildConfig.AIKU_APP_KEY,
    developmentHostAddress = BuildConfig.DEVELOPMENT_HOST_ADDRESS,
    developmentCaCertificate = BuildConfig.DEVELOPMENT_CA_CERTIFICATE,
    launchActivity = HiruActivity::class.java,
)

class HiruContainer(context: Context) : CoreContainer(context, hiruIdentity()) {

    val clockingApi: ClockingApi = mobileApi

    val hrApi: HrApi = mobileApi
}

class HiruApplication : AikuApp() {

    val container: HiruContainer
        get() = coreContainer as HiruContainer

    override val sentryDsn: String = BuildConfig.SENTRY_DSN

    override val buildType: String = BuildConfig.BUILD_TYPE

    override fun createContainer(): CoreContainer = HiruContainer(this)
}

class HiruActivity : AikuActivity() {

    private val container: HiruContainer get() = (application as HiruApplication).container

    @Composable
    override fun SignedInContent(session: StaffSession) {
        HiruSignedInApp(container = container, session = session)
    }
}
