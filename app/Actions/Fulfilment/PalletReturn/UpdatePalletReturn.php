<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Wed, 24 Jan 2024 16:14:16 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\PalletReturn;

use App\Actions\Helpers\Address\UpdateAddress;
use App\Actions\Inventory\PalletMovement\StorePalletsDispatched;
use App\Actions\OrgAction;
use App\Actions\Traits\WithActionUpdate;
use App\Actions\Traits\WithModelAddressActions;
use App\Enums\Fulfilment\PalletReturn\PalletReturnCourierEnum;
use App\Models\CRM\Customer;
use App\Models\Fulfilment\FulfilmentCustomer;
use App\Models\Fulfilment\PalletReturn;
use App\Models\Helpers\Address;
use App\Models\Helpers\Country;
use App\Notifications\Work\WorkNotifier;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;

class UpdatePalletReturn extends OrgAction
{
    use AsAction;
    use WithAttributes;
    use WithActionUpdate;
    use WithModelAddressActions;
    public const array RECIPIENT_FIELDS = ['company_name', 'contact_name', 'email', 'phone'];

    public Customer $customer;
    /**
     * @var true
     */
    private bool $action = false;
    /**
     * @var \App\Models\Fulfilment\PalletReturn
     */
    private PalletReturn $palletReturn;

    public function handle(PalletReturn $palletReturn, array $modelData): PalletReturn
    {
        if (Arr::exists($modelData, 'address')) {
            $addressData = Arr::get($modelData, 'address');
            $groupId     = $palletReturn->group_id;

            data_set($addressData, 'group_id', $groupId);
            if (Arr::exists($addressData, 'id')) {
                $countryCode = Country::find(Arr::get($addressData, 'country_id'))->code;
                data_set($addressData, 'country_code', $countryCode);
                $label = isset($addressData['label']) ? $addressData['label'] : null;
                unset($addressData['label']);
                unset($addressData['can_edit']);
                unset($addressData['can_delete']);
                $updatedAddress     = UpdateAddress::run(Address::find(Arr::get($addressData, 'id')), $addressData);
                $pivotData['label'] = $label;
                $palletReturn->fulfilmentCustomer->customer->addresses()->updateExistingPivot(
                    $updatedAddress->id,
                    $pivotData
                );
            } else {
                $this->addAddressToModelFromArray(
                    $palletReturn->fulfilmentCustomer->customer,
                    $addressData,
                    'delivery',
                    false,
                    'delivery_address_id'
                );
            }

            WorkNotifier::modified($palletReturn, 'address');
            Arr::forget($modelData, 'address');
        }

        if (Arr::exists($modelData, 'recipient')) {
            $modelData['data'] = self::withRecipient($palletReturn->data ?? [], Arr::pull($modelData, 'recipient') ?? []);
        }

        return $this->update($palletReturn, $modelData);

    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{company_name?: ?string, contact_name?: ?string, email?: ?string, phone?: ?string}  $recipient
     * @return array<string, mixed>
     */
    public static function withRecipient(array $data, array $recipient): array
    {
        $recipient = array_map(fn ($value) => is_string($value) ? trim($value) : $value, Arr::only($recipient, self::RECIPIENT_FIELDS));

        if (Arr::exists($recipient, 'contact_name')) {
            $names                     = preg_split('/\s+/u', (string) $recipient['contact_name'], 2);
            $recipient['first_name']   = $recipient['contact_name'] ? $names[0] : null;
            $recipient['last_name']    = $names[1] ?? null;
        }

        $data['destination'] = array_filter(
            array_merge(Arr::get($data, 'destination', []), $recipient),
            fn ($value) => $value !== null && $value !== ''
        );

        return $data;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function recipientRules(): array
    {
        return [
            'recipient'              => ['sometimes', 'array'],
            'recipient.company_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'recipient.contact_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'recipient.email'        => ['sometimes', 'nullable', 'email', 'max:255'],
            'recipient.phone'        => ['sometimes', 'nullable', 'string', 'max:50'],
        ];
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->action) {
            return true;
        }

        $warehouseId = $this->palletReturn->warehouse_id;

        return $request->user()->authTo([
            "fulfilment-shop.{$this->fulfilment->id}.edit",
            "fulfilment.$warehouseId.edit",
            "supervisor-incoming.$warehouseId",
            "supervisor-fulfilment.$warehouseId",
        ]);
    }

    public function rules(): array
    {
        return [
            'customer_reference'        => ['sometimes', 'nullable', 'string', Rule::unique('pallet_returns', 'customer_reference')
                ->where('fulfilment_customer_id', $this->palletReturn->fulfilment_customer_id)
                ->ignore($this->palletReturn->id)],
            'customer_notes'      => ['sometimes', 'nullable', 'string', 'max:5000'],
            'address'             => ['sometimes'],
            'delivery_address_id' => ['sometimes', Rule::exists('addresses', 'id')],
            'estimated_delivery_date'   => ['sometimes', 'date'],
            'reference'      => ['sometimes', 'string', 'max:255'],
            'public_notes'   => ['sometimes', 'nullable', 'string', 'max:4000'],
            'internal_notes' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'collection_notes' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'parcels' => ['sometimes', 'array', StorePalletsDispatched::parcelRule($this->organisation)],
            'picker_user_id' => ['sometimes', 'nullable', Rule::exists('users', 'id')],
            'packer_user_id' => ['sometimes', 'nullable', Rule::exists('users', 'id')],
            'customer_courier' => ['sometimes', 'nullable', Rule::enum(PalletReturnCourierEnum::class)],
            ...self::recipientRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function recipientAttributes(): array
    {
        return [
            'recipient.company_name' => __('company'),
            'recipient.contact_name' => __('contact name'),
            'recipient.email'        => __('email'),
            'recipient.phone'        => __('phone'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function getValidationAttributes(): array
    {
        return self::recipientAttributes();
    }

    public function asController(PalletReturn $palletReturn, ActionRequest $request): PalletReturn
    {
        $this->palletReturn = $palletReturn;
        $this->initialisationFromFulfilment($palletReturn->fulfilment, $request);

        return $this->handle($palletReturn, $this->validatedData);
    }

    public function action(PalletReturn $palletReturn, $modelData): PalletReturn
    {
        $this->action = true;
        $this->palletReturn = $palletReturn;
        $this->initialisationFromFulfilment($palletReturn->fulfilment, $modelData);

        return $this->handle($palletReturn, $this->validatedData);
    }

    // public function htmlResponse(PalletReturn $palletReturn, ActionRequest $request): Response
    // {
    //     $routeName = $request->route()->getName();

    //     return match ($routeName) {
    //         'grp.models.fulfilment-customer.pallet-return.store' => Inertia::location(route('grp.org.fulfilments.show.crm.customers.show.pallet_deliveries.show', [
    //             'organisation'           => $palletReturn->organisation->slug,
    //             'fulfilment'             => $palletReturn->fulfilment->slug,
    //             'fulfilmentCustomer'     => $palletReturn->fulfilmentCustomer->slug,
    //             'palletReturn'           => $palletReturn->slug
    //         ])),
    //         default => Inertia::location(route('retina.fulfilment.storage.pallet_returns.show', [
    //             'palletReturn'         => $palletReturn->slug
    //         ]))
    //     };
    // }

    public string $commandSignature = 'pallet-deliveries:update {pallet-delivery}';

    public function asCommand(Command $command): int
    {
        $this->asAction = true;

        try {
            /** @var PalletReturn $palletReturn */
            $palletReturn = PalletReturn::where('slug', $command->argument('pallet-return'))->firstOrFail();
        } catch (Exception $e) {
            $command->error($e->getMessage());

            return 1;
        }

        try {
            $this->initialisationFromFulfilment($palletReturn->fulfilment, []);
        } catch (Exception $e) {
            $command->error($e->getMessage());

            return 1;
        }

        $palletReturn = $this->handle($palletReturn, modelData: $this->validatedData);

        $command->info("Pallet return $palletReturn->reference updated successfully 🎉");

        return 0;
    }
}
