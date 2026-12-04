<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 04 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Actions\Masters\MasterAsset\StoreMasterProductFromTradeUnits;
use App\Enums\Catalogue\MasterProductCategory\MasterProductCategoryTypeEnum;
use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Enums\Masters\MasterAsset\MasterAssetTypeEnum;
use App\Enums\SysAdmin\McpChange\McpChangeTypeEnum;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\ProductCategory;
use App\Models\Masters\MasterAsset;
use App\Models\Masters\MasterProductCategory;
use App\Models\Masters\MasterShop;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

/**
 * A starter pack is a master product holding the trade units of other master products, priced as the sum of
 * each piece's own price (master price / units per outer) times the pieces in the pack, less any discount on
 * that line (BBST-ST: the stoppers at their unit price, the whiskey glasses free; CSand-ST: the stand at half price).
 * Gated like master prices: can_use_mcp_prices plus masters.edit.
 */
#[Description('Builds a starter pack: a new master product holding pieces of other master products, priced from them. Give the master shop, the master family the pack goes in, its code (by convention the family code with -ST, e.g. Lokta-ST) and name, and items: each a master product code, the number of pieces (single units, not outers) and an optional discount_percentage on that line (50 = the stand at half price, 100 = free). The pack price in each main currency is the sum of every line: pieces x the product\'s price per piece (its outer price / units per outer) less the line discount; the other currencies follow by the master shop exchange rate. The RRP is the sum of the pieces\' RRPs, without discounts; when a component has no RRP the pack gets none and a person sets it. To fill a pack from whole families, list them first with master-prices-tool. Call it first without request_text: it shows every line with its price per piece and line total, the pack price, and the shops the pack will be created in (only shops selling every component). Show that to the user and ask whether it should go on sale now with its web page in those shops (publish=true) or be created not for sale for someone to check first (the default), then call again with the same arguments, publish and request_text with their confirmation in their own words to create it. Components must be live single-item master products with a price in every main currency. Logged in AI changes; a pack created by mistake is deleted from the master product page, not reverted. Only for users enrolled to change prices through their assistant.')]
class StarterPackTool extends Tool
{
    use WithMcpPermissions;
    use WithMcpChangeLog;

    public const int MAX_ITEMS = 100;

    public function handle(Request $request): Response
    {
        $request->validate([
            'master_shop'                 => ['required', 'string'],
            'family'                      => ['required', 'string'],
            'code'                        => ['required', 'string', 'max:32'],
            'name'                        => ['required', 'string', 'max:250'],
            'items'                       => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'items.*.code'                => ['required', 'string'],
            'items.*.quantity'            => ['required', 'integer', 'min:1'],
            'items.*.discount_percentage' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'request_text'                => ['sometimes', 'string', 'max:4000'],
            'publish'                     => ['sometimes', 'boolean'],
        ]);

        $user = $request->user();
        if (!$user?->can_use_mcp_prices) {
            return Response::error('Building starter packs is not enabled for this user. Do not retry; an administrator enrols it (change prices through the assistant) on the user\'s edit page.');
        }
        if (!$this->userCan($request, 'masters.edit')) {
            return Response::error('Starter packs need master edit permission, which this user does not have. Nothing was created.');
        }

        $given      = strtolower((string) $request->string('master_shop'));
        $masterShop = MasterShop::where('group_id', $user->group_id)
            ->where(fn ($query) => $query->whereRaw('lower(slug) = ?', [$given])->orWhereRaw('lower(code) = ?', [$given]))
            ->first();
        if (!$masterShop) {
            return Response::error("'$given' is not a master shop. Master shops: ".MasterShop::where('group_id', $user->group_id)->pluck('code')->implode(', ').'.');
        }

        $masterFamily = MasterProductCategory::where('master_shop_id', $masterShop->id)
            ->where('type', MasterProductCategoryTypeEnum::FAMILY)
            ->whereRaw('lower(code) = ?', [strtolower(trim((string) $request->string('family')))])
            ->first();
        if (!$masterFamily) {
            return Response::error("'{$request->string('family')}' is not a master family in $masterShop->code.");
        }

        $code = trim((string) $request->string('code'));
        if (MasterAsset::where('master_shop_id', $masterShop->id)->whereRaw('lower(code) = ?', [strtolower($code)])->exists()) {
            return Response::error("$masterShop->code already has a master product $code. Choose another code. Nothing was created.");
        }

        $items = collect($request->get('items'))->map(fn (array $item) => [
            'code'     => trim($item['code']),
            'quantity' => (int) $item['quantity'],
            'discount' => (float) ($item['discount_percentage'] ?? 0),
        ]);
        if ($items->pluck('code')->map(fn (string $itemCode) => strtolower($itemCode))->duplicates()->isNotEmpty()) {
            return Response::error('A product code is given more than once; give each product once with its total pieces. Nothing was created.');
        }

        $components = MasterAsset::where('master_shop_id', $masterShop->id)
            ->where('type', MasterAssetTypeEnum::PRODUCT)
            ->where('status', true)
            ->whereIn(DB::raw('lower(code)'), $items->pluck('code')->map(fn (string $itemCode) => strtolower($itemCode))->all())
            ->with('tradeUnits')
            ->get()
            ->keyBy(fn (MasterAsset $masterAsset) => strtolower($masterAsset->code));

        $missing = $items->pluck('code')->reject(fn (string $itemCode) => $components->has(strtolower($itemCode)));
        if ($missing->isNotEmpty()) {
            return Response::error('Not live master products in '.$masterShop->code.': '.$missing->map(fn (string $itemCode) => $itemCode.$this->suggestion($masterShop, $itemCode))->implode(', ').'. Nothing was created.');
        }

        $exchanges = collect($masterShop->price_exchanges ?? []);
        $majors    = $exchanges->filter(fn (array $exchange) => $exchange['is_major'] ?? false)->keys();

        $problems = [];
        $lines    = $items->map(function (array $item) use ($components, $majors, &$problems) {
            /** @var MasterAsset $component */
            $component = $components->get(strtolower($item['code']));
            $units     = (float) $component->units;

            if ($component->tradeUnits->count() !== 1 || $units <= 0) {
                $problems[] = "$component->code is not a single-item product (it holds {$component->tradeUnits->count()} trade units)";

                return null;
            }

            $tradeUnit         = $component->tradeUnits->first();
            $tradeUnitQuantity = $item['quantity'] * (float) $tradeUnit->pivot->quantity / $units;
            if (abs($tradeUnitQuantity - round($tradeUnitQuantity)) > 0.0001) {
                $problems[] = "$item[quantity] pieces of $component->code is ".round($tradeUnitQuantity, 3)." of its trade unit $tradeUnit->code (an outer of ".(float) $units.' pieces holds '.(float) $tradeUnit->pivot->quantity.'); give a number of pieces that makes whole trade units';

                return null;
            }
            $piecePrices = [];
            $lineTotals  = [];
            $pieceRrps   = [];
            foreach ($majors as $currencyCode) {
                $price = (float) data_get($component->master_prices, "$currencyCode.value", 0);
                if ($price <= 0) {
                    $problems[] = "$component->code has no $currencyCode price";

                    continue;
                }
                $piecePrices[$currencyCode] = $price / $units;
                $lineTotals[$currencyCode]  = $item['quantity'] * $piecePrices[$currencyCode] * (1 - $item['discount'] / 100);

                $rrp = (float) data_get($component->master_rrps, "$currencyCode.value", 0);
                if ($rrp > 0) {
                    $pieceRrps[$currencyCode] = $rrp / $units;
                }
            }

            return [
                'component'           => $component,
                'trade_unit_id'       => $tradeUnit->id,
                'trade_unit_code'     => $tradeUnit->code,
                'trade_unit_quantity' => round($tradeUnitQuantity),
                'quantity'            => $item['quantity'],
                'discount'            => $item['discount'],
                'piece_prices'        => $piecePrices,
                'line_totals'         => $lineTotals,
                'piece_rrps'          => $pieceRrps,
            ];
        });

        if ($problems) {
            return Response::error('Nothing was created: '.implode('; ', $problems).'.');
        }

        $sharedTradeUnits = $lines->groupBy('trade_unit_id')->filter(fn (Collection $group) => $group->count() > 1);
        if ($sharedTradeUnits->isNotEmpty()) {
            return Response::error('Nothing was created: these products are the same item (trade unit), so give it on one line only: '.$sharedTradeUnits->map(fn (Collection $group) => $group->first()['trade_unit_code'].' ('.$group->map(fn (array $line) => $line['component']->code)->implode(', ').')')->implode('; ').'.');
        }

        $packPrices = $majors->mapWithKeys(fn (string $currencyCode) => [$currencyCode => round($lines->sum(fn (array $line) => $line['line_totals'][$currencyCode]), 2)]);
        if ($packPrices->contains(fn (float $value) => $value <= 0)) {
            return Response::error('Nothing was created: the pack would cost nothing. A starter pack needs a price; give a smaller discount on at least one line.');
        }
        $withoutRrp = $lines->filter(fn (array $line) => count($line['piece_rrps']) < $majors->count())->map(fn (array $line) => $line['component']->code)->values();
        $packRrps   = $withoutRrp->isEmpty()
            ? $majors->mapWithKeys(fn (string $currencyCode) => [$currencyCode => round($lines->sum(fn (array $line) => $line['quantity'] * $line['piece_rrps'][$currencyCode]), 2)])
            : null;

        [$shopProducts, $skippedShops] = $this->shops($masterFamily, $components->pluck('id'), collect($this->allCurrencies($exchanges, $packPrices))->keys());

        $clashes = Product::whereIn('shop_id', array_keys($shopProducts))
            ->whereRaw('lower(code) = ?', [strtolower($code)])
            ->with('shop:id,code')
            ->get();
        if ($clashes->isNotEmpty()) {
            return Response::error("Shops of $masterShop->code already have a product $code (".$clashes->map(fn (Product $product) => $product->shop->code.' '.$product->state->value)->implode(', ')."), which creating the pack would overwrite. Choose another code. Nothing was created.");
        }

        $plan = [
            'master_shop'      => $masterShop->code,
            'family'           => $masterFamily->code,
            'code'             => $code,
            'name'             => (string) $request->string('name'),
            'lines'            => $lines->map(fn (array $line) => [
                'code'                => $line['component']->code,
                'name'                => $line['component']->name,
                'pieces'              => $line['quantity'],
                'units_per_outer'     => (float) $line['component']->units,
                'picked'              => $line['trade_unit_quantity'].' x '.$line['trade_unit_code'],
                'discount_percentage' => $line['discount'],
                'price_per_piece'     => array_map(fn (float $value) => round($value, 4), $line['piece_prices']),
                'line_total'          => array_map(fn (float $value) => round($value, 2), $line['line_totals']),
            ])->values()->all(),
            'pieces'           => $lines->sum('quantity'),
            'pack_price'       => $packPrices->all(),
            'pack_rrp'         => $packRrps?->all() ?? 'not set: '.$withoutRrp->implode(', ').' have no RRP, so a person sets the pack RRP on its master product page',
            'created_in_shops' => collect($shopProducts)->keys()->map(fn (int $shopId) => $skippedShops['codes'][$shopId])->values()->all(),
            'skipped_shops'    => $skippedShops['skipped'],
            'publish'          => $request->boolean('publish'),
        ];

        if (!$request->has('request_text')) {
            return Response::json($plan + ['note' => 'Nothing was created. Show this to the user and call again with request_text once they confirm.']);
        }

        $masterPrices = $this->allCurrencies($exchanges, $packPrices);
        $masterRrps   = $packRrps ? $this->allCurrencies($exchanges, $packRrps) : null;

        try {
            $this->recordChange(
                $request,
                McpChangeTypeEnum::STARTER_PACK,
                'Starter pack '.$code.' in '.$masterShop->code,
                ['master_shop_id' => $masterShop->id, 'code' => $code],
                fn () => StoreMasterProductFromTradeUnits::make()->action($masterFamily, array_filter([
                    'code'              => $code,
                    'name'              => (string) $request->string('name'),
                    'unit'                  => 'Starter',
                    'units'                 => 1,
                    'has_independent_units' => true,
                    'trade_units'       => $lines->map(fn (array $line) => ['id' => $line['trade_unit_id'], 'quantity' => $line['trade_unit_quantity']])->values()->all(),
                    'shop_products'     => $shopProducts,
                    'is_minion_variant' => false,
                    'is_for_sale'       => $request->boolean('publish'),
                    'master_prices'     => $masterPrices,
                    'master_rrps'       => $masterRrps,
                ], fn ($value) => $value !== null)),
                ['master_shop' => $masterShop->code]
            );
        } catch (ValidationException $exception) {
            return Response::error(implode(' ', $exception->validator->errors()->all()).' Nothing was created.');
        }

        return Response::json(array_merge($plan, [
            'created'       => (bool) $this->mcpChange,
            'change_log_id' => $this->mcpChange?->id,
            'note'          => $request->boolean('publish')
                ? 'The pack goes on sale with its web page in those shops in the next minutes. Check its pictures and description on its master product page.'
                : 'The pack is created in those shops not for sale and without a web page. Check its pictures and description on its master product page before putting it on sale.',
        ]));
    }

    /**
     * Every shop following the master family, created only where each component is sold, so the pack is never
     * offered in a shop that cannot pick its pieces.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: array{codes: array<int, string>, skipped: array<int, string>}}
     */
    private function shops(MasterProductCategory $masterFamily, Collection $componentIds, Collection $currencies): array
    {
        $shopProducts = [];
        $codes        = [];
        $skipped      = [];

        /** @var ProductCategory $family */
        foreach ($masterFamily->productCategories()->with('shop.currency')->get() as $family) {
            $shop             = $family->shop;
            $codes[$shop->id] = $shop->code;
            if (!in_array($shop->state, [ShopStateEnum::OPEN, ShopStateEnum::IN_PROCESS])) {
                continue;
            }
            if (!$currencies->contains($shop->currency->code)) {
                $skipped[] = $shop->code.' (no '.$shop->currency->code.' price in the master shop)';

                continue;
            }
            $sold              = Product::where('shop_id', $shop->id)
                ->whereIn('master_product_id', $componentIds)
                ->whereIn('state', [ProductStateEnum::ACTIVE, ProductStateEnum::DISCONTINUING])
                ->distinct()
                ->count('master_product_id');

            if ($sold < $componentIds->count()) {
                $skipped[] = $shop->code.' (sells '.$sold.' of the '.$componentIds->count().' components)';

                continue;
            }

            $shopProducts[$shop->id] = ['create_in_shop' => 'Yes', 'price' => 0, 'rrp' => 0];
        }

        return [$shopProducts, ['codes' => $codes, 'skipped' => $skipped]];
    }

    /**
     * @return array<string, array{value: float, independent: bool}>
     */
    private function allCurrencies(Collection $exchanges, Collection $majorValues): array
    {
        $values = $majorValues->map(fn (float $value) => ['value' => $value, 'independent' => false])->all();

        foreach ($exchanges as $currencyCode => $exchange) {
            $major = $exchange['major'] ?? null;
            if (($exchange['is_major'] ?? false) || !isset($values[$major]) || !($exchange['exchange'] ?? null)) {
                continue;
            }
            $values[$currencyCode] = [
                'value'       => (float) formatPrice($values[$major]['value'], (float) $exchange['exchange'], (int) ($exchange['fraction_digits'] ?? 2), isset($exchange['increment']) ? (float) $exchange['increment'] : null),
                'independent' => false,
            ];
        }

        return $values;
    }

    private function suggestion(MasterShop $masterShop, string $itemCode): string
    {
        $close = MasterAsset::where('master_shop_id', $masterShop->id)
            ->where('type', MasterAssetTypeEnum::PRODUCT)
            ->where('status', true)
            ->whereRaw("replace(lower(code), '-', '') = ?", [str_replace('-', '', strtolower($itemCode))])
            ->value('code');

        return $close ? " (did you mean $close?)" : '';
    }

    /**
     * @return array<string, JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'master_shop'  => $schema->string()->description('Master shop slug or code, e.g. aw')->required(),
            'family'       => $schema->string()->description('Master family code the pack goes in')->required(),
            'code'         => $schema->string()->description('New master product code for the pack, by convention the family code with -ST, e.g. Lokta-ST')->required(),
            'name'         => $schema->string()->description('Pack name, e.g. Lokta Paper Notebooks Starter Pack (48 notebooks + display stand)')->required(),
            'items'        => $schema->array()->items($schema->object([
                'code'                => $schema->string()->description('Master product code')->required(),
                'quantity'            => $schema->integer()->description('Pieces in the pack: single units, not outers (an outer of 3 notebooks is 3 pieces)')->required(),
                'discount_percentage' => $schema->number()->description('Discount on this line, 0-100: 50 = half price, 100 = free. Omit for full price'),
            ]))->description('The pack\'s contents, up to 100 products')->required(),
            'request_text' => $schema->string()->description('The user\'s confirmation, verbatim; omit to get the plan without creating anything'),
            'publish'      => $schema->boolean()->description('true = put the pack on sale with a published web page in every shop listed; only when the user asked for it to go live. Default false: created not for sale, without a web page'),
        ];
    }
}
