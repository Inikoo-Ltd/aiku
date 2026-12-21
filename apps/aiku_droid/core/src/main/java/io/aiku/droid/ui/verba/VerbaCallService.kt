package io.aiku.droid.ui.verba

import android.app.Notification
import android.app.PendingIntent
import android.app.Service
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.os.IBinder
import android.util.Log
import androidx.core.app.NotificationCompat
import androidx.core.app.Person
import androidx.core.app.ServiceCompat
import androidx.core.content.ContextCompat
import io.aiku.droid.MainActivity
import io.aiku.droid.R
import io.aiku.droid.push.PushData
import io.aiku.droid.push.VERBA_ONGOING_CALL_CHANNEL_ID
import io.aiku.droid.push.VerbaNotifications
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.Job
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.cancel
import kotlinx.coroutines.flow.collectLatest
import kotlinx.coroutines.flow.distinctUntilChanged
import kotlinx.coroutines.flow.map
import kotlinx.coroutines.launch

class VerbaCallService : Service() {
    private val scope = CoroutineScope(SupervisorJob() + Dispatchers.Main.immediate)
    private var watching: Job? = null

    override fun onBind(intent: Intent?): IBinder? = null

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        val engine = VerbaOngoingCall.active.value?.takeIf { VerbaCallRules.isLive(it.state.value.phase) }
        if (!promote(engine)) {
            stop()
            return START_NOT_STICKY
        }
        if (watching == null) {
            watching = scope.launch {
                VerbaOngoingCall.active.collectLatest { active ->
                    if (active == null) {
                        stop()
                        return@collectLatest
                    }
                    active.state
                        .map { NotificationKey(it.phase, it.connectedAtMillis) }
                        .distinctUntilChanged()
                        .collect { key -> if (VerbaCallRules.isLive(key.phase)) promote(active) else stop() }
                }
            }
        }
        return START_NOT_STICKY
    }

    override fun onDestroy() {
        scope.cancel()
        super.onDestroy()
    }

    private fun promote(engine: VerbaCallEngine?): Boolean {
        VerbaNotifications(this).createChannels()
        val state = engine?.state?.value
        val types = VerbaCallRules.serviceTypes(isCameraOn = state?.isCameraOn == true, hasCameraPermission = VerbaCallEngine.hasCamera(this))
        return try {
            ServiceCompat.startForeground(this, NOTIFICATION_ID, notificationOf(engine), types)
            engine != null
        } catch (exception: RuntimeException) {
            Log.w(TAG, "The call could not keep running in the background", exception)
            false
        }
    }

    private fun stop() {
        watching?.cancel()
        watching = null
        ServiceCompat.stopForeground(this, ServiceCompat.STOP_FOREGROUND_REMOVE)
        stopSelf()
    }

    private fun notificationOf(engine: VerbaCallEngine?): Notification {
        val title = engine?.title?.ifBlank { null } ?: getString(R.string.verba_push_channel_calls)
        val builder = NotificationCompat.Builder(this, VERBA_ONGOING_CALL_CHANNEL_ID)
            .setSmallIcon(R.drawable.ic_ui_phone)
            .setContentTitle(title)
            .setContentText(getString(R.string.verba_call_tap_to_return))
            .setCategory(NotificationCompat.CATEGORY_CALL)
            .setOngoing(true)
            .setOnlyAlertOnce(true)
            .setSilent(true)
        if (engine == null) {
            return builder.build()
        }
        val connectedAt = engine.state.value.connectedAtMillis
        if (connectedAt != null) {
            builder.setUsesChronometer(true).setWhen(connectedAt).setShowWhen(true)
        }
        val caller = Person.Builder().setName(title).setImportant(true).build()
        return builder
            .setContentIntent(returnIntent(engine))
            .setStyle(NotificationCompat.CallStyle.forOngoingCall(caller, hangUpIntent()))
            .build()
    }

    private fun returnIntent(engine: VerbaCallEngine): PendingIntent {
        val intent = Intent(this, MainActivity::class.java).apply {
            flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_SINGLE_TOP
            putExtra(PushData.TYPE, PushData.TYPE_VERBA_CALL)
            putExtra(PushData.CALL, engine.callUlid)
            putExtra(PushData.CONVERSATION, engine.conversationUlid)
            putExtra(PushData.TITLE, engine.title)
            putExtra(PushData.IS_VIDEO, if (engine.state.value.isVideo) "1" else "0")
            putExtra(PushData.IS_MEETING, if (engine.isMeeting) "1" else "0")
            putExtra(PushData.VERBA_ACTION, PushData.ACTION_RETURN)
        }
        return PendingIntent.getActivity(this, engine.callUlid.hashCode(), intent, PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT)
    }

    private fun hangUpIntent(): PendingIntent = PendingIntent.getBroadcast(
        this,
        NOTIFICATION_ID,
        Intent(this, VerbaCallHangUpReceiver::class.java),
        PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT,
    )

    private data class NotificationKey(val phase: VerbaCallPhase, val connectedAtMillis: Long?)

    companion object {
        private const val TAG = "VerbaCallService"
        private const val NOTIFICATION_ID = 8

        fun start(context: Context) {
            try {
                ContextCompat.startForegroundService(context, Intent(context, VerbaCallService::class.java))
            } catch (exception: RuntimeException) {
                Log.w(TAG, "The call service could not start", exception)
            }
        }

        fun refresh(context: Context) {
            if (VerbaOngoingCall.active.value != null) {
                start(context)
            }
        }
    }
}

class VerbaCallHangUpReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        VerbaOngoingCall.active.value?.hangUp()
    }
}
