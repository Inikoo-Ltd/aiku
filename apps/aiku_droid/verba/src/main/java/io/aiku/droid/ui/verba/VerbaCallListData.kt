package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaAvatar
import io.aiku.droid.data.api.VerbaClient
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.JsonObject

@Serializable
data class VerbaCallPerson(val id: Long? = null, val name: String = "", val avatar: VerbaAvatar? = null, @SerialName("is_guest") val isGuest: Boolean = false)

@Serializable
data class VerbaCallRow(
    val ulid: String,
    val direction: String = "incoming",
    val who: String = "",
    @SerialName("other_user_id") val otherUserId: Long? = null,
    val avatar: VerbaAvatar? = null,
    @SerialName("started_by") val startedBy: String? = null,
    val kind: String = "voice",
    val status: String = "answered",
    @SerialName("started_at") val startedAt: String? = null,
    @SerialName("duration_seconds") val durationSeconds: Long? = null,
    @SerialName("conversation_ulid") val conversationUlid: String? = null,
    @SerialName("can_call_back") val canCallBack: Boolean = false,
    @SerialName("can_join") val canJoin: Boolean = false,
    val participants: List<VerbaCallPerson> = emptyList(),
    val summary: String? = null,
) {
    val isVideo: Boolean get() = kind != "voice"
    val isMissed: Boolean get() = status == "missed"
    val isLive: Boolean get() = status == "live"
    val isOutgoing: Boolean get() = direction == "outgoing"
}

@Serializable
data class VerbaPageMeta(@SerialName("current_page") val currentPage: Int = 1, @SerialName("last_page") val lastPage: Int = 1)

@Serializable
data class VerbaCallPage(val data: List<VerbaCallRow> = emptyList(), val meta: VerbaPageMeta = VerbaPageMeta())

@Serializable
data class VerbaLiveCall(
    val ulid: String,
    @SerialName("conversation_ulid") val conversationUlid: String? = null,
    val kind: String = "voice",
    @SerialName("conversation_name") val conversationName: String? = null,
    @SerialName("is_direct") val isDirect: Boolean = false,
    @SerialName("started_by_name") val startedByName: String? = null,
    @SerialName("elapsed_seconds") val elapsedSeconds: Long = 0,
    @SerialName("present_user_ids") val presentUserIds: List<Long> = emptyList(),
) {
    val isVideo: Boolean get() = kind != "voice"
}

@Serializable
data class VerbaLiveCalls(val data: List<VerbaLiveCall> = emptyList())

@Serializable
data class VerbaTranscriptLine(val at: Long = 0, val speaker: String = "", val text: String = "")

@Serializable
data class VerbaRecording(
    val ulid: String,
    val status: String = "",
    val title: String? = null,
    @SerialName("started_by") val startedBy: String? = null,
    @SerialName("started_at") val startedAt: String? = null,
    @SerialName("duration_seconds") val durationSeconds: Long? = null,
    val people: List<VerbaCallPerson> = emptyList(),
    val summary: JsonObject? = null,
    val transcript: List<VerbaTranscriptLine> = emptyList(),
) {
    val summaryText: String? get() = (summary?.get("summary") as? kotlinx.serialization.json.JsonPrimitive)?.content
    val decisions: List<String> get() = stringsAt("decisions")
    val actionItems: List<String> get() = stringsAt("action_items")

    private fun stringsAt(key: String): List<String> =
        (summary?.get(key) as? kotlinx.serialization.json.JsonArray)?.mapNotNull { (it as? kotlinx.serialization.json.JsonPrimitive)?.content }.orEmpty()
}

@Serializable
data class VerbaSummaryCall(val ulid: String, val title: String = "", val kind: String = "voice", @SerialName("started_at") val startedAt: String? = null)

@Serializable
data class VerbaCallSummary(val call: VerbaSummaryCall, val recordings: List<VerbaRecording> = emptyList())

enum class VerbaCallFilter { All, Missed }

suspend fun VerbaClient.calls(filter: VerbaCallFilter, page: Int = 1): GoodsOutResult<VerbaCallPage> =
    getAs("calls/items", listOfNotNull("page" to page.toString(), if (filter == VerbaCallFilter.Missed) "filter[missed]" to "1" else null))

suspend fun VerbaClient.liveCalls(): GoodsOutResult<VerbaLiveCalls> = getAs("calls/live")

suspend fun VerbaClient.markCallsSeen(): GoodsOutResult<Unit> = send("calls/seen")

suspend fun VerbaClient.callSummary(callUlid: String): GoodsOutResult<VerbaCallSummary> = getAs("calls/$callUlid/summary")

fun formatClockSeconds(seconds: Long): String = "%d:%02d".format(seconds / SECONDS_IN_MINUTE, seconds % SECONDS_IN_MINUTE)

private const val SECONDS_IN_MINUTE = 60L
