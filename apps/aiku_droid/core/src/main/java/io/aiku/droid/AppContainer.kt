package io.aiku.droid

import io.aiku.droid.data.live.LiveUpdates
import android.content.Context
import kotlinx.coroutines.launch
import kotlinx.coroutines.flow.map
import kotlinx.coroutines.flow.distinctUntilChanged
import io.aiku.droid.ui.verba.NoteClipboard
import io.aiku.droid.data.notes.OkHttpNotesApi
import io.aiku.droid.data.notes.NotesController
import io.aiku.droid.data.notes.DeviceNoteKeyVault
import android.os.Build
import android.os.SystemClock
import android.provider.Settings
import io.aiku.droid.data.api.AikuHttpClient
import io.aiku.droid.data.api.AppVersionApi
import io.aiku.droid.data.api.AuthApi
import io.aiku.droid.data.api.ClockingApi
import io.aiku.droid.data.api.FulfilmentInboundApi
import io.aiku.droid.data.api.FulfilmentOutboundApi
import io.aiku.droid.data.api.GoodsInApi
import io.aiku.droid.data.api.GoodsOutApi
import io.aiku.droid.data.api.HrApi
import io.aiku.droid.data.api.InboxApi
import io.aiku.droid.data.api.InventoryApi
import io.aiku.droid.data.api.MyWorkApi
import io.aiku.droid.data.api.OkHttpAppVersionApi
import io.aiku.droid.data.api.OkHttpFulfilmentInboundApi
import io.aiku.droid.data.api.OkHttpFulfilmentOutboundApi
import io.aiku.droid.data.api.OkHttpInboxApi
import io.aiku.droid.data.api.OkHttpMobileApi
import io.aiku.droid.data.api.OkHttpMyWorkApi
import io.aiku.droid.data.api.OkHttpPushTokenApi
import io.aiku.droid.data.api.OkHttpSearchApi
import io.aiku.droid.data.api.OkHttpWarehouseDashboardApi
import io.aiku.droid.data.api.PickingSessionApi
import io.aiku.droid.data.api.SearchApi
import io.aiku.droid.data.api.StaffChatApi
import io.aiku.droid.data.api.SupportApi
import io.aiku.droid.data.api.SupportReferenceInterceptor
import io.aiku.droid.data.api.WarehouseApi
import io.aiku.droid.data.api.WarehouseDashboardApi
import io.aiku.droid.data.cache.ScreenCache
import io.aiku.droid.data.cache.ScreenCacheInterceptor
import io.aiku.droid.data.cache.SqliteScreenCacheStore
import io.aiku.droid.data.images.ImageSource
import io.aiku.droid.data.images.RemoteImages
import io.aiku.droid.data.offline.DeviceOfflineWork
import io.aiku.droid.data.offline.DownloadPrefetch
import io.aiku.droid.data.offline.DownloadPrefetcher
import io.aiku.droid.data.offline.NetworkConnectivity
import io.aiku.droid.data.offline.OfflineDevice
import io.aiku.droid.data.offline.OfflineDownloadInterceptor
import io.aiku.droid.data.offline.OfflineDownloads
import io.aiku.droid.data.offline.OfflineHeadersInterceptor
import io.aiku.droid.data.offline.OfflineQueue
import io.aiku.droid.data.offline.OfflineRecordKey
import io.aiku.droid.data.offline.OfflineRecordType
import io.aiku.droid.data.offline.OfflineSyncApi
import io.aiku.droid.data.offline.OfflineSyncEngine
import io.aiku.droid.data.offline.OfflineWork
import io.aiku.droid.data.offline.OkHttpOfflineSyncApi
import io.aiku.droid.data.offline.ServerClock
import io.aiku.droid.data.offline.SqliteOfflineStore
import io.aiku.droid.data.offline.WorkManagerSyncScheduler
import io.aiku.droid.data.session.DeviceRecentSearches
import io.aiku.droid.data.session.DeviceSessionRepository
import io.aiku.droid.data.session.DeviceVerbaDraftStore
import io.aiku.droid.push.VerbaNotifications
import io.aiku.droid.ui.verba.VerbaDrafts
import io.aiku.droid.data.session.DeviceWarehouseCache
import io.aiku.droid.data.session.KeystoreCipher
import io.aiku.droid.data.session.SealedKeyCipher
import io.aiku.droid.data.cache.DeviceVerbaSavedChats
import io.aiku.droid.data.cache.NoVerbaSavedChats
import io.aiku.droid.data.cache.SqliteVerbaMessageStore
import io.aiku.droid.data.cache.VerbaSavedChats
import io.aiku.droid.data.session.RecentSearches
import io.aiku.droid.data.session.SessionRepository
import io.aiku.droid.data.session.SignInInterceptor
import io.aiku.droid.data.session.phoneIdOf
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
import io.aiku.droid.ui.goodsin.StockDeliveryHandoff
import io.aiku.droid.ui.goodsout.DeliveryNoteHandoff
import io.aiku.droid.ui.goodsout.extra.PickingSessionHandoff
import io.aiku.droid.ui.scan.DeviceScanSignals
import io.aiku.droid.ui.scan.ScanController
import io.aiku.droid.ui.verba.VerbaFront
import io.aiku.droid.ui.verba.VerbaPersonData
import io.aiku.droid.ui.verba.VerbaPhoneMemory
import io.aiku.droid.update.AppVersionGate
import io.aiku.droid.ui.navigation.AppLinkInbox
import io.aiku.droid.ui.navigation.SiblingApps
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.SupervisorJob
import okhttp3.HttpUrl.Companion.toHttpUrl

private const val MAX_DEVICE_NAME_LENGTH = 100

fun deviceNameFor(app: AikuApp, manufacturer: String = Build.MANUFACTURER.orEmpty(), model: String = Build.MODEL.orEmpty()): String {
    val phone = listOf(manufacturer, model).filter { it.isNotBlank() }.joinToString(" ")
    return listOf(phone, app.name).filter { it.isNotBlank() }.joinToString(" · ").take(MAX_DEVICE_NAME_LENGTH)
}

class AppContainer(context: Context, val app: AikuApp = AikuApp.of(context)) {

    val language = AppLanguageSettings(DeviceAppLocales.store(context))

    private val offlinePreferences = context.getSharedPreferences(OFFLINE_PREFERENCES, Context.MODE_PRIVATE)

    private val offlineDevice = OfflineDevice(offlinePreferences)

    private val serverClock = ServerClock(
        preferences = offlinePreferences,
        elapsedRealtime = SystemClock::elapsedRealtime,
        bootCount = { Settings.Global.getInt(context.contentResolver, Settings.Global.BOOT_COUNT, -1).takeIf { it >= 0 } },
    )

    private val appIdentity: Map<String, String> = mapOf(
        "X-Aiku-App" to app.key,
        "X-Aiku-Os" to "Android ${Build.VERSION.RELEASE.orEmpty()}".trim(),
    )

    private val httpClient = AikuHttpClient.create(
        apiBaseUrl = BuildConfig.AIKU_API_BASE_URL,
        appKey = BuildConfig.AIKU_APP_KEY,
        developmentHostAddress = BuildConfig.DEVELOPMENT_HOST_ADDRESS,
        developmentCaCertificate = BuildConfig.DEVELOPMENT_CA_CERTIFICATE,
        acceptLanguage = { language.acceptLanguage },
        appHeaders = appIdentity,
    )
        .newBuilder()
        .addInterceptor(SupportReferenceInterceptor())
        .addInterceptor(SignInInterceptor(phoneId = phoneIdOf(context), apiHost = BuildConfig.AIKU_API_BASE_URL.toHttpUrl().host))
        .addInterceptor(ScreenCacheInterceptor(cache = { screenCache }))
        .addInterceptor(OfflineDownloadInterceptor(downloads = { offlineDownloads }, prefetcher = { offlinePrefetcher }))
        .addInterceptor(
            OfflineHeadersInterceptor(
                deviceId = { offlineDevice.deviceId },
                appVersion = OfflineHeadersInterceptor.appVersionOf(BuildConfig.VERSION_NAME, BuildConfig.VERSION_CODE),
                clock = serverClock,
            ),
        )
        .build()

    private val mobileApi = OkHttpMobileApi(httpClient, BuildConfig.AIKU_API_BASE_URL)

    val authApi: AuthApi = mobileApi

    val warehouseApi: WarehouseApi = mobileApi

    val clockingApi: ClockingApi = mobileApi

    val hrApi: HrApi = mobileApi

    val goodsOutApi: GoodsOutApi = mobileApi

    val supportApi: SupportApi = mobileApi

    val pickingSessionApi: PickingSessionApi = mobileApi

    val staffChatApi: StaffChatApi = mobileApi

    val inventoryApi: InventoryApi = mobileApi

    val goodsInApi: GoodsInApi = mobileApi

    val fulfilmentInboundApi: FulfilmentInboundApi = OkHttpFulfilmentInboundApi(mobileApi)

    val fulfilmentOutboundApi: FulfilmentOutboundApi = OkHttpFulfilmentOutboundApi(mobileApi)

    val myWorkApi: MyWorkApi = OkHttpMyWorkApi(mobileApi)

    val inboxApi: InboxApi = OkHttpInboxApi(mobileApi)

    val verbaApi: io.aiku.droid.data.api.VerbaApi = io.aiku.droid.data.api.OkHttpVerbaApi(mobileApi)

    val verbaClient: io.aiku.droid.data.api.VerbaClient by lazy { io.aiku.droid.data.api.VerbaClient(verbaApi, sessions) }
    val searchApi: SearchApi = OkHttpSearchApi(mobileApi, httpClient)

    val warehouseDashboardApi: WarehouseDashboardApi = OkHttpWarehouseDashboardApi(mobileApi)

    val offlineOperationsApi: io.aiku.droid.data.api.OfflineOperationsApi = io.aiku.droid.data.api.OkHttpOfflineOperationsApi(mobileApi)

    val movementReasons = io.aiku.droid.ui.inventory.MovementReasonsMemory()

    val offlineWork: OfflineWork by lazy { deviceOfflineWork }

    private val remoteImages = RemoteImages(httpClient, BuildConfig.AIKU_API_BASE_URL)

    val images: ImageSource = remoteImages

    val deliveryNoteHandoff = DeliveryNoteHandoff()

    val pickingSessionHandoff = PickingSessionHandoff()

    val stockDeliveryHandoff = StockDeliveryHandoff()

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

    val deviceName: String = deviceNameFor(app)

    private val applicationScope = CoroutineScope(SupervisorJob() + Dispatchers.Main.immediate)

    val verbaDrafts = VerbaDrafts(
        store = DeviceVerbaDraftStore(
            preferences = context.getSharedPreferences(VERBA_DRAFTS_PREFERENCES, Context.MODE_PRIVATE),
            cipher = sessionCipher,
        ),
        sessions = sessions,
        scope = applicationScope,
    )

    private val deviceVerbaSavedChats: DeviceVerbaSavedChats? = if (app.hasVerba) savedChatsOf(context.applicationContext) else null

    val verbaSavedChats: VerbaSavedChats = deviceVerbaSavedChats ?: NoVerbaSavedChats

    private fun savedChatsOf(appContext: Context): DeviceVerbaSavedChats {
        val store = SqliteVerbaMessageStore(appContext)
        val keyCipher = KeystoreCipher(VERBA_MESSAGES_KEY_ALIAS)
        return DeviceVerbaSavedChats(
            store = store,
            cipher = SealedKeyCipher(
                keyCipher = keyCipher,
                readSealedKey = store::sealedKey,
                saveSealedKey = store::saveSealedKey,
                deleteKeyCipher = keyCipher::deleteKey,
            ),
            sessions = sessions,
            scope = applicationScope,
        )
    }

    val verbaNotes by lazy {
        NotesController(
            api = OkHttpNotesApi(mobileApi),
            vault = DeviceNoteKeyVault(context.applicationContext),
            token = { sessions.session.value?.token },
            onSessionExpired = sessions::end,
            scope = applicationScope,
            clock = SystemClock::elapsedRealtime,
        )
    }

    val noteClipboard by lazy { NoteClipboard(context.applicationContext, applicationScope) }

    val liveUpdates = LiveUpdates(
        client = AikuHttpClient.create(
            apiBaseUrl = BuildConfig.AIKU_API_BASE_URL,
            appKey = BuildConfig.AIKU_APP_KEY,
            developmentHostAddress = BuildConfig.DEVELOPMENT_HOST_ADDRESS,
            developmentCaCertificate = BuildConfig.DEVELOPMENT_CA_CERTIFICATE,
            acceptLanguage = { language.acceptLanguage },
            appHeaders = appIdentity,
        ),
        api = mobileApi,
        sessions = sessions,
        scope = applicationScope,
        clientName = LIVE_CLIENT_NAME,
        clientVersion = BuildConfig.VERSION_NAME,
    )

    private val pushTokens = FirebasePushTokenSource(context.applicationContext)

    val workNotifications = WorkNotifications(context.applicationContext)

    val pushRegistration = PushRegistration(
        api = OkHttpPushTokenApi(mobileApi),
        tokens = pushTokens,
        sessions = sessions,
        shown = workNotifications,
        appVersion = BuildConfig.VERSION_NAME,
        app = app.key,
        scope = applicationScope,
    )

    val pushInbox = PushInbox(inboxApi, sessions, applicationScope)

    val siblingApps = SiblingApps(context.applicationContext, BuildConfig.AIKU_API_BASE_URL)

    val appLinks = AppLinkInbox()

    val verbaFront = VerbaFront(
        dismissNotification = VerbaNotifications(context.applicationContext)::cancel,
        dismissReadNotifications = VerbaNotifications(context.applicationContext)::cancelRead,
        dismissThreadNotifications = VerbaNotifications(context.applicationContext)::cancelThread,
        keptMutedDesks = { VerbaPhoneMemory(context.applicationContext).mutedDesks },
        keepMutedDesks = { VerbaPhoneMemory(context.applicationContext).mutedDesks = it },
    )

    private val verbaPersonData = VerbaPersonData(
        context = context.applicationContext,
        sessions = sessions,
        scope = applicationScope,
        onPersonLeft = {
            workNotifications.clear()
            pushInbox.forget()
            appLinks.take()
            remoteImages.clear()
        },
    )

    val notificationPrompt = NotificationPrompt(context.getSharedPreferences(PUSH_PREFERENCES, Context.MODE_PRIVATE), pushTokens)

    private val appVersionApi: AppVersionApi = OkHttpAppVersionApi(mobileApi)

    val appVersions = AppVersionGate(
        api = appVersionApi,
        installedVersionCode = BuildConfig.VERSION_CODE,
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

    private val offlineSyncApi: OfflineSyncApi = OkHttpOfflineSyncApi(client = { httpClient }, baseUrl = BuildConfig.AIKU_API_BASE_URL)

    private val offlinePrefetcher: DownloadPrefetcher = DownloadPrefetcher(api = offlineSyncApi, downloads = offlineDownloads, scope = applicationScope)

    private val connectivity = NetworkConnectivity(context.applicationContext)

    private val offlineQueue = OfflineQueue(store = offlineStore, cipher = offlineCipher)

    val offlineOpenRequests = OfflineOpenRequests()

    fun saveDeliveryNotes(warehouseId: Long, deliveryNoteIds: List<Long>): Boolean {
        val session = sessions.session.value ?: return false
        val records = deliveryNoteIds.distinct().take(OfflineDownloadInterceptor.MAX_PREFETCHED_NOTES).map { OfflineRecordKey(OfflineRecordType.DELIVERY_NOTE, it) to warehouseId }
        return offlinePrefetcher.prefetch(DownloadPrefetch(token = session.token, userId = session.userId, records = records))
    }

    private val deviceOfflineWork = DeviceOfflineWork(
        actions = offlineQueue,
        downloads = offlineDownloads,
        engine = OfflineSyncEngine(queue = offlineQueue, device = offlineDevice, api = offlineSyncApi, sessions = sessions, runContext = Dispatchers.IO),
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
        verbaDrafts.start()
        verbaPersonData.start()
        deviceVerbaSavedChats?.start()
        if (app.hasVerba) {
            applicationScope.launch { sessions.session.map { it?.userId }.distinctUntilChanged().collect(verbaNotes::belongTo) }
        }
        accountLanguage.start()
        screenCache.start(applicationScope)
        liveUpdates.start()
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
        const val VERBA_DRAFTS_PREFERENCES = "aiku_verba_drafts"
        const val UPDATE_PREFERENCES = "aiku_updates"
        const val ACCOUNT_LANGUAGE_PREFERENCES = "aiku_account_language"
        const val SESSION_KEY_ALIAS = "aiku_session_key"
        const val OFFLINE_PREFERENCES = "aiku_offline"
        const val OFFLINE_KEY_ALIAS = "aiku_offline_key"
        const val VERBA_MESSAGES_KEY_ALIAS = "aiku_verba_messages_key"
        const val LIVE_CLIENT_NAME = "aiku-droid"
    }
}
