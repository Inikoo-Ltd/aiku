package io.aiku.droid.data.api

val GoodsOutResult<*>.isUnsure: Boolean get() = this == GoodsOutResult.Unreachable || this is GoodsOutResult.ServerError

class UnsureWrites(private val newId: () -> String) {

    private data class Unsure(val requestId: String, val seen: Any?, val isKeptOnRefusal: Boolean = true)

    private val unsure = mutableMapOf<Any, Unsure>()

    fun requestIdFor(write: Any): String = unsure[write]?.requestId ?: newId()

    fun sending(write: Any, requestId: String, seen: Any?) {
        unsure[write] = Unsure(requestId, seen, isKeptOnRefusal = write in unsure)
    }

    fun answered(write: Any, requestId: String?, result: GoodsOutResult<*>, seen: Any?) {
        when {
            requestId == null || result is GoodsOutResult.Loaded -> unsure.remove(write)
            result.isUnsure -> unsure[write] = Unsure(requestId, seen)
            unsure[write]?.isKeptOnRefusal == false -> unsure.remove(write)
        }
    }

    fun settled(write: Any) {
        unsure.remove(write)
    }

    fun isUnsure(write: Any): Boolean = write in unsure

    fun nowSeen(seen: Any?) = nowSeenBy { seen }

    fun nowSeenBy(seenOf: (Any) -> Any?) {
        unsure.entries.removeAll { (write, remembered) -> remembered.seen != seenOf(write) }
    }
}
