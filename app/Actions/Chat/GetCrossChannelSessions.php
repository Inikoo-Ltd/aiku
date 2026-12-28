<?php

/*
 * Author: Andi Ferdiawan <dev@aw-advantage.com>
 * Copyright (c) 2026, Andi Ferdiawan
 */

namespace App\Actions\Chat;

use App\Actions\Chat\ChatSession\FlagUrgentChatRequest;
use App\Actions\Chat\ChatSession\GetChatReplyPromise;
use App\Actions\Chat\ChatSession\GetChatSessions;
use App\Actions\Chat\MetaChatSession\UI\GetMetaChatSessions;
use App\Enums\CRM\Livechat\ChatSessionStatusEnum;
use App\Http\Resources\CRM\Livechat\ChatSessionListResource;
use App\Http\Resources\CRM\Livechat\MetaChatSessionListResource;
use App\Models\Chat\MetaChatSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Spam, trash and highlight are housekeeping views: the agent wants to clear the
 * backlog, not to think about which channel a conversation arrived on. This serves
 * them as one list, tagging every row with the channel it belongs to so the UI can
 * show an icon and route its actions to the right table.
 */
class GetCrossChannelSessions
{
    use AsAction;
    use WithChatAgentAuthorisation;

    public function rules(): array
    {
        return [
            'pairs'           => ['sometimes', 'array'],
            'pairs.*'         => ['string', 'regex:/^[a-z]+:(customer|guest)$/'],
            'statuses'        => ['sometimes', 'array'],
            'statuses.*'      => ['string', 'in:'.implode(',', array_column(ChatSessionStatusEnum::cases(), 'value'))],
            'closed_period'   => ['sometimes', 'string', 'in:'.implode(',', GetChatSessions::CLOSED_PERIODS)],
            'assigned_to_me'  => ['sometimes', 'integer'],
            'view_team'       => ['sometimes', 'boolean'],
            'is_spam'         => ['sometimes', 'boolean'],
            'is_rubbish'      => ['sometimes', 'boolean'],
            'trashed'         => ['sometimes', 'boolean'],
            'highlighted'     => ['sometimes', 'boolean'],
            'promised'        => ['sometimes', 'boolean'],
            'label_id'        => ['sometimes', 'integer'],
            'offline'         => ['sometimes', 'boolean'],
            'carrier'         => ['sometimes', 'boolean'],
            'colleague'       => ['sometimes', 'boolean'],
            'ds_kind'         => ['sometimes', 'string', 'in:'.implode(',', FlagUrgentChatRequest::KINDS)],
            'from_assistant'  => ['sometimes', 'boolean'],
            'unclaimed'       => ['sometimes', 'boolean'],
            'reply_state'     => ['sometimes', 'string', 'in:'.implode(',', GetChatSessions::REPLY_STATES)],
            'unread'          => ['sometimes', 'boolean'],
            'order'           => ['sometimes', 'string', 'in:newest,oldest'],
            'page'          => ['sometimes', 'integer', 'min:1'],
            'limit'           => ['sometimes', 'integer', 'min:1', 'max:50'],
            'search'          => ['sometimes', 'string', 'max:100'],
            'organisation_id' => ['sometimes', 'integer', 'exists:organisations,id'],
            'shop_id'         => ['sometimes', 'integer', 'exists:shops,id'],
            'shop_ids'        => ['sometimes', 'array'],
            'shop_ids.*'      => ['integer', 'exists:shops,id'],
            'agent_ids'       => ['sometimes', 'array'],
            'agent_ids.*'     => ['integer'],
        ];
    }

    /**
     * Both sources are asked for everything up to the requested page, then merged and
     * sliced. Paging two tables independently cannot preserve a single chronological
     * order, and these views are small enough that over-fetching costs nothing.
     *
     * @return array{rows: Collection, page: int, limit: int, has_more: bool, total: int}
     */
    public function handle(array $filters = []): array
    {
        $page  = max(1, (int) ($filters['page'] ?? 1));
        $limit = min(50, max(1, (int) ($filters['limit'] ?? 20)));
        $take  = min(200, $page * $limit);

        $sourceFilters = array_merge($filters, ['page' => 1, 'limit' => $take]);

        [$wantsSessions, $wantsWhatsapp] = $this->wantedSources($filters);

        $website = $wantsSessions ? GetChatSessions::make()->handle($sourceFilters) : null;
        $meta    = $wantsWhatsapp ? GetMetaChatSessions::make()->handle($sourceFilters) : null;

        $rows = collect($website?->items() ?? [])
            ->map(fn ($session) => ['channel' => $session->channel?->value ?? 'website', 'session' => $session])
            ->concat(
                collect($meta?->items() ?? [])->map(fn ($session) => ['channel' => 'whatsapp', 'session' => $session])
            );

        $rows = GetChatSessions::oldestFirst($filters)
            ? $rows->sort(function (array $a, array $b) {
                $urgent = (int) (FlagUrgentChatRequest::current($b['session']) !== null) - (int) (FlagUrgentChatRequest::current($a['session']) !== null);

                if ($urgent !== 0) {
                    return $urgent;
                }

                $priority = (int) GetChatReplyPromise::isWaiting($b['session']) - (int) GetChatReplyPromise::isWaiting($a['session']);

                return $priority !== 0 ? $priority : Carbon::parse($a['session']->waiting_since) <=> Carbon::parse($b['session']->waiting_since);
            })
            : $rows->sortBy(fn (array $row) => $this->lastActivityAt($row['session']), descending: ! GetChatSessions::ascending($filters));

        $rows = $rows->values();

        return [
            'rows'     => $rows->slice(($page - 1) * $limit, $limit)->values(),
            'page'     => $page,
            'limit'    => $limit,
            'has_more' => $rows->count() > $page * $limit
                || (bool) $website?->hasMorePages()
                || (bool) $meta?->hasMorePages(),
            'total'    => (int) $website?->total() + (int) $meta?->total(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function total(array $filters = []): int
    {
        [$wantsSessions, $wantsWhatsapp] = $this->wantedSources($filters);

        return ($wantsSessions ? GetChatSessions::make()->total($filters) : 0)
            + ($wantsWhatsapp ? GetMetaChatSessions::make()->total($filters) : 0);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{0: bool, 1: bool}
     */
    private function wantedSources(array $filters): array
    {
        // Asking for nothing in particular means everything, which is what the housekeeping
        // views want. Naming pairs asks only those, and a table nobody asked for is not queried
        // at all rather than queried and thrown away.
        $pairs    = (array) ($filters['pairs'] ?? []);
        $wantsAll = $pairs === [];

        $channels = collect($pairs)->map(fn ($pair) => explode(':', (string) $pair, 2)[0]);

        // Rubbish is a mark on an imported mailbox's backlog; WhatsApp has no such history and
        // no such column, so its bin is email and website only.
        $wantsWhatsapp = (! ($filters['is_rubbish'] ?? false)) && (! ($filters['carrier'] ?? false)) && (! ($filters['colleague'] ?? false))
            && empty($filters['label_id']) && empty($filters['offline']) && empty($filters['from_assistant'])
            && ($wantsAll || $channels->contains('whatsapp'));
        $wantsSessions = $wantsAll || $channels->contains(fn ($channel) => $channel !== 'whatsapp');

        return [$wantsSessions, $wantsWhatsapp];
    }

    protected function lastActivityAt($session)
    {
        return $session->last_visitor_message_at
            ?? $session->last_agent_message_at
            ?? $session->created_at;
    }

    public function asController(ActionRequest $request): array
    {
        return $this->handle($this->chatFiltersScopedTo($request->user(), $request->validated()));
    }

    public function jsonResponse(array $result): JsonResponse
    {
        $sessions = $result['rows']->map(function (array $row) {
            $resource = $row['session'] instanceof MetaChatSession
                ? MetaChatSessionListResource::make($row['session'])
                : ChatSessionListResource::make($row['session']);

            return array_merge($resource->resolve(), ['channel' => $row['channel']]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Cross channel chat sessions retrieved successfully',
            'data'    => [
                'sessions'   => $sessions,
                'pagination' => [
                    'current_page' => $result['page'],
                    'per_page'     => $result['limit'],
                    'has_more'     => $result['has_more'],
                    'total'        => $result['total'],
                ],
            ],
        ]);
    }
}
