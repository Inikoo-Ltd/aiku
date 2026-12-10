package io.aiku.droid.data.api

sealed interface GoodsOutResult<out T> {
    data class Loaded<T>(val value: T) : GoodsOutResult<T>
    data object SessionExpired : GoodsOutResult<Nothing>
    data class Forbidden(val message: String) : GoodsOutResult<Nothing>
    data class NotFound(val message: String) : GoodsOutResult<Nothing>
    data class Invalid(val message: String, val errors: Map<String, List<String>> = emptyMap()) : GoodsOutResult<Nothing>
    data object Unreachable : GoodsOutResult<Nothing>
    data class ServerError(val statusCode: Int) : GoodsOutResult<Nothing>
}
