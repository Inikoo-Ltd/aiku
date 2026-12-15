package io.aiku.droid.ui.verba

import android.Manifest
import android.content.ActivityNotFoundException
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.provider.Settings
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.lifecycle.compose.LifecycleResumeEffect
import io.aiku.droid.R
import io.aiku.droid.ui.components.ButtonLook
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.ConfirmDialog

enum class VerbaCallAsk { Microphone, Camera, NearbyDevices }

data class VerbaPermissionPrompt(val ask: VerbaCallAsk, val isBlocked: Boolean)

class VerbaCallPermissions internal constructor(private val context: Context) {
    var prompt: VerbaPermissionPrompt? by mutableStateOf(null)
        internal set

    internal var pending: (() -> Unit)? = null
    internal var onRefused: (() -> Unit)? = null
    internal var launch: (Array<String>) -> Unit = {}

    fun withMicrophone(onRefused: () -> Unit = {}, action: () -> Unit) {
        this.onRefused = onRefused
        pending = action
        val nearby = VerbaCallRules.nearbyDevicesPermission()
        when {
            !VerbaCallEngine.hasPermission(context, Manifest.permission.RECORD_AUDIO) -> prompt = VerbaPermissionPrompt(VerbaCallAsk.Microphone, isBlocked = false)
            nearby != null && !VerbaCallEngine.hasPermission(context, nearby) && !hasAskedNearbyDevices -> prompt = VerbaPermissionPrompt(VerbaCallAsk.NearbyDevices, isBlocked = false)
            else -> runPending()
        }
    }

    fun withCamera(action: () -> Unit) {
        onRefused = null
        pending = action
        if (VerbaCallEngine.hasCamera(context)) {
            runPending()
        } else {
            prompt = VerbaPermissionPrompt(VerbaCallAsk.Camera, isBlocked = false)
        }
    }

    internal fun confirm() {
        val current = prompt ?: return
        if (current.isBlocked) {
            openAppSettings()
            return
        }
        prompt = null
        val nearby = VerbaCallRules.nearbyDevicesPermission()
        val asked = when (current.ask) {
            VerbaCallAsk.Microphone -> listOfNotNull(Manifest.permission.RECORD_AUDIO, nearby?.takeUnless { hasAskedNearbyDevices })
            VerbaCallAsk.Camera -> listOf(Manifest.permission.CAMERA)
            VerbaCallAsk.NearbyDevices -> listOfNotNull(nearby)
        }
        if (nearby != null && nearby in asked) {
            hasAskedNearbyDevices = true
        }
        launch(asked.toTypedArray())
    }

    internal fun dismiss() {
        val current = prompt ?: return
        prompt = null
        when (current.ask) {
            VerbaCallAsk.NearbyDevices -> {
                hasAskedNearbyDevices = true
                runPending()
            }
            VerbaCallAsk.Microphone -> refuse()
            VerbaCallAsk.Camera -> pending = null
        }
    }

    internal var lastAsk: VerbaCallAsk? = null

    internal fun resolve(ask: VerbaCallAsk?) {
        when (ask) {
            VerbaCallAsk.Microphone -> if (VerbaCallEngine.hasPermission(context, Manifest.permission.RECORD_AUDIO)) {
                runPending()
            } else {
                prompt = VerbaPermissionPrompt(VerbaCallAsk.Microphone, isBlocked = true)
            }
            VerbaCallAsk.Camera -> if (VerbaCallEngine.hasCamera(context)) {
                runPending()
            } else {
                prompt = VerbaPermissionPrompt(VerbaCallAsk.Camera, isBlocked = true)
            }
            VerbaCallAsk.NearbyDevices -> runPending()
            null -> Unit
        }
    }

    internal fun recheckAfterSettings() {
        val current = prompt?.takeIf { it.isBlocked } ?: return
        val isGranted = when (current.ask) {
            VerbaCallAsk.Microphone -> VerbaCallEngine.hasPermission(context, Manifest.permission.RECORD_AUDIO)
            VerbaCallAsk.Camera -> VerbaCallEngine.hasCamera(context)
            VerbaCallAsk.NearbyDevices -> true
        }
        if (isGranted) {
            prompt = null
            runPending()
        }
    }

    private fun runPending() {
        val action = pending
        pending = null
        onRefused = null
        action?.invoke()
    }

    private fun refuse() {
        val refused = onRefused
        pending = null
        onRefused = null
        refused?.invoke()
    }

    private fun openAppSettings() {
        try {
            context.startActivity(Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.fromParts("package", context.packageName, null)).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK))
        } catch (exception: ActivityNotFoundException) {
            context.startActivity(Intent(Settings.ACTION_SETTINGS).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK))
        }
    }

    private companion object {
        var hasAskedNearbyDevices = false
    }
}

@Composable
fun rememberCallPermissions(): VerbaCallPermissions {
    val context = LocalContext.current
    val permissions = remember(context) { VerbaCallPermissions(context) }
    val launcher = rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { permissions.resolve(permissions.lastAsk) }
    permissions.launch = { asked ->
        permissions.lastAsk = when {
            Manifest.permission.RECORD_AUDIO in asked -> VerbaCallAsk.Microphone
            Manifest.permission.CAMERA in asked -> VerbaCallAsk.Camera
            else -> VerbaCallAsk.NearbyDevices
        }
        if (asked.isEmpty()) permissions.resolve(permissions.lastAsk) else launcher.launch(asked)
    }
    LifecycleResumeEffect(permissions) {
        permissions.recheckAfterSettings()
        onPauseOrDispose { }
    }
    VerbaCallPermissionDialog(permissions)
    return permissions
}

@Composable
private fun VerbaCallPermissionDialog(permissions: VerbaCallPermissions) {
    val prompt = permissions.prompt ?: return
    val (title, body) = when (prompt.ask) {
        VerbaCallAsk.Microphone -> if (prompt.isBlocked) {
            R.string.verba_call_microphone_blocked_title to R.string.verba_call_microphone_blocked_body
        } else {
            R.string.verba_call_allow_microphone_title to R.string.verba_call_allow_microphone_body
        }
        VerbaCallAsk.Camera -> if (prompt.isBlocked) {
            R.string.verba_call_camera_blocked_title to R.string.verba_call_camera_blocked_body
        } else {
            R.string.verba_call_allow_camera_title to R.string.verba_call_allow_camera_body
        }
        VerbaCallAsk.NearbyDevices -> R.string.verba_call_allow_nearby_title to R.string.verba_call_allow_nearby_body
    }
    ConfirmDialog(
        title = stringResource(title),
        body = stringResource(body),
        confirmLabel = stringResource(if (prompt.isBlocked) R.string.verba_call_open_settings else R.string.verba_call_continue),
        onConfirm = permissions::confirm,
        onDismiss = permissions::dismiss,
        dismissLabel = stringResource(R.string.verba_call_not_now),
        confirmLook = ButtonLook(ButtonStyle.Primary, null),
    )
}
