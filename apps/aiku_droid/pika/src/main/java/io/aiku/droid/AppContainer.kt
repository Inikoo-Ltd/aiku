package io.aiku.droid

import android.content.Context
import io.aiku.droid.data.api.FulfilmentInboundApi
import io.aiku.droid.data.api.FulfilmentOutboundApi
import io.aiku.droid.data.api.GoodsInApi
import io.aiku.droid.data.api.GoodsOutApi
import io.aiku.droid.data.api.InventoryApi
import io.aiku.droid.data.api.MyWorkApi
import io.aiku.droid.data.api.OkHttpFulfilmentInboundApi
import io.aiku.droid.data.api.OkHttpFulfilmentOutboundApi
import io.aiku.droid.data.api.OkHttpMyWorkApi
import io.aiku.droid.data.api.OkHttpSearchApi
import io.aiku.droid.data.api.OkHttpVerbaApi
import io.aiku.droid.data.api.OkHttpWarehouseDashboardApi
import io.aiku.droid.data.api.PickingSessionApi
import io.aiku.droid.data.api.SearchApi
import io.aiku.droid.data.api.StaffChatApi
import io.aiku.droid.data.api.VerbaApi
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.WarehouseApi
import io.aiku.droid.data.api.WarehouseDashboardApi
import io.aiku.droid.ui.goodsin.StockDeliveryHandoff
import io.aiku.droid.ui.goodsout.DeliveryNoteHandoff
import io.aiku.droid.ui.goodsout.extra.PickingSessionHandoff
import io.aiku.droid.ui.inventory.MovementReasonsMemory
import io.aiku.pika.BuildConfig

fun pikaIdentity(): AppIdentity = AppIdentity(
    code = "pika",
    versionName = BuildConfig.VERSION_NAME,
    versionCode = BuildConfig.VERSION_CODE,
    apiBaseUrl = BuildConfig.AIKU_API_BASE_URL,
    appKey = BuildConfig.AIKU_APP_KEY,
    developmentHostAddress = BuildConfig.DEVELOPMENT_HOST_ADDRESS,
    developmentCaCertificate = BuildConfig.DEVELOPMENT_CA_CERTIFICATE,
    launchActivity = MainActivity::class.java,
)

class AppContainer(context: Context) : CoreContainer(context, pikaIdentity()) {

    val warehouseApi: WarehouseApi = mobileApi

    val goodsOutApi: GoodsOutApi = mobileApi

    val pickingSessionApi: PickingSessionApi = mobileApi

    val staffChatApi: StaffChatApi = mobileApi

    val inventoryApi: InventoryApi = mobileApi

    val goodsInApi: GoodsInApi = mobileApi

    val fulfilmentInboundApi: FulfilmentInboundApi = OkHttpFulfilmentInboundApi(mobileApi)

    val fulfilmentOutboundApi: FulfilmentOutboundApi = OkHttpFulfilmentOutboundApi(mobileApi)

    val myWorkApi: MyWorkApi = OkHttpMyWorkApi(mobileApi)

    val verbaApi: VerbaApi = OkHttpVerbaApi(mobileApi)

    val verbaClient: VerbaClient by lazy { VerbaClient(verbaApi, sessions) }

    val searchApi: SearchApi = OkHttpSearchApi(mobileApi, httpClient)

    val warehouseDashboardApi: WarehouseDashboardApi = OkHttpWarehouseDashboardApi(mobileApi)

    val movementReasons = MovementReasonsMemory()

    val deliveryNoteHandoff = DeliveryNoteHandoff()

    val pickingSessionHandoff = PickingSessionHandoff()

    val stockDeliveryHandoff = StockDeliveryHandoff()
}
