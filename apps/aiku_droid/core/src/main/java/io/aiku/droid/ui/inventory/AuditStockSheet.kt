package io.aiku.droid.ui.inventory

import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.ui.res.stringResource
import io.aiku.droid.R
import io.aiku.droid.data.api.AuditCount
import io.aiku.droid.data.api.OrgStockDetail
import io.aiku.droid.data.api.OrgStockLocation

internal fun OrgStockLocation.auditLine(packedIn: Double?, subtitle: String? = null): AuditLine = AuditLine(
    locationOrgStockId = locationOrgStockId,
    title = location.code,
    subtitle = subtitle,
    current = quantity,
    currentLabel = quantityLabel,
    packedIn = packedIn,
    version = version,
)

@Composable
fun AuditStockSheet(
    detail: OrgStockDetail,
    state: SkoUiState,
    onLoadReasons: () -> Unit,
    errorText: String?,
    onSave: (List<AuditCount>) -> Unit,
    onDismiss: () -> Unit,
    locationOrgStockId: Long? = null,
) {
    val audited = detail.locations.filter { locationOrgStockId == null || it.locationOrgStockId == locationOrgStockId }
    val lines = audited.map { it.auditLine(packedIn = detail.packedIn, subtitle = skoLocationChip(it)) }

    LaunchedEffect(Unit) { onLoadReasons() }

    AuditSheet(
        title = stringResource(R.string.inventory_audit_title, detail.code),
        subtitle = audited.singleOrNull()?.takeIf { locationOrgStockId != null }
            ?.let { stringResource(R.string.inventory_audit_one_subtitle, detail.name, it.location.code) }
            ?: stringResource(R.string.inventory_audit_subtitle, detail.name),
        lines = lines,
        reloadsAfterRefusal = state.reloadsAfterRefusal,
        reasons = state.reasons,
        reasonsProblem = state.reasonsProblem,
        onRetryReasons = onLoadReasons,
        isWorking = state.isWorking,
        errorText = errorText,
        onSave = onSave,
        onDismiss = onDismiss,
    )
}
