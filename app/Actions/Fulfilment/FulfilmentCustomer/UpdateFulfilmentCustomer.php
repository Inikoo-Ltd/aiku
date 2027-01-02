<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 26 Feb 2024 21:27:03 Central Standard Time, Mexico City, Mexico
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\FulfilmentCustomer;

use App\Actions\CRM\Customer\CompanyIdLabels;
use App\Actions\CRM\Customer\UpdateCustomer;
use App\Models\Helpers\Country;
use App\Actions\Fulfilment\Fulfilment\Hydrators\FulfilmentHydrateCustomers;
use App\Actions\Helpers\Address\UpdateAddress;
use App\Actions\OrgAction;
use App\Actions\Traits\WithActionUpdate;
use App\Actions\Traits\WithModelAddressActions;
use App\Actions\Traits\WithPrepareTaxNumberValidation;
use App\Enums\Fulfilment\FulfilmentCustomer\FulfilmentCustomerStatusEnum;
use App\Models\Fulfilment\Fulfilment;
use App\Models\Fulfilment\FulfilmentCustomer;
use App\Models\Catalogue\Shop;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;
use OwenIt\Auditing\Events\AuditCustom;

class UpdateFulfilmentCustomer extends OrgAction
{
    use WithActionUpdate;
    use WithModelAddressActions;
    use WithPrepareTaxNumberValidation;
    private ?FulfilmentCustomer $fulfilmentCustomer = null;

    public function handle(FulfilmentCustomer $fulfilmentCustomer, array $modelData): FulfilmentCustomer
    {
        $customerData       = Arr::only($modelData, ['contact_name', 'company_name', 'email', 'phone', 'tax_number', 'identity_document_number', 'is_credit_customer', 'accounting_reference']);
        $contactAddressData = Arr::get($modelData, 'address');
        UpdateCustomer::run($fulfilmentCustomer->customer, $customerData);
        Arr::forget($modelData, ['contact_name', 'company_name', 'email', 'phone', 'address', 'tax_number', 'identity_document_number', 'is_credit_customer', 'accounting_reference']);

        $oldData = [
            'pallets_storage' => $fulfilmentCustomer->pallets_storage,
            'items_storage'   => $fulfilmentCustomer->items_storage,
            'dropshipping'    => $fulfilmentCustomer->dropshipping,
            'space_rental'    => $fulfilmentCustomer->space_rental
        ];

        if (!blank($contactAddressData)) {
            if ($fulfilmentCustomer->customer->address) {
                UpdateAddress::run($fulfilmentCustomer->customer->address, $contactAddressData);
            } else {
                $this->addAddressToModelFromArray(
                    model: $fulfilmentCustomer->customer,
                    addressData: $contactAddressData,
                    scope: 'billing',
                    updateLocation: false,
                    canShip: true
                );
            }
            CompanyIdLabels::fillNationalNumber($fulfilmentCustomer->customer->refresh());
        }

        foreach (['pick_notice_senders' => 'pick_notice', 'order_email_senders' => 'order_email'] as $field => $setting) {
            if (Arr::exists($modelData, $field)) {
                data_set($modelData, "data.$setting.senders", self::senders($modelData[$field]));
                data_forget($modelData, $field);
            }
        }

        $modelData = $this->withClickAndDropAccount($fulfilmentCustomer, $modelData);

        if (Arr::exists($modelData, 'courier_label_name')) {
            data_set($modelData, 'data.courier_label_name', trim((string) $modelData['courier_label_name']) ?: null);
            data_forget($modelData, 'courier_label_name');
        }

        if (Arr::exists($modelData, 'courier_email')) {
            data_set($modelData, 'data.courier_email', $modelData['courier_email'] ?: null);
            data_forget($modelData, 'courier_email');
        }

        if (Arr::exists($modelData, 'usual_parcel_size')) {
            preg_match_all('/\d+/', (string) $modelData['usual_parcel_size'], $sides);
            data_set($modelData, 'data.usual_parcel_dimensions', array_map('intval', $sides[0]) ?: null);
            data_forget($modelData, 'usual_parcel_size');
        }

        foreach ($modelData as $key => $value) {
            data_set(
                $modelData,
                match ($key) {
                    'product' => 'data.product',
                    'shipments_per_week' => 'data.shipments_per_week',
                    'size_and_weight' => 'data.size_and_weight',
                    default => $key
                },
                $value
            );
        }
        data_forget($modelData, 'product');
        data_forget($modelData, 'shipments_per_week');
        data_forget($modelData, 'size_and_weight');

        if ($fulfilmentCustomer->number_pallets > 0 && Arr::exists($modelData, 'pallets_storage')) {
            throw ValidationException::withMessages(['message' => __("You can't unselect because you already have pallets.")]);
        }

        if ($fulfilmentCustomer->number_spaces > 0 && Arr::exists($modelData, 'space_rental')) {
            throw ValidationException::withMessages(['message' => __("You can't unselect because you already have spaces.")]);
        }

        if ($fulfilmentCustomer->customer->shopifyUser && Arr::exists($modelData, 'dropshipping')) {
            throw ValidationException::withMessages(['message' => __("You can't unselect because you already have platform accounts.")]);
        }


        $fulfilmentCustomer = $this->update($fulfilmentCustomer, $modelData, ['data']);

        $attributes = ['pallets_storage', 'items_storage', 'dropshipping', 'space_rental'];
        if (collect($attributes)->contains(fn ($attr) => $fulfilmentCustomer->wasChanged($attr))) {
            $fulfilmentCustomer->customer->auditEvent    = 'update';
            $fulfilmentCustomer->customer->isCustomEvent = true;

            $newData = [
                'pallets_storage' => $fulfilmentCustomer->pallets_storage,
                'items_storage'   => $fulfilmentCustomer->items_storage,
                'dropshipping'    => $fulfilmentCustomer->dropshipping,
                'space_rental'    => $fulfilmentCustomer->space_rental
            ];


            $fulfilmentCustomer->customer->auditCustomOld = $oldData;
            $fulfilmentCustomer->customer->auditCustomNew = $newData;
            Event::dispatch(new AuditCustom($fulfilmentCustomer->customer));
        }


        FulfilmentHydrateCustomers::dispatch($fulfilmentCustomer->fulfilment);

        return $fulfilmentCustomer;
    }

    /**
     * HELP-5054: the customer's own Click & Drop account. The edit page saves one field at a time, so each is stored on its
     * own and the account is used only once both a service code and a key are saved. The key goes to its own encrypted
     * column and is only replaced when a new one is typed; emptying the service code switches the account off and
     * forgets the key.
     */
    private function withClickAndDropAccount(FulfilmentCustomer $fulfilmentCustomer, array $modelData): array
    {
        $fields = ['click_and_drop_api_key', 'click_and_drop_service_code', 'click_and_drop_shipping_account_name'];
        if (!Arr::hasAny($modelData, $fields)) {
            return $modelData;
        }

        if (Arr::exists($modelData, 'click_and_drop_service_code')) {
            $serviceCode = strtoupper(trim((string) $modelData['click_and_drop_service_code']));
            data_set($modelData, 'data.click_and_drop.service_code', $serviceCode ?: null);
            if ($serviceCode === '') {
                $modelData['click_and_drop_key_column'] = null;
            }
        }

        if (Arr::exists($modelData, 'click_and_drop_shipping_account_name')) {
            data_set($modelData, 'data.click_and_drop.shipping_account_name', trim((string) $modelData['click_and_drop_shipping_account_name']) ?: null);
        }

        if (filled(Arr::get($modelData, 'click_and_drop_api_key'))) {
            $modelData['click_and_drop_key_column'] = trim($modelData['click_and_drop_api_key']);
        }

        Arr::forget($modelData, $fields);

        if (Arr::exists($modelData, 'click_and_drop_key_column')) {
            $modelData['click_and_drop_api_key'] = Arr::pull($modelData, 'click_and_drop_key_column');
        }

        return $modelData;
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $request->user()->authTo("fulfilment-shop.{$this->fulfilment->id}.edit");
    }

    public function prepareForValidation(): void
    {
        if ($this->has('courier_email')) {
            $this->set('courier_email', strtolower(trim((string) $this->get('courier_email'))) ?: null);
        }
    }

    public function rules(): array
    {
        return [
            'contact_name'             => ['sometimes', 'nullable', 'string'],
            'company_name'             => ['sometimes', 'nullable', 'string'],
            'email'                    => ['sometimes', 'nullable', 'string', 'email:rfc,filter', Rule::unique('customers')->where('shop_id', $this->shop->id)],
            'phone'                    => ['sometimes', 'nullable', 'string'],
            'pallets_storage'          => ['sometimes', 'boolean'],
            'items_storage'            => ['sometimes', 'boolean'],
            'dropshipping'             => ['sometimes', 'boolean'],
            'space_rental'             => ['sometimes', 'boolean'],
            'address'                  => ['sometimes'],
            'product'                  => ['sometimes', 'required', 'string'],
            'shipments_per_week'       => ['sometimes', 'required', 'string'],
            'size_and_weight'          => ['sometimes', 'required', 'string'],
            'status'                   => [
                'sometimes',
                Rule::enum(FulfilmentCustomerStatusEnum::class)
            ],
            'tax_number'               => ['sometimes', 'nullable', 'array', CompanyIdLabels::spanishVatNumberRule(fn () => Country::find($this->get('address.country_id'))?->code ?? $this->fulfilmentCustomer?->customer?->address?->country_code, $this->fulfilmentCustomer?->customer?->taxNumber?->number)],
            'identity_document_number' => ['sometimes', 'nullable', 'string', CompanyIdLabels::nationalNumberRule(fn () => Country::find($this->get('address.country_id'))?->code ?? $this->fulfilmentCustomer?->customer?->address?->country_code, $this->fulfilmentCustomer?->customer?->shop, $this->fulfilmentCustomer?->customer?->identity_document_number)],
            'is_credit_customer'       => ['sometimes', 'boolean'],
            'accounting_reference'     => ['sometimes', 'nullable', 'string', 'max:255'],
            'pick_notice_senders'      => ['sometimes', 'nullable', 'string', 'max:1000'],
            'order_email_senders'      => ['sometimes', 'nullable', 'string', 'max:1000'],
            'click_and_drop_api_key'               => ['sometimes', 'nullable', 'string', 'max:255'],
            'click_and_drop_service_code'          => ['sometimes', 'nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9]+$/'],
            'click_and_drop_shipping_account_name' => ['sometimes', 'nullable', 'string', 'max:50'],
            'courier_label_name'                   => ['sometimes', 'nullable', 'string', 'max:15', 'regex:/^\s*[A-Za-z]{3,}\s*$/'],
            'courier_email'                        => ['sometimes', 'nullable', 'email', 'max:255'],
            'usual_parcel_size'                    => ['sometimes', 'nullable', 'string', 'regex:/^\s*[1-9][0-9]{0,2}(\s*[x×]\s*[1-9][0-9]{0,2}){2}\s*(cm)?\s*$/iu'],
        ];
    }

    public function getValidationMessages(): array
    {
        return [
            'courier_label_name.regex' => __('One word of at least three letters, without spaces or numbers.'),
            'usual_parcel_size.regex'  => __('Length, width and height in whole cm, e.g. 20 x 20 x 20.'),
        ];
    }

    public function afterValidator(Validator $validator): void
    {
        foreach (['pick_notice_senders', 'order_email_senders'] as $field) {
            foreach (self::senders($this->get($field)) as $sender) {
                if (! filter_var($sender, FILTER_VALIDATE_EMAIL)) {
                    $validator->errors()->add($field, __(':sender is not an email address', ['sender' => $sender]));
                }
            }
        }
    }

    /**
     * HELP-5051: the addresses whose pick notices or order emails become orders, typed comma separated; none switches it off.
     *
     * @return array<int, string>
     */
    public static function senders(?string $value): array
    {
        return array_values(array_unique(array_filter(array_map(fn (string $sender) => strtolower(trim($sender)), preg_split('/[\s,;]+/', (string) $value)))));
    }


    public function asController(
        Shop $shop,
        Fulfilment $fulfilment,
        FulfilmentCustomer $fulfilmentCustomer,
        ActionRequest $request
    ): FulfilmentCustomer {
        $this->fulfilmentCustomer = $fulfilmentCustomer;
        $this->initialisationFromFulfilment($fulfilmentCustomer->fulfilment, $request);

        return $this->handle($fulfilmentCustomer, $this->validatedData);
    }

    public function action(FulfilmentCustomer $fulfilmentCustomer, array $modelData): FulfilmentCustomer
    {
        $this->asAction = true;
        $this->fulfilmentCustomer = $fulfilmentCustomer;
        $this->initialisationFromFulfilment($fulfilmentCustomer->fulfilment, $modelData);

        return $this->handle($fulfilmentCustomer, $this->validatedData);
    }


}
