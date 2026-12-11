package io.aiku.droid

import android.app.Activity
import android.content.Context
import android.os.Build
import android.os.SystemClock
import android.provider.Settings
import io.aiku.droid.data.api.AikuHttpClient
import io.aiku.droid.data.api.AppVersionApi
import io.aiku.droid.data.api.AuthApi
import io.aiku.droid.data.api.InboxApi
import io.aiku.droid.data.api.OfflineOperationsApi
import io.aiku.droid.data.api.OkHttpAppVersionApi
import io.aiku.droid.data.api.OkHttpInboxApi
import io.aiku.droid.data.api.OkHttpMobileApi
import io.aiku.droid.data.api.OkHttpOfflineOperationsApi
import io.aiku.droid.data.api.OkHttpPushTokenApi
import io.aiku.droid.data.api.SupportApi
import io.aiku.droid.data.api.SupportReferenceInterceptor
import io.aiku.droid.data.cache.ScreenCache
import io.aiku.droid.data.cache.ScreenCacheInterceptor
import io.aiku.droid.data.cache.SqliteScreenCacheStore
import io.aiku.droid.data.images.ImageSource
import io.aiku.droid.data.images.RemoteImages
import io.aiku.droid.data.live.LiveUpdates
import io.aiku.droid.data.offline.DeviceOfflineWork
import io.aiku.droid.data.offline.DownloadPrefetcher
import io.aiku.droid.data.offline.NetworkConnectivity
import io.aiku.droid.data.offline.OfflineDevice
import io.aiku.droid.data.offline.OfflineDownloadInterceptor
import io.aiku.droid.data.offline.OfflineDownloads
import io.aiku.droid.data.offline.OfflineHeadersInterceptor
import io.aiku.droid.data.offline.OfflineQueue
import io.aiku.droid.data.offline.OfflineSyncApi
import io.aiku.droid.data.offline.OfflineSyncEngine
import io.aiku.droid.data.offline.OfflineWork
import io.aiku.droid.data.offline.OkHttpOfflineSyncApi
import io.aiku.droid.data.offline.ServerClock
import io.aiku.droid.data.offline.SqliteOfflineStore
import io.aiku.droid.data.offline.WorkManagerSyncScheduler
import io.aiku.droid.data.session.DeviceRecentSearches
import io.aiku.droid.data.session.DeviceSessionRepository
import io.aiku.droid.data.session.DeviceWarehouseCache
import io.aiku.droid.data.session.KeystoreCipher
import io.aiku.droid.data.session.RecentSearches
import io.aiku.droid.data.session.SessionRepository
import io.aiku.droid.data.session.WarehouseCache
import io.aiku.droid.data.settings.AccountLanguageSync
import io.aiku.droid.data.settings.AppLanguageSettings
import io.aiku.droid.data.settings.DeviceAppLocales
import io.aiku.droid.data.settings.DeviceSettings
import io.aiku.droid.data.settings.PreferencesPendingLanguage
import io.aiku.droid.push.FirebasePushTokenSource
import io.aiku.droid.push.NotificationPrompt
import io.aiku.droid.push.OfflineNotices
import io.aiku.droid.push.OfflineOpenRequests
import io.aiku.droid.push.PushInbox
import io.aiku.droid.push.PushRegistration
import io.aiku.droid.push.WorkNotifications
import io.aiku.droid.ui.scan.DeviceScanSignals
import io.aiku.droid.ui.scan.ScanController
import io.aiku.droid.update.AppVersionGate
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.launch
import okhttp3.OkHttpClient

data class AppIdentity(
    val code: String,
    val versionName: String,
    val versionCode: Int,
    val apiBaseUrl: String,
    val appKey: String,
    val developmentHostAddress: String,
    val developmentCaCertificate: String,
    val launchActivity: Class<out Activity>,
)

private const val MAX_DEVICE_NAME_LENGTH = 100

fun deviceNameFor(appCode: String, manufacturer: String = Build.MANUFACTURER.orEmpty(), model: String = Build.MODEL.orEmpty()): String {
    val phone = listOf(manufacturer, model).filter { it.isNotBlank() }.joinToString(" ")
    val app = appCode.replaceFirstChar { it.uppercase() }
    return listOf(phone, app).filter { it.isNotBlank() }.joinToString(" · ").take(MAX_DEVICE_NAME_LENGTH)
}

interface AikuApplication {
    val coreContainer: CoreContainer
}

open class CoreContainer(context: Context, val identity: AppIdentity) {

    val language = AppLanguageSettings(DeviceAppLocales.store(context))

    private val offlinePreferences = context.getSharedPreferences(OFFLINE_PREFERENCES, Context.MODE_PRIVATE)

    private val offlineDevice = OfflineDevice(offlinePreferences)

    private val serverClock = ServerClock(
        preferences = offlinePreferences,
        elapsedRealtime = SystemClock::elapsedRealtime,
        bootCount = { Settings.Global.getInt(context.contentResolver, Settings.Global.BOOT_COUNT, -1).takeIf { it >= 0 } },
    )

    private val appHeaders: Map<String, String> = mapOf(
        "X-Aiku-App" to identity.code,
        "X-Aiku-Os" to "Android ${Build.VERSION.RELEASE.orEmpty()}".trim(),
    )

    val httpClient: OkHttpClient = AikuHttpClient.create(
        apiBaseUrl = identity.apiBaseUrl,
        appKey = identity.appKey,
        developmentHostAddress = identity.developmentHostAddress,
        developmentCaCertificate = identity.developmentCaCertificate,
        acceptLanguage = { language.acceptLanguage },
        appHeaders = appHeaders,
    )
        .newBuilder()
        .addInterceptor(SupportReferenceInterceptor())
        .addInterceptor(ScreenCacheInterceptor(cache = { screenCache }))
        .addInterceptor(OfflineDownloadInterceptor(downloads = { offlineDownloads }, prefetcher = { offlinePrefetcher }))
        .addInterceptor(
            OfflineHeadersInterceptor(
                deviceId = { offlineDevice.deviceId },
                appVersion = OfflineHeadersInterceptor.appVersionOf(identity.versionName, identity.versionCode),
                clock = serverClock,
            ),
        )
        .build()

    val mobileApi = OkHttpMobileApi(httpClient, identity.apiBaseUrl)

    val authApi: AuthApi = mobileApi

    val supportApi: SupportApi = mobileApi

    val inboxApi: InboxApi = OkHttpInboxApi(mobileApi)

    val offlineOperationsApi: OfflineOperationsApi = OkHttpOfflineOperationsApi(mobileApi)

    val offlineWork: OfflineWork by lazy { deviceOfflineWork }

    val images: ImageSource = RemoteImages(httpClient, identity.apiBaseUrl)

    private val sessionCipher = KeystoreCipher(SESSION_KEY_ALIAS)

    val sessions: SessionRepository = DeviceSessionRepository(
        preferences = context.getSharedPreferences(SESSION_PREFERENCES, Context.MODE_PRIVATE),
        cipher = sessionCipher,
    )

    val warehouseCache: WarehouseCache = DeviceWarehouseCache(
        preferences = context.getSharedPreferences(PERMISSIONS_PREFERENCES, Context.MODE_PRIVATE),
        cipher = sessionCipher,
    )

    val recentSearches: RecentSearches = DeviceRecentSearches(
        preferences = context.getSharedPreferences(RECENT_SEARCHES_PREFERENCES, Context.MODE_PRIVATE),
        cipher = sessionCipher,
    )

    val screenCache = ScreenCache(
        store = SqliteScreenCacheStore(context.applicationContext),
        cipher = sessionCipher,
        sessions = sessions,
    )

    val settings = DeviceSettings(context.getSharedPreferences(SETTINGS_PREFERENCES, Context.MODE_PRIVATE))

    val scans = ScanController(preferences = settings.scanPreferences, signals = DeviceScanSignals(context.applicationContext))

    val deviceName: String = deviceNameFor(identity.code)

    protected val applicationScope = CoroutineScope(SupervisorJob() + Dispatchers.Main.immediate)

    val liveUpdates = LiveUpdates(
        client = AikuHttpClient.create(
            apiBaseUrl = identity.apiBaseUrl,
            appKey = identity.appKey,
            developmentHostAddress = identity.developmentHostAddress,
            developmentCaCertificate = identity.developmentCaCertificate,
            acceptLanguage = { language.acceptLanguage },
            appHeaders = appHeaders,
        ),
        api = mobileApi,
        sessions = sessions,
        scope = applicationScope,
        clientName = LIVE_CLIENT_NAME,
        clientVersion = identity.versionName,
    )

    private val pushTokens = FirebasePushTokenSource(context.applicationContext)

    val workNotifications = WorkNotifications(context.applicationContext, identity.launchActivity)

    val pushRegistration = PushRegistration(
        api = OkHttpPushTokenApi(mobileApi),
        tokens = pushTokens,
        sessions = sessions,
        shown = workNotifications,
        appVersion = identity.versionName,
        scope = applicationScope,
    )

    val pushInbox = PushInbox(inboxApi, sessions, applicationScope)

    val notificationPrompt = NotificationPrompt(context.getSharedPreferences(PUSH_PREFERENCES, Context.MODE_PRIVATE), pushTokens)

    private val appVersionApi: AppVersionApi = OkHttpAppVersionApi(mobileApi)

    val appVersions = AppVersionGate(
        api = appVersionApi,
        installedVersionCode = identity.versionCode,
        preferences = context.getSharedPreferences(UPDATE_PREFERENCES, Context.MODE_PRIVATE),
        scope = applicationScope,
        clock = SystemClock::elapsedRealtime,
    )

    val accountLanguage = AccountLanguageSync(
        settings = language,
        api = authApi,
        sessions = sessions,
        pending = PreferencesPendingLanguage(context.getSharedPreferences(ACCOUNT_LANGUAGE_PREFERENCES, Context.MODE_PRIVATE)),
        scope = applicationScope,
    )

    private val offlineCipher = KeystoreCipher(OFFLINE_KEY_ALIAS)

    private val offlineStore = SqliteOfflineStore(context.applicationContext)

    private val offlineDownloads: OfflineDownloads = OfflineDownloads(store = offlineStore, cipher = offlineCipher, sessions = sessions)

    private val offlineSyncApi: OfflineSyncApi = OkHttpOfflineSyncApi(client = { httpClient }, baseUrl = identity.apiBaseUrl)

    private val offlinePrefetcher: DownloadPrefetcher = DownloadPrefetcher(api = offlineSyncApi, downloads = offlineDownloads, scope = applicationScope)

    private val connectivity = NetworkConnectivity(context.applicationContext)

    private val offlineQueue = OfflineQueue(store = offlineStore, cipher = offlineCipher)

    val offlineOpenRequests = OfflineOpenRequests()

    val deviceOfflineWork = DeviceOfflineWork(
        actions = offlineQueue,
        downloads = offlineDownloads,
        engine = OfflineSyncEngine(queue = offlineQueue, device = offlineDevice, api = offlineSyncApi, sessions = sessions),
        api = offlineSyncApi,
        device = offlineDevice,
        sessions = sessions,
        clock = serverClock,
        scheduler = WorkManagerSyncScheduler(context.applicationContext),
        isOnline = connectivity.isOnline,
        scope = applicationScope,
        notices = OfflineNotices(context.applicationContext, workNotifications),
    )

    init {
        connectivity.start()
        offlineDownloads.start(applicationScope)
        deviceOfflineWork.start()
        if (sessions.session.value == null) {
            warehouseCache.clear()
            recentSearches.clear()
        }
        accountLanguage.start()
        screenCache.start(applicationScope)
        liveUpdates.start()
    }

    fun endSession() {
        sessions.end()
    }

    fun signOut() {
        val session = sessions.session.value ?: return
        sessions.end()
        applicationScope.launch {
            pushRegistration.unregister(session.token)
            authApi.logout(session.token)
        }
    }

    fun startPush() {
        if (!pushTokens.isAvailable) {
            return
        }
        workNotifications.createChannel()
        pushRegistration.start()
    }

    private companion object {
        const val SESSION_PREFERENCES = "aiku_session"
        const val SETTINGS_PREFERENCES = "aiku_settings"
        const val PERMISSIONS_PREFERENCES = "aiku_permissions"
        const val PUSH_PREFERENCES = "aiku_push"
        const val RECENT_SEARCHES_PREFERENCES = "aiku_recent_searches"
        const val UPDATE_PREFERENCES = "aiku_updates"
        const val ACCOUNT_LANGUAGE_PREFERENCES = "aiku_account_language"
        const val SESSION_KEY_ALIAS = "aiku_session_key"
        const val OFFLINE_PREFERENCES = "aiku_offline"
        const val OFFLINE_KEY_ALIAS = "aiku_offline_key"
        const val LIVE_CLIENT_NAME = "aiku-droid"
    }
}
