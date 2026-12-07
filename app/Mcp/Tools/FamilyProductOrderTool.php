<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Actions\Catalogue\Product\UpdateProductIndex;
use App\Actions\Masters\MasterAsset\HydrateIndexFromMasterShopToShops;
use App\Enums\Catalogue\MasterProductCategory\MasterProductCategoryTypeEnum;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Enums\SysAdmin\Authorisation\ShopPermissionsEnum;
use App\Enums\SysAdmin\McpChange\McpChangeTypeEnum;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\ProductCategory;
use App\Models\Catalogue\Shop;
use App\Models\Masters\MasterAsset;
use App\Models\Masters\MasterProductCategory;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

/**
 * HELP-5135. The order a family page shows its products in (index_under_family). A family with a master family
 * is ordered on the master, as the master family page does, and every shop following master indexing gets it;
 * products without a position stay without one and show after the rest.
 */
#[Description('Shows or changes the order of the products on a family page. Call it with shop and family only to see the current order (on the master family when the family has one, which every shop follows). Pass codes, the products to place in that order, and optionally after, the product they go after (omitted: the top of the page); the rest keep their order. Without request_text it returns the plan: show it to the user. To write, pass request_text with the user\'s confirmation in their own words. Every change is logged and can be reverted with ai-changes-tool. Only for users enrolled to change product families through their assistant.')]
class FamilyProductOrderTool extends Tool
{
    use WithMcpPermissions;
    use WithMcpChangeLog;

    public function handle(Request $request): Response
    {
        $request->validate([
            'shop'         => ['required', 'string'],
            'family'       => ['required', 'string'],
            'codes'        => ['sometimes', 'array', 'max:200'],
            'codes.*'      => ['string'],
            'after'        => ['sometimes', 'string'],
            'request_text' => ['sometimes', 'string', 'max:4000'],
        ]);

        if (!$request->user()?->can_use_mcp_web) {
            return Response::error('Changing product families is not enabled for this user. Do not retry; an administrator enrols it on the user\'s edit page.');
        }

        $given = strtolower((string) $request->string('shop'));
        $shop  = Shop::where('group_id', $request->user()->group_id)
            ->where(fn ($query) => $query->whereRaw('lower(slug) = ?', [$given])->orWhereRaw('lower(code) = ?', [$given]))
            ->first();
        if (!$shop || !$this->userCan($request, ShopPermissionsEnum::getPermissionName(ShopPermissionsEnum::PRODUCTS_VIEW->value, $shop))) {
            return $this->notFoundError('shop', (string) $request->string('shop'), $this->accessibleShops($request), $request);
        }

        $family = ProductCategory::where('shop_id', $shop->id)->where('type', ProductCategoryTypeEnum::FAMILY)->whereRaw('lower(code) = ?', [strtolower((string) $request->string('family'))])->first();
        if (!$family) {
            return Response::error("'{$request->string('family')}' is not a family in {$shop->code}.");
        }

        $masterFamily = $family->masterProductCategory?->type === MasterProductCategoryTypeEnum::FAMILY ? $family->masterProductCategory : null;
        $positions    = $masterFamily
            ? MasterAsset::where('master_family_id', $masterFamily->id)->get(['code', 'index_under_master_family as position'])
            : Product::where('family_id', $family->id)->get(['code', 'index_under_family as position']);

        $current = $positions->whereNotNull('position')->sortBy([['position', 'asc'], ['code', 'asc']])->pluck('code')->unique()->values();
        $known   = $positions->pluck('code')->unique()->keyBy(fn (string $code) => strtolower($code));

        $overview = [
            'family'          => $family->code,
            'ordered_on'      => $masterFamily ? "master family {$masterFamily->code}, for every shop following master indexing" : "{$shop->code} only",
            'shops'           => $masterFamily ? $this->shops($masterFamily) : ['following' => [$shop->code]],
            'current_order'   => $current->all(),
            'without_position' => $positions->whereNull('position')->pluck('code')->unique()->diff($current)->values()->all(),
        ];

        if (!$request->has('codes')) {
            return Response::json([...$overview, 'note' => 'Pass codes (and optionally after) to plan a new order.']);
        }

        $codes = collect($request->get('codes'))->map(fn (string $code) => $known->get(strtolower($code)) ?? $code)->unique()->values();
        if ($unknown = $codes->reject(fn (string $code) => $known->has(strtolower($code)))->all()) {
            return Response::error('Not products of this family: '.implode(', ', $unknown).'. Nothing was changed.');
        }

        $rest     = $current->diff($codes)->values();
        $position = 0;
        if ($request->has('after')) {
            $after    = $known->get(strtolower((string) $request->string('after')));
            $position = $after ? $rest->search($after) : false;
            if ($position === false) {
                return Response::error("'{$request->string('after')}' must be a product of this family that already has a position and is not in codes. Nothing was changed.");
            }
            $position++;
        }

        $newOrder = $rest->slice(0, $position)->merge($codes)->merge($rest->slice($position))->values();

        if (!$request->get('request_text')) {
            return Response::json([...$overview, 'new_order' => $newOrder->all(), 'changed' => false, 'note' => 'Nothing was changed. Show the user this plan; once they confirm, call again with request_text.']);
        }

        if ($masterFamily ? !$this->userCan($request, 'masters.edit') : !$this->userCan($request, ShopPermissionsEnum::getPermissionName(ShopPermissionsEnum::PRODUCTS_EDIT->value, $shop))) {
            return Response::error($masterFamily ? 'This order is set on the master family, which needs master edit permission this user does not have. Nothing was changed.' : "This user cannot edit products in {$shop->code}. Nothing was changed.");
        }

        $familyIds = $masterFamily ? $masterFamily->productCategories()->where('type', ProductCategoryTypeEnum::FAMILY)->pluck('id')->all() : [$family->id];

        DB::transaction(fn () => $this->recordChange(
            $request,
            McpChangeTypeEnum::FAMILY_PRODUCT_ORDER,
            ($masterFamily ? "Master family {$masterFamily->code}" : "Family {$family->code} in {$shop->code}").': '.$codes->implode(', ').($request->has('after') ? ' after '.$request->string('after') : ' at the top'),
            ['master_family_id' => $masterFamily?->id, 'family_ids' => $familyIds],
            fn () => $masterFamily ? $this->orderMaster($masterFamily, $newOrder->all()) : $this->orderShop($family, $newOrder->all()),
        ));

        return Response::json([
            ...$overview,
            'current_order' => $newOrder->all(),
            'changed'       => (bool) $this->mcpChange,
            'change_log_id' => $this->mcpChange?->id,
            'note'          => 'Family pages refresh in the next minutes.',
        ]);
    }

    /**
     * @param  array<int, string>  $order
     */
    private function orderMaster(MasterProductCategory $masterFamily, array $order): void
    {
        $indexOrders = collect($order)->mapWithKeys(fn (string $code, int $index) => [$code => ['code' => $code, 'index_under_master_family' => $index]])->all();

        foreach (MasterAsset::where('master_family_id', $masterFamily->id)->whereIn('code', $order)->get() as $masterAsset) {
            $masterAsset->updateQuietly(['index_under_master_family' => $indexOrders[$masterAsset->code]['index_under_master_family']]);
        }

        HydrateIndexFromMasterShopToShops::run($masterFamily->masterShop, $masterFamily, $indexOrders);
    }

    /**
     * @param  array<int, string>  $order
     */
    private function orderShop(ProductCategory $family, array $order): void
    {
        $indexes = array_flip($order);

        UpdateProductIndex::make()->asAction($family, [
            'products' => Product::where('family_id', $family->id)->whereIn('code', $order)->get()
                ->map(fn (Product $product) => ['id' => $product->id, 'code' => $product->code, 'index_under_family' => $indexes[$product->code]])
                ->all(),
        ]);
    }

    /**
     * @return array{following: array<int, string>, not_following: array<int, string>}
     */
    private function shops(MasterProductCategory $masterFamily): array
    {
        $shops = Shop::whereIn('id', $masterFamily->productCategories()->where('type', ProductCategoryTypeEnum::FAMILY)->pluck('shop_id'))->orderBy('code')->get(['id', 'code', 'settings']);

        [$following, $notFollowing] = $shops->partition(fn (Shop $shop) => data_get($shop->settings, 'catalog.family_indexing_follow_master', true));

        return ['following' => $following->pluck('code')->values()->all(), 'not_following' => $notFollowing->pluck('code')->values()->all()];
    }

    /**
     * @return array<string, JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'shop'         => $schema->string()->description('Shop slug or code')->required(),
            'family'       => $schema->string()->description('Family code in that shop')->required(),
            'codes'        => $schema->array()->items($schema->string())->description('Product codes to place, in the order wanted'),
            'after'        => $schema->string()->description('Product code the codes go after; omit to put them at the top of the page'),
            'request_text' => $schema->string()->description('The user\'s confirmation, verbatim, kept in the change log; required to write'),
        ];
    }
}
