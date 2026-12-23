<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 22 Dec 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Goods\ProductDevelopment\Costing;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithProductDevelopmentAuthorisation;
use App\Models\Goods\ProductDevelopment;
use App\Models\Goods\ProductDevelopmentItem;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

/**
 * What the person responsible for costing enters on the Costing tab, on one SKU or several at once (HELP-5382): the
 * labour of making one piece, the margin, an RRP set by hand, and temporary unit costs for materials Aiku has no cost
 * for yet. A null takes the value off again. Locked while the costing is approved. The history is brought up to date
 * before the change too, so what moved on its own is not written down under the name of whoever enters something.
 */
class UpdateProductDevelopmentCosting extends OrgAction
{
    use WithProductDevelopmentAuthorisation;

    private ProductDevelopment $productDevelopment;

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $this->canViewProductDevelopment($request->user(), $this->productDevelopment)
            && $this->productDevelopmentAccess()->canManageCosting($request->user(), $this->productDevelopment);
    }

    public function handle(ProductDevelopment $productDevelopment, User $user, array $modelData): ProductDevelopment
    {
        SyncProductDevelopmentCosting::run($productDevelopment);

        DB::transaction(function () use ($productDevelopment, $modelData) {
            $productDevelopment->items()->whereIn('id', $modelData['item_ids'])->lockForUpdate()->get()
                ->each(function (ProductDevelopmentItem $item) use ($modelData) {
                    $costing = [...$item->costing, ...Arr::only($modelData, ['labour', 'margin', 'rrp'])];
                    if (isset($modelData['estimate'])) {
                        $costing['estimates'][$modelData['estimate']['key']] = $modelData['estimate']['unit_cost'];
                        $costing['estimates'] = array_filter($costing['estimates'], fn ($unitCost) => $unitCost !== null);
                    }
                    $item->update(['costing' => array_filter($costing, fn ($value) => $value !== null && $value !== [])]);
                });
        });

        SyncProductDevelopmentCosting::run($productDevelopment, $user->id);

        return $productDevelopment;
    }

    public function rules(): array
    {
        return [
            'item_ids'           => ['required', 'array', 'min:1'],
            'item_ids.*'         => ['integer', Rule::exists('product_development_items', 'id')->where('product_development_id', $this->productDevelopment->id)],
            'labour'             => ['sometimes', 'nullable', 'array:amount,minutes,hourly_rate,note,is_estimate'],
            'labour.amount'      => ['nullable', 'numeric', 'gt:0', 'max:99999'],
            'labour.minutes'     => ['nullable', 'required_with:labour.hourly_rate', 'numeric', 'gt:0', 'max:9999'],
            'labour.hourly_rate' => ['nullable', 'required_with:labour.minutes', 'numeric', 'gt:0', 'max:9999'],
            'labour.note'        => ['nullable', 'string', 'max:255'],
            'labour.is_estimate' => ['nullable', 'boolean'],
            'margin'             => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99'],
            'rrp'                => ['sometimes', 'nullable', 'array:amount,note'],
            'rrp.amount'         => ['required_with:rrp', 'numeric', 'gt:0', 'max:999999'],
            'rrp.note'           => ['required_with:rrp', 'string', 'max:255'],
            'estimate'           => ['sometimes', 'array:key,unit_cost'],
            'estimate.key'       => ['required_with:estimate', 'string', 'regex:/^('.CalculateProductDevelopmentCosting::INGREDIENTS_KEY.'|(rm|tu|section):\d+)$/'],
            'estimate.unit_cost' => ['nullable', 'numeric', 'gt:0', 'max:99999'],
        ];
    }

    public function getValidationMessages(): array
    {
        return [
            'labour.minutes.required_with'     => __('Enter the minutes per unit'),
            'labour.hourly_rate.required_with' => __('Enter the hourly rate'),
            'rrp.amount.required_with'         => __('Enter the RRP'),
            'rrp.note.required_with'           => __('Say why the RRP is set by hand'),
        ];
    }

    public function afterValidator(Validator $validator): void
    {
        if (!SyncProductDevelopmentCosting::isFor($this->productDevelopment)) {
            $validator->errors()->add('item_ids', __('Only an in-house development that is still open can be costed'));
        } elseif (ApproveProductDevelopmentCosting::isApproved($this->productDevelopment)) {
            $validator->errors()->add('item_ids', __('The costing is approved. Reopen it to change it'));
        } elseif ($this->get('labour') !== null && !$this->has('labour.amount') && !$this->has('labour.minutes')) {
            $validator->errors()->add('labour.amount', __('Enter the labour per unit, or the minutes and hourly rate'));
        }
    }

    public function asController(ProductDevelopment $productDevelopment, ActionRequest $request): ProductDevelopment
    {
        $this->productDevelopment = $productDevelopment;
        $this->initialisationFromGroup($productDevelopment->group, $request);

        return $this->handle($productDevelopment, $request->user(), $this->validatedData);
    }

    public function action(ProductDevelopment $productDevelopment, User $user, array $modelData): ProductDevelopment
    {
        $this->asAction           = true;
        $this->productDevelopment = $productDevelopment;
        $this->initialisationFromGroup($productDevelopment->group, $modelData);

        return $this->handle($productDevelopment, $user, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }

    /**
     * @return array{id: int}
     */
    public function jsonResponse(ProductDevelopment $productDevelopment): array
    {
        return ['id' => $productDevelopment->id];
    }
}
