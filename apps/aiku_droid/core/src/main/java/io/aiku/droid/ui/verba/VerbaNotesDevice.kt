package io.aiku.droid.ui.verba

import android.annotation.SuppressLint
import android.content.ClipData
import android.content.ClipDescription
import android.content.ClipboardManager
import android.content.Context
import android.hardware.biometrics.BiometricManager
import android.hardware.biometrics.BiometricPrompt
import android.os.Build
import android.os.CancellationSignal
import android.os.PersistableBundle
import android.text.InputType
import android.view.View
import android.view.WindowManager
import android.view.inputmethod.EditorInfo
import androidx.activity.compose.LocalActivity
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberUpdatedState
import androidx.compose.ui.ExperimentalComposeUiApi
import androidx.compose.ui.platform.InterceptPlatformTextInput
import androidx.compose.ui.platform.LocalView
import androidx.compose.ui.res.stringResource
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.compose.LocalLifecycleOwner
import io.aiku.droid.R
import io.aiku.droid.data.notes.NotesController
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import java.security.MessageDigest
import javax.crypto.Cipher

private const val CLEAR_AFTER_MILLIS = 30_000L

class NoteClipboard(private val context: Context, private val scope: CoroutineScope) {

    private var clearing: Job? = null

    fun copy(text: String) {
        val clipboard = context.getSystemService(ClipboardManager::class.java) ?: return
        val clip = ClipData.newPlainText("", text)
        clip.description.extras = PersistableBundle().apply { putBoolean(SENSITIVE, true) }
        clipboard.setPrimaryClip(clip)
        clearing?.cancel()
        val copied = digestOf(text)
        clearing = scope.launch {
            delay(CLEAR_AFTER_MILLIS)
            clear(clipboard, copied)
        }
    }

    private fun digestOf(text: String) = MessageDigest.getInstance("SHA-256").digest(text.toByteArray(Charsets.UTF_8))

    // Android 10+ hides the clipboard from an app in the background: what cannot be read is cleared.
    private fun clear(clipboard: ClipboardManager, copied: ByteArray) {
        val shown = clipboard.primaryClip?.takeIf { it.itemCount > 0 }?.getItemAt(0)?.text?.toString()
        if (shown != null && !digestOf(shown).contentEquals(copied)) {
            return
        }
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) {
            clipboard.clearPrimaryClip()
        } else {
            clipboard.setPrimaryClip(ClipData.newPlainText("", ""))
        }
    }

    private companion object {
        val SENSITIVE = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) ClipDescription.EXTRA_IS_SENSITIVE else "android.content.extra.IS_SENSITIVE"
    }
}

@Composable
fun SecureNotesWindow() {
    val activity = LocalActivity.current
    val view = LocalView.current
    DisposableEffect(activity, view) {
        val autofill = view.importantForAutofill
        activity?.window?.addFlags(WindowManager.LayoutParams.FLAG_SECURE)
        view.importantForAutofill = View.IMPORTANT_FOR_AUTOFILL_NO_EXCLUDE_DESCENDANTS
        onDispose {
            activity?.window?.clearFlags(WindowManager.LayoutParams.FLAG_SECURE)
            view.importantForAutofill = autofill
        }
    }
}

@OptIn(ExperimentalComposeUiApi::class)
@Composable
fun PrivateInput(isPrivate: Boolean = true, content: @Composable () -> Unit) {
    val hasSuggestions by rememberUpdatedState(!isPrivate)
    InterceptPlatformTextInput(
        interceptor = { request, next ->
            next.startInputMethod { attributes ->
                request.createInputConnection(attributes).also {
                    attributes.imeOptions = attributes.imeOptions or EditorInfo.IME_FLAG_NO_PERSONALIZED_LEARNING
                    if (!hasSuggestions) attributes.inputType = attributes.inputType or InputType.TYPE_TEXT_FLAG_NO_SUGGESTIONS
                }
            }
        },
        content = content,
    )
}

@SuppressLint("MissingPermission")
@Composable
fun rememberDeviceConfirm(notes: NotesController): (Cipher, (Cipher?) -> Unit) -> Unit {
    val activity = LocalActivity.current
    val lifecycle = LocalLifecycleOwner.current.lifecycle
    val title = stringResource(R.string.notes_confirm_device)
    val cancel = stringResource(R.string.dialog_cancel)
    val cancellation = remember(notes) { CancellationSignal() }
    DisposableEffect(notes) {
        onDispose {
            cancellation.cancel()
            notes.isConfirmingDevice = false
        }
    }
    return confirm@{ cipher, then ->
        if (activity == null || notes.isConfirmingDevice || Build.VERSION.SDK_INT < Build.VERSION_CODES.P) {
            then(null)
            return@confirm
        }
        notes.isConfirmingDevice = true
        val answer = { confirmed: Cipher? ->
            notes.isConfirmingDevice = false
            then(confirmed)
            if (confirmed == null && !lifecycle.currentState.isAtLeast(Lifecycle.State.STARTED)) {
                notes.lock()
            }
        }
        val prompt = BiometricPrompt.Builder(activity).setTitle(title)
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.R) {
            prompt.setAllowedAuthenticators(BiometricManager.Authenticators.BIOMETRIC_STRONG or BiometricManager.Authenticators.DEVICE_CREDENTIAL)
        } else {
            prompt.setNegativeButton(cancel, activity.mainExecutor) { _, _ -> answer(null) }
        }
        prompt.build().authenticate(
            BiometricPrompt.CryptoObject(cipher),
            cancellation,
            activity.mainExecutor,
            object : BiometricPrompt.AuthenticationCallback() {
                override fun onAuthenticationSucceeded(result: BiometricPrompt.AuthenticationResult?) = answer(result?.cryptoObject?.cipher)

                override fun onAuthenticationError(errorCode: Int, errString: CharSequence?) = answer(null)
            },
        )
    }
}
