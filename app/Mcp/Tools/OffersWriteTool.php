<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 29 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Actions\Discounts\Offer\ActivateOffer;
use App\Actions\Discounts\Offer\FinishOffer;
use App\Actions\Discounts\Offer\StoreBuyXGetCheapestFree;
use App\Actions\Discounts\Offer\StoreProductCategoryDiscount;
use App\Actions\Discounts\Offer\SuspendOffer;
use App\Actions\Discounts\Offer\UpdateOffer;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Enums\Discounts\Offer\OfferStateEnum;
use App\Enums\Discounts\Offer\OfferTypeEnum;
use App\Enums\SysAdmin\McpChange\McpChangeTypeEnum;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\ProductCategory;
use App\Models\Catalogue\Shop;
use App\Models\Discounts\Offer;
use Carbon\Carbon;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Throwable;

/**
 * Gated by can_use_mcp_offers on the user's account, on top of the discounts edit permission of each shop. Offers are
 * written through the same actions as the offer screens. A call writes at most MAX_WRITES offers, so that it, and its
 * revert, end well before the web server cuts a request; rows already done are recognised, so the same call continues.
 */
#[Description('Shows, creates, copies and changes the family offers of a shop: a percentage off a family, "buy 3 pay for 2" (cheapest free) and "1 + 1 free" (same product). Actions: show lists the live, scheduled and suspended family offers of a shop; create sets one offer on each of the given families; copy sets the offers of one shop on the same family codes of other shops; update changes the percentage or dates; end finishes offers for good; suspend and resume switch live offers off and on. Every action except show first returns the plan and changes nothing: show the user what will be set per shop, and what is skipped and why, and only after they confirmed in their own words call again with the same arguments plus request_text. A family without products in stock, or that already has a family offer on those dates, is skipped. At most 40 offers are written per call: while remaining is above 0, repeat the same call. Percentages are whole numbers (30 = 30% off). Dates are in the shop\'s own time. Offers for customers, vouchers, whole shops, single products and Gold Reward are not handled here. Every change is logged in AI changes and can be reverted there. Only for users enrolled to change offers through their assistant.')]
class OffersWriteTool extends Tool
{
    use WithMcpPermissions;
    use WithMcpChangeLog;

    public const int MAX_WRITES = 40;

    public const int MAX_FAMILIES = 300;

    public const int LARGE_DISCOUNT = 60;

    private const string PERCENTAGE = 'percentage';

    private const string CHEAPEST_FREE = 'buy_x_cheapest_free';

    private const string SAME_PRODUCT_FREE = 'buy_x_same_product_free';

    public function handle(Request $request): Response
    {
        $dateFormats = 'date_format:Y-m-d,Y-m-d H:i,Y-m-d H:i:s';
        $request->validate([
            'action'                              => ['required', 'in:show,create,copy,update,end,suspend,resume'],
            'shop'                                => ['required', 'string'],
            'to_shops'                            => ['required_if:action,copy', 'array', 'min:1', 'max:30'],
            'to_shops.*.shop'                     => ['required', 'string'],
            'to_shops.*.name'                     => ['sometimes', 'nullable', 'string', 'max:250'],
            'families'                            => ['required_if:action,create', 'array', 'min:1', 'max:'.self::MAX_FAMILIES],
            'families.*'                          => ['string'],
            'exclude_families'                    => ['sometimes', 'array', 'max:'.self::MAX_FAMILIES],
            'exclude_families.*'                  => ['string'],
            'offer_names'                         => ['sometimes', 'array', 'max:50'],
            'offer_names.*'                       => ['string', 'min:1'],
            'offers'                              => ['sometimes', 'array', 'max:'.self::MAX_FAMILIES],
            'offers.*'                            => ['string'],
            'offer_type'                          => ['sometimes', 'in:'.implode(',', [self::PERCENTAGE, self::CHEAPEST_FREE, self::SAME_PRODUCT_FREE])],
            'name'                                => ['required_if:action,create', 'string', 'max:250'],
            'percentage'                          => ['sometimes', 'numeric', 'min:1', 'lt:100'],
            'percentage_overrides'                => ['sometimes', 'array', 'max:'.self::MAX_FAMILIES],
            'percentage_overrides.*.family'       => ['required', 'string'],
            'percentage_overrides.*.percentage'   => ['required', 'numeric', 'min:1', 'lt:100'],
            'minimum_quantity'                    => ['sometimes', 'integer', 'min:1'],
            'buy_quantity'                        => ['sometimes', 'integer', 'min:1'],
            'free_quantity'                       => ['sometimes', 'integer', 'min:1'],
            'start_at'                            => ['required_if:action,create', 'string', $dateFormats],
            'end_at'                              => ['required_if:action,create', 'string', $dateFormats],
            'request_text'                        => ['sometimes', 'string', 'min:1', 'max:4000'],
            'allow_large_discounts'               => ['sometimes', 'boolean'],
        ]);

        if (!$request->user()?->can_use_mcp_offers) {
            return Response::error('Changing offers is not enabled for this user. Do not retry; an administrator enrols it on the user\'s edit page.');
        }

        $shop = $this->editableShop($request, (string) $request->string('shop'));
        if (!$shop) {
            return $this->shopError($request, (string) $request->string('shop'));
        }

        return match ((string) $request->string('action')) {
            'show'   => $this->show($request, $shop),
            'create' => $this->create($request, $shop),
            'copy'   => $this->copy($request, $shop),
            default  => $this->change($request, $shop),
        };
    }

    private function show(Request $request, Shop $shop): Response
    {
        $offers = $this->selectedOffers($request, $shop);

        return Response::json([
            'shop'      => $shop->code,
            'time_zone' => $shop->timezoneName(),
            'count'     => $offers->count(),
            'offers'    => $offers->take(self::MAX_FAMILIES)->map(fn (Offer $offer) => [
                'offer'    => $offer->slug,
                'name'     => $offer->name,
                'families' => $this->familyCodes($offer)->implode(', '),
                'gives'    => $this->gives($this->terms($offer)),
                'state'    => OfferStateEnum::labels()[$offer->state->value],
                'start_at' => $this->localTime($offer->start_at, $shop),
                'end_at'   => $this->localTime($offer->end_at, $shop),
            ])->values()->all(),
        ]);
    }

    private function create(Request $request, Shop $shop): Response
    {
        $type = (string) $request->string('offer_type', self::PERCENTAGE);
        $buy  = $request->integer('buy_quantity');
        $free = $request->integer('free_quantity');

        if ($type === self::PERCENTAGE && !$request->has('percentage')) {
            return Response::error('Give the percentage off. Nothing was changed.');
        }
        if ($type !== self::PERCENTAGE && ($request->has('percentage') || $request->has('percentage_overrides'))) {
            return Response::error('A percentage does not go with free items. Nothing was changed.');
        }
        if ($type === self::CHEAPEST_FREE && ($buy < 2 || $free < 1 || $free >= $buy)) {
            return Response::error('Give buy_quantity counting the free ones, and a smaller free_quantity: buy 3 pay for 2 is buy_quantity 3, free_quantity 1. Nothing was changed.');
        }
        if ($type === self::SAME_PRODUCT_FREE && ($buy < 1 || $free < 1 || $free > $buy)) {
            return Response::error('Give buy_quantity (the ones paid) and free_quantity, not more than the paid ones: 1 + 1 free is buy_quantity 1, free_quantity 1. Nothing was changed.');
        }

        $excluded = $this->codes($request, 'exclude_families');
        $families = $this->codes($request, 'families')->diff($excluded)->values();
        $error    = $this->overridesError($request, $families);
        if ($error) {
            return $error;
        }

        $overrides = $this->overrides($request);
        $rows      = $families->map(fn (string $code) => [
            'shop'     => $shop,
            'code'     => $code,
            'name'     => (string) $request->string('name'),
            'terms'    => $type === self::PERCENTAGE
                ? ['type' => $type, 'percentage' => $overrides[$code] ?? (float) $request->get('percentage'), 'minimum_quantity' => max(1, $request->integer('minimum_quantity', 1))]
                : ['type' => $type, 'buy' => $buy, 'free' => $free],
            'start_at' => (string) $request->string('start_at'),
            'end_at'   => (string) $request->string('end_at'),
        ]);

        return $this->storeRows($request, $rows);
    }

    private function copy(Request $request, Shop $shop): Response
    {
        if (!$request->hasAny(['offer_names', 'offers', 'families'])) {
            return Response::error('Say which offers to copy: offer_names (the beginning of their name), families or offers. Nothing was changed.');
        }

        $targets = collect();
        foreach ($request->get('to_shops') as $given) {
            $target = $this->editableShop($request, $given['shop']);
            if (!$target) {
                return $this->shopError($request, $given['shop']);
            }
            if ($target->is($shop) || $targets->has($target->id)) {
                return Response::error("$target->code is given twice. Nothing was changed.");
            }
            $targets->put($target->id, ['shop' => $target, 'name' => $given['name'] ?? null]);
        }

        $offers       = $this->selectedOffers($request, $shop)->where('state', '!=', OfferStateEnum::SUSPENDED);
        $notCopied    = [];
        $copied       = collect();
        foreach ($offers as $offer) {
            $codes = $this->familyCodes($offer);
            $terms = $this->terms($offer);
            $code  = Str::lower((string) $codes->first());

            if ($codes->count() !== 1 || !$terms || !$offer->end_at) {
                $notCopied['not a simple family offer with an end date; set it by hand'][] = $offer->slug;
            } elseif ($copied->has($code)) {
                $notCopied['the family has several offers there; set the others by hand'][] = $offer->slug;
            } else {
                $copied->put($code, ['offer' => $offer, 'terms' => $terms]);
            }
        }

        if ($copied->isEmpty()) {
            return Response::error("No live or scheduled family offers of $shop->code to copy match that. Use action show to see them. Nothing was changed.");
        }

        $error = $this->overridesError($request, $copied->keys());
        if ($error) {
            return $error;
        }

        $overrides = $this->overrides($request);
        foreach ($overrides as $code => $percentage) {
            $entry = $copied[$code];
            if ($entry['terms']['type'] !== self::PERCENTAGE) {
                return Response::error(Str::upper($code).' has no percentage offer to change. Nothing was changed.');
            }
            $entry['terms']['percentage'] = $percentage;
            $copied->put($code, $entry);
        }

        $rows = $targets->flatMap(fn (array $target) => $copied->map(fn (array $entry, string $code) => [
            'shop'     => $target['shop'],
            'code'     => $code,
            'name'     => $target['name'] ?? $entry['offer']->name,
            'terms'    => $entry['terms'],
            'start_at' => $request->has('start_at') ? (string) $request->string('start_at') : $this->localTime($entry['offer']->start_at, $shop) ?? now($target['shop']->timezoneName())->toDateTimeString(),
            'end_at'   => $request->has('end_at') ? (string) $request->string('end_at') : $this->localTime($entry['offer']->end_at, $shop),
        ])->values())->values();

        return $this->storeRows($request, $rows, array_filter([
            'copied_from'                   => $shop->code,
            'not_copied'                    => $notCopied,
            'excluded_but_not_on_offer'     => $this->notOnOffer($request, $shop),
        ]));
    }

    /**
     * @param Collection<int, array<string, mixed>> $rows
     */
    private function storeRows(Request $request, Collection $rows, array $extra = []): Response
    {
        foreach ($rows->unique(fn (array $row) => $row['shop']->id.$row['start_at'].$row['end_at']) as $row) {
            $error = $this->datesError($this->utc($row['start_at'], $row['shop']), $this->utc($row['end_at'], $row['shop'], true));
            if ($error) {
                return Response::error($error.' Nothing was changed.');
            }
        }

        $rows = $rows->groupBy(fn (array $row) => $row['shop']->id)
            ->flatMap(fn (Collection $shopRows) => $this->withStoreStatus($shopRows))
            ->values();

        return $this->run(
            $request,
            $rows,
            $extra,
            fn (array $row) => $this->store($row),
            fn (Collection $batch) => ['family_ids' => $batch->map(fn (array $row) => $row['family']->id)->values()->all(), 'created_after_id' => (int) Offer::withTrashed()->max('id')],
        );
    }

    /**
     * @param Collection<int, array<string, mixed>> $rows all of one shop
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function withStoreStatus(Collection $rows): Collection
    {
        $shop     = $rows->first()['shop'];
        $families = ProductCategory::where('shop_id', $shop->id)
            ->where('type', ProductCategoryTypeEnum::FAMILY)
            ->whereIn(DB::raw('lower(code)'), $rows->pluck('code')->all())
            ->orderByDesc('id')
            ->get()
            ->keyBy(fn (ProductCategory $family) => Str::lower($family->code));
        $inStock  = Product::whereIn('family_id', $families->pluck('id'))
            ->where('is_for_sale', true)
            ->where('available_quantity', '>', 0)
            ->distinct()
            ->pluck('family_id')
            ->flip();
        $existing = $this->familyOffers($shop)->get();

        return $rows->map(function (array $row) use ($families, $inStock, $existing, $shop) {
            /** @var ProductCategory|null $family */
            $family        = $families->get($row['code']);
            $row['family'] = $family;
            if (!$family) {
                return ['skip' => 'no such family in this shop', ...$row];
            }

            $startAt = $this->utc($row['start_at'], $shop);
            $endAt   = $this->utc($row['end_at'], $shop, true);
            $clash   = $existing->first(
                fn (Offer $offer) => in_array($family->id, $offer->triggerCategoryIds())
                    && (!$offer->end_at || $offer->end_at->gt($startAt))
                    && (!$offer->start_at || $offer->start_at->lt($endAt))
            );

            return [
                'skip' => match (true) {
                    $clash !== null              => 'already has a family offer on those dates',
                    !$inStock->has($family->id)  => 'no products for sale in stock',
                    default                      => null,
                },
                ...$row,
                'code' => $family->code,
            ];
        });
    }

    /**
     * @throws \Throwable
     */
    private function store(array $row): void
    {
        $terms     = $row['terms'];
        $modelData = [
            'name'     => $row['name'],
            'duration' => 'interval',
            'start_at' => $row['start_at'],
            'end_at'   => $row['end_at'],
        ];

        $offer = $terms['type'] === self::PERCENTAGE
            ? StoreProductCategoryDiscount::make()->action($row['family'], [
                ...$modelData,
                'type'                       => 'quantity',
                'trigger_data_item_quantity' => $terms['minimum_quantity'],
                'percentage_off'             => round($terms['percentage'] / 100, 4),
            ])
            : StoreBuyXGetCheapestFree::make()->action($row['family'], [
                ...$modelData,
                'auto_add'                   => $terms['type'] === self::SAME_PRODUCT_FREE,
                'trigger_data_item_quantity' => $terms['buy'],
                'free_quantity'              => $terms['free'],
            ]);

        if (!$offer) {
            throw ValidationException::withMessages(['offer' => 'the shop has no campaign for this kind of offer']);
        }
    }

    private function change(Request $request, Shop $shop): Response
    {
        $action = (string) $request->string('action');

        if (!$request->hasAny(['offer_names', 'offers', 'families'])) {
            return Response::error('Say which offers to change: offer_names (the beginning of their name), families or offers. Nothing was changed.');
        }
        if ($action === 'update' && !$request->hasAny(['percentage', 'percentage_overrides', 'start_at', 'end_at'])) {
            return Response::error('Give a new percentage, start_at or end_at. Nothing was changed.');
        }

        $offers = $this->selectedOffers($request, $shop);
        if ($offers->isEmpty()) {
            return Response::error("No live, scheduled or suspended family offers of $shop->code match that. Use action show to see them. Nothing was changed.");
        }

        $error = $action === 'update' ? $this->overridesError($request, $offers->flatMap(fn (Offer $offer) => $this->familyCodes($offer))->map(fn (string $code) => Str::lower($code))) : null;
        if ($error) {
            return $error;
        }

        $overrides = $this->overrides($request);
        $rows      = $offers->map(function (Offer $offer) use ($request, $shop, $action, $overrides) {
            $codes = $this->familyCodes($offer);
            $row   = ['shop' => $shop, 'offer' => $offer, 'code' => $codes->implode('+'), 'name' => $offer->name, 'terms' => $this->terms($offer)];

            if ($action !== 'update') {
                return ['skip' => $this->stateSkip($action, $offer), 'gives' => $action, ...$row];
            }

            return [...$row, ...$this->updateRow($request, $offer, $row['terms'], $overrides[Str::lower((string) $codes->first())] ?? null)];
        });

        $wrongDates = $rows->pluck('dates_error')->filter()->first();
        if ($wrongDates) {
            return Response::error($wrongDates.' Nothing was changed.');
        }

        return $this->run(
            $request,
            $rows,
            array_filter(['excluded_but_not_on_offer' => $this->notOnOffer($request, $shop)]),
            fn (array $row) => match ($action) {
                'update'  => UpdateOffer::make()->action($row['offer'], $row['changes']),
                'end'     => FinishOffer::run($row['offer']),
                'suspend' => SuspendOffer::run($row['offer']),
                'resume'  => ActivateOffer::run($row['offer']),
            },
            fn (Collection $batch) => ['offer_ids' => $batch->map(fn (array $row) => $row['offer']->id)->values()->all()],
        );
    }

    private function stateSkip(string $action, Offer $offer): ?string
    {
        return match (true) {
            $action === 'suspend' && $offer->state === OfferStateEnum::SUSPENDED  => 'already suspended',
            $action === 'suspend' && $offer->state !== OfferStateEnum::ACTIVE     => 'not started yet; end it or change its dates instead',
            $action === 'resume' && $offer->state !== OfferStateEnum::SUSPENDED   => 'not suspended',
            $action === 'resume' && $offer->start_at?->isFuture()                 => 'its start date has not come yet',
            $action === 'resume' && $offer->end_at?->isPast()                     => 'its end date has passed',
            default                                                              => null,
        };
    }

    /**
     * @param array<string, mixed>|null $terms
     *
     * @return array<string, mixed>
     */
    private function updateRow(Request $request, Offer $offer, ?array $terms, ?float $override): array
    {
        $changes    = [];
        $gives      = [];
        $shop       = $offer->shop;
        $percentage = $override ?? ($request->has('percentage') ? (float) $request->get('percentage') : null);

        if ($percentage !== null) {
            if (($terms['type'] ?? null) !== self::PERCENTAGE) {
                return ['skip' => 'has no single percentage to change'];
            }
            if (abs($terms['percentage'] - $percentage) > 0.001) {
                $changes['edit_offer_discount'] = ['percentage_off' => $percentage];
                $gives[]                        = $this->number($terms['percentage']).'% to '.$this->number($percentage).'%';
            }
        }

        $dates = ['start_at' => $offer->start_at, 'end_at' => $offer->end_at];
        foreach (['start_at' => 'starts', 'end_at' => 'ends'] as $field => $verb) {
            if (!$request->has($field)) {
                continue;
            }
            $value = (string) $request->string($field);
            $date  = $this->utc($value, $shop, $field === 'end_at');
            if ($offer->$field?->timestamp !== $date->timestamp) {
                $changes[$field] = $value;
                $gives[]         = $verb.' '.$this->localTime($date, $shop).' (was '.($this->localTime($offer->$field, $shop) ?? 'not set').')';
            }
            $dates[$field] = $date;
        }

        return [
            'skip'        => $changes ? null : 'already so',
            'changes'     => $changes,
            'gives'       => implode(', ', $gives),
            'new_percentage' => isset($changes['edit_offer_discount']) ? $percentage : null,
            'dates_error' => array_intersect(['start_at', 'end_at'], array_keys($changes)) ? $this->datesError($dates['start_at'], $dates['end_at']) : null,
        ];
    }

    /**
     * Shows the plan, or writes its next MAX_WRITES rows once the user confirmed.
     *
     * @param Collection<int, array<string, mixed>> $rows
     */
    private function run(Request $request, Collection $rows, array $extra, callable $write, callable $target): Response
    {
        $action  = (string) $request->string('action');
        $pending = $rows->whereNull('skip')->values();

        $large = $pending->filter(function (array $row) use ($action) {
            $percentage = $action === 'update' ? $row['new_percentage'] : (in_array($action, ['create', 'copy']) ? $row['terms']['percentage'] ?? null : null);

            return $percentage > self::LARGE_DISCOUNT;
        });
        if ($large->isNotEmpty() && !$request->boolean('allow_large_discounts')) {
            return Response::error('Nothing was changed. These are more than '.self::LARGE_DISCOUNT.'% off: '.$large->map(fn (array $row) => $row['shop']->code.' '.$row['code'])->implode(', ').'. Show them to the user and, once confirmed, call again with allow_large_discounts=true.');
        }

        if (!$request->has('request_text')) {
            return Response::json([
                'plan'  => $this->summary($pending, $rows),
                'total' => $pending->count(),
                ...$extra,
                'note'  => 'Nothing was changed. Show this to the user and call again with the same arguments and request_text once they confirm.',
            ]);
        }

        $batch  = $pending->take(self::MAX_WRITES);
        $done   = collect();
        $failed = [];

        if ($batch->isNotEmpty()) {
            $this->recordChange(
                $request,
                McpChangeTypeEnum::OFFERS,
                'Offers '.$action.' in '.$batch->map(fn (array $row) => $row['shop']->code)->unique()->implode(', ').': '.$batch->pluck('code')->unique()->implode(', '),
                ['shop_ids' => $batch->map(fn (array $row) => $row['shop']->id)->unique()->values()->all(), ...$target($batch)],
                function () use ($batch, $write, $done, &$failed) {
                    foreach ($batch as $row) {
                        try {
                            $write($row);
                            $done->push($row);
                        } catch (ValidationException $exception) {
                            $failed[] = $row['shop']->code.' '.$row['code'].': '.implode(' ', Arr::flatten($exception->errors()));
                        } catch (Throwable $exception) {
                            report($exception);
                            $failed[] = $row['shop']->code.' '.$row['code'].': could not be saved; check it in Aiku before trying again';
                        }
                    }
                },
            );
        }

        $remaining = $pending->count() - $batch->count();

        return Response::json([
            'done'          => $this->summary($done, $rows),
            'changed'       => $done->count(),
            'failed'        => $failed,
            'remaining'     => $remaining,
            'change_log_id' => $this->mcpChange?->id,
            ...$extra,
            'note'          => $remaining > 0
                ? "$remaining more to do: repeat exactly the same call. The ones done now will show as skipped."
                : 'All done. Baskets and websites follow within minutes.',
        ]);
    }

    /**
     * Grouped, because a sale of 120 families in six shops would not fit as one line each.
     *
     * @return array<int, array<string, mixed>>
     */
    private function summary(Collection $written, Collection $all): array
    {
        return $all->groupBy(fn (array $row) => $row['shop']->id)->map(function (Collection $rows, int $shopId) use ($written) {
            $shop = $rows->first()['shop'];

            return [
                'shop'      => $shop->code,
                'time_zone' => $shop->timezoneName(),
                'set'       => $written->filter(fn (array $row) => $row['shop']->id === $shopId)
                    ->groupBy(fn (array $row) => isset($row['family'])
                        ? $row['name'].': '.$this->gives($row['terms']).', '.$row['start_at'].' to '.$row['end_at']
                        : $row['name'].': '.$row['gives'])
                    ->map(fn (Collection $group) => $group->pluck('code')->implode(', '))
                    ->all(),
                'skipped'   => $rows->whereNotNull('skip')->groupBy('skip')->map(fn (Collection $group) => $group->pluck('code')->implode(', '))->all(),
            ];
        })->values()->all();
    }

    private function familyOffers(Shop $shop): Builder
    {
        return Offer::where('shop_id', $shop->id)
            ->where('trigger_type', 'ProductCategory')
            ->whereIn('state', [OfferStateEnum::IN_PROCESS, OfferStateEnum::ACTIVE, OfferStateEnum::SUSPENDED])
            ->whereHas('offerCampaign', fn ($query) => $query->whereIn('type', Offer::FAMILY_OFFER_CAMPAIGNS))
            ->with(['offerAllowances', 'shop', 'trigger']);
    }

    /**
     * @return Collection<int, Offer>
     */
    private function selectedOffers(Request $request, Shop $shop): Collection
    {
        $names    = $this->codes($request, 'offer_names');
        $slugs    = $this->codes($request, 'offers');
        $families = $this->codes($request, 'families');
        $excluded = $this->codes($request, 'exclude_families');

        return $this->familyOffers($shop)->orderBy('id')->get()
            ->filter(function (Offer $offer) use ($names, $slugs, $families, $excluded) {
                $codes = $this->familyCodes($offer)->map(fn (string $code) => Str::lower($code));

                return ($names->isEmpty() || Str::startsWith(Str::lower($offer->name), $names->all()))
                    && ($slugs->isEmpty() || $slugs->contains(Str::lower($offer->slug)))
                    && ($families->isEmpty() || $codes->intersect($families)->isNotEmpty())
                    && $codes->intersect($excluded)->isEmpty();
            })
            ->values();
    }

    /**
     * @return Collection<int, string>
     */
    private function familyCodes(Offer $offer): Collection
    {
        $categoryIds = $offer->triggerCategoryIds();
        if ($categoryIds === [$offer->trigger_id]) {
            return collect([$offer->trigger?->code])->filter()->values();
        }

        return ProductCategory::whereIn('id', $categoryIds)->orderBy('code')->pluck('code');
    }

    /**
     * What the offer gives, or null when it is not one of the three kinds this tool can write.
     *
     * @return array<string, mixed>|null
     */
    private function terms(Offer $offer): ?array
    {
        $allowance = $offer->offerAllowances->first();
        if (!$allowance || $offer->offerAllowances->count() > 1 || $offer->trigger?->type !== ProductCategoryTypeEnum::FAMILY) {
            return null;
        }

        $data     = $allowance->data;
        $quantity = max(1, (int) Arr::get($offer->trigger_data, 'item_quantity', 1));

        return match (true) {
            in_array($offer->type, [OfferTypeEnum::CATEGORY_ORDERED->value, OfferTypeEnum::CATEGORY_QUANTITY_ORDERED->value])
                && Arr::get($data, 'percentage_off') && $allowance->target_id == $offer->trigger_id
                => ['type' => self::PERCENTAGE, 'percentage' => round(100 * $data['percentage_off'], 2), 'minimum_quantity' => $quantity],
            $offer->type === OfferTypeEnum::CATEGORY_FOR_EVERY_QUANTITY_ORDERED->value && Arr::get($data, 'free_quantity')
                => ['type' => self::CHEAPEST_FREE, 'buy' => (int) Arr::get($data, 'item_quantity', $quantity), 'free' => (int) $data['free_quantity']],
            $offer->type === OfferTypeEnum::GIFT->value && Arr::get($data, 'same_product')
                => ['type' => self::SAME_PRODUCT_FREE, 'buy' => $quantity, 'free' => (int) Arr::get($data, 'quantity', 1)],
            default => null,
        };
    }

    /**
     * @param array<string, mixed>|null $terms
     */
    private function gives(?array $terms): string
    {
        return match ($terms['type'] ?? null) {
            self::PERCENTAGE        => $this->number($terms['percentage']).'% off'.($terms['minimum_quantity'] > 1 ? ' from '.$terms['minimum_quantity'] : ''),
            self::CHEAPEST_FREE     => 'buy '.$terms['buy'].' pay for '.($terms['buy'] - $terms['free']).' (cheapest free)',
            self::SAME_PRODUCT_FREE => $terms['buy'].' + '.$terms['free'].' free (same product)',
            default                 => 'other kind of offer',
        };
    }

    private function number(float $value): string
    {
        return (string) round($value, 2);
    }

    /**
     * @return Collection<int, string>
     */
    private function codes(Request $request, string $argument): Collection
    {
        return collect($request->get($argument) ?? [])->map(fn (string $code) => Str::lower(trim($code)))->filter()->unique()->values();
    }

    /**
     * @return array<string, float>
     */
    private function overrides(Request $request): array
    {
        return collect($request->get('percentage_overrides') ?? [])->mapWithKeys(fn (array $override) => [Str::lower(trim($override['family'])) => (float) $override['percentage']])->all();
    }

    private function overridesError(Request $request, Collection $families): ?Response
    {
        $unknown = collect(array_keys($this->overrides($request)))->diff($families);

        return $unknown->isEmpty() ? null : Response::error('These families have their own percentage but are not among the families of this change: '.$unknown->map(fn (string $code) => Str::upper($code))->implode(', ').'. Nothing was changed.');
    }

    /**
     * @return array<int, string>
     */
    private function notOnOffer(Request $request, Shop $shop): array
    {
        $excluded = $this->codes($request, 'exclude_families');
        if ($excluded->isEmpty()) {
            return [];
        }

        return $excluded->diff($this->familyOffers($shop)->get()->flatMap(fn (Offer $offer) => $this->familyCodes($offer))->map(fn (string $code) => Str::lower($code)))->values()->all();
    }

    private function utc(string $value, Shop $shop, bool $isEnd = false): Carbon
    {
        $date = Carbon::parse($value, $shop->timezoneName());
        if ($isEnd && strlen($value) === 10) {
            $date = $date->endOfDay();
        }

        return $date->utc();
    }

    private function localTime(?Carbon $date, Shop $shop): ?string
    {
        return $date?->copy()->setTimezone($shop->timezoneName())->toDateTimeString();
    }

    private function datesError(?Carbon $startAt, ?Carbon $endAt): ?string
    {
        return match (true) {
            $endAt?->isPast()                      => 'The end date has passed; to stop an offer use action end.',
            $startAt && $endAt?->lte($startAt)     => 'The end date must be after the start date.',
            default                                => null,
        };
    }

    private function editableShop(Request $request, string $given): ?Shop
    {
        $given = Str::lower(trim($given));
        $shop  = Shop::where('group_id', $request->user()->group_id)
            ->where(fn ($query) => $query->whereRaw('lower(slug) = ?', [$given])->orWhereRaw('lower(code) = ?', [$given]))
            ->orderByRaw('lower(slug) = ? desc', [$given])
            ->first();

        return $shop && $this->canEdit($request, $shop) ? $shop : null;
    }

    private function canEdit(Request $request, Shop $shop): bool
    {
        return $this->userCan($request, "discounts.$shop->id.edit") || $this->userCan($request, "supervisor-discounts.$shop->id");
    }

    private function shopError(Request $request, string $given): Response
    {
        $shops = Shop::where('group_id', $request->user()->group_id)->orderBy('id')->get()
            ->filter(fn (Shop $shop) => $this->canEdit($request, $shop))
            ->map(fn (Shop $shop) => "$shop->slug ($shop->name)");

        return Response::error($shops->isEmpty()
            ? 'This user cannot edit the offers of any shop. Nothing was changed.'
            : "'$given' is not a shop whose offers this user can edit. Use one of: ".$shops->implode(', ').'. Nothing was changed.');
    }

    /**
     * @return array<string, JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'action'                => $schema->string()->enum(['show', 'create', 'copy', 'update', 'end', 'suspend', 'resume'])->description('What to do')->required(),
            'shop'                  => $schema->string()->description('Shop slug or code. For copy, the shop the offers are copied from')->required(),
            'to_shops'              => $schema->array()->items($schema->object([
                'shop' => $schema->string()->description('Shop slug or code')->required(),
                'name' => $schema->string()->description('Offer name customers of that shop see, in its language. Default: the name in the first shop'),
            ]))->description('copy only: the shops that get the offers'),
            'families'              => $schema->array()->items($schema->string())->description('Family codes. create: the families to set, up to 300. Other actions: only offers of these families'),
            'exclude_families'      => $schema->array()->items($schema->string())->description('Family codes to leave out'),
            'offer_names'           => $schema->array()->items($schema->string())->description('Only offers whose name begins with one of these, e.g. "January" also takes January10 and January30'),
            'offers'                => $schema->array()->items($schema->string())->description('Only these offers, by the offer value that show returns'),
            'offer_type'            => $schema->string()->enum([self::PERCENTAGE, self::CHEAPEST_FREE, self::SAME_PRODUCT_FREE])->description('create only. Default percentage. buy_x_cheapest_free: buy 3 pay for 2, any products of the family; buy_x_same_product_free: 1 + 1 free of the same product'),
            'name'                  => $schema->string()->description('create only: name of the sale or campaign, seen by customers, in the language of the shop'),
            'percentage'            => $schema->number()->description('create, update: percentage off, 30 = 30% off'),
            'percentage_overrides'  => $schema->array()->items($schema->object([
                'family'     => $schema->string()->description('Family code')->required(),
                'percentage' => $schema->number()->description('30 = 30% off')->required(),
            ]))->description('create, copy, update: families that get another percentage than the rest'),
            'minimum_quantity'      => $schema->integer()->description('create, percentage only: units of the family to buy before it applies. Default 1'),
            'buy_quantity'          => $schema->integer()->description('create, free items only. buy_x_cheapest_free: how many are taken, free ones included (buy 3 pay for 2 = 3). buy_x_same_product_free: how many are paid (1 + 1 = 1)'),
            'free_quantity'         => $schema->integer()->description('create, free items only: how many of them are free'),
            'start_at'              => $schema->string()->description('YYYY-MM-DD (from midnight) or YYYY-MM-DD HH:MM, shop time. Required to create; for copy, default the same local date and time as in the first shop'),
            'end_at'                => $schema->string()->description('YYYY-MM-DD (until the end of that day) or YYYY-MM-DD HH:MM, shop time. Required to create; for copy, default the same local date and time as in the first shop'),
            'allow_large_discounts' => $schema->boolean()->description('True only after the user confirmed discounts above 60% that a first call refused'),
            'request_text'          => $schema->string()->description('The user\'s confirmation, verbatim. Omit to get the plan without changing anything'),
        ];
    }
}
