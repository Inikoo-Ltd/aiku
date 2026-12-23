<?php

/*
 * Author Raul Perusquia
 * Created on 22-12-2026
 * Copyright 2026
*/

namespace App\Actions\Goods\ProductDevelopment;

use App\Actions\Goods\ProductDevelopment\Design\ProductDevelopmentArtworks;
use App\Actions\Goods\ProductDevelopment\Design\ProductDevelopmentDesignRounds;
use App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentRecipes;
use App\Actions\Goods\ProductDevelopment\UI\GetProductDevelopmentFormulation;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentKindEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentMemberRoleEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentSampleStatusEnum;
use App\Models\Goods\ProductDevelopment;
use App\Models\Goods\ProductDevelopmentArtwork;
use App\Models\Goods\ProductDevelopmentFormulation;
use App\Models\Goods\ProductDevelopmentItem;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * HELP-5364: Compliance already gives its OK on every artwork, so at Final approval that OK counts as its
 * sign-off while nothing it was based on has changed. Until the artwork is locked the sign-off is taken back
 * when something changes, and Compliance is asked again. A sign-off given or withdrawn by hand is left alone.
 * When an artwork was replaced after the buyer signed, a person has to lock it, never this.
 */
class SyncProductDevelopmentComplianceSignOff
{
    use AsAction;

    public function handle(ProductDevelopment $productDevelopment): ProductDevelopment
    {
        $productDevelopment->refresh();
        if (!SignOffProductDevelopment::isOpenForSignOff($productDevelopment) || ProductDevelopmentDesignRounds::isArtworkLocked($productDevelopment)) {
            return $productDevelopment;
        }

        $role    = ProductDevelopmentMemberRoleEnum::COMPLIANCE->value;
        $data    = $productDevelopment->data ?? [];
        $current = Arr::get($data, 'sign_off.'.$role);
        if (($current && empty($current['automatic'])) || !empty($data['compliance_signs_by_hand'])) {
            return $productDevelopment;
        }

        $signOff = $this->fromArtworkOks($productDevelopment);
        if ($signOff == $current) {
            return $productDevelopment;
        }

        if ($signOff) {
            $data['sign_off'][$role] = $signOff;
        } else {
            unset($data['sign_off'][$role]);
        }
        $data = SignOffProductDevelopment::withArtworkLock($data);

        $productDevelopment->updateQuietly(['data' => $data]);

        if (!$signOff || !$current) {
            RecordProductDevelopmentActivity::record($productDevelopment, $signOff ? RecordProductDevelopmentActivity::SIGNED_OFF : RecordProductDevelopmentActivity::SIGN_OFF_WITHDRAWN, [], [
                'role'      => $role,
                'locked'    => !empty($data['artwork_locked_at']),
                'automatic' => true,
            ]);
        }

        return $productDevelopment;
    }

    /**
     * @return array{user_id: int, name: string, at: string, as_owner: bool, automatic: bool}|null
     */
    private function fromArtworkOks(ProductDevelopment $productDevelopment): ?array
    {
        if (!ProductDevelopmentArtworks::isAllApproved($productDevelopment)) {
            return null;
        }

        if ($productDevelopment->kind === ProductDevelopmentKindEnum::RECIPE
            && (!ProductDevelopmentRecipes::isEverySampleApproved($productDevelopment) || $this->hasRecipeChanged($productDevelopment))) {
            return null;
        }

        $artworks = $productDevelopment->artworks()
            ->whereIn('product_development_item_id', $productDevelopment->items()->pluck('id'))
            ->with(['section', 'item.tradeUnit', 'complianceOkBy'])
            ->get();

        if ($artworks->isEmpty() || $artworks->contains(fn (ProductDevelopmentArtwork $artwork) => !$this->isOkCurrent($productDevelopment, $artwork))) {
            return null;
        }

        $buyerSignedAt = SignOffProductDevelopment::signOffs($productDevelopment)[ProductDevelopmentMemberRoleEnum::BUYER->value]['at'] ?? null;
        if ($buyerSignedAt && $artworks->contains(fn (ProductDevelopmentArtwork $artwork) => $artwork->artwork_updated_at?->gt(Carbon::parse($buyerSignedAt)))) {
            return null;
        }

        $latest = $artworks->sortByDesc('compliance_ok_at')->first();

        return [
            'user_id'   => $latest->compliance_ok_by_id,
            'name'      => $latest->complianceOkBy->contact_name ?: $latest->complianceOkBy->username,
            'at'        => $latest->compliance_ok_at->toIso8601String(),
            'as_owner'  => false,
            'automatic' => true,
        ];
    }

    /**
     * Whether the recipe of any SKU, or of a blend made for it, is no longer the one of its approved trial run, as the
     * Formulation tab warns.
     */
    private function hasRecipeChanged(ProductDevelopment $productDevelopment): bool
    {
        return $productDevelopment->items()->with(['artefact', 'formulations.artefact', 'samples'])->get()->contains(function (ProductDevelopmentItem $item) {
            $final = ProductDevelopmentRecipes::finalOf($item->formulations, $item->samples);

            return ($final && $item->artefact && !GetProductDevelopmentFormulation::sameIngredients($final->recipe['ingredients'] ?? [], ProductDevelopmentRecipes::recipe($item->artefact)['ingredients']))
                || $item->formulations->contains(fn (ProductDevelopmentFormulation $formulation) => GetProductDevelopmentFormulation::hasBlendChanged($formulation, $item->samples));
        });
    }

    /**
     * Whether what Compliance gave its OK to is still what goes on sale. Only an artwork carrying the compliance
     * text depends on that text and on the formulation behind it.
     */
    private function isOkCurrent(ProductDevelopment $productDevelopment, ProductDevelopmentArtwork $artwork): bool
    {
        if (!$artwork->compliance_ok_at || !$artwork->complianceOkBy) {
            return false;
        }

        $item = $artwork->item;
        if (!ProductDevelopmentArtworks::isComplianceTextApproved($item)) {
            return false;
        }

        if (!$artwork->section->needs_compliance_text) {
            return true;
        }

        $lastTextChange = $item->checklistItems()->where('role', ProductDevelopmentMemberRoleEnum::COMPLIANCE->value)->max('completed_at');
        $lastTrialRun   = $item->samples()->where('status', ProductDevelopmentSampleStatusEnum::APPROVED->value)->max('reviewed_at');
        foreach (array_filter([$lastTextChange, $lastTrialRun]) as $changedAt) {
            if (Carbon::parse($changedAt)->gt($artwork->compliance_ok_at)) {
                return false;
            }
        }

        return $artwork->approved_label_hash === null
            || $artwork->approved_label_hash === ProductDevelopmentArtworks::labelHash($productDevelopment, $item);
    }
}
