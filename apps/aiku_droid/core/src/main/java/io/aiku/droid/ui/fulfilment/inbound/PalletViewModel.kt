package io.aiku.droid.ui.fulfilment.inbound

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import io.aiku.droid.data.api.FulfilmentInboundActionKey
import io.aiku.droid.data.api.FulfilmentInboundApi
import io.aiku.droid.data.api.GoodsInWriteStatus
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.Pallet
import io.aiku.droid.data.api.PalletAuditStart
import io.aiku.droid.data.api.PalletIncidentState
import io.aiku.droid.data.api.PalletLocationTarget
import io.aiku.droid.data.api.PalletStatus
import io.aiku.droid.data.api.PalletWrite
import io.aiku.droid.data.api.UnsureWrites
import io.aiku.droid.data.api.isUnsure
import io.aiku.droid.data.session.SessionRepository
import io.aiku.droid.ui.goodsin.GoodsInEvent
import io.aiku.droid.ui.goodsin.goodsInRefusal
import io.aiku.droid.ui.goodsout.GoodsOutProblem
import io.aiku.droid.ui.goodsout.problem
import java.util.UUID
import kotlinx.coroutines.Job
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch

data object StartAudit

data class PalletUiState(
    val pallet: Pallet? = null,
    val isLoading: Boolean = false,
    val isRefreshing: Boolean = false,
    val problem: GoodsOutProblem? = null,
    val isSessionExpired: Boolean = false,
    val working: Any? = null,
    val event: GoodsInEvent? = null,
    val writeErrors: Map<String, List<String>> = emptyMap(),
    val startedAudit: PalletAuditStart? = null,
) {
    val isWorking: Boolean get() = working != null
}

fun Pallet.incidentStates(): List<PalletIncidentState> = listOfNotNull(
    PalletIncidentState.Damaged.takeIf { can(FulfilmentInboundActionKey.DAMAGED) },
    PalletIncidentState.Lost.takeIf { can(FulfilmentInboundActionKey.LOST) },
)

private fun Pallet.seen(): Any = listOf(state, status, locationCode, openAuditId)

private fun PalletWrite.isDoneIn(pallet: Pallet): Boolean = when (this) {
    is PalletWrite.Move -> pallet.isAt(target)
    is PalletWrite.Incident -> pallet.status == PalletStatus.INCIDENT && pallet.state == state.key
    PalletWrite.BackToStoring -> pallet.status == PalletStatus.STORING
}

class PalletViewModel(
    private val api: FulfilmentInboundApi,
    private val sessions: SessionRepository,
    private val warehouseId: Long,
    private val palletId: Long,
    newRequestId: () -> String = { UUID.randomUUID().toString() },
) : ViewModel() {

    private val mutableState = MutableStateFlow(PalletUiState())
    val state: StateFlow<PalletUiState> = mutableState.asStateFlow()

    val finder = FulfilmentLocationFinder(
        api = api,
        token = ::token,
        warehouseId = warehouseId,
        scope = viewModelScope,
        onSessionExpired = ::expireSession,
    )

    private val unsureWrites = UnsureWrites(newRequestId)
    private var loadJob: Job? = null

    fun onStart() {
        if (loadJob?.isActive != true && !mutableState.value.isWorking) {
            load()
        }
    }

    fun retry() = load()

    fun refresh() {
        if (!mutableState.value.isWorking) {
            load(isPull = true)
        }
    }

    fun signInAgain() {
        sessions.end()
    }

    fun eventHandled() {
        mutableState.update { it.copy(event = null) }
    }

    fun clearWriteErrors() {
        finder.reset()
        mutableState.update { it.copy(writeErrors = emptyMap()) }
    }

    fun move(target: PalletLocationTarget) = act(PalletWrite.Move(target))

    fun setBackToStoring() = act(PalletWrite.BackToStoring)

    fun reportIncident(state: PalletIncidentState, message: String?) =
        act(PalletWrite.Incident(state = state, message = message?.trim()?.takeIf { it.isNotEmpty() }))

    fun startAudit() {
        val token = token() ?: return
        if (mutableState.value.pallet == null || mutableState.value.isWorking) {
            return
        }
        loadJob?.cancel()
        mutableState.update { it.copy(working = StartAudit, event = null, startedAudit = null, isLoading = false, isRefreshing = false) }

        viewModelScope.launch {
            when (val result = sent(StartAudit) { requestId -> api.startPalletAudit(token, warehouseId, palletId, requestId) }) {
                is GoodsOutResult.Loaded -> mutableState.update {
                    it.copy(
                        working = null,
                        startedAudit = result.value,
                        event = GoodsInEvent.Done(action = StartAudit, message = result.value.message, isNothingChanged = false),
                    )
                }
                GoodsOutResult.SessionExpired -> mutableState.update { it.copy(working = null, isSessionExpired = true) }
                else -> {
                    val openAuditId = reread(token)?.openAuditId?.takeIf { result.isUnsure }
                    if (openAuditId != null) {
                        unsureWrites.settled(StartAudit)
                    }
                    mutableState.update {
                        it.copy(
                            working = null,
                            startedAudit = openAuditId?.let { auditId -> PalletAuditStart(auditId = auditId, message = null) },
                            event = if (openAuditId == null) result.goodsInRefusal() else GoodsInEvent.Done(action = StartAudit, message = null, isNothingChanged = true),
                        )
                    }
                }
            }
        }
    }

    fun auditOpened() {
        mutableState.update { it.copy(startedAudit = null) }
    }

    private fun act(write: PalletWrite) {
        val token = token() ?: return
        if (mutableState.value.pallet == null || mutableState.value.isWorking) {
            return
        }
        loadJob?.cancel()
        mutableState.update { it.copy(working = write, event = null, isLoading = false, isRefreshing = false, writeErrors = emptyMap()) }

        viewModelScope.launch {
            val isRepeated = unsureWrites.isUnsure(write)
            when (val result = sent(write) { requestId -> api.writePallet(token, warehouseId, palletId, write, requestId) }) {
                is GoodsOutResult.Loaded -> {
                    val pallet = (if (isRepeated) reread(token) else null) ?: result.value.pallet.also(::nowSeen)
                    finish(pallet, GoodsInEvent.Done(action = write, message = result.value.message, isNothingChanged = result.value.status == GoodsInWriteStatus.NOTHING_CHANGED))
                }
                GoodsOutResult.SessionExpired -> mutableState.update { it.copy(working = null, isSessionExpired = true) }
                else -> {
                    val pallet = reread(token)
                    if (pallet != null && write.isDoneIn(pallet)) {
                        unsureWrites.settled(write)
                        finish(pallet, GoodsInEvent.Done(action = write, message = null, isNothingChanged = true))
                    } else {
                        mutableState.update {
                            it.copy(
                                working = null,
                                writeErrors = (result as? GoodsOutResult.Invalid)?.errors.orEmpty(),
                                event = result.goodsInRefusal(),
                            )
                        }
                    }
                }
            }
        }
    }

    private suspend fun <T> sent(write: Any, send: suspend (String) -> GoodsOutResult<T>): GoodsOutResult<T> {
        val seen = mutableState.value.pallet?.seen()
        val requestId = unsureWrites.requestIdFor(write)
        unsureWrites.sending(write, requestId, seen)
        val result = send(requestId)
        unsureWrites.answered(write, requestId, result, seen)
        return result
    }

    private fun finish(pallet: Pallet, done: GoodsInEvent.Done) {
        finder.reset()
        mutableState.update { it.copy(pallet = pallet, working = null, problem = null, event = done) }
    }

    private fun nowSeen(pallet: Pallet) = unsureWrites.nowSeen(pallet.seen())

    private suspend fun reread(token: String): Pallet? =
        when (val result = api.pallet(token, warehouseId, palletId)) {
            is GoodsOutResult.Loaded -> {
                nowSeen(result.value)
                mutableState.update { it.copy(pallet = result.value, problem = null) }
                result.value
            }
            GoodsOutResult.SessionExpired -> {
                expireSession()
                null
            }
            else -> null
        }

    private fun load(isPull: Boolean = false) {
        val token = token() ?: return
        loadJob?.cancel()
        mutableState.update { it.copy(isLoading = true, isRefreshing = isPull, problem = null) }

        loadJob = viewModelScope.launch {
            when (val result = api.pallet(token, warehouseId, palletId)) {
                is GoodsOutResult.Loaded -> {
                    nowSeen(result.value)
                    mutableState.update { it.copy(pallet = result.value, isLoading = false, isRefreshing = false) }
                }
                GoodsOutResult.SessionExpired -> mutableState.update { it.copy(isLoading = false, isRefreshing = false, isSessionExpired = true) }
                else -> mutableState.update { it.copy(isLoading = false, isRefreshing = false, problem = result.problem()) }
            }
        }
    }

    private fun token(): String? = sessions.session.value?.token

    private fun expireSession() {
        mutableState.update { it.copy(isSessionExpired = true) }
    }
}
