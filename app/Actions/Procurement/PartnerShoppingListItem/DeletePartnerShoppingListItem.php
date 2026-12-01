<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 27 Aug 2026 Malaga, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Procurement\PartnerShoppingListItem;

use App\Actions\Inventory\OrgStock\UpdateOrgStock;
use App\Actions\OrgAction;
use App\Actions\Procurement\OrgPartner\Hydrators\OrgPartnerHydrateShoppingListItems;
use App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum;
use App\Models\Inventory\LocationOrgStock;
use App\Models\Inventory\OrgStock;
use App\Models\Procurement\PartnerShoppingListItem;
use App\Models\SysAdmin\Organisation;
use App\Models\Procurement\OrgPartner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Lorisleiva\Actions\ActionRequest;

class DeletePartnerShoppingListItem extends OrgAction
{
    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $request->user()->authTo("procurement.{$this->organisation->id}.edit");
    }

    public function handle(PartnerShoppingListItem $partnerShoppingListItem, bool $stopSuggesting = false): bool
    {
        $deleted = DB::transaction(function () use ($partnerShoppingListItem) {
            $lockedItem = PartnerShoppingListItem::whereKey($partnerShoppingListItem->id)->lockForUpdate()->firstOrFail();

            if ($this->asAction) {
                abort_if($lockedItem->pre_picked_at, 422, 'This item is already being prepared by the partner and can no longer be removed');
            }

            $canRemove = $this->asAction
                ? in_array($lockedItem->state->value, ShoppingListItemStateEnum::onPartnerBuyerList(), true)
                : $lockedItem->state === ShoppingListItemStateEnum::DRAFT || $lockedItem->canBeWithdrawn();

            abort_unless($canRemove, 422, 'The partner has already started this line, it can no longer be removed');

            abort_if(
                $lockedItem->pre_picked_at && $this->wouldStrandStagedStock($lockedItem),
                422,
                'The partner already moved this stock to their goods out location, ask them to put it back before removing the line'
            );

            return $lockedItem->delete();
        });

        if ($stopSuggesting) {
            $ourOrgStock = OrgStock::where('organisation_id', $partnerShoppingListItem->organisation_id)
                ->where('stock_id', $partnerShoppingListItem->stock_id)
                ->liveFirst()
                ->first();
            if ($ourOrgStock && !$ourOrgStock->is_excluded_from_auto_ordering) {
                UpdateOrgStock::make()->action($ourOrgStock, ['is_excluded_from_auto_ordering' => true]);
            }
        }

        OrgPartnerHydrateShoppingListItems::dispatch($partnerShoppingListItem->orgPartner);

        return $deleted;
    }

    /** Stock already in the partner's goods out location must stay promised to some pre-picked line. */
    private function wouldStrandStagedStock(PartnerShoppingListItem $item): bool
    {
        $sellerOrgPartner = OrgPartner::where('organisation_id', $item->partner_organisation_id)
            ->where('partner_id', $item->organisation_id)
            ->first();
        $sellerOrgStockId = OrgStock::where('organisation_id', $item->partner_organisation_id)
            ->where('stock_id', $item->stock_id)
            ->liveFirst()
            ->value('id');

        if (!$sellerOrgPartner || !$sellerOrgStockId) {
            return false;
        }

        $staged = (float) LocationOrgStock::whereIn('location_id', $sellerOrgPartner->bayIds())
            ->where('org_stock_id', $sellerOrgStockId)
            ->sum('quantity');

        $prePicked = (float) PartnerShoppingListItem::where('partner_organisation_id', $item->partner_organisation_id)
            ->where('organisation_id', $item->organisation_id)
            ->where('stock_id', $item->stock_id)
            ->where('state', ShoppingListItemStateEnum::OPEN)
            ->whereNotNull('pre_picked_at')
            ->sum('quantity');

        return round($prePicked - (float) $item->quantity, 3) < round($staged, 3);
    }

    public function rules(): array
    {
        return [
            'stop_suggesting' => ['sometimes', 'boolean'],
        ];
    }

    public function asController(Organisation $organisation, OrgPartner $orgPartner, PartnerShoppingListItem $partnerShoppingListItem, ActionRequest $request): bool
    {
        abort_unless($orgPartner->organisation_id === $organisation->id && $partnerShoppingListItem->org_partner_id === $orgPartner->id, 404);
        $this->initialisation($organisation, $request);

        return $this->handle($partnerShoppingListItem, (bool) ($this->validatedData['stop_suggesting'] ?? false));
    }

    public function action(PartnerShoppingListItem $partnerShoppingListItem): bool
    {
        $this->asAction = true;
        $this->initialisation($partnerShoppingListItem->organisation, []);

        return $this->handle($partnerShoppingListItem);
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }
}
