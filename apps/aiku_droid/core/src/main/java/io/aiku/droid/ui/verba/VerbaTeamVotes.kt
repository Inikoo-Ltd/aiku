package io.aiku.droid.ui.verba

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.pluralStringResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.AppHeader
import io.aiku.droid.ui.components.AppScreen
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.PullRefresh
import io.aiku.droid.ui.components.SkeletonListCard
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.goodsout.GoodsOutLoadProblem
import io.aiku.droid.ui.goodsout.GoodsOutProblem
import io.aiku.droid.ui.goodsout.extra.PlainTextField
import io.aiku.droid.ui.goodsout.problem
import io.aiku.droid.ui.navigation.MainTab
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.launch
import kotlinx.serialization.Serializable
import java.time.ZoneId
import java.time.format.DateTimeFormatter
import java.util.Locale

@Serializable
data class VerbaTeamVotesRoute(val conversationUlid: String, val title: String)

@Composable
fun VerbaTeamVotesScreen(route: VerbaTeamVotesRoute) {
    val client = LocalVerbaClient.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val scope = rememberCoroutineScope()
    val colors = LocalAikuColors.current
    var room by remember { mutableStateOf<VerbaTeamRoom?>(null) }
    var problem by remember { mutableStateOf<GoodsOutProblem?>(null) }
    var isLoading by remember { mutableStateOf(true) }
    var attempt by remember { mutableIntStateOf(0) }
    var workingVoteId by remember { mutableStateOf<Long?>(null) }
    var suggestions by remember { mutableStateOf(mapOf<Long, String>()) }
    var isProposing by remember { mutableStateOf(false) }

    val loadRoom: suspend () -> Unit = {
        isLoading = true
        when (val result = client.teamRoom(route.conversationUlid)) {
            is GoodsOutResult.Loaded -> {
                room = result.value
                problem = null
            }
            else -> if (room == null) {
                problem = result.problem()
            }
        }
        isLoading = false
    }
    val showRefusal = { result: GoodsOutResult<Unit> ->
        val outcome = VerbaChatViewModel.changeOutcomeOf(result)
        if (outcome is VerbaChangeOutcome.Refused) {
            toasts.show(outcome.reason ?: resources.getString(R.string.verba_change_failed), ToastKind.Error)
        }
    }
    val runOnVote = { vote: VerbaTeamVote, work: suspend () -> GoodsOutResult<Unit> ->
        if (workingVoteId == null) {
            workingVoteId = vote.id
            scope.launch {
                val result = work()
                showRefusal(result)
                if (result is GoodsOutResult.Loaded && VerbaTeamVotes.canSuggest(vote)) {
                    suggestions = suggestions - vote.id
                }
                loadRoom()
                workingVoteId = null
            }
        }
    }

    LaunchedEffect(attempt) { loadRoom() }

    AppScreen(
        header = { AppHeader(title = stringResource(R.string.verba_team_votes_title), kicker = route.title) },
        activeTab = MainTab.Verba,
        spacing = 12.dp,
        contentPadding = PaddingValues(16.dp),
        refresh = PullRefresh(isRefreshing = isLoading && room != null, onRefresh = { attempt += 1 }),
    ) {
        Text(text = stringResource(R.string.verba_team_votes_explained), fontSize = 13.sp, color = colors.textSecondary)
        val loaded = room
        when {
            loaded == null && problem != null -> GoodsOutLoadProblem(problem = problem!!, title = stringResource(R.string.verba_team_votes_failed), onRetry = { attempt += 1 })
            loaded == null -> SkeletonListCard()
            else -> {
                if (loaded.canProposeName) {
                    AikuButton(
                        text = stringResource(R.string.verba_team_votes_propose_name),
                        onClick = { isProposing = true },
                        style = ButtonStyle.Soft,
                        height = 44.dp,
                        modifier = Modifier.fillMaxWidth(),
                    )
                }
                if (loaded.referendums.isEmpty()) {
                    Text(text = stringResource(R.string.verba_team_votes_none), fontSize = 14.sp, color = colors.textSecondary)
                }
                loaded.referendums.forEach { vote ->
                    VerbaTeamVoteCard(
                        vote = vote,
                        teamName = route.title,
                        isWorking = workingVoteId == vote.id,
                        isAnyWorking = workingVoteId != null,
                        suggestion = suggestions[vote.id].orEmpty(),
                        onSuggestionChange = { text -> suggestions = suggestions + (vote.id to text.take(VerbaTeamVotes.suggestionMaxLength(vote))) },
                        onAdd = {
                            val text = suggestions[vote.id].orEmpty().trim()
                            if (text.isNotEmpty()) {
                                runOnVote(vote) { client.addTeamVoteOption(vote, text) }
                            }
                        },
                        onVote = { option -> runOnVote(vote) { client.castTeamVote(vote.id, option.id) } },
                    )
                }
            }
        }
    }

    if (isProposing) {
        VerbaProposeNameSheet(
            onPropose = { name ->
                isProposing = false
                scope.launch {
                    val result = client.proposeTeamName(route.conversationUlid, name)
                    if (result is GoodsOutResult.Loaded) {
                        toasts.show(resources.getString(R.string.verba_team_votes_name_proposed), ToastKind.Success)
                    } else {
                        showRefusal(result)
                    }
                    loadRoom()
                }
            },
            onDismiss = { isProposing = false },
        )
    }
}

@Composable
private fun VerbaTeamVoteCard(
    vote: VerbaTeamVote,
    teamName: String,
    isWorking: Boolean,
    isAnyWorking: Boolean,
    suggestion: String,
    onSuggestionChange: (String) -> Unit,
    onAdd: () -> Unit,
    onVote: (VerbaTeamVoteOption) -> Unit,
) {
    val colors = LocalAikuColors.current
    val shape = RoundedCornerShape(12.dp)
    Column(
        verticalArrangement = Arrangement.spacedBy(10.dp),
        modifier = Modifier
            .fillMaxWidth()
            .alpha(if (isWorking) WORKING_ALPHA else 1f)
            .clip(shape)
            .background(colors.surface)
            .border(1.dp, colors.border, shape)
            .padding(12.dp),
    ) {
        Text(text = listOfNotNull(kindLabelOf(vote), vote.organisation, phaseLabelOf(vote)).joinToString(" · "), fontSize = 13.sp, color = colors.textSecondary)
        vote.proposer?.let { Text(text = stringResource(R.string.verba_team_votes_proposed_by, it), fontSize = 12.sp, color = colors.textTertiary) }
        vote.options.forEach { option ->
            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(10.dp), modifier = Modifier.fillMaxWidth().heightIn(min = 44.dp)) {
                if (VerbaTeamVotes.showsCrest(vote, option)) {
                    VerbaTeamCrest(name = teamName, team = option.asTeam, size = 32.dp)
                }
                Text(
                    text = optionLabelOf(vote, option),
                    fontSize = 14.sp,
                    fontWeight = if (VerbaTeamVotes.isWinner(vote, option)) FontWeight.Bold else FontWeight.Normal,
                    color = colors.text,
                    modifier = Modifier.weight(1f),
                )
                if (VerbaTeamVotes.showsCounts(vote)) {
                    Text(text = pluralStringResource(R.plurals.verba_team_votes_count, option.votes, option.votes), fontSize = 14.sp, color = colors.textSecondary)
                }
                if (VerbaTeamVotes.canVote(vote)) {
                    if (VerbaTeamVotes.isMyVote(vote, option)) {
                        AikuButton(text = stringResource(R.string.verba_team_votes_yours), onClick = {}, height = 36.dp)
                    } else {
                        AikuButton(text = stringResource(R.string.verba_team_votes_vote), onClick = { onVote(option) }, style = ButtonStyle.Outline, enabled = !isAnyWorking, height = 36.dp)
                    }
                }
            }
        }
        if (VerbaTeamVotes.canSuggest(vote)) {
            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth()) {
                PlainTextField(
                    value = suggestion,
                    onValueChange = onSuggestionChange,
                    placeholder = stringResource(if (VerbaTeamVotes.isIndependence(vote)) R.string.verba_team_votes_suggest_region else R.string.verba_team_votes_suggest_name),
                    modifier = Modifier.weight(1f),
                )
                AikuButton(text = stringResource(R.string.verba_team_votes_add), onClick = onAdd, style = ButtonStyle.Outline, enabled = suggestion.isNotBlank() && !isAnyWorking, height = 46.dp)
            }
        }
        if (VerbaTeamVotes.isClosedToMe(vote)) {
            Text(text = stringResource(R.string.verba_team_votes_not_for_you), fontSize = 12.sp, color = colors.textTertiary)
        }
    }
}

private const val WORKING_ALPHA = 0.6f

@Composable
private fun kindLabelOf(vote: VerbaTeamVote): String = stringResource(
    when (vote.kind) {
        VerbaTeamVotes.KIND_CREST -> R.string.verba_team_votes_kind_crest
        VerbaTeamVotes.KIND_INDEPENDENCE -> R.string.verba_team_votes_kind_independence
        else -> R.string.verba_team_votes_kind_name
    },
)

@Composable
private fun optionLabelOf(vote: VerbaTeamVote, option: VerbaTeamVoteOption): String = when {
    option.isKeep && VerbaTeamVotes.isIndependence(vote) -> stringResource(R.string.verba_team_votes_stay_together)
    option.isKeep -> stringResource(R.string.verba_team_votes_keep)
    else -> VerbaTeamVotes.labelOf(option) ?: stringResource(R.string.verba_team_votes_new_crest)
}

@Composable
private fun phaseLabelOf(vote: VerbaTeamVote): String = when (vote.phase) {
    VerbaTeamVotes.PHASE_OPTIONS -> momentOf(vote.proposalsCloseAt)?.let { stringResource(R.string.verba_team_votes_options_until, it) } ?: stringResource(R.string.verba_team_votes_options)
    VerbaTeamVotes.PHASE_VOTING -> momentOf(vote.votesCloseAt)?.let { stringResource(R.string.verba_team_votes_voting_until, it) } ?: stringResource(R.string.verba_team_votes_voting)
    VerbaTeamVotes.PHASE_DECIDED -> stringResource(
        when (vote.outcome) {
            VerbaTeamVotes.OUTCOME_TIE -> R.string.verba_team_votes_tie
            VerbaTeamVotes.OUTCOME_NO_VOTES -> R.string.verba_team_votes_no_votes
            VerbaTeamVotes.OUTCOME_KEPT -> R.string.verba_team_votes_kept
            VerbaTeamVotes.OUTCOME_REFUSED -> R.string.verba_team_votes_refused
            else -> R.string.verba_team_votes_decided
        },
    )
    else -> stringResource(R.string.verba_team_votes_counting)
}

private fun momentOf(value: String?): String? {
    val instant = VerbaTime.instantOf(value) ?: return null
    val locale = Locale.getDefault()
    val pattern = android.text.format.DateFormat.getBestDateTimePattern(locale, "EEEdMMMHHmm")
    return instant.atZone(ZoneId.systemDefault()).format(DateTimeFormatter.ofPattern(pattern, locale))
}

@Composable
private fun VerbaProposeNameSheet(onPropose: (String) -> Unit, onDismiss: () -> Unit) {
    var name by remember { mutableStateOf("") }
    AikuBottomSheet(
        title = stringResource(R.string.verba_team_votes_propose_name),
        onDismiss = onDismiss,
        footer = {
            AikuButton(
                text = stringResource(R.string.verba_team_votes_propose_name),
                onClick = { onPropose(name.trim()) },
                enabled = name.isNotBlank(),
                modifier = Modifier.fillMaxWidth(),
            )
        },
    ) {
        PlainTextField(
            value = name,
            onValueChange = { name = it.take(VerbaTeamVotes.NAME_MAX_LENGTH) },
            placeholder = stringResource(R.string.verba_team_votes_name),
            modifier = Modifier.padding(bottom = 8.dp),
        )
    }
}
