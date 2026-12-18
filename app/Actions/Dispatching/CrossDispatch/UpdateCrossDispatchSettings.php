<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 20 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\CrossDispatch;

use App\Actions\Catalogue\Product\Hydrators\HydrateProductsStockFromOtherWarehouses;
use App\Actions\Dispatching\CrossDispatch\UI\IndexCrossDispatchSettings;
use App\Actions\OrgAction;
use App\Actions\Traits\WithActionUpdate;
use App\Models\Procurement\OrgPartner;
use App\Models\SysAdmin\Organisation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

class UpdateCrossDispatchSettings extends OrgAction
{
    use WithActionUpdate;

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $request->user()->authTo([
            'organisations.edit',
            'org-admin.'.$this->organisation->id,
        ]);
    }

    /**
     * Each side's flag: `enabled` is the acting organisation's, whichever side of the pair it is. Only code switches it,
     * never the screen (INI-484): admins ask for it with RequestCrossDispatchSwitch and the engineers do it. The same goes
     * for the customs border, wholesale orders (HELP-5173) and the tax.
     *
     * @throws \Throwable
     */
    public function handle(OrgPartner $orgPartner, Organisation $actingOrganisation, array $modelData): OrgPartner
    {
        abort_unless(IndexCrossDispatchSettings::directionsQuery($actingOrganisation)->whereKey($orgPartner->id)->exists(), 404);

        return DB::transaction(function () use ($orgPartner, $actingOrganisation, $modelData) {
            $orgPartner = OrgPartner::lockForUpdate()->findOrFail($orgPartner->id);

            if (array_key_exists('enabled', $modelData)) {
                $ownFlag             = $actingOrganisation->id === $orgPartner->organisation_id ? 'enabled_by_origin' : 'enabled_by_dispatcher';
                $modelData[$ownFlag] = (bool) $modelData['enabled'];
                unset($modelData['enabled']);
            }

            if (array_key_exists('invoice_automatically', $modelData)) {
                if ($actingOrganisation->id !== $orgPartner->partner_id) {
                    throw ValidationException::withMessages(['invoice_automatically' => __('Only the company that ships the orders chooses whether its invoices go out by themselves.')]);
                }
                $modelData['invoice_automatically'] = (bool) $modelData['invoice_automatically'];
            }

            if (array_key_exists('dispatch_fee_per_parcel', $modelData)) {
                $modelData['dispatch_fee_per_parcel'] = (float) $modelData['dispatch_fee_per_parcel'];
            }

            $current = $orgPartner->crossDispatchSettings();
            $changes = array_filter(
                $modelData,
                fn ($value, $key) => is_null($value) !== is_null($current[$key]) || $value != $current[$key],
                ARRAY_FILTER_USE_BOTH
            );

            if (!$changes) {
                return $orgPartner;
            }

            $orgPartner = $this->update($orgPartner, ['data' => ['cross_dispatch' => $changes]], ['data']);

            if (array_intersect_key($changes, array_flip(['enabled_by_origin', 'enabled_by_dispatcher', 'allow_customs_crossing', 'allow_wholesale']))) {
                DB::afterCommit(fn () => HydrateProductsStockFromOtherWarehouses::dispatchForShopsListing($orgPartner->organisation_id, $orgPartner->partner_id));
            }

            return $orgPartner;
        });
    }

    public function rules(): array
    {
        $options = OrgPartner::CROSS_DISPATCH_OPTIONS;

        return [
            'enabled'                 => $this->asAction ? ['sometimes', 'boolean'] : ['missing'],
            'goods_price_basis'       => ['sometimes', Rule::in($options['goods_price_basis'])],
            'dispatch_fee_per_parcel' => ['sometimes', 'numeric', 'min:0', 'max:9999'],
            'shipping_pass_through'   => ['sometimes', Rule::in($options['shipping_pass_through'])],
            'settlement_period'       => ['sometimes', Rule::in($options['settlement_period'])],
            'allow_customs_crossing'  => $this->asAction ? ['sometimes', 'boolean'] : ['missing'],
            'allow_wholesale'         => $this->asAction ? ['sometimes', 'boolean'] : ['missing'],
            'minimum_stock'           => $this->asAction ? ['sometimes', 'integer', 'min:0'] : ['missing'],
            'max_shipping_percentage' => $this->asAction ? ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'] : ['missing'],
            'min_profit_percentage'   => $this->asAction ? ['sometimes', 'numeric', 'min:0', 'max:100'] : ['missing'],
            'wholesale_routing'       => $this->asAction ? ['sometimes', Rule::in($options['wholesale_routing'])] : ['missing'],
            'pick_time_routing'       => $this->asAction ? ['sometimes', 'boolean'] : ['missing'],
            'tax_treatment'           => $this->asAction ? ['sometimes', Rule::in($options['tax_treatment'])] : ['missing'],
            'invoice_automatically'   => ['sometimes', 'boolean'],
        ];
    }

    public function asController(Organisation $organisation, OrgPartner $orgPartner, ActionRequest $request): OrgPartner
    {
        $this->initialisation($organisation, $request);

        return $this->handle($orgPartner, $organisation, $this->validatedData);
    }

    public function action(OrgPartner $orgPartner, Organisation $actingOrganisation, array $modelData): OrgPartner
    {
        $this->asAction = true;
        $this->initialisation($actingOrganisation, $modelData);

        return $this->handle($orgPartner, $actingOrganisation, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
