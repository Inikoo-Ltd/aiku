package io.aiku.droid.push

import com.google.firebase.messaging.FirebaseMessagingService
import com.google.firebase.messaging.RemoteMessage
import io.aiku.droid.AikuDroidApplication
import io.aiku.droid.AppContainer

class AikuMessagingService : FirebaseMessagingService() {

    private val container: AppContainer get() = (application as AikuDroidApplication).container

    @Suppress("OVERRIDE_DEPRECATION")
    override fun onNewToken(token: String) {
        container.pushRegistration.onNewToken(token)
    }

    override fun onMessageReceived(message: RemoteMessage) {
        val data = message.data
        if (!PushRouting.shows(container.app, data, isSignedIn = container.sessions.session.value != null, isInstalled = container.siblingApps::isInstalled)) {
            return
        }
        if (PushData.isVerba(data)) {
            if (PushData.showsVerba(data, container.settings.isVerbaPushOn.value, container.verbaFront.openChat, container.verbaFront.openThread, container.verbaFront.mutedDesks)) {
                val push = VerbaPushMessage(data)
                if (!container.verbaFront.takes(push)) {
                    VerbaNotifications(applicationContext).show(push)
                }
            }
            container.pushInbox.messageArrived()
            return
        }
        val title = message.notification?.title.orEmpty()
        val body = message.notification?.body.orEmpty()
        val tag = PushData.tagOf(data) ?: message.notification?.tag ?: message.messageId.orEmpty()
        if (title.isNotBlank() || body.isNotBlank()) {
            container.workNotifications.show(WorkMessage(title = title, body = body, data = data, tag = tag))
        }
        container.pushInbox.messageArrived()
    }
}
