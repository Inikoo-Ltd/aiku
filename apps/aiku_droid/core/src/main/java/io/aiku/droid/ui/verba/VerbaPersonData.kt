package io.aiku.droid.ui.verba

import android.content.Context
import io.aiku.droid.data.session.SessionRepository
import io.aiku.droid.ui.components.DOWNLOADS_CACHE_DIRECTORY
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.flow.distinctUntilChanged
import kotlinx.coroutines.flow.map
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import java.io.File

class PersonChange {
    private var isFirst = true
    private var personId: Long? = null

    val hasSomeone: Boolean get() = personId != null

    fun leavesSomeone(nextPersonId: Long?): Boolean {
        val isLeft = if (isFirst) nextPersonId == null else personId != null && personId != nextPersonId
        isFirst = false
        personId = nextPersonId
        return isLeft
    }
}

class VerbaPersonData(
    context: Context,
    private val sessions: SessionRepository,
    private val scope: CoroutineScope,
    private val onPersonLeft: () -> Unit,
) {
    private val appContext = context.applicationContext

    fun start() {
        val change = PersonChange()
        val memory = VerbaPhoneMemory(appContext)
        VerbaMeetingCodes.madeHere.keepIn(memory.meetingCodes) { memory.meetingCodes = it }
        scope.launch {
            sessions.session.map { it?.userId }.distinctUntilChanged().collect { personId ->
                val hadSomeoneHere = change.hasSomeone
                if (change.leavesSomeone(personId)) {
                    if (hadSomeoneHere) {
                        onPersonLeft()
                    }
                    forgetOnDevice()
                }
            }
        }
    }

    private suspend fun forgetOnDevice() {
        VerbaOngoingCall.active.value?.hangUp()
        VerbaCallHandoff.clear()
        VerbaIncomingCalls.clear()
        VerbaMeetingCodes.madeHere.clear()
        VerbaWallpaperMemory.clear()
        VerbaPhoneMemory(appContext).forgetPerson()
        clearVerbaAttachmentImages()
        clearVerbaVideoPreviews()
        withContext(Dispatchers.IO) {
            VerbaCallBackgroundStore(appContext).forgetPicture()
            CACHE_FOLDERS.forEach { folder -> File(appContext.cacheDir, folder).deleteRecursively() }
        }
    }

    private companion object {
        val CACHE_FOLDERS = listOf(DOWNLOADS_CACHE_DIRECTORY, ATTACHMENT_FOLDER, VOICE_CACHE, RECORDINGS_CACHE)
    }
}
