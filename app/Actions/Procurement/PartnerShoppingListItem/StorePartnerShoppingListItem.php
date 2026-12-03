<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 27 Aug 2026 Malaga, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Procurement\PartnerShoppingListItem;

use App\Actions\Inventory\OrgStock\StoreOrgStock;
use App\Actions\OrgAction;
use App\Actions\Procurement\OrgPartner\GetPartnerOrderCapacity;
use App\Actions\Procurement\OrgPartner\PartnerSkoPrice;
use App\Actions\Procurement\OrgPartner\Hydrators\OrgPartnerHydrateShoppingListItems;
use App\Actions\Procurement\PurchaseOrderTransaction\StorePurchaseOrderTransaction;
use App\Actions\Traits\Authorisations\WithProcurementEditAuthorisation;
use App\Enums\Inventory\OrgStock\OrgStockStateEnum;
use App\Enums\Procurement\ShoppingListItem\ShoppingListItemPriorityEnum;
use App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum;
use App\Models\Inventory\OrgStock;
use App\Models\Procurement\OrgPartner;
use App\Models\Procurement\PartnerShoppingListItem;
use App\Models\SysAdmin\Organisation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

class StorePartnerShoppingListItem extends OrgAction
{
    use WithProcurementEditAuthorisation;

    /**
     * Staff build the list as drafts and submit it in one go; only then the seller sees it. The seller's
     * own flows (a location order short of lines) add straight to the open list.
     */
    public function handle(OrgPartner $orgPartner, OrgStock $orgStock, array $modelData, bool $asDraft = true): PartnerShoppingListItem
    {
        abort_unless(
            in_array($orgStock->organisation_id, [$orgPartner->organisation_id, $orgPartner->partner_id]),
            422,
            'Org stock does not belong to the buying organisation or its partner'
        );

        GetPartnerOrderCapacity::guardAdd($orgPartner, $orgStock);

        if (PartnerSkoPrice::isOffLimitsToPartner($orgPartner, $orgStock->stock_id)) {
            throw ValidationException::withMessages([
                'org_stock' => __(':code is another customer\'s product, :partner does not sell it to us', ['partner' => $orgPartner->partner->name, 'code' => $orgStock->code]),
            ]);
        }

        $buyerOrgStock = $orgStock;
        if ($orgStock->organisation_id !== $orgPartner->organisation_id) {
            $buyerOrgStock = OrgStock::where('organisation_id', $orgPartner->organisation_id)
                ->where('stock_id', $orgStock->stock_id)
                ->liveFirst()
                ->first()
                ?? StoreOrgStock::make()->action($orgPartner->organisation, $orgStock->stock);
        }

        if ($asDraft && in_array($buyerOrgStock->state, [OrgStockStateEnum::DISCONTINUING, OrgStockStateEnum::DISCONTINUED], true)) {
            throw ValidationException::withMessages([
                'org_stock' => __('SKO :code is :state and cannot be ordered', ['code' => $buyerOrgStock->code, 'state' => $buyerOrgStock->state->labels()[$buyerOrgStock->state->value]]),
            ]);
        }

        if ($asDraft && $orgPartner->partner->submitsBasketAsOrder() && StorePurchaseOrderTransaction::make()->partnerUnitCost($orgPartner, $buyerOrgStock) === null) {
            throw ValidationException::withMessages([
                'org_stock' => __(':partner does not sell :code', ['partner' => $orgPartner->partner->name, 'code' => $buyerOrgStock->code]),
            ]);
        }

        EnsurePartnerOrderPackedInMatches::make()->guard($orgPartner, [$buyerOrgStock->stock_id]);

        if (!Arr::pull($modelData, 'break_batch')) {
            $modelData['quantity'] = RoundPartnerQuantityToBatches::run($orgPartner, $buyerOrgStock->stock_id, (float) $modelData['quantity']);
        }

        data_set($modelData, 'group_id', $orgPartner->group_id);
        data_set($modelData, 'organisation_id', $orgPartner->organisation_id);
        data_set($modelData, 'org_partner_id', $orgPartner->id);
        data_set($modelData, 'partner_organisation_id', $orgPartner->partner_id);
        data_set($modelData, 'org_stock_id', $buyerOrgStock->id);
        data_set($modelData, 'stock_id', $buyerOrgStock->stock_id);

        if (!isset($modelData['added_by_user_id']) && request()->user()) {
            data_set($modelData, 'added_by_user_id', request()->user()->id);
        }

        data_set($modelData, 'state', $asDraft ? ShoppingListItemStateEnum::DRAFT : ShoppingListItemStateEnum::OPEN);

        $item = Cache::lock("partner-shopping-list:{$orgPartner->id}:{$buyerOrgStock->id}", 10)->block(5, function () use ($orgPartner, $buyerOrgStock, $modelData, $asDraft) {
            $existingItem = $asDraft
                ? PartnerShoppingListItem::draftPartnerLineFor($orgPartner->id, $buyerOrgStock->id)->first()
                : PartnerShoppingListItem::openPartnerLineFor($orgPartner->id, $buyerOrgStock->id)->first();

            if ($existingItem) {
                $existingItem->update(Arr::except($modelData, ['added_by_user_id']));

                return $existingItem->refresh();
            }

            return PartnerShoppingListItem::create($modelData)->refresh();
        });

        OrgPartnerHydrateShoppingListItems::dispatch($orgPartner);

        return $item;
    }

    public function rules(): array
    {
        return [
            'quantity' => ['required', 'numeric', 'min:0.01'],
            'priority'       => ['sometimes', 'required', Rule::enum(ShoppingListItemPriorityEnum::class)],
            'needed_by'      => ['sometimes', 'nullable', 'date'],
            'notes'          => ['sometimes', 'nullable', 'string'],
            'break_batch'    => ['sometimes', 'boolean'],
        ];
    }

    public function asController(Organisation $organisation, OrgPartner $orgPartner, OrgStock $orgStock, ActionRequest $request): PartnerShoppingListItem
    {
        $this->initialisation($organisation, $request);

        return $this->handle($orgPartner, $orgStock, $this->validatedData);
    }

    public function action(OrgPartner $orgPartner, OrgStock $orgStock, array $modelData, bool $asDraft = true): PartnerShoppingListItem
    {
        $this->asAction = true;
        $this->initialisation($orgPartner->organisation, $modelData);

        return $this->handle($orgPartner, $orgStock, $this->validatedData, $asDraft);
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }
}
