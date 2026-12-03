<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 23 Feb 2023 16:47:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\DeliveryNote;

use Closure;
use App\Actions\Inventory\PalletMovement\StorePalletsDispatched;
use App\Actions\Audits\DispatchedCustomAudit;
use App\Actions\Catalogue\Shop\Hydrators\HasDeliveryNoteHydrators;
use App\Actions\Catalogue\Shop\Hydrators\ShopHydrateDeliveryNotes;
use App\Actions\CRM\Customer\Hydrators\CustomerHydrateDeliveryNotes;
use App\Actions\Dispatching\DeliveryNote\Hydrators\DeliveryNoteHydratePacker;
use App\Actions\Dispatching\DeliveryNote\Hydrators\DeliveryNoteHydratePicker;
use App\Actions\Dispatching\DeliveryNote\Hydrators\DeliveryNoteHydrateShipments;
use App\Actions\OrgAction;
use App\Actions\SysAdmin\Group\Hydrators\GroupHydrateDeliveryNotes;
use App\Actions\SysAdmin\Organisation\Hydrators\OrganisationHydrateDeliveryNotes;
use App\Actions\Traits\Rules\WithNoStrictRules;
use App\Actions\Traits\WithActionUpdate;
use App\Actions\Traits\WithFixedAddressActions;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum;
use App\Http\Resources\Dispatching\DeliveryNoteResource;
use App\Models\Dispatching\DeliveryNote;
use App\Models\SysAdmin\User;
use App\Rules\IUnique;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\Exists;
use Lorisleiva\Actions\ActionRequest;

class UpdateDeliveryNote extends OrgAction
{
    use WithDeliveryNoteWorkAuthorisation {
        authorize as authorizeWarehouseWork;
    }
    use WithActionUpdate;
    use WithFixedAddressActions;
    use WithNoStrictRules;
    use HasDeliveryNoteHydrators;

    private DeliveryNote $deliveryNote;

    public function handle(DeliveryNote $deliveryNote, array $modelData): DeliveryNote
    {
        $oldState           = $deliveryNote->state;
        $oldPickerUserId    = $deliveryNote->picker_user_id;
        $oldPackerUserId    = $deliveryNote->packer_user_id;

        if (Arr::get($modelData, 'collection_address_id') && $deliveryNote->shop->collection_address_id) {
            $modelData['collection_address_id'] = $deliveryNote->shop->collection_address_id;
        }

        $deliveryNote       = $this->update($deliveryNote, $modelData, ['data']);
        $changes            = Arr::except($deliveryNote->getChanges(), ['updated_at', 'last_fetched_at']);

        $deliveryNote->refresh();

        if (count($changes) > 0) {

            if (Arr::has($changes, 'type')) {
                GroupHydrateDeliveryNotes::dispatch($deliveryNote->group_id, DeliveryNoteTypeEnum::ORDER)->delay(60);
                GroupHydrateDeliveryNotes::dispatch($deliveryNote->group_id, DeliveryNoteTypeEnum::REPLACEMENT)->delay(60);
                OrganisationHydrateDeliveryNotes::dispatch($deliveryNote->organisation_id, DeliveryNoteTypeEnum::ORDER)->delay($this->hydratorsDelay);
                OrganisationHydrateDeliveryNotes::dispatch($deliveryNote->organisation_id, DeliveryNoteTypeEnum::REPLACEMENT)->delay($this->hydratorsDelay);
                ShopHydrateDeliveryNotes::dispatch($deliveryNote->shop_id, DeliveryNoteTypeEnum::ORDER)->delay($this->hydratorsDelay);
                ShopHydrateDeliveryNotes::dispatch($deliveryNote->shop_id, DeliveryNoteTypeEnum::REPLACEMENT)->delay($this->hydratorsDelay);
                CustomerHydrateDeliveryNotes::dispatch($deliveryNote->customer_id, DeliveryNoteTypeEnum::ORDER)->delay($this->hydratorsDelay);
                CustomerHydrateDeliveryNotes::dispatch($deliveryNote->customer_id, DeliveryNoteTypeEnum::REPLACEMENT)->delay($this->hydratorsDelay);
            }

            if (Arr::has($changes, 'picker_user_id')) {
                DispatchedCustomAudit::run(
                    auditableModel      : $deliveryNote,
                    relationModelClass  : User::class,
                    oldId               : $oldPickerUserId,
                    newId               : $deliveryNote->picker_user_id,
                    attributes          : ['contact_name'],
                    logKey              : 'picker_name'
                );
                DeliveryNoteHydratePicker::dispatch($deliveryNote->id);
            }

            if (Arr::has($changes, 'packer_user_id')) {
                DispatchedCustomAudit::run(
                    auditableModel      : $deliveryNote,
                    relationModelClass  : User::class,
                    oldId               : $oldPackerUserId,
                    newId               : $deliveryNote->packer_user_id,
                    attributes          : ['contact_name'],
                    logKey              : 'packer_name'
                );
                DeliveryNoteHydratePacker::dispatch($deliveryNote->id);
            }

            if (Arr::has($changes, 'collection_address_id')) {
                DeliveryNoteHydrateShipments::run($deliveryNote->id);
            }

            if (Arr::has($changes, 'state')) {
                $this->deliveryNoteHandlingHydrators($deliveryNote, $oldState);
                $this->deliveryNoteHandlingHydrators($deliveryNote, $deliveryNote->state);

                if ($deliveryNote->state === DeliveryNoteStateEnum::DISPATCHED) {
                    $this->intrastatHydrators($deliveryNote);
                }
            }

            $changedNotes = Arr::only($changes, ['customer_notes', 'public_notes', 'private_warehouse_note', 'shipping_notes']);
            if ($changedNotes) {
                $deliveryNote->orders()->first()?->update($changedNotes);
            }
        }

        return $deliveryNote;
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->authorizeWarehouseWork($request)) {
            return true;
        }

        $deliveryNote = $request->route('deliveryNote');

        return $deliveryNote instanceof DeliveryNote
            && $request->all() !== []
            && $request->except(DeliveryNote::STAFF_NOTE_FIELDS) === []
            && $deliveryNote->canBeNotedBy($request->user());
    }

    public function rules(): array
    {
        $rules = [
            'reference'               => [
                'sometimes',
                'string',
                'max:64',
                new IUnique(
                    table: 'delivery_notes',
                    extraConditions: [
                        ['column' => 'organisation_id', 'value' => $this->organisation->id],
                        ['column' => 'id', 'value' => $this->deliveryNote->id, 'operator' => '!=']
                    ]
                ),
            ],
            'state'                   => ['sometimes', 'required', new Enum(DeliveryNoteStateEnum::class)],
            'email'                   => ['sometimes', 'nullable', 'string', $this->strict ? 'email' : 'string'],
            'phone'                   => ['sometimes', 'nullable', 'string'],
            'company_name'            => ['sometimes', 'nullable', 'string', 'max:255'],
            'contact_name'            => ['sometimes', 'nullable', 'string', 'max:255'],
            'date'                    => ['sometimes', 'date'],
            'picker_id'               => ['sometimes', 'nullable', 'integer', Rule::exists('employees', 'id')->where('organisation_id', $this->organisation->id)],
            'packer_id'               => ['sometimes', 'nullable', 'integer', Rule::exists('employees', 'id')->where('organisation_id', $this->organisation->id)],
            'picker_user_id'          => ['sometimes', 'nullable', 'integer', $this->staffUserRule()],
            'packer_user_id'          => ['sometimes', 'nullable', 'integer', $this->staffUserRule()],
            'collection_address_id'   => ['sometimes', 'nullable', Rule::exists('addresses', 'id')],
            'parcels'                 => [
                'sometimes',
                'array',
                function (string $attribute, mixed $parcels, Closure $fail) {
                    foreach ($parcels as $parcel) {
                        $boxes = data_get($parcel, 'boxes');
                        if ($boxes !== null && filter_var($boxes, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                            $fail(__('The number of boxes on a parcel must be a whole number, at least 1.'));
                        }
                    }
                },
                StorePalletsDispatched::parcelRule($this->organisation),
            ],
            'customer_notes'          => ['sometimes', 'nullable', 'string', 'max:4000'],
            'public_notes'            => ['sometimes', 'nullable', 'string', 'max:4000'],
            'internal_notes'          => ['sometimes', 'nullable', 'string', 'max:4000'],
            'private_warehouse_note'  => ['sometimes', 'nullable', 'string', 'max:4000'],
            'shipping_notes'          => ['sometimes', 'nullable', 'string', 'max:4000'],
            'dispatched_at'           => ['sometimes', 'nullable', 'date'],
            'finalised_at'            => ['sometimes', 'nullable', 'date'],
            'shipping_zone_schema_id' => ['sometimes', 'nullable'],
            'shipping_zone_id'        => ['sometimes', 'nullable'],
            'is_shipping_by_external' => ['sometimes', 'boolean'],
            'is_returned'             => ['sometimes', 'boolean'],
        ];

        if (!$this->strict) {
            $rules              = $this->noStrictUpdateRules($rules);
            $rules['reference'] = ['sometimes', 'string', 'max:255'];
        }

        return $rules;
    }

    /**
     * A picker or packer chosen by a person must be an active user of the group; an internal caller
     * may still record who did the work after that user was deactivated.
     */
    private function staffUserRule(): Exists
    {
        $rule = Rule::exists('users', 'id')->where('group_id', $this->group->id);

        return $this->asAction ? $rule : $rule->where('status', true);
    }

    public function action(DeliveryNote $deliveryNote, array $modelData, int $hydratorsDelay = 0, bool $strict = true, bool $audit = true): DeliveryNote
    {
        $this->strict = $strict;
        if (!$audit) {
            DeliveryNote::disableAuditing();
        }
        $this->asAction       = true;
        $this->hydratorsDelay = $hydratorsDelay;
        $this->deliveryNote   = $deliveryNote;

        $this->initialisationFromDeliveryNote($deliveryNote, $modelData);

        return $this->handle($deliveryNote, $this->validatedData);
    }

    public function jsonResponse(DeliveryNote $deliveryNote): DeliveryNoteResource
    {
        return new DeliveryNoteResource($deliveryNote);
    }

    public function asController(DeliveryNote $deliveryNote, ActionRequest $request, int $hydratorsDelay = 0): DeliveryNote
    {
        $this->deliveryNote   = $deliveryNote;
        $this->hydratorsDelay = $hydratorsDelay;
        $this->initialisationFromDeliveryNote($deliveryNote, $request);

        return $this->handle($deliveryNote, $this->validatedData);
    }
}
