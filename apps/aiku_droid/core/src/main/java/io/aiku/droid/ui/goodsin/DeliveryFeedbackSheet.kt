package io.aiku.droid.ui.goodsin

import android.content.ContentResolver
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.selection.selectable
import androidx.compose.foundation.selection.selectableGroup
import androidx.compose.foundation.selection.toggleable
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.data.api.DeliveryFeedback
import io.aiku.droid.data.api.FeedbackPhoto
import io.aiku.droid.data.api.FeedbackRating
import io.aiku.droid.data.api.FeedbackRecipient
import io.aiku.droid.data.api.FeedbackTopic
import io.aiku.droid.data.api.GoodsInErrorKey
import io.aiku.droid.data.api.VerbaUpload
import io.aiku.droid.ui.clocking.AttachmentLimits
import io.aiku.droid.ui.clocking.HrAttachmentPicker
import io.aiku.droid.ui.clocking.HrFieldError
import io.aiku.droid.ui.clocking.HrFieldLabel
import io.aiku.droid.ui.clocking.HrTextField
import io.aiku.droid.ui.clocking.PhotoCameraTexts
import io.aiku.droid.ui.clocking.PickedAttachment
import io.aiku.droid.ui.clocking.PickedAttachmentsSaver
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.CardShape
import io.aiku.droid.ui.components.ListGroup
import io.aiku.droid.ui.goodsout.ActionProblem
import io.aiku.droid.ui.locations.LIST_SEPARATOR
import io.aiku.droid.ui.theme.LocalAikuColors

private const val BEST_RATING = 5
private const val MAX_COMMENT_LENGTH = 5000
private const val MAX_PHOTO_MEGABYTES = 20
private const val BYTES_PER_MEGABYTE = 1024L * 1024
private val PhotoTypes = listOf("image/jpeg", "image/png", "image/webp", "image/heic", "application/pdf")

internal fun DeliveryFeedback.ratingOf(stars: Int?): FeedbackRating? = ratings.firstOrNull { it.rating == stars }

internal fun DeliveryFeedback.commentAfterRating(comment: String, stars: Int): String {
    val isUntouched = comment.isBlank() || ratings.any { it.defaultComment == comment }
    return if (isUntouched) ratingOf(stars)?.defaultComment.orEmpty() else comment
}

internal fun canSendFeedback(stars: Int?, comment: String): Boolean = stars != null && (stars == BEST_RATING || comment.isNotBlank())

private fun List<PickedAttachment>.toFeedbackPhotos(contentResolver: ContentResolver): List<FeedbackPhoto> = map { picked ->
    FeedbackPhoto(
        source = picked.uri.toString(),
        upload = VerbaUpload(name = picked.name, mimeType = picked.mimeType, sizeBytes = picked.sizeBytes?.takeIf { it > 0 }) {
            contentResolver.openInputStream(picked.uri)
        },
    )
}

@Composable
private fun recipientText(recipient: FeedbackRecipient): String? {
    val name = listOfNotNull(recipient.code, recipient.name).filter { it.isNotBlank() }.distinct().joinToString(LIST_SEPARATOR)
    return when {
        name.isEmpty() -> null
        recipient.isAgent -> stringResource(R.string.goodsin_feedback_for_agent, name)
        else -> stringResource(R.string.goodsin_feedback_for, name)
    }
}

@Composable
internal fun DeliveryFeedbackBlock(feedback: DeliveryFeedback, onGive: () -> Unit) {
    if (feedback.isSent) {
        SentFeedbackCard(feedback = feedback)
    } else {
        ListGroup {
            ActionLinkRow(
                icon = R.drawable.ic_verba_star,
                title = stringResource(R.string.goodsin_feedback_give),
                subtitle = recipientText(feedback.recipient) ?: stringResource(R.string.goodsin_feedback_how),
                tone = ActionTone.Primary,
                onClick = onGive,
            )
        }
    }
}

@Composable
private fun SentFeedbackCard(feedback: DeliveryFeedback) {
    val colors = LocalAikuColors.current
    val stars = feedback.rating ?: 0
    val starsDescription = stringResource(R.string.goodsin_feedback_stars, stars)
    val topics = feedback.topics.mapNotNull { key -> feedback.topicOptions.firstOrNull { it.key == key }?.label?.takeIf(String::isNotBlank) }

    Column(
        modifier = Modifier
            .fillMaxWidth()
            .clip(CardShape)
            .background(colors.surface)
            .border(width = 1.dp, color = colors.border, shape = CardShape)
            .padding(horizontal = 14.dp, vertical = 12.dp),
        verticalArrangement = Arrangement.spacedBy(6.dp),
    ) {
        Text(text = stringResource(R.string.goodsin_feedback_sent), fontSize = 13.sp, fontWeight = FontWeight.Bold, color = colors.text)
        recipientText(feedback.recipient)?.let { Text(text = it, fontSize = 13.sp, color = colors.textTertiary) }
        if (stars > 0) {
            Row(modifier = Modifier.semantics(mergeDescendants = true) { contentDescription = starsDescription }) {
                (1..BEST_RATING).forEach { star -> StarIcon(isFilled = star <= stars, description = null, modifier = Modifier.size(22.dp)) }
            }
        }
        feedback.ratingOf(feedback.rating)?.label?.takeIf { it.isNotBlank() }?.let {
            Text(text = it, fontSize = 14.sp, fontWeight = FontWeight.SemiBold, color = colors.text)
        }
        if (topics.isNotEmpty()) {
            Text(text = topics.joinToString(LIST_SEPARATOR), fontSize = 13.sp, color = colors.textSecondary)
        }
        feedback.comment?.takeIf { it.isNotBlank() }?.let { Text(text = it, fontSize = 14.sp, lineHeight = 20.sp, color = colors.text) }
    }
}

@Composable
internal fun DeliveryFeedbackSheet(
    feedback: DeliveryFeedback,
    reference: String,
    isWorking: Boolean,
    problem: String?,
    errors: Map<String, List<String>>,
    onEdit: () -> Unit,
    onSend: (rating: Int, topics: List<String>, comment: String, photos: List<FeedbackPhoto>) -> Unit,
    onDismiss: () -> Unit,
) {
    val colors = LocalAikuColors.current
    val contentResolver = LocalContext.current.applicationContext.contentResolver
    var stars by rememberSaveable { mutableStateOf<Int?>(null) }
    var topics by rememberSaveable { mutableStateOf(emptyList<String>()) }
    var comment by rememberSaveable { mutableStateOf("") }
    var photos by rememberSaveable(stateSaver = PickedAttachmentsSaver) { mutableStateOf(emptyList<PickedAttachment>()) }
    val chosen = feedback.ratingOf(stars)
    val ratingError = errors[GoodsInErrorKey.RATING]?.firstOrNull()
    val commentError = errors[GoodsInErrorKey.COMMENT]?.firstOrNull()
    val photosError = errors.entries.firstOrNull { it.key.substringBefore('.') == GoodsInErrorKey.PHOTOS }?.value?.firstOrNull()
    val isShownAtField = ratingError != null || commentError != null || photosError != null

    AikuBottomSheet(
        title = stringResource(R.string.goodsin_feedback_give),
        subtitle = reference,
        icon = R.drawable.ic_verba_star,
        onDismiss = onDismiss,
        footer = {
            ActionProblem(problem.takeUnless { isShownAtField })
            AikuButton(
                text = stringResource(R.string.goodsin_feedback_send),
                onClick = { stars?.let { onSend(it, topics, comment, photos.toFeedbackPhotos(contentResolver)) } },
                icon = R.drawable.ic_ui_next,
                enabled = canSendFeedback(stars, comment),
                isLoading = isWorking,
                height = 52.dp,
                modifier = Modifier.fillMaxWidth(),
            )
            AikuButton(
                text = stringResource(R.string.dialog_cancel),
                onClick = onDismiss,
                style = ButtonStyle.Outline,
                enabled = !isWorking,
                height = 44.dp,
                modifier = Modifier.fillMaxWidth(),
            )
        },
    ) {
        recipientText(feedback.recipient)?.let { Text(text = it, fontSize = 15.sp, fontWeight = FontWeight.SemiBold, color = colors.text) }
        if (feedback.itemsNoted > 0) {
            Text(text = stringResource(R.string.goodsin_feedback_items_noted, feedback.itemsNoted), fontSize = 13.sp, lineHeight = 18.sp, color = colors.textTertiary)
        }
        Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
            HrFieldLabel(text = stringResource(R.string.goodsin_feedback_how))
            StarPicker(
                stars = stars,
                onChoose = { star ->
                    comment = feedback.commentAfterRating(comment, star)
                    stars = star
                    onEdit()
                },
            )
            Text(
                text = chosen?.label?.takeIf { it.isNotBlank() } ?: stringResource(R.string.goodsin_feedback_choose),
                fontSize = 14.sp,
                color = if (chosen == null) colors.textTertiary else colors.text,
                modifier = Modifier.semantics { liveRegion = LiveRegionMode.Polite },
            )
            ratingError?.let { HrFieldError(message = it) }
        }
        if (feedback.topicOptions.isNotEmpty()) {
            TopicPicker(
                options = feedback.topicOptions,
                chosen = topics,
                onToggle = { key ->
                    topics = if (key in topics) topics - key else topics + key
                    onEdit()
                },
            )
        }
        HrTextField(
            label = stringResource(if (feedback.recipient.isAgent) R.string.goodsin_feedback_comment_agent else R.string.goodsin_feedback_comment_supplier),
            value = comment,
            onValueChange = {
                comment = it.take(MAX_COMMENT_LENGTH)
                onEdit()
            },
            placeholder = chosen?.placeholder?.takeIf { it.isNotBlank() },
            error = commentError,
            singleLine = false,
        )
        if (feedback.maxPhotos > 0) {
            HrAttachmentPicker(
                label = stringResource(R.string.goodsin_feedback_photos, feedback.maxPhotos),
                addLabel = stringResource(R.string.clocking_attachments_add),
                files = photos,
                onFilesChange = {
                    photos = it
                    onEdit()
                },
                error = photosError,
                limits = AttachmentLimits(
                    maxFiles = feedback.maxPhotos,
                    maxBytes = MAX_PHOTO_MEGABYTES * BYTES_PER_MEGABYTE,
                    mimeTypes = PhotoTypes,
                    hint = stringResource(R.string.goodsin_feedback_photos_hint, MAX_PHOTO_MEGABYTES),
                    tooManyMessage = stringResource(R.string.goodsin_feedback_photos_too_many, feedback.maxPhotos),
                    tooBigMessage = stringResource(R.string.goodsin_feedback_photos_too_big, MAX_PHOTO_MEGABYTES),
                ),
                camera = PhotoCameraTexts(
                    takePhoto = stringResource(R.string.goodsin_feedback_take_photo),
                    unavailable = stringResource(R.string.goodsin_feedback_camera_unavailable),
                ),
            )
        }
    }
}

@Composable
private fun StarPicker(stars: Int?, onChoose: (Int) -> Unit) {
    Row(horizontalArrangement = Arrangement.spacedBy(4.dp), modifier = Modifier.selectableGroup()) {
        (1..BEST_RATING).forEach { star ->
            Box(
                contentAlignment = Alignment.Center,
                modifier = Modifier
                    .size(52.dp)
                    .clip(CircleShape)
                    .selectable(selected = star == stars, role = Role.RadioButton, onClick = { onChoose(star) }),
            ) {
                StarIcon(isFilled = star <= (stars ?: 0), description = stringResource(R.string.goodsin_feedback_stars, star), modifier = Modifier.size(36.dp))
            }
        }
    }
}

@Composable
private fun StarIcon(isFilled: Boolean, description: String?, modifier: Modifier = Modifier) {
    val colors = LocalAikuColors.current

    Icon(
        painter = painterResource(if (isFilled) R.drawable.ic_verba_star_filled else R.drawable.ic_verba_star),
        contentDescription = description,
        tint = if (isFilled) colors.warn else colors.textTertiary,
        modifier = modifier,
    )
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
private fun TopicPicker(options: List<FeedbackTopic>, chosen: List<String>, onToggle: (String) -> Unit) {
    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
        HrFieldLabel(text = stringResource(R.string.goodsin_feedback_topics))
        FlowRow(
            horizontalArrangement = Arrangement.spacedBy(8.dp),
            verticalArrangement = Arrangement.spacedBy(8.dp),
            modifier = Modifier.fillMaxWidth(),
        ) {
            options.forEach { option ->
                TopicChip(label = option.label.ifBlank { option.key }, isChosen = option.key in chosen, onToggle = { onToggle(option.key) })
            }
        }
    }
}

@Composable
private fun TopicChip(label: String, isChosen: Boolean, onToggle: () -> Unit) {
    val colors = LocalAikuColors.current

    Box(
        contentAlignment = Alignment.Center,
        modifier = Modifier
            .heightIn(min = 44.dp)
            .clip(CircleShape)
            .background(if (isChosen) colors.soft else colors.surface)
            .border(
                width = if (isChosen) 2.dp else 1.dp,
                color = if (isChosen) colors.primary else colors.borderStrong,
                shape = CircleShape,
            )
            .toggleable(value = isChosen, role = Role.Checkbox, onValueChange = { onToggle() })
            .padding(horizontal = 14.dp),
    ) {
        Text(
            text = label,
            fontSize = 14.sp,
            fontWeight = FontWeight.SemiBold,
            color = if (isChosen) colors.link else colors.textSecondary,
        )
    }
}
