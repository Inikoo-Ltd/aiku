<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 23 Sep 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SysAdmin\McpChange;

use App\Actions\Discounts\Offer\DeleteOffer;
use App\Actions\Discounts\Offer\FinishOffer;
use App\Actions\Discounts\Offer\RestoreOffer;
use App\Enums\Discounts\Offer\OfferStateEnum;
use App\Models\Discounts\Offer;
use App\Models\Web\Webpage;
use App\Actions\Inventory\LocationOrgStock\DeleteLocationOrgStock;
use App\Actions\Production\Artisan\AttachArtisan;
use App\Actions\Production\WorkArea\DeleteWorkArea;
use App\Actions\Production\WorkArea\UpdateWorkArea;
use App\Models\Inventory\LocationOrgStock;
use App\Models\Production\Production;
use App\Models\Production\WorkArea;
use App\Enums\Goods\TradeUnit\TradeUnitNonPackagingMaterialEnum;
use App\Models\Goods\TradeUnit;
use App\Actions\Chat\ChatSession\ReopenChatSession;
use App\Actions\Chat\ChatSession\UnmarkChatSessionAsSpam;
use App\Actions\Chat\WithChatAgentAuthorisation;
use App\Models\Chat\ChatSession;
use App\Actions\Goods\TradeUnit\UpdateTradeUnit;
use App\Actions\Catalogue\ProductCategory\RelatedProducts\SyncProductCategoryRelatedProducts;
use App\Actions\Inventory\OrgStock\DiscontinueOrgStocks;
use App\Actions\Inventory\OrgStock\UpdateOrgStock;
use App\Actions\Procurement\OrgSupplierProducts\UpdateOrgSupplierProduct;
use App\Actions\Procurement\OrgPartner\Hydrators\OrgPartnerHydrateShoppingListItems;
use App\Actions\Procurement\PartnerShoppingListItem\DeletePartnerShoppingListItem;
use App\Actions\SupplyChain\SupplierProduct\UpdateSupplierProduct;
use App\Actions\Procurement\PartnerShoppingListItem\UpdatePartnerShoppingListItem;
use App\Actions\Production\Artefact\DetachManufactureTaskFromArtefact;
use App\Actions\Production\Artefact\SetArtefactStepTarget;
use App\Actions\Production\Artefact\SetArtefactsRecipe;
use App\Actions\Production\Artefact\SetArtefactState;
use App\Actions\Production\Artefact\UpdateArtefact;
use App\Actions\Production\ManufactureTask\UpdateManufactureTask;
use App\Actions\Production\RawMaterial\UpdateRawMaterial;
use App\Actions\Masters\MasterProductCategory\RelatedChild\RelatedMasterProducts\SyncMasterProductCategoryRelatedMasterAssets;
use App\Actions\GoodsIn\StockDelivery\DeleteStockDeliveryCost;
use App\Actions\GoodsIn\StockDelivery\EvaluateStockDeliveryCosting;
use App\Actions\GoodsIn\StockDelivery\UpdateStockDeliveryCost;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryCostTypeEnum;
use App\Enums\Production\Artefact\ArtefactStateEnum;
use App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum;
use App\Enums\SysAdmin\McpChange\McpChangeTypeEnum;
use App\Actions\Web\Webpage\BreakWebpageCache;
use App\Models\Catalogue\ProductCategory;
use App\Models\Catalogue\Collection;
use App\Models\Masters\MasterCollection;
use App\Actions\Catalogue\Collection\AttachModelToCollection;
use App\Actions\Catalogue\Collection\DetachModelFromCollection;
use App\Actions\Masters\MasterCollection\AttachModelToMasterCollection;
use App\Actions\Masters\MasterCollection\DetachMasterModelFromMasterCollection;
use App\Models\GoodsIn\StockDelivery;
use App\Models\GoodsIn\StockDeliveryCost;
use App\Models\Goods\StockHasSupplierProduct;
use App\Models\Inventory\OrgStock;
use App\Models\Inventory\OrgStockHasOrgSupplierProduct;
use App\Actions\Masters\MasterAsset\UpdateMasterAssetPrices;
use App\Actions\Masters\MasterAsset\UpdateMasterAsset;
use App\Actions\Catalogue\Product\UpdateProduct;
use App\Actions\Catalogue\Product\UpdateProductFamily;
use App\Models\Catalogue\Product;
use App\Models\Masters\MasterAsset;
use App\Models\Masters\MasterProductCategory;
use App\Models\Procurement\OrgSupplierProduct;
use App\Models\Procurement\PartnerShoppingListItem;
use App\Models\Procurement\PurchaseOrderTransaction;
use App\Mcp\Tools\SupplierCostTool;
use App\Models\SupplyChain\SupplierProduct;
use App\Models\Production\Artefact;
use App\Models\Production\ArtefactStepTarget;
use App\Models\Production\ManufactureTask;
use App\Models\Production\RawMaterial;
use App\Models\SysAdmin\McpChange;
use App\Models\SysAdmin\User;
use App\Actions\Web\Redirect\UpdateRedirect;
use App\Models\Web\Redirect;
use App\Actions\Web\StaticWebsite\RevertStaticWebsiteChange;
use App\Actions\Catalogue\Shop\UpdateShop;
use App\Actions\SysAdmin\Organisation\UpdateOrganisation;
use App\Models\Catalogue\Shop;
use App\Models\SysAdmin\Organisation;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use App\Enums\Comms\Mailshot\MailshotStateEnum;
use App\Actions\Comms\Mailshot\CancelMailshotSchedule;
use App\Actions\Comms\Mailshot\UpdateMailshot;
use App\Actions\Comms\Mailshot\UpdateWorkshopMailShot;
use App\Mcp\Tools\AikuMailshotContentTool;
use App\Models\Comms\Mailshot;
use App\Models\Dropshipping\ModelHasWebBlocks;
use App\Actions\Web\ModelHasWebBlocks\UpdateModelHasWebBlocks;
use App\Actions\Web\Webpage\SyncWebpageWebBlocks;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Puts back the state an AI change found, through the same actions the UI uses so caches and
 * cascades run. Refused when anything moved since the change: a later edit by a person is never
 * overwritten silently. A chat the assistant put in spam comes back without touching the blocked
 * senders, since the assistant never blocks one.
 */
class RevertMcpChange
{
    use AsAction;
    use WithChatAgentAuthorisation;

    public function handle(McpChange $mcpChange, User $user): McpChange
    {
        if ($mcpChange->type === McpChangeTypeEnum::PLACED_ORDER) {
            throw ValidationException::withMessages(['message' => __('An order already sent cannot be taken back automatically. Cancel it with the partner or supplier.')]);
        }

        if ($mcpChange->type === McpChangeTypeEnum::CUSTOMS_INVOICE) {
            throw ValidationException::withMessages(['message' => __('Customs invoices keep their numbers once issued and cannot be taken back automatically.')]);
        }

        if ($mcpChange->type === McpChangeTypeEnum::STARTER_PACK) {
            throw ValidationException::withMessages(['message' => __('A starter pack may already be on sale. Delete it from its master product page if it was made by mistake.')]);
        }

        if (!$mcpChange->type->canBeReverted()) {
            throw ValidationException::withMessages(['message' => __('What was done for a customer cannot be taken back automatically. Put it right in the chat or on the order.')]);
        }

        if ($mcpChange->reverted_at) {
            throw ValidationException::withMessages(['message' => __('This change was already reverted')]);
        }

        $target  = Arr::get($mcpChange->data, 'target', []);
        $current = GetMcpChangeSnapshot::run($mcpChange->type, $target);
        if ($mcpChange->type === McpChangeTypeEnum::PRODUCTION_RECIPE && !collect($mcpChange->after['artefacts'] ?? [])->flatten(1)->contains(fn ($step) => array_key_exists('mix_batch_kg', $step))) {
            $current['artefacts'] = array_map(fn (array $steps) => array_map(fn (array $step) => Arr::except($step, 'mix_batch_kg'), $steps), $current['artefacts']);
        }

        if ($mcpChange->type === McpChangeTypeEnum::OFFERS) {
            $current['offers'] = array_intersect_key($current['offers'], $mcpChange->after['offers']);
        }

        if ($mcpChange->type !== McpChangeTypeEnum::MAILSHOT_SCHEDULE && $current != $mcpChange->after) {
            throw ValidationException::withMessages(['message' => $this->changedAgainMessage()]);
        }

        DB::transaction(function () use ($mcpChange, $target, $user) {
            match ($mcpChange->type) {
                McpChangeTypeEnum::RELATED_PRODUCTS => $this->revertRelatedProducts($target, $mcpChange->before),
                McpChangeTypeEnum::ORG_STOCK_STATE  => $this->revertOrgStockStates($mcpChange->before),
                McpChangeTypeEnum::SUPPLIER_PRODUCT_AVAILABILITY => $this->revertSupplierProductAvailability($mcpChange->before),
                McpChangeTypeEnum::PARTNER_SHOPPING_LIST => $this->revertPartnerShoppingList($mcpChange->before, $mcpChange->after),
                McpChangeTypeEnum::PRODUCTION_RECORD => $this->revertProductionRecord($target, $mcpChange->before),
                McpChangeTypeEnum::PRODUCTION_RECIPE => $this->revertProductionRecipes($mcpChange),
                McpChangeTypeEnum::PLACED_ORDER, McpChangeTypeEnum::CUSTOMER_SERVICE, McpChangeTypeEnum::CUSTOMS_INVOICE, McpChangeTypeEnum::STARTER_PACK => null,
                McpChangeTypeEnum::CHAT_SPAM => UnmarkChatSessionAsSpam::make()->handle(ChatSession::findOrFail($target['chat_session_id']), $this->chatAgentProfileFor($user), unblockSender: false),
                McpChangeTypeEnum::CHAT_CLOSED => ReopenChatSession::make()->handle(ChatSession::findOrFail($target['chat_session_id']), $this->chatAgentProfileFor($user)),
                McpChangeTypeEnum::MASTER_PRICES => $this->revertMasterPrices($mcpChange->before),
                McpChangeTypeEnum::MASTER_PRE_ORDER => $this->revertMasterPreOrder($mcpChange->before),
                McpChangeTypeEnum::PRODUCT_FAMILY => $this->revertProductFamily($target, $mcpChange->before),
                McpChangeTypeEnum::FAMILY_PRODUCT_ORDER => $this->revertFamilyProductOrder($target, $mcpChange->before),
                McpChangeTypeEnum::MASTER_COLLECTION_FAMILIES => $this->revertMasterCollectionFamilies($target, $mcpChange->before),
                McpChangeTypeEnum::OFFERS => $this->revertOffers($mcpChange->before, $mcpChange->after),
                McpChangeTypeEnum::SUPPLIER_COSTS => $this->revertSupplierCosts($mcpChange->before, $user),
                McpChangeTypeEnum::STOCK_DELIVERY_COSTS => $this->revertStockDeliveryCosts($target, $mcpChange->before),
                McpChangeTypeEnum::TRADE_UNIT_PROPERTIES => $this->revertTradeUnitProperties($target, $mcpChange->before, $mcpChange->after),
                McpChangeTypeEnum::WEBSITE_REDIRECTS => $this->revertWebsiteRedirects($mcpChange->before),
                McpChangeTypeEnum::STOCK_LOCATIONS => $this->revertStockLocations($target, $mcpChange->before, $mcpChange->after, $user),
                McpChangeTypeEnum::PRODUCTION_SETUP => $this->revertProductionSetup($target, $mcpChange->before),
                McpChangeTypeEnum::SUPPLIER_PRODUCT_LINKS => $this->revertSupplierProductLinks($mcpChange),
                McpChangeTypeEnum::ORG_STOCK_AUTO_ORDERING => $this->revertOrgStockAutoOrdering($mcpChange->before),
                McpChangeTypeEnum::ORG_STOCK_FLAGS => $this->revertOrgStockFlags($mcpChange->before),
                McpChangeTypeEnum::PRODUCT_PACKAGING => $this->revertProductPackaging($mcpChange->before),
                McpChangeTypeEnum::TRADE_UNIT_NON_PACKAGING => $this->revertTradeUnitNonPackaging($mcpChange->before),
                McpChangeTypeEnum::TRADE_UNIT_BATTERY_TYPE => $this->revertTradeUnitBatteryType($mcpChange->before),
                McpChangeTypeEnum::INFO_WEBSITE_CONTENT => RevertStaticWebsiteChange::run($mcpChange),
                McpChangeTypeEnum::STAFF_CHAT_LISTS => $this->revertStaffChatLists($mcpChange->before),
                McpChangeTypeEnum::WEBPAGE_CONTENT => $this->revertWebpageContent($target, $mcpChange->before),
                McpChangeTypeEnum::MAILSHOT_CONTENT => $this->revertMailshotContent($target, $mcpChange->before),
                McpChangeTypeEnum::MAILSHOT_SCHEDULE => $this->revertMailshotSchedule($mcpChange),
            };

            $mcpChange->update([
                'reverted_at'    => now(),
                'reverted_by_id' => $user->id,
            ]);
        });

        return $mcpChange;
    }

    /**
     * Only takes the SKOs the change added off their locations, and only while they hold nothing: the snapshot check
     * above already refused a location whose quantity moved since.
     */
    private function revertStockLocations(array $target, array $before, array $after, User $user): void
    {
        foreach ($target['pairs'] as $pair) {
            $key = $pair['org_stock_id'].'-'.$pair['location_id'];
            if (isset($before['pairs'][$key]) || !isset($after['pairs'][$key])) {
                continue;
            }

            $locationOrgStock = LocationOrgStock::where('org_stock_id', $pair['org_stock_id'])->where('location_id', $pair['location_id'])->firstOrFail();
            if ((float) $locationOrgStock->quantity != 0) {
                throw ValidationException::withMessages(['message' => __(':sko already has stock in :location, so it cannot be taken off automatically.', ['sko' => $pair['sko'], 'location' => $pair['location']])]);
            }

            DeleteLocationOrgStock::make()->action($locationOrgStock, $user);
        }
    }

    private function revertProductionSetup(array $target, array $before): void
    {
        $production = Production::findOrFail($target['production_id']);
        $production->update(['factory_location_id' => $before['factory_location_id']]);

        foreach (WorkArea::where('production_id', $production->id)->get() as $workArea) {
            if (!isset($before['areas'][$workArea->id])) {
                DeleteWorkArea::make()->action($workArea);
            }
        }

        foreach ($before['areas'] as $workAreaId => $area) {
            $workArea = WorkArea::where('production_id', $production->id)->find($workAreaId);
            if (!$workArea) {
                continue;
            }

            UpdateWorkArea::make()->action($workArea, ['name' => $area['name'], 'artefact_department_ids' => $area['department_ids']]);
            $current = $workArea->artisans()->pluck('employees.id')->all();
            if ($leaving = array_diff($current, $area['artisan_ids'])) {
                $workArea->artisans()->detach($leaving);
            }
            foreach (array_diff($area['artisan_ids'], $current) as $employeeId) {
                AttachArtisan::make()->handle($workArea, ['employee_id' => $employeeId]);
            }
        }
    }

    private function revertStockDeliveryCosts(array $target, array $before): void
    {
        $stockDelivery = StockDelivery::findOrFail($target['stock_delivery_id']);
        if ($stockDelivery->is_costed) {
            throw ValidationException::withMessages(['message' => __('This stock delivery is costed now, so its costs cannot be reverted automatically. An accounting manager changes it with Update costing.')]);
        }

        $costs = $before['costs'];

        $stockDelivery->costs()->where('from_service_invoices', false)->whereNotIn('id', array_keys($costs))->get()->each(function (StockDeliveryCost $cost) use ($stockDelivery) {
            if ($cost->type === StockDeliveryCostTypeEnum::EXTRA) {
                DeleteStockDeliveryCost::make()->action($cost);

                return;
            }
            $cost->delete();
            EvaluateStockDeliveryCosting::run($stockDelivery);
        });

        foreach ($costs as $costId => $fields) {
            $cost = StockDeliveryCost::withTrashed()->find($costId);
            if (!$cost || $cost->from_service_invoices) {
                continue;
            }
            if ($cost->trashed()) {
                $cost->restore();
            }

            UpdateStockDeliveryCost::make()->action($cost, [
                'label'                  => $fields['label'],
                'category'               => $fields['category'],
                'amount'                 => $fields['amount'],
                'currency_id'            => $fields['currency_id'],
                'exchange'               => $fields['exchange'],
                'is_na'                  => $fields['is_na'],
                'received_at'            => $fields['received_at'],
                'is_waiting_for_invoice' => $fields['is_waiting_for_invoice'],
                'invoice_expected_in_days' => $fields['is_waiting_for_invoice'] && $fields['invoice_expected_at']
                    ? max(0, min(365, (int) today()->diffInDays(Carbon::parse($fields['invoice_expected_at']), false)))
                    : null,
            ]);
        }

        EvaluateStockDeliveryCosting::run($stockDelivery);
    }

    /**
     * A barcode once printed on a label can not be taken back from the log: a person moves it in Goods > Barcodes.
     */
    private function revertTradeUnitProperties(array $target, array $before, array $after): void
    {
        if ($before['barcode_id'] != $after['barcode_id']) {
            throw ValidationException::withMessages(['message' => __('This change gave :code a barcode, which cannot be taken back automatically. Change it in Goods > Barcodes.', ['code' => $target['code']])]);
        }

        UpdateTradeUnit::make()->action(TradeUnit::findOrFail($target['trade_unit_id']), Arr::only($before, GetMcpChangeSnapshot::TRADE_UNIT_FIELDS), strict: false);
    }

    private function revertStaffChatLists(array $before): void
    {
        $fields = fn (array $lists) => collect($lists)->mapWithKeys(fn (array $userIds, string $list) => ['staff_chat_'.GetMcpChangeSnapshot::STAFF_CHAT_LISTS[$list] => $userIds])->all();

        foreach ($before['shops'] as $shopId => $lists) {
            UpdateShop::make()->action(Shop::findOrFail($shopId), $fields($lists));
        }

        foreach ($before['organisations'] as $organisationId => $lists) {
            UpdateOrganisation::make()->action(Organisation::findOrFail($organisationId), $fields($lists));
        }
    }

    private function revertWebsiteRedirects(array $before): void
    {
        foreach ($before['redirects'] as $redirectId => $toWebpageId) {
            UpdateRedirect::make()->action(Redirect::findOrFail($redirectId), ['to_webpage_id' => $toWebpageId]);
        }
    }

    /**
     * An offer the change created is deleted while it has not started, and finished once customers may have used it.
     */
    private function revertOffers(array $before, array $after): void
    {
        foreach (Offer::whereIn('id', array_keys($after['offers']))->get() as $offer) {
            $was = $before['offers'][$offer->id] ?? null;

            if ($was === null) {
                $offer->state === OfferStateEnum::IN_PROCESS ? DeleteOffer::make()->action($offer) : FinishOffer::run($offer, false);
            } elseif ($was != $after['offers'][$offer->id]) {
                RestoreOffer::run($offer, $was);
            }
        }
    }

    private function revertProductFamily(array $target, array $before): void
    {
        if ($before['master']) {
            UpdateMasterAsset::make()->action(MasterAsset::findOrFail($target['master_asset_id']), $before['master']);
        }

        foreach ($before['products'] as $productId => $was) {
            $product = Product::findOrFail($productId);
            if ($product->family_id !== $was['family_id']) {
                UpdateProductFamily::run($product, ['family_id' => $was['family_id']]);
            }
            if ($product->refresh()->is_golden_product !== $was['is_golden_product']) {
                UpdateProduct::make()->action($product, ['is_golden_product' => $was['is_golden_product']]);
            }
        }
    }

    private function revertFamilyProductOrder(array $target, array $before): void
    {
        foreach (collect($before['master'])->groupBy(fn ($position) => $position ?? 'none', true) as $positions) {
            MasterAsset::whereIn('id', $positions->keys())->update(['index_under_master_family' => $positions->first()]);
        }

        foreach (collect($before['products'])->groupBy(fn ($position) => $position ?? 'none', true) as $positions) {
            Product::whereIn('id', $positions->keys())->update(['index_under_family' => $positions->first()]);
        }

        foreach (ProductCategory::whereIn('id', $target['family_ids'])->with('webpage')->get() as $family) {
            BreakWebpageCache::run($family->webpage);
        }
    }

    /**
     * The master and each shop collection get back exactly the families they had: a shop collection that already had
     * a family before the master got it keeps it, so the master is changed without cascading.
     */
    private function revertMasterCollectionFamilies(array $target, array $before): void
    {
        $masterCollection = MasterCollection::find($target['master_collection_id']);
        if (!$masterCollection) {
            throw ValidationException::withMessages(['message' => __('This master collection was deleted, so the change cannot be reverted.')]);
        }
        $current = DB::table('master_collection_has_models')->where('master_collection_id', $masterCollection->id)->where('model_type', 'MasterProductCategory')->pluck('model_id')->all();

        foreach (MasterProductCategory::withTrashed()->whereIn('id', array_diff($before['master'], $current))->get() as $family) {
            AttachModelToMasterCollection::make()->handle($masterCollection, $family, false);
        }
        foreach (MasterProductCategory::withTrashed()->whereIn('id', array_diff($current, $before['master']))->get() as $family) {
            DetachMasterModelFromMasterCollection::make()->handle($masterCollection, $family, false);
        }

        foreach ($before['collections'] as $collectionId => $familyIds) {
            $collection = Collection::find($collectionId);
            if (!$collection) {
                continue;
            }
            $now = DB::table('collection_has_models')->where('collection_id', $collection->id)->where('model_type', 'ProductCategory')->pluck('model_id')->all();

            foreach (ProductCategory::withTrashed()->whereIn('id', array_diff($familyIds, $now))->get() as $family) {
                AttachModelToCollection::run($collection, $family);
            }
            foreach (ProductCategory::withTrashed()->whereIn('id', array_diff($now, $familyIds))->get() as $family) {
                DetachModelFromCollection::run($collection, $family);
            }
        }
    }

    private function revertMasterPreOrder(array $before): void
    {
        foreach ($before['master_assets'] as $masterAssetId => $settings) {
            UpdateMasterAsset::make()->action(MasterAsset::findOrFail($masterAssetId), Arr::except($settings, 'code'));
        }
    }

    private function revertMasterPrices(array $before): void
    {
        foreach ($before['prices'] as $masterAssetId => $prices) {
            $updatePrices                    = UpdateMasterAssetPrices::make();
            $updatePrices->forceAsyncCascade = true;
            $updatePrices->action(MasterAsset::findOrFail($masterAssetId), [
                'master_prices' => collect($prices)
                    ->filter(fn (array $price) => (float) $price['value'] > 0)
                    ->map(fn (array $price) => ['value' => (float) $price['value'], 'independent' => $price['independent']])
                    ->all(),
            ]);
        }
    }

    /**
     * Puts the block texts back in the workshop draft only: whoever publishes the page decides when customers see it.
     */
    private function revertWebpageContent(array $target, array $before): void
    {
        if (Webpage::find($target['webpage_id'])?->publish_scheduled_at) {
            throw ValidationException::withMessages(['message' => __('This page is scheduled to be published, so putting the texts back would go live unreviewed. Cancel the schedule first.')]);
        }

        if (isset($before['blocks'])) {
            SyncWebpageWebBlocks::run(Webpage::findOrFail($target['webpage_id']), $before['blocks']);

            return;
        }

        foreach ($before['layouts'] as $blockId => $layout) {
            UpdateModelHasWebBlocks::make()->action(ModelHasWebBlocks::findOrFail($blockId), ['layout' => $layout]);
        }
    }

    /**
     * Only while the email is still a draft: once it is scheduled, sending or sent the subject is what went out.
     */
    private function revertMailshotContent(array $target, array $before): void
    {
        $mailshot = Mailshot::findOrFail($target['mailshot_id']);
        if (!in_array($mailshot->state, AikuMailshotContentTool::EDITABLE_STATES, true)) {
            throw ValidationException::withMessages(['message' => __('This email is no longer a draft, so the AI change cannot be undone.')]);
        }

        if ($mailshot->state === MailshotStateEnum::READY && ($mailshot->subject !== $before['subject'] || $mailshot->preview_text !== $before['preview_text'])) {
            throw ValidationException::withMessages(['message' => __('This email is ready to send, so undoing would change the subject it goes out with. Change it on the mailshot page.')]);
        }

        UpdateMailshot::make()->action($mailshot, Arr::only($before, ['subject', 'preview_text']));
        UpdateWorkshopMailShot::run($mailshot, ['layout' => $before['layout']]);
    }

    /**
     * Email by email: one that started sending in an earlier time zone does not keep the others on the schedule.
     */
    private function revertMailshotSchedule(McpChange $mcpChange): void
    {
        $takenOff = 0;
        $started  = [];
        foreach ($mcpChange->newlyScheduledMailshots() as $mailshotId => $scheduledAt) {
            $mailshot = Mailshot::whereKey($mailshotId)->lockForUpdate()->firstOrFail();

            if ($mailshot->start_sending_at) {
                $started[] = $mcpChange->after['mailshots'][$mailshotId]['name'];
            } elseif ($mailshot->state === MailshotStateEnum::SCHEDULED) {
                if (!$mailshot->scheduled_at?->eq(Carbon::parse($scheduledAt))) {
                    throw ValidationException::withMessages(['message' => $this->changedAgainMessage()]);
                }

                CancelMailshotSchedule::make()->handle($mailshot);
                $takenOff++;
            }
        }

        if (!$takenOff) {
            throw ValidationException::withMessages(['message' => $started ? __('This email has started sending, so it cannot be undone.') : $this->changedAgainMessage()]);
        }

        if ($started) {
            $mcpChange->update(['data' => [...$mcpChange->data, 'not_undone' => implode('; ', $started)]]);
        }
    }

    private function changedAgainMessage(): string
    {
        return __('This was changed again after the AI change, so it cannot be reverted automatically. Look at it and fix it by hand.');
    }

    private function revertRelatedProducts(array $target, array $before): void
    {
        if ($target['level'] === 'master') {
            SyncMasterProductCategoryRelatedMasterAssets::make()->action(MasterProductCategory::findOrFail($target['id']), ['master_asset_ids' => $before['ids']]);

            return;
        }

        SyncProductCategoryRelatedProducts::make()->action(ProductCategory::findOrFail($target['id']), ['product_ids' => $before['ids']]);
    }

    /**
     * The trade units go back to the packaging family they had; the measured family stays for any other trade unit
     * packed the same way.
     */
    private function revertProductPackaging(array $before): void
    {
        foreach ($before['trade_units'] as $tradeUnitId => $tradeUnit) {
            UpdateTradeUnit::make()->action(TradeUnit::findOrFail($tradeUnitId), ['packaging_family_id' => $tradeUnit['packaging_family_id']]);
        }
    }

    /**
     * Every material goes back to the grams it had; one it did not have is cleared.
     */
    private function revertTradeUnitNonPackaging(array $before): void
    {
        foreach ($before['trade_units'] as $tradeUnitId => $tradeUnit) {
            UpdateTradeUnit::make()->action(
                TradeUnit::findOrFail($tradeUnitId),
                collect(TradeUnitNonPackagingMaterialEnum::cases())->mapWithKeys(fn (TradeUnitNonPackagingMaterialEnum $material) => [$material->field() => $tradeUnit['non_packaging_materials'][$material->value] ?? 0])->all(),
                strict: false
            );
        }
    }

    private function revertTradeUnitBatteryType(array $before): void
    {
        foreach ($before['trade_units'] as $tradeUnitId => $tradeUnit) {
            UpdateTradeUnit::make()->action(TradeUnit::findOrFail($tradeUnitId), ['battery_type' => $tradeUnit['battery_type']], strict: false);
        }
    }

    private function revertOrgStockAutoOrdering(array $before): void
    {
        foreach ($before['org_stocks'] as $orgStockId => $orgStock) {
            UpdateOrgStock::make()->action(OrgStock::findOrFail($orgStockId), ['is_excluded_from_auto_ordering' => $orgStock['do_not_auto_order']]);
        }
    }

    private function revertOrgStockFlags(array $before): void
    {
        foreach ($before['org_stocks'] as $orgStockId => $orgStock) {
            UpdateOrgStock::make()->action(OrgStock::findOrFail($orgStockId), Arr::except($orgStock, 'code'));
        }
    }

    /**
     * A draft the assistant removed comes back as the same line, so its notes and who added it stay.
     */
    private function revertPartnerShoppingList(array $before, array $after): void
    {
        foreach (array_diff_key($before['lines'], $after['lines']) as $line) {
            $item = PartnerShoppingListItem::withTrashed()->find($line['id']);

            $orderedAgain = $item && PartnerShoppingListItem::where('org_partner_id', $item->org_partner_id)
                ->where('stock_id', $item->stock_id)
                ->whereIn('state', ShoppingListItemStateEnum::onPartnerBuyerList())
                ->exists();

            if (!$item?->trashed() || $item->state !== ShoppingListItemStateEnum::DRAFT || $orderedAgain) {
                throw ValidationException::withMessages(['message' => __('This was changed again after the AI change, so it cannot be reverted automatically. Look at it and fix it by hand.')]);
            }

            $item->restore();
            OrgPartnerHydrateShoppingListItems::dispatch($item->orgPartner);
        }

        foreach ($after['lines'] as $stockId => $line) {
            $item     = PartnerShoppingListItem::findOrFail($line['id']);
            $previous = $before['lines'][$stockId] ?? null;

            if ($previous) {
                UpdatePartnerShoppingListItem::make()->action($item, ['quantity' => $previous['quantity'], 'notes' => $previous['notes'], 'break_batch' => true]);
            } else {
                DeletePartnerShoppingListItem::make()->action($item);
            }
        }
    }

    /**
     * A record the assistant created has job orders, recipes and stock hanging off it soon after,
     * so it is never removed automatically.
     */
    private function revertProductionRecord(array $target, array $before): void
    {
        if (!$before) {
            throw ValidationException::withMessages(['message' => __('This change created :code, which cannot be undone automatically. Set it as discontinued or inactive instead.', ['code' => $target['code']])]);
        }

        $fields = Arr::except($before, ['id']);

        if ($target['kind'] === 'artefact') {
            $artefact = Artefact::findOrFail($before['id']);
            if ($artefact->state->value !== $fields['state']) {
                SetArtefactState::make()->action($artefact, ArtefactStateEnum::from($fields['state']));
            }
            UpdateArtefact::make()->action($artefact, Arr::except($fields, ['state']));

            return;
        }

        match ($target['kind']) {
            'raw_material'     => UpdateRawMaterial::make()->action(RawMaterial::findOrFail($before['id']), $fields),
            'manufacture_task' => UpdateManufactureTask::make()->action(ManufactureTask::findOrFail($before['id']), $fields),
        };
    }

    /**
     * A target the change dated back is put back from that same day, so the sessions it repaid are paid as before,
     * or from the first day not locked for payroll once that day is in a closed week.
     */
    private function revertProductionRecipes(McpChange $mcpChange): void
    {
        foreach ($mcpChange->before['artefacts'] as $artefactId => $steps) {
            $artefact = Artefact::findOrFail($artefactId);
            $timezone = $artefact->organisation->timezone?->name ?? config('app.timezone');
            $changedFrom = ArtefactStepTarget::where('artefact_id', $artefact->id)
                ->whereBetween('created_at', [$mcpChange->data['started_at'] ?? $mcpChange->created_at, $mcpChange->created_at])
                ->get()
                ->groupBy('manufacture_task_id')
                ->map(fn ($targets) => max($targets->min('effective_from')?->setTimezone($timezone)->toDateString(), SetArtefactStepTarget::firstOpenDay($artefact)));
            $steps = array_map(fn (array $step) => $step + array_filter(['effective_from' => $changedFrom[$step['manufacture_task_id']] ?? null]), $steps);

            if (!$steps) {
                $artefact->manufactureTasks->each(fn (ManufactureTask $manufactureTask) => DetachManufactureTaskFromArtefact::make()->action($artefact, $manufactureTask));

                continue;
            }

            SetArtefactsRecipe::make()->action($artefact->production, [
                'artefacts' => [$artefact->id],
                'steps'     => $steps,
            ]);
        }
    }

    /**
     * Takes off the supplier links the change added, and only the group stock links it created. A supplier product
     * the change created is left in place, as purchase orders may have used it since, but made unavailable so it
     * cannot be ordered while nothing links it. Linking re-syncs a reused supplier product's packing from the SKO,
     * so that packing is put back.
     */
    private function revertSupplierProductLinks(McpChange $mcpChange): void
    {
        $addedLinkIds = array_diff(array_keys($mcpChange->after['links']), array_keys($mcpChange->before['links']));
        $orgStockIds  = OrgStockHasOrgSupplierProduct::whereIn('id', $addedLinkIds)->pluck('org_stock_id')->unique();

        OrgStockHasOrgSupplierProduct::whereIn('id', $addedLinkIds)->delete();

        foreach (Arr::get($mcpChange->data, 'created_stock_supplier_links', []) as $stockHasSupplierProductId) {
            if (!OrgStockHasOrgSupplierProduct::where('stock_has_supplier_product_id', $stockHasSupplierProductId)->exists()) {
                StockHasSupplierProduct::whereKey($stockHasSupplierProductId)->delete();
            }
        }

        foreach (Arr::get($mcpChange->data, 'previous_packing', []) as $supplierProductId => $packing) {
            SupplierProduct::whereKey($supplierProductId)->first()?->update($packing);
        }

        foreach (SupplierProduct::whereIn('id', Arr::get($mcpChange->data, 'created_supplier_product_ids', []))->get() as $supplierProduct) {
            if (!StockHasSupplierProduct::where('supplier_product_id', $supplierProduct->id)->exists()) {
                UpdateSupplierProduct::make()->action($supplierProduct, ['is_available' => false]);
            }
        }

        OrgStock::whereIn('id', $orgStockIds)->get()->each->searchable();
    }

    /**
     * Lines go back the way the tool changed them, so a line cancelled, shipped or closed since is refused rather than
     * given its old amount again.
     */
    private function revertSupplierCosts(array $before, User $user): void
    {
        foreach ($before['lines'] as $purchaseOrderTransactionId => $previous) {
            SupplierCostTool::reprice(PurchaseOrderTransaction::findOrFail($purchaseOrderTransactionId), (float) $previous['unit_cost'], $user);
        }

        foreach ($before['supplier_products'] as $supplierProductId => $previous) {
            UpdateSupplierProduct::make()->action(SupplierProduct::findOrFail($supplierProductId), ['cost' => (float) $previous['cost']]);
        }
    }

    private function revertSupplierProductAvailability(array $before): void
    {
        foreach ($before['org_supplier_products'] as $orgSupplierProductId => $previous) {
            UpdateOrgSupplierProduct::make()->action(OrgSupplierProduct::findOrFail($orgSupplierProductId), ['is_available' => $previous['is_available']]);
        }

        foreach ($before['supplier_products'] as $supplierProductId => $previous) {
            UpdateSupplierProduct::make()->action(SupplierProduct::findOrFail($supplierProductId), ['is_available' => $previous['is_available']]);
        }
    }

    private function revertOrgStockStates(array $before): void
    {
        foreach ($before['org_stocks'] as $orgStockId => $previous) {
            $orgStock = OrgStock::findOrFail($orgStockId);

            if ($orgStock->state->value !== $previous['state']) {
                $orgStock = UpdateOrgStock::make()->action($orgStock, ['state' => $previous['state']]);
            }

            $data = Arr::except($orgStock->data, [DiscontinueOrgStocks::SCHEDULED_KEY]);
            if ($previous['scheduled']) {
                $data[DiscontinueOrgStocks::SCHEDULED_KEY] = $previous['scheduled'];
            }
            $orgStock->update(['data' => $data]);
        }
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->route('mcpChange')->canBeRevertedBy($request->user());
    }

    public function asController(McpChange $mcpChange, ActionRequest $request): RedirectResponse
    {
        $this->handle($mcpChange, $request->user());

        return back();
    }
}
