package io.aiku.droid.ui.verba

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material3.Checkbox
import androidx.compose.material3.CheckboxDefaults
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.compose.LifecycleEventEffect
import io.aiku.droid.R
import io.aiku.droid.data.notes.NewKey
import io.aiku.droid.data.notes.NoteCrypto
import io.aiku.droid.data.notes.NoteSecret
import io.aiku.droid.data.notes.NotesController
import io.aiku.droid.data.notes.NotesResult
import io.aiku.droid.data.notes.NotesState
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.launch
import kotlinx.serialization.json.Json
import javax.crypto.Cipher

private const val DELETE_WORD = "DELETE"

@Composable
internal fun messageOf(result: NotesResult?): String? = when (result) {
    null, NotesResult.Done -> null
    NotesResult.Wrong -> stringResource(R.string.notes_wrong)
    NotesResult.Offline -> stringResource(R.string.notes_no_connection)
    NotesResult.Changed -> stringResource(R.string.notes_changed_elsewhere)
    NotesResult.Unreadable -> stringResource(R.string.notes_reset_blocked)
    NotesResult.Unsupported -> stringResource(R.string.notes_update_app)
    NotesResult.Unsaved -> stringResource(R.string.notes_unsaved)
    NotesResult.StillSaving -> stringResource(R.string.notes_not_saved)
    NotesResult.NotMoved -> stringResource(R.string.notes_not_moved)
    NotesResult.MovedElsewhere -> stringResource(R.string.notes_conflict)
    is NotesResult.Refused -> result.message
}

@Composable
private fun Body(text: String, isWarning: Boolean = false) {
    val colors = LocalAikuColors.current
    Text(text = text, fontSize = 14.sp, lineHeight = 20.sp, color = if (isWarning) colors.danger else colors.textSecondary)
}

@Composable
private fun Problem(text: String?) {
    if (text != null) Body(text = text, isWarning = true)
}

@Composable
private fun LinkText(text: String, onClick: () -> Unit) {
    Text(
        text = text,
        fontSize = 14.sp,
        fontWeight = FontWeight.SemiBold,
        color = LocalAikuColors.current.link,
        modifier = Modifier.clickable(role = Role.Button, onClick = onClick).padding(vertical = 8.dp),
    )
}

@Composable
private fun Primary(text: String, onClick: () -> Unit, enabled: Boolean = true, isBusy: Boolean = false, style: ButtonStyle = ButtonStyle.Primary) {
    AikuButton(text = text, onClick = onClick, style = style, enabled = enabled && !isBusy, isLoading = isBusy, modifier = Modifier.fillMaxWidth())
}

@Composable
private fun SecretField(notes: NotesController, value: String, onValueChange: (String) -> Unit, label: String, onDone: () -> Unit, isMasked: Boolean = true) {
    val colors = LocalAikuColors.current
    var isShown by remember { mutableStateOf(!isMasked) }
    PrivateInput {
        OutlinedTextField(
            value = value,
            onValueChange = {
                notes.touch()
                onValueChange(it)
            },
            label = { Text(label) },
            singleLine = isMasked,
            visualTransformation = if (isShown) VisualTransformation.None else PasswordVisualTransformation(),
            keyboardOptions = KeyboardOptions(
                autoCorrectEnabled = false,
                keyboardType = if (isMasked) KeyboardType.Password else KeyboardType.Ascii,
                imeAction = ImeAction.Done,
            ),
            keyboardActions = KeyboardActions(onDone = { onDone() }),
            trailingIcon = if (isMasked) {
                { LinkText(stringResource(if (isShown) R.string.notes_hide else R.string.notes_show)) { isShown = !isShown } }
            } else {
                null
            },
            colors = OutlinedTextFieldDefaults.colors(focusedBorderColor = colors.primary, focusedLabelColor = colors.primary, cursorColor = colors.primary),
            modifier = Modifier.fillMaxWidth(),
        )
    }
}

@Composable
private fun PasswordStep(notes: NotesController) {
    val scope = rememberCoroutineScope()
    var password by remember { mutableStateOf("") }
    var result by remember { mutableStateOf<NotesResult?>(null) }
    var isBusy by remember { mutableStateOf(false) }
    val submit = {
        if (password.isNotEmpty() && !isBusy) {
            isBusy = true
            scope.launch {
                result = notes.confirmPassword(password)
                isBusy = false
            }
        }
    }
    Text(text = stringResource(R.string.notes_confirm_title), fontSize = 18.sp, fontWeight = FontWeight.Bold, color = LocalAikuColors.current.text)
    SecretField(notes, password, { password = it }, stringResource(R.string.notes_password), { submit() })
    Problem(messageOf(result))
    Primary(text = stringResource(R.string.notes_continue), onClick = { submit() }, isBusy = isBusy)
}

@Composable
internal fun NotesGateScreen(notes: NotesController, state: NotesState, confirm: (Cipher, (Cipher?) -> Unit) -> Unit, onBack: () -> Unit, onFlow: (NotesFlow) -> Unit) {
    val colors = LocalAikuColors.current
    val scope = rememberCoroutineScope()
    val info = state.info
    val words = rememberNoteWords()
    var usesPassphrase by remember { mutableStateOf(false) }
    var isBusy by remember { mutableStateOf(false) }
    var result by remember { mutableStateOf<NotesResult?>(null) }
    val setUp: () -> Unit = {
        if (!notes.canSetUpWithDevice()) {
            onFlow(NotesFlow.Setup(isReset = false))
        } else if (!isBusy) {
            isBusy = true
            scope.launch {
                val made = notes.prepareKey(NoteCrypto.randomWords(words))
                val cipher = made?.let(notes::setUpCipher)
                if (made == null || cipher == null) {
                    isBusy = false
                    onFlow(NotesFlow.Setup(isReset = false))
                } else {
                    confirm(cipher) { confirmed ->
                        scope.launch {
                            result = notes.setUpWithDevice(made, confirmed)
                            isBusy = false
                        }
                    }
                }
            }
        }
    }

    val unlockWithDevice: () -> Unit = {
        notes.deviceUnlockCipher()?.let { cipher -> confirm(cipher) { confirmed -> confirmed?.let(notes::unlockWithDevice) } }
    }
    LaunchedEffect(state.canUseDevice) {
        if (state.canUseDevice && notes.takeJustEntered()) unlockWithDevice()
    }

    BackHandler(onBack = onBack)
    NotesPage(title = stringResource(R.string.notes_hidden), onBack = onBack) {
        if (state.toHide != null) {
            Body(stringResource(R.string.notes_open_to_hide))
        }
        if (state.isKeyChanged) {
            Body(stringResource(R.string.notes_key_changed), isWarning = true)
        }
        when {
            info == null && state.isLoadFailed -> {
                Problem(stringResource(R.string.notes_load_failed))
                Primary(text = stringResource(R.string.notes_try_again), onClick = { scope.launch { notes.load() } }, style = ButtonStyle.Outline)
            }
            info == null -> Body(stringResource(R.string.notes_loading))
            !info.exists -> {
                if (state.isKeyChanged) {
                    Primary(
                        text = stringResource(R.string.notes_did_myself),
                        onClick = {
                            notes.forgetOldKey()
                            setUp()
                        },
                    )
                } else {
                    Text(text = stringResource(R.string.notes_hidden), fontSize = 22.sp, fontWeight = FontWeight.Black, color = colors.text)
                    Body(stringResource(R.string.notes_intro))
                    Problem(messageOf(result))
                    Primary(text = stringResource(R.string.notes_set_up), onClick = setUp, isBusy = isBusy)
                }
            }
            info.key != null && info.key.format != NoteCrypto.FORMAT -> Body(stringResource(R.string.notes_update_app), isWarning = true)
            else -> {
                if (state.canUseDevice && !usesPassphrase) {
                    Primary(text = stringResource(R.string.notes_unlock), onClick = unlockWithDevice)
                    if (!state.isTheOnlyPlace) {
                        LinkText(stringResource(R.string.notes_use_passphrase)) { usesPassphrase = true }
                    }
                } else if (info.key == null) {
                    PasswordStep(notes)
                } else {
                    Body(stringResource(R.string.notes_words_on_phone))
                    Unlock(notes = notes, onRecovered = { onFlow(NotesFlow.ChangePassphrase(it)) })
                }
                if (!state.isTheOnlyPlace) {
                    LinkText(stringResource(R.string.notes_lost_both)) { onFlow(NotesFlow.StartOver) }
                }
            }
        }
    }
}

@Composable
private fun Unlock(notes: NotesController, onRecovered: (NoteSecret) -> Unit) {
    val scope = rememberCoroutineScope()
    var usesRecovery by remember { mutableStateOf(false) }
    var secret by remember(usesRecovery) { mutableStateOf("") }
    var result by remember(usesRecovery) { mutableStateOf<NotesResult?>(null) }
    var isBusy by remember { mutableStateOf(false) }
    val submit = {
        if (secret.isNotBlank() && !isBusy) {
            isBusy = true
            scope.launch {
                val given = if (usesRecovery) NoteSecret.Recovery(secret) else NoteSecret.Passphrase(secret)
                val answer = notes.unlock(given)
                isBusy = false
                result = answer
                if (answer == NotesResult.Done && usesRecovery) onRecovered(given)
            }
        }
    }
    SecretField(
        notes,
        secret,
        { secret = it },
        stringResource(if (usesRecovery) R.string.notes_recovery_key else R.string.notes_passphrase),
        { submit() },
        isMasked = !usesRecovery,
    )
    Problem(messageOf(result))
    Primary(text = stringResource(R.string.notes_unlock), onClick = { submit() }, isBusy = isBusy)
    LinkText(stringResource(if (usesRecovery) R.string.notes_use_passphrase else R.string.notes_use_recovery)) { usesRecovery = !usesRecovery }
}

@Composable
internal fun NotesFlowScreen(
    notes: NotesController,
    state: NotesState,
    clipboard: NoteClipboard,
    confirm: (Cipher, (Cipher?) -> Unit) -> Unit,
    flow: NotesFlow,
    onClose: () -> Unit,
) {
    BackHandler(onBack = onClose)
    val title = when (flow) {
        is NotesFlow.Setup -> stringResource(if (flow.isReset) R.string.notes_reset else R.string.notes_hidden)
        is NotesFlow.ChangePassphrase -> stringResource(if (flow.secret == NoteSecret.OnThisPhone) R.string.notes_save_words else R.string.notes_change_passphrase)
        NotesFlow.StartOver -> stringResource(R.string.notes_start_over)
    }
    val isSavingWords = flow is NotesFlow.ChangePassphrase && flow.secret == NoteSecret.OnThisPhone
    var hasAskedForKey by remember { mutableStateOf(false) }
    NotesPage(title = title, onBack = onClose) {
        when {
            state.info == null -> Body(stringResource(R.string.notes_loading))
            isSavingWords && state.info.key == null && !hasAskedForKey -> {
                Body(stringResource(R.string.notes_loading))
                LaunchedEffect(Unit) {
                    notes.load()
                    hasAskedForKey = true
                }
            }
            isSavingWords && state.info.key == null && state.isLoadFailed -> {
                Problem(messageOf(NotesResult.Offline))
                Primary(text = stringResource(R.string.notes_try_again), onClick = { hasAskedForKey = false }, style = ButtonStyle.Outline)
            }
            (!isSavingWords && !state.info.isOpen) || (state.info.exists && state.info.key == null) -> PasswordStep(notes)
            flow is NotesFlow.Setup -> SetupSteps(notes = notes, state = state, clipboard = clipboard, confirm = confirm, isReset = flow.isReset, given = flow.secret, onClose = onClose)
            isSavingWords -> SaveWordsStep(notes = notes, state = state, clipboard = clipboard, onClose = onClose)
            flow is NotesFlow.ChangePassphrase -> ChangeSteps(notes = notes, given = flow.secret, onClose = onClose)
            else -> StartOverStep(notes = notes, onClose = onClose)
        }
    }
}

@Composable
private fun CurrentSecret(notes: NotesController, result: NotesResult?, isBusy: Boolean, onGiven: (NoteSecret) -> Unit) {
    var usesRecovery by remember { mutableStateOf(false) }
    var secret by remember(usesRecovery) { mutableStateOf("") }
    val submit = {
        if (secret.isNotBlank() && !isBusy) onGiven(if (usesRecovery) NoteSecret.Recovery(secret) else NoteSecret.Passphrase(secret))
    }
    SecretField(
        notes,
        secret,
        { secret = it },
        stringResource(if (usesRecovery) R.string.notes_recovery_key else R.string.notes_passphrase),
        submit,
        isMasked = !usesRecovery,
    )
    Problem(messageOf(result))
    Primary(text = stringResource(R.string.notes_continue), onClick = submit, isBusy = isBusy)
    LinkText(stringResource(if (usesRecovery) R.string.notes_use_passphrase else R.string.notes_use_recovery)) { usesRecovery = !usesRecovery }
}

@Composable
private fun rememberNoteWords(): List<String> {
    val context = LocalContext.current
    return remember { Json.decodeFromString<List<String>>(context.assets.open("notes_words.json").bufferedReader().use { it.readText() }) }
}

@Composable
private fun SaveWordsStep(notes: NotesController, state: NotesState, clipboard: NoteClipboard, onClose: () -> Unit) {
    val scope = rememberCoroutineScope()
    val words = rememberNoteWords()
    val chosen = remember { notes.backupWords(words) }
    var result by remember { mutableStateOf<NotesResult?>(null) }
    var isBusy by remember { mutableStateOf(false) }

    if (chosen == null) {
        LaunchedEffect(Unit) { onClose() }
        return
    }
    Body(stringResource(R.string.notes_save_words_hint))
    if (!state.isTheOnlyPlace) {
        Body(stringResource(R.string.notes_change_if_known))
    }
    Text(text = chosen, fontSize = 20.sp, fontWeight = FontWeight.SemiBold, fontFamily = FontFamily.Monospace, color = LocalAikuColors.current.text)
    Primary(text = stringResource(R.string.notes_copy), onClick = { clipboard.copy(chosen) }, style = ButtonStyle.Outline)
    Problem(messageOf(result))
    Primary(
        text = stringResource(R.string.notes_words_saved),
        isBusy = isBusy,
        onClick = {
            isBusy = true
            scope.launch {
                result = notes.changePassphrase(NoteSecret.OnThisPhone, chosen)
                isBusy = false
                if (result == NotesResult.Done) onClose()
            }
        },
    )
}

@Composable
private fun ChoosePassphrase(notes: NotesController, isBusy: Boolean, title: Int = R.string.notes_passphrase_title, onChosen: (String) -> Unit) {
    val colors = LocalAikuColors.current
    val words = rememberNoteWords()
    var suggested by remember { mutableStateOf(NoteCrypto.randomWords(words)) }
    var typed by remember { mutableStateOf("") }
    var hasMismatch by remember { mutableStateOf(false) }
    val submit = {
        if (NoteCrypto.cleanPassphrase(typed) == NoteCrypto.cleanPassphrase(suggested)) onChosen(suggested) else hasMismatch = true
    }

    Text(text = stringResource(title), fontSize = 18.sp, fontWeight = FontWeight.Bold, color = colors.text)
    Body(stringResource(R.string.notes_passphrase_hint))
    Text(text = suggested, fontSize = 20.sp, fontWeight = FontWeight.SemiBold, fontFamily = FontFamily.Monospace, color = colors.text)
    LinkText(stringResource(R.string.notes_new_words)) {
        suggested = NoteCrypto.randomWords(words)
        typed = ""
        hasMismatch = false
    }
    SecretField(notes, typed, {
        typed = it
        hasMismatch = false
    }, stringResource(R.string.notes_type_again), submit)
    Problem(if (hasMismatch) stringResource(R.string.notes_mismatch) else null)
    Primary(text = stringResource(R.string.notes_continue), onClick = submit, isBusy = isBusy)
}

@Composable
private fun SetupSteps(
    notes: NotesController,
    state: NotesState,
    clipboard: NoteClipboard,
    confirm: (Cipher, (Cipher?) -> Unit) -> Unit,
    isReset: Boolean,
    given: NoteSecret?,
    onClose: () -> Unit,
) {
    val colors = LocalAikuColors.current
    val scope = rememberCoroutineScope()
    var current by remember { mutableStateOf<NoteSecret?>(null) }
    var made by remember { mutableStateOf(notes.newKey) }
    var result by remember { mutableStateOf<NotesResult?>(null) }
    var isBusy by remember { mutableStateOf(false) }
    var isSaved by remember { mutableStateOf(false) }
    var signsOut by remember { mutableStateOf(false) }
    val secret = current
    val new = made

    when {
        isReset && secret == null -> {
            Body(stringResource(R.string.notes_reset_intro))
            val check: (NoteSecret) -> Unit = { present ->
                isBusy = true
                scope.launch {
                    result = notes.checkReset(present)
                    isBusy = false
                    if (result == NotesResult.Done) {
                        current = present
                        result = null
                    }
                }
            }
            val confirmOnThisPhone: () -> Unit = {
                notes.deviceUnlockCipher()?.let { cipher ->
                    confirm(cipher) { confirmed ->
                        if (confirmed != null && notes.isOpenedByDevice(confirmed)) check(NoteSecret.OnThisPhone)
                    }
                }
            }
            if (!state.canUseDevice) {
                CurrentSecret(notes, result, isBusy, check)
            } else {
                Problem(messageOf(result))
                Primary(
                    text = stringResource(R.string.notes_continue),
                    onClick = { if (given == NoteSecret.OnThisPhone && state.isUnlocked) check(given) else confirmOnThisPhone() },
                    isBusy = isBusy,
                )
            }
        }
        new == null -> ChoosePassphrase(notes, isBusy, title = if (isReset) R.string.notes_choose_new else R.string.notes_passphrase_title) { passphrase ->
            if (!isBusy) {
                isBusy = true
                scope.launch {
                    made = notes.prepareKey(passphrase)
                    notes.newKey = made
                    notes.isNewKeyForReset = isReset
                    isBusy = false
                }
            }
        }
        else -> {
            if (isReset) {
                LifecycleEventEffect(Lifecycle.Event.ON_STOP) { current = null }
            }
            Text(text = stringResource(R.string.notes_recovery_title), fontSize = 18.sp, fontWeight = FontWeight.Bold, color = colors.text)
            Text(text = new.recoveryKey, fontSize = 18.sp, lineHeight = 26.sp, fontFamily = FontFamily.Monospace, color = colors.text)
            Primary(text = stringResource(R.string.notes_copy), onClick = { clipboard.copy(new.recoveryKey) }, style = ButtonStyle.Outline)
            Body(stringResource(R.string.notes_recovery_hint))
            Tick(stringResource(R.string.notes_saved_tick), isSaved) { isSaved = it }
            if (isReset) {
                Tick(stringResource(R.string.notes_sign_out_others), signsOut) { signsOut = it }
                Body(stringResource(R.string.notes_sign_out_others_hint))
                Body(stringResource(R.string.notes_change_passwords), isWarning = true)
            }
            Problem(messageOf(result))
            Primary(
                text = stringResource(R.string.notes_done),
                enabled = isSaved,
                isBusy = isBusy,
                onClick = {
                    isBusy = true
                    scope.launch {
                        val answer = if (secret != null) notes.reset(secret, new, signsOut) else notes.create(new)
                        isBusy = false
                        result = answer
                        if (answer == NotesResult.Done) onClose()
                    }
                },
            )
        }
    }
}

@Composable
private fun Tick(label: String, isTicked: Boolean, onChange: (Boolean) -> Unit) {
    val colors = LocalAikuColors.current
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(8.dp),
        modifier = Modifier.fillMaxWidth().clickable(role = Role.Checkbox) { onChange(!isTicked) },
    ) {
        Checkbox(checked = isTicked, onCheckedChange = onChange, colors = CheckboxDefaults.colors(checkedColor = colors.primary, checkmarkColor = colors.onPrimary))
        Text(text = label, fontSize = 14.sp, color = colors.text)
    }
}

@Composable
private fun ChangeSteps(notes: NotesController, given: NoteSecret?, onClose: () -> Unit) {
    val scope = rememberCoroutineScope()
    var current by remember { mutableStateOf(given) }
    var result by remember { mutableStateOf<NotesResult?>(null) }
    var isBusy by remember { mutableStateOf(false) }
    val secret = current

    if (secret == null) {
        CurrentSecret(notes, result, false) {
            current = it
            result = null
        }
        return
    }
    Body(stringResource(R.string.notes_change_if_known))
    ChoosePassphrase(notes, isBusy, title = R.string.notes_choose_new) { passphrase ->
        if (!isBusy) {
            isBusy = true
            scope.launch {
                val answer = notes.changePassphrase(secret, passphrase)
                isBusy = false
                result = answer
                if (answer == NotesResult.Done) onClose()
                if (answer == NotesResult.Wrong) current = null
            }
        }
    }
    Problem(messageOf(result))
    if (given != null) {
        LinkText(stringResource(R.string.notes_not_now), onClose)
    }
}

@Composable
private fun StartOverStep(notes: NotesController, onClose: () -> Unit) {
    val scope = rememberCoroutineScope()
    var typed by remember { mutableStateOf("") }
    var result by remember { mutableStateOf<NotesResult?>(null) }
    var isBusy by remember { mutableStateOf(false) }
    val isTyped = typed.trim() == DELETE_WORD

    Body(stringResource(R.string.notes_start_over_body), isWarning = true)
    SecretField(notes, typed, { typed = it }, DELETE_WORD, {}, isMasked = false)
    Problem(messageOf(result))
    Primary(
        text = stringResource(R.string.notes_start_over),
        style = ButtonStyle.Danger,
        enabled = isTyped,
        isBusy = isBusy,
        onClick = {
            isBusy = true
            scope.launch {
                val answer = notes.startOver()
                isBusy = false
                result = answer
                if (answer == NotesResult.Done) onClose()
            }
        },
    )
}
