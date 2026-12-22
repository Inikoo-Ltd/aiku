package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.GoodsOutResult
import java.util.UUID

class VerbaForwardKeys(private val newKey: () -> String = { UUID.randomUUID().toString() }) {

    private val waiting = mutableMapOf<String, String>()

    @Synchronized
    fun keyFor(targetUlid: String): String = waiting.getOrPut(targetUlid, newKey)

    @Synchronized
    fun settle(targetUlid: String, result: GoodsOutResult<*>) {
        if (isAnswered(result)) {
            waiting.remove(targetUlid)
        }
    }

    companion object {
        fun isAnswered(result: GoodsOutResult<*>): Boolean = when (result) {
            is GoodsOutResult.Loaded, is GoodsOutResult.Forbidden, is GoodsOutResult.NotFound -> true
            is GoodsOutResult.Invalid -> result.errors.isNotEmpty()
            else -> false
        }
    }
}
