package io.aiku.droid

import android.content.Context
import android.content.Intent
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.lifecycle.lifecycleScope
import androidx.lifecycle.repeatOnLifecycle
import androidx.lifecycle.viewmodel.compose.viewModel
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import io.aiku.droid.data.offline.SyncReason
import io.aiku.droid.data.session.StaffSession
import io.aiku.droid.data.settings.AppLanguage
import io.aiku.droid.data.settings.DeviceAppLocales
import io.aiku.droid.push.OfflineOpen
import io.aiku.droid.push.PushData
import io.aiku.droid.ui.login.LoginScreen
import io.aiku.droid.ui.login.LoginViewModel
import io.aiku.droid.ui.scan.HardwareScanKeys
import io.aiku.droid.ui.scan.HardwareScanWindowCallback
import io.aiku.droid.ui.splash.StartupDestination
import io.aiku.droid.ui.splash.StartupSplash
import io.aiku.droid.ui.splash.StartupSplashViewModel
import io.aiku.droid.ui.theme.AikuDroidTheme
import io.aiku.droid.ui.update.UpdateRequiredScreen
import io.aiku.droid.update.AppUpdate
import kotlinx.coroutines.launch

fun startupDestinationOf(update: AppUpdate, session: StaffSession?, isShellReady: Boolean): StartupDestination = when {
    update is AppUpdate.Required -> StartupDestination.UpdateRequired
    session == null -> StartupDestination.SignIn
    !isShellReady -> StartupDestination.Undecided
    else -> StartupDestination.SignedIn
}

abstract class AikuActivity : ComponentActivity() {

    protected val coreContainer: CoreContainer get() = (application as AikuApplication).coreContainer

    private lateinit var shownLanguage: AppLanguage

    @Composable
    protected abstract fun SignedInContent(session: StaffSession)

    @Composable
    protected open fun isShellReady(session: StaffSession): Boolean = true

    override fun attachBaseContext(newBase: Context) {
        super.attachBaseContext(DeviceAppLocales.localised(newBase))
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        val container = coreContainer
        container.language.refresh()
        shownLanguage = container.language.current.value
        recreateWhenLanguageChanges()
        enableEdgeToEdge()
        if (savedInstanceState == null) {
            receivePushTap(intent)
        }
        window.callback = HardwareScanWindowCallback(
            delegate = window.callback,
            keys = HardwareScanKeys(container.scans),
            isTextFieldFocused = { currentFocus?.onCheckIsTextEditor() == true },
        )
        val isFreshLaunch = savedInstanceState == null
        setContent {
            val appearance by container.settings.appearance.collectAsStateWithLifecycle()
            val update by container.appVersions.update.collectAsStateWithLifecycle()
            val splash: StartupSplashViewModel = viewModel(
                factory = viewModelFactory {
                    initializer { StartupSplashViewModel(isFreshLaunch) }
                },
            )
            val splashState by splash.state.collectAsStateWithLifecycle()
            if (splashState.isVisible) {
                val destination = currentStartupDestination(update)
                LaunchedEffect(destination) { splash.onDestination(destination) }
            }
            AikuDroidTheme(appearance = appearance) {
                StartupSplash(state = splashState) {
                    when (val current = update) {
                        is AppUpdate.Required -> UpdateRequiredScreen(update = current)
                        else -> SignInOrApp()
                    }
                }
            }
        }
    }

    override fun onStart() {
        super.onStart()
        val container = coreContainer
        container.appVersions.check()
        container.accountLanguage.onForeground()
        container.offlineWork.syncNow(SyncReason.FOREGROUND)
        container.liveUpdates.onForeground()
    }

    override fun onStop() {
        super.onStop()
        coreContainer.liveUpdates.onBackground()
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        receivePushTap(intent)
    }

    private fun recreateWhenLanguageChanges() {
        lifecycleScope.launch {
            repeatOnLifecycle(Lifecycle.State.STARTED) {
                coreContainer.language.current.collect {
                    if (coreContainer.language.mustRecreate(shown = shownLanguage)) {
                        recreate()
                    }
                }
            }
        }
    }

    private fun receivePushTap(intent: Intent?) {
        if (intent == null || (intent.flags and Intent.FLAG_ACTIVITY_LAUNCHED_FROM_HISTORY) != 0) {
            return
        }
        val extras = intent.extras ?: return
        if (extras.getString(OfflineOpen.EXTRA) == OfflineOpen.RESOLVE_CONFLICTS) {
            coreContainer.offlineOpenRequests.request()
            intent.replaceExtras(Bundle())
            return
        }
        val pushOpen = PushData.openOf(PushData.keys.associateWith { extras.getString(it) }) ?: return
        coreContainer.pushInbox.receive(pushOpen)
        intent.replaceExtras(Bundle())
    }

    @Composable
    private fun currentStartupDestination(update: AppUpdate): StartupDestination {
        val session by coreContainer.sessions.session.collectAsStateWithLifecycle()
        val signedInSession = session
        val isReady = signedInSession != null && update !is AppUpdate.Required && isShellReady(signedInSession)
        return startupDestinationOf(update = update, session = signedInSession, isShellReady = isReady)
    }

    @Composable
    private fun SignInOrApp() {
        val container = coreContainer
        val session by container.sessions.session.collectAsStateWithLifecycle()
        val signedInSession = session

        if (signedInSession == null) {
            val loginViewModel: LoginViewModel = viewModel(
                factory = viewModelFactory {
                    initializer { LoginViewModel(container.authApi, container.sessions, container.deviceName) }
                },
            )
            val state by loginViewModel.state.collectAsStateWithLifecycle()
            val language by container.language.current.collectAsStateWithLifecycle()
            LoginScreen(state = state, actions = loginViewModel, language = language, onChooseLanguage = container.accountLanguage::choose)
        } else {
            SignedInContent(session = signedInSession)
        }
    }
}
