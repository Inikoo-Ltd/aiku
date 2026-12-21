package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaAvatar
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaTeam
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put

@Serializable
data class VerbaTeamVoteOption(
    val id: Long,
    @SerialName("is_keep") val isKeep: Boolean = false,
    val name: String? = null,
    val region: String? = null,
    val crest: JsonElement? = null,
    val logo: VerbaAvatar? = null,
    val votes: Int = 0,
) {
    val asTeam: VerbaTeam get() = VerbaTeam(crest = crest, logo = logo)
}

@Serializable
data class VerbaTeamVote(
    val id: Long,
    val kind: String = VerbaTeamVotes.KIND_NAME,
    val organisation: String? = null,
    val proposer: String? = null,
    val phase: String = VerbaTeamVotes.PHASE_COUNTING,
    @SerialName("proposals_close_at") val proposalsCloseAt: String? = null,
    @SerialName("votes_close_at") val votesCloseAt: String? = null,
    val outcome: String? = null,
    @SerialName("winning_option_id") val winningOptionId: Long? = null,
    @SerialName("may_vote") val mayVote: Boolean = false,
    @SerialName("can_add_option") val canAddOption: Boolean = false,
    @SerialName("my_option_id") val myOptionId: Long? = null,
    val options: List<VerbaTeamVoteOption> = emptyList(),
)

@Serializable
data class VerbaTeamRoom(
    @SerialName("can_propose") val canPropose: Map<String, Boolean> = emptyMap(),
    val referendums: List<VerbaTeamVote> = emptyList(),
) {
    val canProposeName: Boolean get() = canPropose[VerbaTeamVotes.KIND_NAME] == true
}

object VerbaTeamVotes {
    const val KIND_NAME = "name"
    const val KIND_CREST = "crest"
    const val KIND_INDEPENDENCE = "independence"

    const val PHASE_OPTIONS = "options"
    const val PHASE_VOTING = "voting"
    const val PHASE_COUNTING = "counting"
    const val PHASE_DECIDED = "decided"

    const val OUTCOME_TIE = "tie"
    const val OUTCOME_NO_VOTES = "no_votes"
    const val OUTCOME_KEPT = "kept"
    const val OUTCOME_REFUSED = "refused"

    const val NAME_MAX_LENGTH = 64
    const val REGION_MAX_LENGTH = 12

    fun isIndependence(vote: VerbaTeamVote): Boolean = vote.kind == KIND_INDEPENDENCE

    fun suggestionField(vote: VerbaTeamVote): String = if (isIndependence(vote)) "region" else "name"

    fun suggestionMaxLength(vote: VerbaTeamVote): Int = if (isIndependence(vote)) REGION_MAX_LENGTH else NAME_MAX_LENGTH

    fun canSuggest(vote: VerbaTeamVote): Boolean = vote.canAddOption && vote.kind != KIND_CREST

    fun showsCounts(vote: VerbaTeamVote): Boolean = vote.phase != PHASE_OPTIONS

    fun canVote(vote: VerbaTeamVote): Boolean = vote.phase == PHASE_VOTING && vote.mayVote

    fun isMyVote(vote: VerbaTeamVote, option: VerbaTeamVoteOption): Boolean = vote.myOptionId == option.id

    fun isWinner(vote: VerbaTeamVote, option: VerbaTeamVoteOption): Boolean = vote.winningOptionId == option.id

    fun isClosedToMe(vote: VerbaTeamVote): Boolean = vote.phase == PHASE_OPTIONS && !vote.mayVote

    fun showsCrest(vote: VerbaTeamVote, option: VerbaTeamVoteOption): Boolean = vote.kind == KIND_CREST && !option.isKeep

    fun labelOf(option: VerbaTeamVoteOption): String? = (option.name ?: option.region)?.takeIf { it.isNotBlank() }
}

suspend fun VerbaClient.teamRoom(conversationUlid: String): GoodsOutResult<VerbaTeamRoom> = getAs("conversations/$conversationUlid/team-room")

suspend fun VerbaClient.proposeTeamName(conversationUlid: String, name: String): GoodsOutResult<Unit> =
    send("conversations/$conversationUlid/team-votes", buildJsonObject {
        put("kind", VerbaTeamVotes.KIND_NAME)
        put("name", name)
    })

suspend fun VerbaClient.addTeamVoteOption(vote: VerbaTeamVote, value: String): GoodsOutResult<Unit> =
    send("team-votes/${vote.id}/options", buildJsonObject { put(VerbaTeamVotes.suggestionField(vote), value) })

suspend fun VerbaClient.castTeamVote(voteId: Long, optionId: Long): GoodsOutResult<Unit> =
    send("team-votes/$voteId/vote", buildJsonObject { put("option_id", optionId) })
