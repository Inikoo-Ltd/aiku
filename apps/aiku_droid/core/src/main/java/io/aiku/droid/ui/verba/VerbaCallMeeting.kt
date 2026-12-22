package io.aiku.droid.ui.verba

import io.livekit.android.room.participant.ConnectionQuality
import io.livekit.android.room.track.VideoPreset169
import io.livekit.android.room.track.VideoQuality
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.booleanOrNull
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.doubleOrNull
import kotlinx.serialization.json.intOrNull
import kotlinx.serialization.json.jsonObject
import kotlinx.serialization.json.put
import kotlin.math.abs
import kotlin.math.hypot
import kotlin.math.min

enum class VerbaDataMode(val key: String) {
    Auto("auto"),
    Low("low"),
    Audio("audio"),
    ;

    companion object {
        fun of(key: String?): VerbaDataMode = entries.firstOrNull { it.key == key } ?: Auto
    }
}

enum class VerbaCallLayout(val key: String) {
    Grid("grid"),
    Focus("focus"),
    ;

    companion object {
        fun of(key: String?): VerbaCallLayout = if (key == Focus.key) Focus else Grid
    }
}

enum class VerbaSignal(val bars: Int) { Excellent(3), Good(2), Weak(1), Lost(0) }

object VerbaDataModes {
    fun cameraPreset(mode: VerbaDataMode, isMetered: Boolean): VideoPreset169 =
        if (mode == VerbaDataMode.Low) VideoPreset169.H360 else VerbaCallRules.cameraPreset(isMetered)

    fun cameraQuality(mode: VerbaDataMode, isMetered: Boolean): VideoQuality =
        if (mode == VerbaDataMode.Low) VideoQuality.LOW else VerbaCallRules.cameraQuality(isMetered)

    fun receivesCamera(mode: VerbaDataMode, isInBackground: Boolean): Boolean = !isInBackground && mode != VerbaDataMode.Audio

    fun allowsCamera(mode: VerbaDataMode): Boolean = mode != VerbaDataMode.Audio

    fun signalOf(quality: ConnectionQuality): VerbaSignal? = when (quality) {
        ConnectionQuality.EXCELLENT -> VerbaSignal.Excellent
        ConnectionQuality.GOOD -> VerbaSignal.Good
        ConnectionQuality.POOR -> VerbaSignal.Weak
        ConnectionQuality.LOST -> VerbaSignal.Lost
        ConnectionQuality.UNKNOWN -> null
    }
}

object VerbaCallLayouts {
    private const val PORTRAIT_PAGE = 4
    private const val LANDSCAPE_PAGE = 6
    private const val PAGED_FROM = 3

    fun perPage(isLandscape: Boolean): Int = if (isLandscape) LANDSCAPE_PAGE else PORTRAIT_PAGE

    fun pageCount(people: Int, perPage: Int): Int = if (people <= 0) 1 else (people + perPage - 1) / perPage

    fun canChooseLayout(people: Int, hasSharedScreen: Boolean): Boolean = !hasSharedScreen && people >= PAGED_FROM

    fun focusKey(keys: List<String>, localKey: String?, pinnedKey: String?, lastSpeakerKey: String?): String? =
        pinnedKey?.takeIf { it in keys }
            ?: lastSpeakerKey?.takeIf { it in keys }
            ?: keys.firstOrNull { it != localKey }
            ?: keys.firstOrNull()
}

object VerbaRecordings {
    val KEEP_AUDIO_MONTHS = listOf(0, 1, 3, 6, 12)

    fun startedBy(roomMetadata: String?): String? = runCatching {
        val recording = VerbaCallData.json.parseToJsonElement(roomMetadata ?: return null).jsonObject["recording"] as? JsonObject
        (recording?.get("by") as? JsonPrimitive)?.takeIf { it.isString }?.content?.takeIf { it.isNotBlank() }
    }.getOrNull()
}

class VerbaRateLimiter(private val perSecond: Double, private val burst: Double = perSecond) {
    private data class Bucket(var tokens: Double, var atMillis: Long)

    private val buckets = HashMap<String, Bucket>()

    fun allow(identity: String, points: Int, nowMillis: Long): Boolean {
        val bucket = buckets.getOrPut(identity) { Bucket(burst, nowMillis) }
        bucket.tokens = min(burst, bucket.tokens + (nowMillis - bucket.atMillis) / 1000.0 * perSecond)
        bucket.atMillis = nowMillis
        if (bucket.tokens < points) {
            return false
        }
        bucket.tokens -= points
        return true
    }
}

class VerbaMeetingCodes {
    private val codes = java.util.concurrent.ConcurrentHashMap.newKeySet<String>()
    private var save: (Set<String>) -> Unit = {}

    fun keepIn(saved: Set<String>, save: (Set<String>) -> Unit) {
        codes.addAll(saved)
        this.save = save
    }

    fun rememberCode(code: String) {
        if (code.isNotBlank() && codes.add(code)) {
            save(codes.toSet())
        }
    }

    fun forgetLink(link: String?) {
        if (codeOf(link)?.let(codes::remove) == true) {
            save(codes.toSet())
        }
    }

    fun rememberLink(link: String?) {
        codeOf(link)?.let(::rememberCode)
    }

    fun clear() {
        codes.clear()
        save(emptySet())
    }

    fun canEnd(meetingUrl: String?, madeByUserId: Long? = null, myId: Long? = null): Boolean {
        val code = codeOf(meetingUrl) ?: return false
        return if (madeByUserId != null) madeByUserId == myId else code in codes
    }

    companion object {
        val madeHere = VerbaMeetingCodes()

        fun codeOf(link: String?): String? = (VerbaLinks.targetOf(link?.trim()) as? VerbaLinkTarget.Meeting)?.code
    }
}

object VerbaCallData {
    val json = kotlinx.serialization.json.Json { ignoreUnknownKeys = true }

    fun colourIndex(identity: String, size: Int): Int {
        var hash = 0
        var index = 0
        while (index < identity.length) {
            val codePoint = identity.codePointAt(index)
            hash = hash * 31 + identity[index].code
            index += Character.charCount(codePoint)
        }
        return (abs(hash.toLong()) % size).toInt()
    }

    fun parse(payload: ByteArray, maxBytes: Int): JsonObject? {
        if (payload.size > maxBytes) {
            return null
        }
        return runCatching { json.parseToJsonElement(payload.decodeToString()) as? JsonObject }.getOrNull()
    }
}

data class VerbaChatLine(
    val id: Long,
    val identity: String,
    val name: String,
    val isMine: Boolean,
    val isGuest: Boolean,
    val text: String,
    val atMillis: Long,
)

object VerbaMeetingChat {
    const val TOPIC = "meeting-chat"
    const val MAX_LENGTH = 1000
    const val MAX_MESSAGES = 300
    private const val MAX_PAYLOAD_BYTES = 8192
    private const val GROUP_WINDOW_MILLIS = 5 * 60 * 1000L
    private val hiddenCharacters = Regex("[\\u0000-\\u0009\\u000b-\\u001f\\u007f-\\u009f\\u200e\\u200f\\u202a-\\u202e\\u2066-\\u2069]")
    private val tooManyBreaks = Regex("\\n{3,}")

    fun sendLimiter(): VerbaRateLimiter = VerbaRateLimiter(perSecond = 1.0, burst = 5.0)

    fun receiveLimiter(): VerbaRateLimiter = VerbaRateLimiter(perSecond = 2.0, burst = 20.0)

    fun clean(text: String): String =
        text.replace("\r\n", "\n").replace('\r', '\n').replace(hiddenCharacters, " ").replace(tooManyBreaks, "\n\n").trim()

    fun encode(text: String): ByteArray = buildJsonObject { put("m", text) }.toString().encodeToByteArray()

    fun read(payload: ByteArray): String? {
        val text = (VerbaCallData.parse(payload, MAX_PAYLOAD_BYTES)?.get("m") as? JsonPrimitive)?.takeIf { it.isString }?.content ?: return null
        if (text.length > MAX_LENGTH) {
            return null
        }
        return clean(text).ifEmpty { null }
    }

    fun isGuest(identity: String): Boolean = identity.startsWith("guest-")

    fun continuesPrevious(lines: List<VerbaChatLine>, index: Int): Boolean {
        val previous = lines.getOrNull(index - 1) ?: return false
        val line = lines.getOrNull(index) ?: return false
        return previous.identity == line.identity && line.atMillis - previous.atMillis < GROUP_WINDOW_MILLIS
    }

    fun added(lines: List<VerbaChatLine>, line: VerbaChatLine): List<VerbaChatLine> = (lines + line).takeLast(MAX_MESSAGES)
}

sealed interface VerbaMark {
    val screen: String

    data class Pointer(override val screen: String, val x: Float, val y: Float) : VerbaMark
    data class PointerGone(override val screen: String) : VerbaMark
    data class Stroke(override val screen: String, val key: Int, val points: List<Float>, val isLast: Boolean) : VerbaMark
    data class Clear(override val screen: String) : VerbaMark
    data class DrawingOff(override val screen: String, val isOff: Boolean) : VerbaMark
}

object VerbaMarks {
    const val TOPIC = "marks"
    const val STROKE_BATCH_MILLIS = 50L
    const val STROKE_BATCH_VALUES = 120
    const val MIN_STEP = 0.002f
    private const val MAX_PAYLOAD_BYTES = 2048
    private const val MAX_BATCH_POINTS = 64
    private const val MAX_SCREEN_LENGTH = 128

    fun limiter(): VerbaRateLimiter = VerbaRateLimiter(perSecond = 150.0)

    fun pointsIn(mark: VerbaMark): Int = if (mark is VerbaMark.Stroke) maxOf(1, mark.points.size / 2) else 1

    fun isStep(previous: Pair<Float, Float>?, x: Float, y: Float): Boolean =
        previous == null || hypot(x - previous.first, y - previous.second) >= MIN_STEP

    fun read(payload: ByteArray): VerbaMark? {
        val raw = VerbaCallData.parse(payload, MAX_PAYLOAD_BYTES) ?: return null
        val screen = (raw["s"] as? JsonPrimitive)?.takeIf { it.isString }?.content?.takeIf { it.length <= MAX_SCREEN_LENGTH } ?: return null
        return when ((raw["t"] as? JsonPrimitive)?.content) {
            "p" -> {
                val x = unit(raw["x"]) ?: return null
                val y = unit(raw["y"]) ?: return null
                VerbaMark.Pointer(screen, x, y)
            }
            "h" -> VerbaMark.PointerGone(screen)
            "c" -> VerbaMark.Clear(screen)
            "o" -> VerbaMark.DrawingOff(screen, (raw["off"] as? JsonPrimitive)?.booleanOrNull == true)
            "d" -> {
                val key = (raw["k"] as? JsonPrimitive)?.takeIf { !it.isString }?.intOrNull ?: return null
                val values = raw["p"] as? JsonArray ?: return null
                if (values.size % 2 != 0 || values.size > MAX_BATCH_POINTS * 2) {
                    return null
                }
                val points = values.map { unit(it) ?: return null }
                VerbaMark.Stroke(screen, key, points, (raw["e"] as? JsonPrimitive)?.intOrNull == 1)
            }
            else -> null
        }
    }

    fun encode(mark: VerbaMark): ByteArray = when (mark) {
        is VerbaMark.Pointer -> buildJsonObject {
            put("t", "p")
            put("s", mark.screen)
            put("x", mark.x)
            put("y", mark.y)
        }
        is VerbaMark.PointerGone -> buildJsonObject {
            put("t", "h")
            put("s", mark.screen)
        }
        is VerbaMark.Clear -> buildJsonObject {
            put("t", "c")
            put("s", mark.screen)
        }
        is VerbaMark.DrawingOff -> buildJsonObject {
            put("t", "o")
            put("s", mark.screen)
            put("off", mark.isOff)
        }
        is VerbaMark.Stroke -> buildJsonObject {
            put("t", "d")
            put("s", mark.screen)
            put("k", mark.key)
            put("p", JsonArray(mark.points.map { JsonPrimitive(it) }))
            if (mark.isLast) {
                put("e", 1)
            }
        }
    }.toString().encodeToByteArray()

    private fun unit(value: JsonElement?): Float? {
        val number = (value as? JsonPrimitive)?.takeIf { !it.isString }?.doubleOrNull ?: return null
        return if (number.isFinite()) number.coerceIn(0.0, 1.0).toFloat() else null
    }
}

class VerbaMarkBoard {
    class Stroke(val points: MutableList<Float>, var lastAtMillis: Long, var endedAtMillis: Long?, val isLabelled: Boolean)

    class Person(val name: String, val colourIndex: Int) {
        val strokes = LinkedHashMap<Int, Stroke>()
        var pointer: Triple<Float, Float, Long>? = null
    }

    val people = LinkedHashMap<String, Person>()

    fun apply(identity: String, name: String, mark: VerbaMark, nowMillis: Long) {
        when (mark) {
            is VerbaMark.Clear -> {
                people.remove(identity)
                return
            }
            is VerbaMark.DrawingOff -> return
            else -> Unit
        }
        val person = people.getOrPut(identity) { Person(name, VerbaCallData.colourIndex(identity, COLOURS)) }
        when (mark) {
            is VerbaMark.Pointer -> person.pointer = Triple(mark.x, mark.y, nowMillis)
            is VerbaMark.PointerGone -> person.pointer = null
            is VerbaMark.Stroke -> {
                val stroke = person.strokes.getOrPut(mark.key) {
                    val hasLiveStroke = person.strokes.values.any { other -> other.endedAtMillis.let { it == null || nowMillis - it < FADE_AFTER_MILLIS } }
                    Stroke(mutableListOf(), nowMillis, null, isLabelled = !hasLiveStroke)
                }
                stroke.points.addAll(mark.points)
                stroke.lastAtMillis = nowMillis
                if (mark.isLast) {
                    stroke.endedAtMillis = nowMillis
                }
                if (mark.points.size >= 2) {
                    person.pointer = Triple(mark.points[mark.points.size - 2], mark.points[mark.points.size - 1], nowMillis)
                }
            }
        }
    }

    fun clear() = people.clear()

    fun prune(nowMillis: Long): Boolean {
        val identities = people.keys.toList()
        identities.forEach { identity ->
            val person = people[identity] ?: return@forEach
            person.strokes.entries.removeAll { (_, stroke) ->
                val end = endOf(stroke, nowMillis)
                end != null && nowMillis - end > FADE_AFTER_MILLIS + FADE_MILLIS
            }
            if (person.pointer?.let { nowMillis - it.third > POINTER_MILLIS } == true) {
                person.pointer = null
            }
            if (person.strokes.isEmpty() && person.pointer == null) {
                people.remove(identity)
            }
        }
        return people.isNotEmpty()
    }

    fun strokeAlpha(stroke: Stroke, nowMillis: Long): Float {
        val end = endOf(stroke, nowMillis) ?: return 1f
        return (1f - (nowMillis - end - FADE_AFTER_MILLIS).toFloat() / FADE_MILLIS).coerceIn(0f, 1f)
    }

    fun pointerAlpha(atMillis: Long, nowMillis: Long): Float = ((POINTER_MILLIS - (nowMillis - atMillis)).toFloat() / POINTER_FADE_MILLIS).coerceIn(0f, 1f)

    private fun endOf(stroke: Stroke, nowMillis: Long): Long? =
        stroke.endedAtMillis ?: stroke.lastAtMillis.takeIf { nowMillis - it > STALE_STROKE_MILLIS }

    companion object {
        const val COLOURS = 8
        const val FADE_AFTER_MILLIS = 3000L
        const val FADE_MILLIS = 1000L
        const val POINTER_MILLIS = 3000L
        const val POINTER_FADE_MILLIS = 500L
        const val STALE_STROKE_MILLIS = 10_000L
    }
}

enum class VerbaHostNoticeKind(val key: String) {
    Muted("muted"),
    Unmuted("unmuted"),
    Removed("removed"),
    ScreenShareStopped("screen_share_stopped"),
    ScreenShareAllowed("screen_share_allowed"),
}

data class VerbaHostNotice(val kind: VerbaHostNoticeKind, val by: String)

data class VerbaRemoval(val byName: String?)

enum class VerbaMuteState { Speaking, MutedByThemselves, MutedByHost }

data class VerbaHostActions(
    val canMute: Boolean = false,
    val canLetSpeak: Boolean = false,
    val canStopScreenShare: Boolean = false,
    val canAllowScreenShare: Boolean = false,
    val canRemove: Boolean = false,
    val canMakeHost: Boolean = false,
) {
    val isEmpty: Boolean get() = !canMute && !canLetSpeak && !canStopScreenShare && !canAllowScreenShare && !canRemove && !canMakeHost
}

enum class VerbaHostMenuItem { Mute, LetSpeak, StopScreenShare, AllowScreenShare, MakeHost, Remove }

sealed interface VerbaHostAction {
    val identity: String

    data class Mute(override val identity: String, val isMuted: Boolean = true) : VerbaHostAction
    data class Remove(override val identity: String) : VerbaHostAction
    data class ScreenShare(override val identity: String, val isAllowed: Boolean) : VerbaHostAction
    data class MakeHost(override val identity: String, val userId: Long) : VerbaHostAction
}

object VerbaHostRules {
    const val TOPIC = "host"
    const val REMOVED_REASON = "removed"
    private const val MAX_PAYLOAD_BYTES = 2048

    fun hostOf(call: VerbaCall?): Long? = call?.hostUserId?.takeIf { isMeeting(call) }

    fun isMeeting(call: VerbaCall?): Boolean = call != null && (call.conversationType == VerbaCall.TYPE_MEETING || !call.meetingUrl.isNullOrBlank())

    fun isHost(call: VerbaCall?, myId: Long): Boolean = myId > 0 && hostOf(call) == myId

    fun isHostIdentity(call: VerbaCall?, identity: String): Boolean = hostOf(call)?.toString() == identity

    fun mayManageMeeting(call: VerbaCall?, myId: Long): Boolean = !isMeeting(call) || isHost(call, myId)

    fun isRemoved(call: VerbaCall?, myId: Long): Boolean = call != null && myId > 0 && myId in call.removedUserIds

    fun isRemovedFromMeeting(call: VerbaCall?, myId: Long, isParticipantRemoved: Boolean): Boolean = isParticipantRemoved && isMeeting(call) && isRemoved(call, myId)

    fun isJoinRefusedAsRemoved(reason: String?): Boolean = reason == REMOVED_REASON

    fun isMicBlocked(call: VerbaCall?, identity: String): Boolean =
        identity.isNotBlank() && isMeeting(call) && identity in call?.micBlockedIdentities.orEmpty()

    fun muteStateOf(call: VerbaCall?, person: VerbaCallTile): VerbaMuteState = when {
        isMicBlocked(call, person.identity) -> VerbaMuteState.MutedByHost
        !person.isMicrophoneOn -> VerbaMuteState.MutedByThemselves
        else -> VerbaMuteState.Speaking
    }

    fun mayTurnMicrophoneOn(call: VerbaCall?, myIdentity: String): Boolean = !isMicBlocked(call, myIdentity)

    fun othersOf(call: VerbaCall?, people: List<VerbaCallTile>): List<VerbaCallTile> =
        people.filter { !it.isLocal && it.identity.isNotBlank() && !isHostIdentity(call, it.identity) }

    fun canMuteAll(call: VerbaCall?, myId: Long, people: List<VerbaCallTile>): Boolean = isHost(call, myId) && othersOf(call, people).isNotEmpty()

    fun isEveryoneHostMuted(call: VerbaCall?, people: List<VerbaCallTile>): Boolean =
        othersOf(call, people).let { others -> others.isNotEmpty() && others.all { isMicBlocked(call, it.identity) } }

    fun muteAllMutes(call: VerbaCall?, people: List<VerbaCallTile>): Boolean = !isEveryoneHostMuted(call, people)

    fun actionsFor(call: VerbaCall?, myId: Long, person: VerbaCallTile): VerbaHostActions {
        if (!isHost(call, myId) || person.isLocal || person.identity.isBlank() || isHostIdentity(call, person.identity)) {
            return VerbaHostActions()
        }
        val isShareBlocked = person.identity in call?.screenShareBlockedIdentities.orEmpty()
        val isMicBlocked = isMicBlocked(call, person.identity)
        return VerbaHostActions(
            canMute = !isMicBlocked,
            canLetSpeak = isMicBlocked,
            canStopScreenShare = person.isSharingScreen && !isShareBlocked,
            canAllowScreenShare = isShareBlocked,
            canRemove = true,
            canMakeHost = !person.isGuest && person.identity.toLongOrNull() != null,
        )
    }

    fun menuOf(actions: VerbaHostActions): List<VerbaHostMenuItem> = listOfNotNull(
        VerbaHostMenuItem.Mute.takeIf { actions.canMute },
        VerbaHostMenuItem.LetSpeak.takeIf { actions.canLetSpeak },
        VerbaHostMenuItem.StopScreenShare.takeIf { actions.canStopScreenShare },
        VerbaHostMenuItem.AllowScreenShare.takeIf { actions.canAllowScreenShare },
        VerbaHostMenuItem.MakeHost.takeIf { actions.canMakeHost },
        VerbaHostMenuItem.Remove.takeIf { actions.canRemove },
    )

    fun menuFor(call: VerbaCall?, myId: Long, person: VerbaCallTile): List<VerbaHostMenuItem> = menuOf(actionsFor(call, myId, person))

    fun actionOf(item: VerbaHostMenuItem, identity: String): VerbaHostAction? = when (item) {
        VerbaHostMenuItem.Mute -> VerbaHostAction.Mute(identity, isMuted = true)
        VerbaHostMenuItem.LetSpeak -> VerbaHostAction.Mute(identity, isMuted = false)
        VerbaHostMenuItem.StopScreenShare -> VerbaHostAction.ScreenShare(identity, isAllowed = false)
        VerbaHostMenuItem.AllowScreenShare -> VerbaHostAction.ScreenShare(identity, isAllowed = true)
        VerbaHostMenuItem.MakeHost -> identity.toLongOrNull()?.let { VerbaHostAction.MakeHost(identity, it) }
        VerbaHostMenuItem.Remove -> VerbaHostAction.Remove(identity)
    }

    fun read(payload: ByteArray): VerbaHostNotice? {
        val data = VerbaCallData.parse(payload, MAX_PAYLOAD_BYTES) ?: return null
        val key = (data["kind"] as? JsonPrimitive)?.takeIf { it.isString }?.content ?: return null
        val kind = VerbaHostNoticeKind.entries.firstOrNull { it.key == key } ?: return null
        val by = (data["by"] as? JsonPrimitive)?.takeIf { it.isString }?.content.orEmpty()
        return VerbaHostNotice(kind, by)
    }
}
