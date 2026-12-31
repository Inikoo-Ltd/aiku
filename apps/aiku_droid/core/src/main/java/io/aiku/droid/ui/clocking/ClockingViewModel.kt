package io.aiku.droid.ui.clocking

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import io.aiku.droid.data.api.ClockingApi
import io.aiku.droid.data.api.ClockingEvent
import io.aiku.droid.data.api.ClockingNoteResult
import io.aiku.droid.data.api.ClockingResult
import io.aiku.droid.data.api.ClockingStatus
import io.aiku.droid.data.api.QrClockingRequest
import io.aiku.droid.data.api.QrClockingResult
import io.aiku.droid.data.cache.CachedScreens
import io.aiku.droid.data.cache.ScreenCache
import io.aiku.droid.data.session.SessionRepository
import kotlinx.coroutines.Job
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.distinctUntilChanged
import kotlinx.coroutines.flow.map
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch
import java.time.Duration
import java.time.Instant
import java.time.LocalDate
import java.time.YearMonth
import java.util.UUID

class ClockingViewModel(
    private val clockingApi: ClockingApi,
    private val sessions: SessionRepository,
    private val cache: ScreenCache,
    private val onClockedOut: () -> Unit = {},
    private val now: () -> Instant = Instant::now,
    private val newRequestId: () -> String = { UUID.randomUUID().toString() },
) : ViewModel(), ClockingController {

    private val mutableState = MutableStateFlow(ClockingUiState())
    override val state: StateFlow<ClockingUiState> = mutableState.asStateFlow()

    private val mutableSessionExpired = MutableStateFlow(false)
    val isSessionExpired: StateFlow<Boolean> = mutableSessionExpired.asStateFlow()

    private var statusJob: Job? = null
    private var weekJob: Job? = null
    private var dayJob: Job? = null
    private var shiftsJob: Job? = null

    private data class UnsureScan(val requestId: String, val clockingBefore: Long?)

    private var unsureScan: UnsureScan? = null
    private var confirmedClockingId: Long? = null

    init {
        viewModelScope.launch {
            sessions.session
                .map { it?.token }
                .distinctUntilChanged()
                .collect { token ->
                    listOfNotNull(statusJob, weekJob, dayJob, shiftsJob).forEach { it.cancel() }
                    unsureScan = null
                    confirmedClockingId = null
                    mutableState.value = ClockingUiState()
                    mutableSessionExpired.value = false
                    if (token != null) {
                        refresh()
                    }
                }
        }
    }

    override fun refresh(isPull: Boolean) {
        val token = currentToken() ?: return
        statusJob?.cancel()
        mutableState.update { it.copy(isLoadingStatus = true, isRefreshing = isPull || it.isStatusCached) }

        statusJob = viewModelScope.launch {
            if (mutableState.value.status == null) {
                showCachedCopy()
            }
            launch { loadStatus(token) }
            launch {
                when (val result = clockingApi.timesheets(token, from = null, to = null)) {
                    is ClockingResult.Loaded -> mutableState.update { it.copy(thisWeek = result.value) }
                    ClockingResult.SessionExpired -> expireSession()
                    else -> Unit
                }
            }
        }
    }

    private suspend fun loadStatus(token: String) {
        when (val result = clockingApi.clocking(token)) {
            is ClockingResult.Loaded -> {
                forgetUnsureScanSeenIn(result.value)
                mutableState.update {
                    it.copy(status = result.value, isLoadingStatus = false, isRefreshing = false, statusProblem = null, statusCachedAt = null, statusFetchedAt = now())
                }
            }
            ClockingResult.SessionExpired -> expireSession()
            else -> mutableState.update { it.copy(isLoadingStatus = false, isRefreshing = false, statusProblem = problemOf(result)) }
        }
    }

    private fun forgetUnsureScanSeenIn(status: ClockingStatus) {
        val scan = unsureScan ?: return
        val latest = status.latestClocking ?: return
        val isSeen = if (scan.clockingBefore == null) latest.isRecent() else latest.id != scan.clockingBefore
        if (isSeen) {
            unsureScan = null
        }
    }

    private fun ClockingEvent.isRecent(): Boolean =
        parseClockingInstant(clockedAt)?.let { Duration.between(it, now()).abs() < JUST_CLOCKED } == true

    override fun loadWeek(from: LocalDate?, isPull: Boolean) {
        loadPeriod(from = from, to = from?.plusDays(DAYS_AFTER_MONDAY), month = null, isPull = isPull)
    }

    override fun loadMonth(month: YearMonth, isPull: Boolean) {
        loadPeriod(from = month.atDay(1), to = month.atEndOfMonth(), month = month, isPull = isPull)
    }

    private fun loadPeriod(from: LocalDate?, to: LocalDate?, month: YearMonth?, isPull: Boolean) {
        val token = currentToken() ?: return
        weekJob?.cancel()
        mutableState.update { current ->
            val kept = current.week.takeIf { it.requestedFrom == from && it.requestedMonth == month && it.period != null }
            current.copy(
                week = TimesheetWeekState(
                    requestedFrom = from,
                    requestedMonth = month,
                    period = kept?.period,
                    isLoading = true,
                    isRefreshing = isPull,
                    cachedAt = kept?.cachedAt,
                    fetchedAt = kept?.fetchedAt,
                ),
            )
        }

        weekJob = viewModelScope.launch {
            when (val result = clockingApi.timesheets(token, from = from, to = to)) {
                is ClockingResult.Loaded -> mutableState.update { current ->
                    current.copy(
                        week = current.week.copy(period = result.value, isLoading = false, isRefreshing = false, problem = null, cachedAt = null, fetchedAt = now()),
                        thisWeek = if (from == null && month == null) result.value else current.thisWeek,
                    )
                }
                ClockingResult.SessionExpired -> expireSession()
                else -> {
                    val cached = if (from == null && month == null) cache.read(CachedScreens.USER_SCOPED, CachedScreens.clockingThisWeek) else null
                    mutableState.update { current ->
                        val shownFromCache = cached?.takeIf { current.week.period == null }
                        current.copy(
                            week = current.week.copy(
                                period = current.week.period ?: shownFromCache?.value,
                                cachedAt = shownFromCache?.fetchedAt ?: current.week.cachedAt,
                                isLoading = false,
                                isRefreshing = false,
                                problem = problemOf(result),
                            ),
                        )
                    }
                }
            }
        }
    }

    override fun loadDay(date: LocalDate, isPull: Boolean) {
        val token = currentToken() ?: return
        dayJob?.cancel()
        mutableState.update { current ->
            val keptTimesheet = current.day?.takeIf { it.date == date }?.timesheet
            current.copy(day = TimesheetDayState(date = date, timesheet = keptTimesheet, isLoading = true, isRefreshing = isPull))
        }

        dayJob = viewModelScope.launch {
            when (val result = clockingApi.timesheets(token, from = date, to = date)) {
                is ClockingResult.Loaded -> mutableState.update { current ->
                    val timesheet = result.value.timesheets.firstOrNull { it.date == date.toString() }
                    current.copy(day = TimesheetDayState(date = date, timesheet = timesheet, isLoading = false))
                }
                ClockingResult.SessionExpired -> expireSession()
                else -> mutableState.update { current ->
                    current.copy(day = current.day?.copy(isLoading = false, isRefreshing = false, problem = problemOf(result)))
                }
            }
        }
    }

    override fun loadShifts() {
        val token = currentToken() ?: return
        shiftsJob?.cancel()
        mutableState.update { it.copy(shifts = ShiftsState.Loading) }

        shiftsJob = viewModelScope.launch {
            when (val result = clockingApi.shifts(token)) {
                is ClockingResult.Loaded -> mutableState.update { it.copy(shifts = ShiftsState.Loaded(result.value)) }
                ClockingResult.SessionExpired -> expireSession()
                else -> mutableState.update { it.copy(shifts = ShiftsState.Failed) }
            }
        }
    }

    override fun prepareScan(setup: ClockingScanSetup) {
        mutableState.update { it.copy(scanSetup = setup, scan = ClockingScanState.Waiting, note = ClockingNoteState.Idle) }
    }

    override fun restartScan() {
        mutableState.update { it.copy(scan = ClockingScanState.Waiting, note = ClockingNoteState.Idle) }
    }

    override fun clockInWithQr(qrCode: String) {
        val token = currentToken() ?: return
        if (mutableState.value.scan != ClockingScanState.Waiting) {
            return
        }
        mutableState.update { it.copy(scan = ClockingScanState.Sending(qrCode)) }

        viewModelScope.launch {
            if (unsureScan != null) {
                loadStatus(token)
            }
            val status = mutableState.value.actionableStatus
            val unconfirmed = status?.latestClocking?.takeIf { it.id != confirmedClockingId && it.isRecent() }
            if (status != null && unconfirmed != null) {
                mutableState.update {
                    it.copy(scan = ClockingScanState.Confirming(qrCode = qrCode, clockedAt = unconfirmed.clockedAt, isClockedIn = status.isClockedIn))
                }
            } else {
                sendScan(token, qrCode)
            }
        }
    }

    override fun confirmScan() {
        val token = currentToken() ?: return
        val confirming = mutableState.value.scan as? ClockingScanState.Confirming ?: return
        confirmedClockingId = mutableState.value.status?.latestClocking?.id
        mutableState.update { it.copy(scan = ClockingScanState.Sending(confirming.qrCode)) }
        viewModelScope.launch { sendScan(token, confirming.qrCode) }
    }

    private suspend fun sendScan(token: String, qrCode: String) {
        val setup = mutableState.value.scanSetup
        val earlierScan = unsureScan
        val sentScan = earlierScan ?: UnsureScan(requestId = newRequestId(), clockingBefore = mutableState.value.actionableStatus?.latestClocking?.id)
        unsureScan = sentScan
        val request = QrClockingRequest(
            qrCode = qrCode,
            latitude = setup.coordinates?.latitude,
            longitude = setup.coordinates?.longitude,
            workScheduleId = setup.workScheduleId,
        )
        val scan = when (val result = clockingApi.clockWithQr(token, request, sentScan.requestId)) {
            is QrClockingResult.Recorded -> ClockingScanState.Recorded(result.result)
            is QrClockingResult.Refused -> ClockingScanState.Refused(qrCode = qrCode, message = result.message)
            QrClockingResult.Unreachable -> ClockingScanState.Offline
            is QrClockingResult.ServerError -> ClockingScanState.Failed(result.statusCode)
            QrClockingResult.SessionExpired -> {
                expireSession()
                ClockingScanState.Waiting
            }
        }
        val isStillUnsure = scan == ClockingScanState.Offline || scan is ClockingScanState.Failed
        if (scan is ClockingScanState.Recorded || (!isStillUnsure && earlierScan == null)) {
            unsureScan = null
        }
        mutableState.update { it.copy(scan = scan) }
        if (scan is ClockingScanState.Recorded) {
            confirmedClockingId = scan.result.clocking.id
            refresh()
            if (scan.result.clocking.isClockOut) {
                onClockedOut()
            }
        } else if (isStillUnsure) {
            refresh()
        }
    }

    override fun saveNote(clockingId: Long, note: String) {
        val token = currentToken() ?: return
        if (mutableState.value.note == ClockingNoteState.Saving) {
            return
        }
        mutableState.update { it.copy(note = ClockingNoteState.Saving) }

        viewModelScope.launch {
            val noteState = when (val result = clockingApi.saveNote(token, clockingId, note.trim().ifEmpty { null })) {
                is ClockingNoteResult.Saved -> ClockingNoteState.Saved
                ClockingNoteResult.Unreachable -> ClockingNoteState.Failed(ClockingProblem.Offline)
                ClockingNoteResult.Refused, is ClockingNoteResult.ServerError -> ClockingNoteState.Failed(ClockingProblem.ServerError)
                ClockingNoteResult.SessionExpired -> {
                    expireSession()
                    ClockingNoteState.Idle
                }
            }
            mutableState.update { it.copy(note = noteState) }
            if (noteState == ClockingNoteState.Saved) {
                refresh()
            }
        }
    }

    private suspend fun showCachedCopy() {
        val status = cache.read(CachedScreens.USER_SCOPED, CachedScreens.clockingStatus)
        val thisWeek = cache.read(CachedScreens.USER_SCOPED, CachedScreens.clockingThisWeek)
        mutableState.update { current ->
            val cachedStatus = status?.takeIf { current.status == null }
            current.copy(
                status = current.status ?: cachedStatus?.value,
                statusCachedAt = cachedStatus?.fetchedAt ?: current.statusCachedAt,
                thisWeek = current.thisWeek ?: thisWeek?.value,
                isRefreshing = current.isRefreshing || cachedStatus != null,
            )
        }
    }

    private fun currentToken(): String? = sessions.session.value?.token

    private fun expireSession() {
        mutableSessionExpired.value = true
    }

    private fun problemOf(result: ClockingResult<*>): ClockingProblem =
        if (result == ClockingResult.Unreachable) ClockingProblem.Offline else ClockingProblem.ServerError

    private companion object {
        const val DAYS_AFTER_MONDAY = 6L
        val JUST_CLOCKED: Duration = Duration.ofMinutes(10)
    }
}
