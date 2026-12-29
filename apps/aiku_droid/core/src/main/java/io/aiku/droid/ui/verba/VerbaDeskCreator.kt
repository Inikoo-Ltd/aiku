package io.aiku.droid.ui.verba

import android.annotation.SuppressLint
import android.content.Context
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.graphics.Canvas
import android.graphics.Matrix
import android.media.ExifInterface
import android.net.Uri
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaUpload
import io.aiku.droid.ui.components.ButtonLook
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.ConfirmDialog
import io.aiku.droid.ui.components.rememberRemoteImage
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import java.io.ByteArrayOutputStream
import kotlin.math.max
import kotlin.math.roundToInt
import android.graphics.Color as AndroidColor

object VerbaDeskCreatorRules {
    fun canRemove(conversation: VerbaConversation, userId: Long, myId: Long): Boolean =
        conversation.canManage && userId != myId && userId != conversation.creatorId

    fun mayMembersInvite(conversation: VerbaConversation): Boolean = conversation.membersCanInvite != false

    fun creatorNameOf(conversation: VerbaConversation, creatorId: Long?, hub: VerbaHubState): String? {
        creatorId ?: return null
        val name = conversation.participants.firstOrNull { it.id == creatorId }?.name
            ?: hub.coworker(creatorId)?.name
            ?: conversation.memberEvents.firstOrNull { it.userId == creatorId }?.name
        return name?.takeIf { it.isNotBlank() }?.let { hub.nameOf(creatorId, it) }
    }

    fun withDeskOf(shown: VerbaConversation, answer: VerbaConversation): VerbaConversation = shown.copy(
        isOpen = answer.isOpen,
        participants = answer.participants,
        canInvite = answer.canInvite,
        canLeave = answer.canLeave,
        canManage = answer.canManage,
        creatorId = answer.creatorId,
        membersCanInvite = answer.membersCanInvite,
        image = answer.image,
        memberEvents = answer.memberEvents,
    )

    fun inOpenChat(chat: VerbaConversation, listed: VerbaConversation?): VerbaConversation {
        if (listed == null || !chat.isNamedDesk) {
            return chat
        }
        val hasSamePeople = chat.participants.map { it.id }.toSet() == listed.participants.map { it.id }.toSet()
        return chat.copy(
            participants = if (hasSamePeople) chat.participants else listed.participants,
            image = listed.image,
            memberEvents = listed.memberEvents,
        )
    }
}

data class VerbaPhotoTurn(val degrees: Float, val isMirrored: Boolean)

object VerbaDeskPhotos {
    const val MAX_SIDE = 1024
    const val MAX_BYTES = 2_000_000
    private const val NAME = "v-desk-photo.jpg"
    private val qualities = listOf(85, 70, 50)

    fun sampleSizeFor(width: Int, height: Int): Int {
        var sample = 1
        while (max(width, height) / (sample * 2) >= MAX_SIDE) {
            sample *= 2
        }
        return sample
    }

    fun shrinkScale(width: Int, height: Int): Float = (MAX_SIDE.toFloat() / max(1, max(width, height))).coerceAtMost(1f)

    fun turnOf(orientation: Int): VerbaPhotoTurn = when (orientation) {
        ExifInterface.ORIENTATION_FLIP_HORIZONTAL -> VerbaPhotoTurn(0f, isMirrored = true)
        ExifInterface.ORIENTATION_ROTATE_180 -> VerbaPhotoTurn(180f, isMirrored = false)
        ExifInterface.ORIENTATION_FLIP_VERTICAL -> VerbaPhotoTurn(180f, isMirrored = true)
        ExifInterface.ORIENTATION_TRANSPOSE -> VerbaPhotoTurn(90f, isMirrored = true)
        ExifInterface.ORIENTATION_ROTATE_90 -> VerbaPhotoTurn(90f, isMirrored = false)
        ExifInterface.ORIENTATION_TRANSVERSE -> VerbaPhotoTurn(270f, isMirrored = true)
        ExifInterface.ORIENTATION_ROTATE_270 -> VerbaPhotoTurn(270f, isMirrored = false)
        else -> VerbaPhotoTurn(0f, isMirrored = false)
    }

    suspend fun prepare(context: Context, uri: Uri): VerbaUpload? = withContext(Dispatchers.IO) {
        runCatching { uprightPicture(context, uri)?.let(::jpegOf) }.getOrNull()?.let { bytes ->
            VerbaUpload(name = NAME, mimeType = "image/jpeg", sizeBytes = bytes.size.toLong(), open = { bytes.inputStream() })
        }
    }

    @SuppressLint("ExifInterface")
    private fun uprightPicture(context: Context, uri: Uri): Bitmap? {
        val resolver = context.contentResolver
        val bounds = BitmapFactory.Options().apply { inJustDecodeBounds = true }
        resolver.openInputStream(uri)?.use { BitmapFactory.decodeStream(it, null, bounds) }
        val sampled = BitmapFactory.Options().apply { inSampleSize = sampleSizeFor(bounds.outWidth, bounds.outHeight) }
        val decoded = resolver.openInputStream(uri)?.use { BitmapFactory.decodeStream(it, null, sampled) } ?: return null
        val orientation = runCatching {
            resolver.openInputStream(uri)?.use { ExifInterface(it).getAttributeInt(ExifInterface.TAG_ORIENTATION, ExifInterface.ORIENTATION_NORMAL) }
        }.getOrNull() ?: ExifInterface.ORIENTATION_NORMAL
        val turn = turnOf(orientation)
        val scale = shrinkScale(decoded.width, decoded.height)
        val matrix = Matrix().apply {
            postScale(scale, scale)
            postRotate(turn.degrees)
            if (turn.isMirrored) {
                postScale(-1f, 1f)
            }
        }
        return onWhite(Bitmap.createBitmap(decoded, 0, 0, decoded.width, decoded.height, matrix, true))
    }

    private fun onWhite(picture: Bitmap): Bitmap {
        if (!picture.hasAlpha()) {
            return picture
        }
        val flat = Bitmap.createBitmap(picture.width, picture.height, Bitmap.Config.ARGB_8888)
        Canvas(flat).apply {
            drawColor(AndroidColor.WHITE)
            drawBitmap(picture, 0f, 0f, null)
        }
        return flat
    }

    private fun jpegOf(picture: Bitmap): ByteArray? = qualities.firstNotNullOfOrNull { quality ->
        val bytes = ByteArrayOutputStream().also { picture.compress(Bitmap.CompressFormat.JPEG, quality, it) }.toByteArray()
        bytes.takeIf { it.isNotEmpty() && it.size <= MAX_BYTES }
    }
}

@Composable
fun VerbaDeskPhoto(url: String?, modifier: Modifier = Modifier, size: Dp = 40.dp, whenMissing: @Composable () -> Unit) {
    val photo = rememberRemoteImage(url)
    if (photo == null) {
        Box(modifier = modifier) { whenMissing() }
    } else {
        Image(
            bitmap = photo,
            contentDescription = null,
            contentScale = ContentScale.Crop,
            modifier = modifier.size(size).clip(RoundedCornerShape(size * 0.28f)),
        )
    }
}

@Composable
fun VerbaDeskDetailsPhoto(conversation: VerbaConversation?, isPrivate: Boolean, isBusy: Boolean, onPick: (Uri) -> Unit) {
    val colors = LocalAikuColors.current
    val picker = rememberLauncherForActivityResult(ActivityResultContracts.PickVisualMedia()) { uri -> uri?.let(onPick) }
    val url = conversation?.image?.url
    Box(contentAlignment = Alignment.Center) {
        VerbaDeskPhoto(url = url, size = DETAILS_PHOTO, whenMissing = { VerbaChannelBadge(isPrivate = isPrivate, size = DETAILS_PHOTO) })
        if (conversation?.canManage == true) {
            val label = stringResource(if (url == null) R.string.verba_desk_photo_add else R.string.verba_desk_photo_change)
            Box(
                contentAlignment = Alignment.Center,
                modifier = Modifier
                    .align(Alignment.BottomEnd)
                    .offset(x = 18.dp, y = 14.dp)
                    .size(48.dp)
                    .clip(CircleShape)
                    .clickable(enabled = !isBusy, role = Role.Button, onClickLabel = label) {
                        picker.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly))
                    },
            ) {
                Box(
                    contentAlignment = Alignment.Center,
                    modifier = Modifier.size(30.dp).clip(CircleShape).background(colors.primary).border(2.dp, colors.background, CircleShape),
                ) {
                    if (isBusy) {
                        CircularProgressIndicator(color = colors.onPrimary, strokeWidth = 2.dp, modifier = Modifier.size(14.dp))
                    } else {
                        Icon(painter = painterResource(R.drawable.ic_ui_camera), contentDescription = label, tint = colors.onPrimary, modifier = Modifier.size(15.dp))
                    }
                }
            }
        }
    }
}

private val DETAILS_PHOTO = 64.dp

@Composable
fun VerbaDeskCreatorLine(conversation: VerbaConversation, creatorId: Long?, hub: VerbaHubState, isBusy: Boolean, onRemovePhoto: () -> Unit) {
    val colors = LocalAikuColors.current
    VerbaDeskCreatorRules.creatorNameOf(conversation, creatorId, hub)?.let { name ->
        Text(text = stringResource(R.string.verba_desk_created_by, name), fontSize = 13.sp, color = colors.textSecondary)
    }
    if (conversation.canManage && conversation.image?.url != null) {
        Text(
            text = stringResource(R.string.verba_desk_photo_remove),
            fontSize = 13.sp,
            fontWeight = FontWeight.SemiBold,
            color = if (isBusy) colors.faint else colors.link,
            modifier = Modifier
                .clip(RoundedCornerShape(8.dp))
                .clickable(enabled = !isBusy, role = Role.Button, onClick = onRemovePhoto)
                .padding(horizontal = 12.dp, vertical = 10.dp),
        )
    }
}

@Composable
fun VerbaRemoveMemberDialog(name: String, onConfirm: () -> Unit, onDismiss: () -> Unit) {
    ConfirmDialog(
        title = stringResource(R.string.verba_desk_remove_question, name),
        body = stringResource(R.string.verba_desk_remove_note),
        confirmLabel = stringResource(R.string.verba_desk_remove),
        confirmLook = ButtonLook(ButtonStyle.Danger, R.drawable.ic_verba_person_remove),
        onConfirm = onConfirm,
        onDismiss = onDismiss,
    )
}

class VerbaDeskManager(private val controls: VerbaConversationControls, private val context: Context) {
    var isBusy by mutableStateOf(false)
        private set

    private val onDone: () -> Unit = { isBusy = false }

    fun removeMember(conversation: VerbaConversation, userId: Long) = start { controls.removeMember(conversation, userId, onDone) }

    fun setMembersCanInvite(conversation: VerbaConversation, isAllowed: Boolean) = start { controls.setMembersCanInvite(conversation, isAllowed, onDone) }

    fun setPhoto(conversation: VerbaConversation, uri: Uri) = start { controls.setDeskPhoto(conversation, { VerbaDeskPhotos.prepare(context, uri) }, onDone) }

    fun removePhoto(conversation: VerbaConversation) = start { controls.removeDeskPhoto(conversation, onDone) }

    private fun start(change: () -> Unit) {
        if (!isBusy) {
            isBusy = true
            change()
        }
    }
}

@Composable
fun rememberDeskManager(controls: VerbaConversationControls): VerbaDeskManager {
    val context = LocalContext.current.applicationContext
    return remember(controls, context) { VerbaDeskManager(controls, context) }
}
