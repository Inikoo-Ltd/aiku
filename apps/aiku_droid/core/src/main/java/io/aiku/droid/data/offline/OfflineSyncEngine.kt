package io.aiku.droid.data.offline

import io.aiku.droid.data.session.SessionRepository
import kotlinx.coroutines.NonCancellable
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock
import kotlinx.coroutines.withContext
import kotlinx.serialization.json.JsonObject
import java.time.Instant
import java.util.UUID
import kotlin.coroutines.CoroutineContext
import kotlin.coroutines.EmptyCoroutineContext

enum class SyncRunStatus { COMPLETE, RETRY, STOPPED }

data class SyncRunOutcome(val status: SyncRunStatus, val newlyNeedingYou: Int = 0, val hasMore: Boolean = false, val undoneTooLate: Int = 0)

class OfflineSyncEngine(
    private val queue: OfflineQueue,
    private val device: OfflineDevice,
    private val api: OfflineSyncApi,
    private val sessions: SessionRepository,
    private val runContext: CoroutineContext = EmptyCoroutineContext,
    private val clock: () -> Instant = Instant::now,
) {

    private val mutex = Mutex()
    private val refusedWarehouses = mutableSetOf<Pair<Long, Long>>()

    suspend fun run(maxBatches: Int, isDone: () -> Boolean = { false }): SyncRunOutcome = withContext(runContext) { runLocked(maxBatches, isDone) }

    private suspend fun runLocked(maxBatches: Int, isDone: () -> Boolean): SyncRunOutcome = mutex.withLock {
        val session = sessions.session.value ?: return@withLock SyncRunOutcome(SyncRunStatus.STOPPED)
        val userId = session.userId
        queue.purgeSettled()
        var batches = 0
        var newlyNeedingYou = 0
        var status = SyncRunStatus.COMPLETE
        val changed = linkedSetOf<Pair<OfflineRecordKey, Long>>()
        val missingAnswers = mutableSetOf<Long>()
        val undoneTooLate = mutableSetOf<Long>()
        val skippedWarehouses = mutableSetOf<Long>()
        val probedWarehouses = refusedWarehouses.filter { it.first == userId }.map { it.second }.toSet()

        while (batches < maxBatches && !isDone()) {
            if (sessions.session.value?.token != session.token) {
                status = SyncRunStatus.STOPPED
                break
            }
            val batch = queue.claimBatch(
                userId = userId,
                maxSize = MAX_BATCH_SIZE,
                skippedWarehouses = skippedWarehouses,
                probedWarehouses = probedWarehouses,
            ) { count -> device.reserveSequences(userId, count) }
            if (batch.isEmpty()) {
                break
            }
            batches++
            val warehouseId = batch.first().warehouseId
            var missingFrom: Long? = null
            val answer = try {
                api.sync(session.token, warehouseId, batch.map(::requestOf))
            } catch (failure: Throwable) {
                withContext(NonCancellable) { queue.releaseSending(userId) }
                throw failure
            }
            if (answer is SyncAnswer.Answered) {
                val applied = apply(batch, answer)
                newlyNeedingYou += applied.newlyNeedingYou
                changed += applied.changed
                missingFrom = applied.missingFrom
                undoneTooLate += applied.undoneTooLate
            }
            queue.releaseSending(userId)
            when (answer) {
                is SyncAnswer.Answered -> {
                    val missing = missingFrom
                    if (missing == null && batch.any { !it.sendsAsVoid }) {
                        refusedWarehouses -= userId to warehouseId
                    }
                    if (missing != null) {
                        val expected = answer.expectedSequence
                        if (expected == null || expected >= missing || !missingAnswers.add(expected)) {
                            status = SyncRunStatus.STOPPED
                            break
                        }
                        fillFrom(userId, warehouseId, expected, missing, skippedWarehouses)
                    }
                }
                SyncAnswer.SessionExpired -> {
                    status = SyncRunStatus.STOPPED
                    break
                }
                SyncAnswer.Unreachable -> {
                    status = SyncRunStatus.RETRY
                    break
                }
                is SyncAnswer.Failed -> {
                    if (answer.isTemporary) {
                        status = SyncRunStatus.RETRY
                        break
                    }
                    refusedWarehouses += userId to warehouseId
                    skippedWarehouses += warehouseId
                }
            }
        }
        if (status != SyncRunStatus.RETRY && sessions.session.value?.token == session.token) {
            changed.forEach { (record, warehouseId) -> api.refetch(session.token, OfflineRoutes.detailPath(record, warehouseId)) }
            reconcile(session.token, userId)
        }
        val hasMore = queue.entries().any { it.userId == userId && it.isPendingSend && it.warehouseId !in skippedWarehouses }
        if (status == SyncRunStatus.COMPLETE && skippedWarehouses.isNotEmpty() && !hasMore) {
            status = SyncRunStatus.STOPPED
        }
        SyncRunOutcome(status = status, newlyNeedingYou = newlyNeedingYou, hasMore = hasMore, undoneTooLate = savedOf(undoneTooLate))
    }

    private fun savedOf(localIds: Set<Long>): Int = queue.entries().count { it.localId in localIds && it.state == QueuedActionState.APPLIED }

    private data class Applied(val newlyNeedingYou: Int, val changed: Set<Pair<OfflineRecordKey, Long>>, val missingFrom: Long?, val undoneTooLate: Set<Long>)

    private fun apply(batch: List<QueueEntry>, answer: SyncAnswer.Answered): Applied {
        val results = answer.results.associateBy { it.sequence }
        val syncedAt = clock()
        var newlyNeedingYou = 0
        var missingFrom: Long? = null
        val changed = linkedSetOf<Pair<OfflineRecordKey, Long>>()
        val undoneTooLate = mutableSetOf<Long>()
        batch.forEach { sent ->
            val result = results[sent.sequence]
            if (result == null || result.status == OfflineSyncResponses.STATUS_MISSING_PREVIOUS || missingFrom != null) {
                if (result?.status == OfflineSyncResponses.STATUS_MISSING_PREVIOUS && missingFrom == null) {
                    missingFrom = sent.sequence
                }
                return@forEach
            }
            val state = stateOf(sent, result)
            queue.change(sent.localId) { current -> current.copy(state = state, result = result.result, syncedAt = syncedAt) }
            if (state == QueuedActionState.NEEDS_YOU) {
                newlyNeedingYou++
            }
            if (sent.sendsAsVoid && state == QueuedActionState.APPLIED) {
                undoneTooLate += sent.localId
            }
            val record = sent.record
            if (record != null && state != QueuedActionState.VOID) {
                changed += record to sent.warehouseId
            }
        }
        return Applied(newlyNeedingYou = newlyNeedingYou, changed = changed, missingFrom = missingFrom, undoneTooLate = undoneTooLate)
    }

    private fun stateOf(sent: QueueEntry, answer: SyncResult): QueuedActionState = when {
        sent.operation == null || answer.operation == OfflineSyncResponses.OPERATION_VOID -> QueuedActionState.VOID
        sent.sendsAsVoid && answer.result.operationId == null -> QueuedActionState.VOID
        else -> stateOf(answer.status)
    }

    private fun stateOf(status: String): QueuedActionState = when {
        status == OfflineSyncResponses.STATUS_APPLIED || status == OfflineSyncResponses.STATUS_ALREADY_DONE -> QueuedActionState.APPLIED
        status == OfflineSyncResponses.STATUS_VOID -> QueuedActionState.VOID
        else -> QueuedActionState.NEEDS_YOU
    }

    private fun fillFrom(userId: Long, warehouseId: Long, expected: Long, missing: Long, skippedWarehouses: Set<Long>) {
        val held = queue.entries().filter { it.userId == userId && it.sequence != null }.associateBy { it.sequence }
        (expected until missing).forEach { sequence ->
            val entry = held[sequence]
            val isHeldUp = entry != null && !entry.sendsAsVoid && entry.warehouseId in skippedWarehouses
            if (entry != null && isHeldUp) {
                queue.change(entry.localId) { it.copy(sequence = null, state = QueuedActionState.WAITING, syncedAt = null) }
            }
            if (entry == null || isHeldUp) {
                val now = clock()
                queue.add(
                    QueueEntry(
                        localId = 0,
                        userId = userId,
                        warehouseId = warehouseId,
                        operation = null,
                        record = null,
                        payload = null,
                        clientRequestId = UUID.randomUUID().toString(),
                        performedAt = now,
                        timeSourceIsServer = false,
                        seenAt = null,
                        sequence = sequence,
                        state = QueuedActionState.VOID,
                        result = null,
                        syncedAt = null,
                        createdAt = now,
                    ),
                )
            } else {
                queue.change(entry.localId) { current ->
                    val resent = if (current.state == QueuedActionState.VOID || current.operation == null) QueuedActionState.VOID else QueuedActionState.WAITING
                    current.copy(state = resent, syncedAt = null, warehouseId = if (resent == QueuedActionState.VOID) warehouseId else current.warehouseId)
                }
            }
        }
    }

    private suspend fun reconcile(token: String, userId: Long) {
        val open = queue.entries().filter { entry ->
            entry.userId == userId && entry.result?.operationId != null &&
                (entry.state == QueuedActionState.NEEDS_YOU || entry.result.status == OfflineSyncResponses.STATUS_ALREADY_DONE)
        }
        if (open.isEmpty()) {
            return
        }
        val answer = api.openOperations(token) as? OpenOperationsAnswer.Loaded ?: return
        val stillOpen = answer.operations.associateBy { it.operationId }
        open.forEach { entry ->
            val operation = stillOpen[entry.result?.operationId]
            when {
                operation != null -> queue.change(entry.localId) { it.copy(state = QueuedActionState.NEEDS_YOU, result = operation.result) }
                entry.state == QueuedActionState.NEEDS_YOU -> queue.delete(entry.localId)
            }
        }
    }

    private fun requestOf(entry: QueueEntry): SyncActionRequest = SyncActionRequest(
        sequence = checkNotNull(entry.sequence),
        operation = if (entry.sendsAsVoid) OfflineSyncResponses.OPERATION_VOID else checkNotNull(entry.operation).wire,
        performedAt = entry.performedAt,
        timeSourceIsServer = entry.timeSourceIsServer,
        seenAt = entry.seenAt,
        payload = if (entry.sendsAsVoid) JsonObject(emptyMap()) else JsonObject(checkNotNull(entry.payload) - QueuedAction.MAY_BE_SAVED),
    )

    private val SyncAnswer.Failed.isTemporary: Boolean
        get() = statusCode == HTTP_OK || statusCode >= HTTP_SERVER_ERROR || statusCode == HTTP_TOO_MANY_REQUESTS || statusCode == HTTP_TIMEOUT

    companion object {
        const val MAX_BATCH_SIZE = 50
        private const val HTTP_OK = 200
        private const val HTTP_TIMEOUT = 408
        private const val HTTP_TOO_MANY_REQUESTS = 429
        private const val HTTP_SERVER_ERROR = 500
    }
}
