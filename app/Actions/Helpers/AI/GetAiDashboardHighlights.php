<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\AI;

use App\Actions\Chat\Reports\GetChatAiAcceptance;
use App\Actions\CRM\ShoppingAssistant\GetShoppingAssistantBudget;
use App\Actions\CRM\ShoppingAssistant\GetShoppingAssistantReport;
use App\Actions\CRM\ShoppingAssistant\GetShoppingAssistantSettings;
use App\Models\SysAdmin\Group;
use App\Models\Web\Website;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The slow figures of the AI dashboard: OpenRouter's balance (two outside calls), Aura and Merlin.
 * WarmAiDashboardHighlights rebuilds them every five minutes. Opening the page only reads what it
 * stored, never builds it: with nothing stored yet it queues the rebuild and shows the rest. Merlin's
 * attribution query takes over 3 seconds on production, so it is rebuilt about once an hour.
 */
class GetAiDashboardHighlights
{
    use AsAction;

    public const int CACHE_SECONDS = 86400;

    public const int MERLIN_DAYS = 30;

    public const int MERLIN_CACHE_SECONDS = 3500;

    /**
     * @return array{balance: array<string, mixed>|null, paid_by: array<string, float>, aura: array<string, mixed>, merlin: array<string, mixed>}|null
     */
    public function handle(Group $group): ?array
    {
        $highlights = Cache::get(self::cacheKey($group));

        if ($highlights === null) {
            WarmAiDashboardHighlights::dispatch();
        }

        return $highlights;
    }

    public static function cacheKey(Group $group): string
    {
        return "ai-dashboard-highlights:$group->id";
    }

    /**
     * @return array{balance: array<string, mixed>|null, paid_by: array<string, float>, aura: array<string, mixed>, merlin: array<string, mixed>}
     */
    public function build(Group $group): array
    {
        return [
            'balance' => GetOpenRouterBalance::run(),
            'paid_by' => $this->paidBy(),
            'aura'    => $this->aura($group),
            'merlin'  => Cache::remember(self::cacheKey($group).':merlin', self::MERLIN_CACHE_SECONDS, fn () => $this->merlin($group)),
        ];
    }

    /**
     * Who pays for this month's calls. Calls without byok_cost do not say which key paid, so they stay apart.
     *
     * @return array{anthropic_keys: float, other_keys: float, openrouter: float, unknown: float}
     */
    private function paidBy(): array
    {
        $paidBy = DB::table('ai_usages')
            ->where('created_at', '>=', now()->startOfMonth())
            ->selectRaw("coalesce(sum(byok_cost) filter (where model like 'anthropic/%'), 0) as anthropic_keys")
            ->selectRaw("coalesce(sum(byok_cost) filter (where model is null or model not like 'anthropic/%'), 0) as other_keys")
            ->selectRaw('coalesce(sum(cost - byok_cost), 0) as openrouter')
            ->selectRaw('coalesce(sum(cost) filter (where byok_cost is null), 0) as unknown')
            ->first();

        return array_map('floatval', (array) $paidBy);
    }

    /**
     * @return array{rate: ?int, decided: int, target: int, this_week: ?int, last_week: ?int, low_shops: int, low_below: int, questions: int}
     */
    private function aura(Group $group): array
    {
        $acceptance = GetChatAiAcceptance::run($group);
        $rate       = fn (array $period, int $minimum = 1) => $period['decided'] >= $minimum ? (int) round(100 * $period['adopted'] / $period['decided']) : null;
        $weeks      = array_reverse($acceptance['weeks']);

        return [
            'rate'      => $rate($acceptance),
            'decided'   => $acceptance['decided'],
            'target'    => $acceptance['target'],
            'this_week' => $rate($weeks[0], GetChatAiAcceptance::MIN_DRAFTS_FOR_WEEK),
            'last_week' => $rate($weeks[1], GetChatAiAcceptance::MIN_DRAFTS_FOR_WEEK),
            'low_shops' => count($acceptance['bands']['low']),
            'low_below' => $acceptance['medium'],
            'questions' => DB::table('chat_aura_questions')
                ->where('group_id', $group->id)
                ->where('created_at', '>=', now()->subDays(GetChatAiAcceptance::RATE_DAYS))
                ->count(),
        ];
    }

    /**
     * The same period, conversations and attribution as Merlin's own report opens with.
     *
     * @return array{name: string, currency: string, conversations: int, orders: int, revenue: float, cost: float, cost_currency: string, paused: array<int, string>}
     */
    private function merlin(Group $group): array
    {
        $websites = Website::where('group_id', $group->id)->get();
        $today    = CarbonImmutable::today();
        $report   = GetShoppingAssistantReport::make();

        $conversations = $report->conversationsQuery(
            ['website_ids' => $websites->pluck('id')->all(), 'language' => null, 'entry_point' => null, 'shop_type' => null, 'country' => null],
            $today->subDays(self::MERLIN_DAYS - 1),
            $today->endOfDay()
        );

        $figures = $report->selectWithAttribution(
            $conversations,
            'grp_net_amount',
            <<<'SQL'
            select
                (select count(*) from convs) as conversations,
                (select coalesce(sum(convs.cost), 0) from convs) as cost,
                (select count(distinct lines.order_id) from lines) as orders,
                (select coalesce(sum(lines.amount), 0) from lines) as revenue
            SQL
        )[0];

        $usdRate = $report->usdRate($group->currency->code);

        return [
            'name'          => GetShoppingAssistantSettings::nameInGroup($group->id),
            'currency'      => $group->currency->code,
            'conversations' => (int) $figures->conversations,
            'orders'        => (int) $figures->orders,
            'revenue'       => (float) $figures->revenue,
            'cost'          => (float) $figures->cost * ($usdRate ?? 1),
            'cost_currency' => $usdRate === null ? 'USD' : $group->currency->code,
            'paused'        => $websites
                ->filter(fn (Website $website) => data_get($website->settings, 'shopping_assistant.enabled') && GetShoppingAssistantBudget::run($website)['paused'])
                ->pluck('domain')->values()->all(),
        ];
    }
}
