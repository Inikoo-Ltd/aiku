package io.aiku.droid.ui.verba

import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.PathEffect
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.StrokeJoin
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.rememberNavFocusIndication
import io.aiku.droid.ui.theme.LocalAikuColors

@Composable
fun ConnectionButton(call: VerbaCallEngine, signal: VerbaSignal?, onClick: () -> Unit) {
    val colors = LocalAikuColors.current
    val connection by call.connection.collectAsStateWithLifecycle()
    val ping = millisecondsLabel(connection?.lastPing)
    val description = listOfNotNull(stringResource(R.string.verba_call_connection), signal?.let { stringResource(signalLabelOf(it)) }, ping.takeIf { connection?.lastPing != null }).joinToString()
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(2.dp),
        modifier = Modifier
            .heightIn(min = 36.dp)
            .clip(RoundedCornerShape(18.dp))
            .background(colors.navActive)
            .clickable(
                interactionSource = remember { MutableInteractionSource() },
                indication = rememberNavFocusIndication(cornerRadius = 18.dp),
                role = Role.Button,
                onClick = onClick,
            )
            .semantics { contentDescription = description }
            .padding(horizontal = 10.dp, vertical = 6.dp),
    ) {
        signal?.let { SignalBars(signal = it) }
        Text(text = ping, fontSize = 13.sp, fontWeight = FontWeight.SemiBold, color = colors.onNav, maxLines = 1)
    }
}

@Composable
fun ConnectionSheet(call: VerbaCallEngine, onDismiss: () -> Unit) {
    val colors = LocalAikuColors.current
    val connection by call.connection.collectAsStateWithLifecycle()
    AikuBottomSheet(title = stringResource(R.string.verba_call_connection), onDismiss = onDismiss) {
        Column(modifier = Modifier.padding(horizontal = 16.dp, vertical = 8.dp)) {
            PingChart(connection)
            Spacer(modifier = Modifier.height(8.dp))
            ConnectionRow(label = stringResource(R.string.verba_call_connection_server), value = connection?.server ?: WAITING)
            ConnectionRow(label = stringResource(R.string.verba_call_connection_average), value = millisecondsLabel(connection?.averagePing))
            ConnectionRow(label = stringResource(R.string.verba_call_connection_last), value = millisecondsLabel(connection?.lastPing))
            ConnectionRow(label = stringResource(R.string.verba_call_connection_loss), value = connection?.packetLoss?.let { "%.1f%%".format(it) } ?: WAITING)
            ConnectionRow(label = stringResource(R.string.verba_call_connection_jitter), value = millisecondsLabel(connection?.jitterMs))
            Text(text = stringResource(R.string.verba_call_connection_note), fontSize = 13.sp, lineHeight = 18.sp, color = colors.textTertiary, modifier = Modifier.padding(vertical = 8.dp))
        }
    }
}

@Composable
private fun PingChart(connection: VerbaCallConnection?) {
    val colors = LocalAikuColors.current
    val pings = connection?.chartPings.orEmpty()
    val top = connection?.chartTop ?: 0
    Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
        Text(text = millisecondsLabel(top.takeIf { it > 0 }), fontSize = 12.sp, color = colors.textTertiary)
        Canvas(modifier = Modifier.fillMaxWidth().height(72.dp)) {
            val middle = size.height / 2
            drawLine(color = colors.border, start = Offset(0f, middle), end = Offset(size.width, middle), strokeWidth = 1.dp.toPx(), pathEffect = PathEffect.dashPathEffect(floatArrayOf(4.dp.toPx(), 4.dp.toPx())))
            val points = pings.mapIndexed { index, ping ->
                Offset(
                    x = if (pings.size > 1) size.width * index / (pings.size - 1) else 0f,
                    y = size.height * (1f - CHART_FILL * ping.ms / top),
                )
            }
            if (points.size == 1) {
                drawCircle(color = colors.success, radius = 2.dp.toPx(), center = points.single())
            } else if (points.isNotEmpty()) {
                val line = Path().apply {
                    moveTo(points.first().x, points.first().y)
                    points.drop(1).forEach { lineTo(it.x, it.y) }
                }
                drawPath(path = line, color = colors.success, style = Stroke(width = 2.dp.toPx(), cap = StrokeCap.Round, join = StrokeJoin.Round))
            }
        }
        Row(horizontalArrangement = Arrangement.SpaceBetween, modifier = Modifier.fillMaxWidth()) {
            Text(text = pings.firstOrNull()?.let { VerbaTime.clockOf(it.atMillis) }.orEmpty(), fontSize = 12.sp, color = colors.textTertiary)
            Text(text = pings.lastOrNull()?.let { VerbaTime.clockOf(it.atMillis) }.orEmpty(), fontSize = 12.sp, color = colors.textTertiary)
        }
    }
}

@Composable
private fun ConnectionRow(label: String, value: String) {
    val colors = LocalAikuColors.current
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(12.dp),
        modifier = Modifier.fillMaxWidth().heightIn(min = 36.dp).semantics(mergeDescendants = true) {},
    ) {
        Text(text = label, fontSize = 14.sp, color = colors.textSecondary)
        Text(text = value, fontSize = 14.sp, fontWeight = FontWeight.SemiBold, color = colors.text, textAlign = TextAlign.End, maxLines = 1, overflow = TextOverflow.MiddleEllipsis, modifier = Modifier.weight(1f))
    }
}

@Composable
private fun millisecondsLabel(value: Int?): String = value?.let { stringResource(R.string.verba_call_connection_ms, it) } ?: WAITING

private const val WAITING = "…"
private const val CHART_FILL = 0.94f
