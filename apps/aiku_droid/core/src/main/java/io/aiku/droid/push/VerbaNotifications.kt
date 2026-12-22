package io.aiku.droid.push

import android.Manifest
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.media.AudioAttributes
import android.media.RingtoneManager
import android.os.Build
import android.os.Bundle
import androidx.core.app.NotificationChannelCompat
import androidx.core.app.NotificationCompat
import androidx.core.app.NotificationManagerCompat
import androidx.core.content.ContextCompat
import io.aiku.droid.AikuDroidApplication
import io.aiku.droid.MainActivity
import io.aiku.droid.R
import io.aiku.droid.ui.verba.declineCall
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.launch

const val VERBA_CHANNEL_ID = "verba"
const val VERBA_CALLS_CHANNEL_ID = "verba_calls"
const val VERBA_ONGOING_CALL_CHANNEL_ID = "verba_call_ongoing"

data class VerbaPushMessage(val data: Map<String, String>) {
    val type: String? get() = data[PushData.TYPE]
    val kind: String? get() = data[PushData.KIND]
    val title: String get() = data[PushData.TITLE].orEmpty()
    val body: String get() = data[PushData.BODY].orEmpty()
    val tag: String get() = data[PushData.TAG] ?: (data[PushData.CALL] ?: data[PushData.CONVERSATION]).orEmpty()
    val isCall: Boolean get() = type == PushData.TYPE_VERBA_CALL
}

class VerbaNotifications(private val context: Context) {

    fun createChannels() {
        val manager = NotificationManagerCompat.from(context)
        manager.createNotificationChannel(
            NotificationChannelCompat.Builder(VERBA_CHANNEL_ID, NotificationManagerCompat.IMPORTANCE_HIGH)
                .setName(context.getString(R.string.verba_push_channel_messages))
                .setDescription(context.getString(R.string.verba_push_channel_messages_description))
                .build(),
        )
        manager.createNotificationChannel(
            NotificationChannelCompat.Builder(VERBA_CALLS_CHANNEL_ID, NotificationManagerCompat.IMPORTANCE_HIGH)
                .setName(context.getString(R.string.verba_push_channel_calls))
                .setDescription(context.getString(R.string.verba_push_channel_calls_description))
                .setSound(
                    RingtoneManager.getDefaultUri(RingtoneManager.TYPE_RINGTONE),
                    AudioAttributes.Builder().setUsage(AudioAttributes.USAGE_NOTIFICATION_RINGTONE).setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION).build(),
                )
                .setVibrationEnabled(true)
                .build(),
        )
        manager.createNotificationChannel(
            NotificationChannelCompat.Builder(VERBA_ONGOING_CALL_CHANNEL_ID, NotificationManagerCompat.IMPORTANCE_LOW)
                .setName(context.getString(R.string.verba_push_channel_ongoing_call))
                .setDescription(context.getString(R.string.verba_push_channel_ongoing_call_description))
                .build(),
        )
    }

    fun show(message: VerbaPushMessage) {
        createChannels()
        when {
            !message.isCall -> showMessage(message)
            message.kind == PushData.CALL_RING -> showRing(message)
            message.kind == PushData.CALL_OVER -> cancel(message.tag)
            message.kind == PushData.MEETING_STARTED -> showMessage(message, joinLabel = context.getString(R.string.verba_join))
            else -> {
                cancel(message.tag)
                showMessage(message)
            }
        }
    }

    fun cancel(tag: String) {
        NotificationManagerCompat.from(context).cancel(tag, VERBA_NOTIFICATION_ID)
    }

    fun cancelThread(threadKey: String) {
        val manager = context.getSystemService(NotificationManager::class.java) ?: return
        runCatching { manager.activeNotifications }.getOrNull().orEmpty()
            .filter { it.id == VERBA_NOTIFICATION_ID && it.notification.extras.getString(THREAD_KEY) == threadKey }
            .mapNotNull { it.tag }
            .forEach(::cancel)
    }

    fun cancelRead(shownBefore: Long, isRead: (tag: String) -> Boolean) {
        val manager = context.getSystemService(NotificationManager::class.java) ?: return
        runCatching { manager.activeNotifications }.getOrNull().orEmpty()
            .filter { it.id == VERBA_NOTIFICATION_ID && it.postTime < shownBefore && !it.notification.extras.getBoolean(PushData.IN_THREAD) }
            .mapNotNull { it.tag }
            .filter(isRead)
            .forEach(::cancel)
    }

    private fun canNotify(): Boolean =
        Build.VERSION.SDK_INT < Build.VERSION_CODES.TIRAMISU ||
            ContextCompat.checkSelfPermission(context, Manifest.permission.POST_NOTIFICATIONS) == PackageManager.PERMISSION_GRANTED

    private fun showMessage(message: VerbaPushMessage, joinLabel: String? = null) {
        if (!canNotify()) {
            return
        }
        val notification = NotificationCompat.Builder(context, VERBA_CHANNEL_ID)
            .setSmallIcon(R.drawable.ic_ui_chat)
            .setContentTitle(message.title)
            .setContentText(message.body)
            .setPriority(NotificationCompat.PRIORITY_HIGH)
            .setCategory(if (message.isCall && joinLabel == null) NotificationCompat.CATEGORY_MISSED_CALL else NotificationCompat.CATEGORY_MESSAGE)
            .setAutoCancel(true)
            .setContentIntent(openIntent(message, PushData.ACTION_OPEN))
            .addExtras(
                Bundle().apply {
                    putBoolean(PushData.IN_THREAD, PushData.isInThread(message.data))
                    PushData.threadKeyOf(message.data)?.takeIf { PushData.isInThread(message.data) }?.let { putString(THREAD_KEY, it) }
                },
            )
            .apply { joinLabel?.let { addAction(R.drawable.ic_ui_phone, it, openIntent(message, PushData.ACTION_JOIN)) } }
            .build()
        post(message.tag, notification)
    }

    private fun showRing(message: VerbaPushMessage) {
        if (!canNotify()) {
            return
        }
        val ring = openIntent(message, PushData.ACTION_RING)
        val answer = openIntent(message, PushData.ACTION_ANSWER)
        val decline = PendingIntent.getBroadcast(
            context,
            message.tag.hashCode(),
            Intent(context, VerbaCallDeclineReceiver::class.java).apply {
                putExtra(PushData.CALL, message.data[PushData.CALL])
                putExtra(PushData.TAG, message.tag)
            },
            PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT,
        )
        val notification = NotificationCompat.Builder(context, VERBA_CALLS_CHANNEL_ID)
            .setSmallIcon(R.drawable.ic_ui_phone)
            .setContentTitle(message.title)
            .setContentText(message.body)
            .setPriority(NotificationCompat.PRIORITY_MAX)
            .setCategory(NotificationCompat.CATEGORY_CALL)
            .setOngoing(true)
            .setAutoCancel(true)
            .setTimeoutAfter(RING_MILLIS)
            .setContentIntent(ring)
            .setFullScreenIntent(ring, true)
            .addAction(R.drawable.ic_verba_call_end, context.getString(R.string.verba_call_decline), decline)
            .addAction(R.drawable.ic_ui_phone, context.getString(R.string.verba_call_answer), answer)
            .build()
        post(message.tag, notification)
    }

    private fun post(tag: String, notification: android.app.Notification) {
        try {
            NotificationManagerCompat.from(context).notify(tag, VERBA_NOTIFICATION_ID, notification)
        } catch (exception: SecurityException) {
            android.util.Log.w("VerbaNotifications", "Notification permission was taken away", exception)
        }
    }

    private fun openIntent(message: VerbaPushMessage, action: String): PendingIntent {
        val intent = Intent(context, MainActivity::class.java).apply {
            flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP or Intent.FLAG_ACTIVITY_SINGLE_TOP
            message.data.forEach { (key, value) -> putExtra(key, value) }
            putExtra(PushData.VERBA_ACTION, action)
        }
        return PendingIntent.getActivity(
            context,
            (message.tag + action).hashCode(),
            intent,
            PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT,
        )
    }

    private companion object {
        const val VERBA_NOTIFICATION_ID = 7
        const val THREAD_KEY = "verba_thread_key"
        const val RING_MILLIS = 35_000L
    }
}

class VerbaCallDeclineReceiver : BroadcastReceiver() {

    override fun onReceive(context: Context, intent: Intent) {
        val callUlid = intent.getStringExtra(PushData.CALL) ?: return
        intent.getStringExtra(PushData.TAG)?.let { VerbaNotifications(context).cancel(it) }
        val container = (context.applicationContext as AikuDroidApplication).container
        val pending = goAsync()
        CoroutineScope(SupervisorJob() + Dispatchers.IO).launch {
            try {
                container.verbaClient.declineCall(callUlid)
            } finally {
                pending.finish()
            }
        }
    }
}
