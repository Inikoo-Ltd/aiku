package io.aiku.droid.ui.components

import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.unit.dp
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.ui.states.ErrorCode
import io.aiku.droid.ui.states.ErrorHelp
import io.aiku.droid.ui.theme.LocalAikuColors

enum class GoodsOutProblem(val errorCode: ErrorCode) {
    Offline(ErrorCode.Unreachable),
    ServerError(ErrorCode.ServerError),
    Forbidden(ErrorCode.NoAccess),
    NotFound(ErrorCode.NotFound),
}

fun GoodsOutResult<*>.problem(): GoodsOutProblem = when (this) {
    GoodsOutResult.Unreachable -> GoodsOutProblem.Offline
    is GoodsOutResult.Forbidden -> GoodsOutProblem.Forbidden
    is GoodsOutResult.NotFound -> GoodsOutProblem.NotFound
    else -> GoodsOutProblem.ServerError
}

@Composable
fun GoodsOutLoadProblem(problem: GoodsOutProblem, title: String, onRetry: () -> Unit, modifier: Modifier = Modifier) {
    InlineAlert(
        title = title,
        body = stringResource(
            when (problem) {
                GoodsOutProblem.Offline -> R.string.goodsout_load_offline_body
                GoodsOutProblem.Forbidden -> R.string.goodsout_load_forbidden_body
                GoodsOutProblem.NotFound -> R.string.goodsout_load_not_found_body
                GoodsOutProblem.ServerError -> R.string.goodsout_load_server_body
            },
        ),
        tone = AlertTone.Warn,
        actionLabel = if (problem == GoodsOutProblem.Forbidden) null else stringResource(R.string.goodsout_try_again),
        onAction = onRetry,
        modifier = modifier,
        footer = { ErrorHelp(code = problem.errorCode, modifier = Modifier.padding(top = 4.dp)) },
    )
}

@Composable
fun LoadingMore() {
    val colors = LocalAikuColors.current
    val loading = stringResource(R.string.loading)

    Box(contentAlignment = Alignment.Center, modifier = Modifier.fillMaxWidth().heightIn(min = 44.dp).semantics { contentDescription = loading }) {
        CircularProgressIndicator(color = colors.link, strokeWidth = 2.5.dp, modifier = Modifier.size(22.dp))
    }
}
