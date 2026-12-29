<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 21 Nov 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\UI;

use App\Actions\Chat\Staff\Slack\SlackWorkspace;
use App\Models\Chat\SlackConnection;
use App\Actions\Chat\Staff\Slack\Write\StartSlackConnection;
use App\Actions\Chat\Staff\Slack\FormatSlackMessages;
use App\Actions\Chat\Staff\Json\GetStaffCoworkers;
use App\Actions\Chat\Staff\StaffChatWallpaper;
use App\Actions\Chat\Staff\Slack\GetSlackChannelMessages;
use App\Actions\Chat\Staff\Slack\GetSlackDirectGaps;
use App\Actions\Chat\Staff\Slack\GetSlackChannelUnreadCounts;
use App\Actions\Chat\Staff\Slack\MarkSlackChannelRead;
use App\Actions\Chat\Staff\Slack\ResolveSlackEmoji;
use App\Actions\OrgAction;
use App\Actions\Chat\Staff\Slack\Write\SendSlackMessage;
use App\Actions\Chat\Staff\Slack\ArchiveSlackDirect;
use App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess;
use App\Actions\Chat\Staff\Slack\Write\SlackWriteClient;
use App\Enums\SysAdmin\Authorisation\GroupPermissionsEnum;
use App\Models\Chat\SlackChannel;
use App\Models\Chat\SlackChannelBookmark;
use App\Models\Chat\SlackChannelMember;
use App\Models\Chat\SlackMessage;
use App\Models\Chat\SlackUser;
use App\Models\Chat\VerbaQuestion;
use App\Models\Chat\StaffCall;
use App\Actions\Tasks\GetAikuAssistant;
use App\Http\Resources\Chat\StaffConversationResource;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The Slack side of the staff chat page, read only: the channels this user may see (SlackChannel::visibleTo) and
 * the message stream of one of them.
 */
class ShowStaffSlackChannels extends OrgAction
{
    use AsAction;

    protected ?SlackChannel $slackChannel = null;

    public function handle(Group $group): Group
    {
        return $group;
    }

    public function asController(ActionRequest $request): Group
    {
        $this->initialisationFromGroup(app('group'), $request);

        return $this->handle($this->group);
    }

    public function inSlackChannel(SlackChannel $slackChannel, ActionRequest $request): Group
    {
        if ($slackChannel->direct_type && $slackChannel->isDirectVisibleTo($request->user())) {
            throw new HttpResponseException(redirect()->route('grp.chat.staff.direct.slack.show', [...$request->query(), 'slackChannel' => $slackChannel->id]));
        }
        if ($slackChannel->is_private && $slackChannel->isPrivateVisibleTo($request->user())) {
            throw new HttpResponseException(redirect()->route('grp.chat.staff.groups.slack.show', [...$request->query(), 'slackChannel' => $slackChannel->id]));
        }
        if ($slackChannel->detached_at && $slackChannel->staffConversation && (!$slackChannel->is_private || $slackChannel->staffConversation->hasParticipant($request->user()))) {
            throw new HttpResponseException(redirect()->route('grp.chat.staff.show', $slackChannel->staffConversation->ulid));
        }
        abort_unless($slackChannel->isVisibleTo($request->user()), 403);

        $this->slackChannel = $slackChannel;
        $this->initialisationFromGroup(app('group'), $request);

        return $this->handle($this->group);
    }

    /**
     * A private channel opens on the Verbrations tab, for its members only (SlackChannel::privateVisibleTo).
     */
    public function inPrivateSlackChannel(SlackChannel $slackChannel, ActionRequest $request): Group
    {
        if ($slackChannel->detached_at && $slackChannel->staffConversation?->hasParticipant($request->user())) {
            throw new HttpResponseException(redirect()->route('grp.chat.staff.show', $slackChannel->staffConversation->ulid));
        }
        abort_unless($slackChannel->isPrivateVisibleTo($request->user()), 403);

        $this->slackChannel = $slackChannel;
        $this->initialisationFromGroup(app('group'), $request);

        return $this->handle($this->group);
    }

    /**
     * A Slack DM or group DM opens on the Verbs (DMs) tab, for its members only (SlackChannel::directVisibleTo); an opted-in member writes in it (INI-593).
     */
    public function inDirectSlackChannel(SlackChannel $slackChannel, ActionRequest $request): Group
    {
        abort_unless($slackChannel->isDirectVisibleTo($request->user()), 403);

        $this->slackChannel = $slackChannel;
        $this->initialisationFromGroup(app('group'), $request);

        return $this->handle($this->group);
    }

    /**
     * The aiku people in a Slack DM or group DM other than the viewer, active and in the viewer's group: whom a call
     * started from it rings.
     *
     * @return list<int>
     */
    public static function directMemberUserIds(SlackChannel $slackChannel, User $viewer): array
    {
        return User::whereIn('id', SlackUser::whereIn('slack_id', $slackChannel->membersInVerba()->select('slack_user_id'))->whereNotNull('user_id')->select('user_id'))
            ->whereKeyNot($viewer->id)
            ->where('group_id', $viewer->group_id)
            ->where('status', true)
            ->orderBy('id')
            ->pluck('id')
            ->all();
    }

    /**
     * A DM is named after the other people in it, as Slack does; a DM with oneself after oneself.
     */
    public static function directName(SlackChannel $slackChannel, ?User $viewer): string
    {
        return self::directNames([$slackChannel->id], $viewer)[$slackChannel->id];
    }

    /**
     * The names of many DMs with two queries in all, for the DM list: per DM they cost a query for the viewer's own
     * Slack accounts and one for the members, 30 and 20 of each on a Verba page.
     *
     * @param int[] $channelIds
     *
     * @return array<int, string> channel id => name
     */
    public static function directNames(array $channelIds, ?User $viewer): array
    {
        $mine      = $viewer ? SlackChannel::linkedSlackIds($viewer) : [];
        $memberIds = SlackChannelMember::whereIn('slack_channel_id', $channelIds)->get(['slack_channel_id', 'slack_user_id'])
            ->groupBy('slack_channel_id')
            ->map(fn ($members) => $members->pluck('slack_user_id')->unique()->all());
        $peopleById = SlackUser::whereIn('slack_id', $memberIds->flatten()->unique()->values())->get(['slack_id', 'display_name', 'real_name', 'name', 'user_id', 'is_bot'])->keyBy('slack_id')->toBase();
        $shownNames = SlackUser::shownNames($peopleById->values());
        $onlyMine   = $memberIds->filter(fn (array $members) => array_diff($members, $mine) === [])->keys()->all();
        $slackbot   = array_flip(self::slackbotDirectIds($onlyMine));

        $names = [];
        foreach ($channelIds as $channelId) {
            $members = $memberIds[$channelId] ?? [];
            $people  = $peopleById->only($members)->values();
            $others  = $people->whereNotIn('slack_id', $mine);
            $unknown = collect($members)->reject(fn (string $slackId) => $peopleById->has($slackId) || in_array($slackId, $mine, true));
            $nameOf  = fn (SlackUser $person) => $shownNames[$person->slack_id] ?? $person->slack_id;

            $names[$channelId] = match (true) {
                isset($slackbot[$channelId])                                              => 'Slackbot',
                $others->isNotEmpty()                                                     => $others->map($nameOf)->sort()->implode(', '),
                $unknown->contains(fn (string $slackId) => str_starts_with($slackId, 'USLACK')) => 'Slackbot',
                $unknown->isNotEmpty()                                                    => __('Someone on Slack'),
                $people->isNotEmpty()                                                     => __(':name (you)', ['name' => $people->map($nameOf)->sort()->implode(', ')]),
                default                                                                   => '',
            };
        }

        return $names;
    }

    /**
     * The photo of the other person in each one-to-one DM, from the aiku user their Slack account is linked to. Every DM
     * gets one, also a second DM with the same person in another workspace, which other_user_id leaves out.
     *
     * @param int[] $channelIds
     *
     * @return array<int, array<string, string>> channel id => avatar
     */
    public static function directAvatars(array $channelIds, User $viewer): array
    {
        if ($channelIds === []) {
            return [];
        }

        $userIdByChannel = SlackChannelMember::query()
            ->join('slack_channels', 'slack_channels.id', '=', 'slack_channel_members.slack_channel_id')
            ->join('slack_users', 'slack_users.slack_id', '=', 'slack_channel_members.slack_user_id')
            ->whereIn('slack_channel_members.slack_channel_id', $channelIds)
            ->where('slack_channels.direct_type', 'im')
            ->whereNotIn('slack_channel_members.slack_user_id', SlackChannel::linkedSlackIds($viewer))
            ->whereNotNull('slack_users.user_id')
            ->where('slack_users.user_id', '!=', $viewer->id)
            ->pluck('slack_users.user_id', 'slack_channel_members.slack_channel_id')
            ->all();
        if ($userIdByChannel === []) {
            return [];
        }

        $avatarByUser = GetStaffCoworkers::make()->avatarsByUser(User::whereKey(array_unique($userIdByChannel))->whereNotNull('image_id')->get(['id', 'image_id']));

        return array_filter(array_map(fn (int $userId) => $avatarByUser[$userId] ?? null, $userIdByChannel));
    }

    /**
     * The person's own notes in Slack: a one-to-one DM whose only members are their own Slack accounts, and not an old
     * Slackbot DM brought over before Slackbot was recorded as its member.
     *
     * @param int[] $channelIds
     *
     * @return int[]
     */
    public static function notesToSelfIds(array $channelIds, User $viewer): array
    {
        $onlyMine = self::directIdsWithoutOthers($channelIds, $viewer);

        return array_values(array_diff($onlyMine, self::slackbotDirectIds($onlyMine)));
    }

    /**
     * @param int[] $channelIds
     *
     * @return int[]
     */
    private static function directIdsWithoutOthers(array $channelIds, User $viewer): array
    {
        $mine = SlackChannel::linkedSlackIds($viewer);
        if ($mine === [] || $channelIds === []) {
            return [];
        }

        return SlackChannelMember::whereIn('slack_channel_id', SlackChannel::whereIn('id', $channelIds)->where('direct_type', 'im')->select('id'))
            ->get(['slack_channel_id', 'slack_user_id'])
            ->groupBy('slack_channel_id')
            ->filter(fn ($members) => $members->every(fn (SlackChannelMember $member) => in_array($member->slack_user_id, $mine, true)))
            ->keys()
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * The DMs among these that Slackbot wrote in, known by their messages because the ones brought over before December 2026
     * have no member row for Slackbot.
     *
     * @param int[] $channelIds
     *
     * @return int[]
     */
    private static function slackbotDirectIds(array $channelIds): array
    {
        return $channelIds === [] ? [] : SlackMessage::withTrashed()->whereIn('slack_channel_id', $channelIds)
            ->where('slack_user_id', 'like', 'USLACK%')
            ->distinct()->pluck('slack_channel_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Each channel with this person's unread count and read position; a channel seen for the first time starts read.
     *
     * @return list<array{id: int, slack_id: string, name: string|null, topic: string|null, is_archived: bool, workspace: string|null, last_message_at: string|null, unread_count: int, last_read_ts: string|null}>
     */
    public function channels(User $user, bool $private = false, bool $direct = false): array
    {
        $public   = !$direct && !$private;
        $channels = ($direct ? SlackChannel::directVisibleTo($user) : ($private ? SlackChannel::privateVisibleTo($user) : SlackChannel::visibleTo($user)))
            ->select(['id', 'slack_id', 'name', 'is_archived', 'data', 'slack_team_id', 'direct_type'])
            ->when($public, function (Builder $query) use ($user) {
                $inList = $this->inListQuery($user);
                $query->selectRaw('slack_channels.id in ('.$inList->toSql().') as in_list', $inList->getBindings());
            })
            ->addSelect(['last_message_at' => SlackMessage::select('sent_at')
                ->whereColumn('slack_messages.slack_channel_id', 'slack_channels.id')
                ->whereNull('deleted_at')
                ->orderByDesc('ts')
                ->limit(1)])
            ->get();
        if ($channels->isEmpty()) {
            return [];
        }
        $ids     = $channels->pluck('id')->all();
        $reads   = GetSlackChannelUnreadCounts::make()->handle($user, $ids);
        $unseen  = array_values(array_diff($ids, array_keys($reads)));
        if ($unseen !== []) {
            MarkSlackChannelRead::make()->upToNow($user, $unseen, onlyMissing: true);
            $reads += GetSlackChannelUnreadCounts::make()->handle($user, $unseen);
        }

        $otherUserIds = $direct ? array_flip(StaffConversationResource::slackDirectMap($user)) : [];
        $directNames  = $direct ? self::directNames($channels->modelKeys(), $user) : [];
        $avatars      = $direct ? self::directAvatars($channels->modelKeys(), $user) : [];
        $directPlaces = $direct ? $channels->pluck('slack_team_id')->unique()->mapWithKeys(fn (?string $teamId) => [$teamId ?? '' => SlackWorkspace::forTeam($teamId)?->displayName()])->all() : [];
        $onlyMine     = $direct ? self::directIdsWithoutOthers($channels->modelKeys(), $user) : [];
        $slackbotIds  = self::slackbotDirectIds($onlyMine);
        $notes        = $channels->only(array_diff($onlyMine, $slackbotIds));
        $usedNotes    = $notes->whereNotNull('last_message_at');
        $notesIds     = array_flip(($usedNotes->isNotEmpty() ? $usedNotes : $notes)->modelKeys());
        $buriedIds    = array_flip([...$slackbotIds, ...array_diff($notes->modelKeys(), array_keys($notesIds))]);
        $mutedIds     = array_flip($direct ? \App\Actions\Chat\Staff\StaffUnreadNumber::mutedChannelIds($user) : \App\Actions\Chat\Staff\StaffUnreadNumber::mutedDeskIds($user));
        $hiddenIds    = $direct ? $channels->filter(fn (SlackChannel $channel) => ArchiveSlackDirect::isHidden($user, $channel->id, $channel->last_message_at))->keyBy('id')->all() : [];
        $countedIds   = $public ? array_flip(\App\Actions\Chat\Staff\StaffUnreadNumber::countedPublicDeskIds($user)) : [];
        $countsMine   = fn (SlackChannel $channel): bool => $direct || (!$channel->is_archived && !isset($mutedIds[$channel->id]));
        $countsHere   = fn (SlackChannel $channel): bool => $direct || ($countsMine($channel) && (!$public || isset($countedIds[$channel->id])));
        $myDeskIds    = $public ? array_flip(\App\Actions\Chat\Staff\StaffUnreadNumber::joinedPublicDeskIds($user)) : [];
        $closedIds    = $direct ? array_flip(self::closedDirectIds($channels->modelKeys())) : [];
        $workspace    = $public ? \App\Actions\Chat\Staff\Slack\SlackWorkspace::main() : null;
        $writesOwn    = $workspace && SlackWriteAccess::allows($user) && !SlackWriteAccess::reasonUnavailable($user, $workspace);
        $joinedIds    = $writesOwn ? array_flip(SlackChannelMember::whereIn('slack_channel_id', $channels->modelKeys())->whereIn('slack_user_id', SlackChannel::linkedSlackIds($user))->pluck('slack_channel_id')->all()) : [];

        return collect($channels->map(fn (SlackChannel $channel) => ['channel' => $channel, 'last_message_at' => $channel->last_message_at, 'name' => $channel->name])->all())
            ->sortBy([['last_message_at', 'desc'], ['name', 'asc']])
            ->pluck('channel')
            ->map(fn (SlackChannel $channel) => [
                'id'              => $channel->id,
                'slack_id'        => $channel->slack_id,
                'name'            => $direct ? $directNames[$channel->id] : $channel->name,
                'topic'           => ($channel->data['topic']['value'] ?? null) ?: ($channel->data['purpose']['value'] ?? null) ?: null,
                'is_archived'     => $channel->is_archived,
                'workspace'       => $channel->slack_team_id ? SlackWorkspace::forTeam($channel->slack_team_id)?->name : null,
                'other_user_id'   => $otherUserIds[$channel->id] ?? null,
                'avatar'          => $avatars[$channel->id] ?? null,
                'slack_workspace' => $direct ? $directPlaces[$channel->slack_team_id ?? ''] ?? null : null,
                'is_notes'        => isset($notesIds[$channel->id]),
                'is_closed'       => $direct && ($channel->is_archived || isset($closedIds[$channel->id]) || isset($buriedIds[$channel->id]) || isset($hiddenIds[$channel->id])),
                'is_hidden'       => isset($hiddenIds[$channel->id]),
                'in_list'         => !$public || (bool) $channel->in_list,
                'is_joined'       => !$public || isset($myDeskIds[$channel->id]),
                'last_message_at' => $channel->last_message_at ? Carbon::parse($channel->last_message_at)->toIso8601String() : null,
                'unread_count'    => $reads[$channel->id]['count'] ?? 0,
                'unread_mentions' => $countsMine($channel) ? $reads[$channel->id]['mentions'] ?? 0 : 0,
                'counts_mentions' => $countsHere($channel),
                'is_muted'        => isset($mutedIds[$channel->id]),
                'can_leave'       => isset($joinedIds[$channel->id]) && !$channel->is_archived,
                'can_leave_group' => $channel->direct_type === 'mpim',
                'last_read_ts'    => $reads[$channel->id]['last_read_ts'] ?? null,
            ])
            ->values()
            ->all();
    }

    /**
     * Public channels that belong in the person's V·Desks list: not hidden by a Verba admin, and shown to everyone or to
     * one of the person's organisations (INI-595). The page still gets every channel the person may read, flagged
     * in_list, so links, jump and search reach the rest; the sidebar also keeps starred, open and unread ones.
     */
    private function inListQuery(User $user): \Illuminate\Database\Query\Builder
    {
        $organisationIds = $user->employees()->pluck('employees.organisation_id')->map(fn ($id) => (int) $id)->all();

        return SlackChannel::query()->select('slack_channels.id')
            ->where('is_hidden_in_lists', false)
            ->when($organisationIds, fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereDoesntHave('organisations')
                ->orWhereHas('organisations', fn (Builder $query) => $query->whereIn('organisations.id', $organisationIds))))
            ->toBase();
    }

    /**
     * The channel list and its live channel, computed once and only when a response asks for them. Deferred, they
     * come as one group after the page has opened; a person who is not active cannot read Slack, so they get none.
     *
     * Private channels come in their own list, never in slack_channels, and have no live channel yet: grp.slack.{group}
     * carries public channels only.
     *
     * @return array{slack_channels: mixed, slack_private_channels: mixed, slack_live_channel: mixed, desk_starred: array<int, string>, desk_muted: list<int>, chat_categories: list<array{id: string, section: string, name: string, items: list<string>}>}
     */
    public function listProps(Group $group, User $user, bool $deferred = false): array
    {
        $starred = Arr::get($user->settings, 'desk_starred') ?? [];
        $muted   = fn (): array => \App\Actions\Chat\Staff\StaffUnreadNumber::mutedChannelIds($user);
        $categories = \App\Actions\UI\Profile\UpdateProfile::chatCategoriesOf($user);

        if (!$user->status) {
            return ['slack_channels' => [], 'slack_private_channels' => [], 'slack_listed_channels' => [], 'slack_direct_channels' => [], 'slack_live_channel' => null, 'slack_live_team_channels' => [], 'desk_starred' => $starred, 'desk_muted' => \App\Actions\Chat\Staff\StaffUnreadNumber::mutedDeskIdsOf($user), 'chat_categories' => $categories, 'slack_private_opt_in' => null, 'is_verba_admin' => false];
        }

        $aikuId      = fn (): ?int => VerbaQuestion::routeFor($user) ? GetAikuAssistant::run($group->id)->id : null;
        $memo        = null;
        $channels    = function () use (&$memo, $user): array {
            return $memo ??= $this->channels($user);
        };
        $liveChannel = fn () => SlackChannel::userMayReadPublicChannels($user) && collect($channels())->contains(fn (array $channel) => $channel['workspace'] === null) ? 'grp.slack.'.$group->id : null;
        $teamLive    = fn (): array => !SlackChannel::userMayReadPublicChannels($user) ? [] : SlackChannel::visibleTo($user)->whereNotNull('slack_team_id')->distinct()->pluck('slack_team_id')
            ->map(fn (string $teamId) => 'grp.slack.'.$group->id.'.team.'.$teamId)->values()->all();
        $private     = fn (): array => $this->channels($user, private: true);
        $direct      = fn (): array => $this->channels($user, direct: true);
        $listed      = fn (): array => $this->listedChannels($user);
        $isAdmin     = $user->authTo(GroupPermissionsEnum::VERBA_ADMIN->value);

        return $deferred
            ? ['slack_private_opt_in' => Inertia::defer(fn () => $this->privateOptIn($user), 'slack'), 'slack_channels' => Inertia::defer($channels, 'slack'), 'slack_private_channels' => Inertia::defer($private, 'slack'), 'slack_listed_channels' => Inertia::defer($listed, 'slack'), 'slack_direct_channels' => Inertia::defer($direct, 'slack'), 'slack_live_channel' => Inertia::defer($liveChannel, 'slack'), 'slack_live_team_channels' => Inertia::defer($teamLive, 'slack'), 'desk_starred' => $starred, 'desk_muted' => Inertia::defer($muted, 'slack'), 'chat_categories' => $categories, 'aiku_user_id' => Inertia::defer($aikuId, 'slack'), 'is_verba_admin' => $isAdmin]
            : ['slack_private_opt_in' => $this->privateOptIn($user), 'slack_channels' => $channels, 'slack_private_channels' => $private, 'slack_listed_channels' => $listed, 'slack_direct_channels' => $direct, 'slack_live_channel' => $liveChannel, 'slack_live_team_channels' => $teamLive, 'desk_starred' => $starred, 'desk_muted' => $muted(), 'chat_categories' => $categories, 'aiku_user_id' => $aikuId, 'is_verba_admin' => $isAdmin];
    }

    /**
     * The private conversations yes (INI-429) offered where it matters, on Verbs (DMs) and Verbrations, until the person has given it
     * in each workspace they have an account in (INI-629), the main one first.
     *
     * @return array{workspace: string|null, consent_version: string, terms_version: string, start_route: array{name: string, parameters: array<string, string>}, unavailable_reason: string|null}|null
     */
    public function privateOptIn(User $user): ?array
    {
        if (!SlackWriteAccess::privateOptInOpen() || !SlackWriteAccess::allows($user)) {
            return null;
        }
        $workspaces = collect(\App\Actions\Chat\Staff\Slack\SlackWorkspace::all())->filter(fn ($workspace) => $workspace->personOf($user) !== null);
        $workspace  = $workspaces->isEmpty()
            ? \App\Actions\Chat\Staff\Slack\SlackWorkspace::main()
            : $workspaces->first(fn ($workspace) => !SlackConnection::forWorkspace($workspace)->where('user_id', $user->id)->first()?->hasPrivateConsent());
        if (!$workspace) {
            return null;
        }

        return [
            ...SlackWriteAccess::privateStart($workspace),
            'unavailable_reason' => StartSlackConnection::unavailableReason($user, $workspace),
        ];
    }

    /**
     * Private channels the viewer is not in but whose members chose to list them: the name and size only, to ask to join.
     *
     * @return list<array{id: int, name: string|null, member_count: int, requested: bool}>
     */
    public function listedChannels(User $user): array
    {
        return SlackChannel::listedTo($user)
            ->where('is_archived', false)
            ->select(['id', 'name', 'slack_team_id'])
            ->withCount('members')
            ->addSelect(['requested' => DB::table('slack_channel_join_requests')->selectRaw('1')->whereColumn('slack_channel_id', 'slack_channels.id')->where('user_id', $user->id)->limit(1)])
            ->orderBy('name')
            ->get()
            ->map(fn (SlackChannel $channel) => [
                'id'           => $channel->id,
                'name'         => $channel->name,
                'member_count' => $channel->members_count,
                'requested'    => (bool) $channel->requested,
            ])
            ->all();
    }

    private function tsParameter(ActionRequest $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) && preg_match('/^\d{1,12}\.\d{1,8}$/', $value) ? $value : null;
    }

    /**
     * A bookmark link is whatever someone typed in Slack: it is linked only when it passes the formatter's check.
     *
     * @return list<array{id: int, title: string, url: string|null, emoji_name: string|null, emoji: array<string, mixed>|null}>
     */
    public function bookmarks(SlackChannel $slackChannel): array
    {
        $bookmarks = $slackChannel->bookmarks()->whereNull('removed_in_slack_at')->orderBy('position')->orderBy('id')
            ->get(['id', 'title', 'link', 'emoji']);
        $emojiName = fn (?string $emoji) => $emoji ? trim($emoji, ':') : null;
        $emoji     = ResolveSlackEmoji::make()->many($bookmarks->map(fn (SlackChannelBookmark $bookmark) => $emojiName($bookmark->emoji))->filter()->unique()->values()->all());

        return $bookmarks->map(fn (SlackChannelBookmark $bookmark) => [
            'id'    => $bookmark->id,
            'title' => $bookmark->title ?: ($bookmark->link ?? ''),
            'url'   => FormatSlackMessages::isSafeUrl($bookmark->link) ? $bookmark->link : null,
            'emoji_name' => $emojiName($bookmark->emoji),
            'emoji' => $emoji[$emojiName($bookmark->emoji) ?? ''] ?? null,
        ])->values()->all();
    }

    public function htmlResponse(Group $group, ActionRequest $request): Response
    {
        $title         = __('Verba');
        $slackChannel  = $this->slackChannel;
        $list          = $this->listProps($group, $request->user());

        $breadcrumbs   = ShowStaffMessaging::make()->getBreadcrumbs(null);
        $channelName   = $slackChannel?->direct_type ? self::directName($slackChannel, $request->user()) : $slackChannel?->name;
        if ($slackChannel) {
            $breadcrumbs[] = [
                'type'   => 'simple',
                'simple' => [
                    'route' => ['name' => $slackChannel->direct_type ? 'grp.chat.staff.direct.slack.show' : ($slackChannel->is_private ? 'grp.chat.staff.groups.slack.show' : 'grp.chat.staff.slack.show'), 'parameters' => ['slackChannel' => $slackChannel->id]],
                    'label' => ($slackChannel->is_private ? '' : '#').$channelName,
                ],
            ];
        }

        return Inertia::render(
            'Chat/StaffMessaging',
            [
                'breadcrumbs'    => $breadcrumbs,
                'title'          => $slackChannel ? ($slackChannel->is_private ? '' : '#').$channelName : $title,
                'pageHead'       => [
                    'title' => $title,
                    'icon'  => [
                        'icon'  => ['fal', 'fa-comments'],
                        'title' => $title,
                    ],
                ],
                'selected_ulid'  => null,
                'calls_enabled'  => StaffCall::isEnabled(),
                ...$list,
                'slack_channel'      => fn () => $slackChannel ? $this->channelProps($slackChannel, $request->user()) : null,
                'slack_thread_ts' => $slackChannel ? $this->tsParameter($request, 'thread') : null,
                'slack_around_ts' => $slackChannel ? $this->tsParameter($request, 'around') : null,
                'slack_reply_ts'  => $slackChannel ? $this->tsParameter($request, 'reply') : null,
                'slack_messages'  => $slackChannel
                    ? Inertia::scroll(fn () => GetSlackChannelMessages::make()->handle($slackChannel, aroundTs: $this->tsParameter($request, 'around')))->defer()
                    : null,
            ]
        );
    }

    /**
     * A Slack DM or group DM is written to only with the person's own token and their private opt-in (INI-593), never by
     * the stand-in bot; without them the box gives the reason. Messages, edits, deletes, reactions, pins, bookmarks and
     * files; no channel changes (direct).
     *
     * @return array{allowed: bool, reason: string|null, stand_in: bool, direct: bool, connect_url: string|null, people?: list<array{id: string, label: string}>, channels?: list<array{id: string, label: string}>, member_count?: int, max_file_bytes?: int, max_large_file_bytes?: int|null}
     */
    public function directWriteState(User $user, SlackChannel $slackChannel, ?SlackWorkspace $workspace = null): array
    {
        $allowed = true;
        $reason  = self::isClosedDirect($slackChannel) ? __('This conversation is closed in Slack, the other person is no longer there.') : SlackWriteAccess::directReasonUnavailable($user, $workspace ?? SlackWorkspace::ofPersonIn($user, $slackChannel) ?? SlackWorkspace::forChannel($slackChannel));
        $state   = [
            'allowed'     => $allowed,
            'reason'      => $reason,
            'stand_in'    => false,
            'direct'      => true,
            'connect_url' => $reason && !self::isClosedDirect($slackChannel) && app()->environment(SlackWriteAccess::WRITE_ENVIRONMENTS) ? route('grp.profile.edit', ['section' => 'slack']) : null,
        ];
        if (!$allowed || $reason) {
            return $state;
        }

        $members = $slackChannel->members()->pluck('slack_user_id');

        return [
            ...$state,
            'people'       => self::labelled(SlackUser::whereIn('slack_id', $members)->where('is_bot', false)->where('is_deleted', false)->get(['slack_id', 'display_name', 'real_name', 'name', 'user_id', 'is_bot']))
                ->sortBy('label')->values()->all(),
            'channels'     => [],
            'member_count' => $members->count(),
            'max_file_bytes' => \App\Actions\Chat\Staff\Slack\Write\UploadSlackFile::maxBytes(),
            'max_large_file_bytes' => \App\Actions\Chat\Staff\Slack\Write\UploadSlackLargeFile::maxBytes(),
        ];
    }

    /**
     * A private channel's box (INI-636): as a DM's, plus here, channel and the public channels the person may mention, and
     * the people of the same workspace outside the channel after its members, marked outside so the box shows them grey (INI-723; never to a Verba guest).
     * Null (read only) where writing is not open: an archived channel, another workspace's, or someone who may not write.
     *
     * @return array<string, mixed>|null
     */
    public function privateWriteState(User $user, SlackChannel $slackChannel): ?array
    {
        if (!SendSlackMessage::mayWritePrivate($user, $slackChannel)) {
            return null;
        }
        $state = $this->directWriteState($user, $slackChannel, SendSlackMessage::privateWorkspaceFor($user, $slackChannel));

        if ($state['reason']) {
            return $state;
        }
        $teamId  = SendSlackMessage::privateWorkspaceFor($user, $slackChannel)?->slackTeamId();
        $outside = $user->isVerbaGuest() || !$teamId ? [] : SlackUser::whereNotIn('slack_id', $slackChannel->members()->select('slack_user_id'))->where('is_bot', false)->where('is_deleted', false)
            ->where('data->team_id', $teamId)
            ->get(['slack_id', 'display_name', 'real_name', 'name', 'user_id', 'is_bot'])
            ->pipe(fn ($people) => self::labelled($people))
            ->map(fn (array $person) => [...$person, 'outside' => true])
            ->sortBy('label')->values()->all();

        return [
            ...$state,
            'people'   => [['id' => '!here', 'label' => 'here'], ['id' => '!channel', 'label' => 'channel'], ...$state['people'], ...$outside],
            'channels' => $this->mentionableChannels($user, $slackChannel),
        ];
    }

    /**
     * @return list<array{id: string, label: string}>
     */
    private function mentionableChannels(User $user, SlackChannel $here): array
    {
        return SlackChannel::visibleTo($user)->where(fn ($query) => $here->slack_team_id === null ? $query->whereNull('slack_team_id') : $query->where('slack_team_id', $here->slack_team_id))->orderBy('name')->get(['slack_id', 'name', 'slack_team_id'])->map(fn (SlackChannel $channel) => ['id' => $channel->slack_id, 'label' => (string) $channel->name])->all();
    }

    /**
     * The DMs among these whose other person has left Slack (HELP-5230): they leave the sidebar and are found in People.
     *
     * @param list<int> $channelIds
     * @return list<int>
     */
    public static function closedDirectIds(array $channelIds): array
    {
        if ($channelIds === []) {
            return [];
        }

        return SlackChannelMember::whereIn('slack_channel_id', SlackChannel::whereIn('id', $channelIds)->where('direct_type', 'im')->select('id'))
            ->whereIn('slack_user_id', SlackUser::where('is_deleted', true)->select('slack_id'))
            ->distinct()->pluck('slack_channel_id')->all();
    }

    public static function isClosedDirect(SlackChannel $slackChannel): bool
    {
        return $slackChannel->is_archived || ($slackChannel->direct_type === 'im'
            && SlackUser::whereIn('slack_id', $slackChannel->members()->select('slack_user_id'))->where('is_deleted', true)->exists());
    }

    /**
     * Whether the composer shows, and when it cannot be used yet, the sentence saying why and the way to connect.
     *
     * When the person can write, also who and which channels the box may mention: live people, members of this channel first.
     *
     * @return array{allowed: bool, reason: string|null, stand_in: bool, connect_url: string|null, people?: list<array{id: string, label: string}>, channels?: list<array{id: string, label: string}>, member_count?: int, max_file_bytes?: int, max_large_file_bytes?: int|null}
     */
    public function writeState(User $user, ?SlackChannel $slackChannel = null): array
    {
        $workspace = $slackChannel
            ? (\App\Actions\Chat\Staff\Slack\SlackWorkspace::ofPersonIn($user, $slackChannel) ?? \App\Actions\Chat\Staff\Slack\SlackWorkspace::forChannel($slackChannel))
            : \App\Actions\Chat\Staff\Slack\SlackWorkspace::main();
        $allowed   = SlackWriteAccess::allows($user) && $workspace !== null;
        $reason    = $allowed ? SlackWriteAccess::reasonUnavailable($user, $workspace) : null;
        $standIn   = $reason && SlackWriteClient::standInFor($user, $workspace) !== null;
        $state     = [
            'allowed'     => $allowed,
            'reason'      => $reason,
            'stand_in'    => $standIn,
            'connect_url' => $reason && app()->environment(SlackWriteAccess::WRITE_ENVIRONMENTS) && $workspace->personOf($user) ? route('grp.profile.edit', ['section' => 'slack']) : null,
        ];
        if (!$allowed || ($reason && !$standIn) || !$slackChannel) {
            return $state;
        }

        $members = $slackChannel->members()->pluck('slack_user_id')->flip();
        $people  = SlackUser::where('is_bot', false)->where('is_deleted', false)
            ->when(SlackChannel::readsOnlyMemberChannels($user), fn ($query) => $query->whereIn('slack_id', $members->keys()))
            ->get(['slack_id', 'display_name', 'real_name', 'name', 'user_id', 'is_bot'])
            ->pipe(fn ($people) => self::labelled($people))
            ->map(fn (array $person) => [...$person, 'member' => $members->has($person['id'])])
            ->sortBy([['member', 'desc'], ['label', 'asc']])
            ->map(fn (array $person) => ['id' => $person['id'], 'label' => $person['label'], 'user_id' => $person['user_id']])
            ->values()->all();

        return [
            ...$state,
            'people'       => [['id' => '!here', 'label' => 'here'], ['id' => '!channel', 'label' => 'channel'], ...$people],
            'channels'     => $this->mentionableChannels($user, $slackChannel),
            'member_count' => $members->count(),
            'max_file_bytes' => \App\Actions\Chat\Staff\Slack\Write\UploadSlackFile::maxBytes(),
            'max_large_file_bytes' => \App\Actions\Chat\Staff\Slack\Write\UploadSlackLargeFile::maxBytes(),
        ];
    }

    /**
     * The header of an open Slack channel: names, topic, members, pins, bookmarks, what the person may write and their
     * wallpaper. The web page and the staff app show the same.
     *
     * @return array<string, mixed>
     */
    public function channelProps(SlackChannel $slackChannel, User $viewer): array
    {
        $props = $this->channelHeader($slackChannel, $viewer);

        return [...$props, 'options' => self::deskOptions($slackChannel, $viewer, $props['write'], $props['is_mine'])];
    }

    /**
     * What the person may do with a V·Desk, worked out once here so every app offers exactly these (Louis, 22 Dec 2026):
     * the actions behind them refuse anything else. Direct chats and private desks have none of these.
     *
     * @param  array<string, mixed>  $write
     * @return array{can_add_people: bool, can_change_topic: bool, can_rename: bool, can_leave: bool, can_archive: bool, can_join: bool, can_move_to_verba: bool}
     */
    public static function deskOptions(SlackChannel $slackChannel, User $viewer, ?array $write, ?bool $isMine): array
    {
        $isOpenDesk = $slackChannel->is_public && !$slackChannel->is_private && !$slackChannel->direct_type && !$slackChannel->is_archived && !$slackChannel->detached_at;
        $writesOwn  = $isOpenDesk && ($write['allowed'] ?? false) && !($write['reason'] ?? null);
        $standIn    = $isOpenDesk && ($write['stand_in'] ?? false);
        $manages    = \App\Actions\Chat\Staff\Slack\Write\UpdateSlackPublicChannel::managesDesks($viewer);
        $isAdmin    = $viewer->authTo(\App\Enums\SysAdmin\Authorisation\GroupPermissionsEnum::VERBA_ADMIN->value);

        return [
            'can_add_people'    => $writesOwn && $isMine === true,
            'can_change_topic'  => $writesOwn || ($standIn && $manages),
            'can_rename'        => $writesOwn && $manages,
            'can_leave'         => $writesOwn && $isMine === true,
            'can_archive'       => $writesOwn && $isMine === true,
            'can_join'          => $writesOwn && $isMine === false,
            'can_move_to_verba' => $isAdmin && self::isDetachable($slackChannel, $viewer),
        ];
    }

    /**
     * The same conditions DetachSlackChannel checks before moving a channel to Verba, so the option only shows when it works.
     */
    private static function isDetachable(SlackChannel $channel, User $viewer): bool
    {
        return $channel->group_id === $viewer->group_id && $channel->is_public && !$channel->is_private && $channel->direct_type === null
            && !$channel->is_ignored && $channel->deleted_in_slack_at === null && $channel->detached_at === null
            && !($channel->staffConversation !== null && $channel->detach === null)
            && !data_get($channel->data, 'is_general')
            && ($channel->is_archived || \App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess::allows($viewer));
    }

    /**
     * @return array<string, mixed>
     */
    private function channelHeader(SlackChannel $slackChannel, User $viewer): array
    {
        $name = $slackChannel->direct_type ? self::directName($slackChannel, $viewer) : $slackChannel->name;

        return [
                    'id'           => $slackChannel->id,
                    'name'         => $name,
                    'slack_name'   => $slackChannel->getRawOriginal('name'),
                    'is_direct'    => (bool) $slackChannel->direct_type,
                    'other_user_id' => $slackChannel->direct_type === 'im' ? SlackUser::whereIn('slack_id', $slackChannel->members()->select('slack_user_id'))->whereNotIn('slack_id', SlackChannel::linkedSlackIds($viewer))->whereNotNull('user_id')->value('user_id') : null,
                    'avatar'       => $slackChannel->direct_type === 'im' ? self::directAvatars([$slackChannel->id], $viewer)[$slackChannel->id] ?? null : null,
                    'slack_workspace' => $slackChannel->direct_type ? SlackWorkspace::forChannel($slackChannel)?->displayName() : null,
                    'topic'        => ($slackChannel->data['topic']['value'] ?? null) ?: null,
                    'purpose'      => ($slackChannel->data['purpose']['value'] ?? null) ?: null,
                    'is_archived'  => $slackChannel->is_archived,
                    'is_private'   => $slackChannel->is_private,
                    'live_channel' => $slackChannel->is_public && SlackChannel::userMayReadPublicChannels($viewer) ? \App\Events\SlackChannelMessageChanged::channelName($slackChannel) : null,
                    'is_listed'    => $slackChannel->is_private && !$slackChannel->direct_type ? $slackChannel->is_listed : null,
                    'brought_by'   => $slackChannel->is_private && $slackChannel->brought_by_user_id ? User::whereKey($slackChannel->brought_by_user_id)->first()?->chatName() : null,
                    'direct_gaps'  => GetSlackDirectGaps::make()->handle($slackChannel, $viewer),
                    'member_user_ids' => $slackChannel->direct_type ? self::directMemberUserIds($slackChannel, $viewer) : null,
                    'member_count' => $slackChannel->members()->count(),
                    'is_mine'      => $slackChannel->is_public && !$slackChannel->direct_type ? $slackChannel->members()->whereIn('slack_user_id', SlackChannel::linkedSlackIds($viewer))->exists() : null,
                    'pinned_count' => $slackChannel->messages()->whereNotNull('pinned_at')->count(),
                    'bookmarks'    => $this->bookmarks($slackChannel),
                    'last_read_ts' => DB::table('slack_channel_reads')->where('user_id', $viewer->id)->where('slack_channel_id', $slackChannel->id)->value('last_read_ts'),
                    'write'        => $slackChannel->direct_type ? $this->directWriteState($viewer, $slackChannel) : ($slackChannel->is_private ? $this->privateWriteState($viewer, $slackChannel) : $this->writeState($viewer, $slackChannel)),
                    'wallpaper'        => StaffChatWallpaper::forSlackChannel($viewer, $slackChannel->id),
                    'wallpaper_is_set' => (bool) Arr::get($viewer->settings, "chat_wallpaper_channels.$slackChannel->id"),
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, SlackUser>  $people
     * @return \Illuminate\Support\Collection<int, array{id: string, label: string, user_id: int|null}>
     */
    private static function labelled(\Illuminate\Support\Collection $people): \Illuminate\Support\Collection
    {
        $names = SlackUser::shownNames($people);

        return $people->map(fn (SlackUser $person) => ['id' => $person->slack_id, 'label' => $names[$person->slack_id] ?? $person->slack_id, 'user_id' => $person->user_id])->toBase();
    }
}
