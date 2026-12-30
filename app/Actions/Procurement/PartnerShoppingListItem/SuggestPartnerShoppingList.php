<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 27 Aug 2026 Malaga, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Procurement\PartnerShoppingListItem;

use App\Actions\Helpers\AI\Traits\WithAICreditErrorHandler;
use App\Actions\Helpers\AI\Traits\WithAIGateway;
use App\Actions\Procurement\OrgPartner\GetPartnerBuyingPriceFactor;
use App\Actions\Procurement\OrgPartner\GetPartnerSellingShopIds;
use App\Actions\Procurement\OrgPartner\PartnerSkoPrice;
use App\Actions\Production\JobOrder\BatchedUnitsForDemand;
use App\Actions\Procurement\OrgPartner\GetPartnerOrderCapacity;
use App\Actions\Procurement\OrgPartner\GetPartnerStockCoverBuckets;
use App\Enums\Catalogue\HealthRankEnum;
use App\Actions\OrgAction;
use App\Exceptions\AICreditException;
use App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum;
use App\Enums\Inventory\OrgStock\OrgStockStateEnum;
use App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum;
use App\Actions\Procurement\OrgPartner\GetPartnerLeadTime;
use App\Models\Helpers\Tag;
use App\Models\Procurement\OrgPartner;
use App\Models\Procurement\PartnerShoppingListItem;
use App\Models\SysAdmin\Organisation;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;
use Throwable;

class SuggestPartnerShoppingList extends OrgAction
{
    use WithAICreditErrorHandler;
    use WithAIGateway;

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $request->user()->authTo("procurement.{$this->organisation->id}.edit");
    }

    /**
     * @return array{currency: string, budget: float, total: float, lines: array<int, array{org_stock_id: int, code: string, name: string, quantity: float, price_per_sko: float, cost: float, reason: string}>}
     */
    public function handle(OrgPartner $orgPartner, float $budget, ?string $instruction = null, ?string $bucket = null, ?string $rank = null): array
    {
        $sellerStockIsNoLimit = (bool) $orgPartner->partner->is_manufacturing_hub;
        $candidates           = $this->candidates($orgPartner, $sellerStockIsNoLimit);

        if ($bucket) {
            $scopedStockIds = array_flip(GetPartnerStockCoverBuckets::make()->stockIdsInBucket($orgPartner, $bucket, $rank));
            $candidates     = array_values(array_filter(
                $candidates,
                fn (array $candidate) => isset($scopedStockIds[$candidate['stock_id']])
            ));
        }

        $lines = $instruction && $this->aiApiKey()
            ? $this->aiPick($candidates, $budget, $instruction, $sellerStockIsNoLimit)
            : [];

        if (empty($lines) && $sellerStockIsNoLimit && $bucket) {
            $lines = $this->fillFromRescueLines($orgPartner, $candidates, $budget, $bucket, $rank);
        }

        if (empty($lines)) {
            $lines = $this->greedyFill($candidates, $budget, $sellerStockIsNoLimit);
        }

        $lines    = $this->respectPartnerCap($orgPartner, $candidates, $lines);
        $capacity = GetPartnerOrderCapacity::run($orgPartner);

        return [
            'currency'    => $orgPartner->organisation->currency->code,
            'budget'      => $budget,
            'total'       => round(array_sum(array_column($lines, 'cost')), 2),
            'lines'       => $lines,
            'budget_left' => $this->budgetLeft($capacity['partner_capacity']['delivers_to_us_per_30d'], $capacity['list']['value']),
        ];
    }

    /**
     * Stop suggesting once the projected list value hits what the partner historically
     * delivers to us per month; A-rank and out-of-stock items are exempt from the cap.
     *
     * @param array<int, array<string, mixed>> $candidates
     * @param array<int, array<string, mixed>> $lines
     *
     * @return array<int, array<string, mixed>>
     */
    protected function rankPriority(?string $rank): int
    {
        return match ($rank) {
            'A' => 0,
            'B' => 1,
            'C' => 2,
            'D' => 4,
            'Z' => 5,
            default => 3,
        };
    }

    protected function budgetLeft(?float $cap, float $listValue): ?float
    {
        return $cap === null ? null : round(max(0, $cap - $listValue), 2);
    }

    protected function respectPartnerCap(OrgPartner $orgPartner, array $candidates, array $lines): array
    {
        $capacity = GetPartnerOrderCapacity::run($orgPartner);
        $cap      = $capacity['partner_capacity']['delivers_to_us_per_30d'];

        $candidatesById = collect($candidates)->keyBy('org_stock_id');
        $shareLeft      = $capacity['blocked']['warehouse_full']
            ? 0
            : max(0, $capacity['warehouse']['partner_share_limit'] - $capacity['warehouse']['partner_share_used']);

        $projected = $capacity['list']['value'];
        $kept      = [];
        foreach ($lines as $line) {
            $candidate = $candidatesById->get($line['org_stock_id'], []);

            if ($candidate['never_stocked'] ?? false) {
                if ($shareLeft <= 0) {
                    continue;
                }
                $shareLeft--;
            }

            if ($cap !== null && $projected >= $cap && !($candidate['cap_exempt'] ?? false)) {
                continue;
            }
            $projected += $line['cost'];
            $kept[]     = $line;
        }

        return $kept;
    }

    /**
     * Candidate partner SKOs with price, availability, buyer stock and average quarterly usage.
     * A manufacturing hub makes to order, so its shelf stock does not limit what can be suggested.
     * Only what the partner makes is suggested: the rest it holds is a rescue order, added by hand.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function candidates(OrgPartner $orgPartner, bool $sellerStockIsNoLimit = false): array
    {
        $rows = $this->candidatesQuery($orgPartner)
            ->whereNull('partner_shopping_list_items.id')
            ->whereRaw(PartnerShoppingListItem::madeBySellerSql('org_stocks.id'))
            ->when(!$sellerStockIsNoLimit, fn ($query) => $query->where('org_stocks.quantity_available', '>', 0))
            ->whereRaw('coalesce(buyer_org_stocks.is_excluded_from_auto_ordering, false) = false')
            ->whereRaw('not '.Tag::outOfOrderingSeasonSql('org_stocks.stock_id', (int) GetPartnerLeadTime::run($orgPartner)['days']))
            ->get()
            ->unique('id')
            ->values();

        $exchange = $this->exchange($orgPartner);

        return $rows->map(fn ($row) => $this->candidate($row, $exchange))->all();
    }

    public function exchange(OrgPartner $orgPartner): float
    {
        return $orgPartner->exchangeToOrgCurrency() * GetPartnerBuyingPriceFactor::run($orgPartner);
    }

    /**
     * Every active SKO the partner sells, with our side of it: stock, forecast and the open list line.
     */
    public function candidatesQuery(OrgPartner $orgPartner): Builder
    {
        return DB::table('org_stocks')
            ->leftJoin('org_stocks as buyer_org_stocks', function ($join) use ($orgPartner) {
                $join->on('buyer_org_stocks.stock_id', 'org_stocks.stock_id')
                    ->where('buyer_org_stocks.organisation_id', $orgPartner->organisation_id);
            })
            ->join('product_has_org_stocks', 'product_has_org_stocks.org_stock_id', 'org_stocks.id')
            ->join('products', 'products.id', 'product_has_org_stocks.product_id')
            ->leftJoin('org_stock_stats as buyer_stats', 'buyer_stats.org_stock_id', 'buyer_org_stocks.id')
            ->leftJoinSub(
                DB::table('partner_shopping_list_items')
                    ->where('org_partner_id', $orgPartner->id)
                    ->whereIn('state', ShoppingListItemStateEnum::onPartnerBuyerList())
                    ->whereNull('deleted_at')
                    ->groupBy('stock_id')
                    ->selectRaw('stock_id, max(id) as id, sum(quantity) as quantity'),
                'partner_shopping_list_items',
                'partner_shopping_list_items.stock_id',
                'org_stocks.stock_id'
            )
            ->where('org_stocks.organisation_id', $orgPartner->partner_id)
            ->where('org_stocks.state', OrgStockStateEnum::ACTIVE->value)
            ->whereRaw('coalesce(buyer_org_stocks.is_on_demand, false) = false')
            ->select([
                'org_stocks.id',
                'org_stocks.stock_id',
                'org_stocks.code',
                'org_stocks.name',
                'org_stocks.quantity_available as partner_available',
                'buyer_org_stocks.id as buyer_org_stock_id',
                'buyer_org_stocks.quantity_available as buyer_available',
                DB::raw(PartnerSkoPrice::factoredProductPriceSql('products', $orgPartner).' * '.PartnerSkoPrice::priceShareSql('products.id', 'org_stocks.id').' as product_price'),
                'product_has_org_stocks.quantity as skos_per_product_unit',
                'buyer_org_stocks.health_rank as buyer_health_rank',
                'buyer_stats.days_of_cover as buyer_days_of_cover',
                'buyer_stats.predicted_daily_usage as buyer_daily_usage',
                'buyer_stats.recommended_order_quantity as buyer_recommended',
                'org_stocks.packed_in',
                DB::raw('(select recommended_batch_size from artefacts where artefacts.org_stock_id = org_stocks.id and artefacts.deleted_at is null and artefacts.recommended_batch_size is not null limit 1) as batch_size'),
            ])
            ->tap(fn ($query) => PartnerSkoPrice::scopeToPricingProducts($query, GetPartnerSellingShopIds::run($orgPartner->partner), $orgPartner));
    }

    /**
     * @return array<string, mixed>
     */
    public function candidate(object $row, float $exchange): array
    {
        $skosPerProductUnit = (float) $row->skos_per_product_unit > 0 ? (float) $row->skos_per_product_unit : 1;

        return [
            'org_stock_id'      => $row->id,
            'stock_id'          => (int) $row->stock_id,
            'code'              => $row->code,
            'name'              => $row->name,
            'partner_available' => (float) $row->partner_available,
            'buyer_available'   => (float) ($row->buyer_available ?? 0),
            'quarterly_usage'   => round((float) ($row->buyer_daily_usage ?? 0) * 91, 1),
            'cap_exempt'        => ($row->buyer_org_stock_id && (float) ($row->buyer_available ?? 0) <= 0) || $row->buyer_health_rank === HealthRankEnum::A->value,
            'health_rank'       => $row->buyer_health_rank,
            'never_stocked'     => $row->buyer_org_stock_id === null,
            'price_per_sko'     => round((float) $row->product_price * $exchange / $skosPerProductUnit, 4),
            'days_of_cover'     => $row->buyer_days_of_cover !== null ? (float) $row->buyer_days_of_cover : null,
            'recommended'       => $row->buyer_recommended !== null ? (float) $row->buyer_recommended : null,
            'order_quantum'     => BatchedUnitsForDemand::make()->quantumInSkos($row->packed_in, $row->batch_size),
        ];
    }

    /**
     * @param array<int, int> $buyerOrgStockIds
     *
     * @return array<int, float> average quarterly SKO usage per buyer org stock
     */
    public function buyerQuarterlyUsage(array $buyerOrgStockIds): array
    {
        if (empty($buyerOrgStockIds)) {
            return [];
        }

        $fromDispatches = DB::table('delivery_note_items')
            ->whereIn('org_stock_id', $buyerOrgStockIds)
            ->where('quantity_dispatched', '>', 0)
            ->where('created_at', '>=', now()->subMonths(12))
            ->selectRaw('org_stock_id, sum(quantity_dispatched) / 4.0 as avg_usage')
            ->groupBy('org_stock_id')
            ->pluck('avg_usage', 'org_stock_id')
            ->map(fn ($value) => (float) $value)
            ->all();

        $missing = array_diff($buyerOrgStockIds, array_keys($fromDispatches));
        if (empty($missing)) {
            return $fromDispatches;
        }

        return $fromDispatches + $this->usageFromTimeSeries(array_values($missing));
    }

    /**
     * @param array<int, int> $buyerOrgStockIds
     *
     * @return array<int, float>
     */
    protected function usageFromTimeSeries(array $buyerOrgStockIds): array
    {
        return DB::table('org_stock_time_series')
            ->join('org_stock_time_series_records', 'org_stock_time_series_records.org_stock_time_series_id', 'org_stock_time_series.id')
            ->whereIn('org_stock_time_series.org_stock_id', $buyerOrgStockIds)
            ->where('org_stock_time_series.frequency', TimeSeriesFrequencyEnum::QUARTERLY->value)
            ->where('org_stock_time_series_records.from', '>=', now()->subMonths(15))
            ->selectRaw('org_stock_time_series.org_stock_id, avg(org_stock_time_series_records.sales_external + org_stock_time_series_records.sales_internal) as avg_usage')
            ->groupBy('org_stock_time_series.org_stock_id')
            ->pluck('avg_usage', 'org_stock_id')
            ->map(fn ($value) => (float) $value)
            ->all();
    }

    /**
     * A hub bucket is filled with the quantities the order button uses, which cover the partner's real
     * lead time; the stored recommended quantity assumes a fixed one.
     * Lines are rounded up to whole batches and taken worst first while they fit the budget.
     *
     * @param array<int, array<string, mixed>> $candidates
     *
     * @return array<int, array<string, mixed>>
     */
    protected function fillFromRescueLines(OrgPartner $orgPartner, array $candidates, float $budget, string $bucket, ?string $rank): array
    {
        $rescueLines = GetPartnerStockCoverBuckets::make()->rescueLines($orgPartner, [$bucket], false);
        if (!$rescueLines) {
            return [];
        }

        $buyerStocks = DB::table('org_stocks')
            ->whereIn('id', array_column($rescueLines, 'org_stock_id'))
            ->get(['id', 'stock_id', 'health_rank'])
            ->keyBy('id');

        $quanta       = RoundPartnerQuantityToBatches::quantaByStockId($orgPartner, $buyerStocks->pluck('stock_id')->all());
        $freeSkos     = RoundPartnerQuantityToBatches::freeSkosByStockId($orgPartner, $buyerStocks->pluck('stock_id')->all());
        $candidatesBy = collect($candidates)->keyBy('stock_id');

        $lines     = [];
        $remaining = $budget;

        foreach ($rescueLines as $rescueLine) {
            $buyerStock = $buyerStocks->get($rescueLine['org_stock_id']);
            $candidate  = $buyerStock ? $candidatesBy->get($buyerStock->stock_id) : null;

            if (!$candidate || ($rank && $buyerStock->health_rank !== $rank) || $rescueLine['skos'] < 1) {
                continue;
            }

            $quantity = RoundPartnerQuantityToBatches::roundUpPastFreeStock((float) $rescueLine['skos'], $quanta[$buyerStock->stock_id] ?? 1, $freeSkos[$buyerStock->stock_id] ?? 0);
            $cost     = round($rescueLine['cost'] * $quantity / $rescueLine['skos'], 2);

            if ($quantity < 1 || $cost > $remaining) {
                continue;
            }

            $remaining -= $cost;
            $lines[]    = $this->line($candidate, $quantity, $this->reason($candidate));
        }

        return $lines;
    }

    /**
     * Lowest stock cover first, top up to one quarter of usage, until the budget runs out.
     * The seller's available stock caps a line unless the seller makes to order.
     *
     * @param array<int, array<string, mixed>> $candidates
     *
     * @return array<int, array<string, mixed>>
     */
    protected function greedyFill(array $candidates, float $budget, bool $sellerStockIsNoLimit = false): array
    {
        $ranked = collect($candidates)
            ->filter(fn ($candidate) => $candidate['quarterly_usage'] > 0 && $candidate['price_per_sko'] > 0)
            ->sortBy([
                fn ($a, $b) => ($this->rankPriority($a['health_rank'] ?? null) <=> $this->rankPriority($b['health_rank'] ?? null)),
                fn ($a, $b) => (($a['days_of_cover'] ?? PHP_INT_MAX) <=> ($b['days_of_cover'] ?? PHP_INT_MAX)),
            ]);

        $lines     = [];
        $remaining = $budget;

        foreach ($ranked as $candidate) {
            $target = $candidate['recommended'] !== null
                ? ceil($candidate['recommended'])
                : max(0.0, ceil($candidate['quarterly_usage'] - $candidate['buyer_available']));

            $quantum  = max(1, (int) ($candidate['order_quantum'] ?? 1));
            $target   = ceil($target / $quantum) * $quantum;
            $quantity = min($target, $sellerStockIsNoLimit ? PHP_INT_MAX : $candidate['partner_available'], floor($remaining / $candidate['price_per_sko']));
            $quantity = floor($quantity / $quantum) * $quantum;

            if ($quantity < 1) {
                continue;
            }

            $cost       = round($quantity * $candidate['price_per_sko'], 2);
            $remaining -= $cost;

            $lines[] = $this->line($candidate, $quantity, $this->reason($candidate));

            if ($remaining < 1) {
                break;
            }
        }

        return $lines;
    }

    /**
     * Same story the browse cards tell: sales per quarter, what we hold, when we run out.
     *
     * @param array<string, mixed> $candidate
     */
    protected function reason(array $candidate): string
    {
        $reason = sprintf(
            'Our sales/quarter ~%d · our stock %d',
            (int) round($candidate['quarterly_usage']),
            (int) floor($candidate['buyer_available']),
        );

        if ($candidate['days_of_cover'] !== null) {
            $reason .= $candidate['days_of_cover'] <= 0
                ? ' · we run out now'
                : sprintf(' · Estimated: Would run out in ~%d days', (int) round($candidate['days_of_cover']));
        }

        return $reason;
    }

    /**
     * @param array<int, array<string, mixed>> $candidates
     *
     * @return array<int, array<string, mixed>>
     */
    protected function aiPick(array $candidates, float $budget, string $instruction, bool $sellerStockIsNoLimit = false): array
    {
        $catalogue = collect($candidates)->map(fn ($candidate) => [
            'id'                => $candidate['org_stock_id'],
            'code'              => $candidate['code'],
            'name'              => $candidate['name'],
            'price_per_sko'     => $candidate['price_per_sko'],
            'partner_available' => $sellerStockIsNoLimit ? null : $candidate['partner_available'],
            'you_hold'          => $candidate['buyer_available'],
            'quarterly_usage'   => $candidate['quarterly_usage'],
            'days_until_out_of_stock' => $candidate['days_of_cover'],
            'recommended_order'       => $candidate['recommended'],
        ])->values()->all();

        $prompt = 'You are a purchasing assistant building an inter-company replenishment shopping list.'
            ."\nBudget: {$budget}. Instruction from the purchaser: {$instruction}"
            ."\nPick lines from this catalogue (quantities are whole SKOs, ".($sellerStockIsNoLimit ? 'the partner makes to order so partner_available is not a limit' : 'never exceed partner_available').", total cost must stay within budget)."
            ."\nPrefer items with low days_until_out_of_stock and quantities near recommended_order unless the instruction says otherwise."
            ."\nReturn ONLY a JSON array: [{\"id\": <org_stock_id>, \"quantity\": <int>, \"reason\": \"<max 12 words>\"}]"
            ."\n\nCatalogue: ".json_encode($catalogue, JSON_UNESCAPED_UNICODE);

        $byId = collect($candidates)->keyBy('org_stock_id');

        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                $response = $this->aiRequest()
                    ->timeout(300)
                    ->post('chat/completions', [
                        'model'            => $this->aiModel('gpt-5-nano'),
                        'reasoning_effort' => 'low',
                        'messages'         => [['role' => 'user', 'content' => $prompt]],
                    ]);

                $this->guardAICreditResponse($response);

                $content = $response->json('choices.0.message.content') ?? '';

                $start = strpos($content, '[');
                $end   = strrpos($content, ']');
                if ($start === false || $end === false) {
                    continue;
                }

                $items = json_decode(substr($content, $start, $end - $start + 1), true);
                if (!is_array($items)) {
                    continue;
                }

                $lines     = [];
                $remaining = $budget;
                foreach ($items as $item) {
                    $candidate = $byId->get($item['id'] ?? null);
                    if (!$candidate) {
                        continue;
                    }
                    $quantum  = max(1, (int) ($candidate['order_quantum'] ?? 1));
                    $quantity = min(
                        ceil((float) ($item['quantity'] ?? 0) / $quantum) * $quantum,
                        $sellerStockIsNoLimit ? PHP_INT_MAX : $candidate['partner_available'],
                        floor($remaining / max($candidate['price_per_sko'], 0.0001))
                    );
                    $quantity = floor($quantity / $quantum) * $quantum;
                    if ($quantity < 1) {
                        continue;
                    }
                    $cost       = round($quantity * $candidate['price_per_sko'], 2);
                    $remaining -= $cost;
                    $lines[]    = $this->line($candidate, $quantity, (string) ($item['reason'] ?? ''));
                }

                return $lines;
            } catch (AICreditException $e) {
                throw $e;
            } catch (Throwable) {
                sleep(3);
            }
        }

        return [];
    }

    /**
     * @param array<string, mixed> $candidate
     *
     * @return array<string, mixed>
     */
    protected function line(array $candidate, float $quantity, string $reason): array
    {
        return [
            'org_stock_id'  => $candidate['org_stock_id'],
            'code'          => $candidate['code'],
            'name'          => $candidate['name'],
            'quantity'      => $quantity,
            'price_per_sko' => $candidate['price_per_sko'],
            'cost'          => round($quantity * $candidate['price_per_sko'], 2),
            'reason'        => $reason,
        ];
    }

    public function rules(): array
    {
        return [
            'budget'      => ['required', 'numeric', 'min:1'],
            'instruction' => ['sometimes', 'nullable', 'string', 'max:500'],
            'bucket'      => ['sometimes', 'nullable', Rule::in(array_keys(GetPartnerStockCoverBuckets::BUCKETS))],
            'rank'        => ['sometimes', 'nullable', Rule::in(['A', 'B', 'C', 'D', 'Z'])],
        ];
    }

    public function asController(Organisation $organisation, OrgPartner $orgPartner, ActionRequest $request): array
    {
        $this->initialisation($organisation, $request);

        return $this->handle(
            $orgPartner,
            (float) $this->validatedData['budget'],
            $this->validatedData['instruction'] ?? null,
            $this->validatedData['bucket'] ?? null,
            $this->validatedData['rank'] ?? null
        );
    }

    public function action(OrgPartner $orgPartner, float $budget, ?string $instruction = null): array
    {
        $this->asAction = true;
        $this->initialisation($orgPartner->organisation, ['budget' => $budget, 'instruction' => $instruction]);

        return $this->handle($orgPartner, $budget, $instruction);
    }
}
