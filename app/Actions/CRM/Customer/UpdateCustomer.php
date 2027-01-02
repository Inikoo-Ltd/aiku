<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 20 Jun 2023 20:32:25 Malaysia Time, Pantai Lembeng, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\Customer;

use App\Models\Helpers\Country;
use Closure;
use App\Actions\Accounting\EInvoice\BuildUblInvoice;
use App\Actions\Accounting\EInvoice\VerifyCustomerDic;
use App\Actions\Catalogue\Shop\Hydrators\ShopHydrateCustomersDashboard;
use App\Actions\CRM\Customer\Hydrators\CustomerHydrateIsStaff;
use App\Actions\Catalogue\Shop\Hydrators\ShopHydrateCustomers;
use App\Actions\Catalogue\Shop\RedoShopTimeSeries;
use App\Actions\Dropshipping\Platform\RedoPlatformTimeSeries;
use App\Actions\Masters\MasterShop\RedoMasterShopTimeSeries;
use App\Actions\SysAdmin\Organisation\RedoOrganisationTimeSeries;
use App\Actions\CRM\CustomerComms\UpdateCustomerComms;
use App\Actions\Helpers\Address\UpdateAddress;
use App\Actions\Helpers\Tag\AttachTagsToModel;
use App\Actions\Helpers\TaxCategory\GetTaxCategory;
use App\Actions\Helpers\TaxNumber\DeleteTaxNumber;
use App\Actions\Helpers\TaxNumber\StoreTaxNumber;
use App\Actions\Helpers\TaxNumber\Traits\WithValidateTaxNumberCustomAudit;
use App\Actions\Helpers\TaxNumber\UpdateTaxNumber;
use App\Actions\Ordering\Order\CalculateOrderDiscounts;
use App\Actions\Ordering\Order\CalculateOrderTotalAmounts;
use App\Actions\Ordering\Order\ResetOrderTaxCategory;
use App\Actions\Ordering\Order\UpdateOrderBillingAddress;
use App\Actions\Ordering\Order\UpdateOrderDeliveryAddress;
use App\Actions\OrgAction;
use App\Actions\SysAdmin\Group\Hydrators\GroupHydrateCustomers;
use App\Actions\SysAdmin\Organisation\Hydrators\OrganisationHydrateCustomers;
use App\Actions\Traits\Authorisations\WithCRMEditAuthorisation;
use App\Actions\Traits\Rules\WithNoStrictRules;
use App\Actions\Traits\WithActionUpdate;
use App\Actions\Traits\WithAddressAuditing;
use App\Actions\Traits\WithModelAddressActions;
use App\Actions\Traits\WithProcessContactNameComponents;
use App\Actions\Traits\WithPrepareTaxNumberValidation;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\CRM\Customer\CustomerShopTypeEnum;
use App\Enums\CRM\Customer\CustomerShopTypeSourceEnum;
use App\Enums\CRM\Customer\CustomerStateEnum;
use App\Enums\CRM\Customer\CustomerStatusEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Helpers\Audit\AuditEventEnum;
use App\Enums\Helpers\TaxNumber\TaxNumberStatusEnum;
use App\Enums\Helpers\TaxNumber\TaxNumberValidationTypeEnum;
use App\Enums\Ordering\Order\OrderHandingTypeEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Http\Resources\CRM\CustomersResource;
use App\Models\CRM\Customer;
use App\Models\CRM\WebUser;
use App\Models\Helpers\TaxNumber;
use App\Models\Ordering\Order;
use App\Models\SysAdmin\User;
use App\Rules\IUnique;
use App\Rules\Phone;
use App\Rules\ValidAddress;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;
use OwenIt\Auditing\Events\AuditCustom;

class UpdateCustomer extends OrgAction
{
    use WithActionUpdate;
    use WithAddressAuditing;
    use WithModelAddressActions;
    use WithNoStrictRules;
    use WithProcessContactNameComponents;
    use WithCRMEditAuthorisation {
        authorize as authorizeCrmEdit;
    }
    use WithPrepareTaxNumberValidation;
    use WithValidateTaxNumberCustomAudit;

    private Customer $customer;
    private ?User $user = null;

    public function handle(Customer $customer, array $modelData): Customer
    {
        $staleData = clone $customer;
        $staleData = $staleData->toArray();

        $updateCurrentOrders = (bool) Arr::pull($modelData, 'update_current_orders', true);

        if (Arr::has($modelData, 'peppol_dic')) {
            $dic = preg_replace('/\D/', '', (string)Arr::pull($modelData, 'peppol_dic'));
            if (!$customer->peppol_id || str_starts_with($customer->peppol_id, BuildUblInvoice::PEPPOL_SCHEME.':')) {
                $modelData['peppol_id'] = $dic !== '' ? BuildUblInvoice::PEPPOL_SCHEME.':'.$dic : null;
            }
        }

        $contactAddressChanged = Arr::has($modelData, 'contact_address');
        if ($contactAddressChanged) {
            $contactAddressData = Arr::get($modelData, 'contact_address');


            Arr::forget($modelData, 'contact_address');


            if (!blank($contactAddressData)) {
                if ($customer->address) {
                    UpdateAddress::run($customer->address, $contactAddressData, $customer, 'contact address');
                } else {
                    $this->addAddressToModelFromArray(
                        model: $customer,
                        addressData: $contactAddressData,
                        scope: 'billing',
                        updateLocation: false,
                        canShip: true
                    );
                    $customer->refresh();

                    $this->auditNewAddress($customer, $customer->address, 'contact address');
                }
                $customer->refresh();

                /**
                 * Baskets follow the customer's address as they always have. A submitted order is history and must
                 * not, with one exception: one with no billing address at all, judged exactly as the warehouse hold
                 * judges it, which is what fixing the customer is meant to release (HELP-3102). A submitted order
                 * whose street merely sits in the town box is left alone.
                 */
                $ordersToFollowTheCustomer = $customer->orders()
                    ->with('billingAddress')
                    ->whereIn('state', [OrderStateEnum::CREATING, OrderStateEnum::SUBMITTED])
                    ->get()
                    ->filter(fn (Order $order) => $order->state == OrderStateEnum::CREATING || !$order->billingAddress?->hasAnyLine());

                /** @var Order $order */
                foreach ($ordersToFollowTheCustomer as $order) {
                    $editDelivery = $order->billing_address_id == $order->delivery_address_id;

                    UpdateOrderBillingAddress::make()->action(
                        $order,
                        [
                            'address' => $customer->address->toArray()
                        ]
                    );

                    if ($editDelivery) {
                        UpdateOrderDeliveryAddress::make()->action($order, [
                            'address'       => $customer->address->toArray(),
                            'update_parent' => false
                        ]);
                    }
                }
            }

            $customer->refresh();
            data_set($modelData, 'location', $customer->address->getLocation());
        }

        if (Arr::has($modelData, 'delivery_address')) {
            $deliveryAddressData = Arr::get($modelData, 'delivery_address');
            Arr::forget($modelData, 'delivery_address');

            $previousDeliveryChecksum = $customer->deliveryAddress?->getChecksum();

            if ($customer->address_id != $customer->delivery_address_id) {
                UpdateAddress::run($customer->deliveryAddress, $deliveryAddressData, $customer, 'delivery address');
            } else {
                $customer = $this->addAddressToModelFromArray(
                    model: $customer,
                    addressData: $deliveryAddressData,
                    scope: 'delivery',
                    updateLocation: false,
                    updateAddressField: 'delivery_address_id'
                );

                $customer->refresh();

                $this->auditNewAddress($customer, $customer->deliveryAddress, 'delivery address');
            }

            $customer->refresh();
            self::basketsFollowTheDefaultDeliveryAddress($customer, $previousDeliveryChecksum);
        }

        $taxNumberChanged = Arr::hasAny($modelData, ['tax_number', 'mark_tax_number_valid']);
        if ($taxNumberChanged) {
            if (Arr::has($modelData, 'tax_number')) {
                if ($this->strict) {
                    $taxNumberData = [];
                    data_set($taxNumberData, 'number', Arr::get($modelData, 'tax_number.number'));
                    data_set($taxNumberData, 'country_id', Arr::get($modelData, 'tax_number.country_id') ?? $customer->address->country_id);
                    if (Arr::get($modelData, 'tax_number.adoszam')) {
                        data_set($taxNumberData, 'adoszam', Arr::get($modelData, 'tax_number.adoszam'));
                    }
                    Arr::forget($modelData, 'tax_number');
                } else {
                    $taxNumberData = Arr::pull($modelData, 'tax_number');
                }

                Context::scope(function () use ($customer, $taxNumberData) {
                    if (Arr::get($taxNumberData, 'number')) {
                        if (!$customer->taxNumber) {
                            if (!Arr::get($taxNumberData, 'data.name')) {
                                Arr::forget($taxNumberData, 'data.name');
                            }

                            if (!Arr::get($taxNumberData, 'data.address')) {
                                Arr::forget($taxNumberData, 'data.address');
                            }

                            StoreTaxNumber::run(
                                owner: $customer,
                                modelData: $taxNumberData,
                                strict: $this->strict
                            );
                        } else {
                            UpdateTaxNumber::run($customer->taxNumber, $taxNumberData, $this->strict);
                        }
                    } elseif ($customer->taxNumber) {
                        DeleteTaxNumber::run($customer->taxNumber);
                    }
                }, hidden: [TaxNumber::KEEP_CURRENT_ORDERS => !$updateCurrentOrders]);
            }

            $markAsValid = Arr::pull($modelData, 'mark_tax_number_valid', false);

            if ($markAsValid && $customer->taxNumber) {
                $taxNumber = $customer->taxNumber;
                $oldTaxNumber = $taxNumber->replicate();

                $updatedData = [
                    'status'                    => TaxNumberStatusEnum::VALID,
                    'valid'                     => true,
                ];

                if ($this->user) {
                    data_set($updatedData, 'manual_validation_user_id', $this->user?->id);
                }

                Context::scope(fn () => $taxNumber->update($updatedData), hidden: [TaxNumber::KEEP_CURRENT_ORDERS => !$updateCurrentOrders]);

                $this->deployTaxValidationCustomAudit($oldTaxNumber, $taxNumber, TaxNumberValidationTypeEnum::MANUAL);
            }

            // Recalculate customer orders VAT Charges | INI-875
            // Will only update the VAT Charges for orders that has status creating. Changeable if Dimitar wants it

            $customer->refresh();

            if ($updateCurrentOrders) {
                $customer->orders()
                    ->where(function ($q) {
                        $q->where('state', OrderStateEnum::CREATING)
                            ->orWhereHas('deliveryNotes', function ($q) {
                                $q->where('is_cash_on_delivery', true)
                                    ->whereNotIn('state', [DeliveryNoteStateEnum::CANCELLED, DeliveryNoteStateEnum::DISPATCHED, DeliveryNoteStateEnum::FINALISED]);
                            });
                    })
                    ->with(['organisation', 'billingAddress', 'deliveryAddress', 'shop.collectionAddress'])
                    ->each(function ($order) use ($customer) {
                        if (!$order->canChangeTaxCategory()) {
                            return;
                        }
                        $order->update([
                            'tax_category_id' => GetTaxCategory::run(
                                country: $order->organisation->country,
                                taxNumber: $customer->taxNumber,
                                billingAddress: $order->billingAddress,
                                deliveryAddress: $order->taxableDeliveryAddress(),
                                isRe: $customer->is_re,
                            )->id,
                        ]);
                        CalculateOrderTotalAmounts::run($order, false, false);
                    });
            }
        }

        if (Arr::hasAny($modelData, ['contact_name', 'company_name'])) {
            $contact_name = Arr::exists($modelData, 'contact_name') ? Arr::get($modelData, 'contact_name') : $customer->contact_name;
            $company_name = Arr::exists($modelData, 'company_name') ? Arr::get($modelData, 'company_name') : $customer->company_name;

            $modelData['name'] = $company_name ?: $contact_name;
        }

        if (Arr::has($modelData, 'contact_name')) {
            data_set($modelData, 'contact_name_components', $this->processContactNameComponents(Arr::get($modelData, 'contact_name')));
        }

        if (Arr::has($modelData, 'shop_type') && !Arr::has($modelData, 'shop_type_source')) {
            data_set($modelData, 'shop_type_source', Arr::get($modelData, 'shop_type') === null ? null : CustomerShopTypeSourceEnum::STAFF->value);
        }

        if (Arr::has($modelData, 'tags')) {
            AttachTagsToModel::make()->action($customer, [
                'tags_id' => Arr::pull($modelData, 'tags')
            ]);
        }

        $emailSubscriptionsData = Arr::pull($modelData, 'email_subscriptions', []);
        UpdateCustomerComms::run($customer->comms, $emailSubscriptionsData);

        // Section: Opt-out from eligible gift
        if (Arr::has($modelData, 'is_gift_opted_out')) {
            $settings = $customer->settings ?? [];
            data_set($settings, 'is_gift_opted_out', Arr::pull($modelData, 'is_gift_opted_out'));
            $this->updateSettings($customer, $settings);
        }

        if (Arr::has($modelData, 'excess_refund_mode')) {
            $settings = $customer->settings ?? [];
            data_set($settings, 'excess_refund_mode', Arr::pull($modelData, 'excess_refund_mode'));
            $this->updateSettings($customer, $settings);
        }

        $oldRegisteredAt = $customer->registered_at;

        // Choosing another saved address as the default is the same act, for the customer, as editing it (PRE-200).
        $previousDeliveryChecksum = Arr::has($modelData, 'delivery_address_id') && Arr::get($modelData, 'delivery_address_id') != $customer->delivery_address_id
            ? $customer->deliveryAddress?->getChecksum()
            : null;

        $customer = $this->update($customer, $modelData, ['data', 'contact_name_components']);

        if ($previousDeliveryChecksum) {
            self::basketsFollowTheDefaultDeliveryAddress($customer->refresh(), $previousDeliveryChecksum);
        }

        $changes = Arr::except($customer->getChanges(), ['updated_at', 'last_fetched_at']);

        if ($taxNumberChanged || Arr::hasAny($changes, ['peppol_id', 'identity_document_number', 'company_name'])) {
            VerifyCustomerDic::dispatchIfApplies($customer);
        }

        if ($taxNumberChanged || $contactAddressChanged || Arr::has($changes, 'identity_document_number')) {
            CompanyIdLabels::fillNationalNumber($customer->refresh());
        }

        if (Arr::has($changes, 'contact_name')) {
            $customer->webUsers()->where('is_root', true)->first()?->update(
                ['contact_name' => $customer->contact_name]
            );
        }

        if (Arr::has($changes, 'email')) {
            $webUserWithOldEmail = $customer->webUsers()->where('email', Arr::get($staleData, 'email'))->first();
            $emailTakenByAnotherWebUser = $webUserWithOldEmail && WebUser::where('website_id', $webUserWithOldEmail->website_id)
                ->where('id', '!=', $webUserWithOldEmail->id)
                ->whereRaw('lower(email) = ?', [Str::lower((string)$customer->email)])
                ->exists();
            if ($webUserWithOldEmail && !$emailTakenByAnotherWebUser) {
                $webUserWithOldEmail->update(['email' => $customer->email]);
            }
        }

        if (Arr::hasAny($changes, ['state', 'email'])) {
            ShopHydrateCustomersDashboard::dispatchForCustomer($customer, Arr::get($staleData, 'email'));
        }

        if (Arr::has($changes, 'state')) {
            GroupHydrateCustomers::dispatch($customer->group);
            OrganisationHydrateCustomers::dispatch($customer->organisation);
            ShopHydrateCustomers::dispatch($customer->shop);
        }


        if (Arr::has($changes, 'gr_extended_until') && $customer->shop->is_aiku && $customer->shop->type == ShopTypeEnum::B2B) {
            foreach ($customer->orders()->where('state', OrderStateEnum::CREATING)->get() as $order) {
                CalculateOrderDiscounts::dispatch($order);
            }
        }

        if (Arr::hasAny($changes, ['is_re'])) {
            foreach ($customer->orders()->where('state', OrderStateEnum::CREATING)->when(!$customer->shop->is_aiku, fn ($query) => $query->whereNull('orders.source_id'))->get() as $order) {
                $order->update(['is_re' => $customer->is_re]);
                ResetOrderTaxCategory::run($order);
            }
        }

        if (Arr::has($changes, 'email') && $customer->shop->is_aiku) {
            MatchCustomerProspects::run($customer);
        }

        if (Arr::hasAny($changes, ['email', 'as_employee_id', 'as_organisation_id'])) {
            CustomerHydrateIsStaff::run($customer);
        }

        if (Arr::hasAny($changes, ['internal_notes', 'warehouse_internal_notes', 'warehouse_temporary_notes', 'shipping_notes'])) {
            $customer->auditEvent    = AuditEventEnum::CUSTOMER_NOTE->value;
            $customer->isCustomEvent = true;

            $customer->auditCustomOld = Arr::only($staleData, ['internal_notes', 'warehouse_internal_notes']);
            $customer->auditCustomNew = Arr::only($changes, ['internal_notes', 'warehouse_internal_notes']);

            Event::dispatch(new AuditCustom($customer));
        }

        if (Arr::has($changes, 'registered_at')) {
            $registeredAtDates = collect([$oldRegisteredAt, $customer->registered_at])
                ->filter()
                ->map(fn ($registeredAt) => Carbon::parse($registeredAt)->toDateString())
                ->unique();

            foreach ($registeredAtDates as $registeredAtDate) {
                RedoShopTimeSeries::dispatch(shopId: $customer->shop_id, from: $registeredAtDate, to: $registeredAtDate)->delay(900);
                RedoOrganisationTimeSeries::dispatch(organisationId: $customer->organisation_id, from: $registeredAtDate, to: $registeredAtDate)->delay(900);
                if ($customer->master_shop_id) {
                    RedoMasterShopTimeSeries::dispatch(masterShopId: $customer->master_shop_id, from: $registeredAtDate, to: $registeredAtDate)->delay(900);
                }
                foreach ($customer->customerSalesChannels as $customerSalesChannel) {
                    RedoPlatformTimeSeries::dispatch(platformId: $customerSalesChannel->platform_id, from: $registeredAtDate, to: $registeredAtDate)->delay(900);
                }
            }
        }

        return $customer;
    }

    public function rules(): array
    {
        $rules = [
            'contact_name'                                          => ['sometimes', 'nullable', 'string', 'max:255'],
            'company_name'                                          => ['sometimes', 'nullable', 'string', 'max:255'],
            'email'                                                 => [
                'sometimes',
                'nullable',
                $this->strict ? 'email:rfc,filter' : 'string:500',
                new IUnique(
                    table: 'customers',
                    extraConditions: [
                        ['column' => 'shop_id', 'value' => $this->shop->id],
                        ['column' => 'deleted_at', 'operator' => 'null'],
                        ['column' => 'id', 'value' => $this->customer->id, 'operator' => '!=']
                    ]
                ),
                ...$this->shop->website ? [
                    new IUnique(
                        table: 'web_users',
                        extraConditions: [
                            ['column' => 'website_id', 'value' => $this->shop->website->id],
                            ['column' => 'deleted_at', 'operator' => 'null'],
                            ['column' => 'customer_id', 'value' => $this->customer->id, 'operator' => '!=']
                        ]
                    ),
                ] : [],
            ],
            'phone'                                                 => [
                'sometimes',
                'nullable',
                $this->strict ? new Phone() : 'string:255',
            ],
            'identity_document_number'                              => ['sometimes', 'nullable', 'string', CompanyIdLabels::nationalNumberRule(fn () => Country::find($this->get('contact_address.country_id'))?->code ?? $this->customer?->address?->country_code, $this->customer?->shop, $this->customer?->identity_document_number)],
            'identity_document_number_alt'                          => ['sometimes', 'nullable', 'string'],
            'contact_website'                                       => ['sometimes', 'nullable', 'active_url'],
            'contact_address'                                       => ['sometimes', 'required', new ValidAddress(requireFullAddress: !$this->asAction)],
            'delivery_address'                                      => ['sometimes', 'nullable', new ValidAddress(requireFullAddress: !$this->asAction)],
            'delivery_address_id'                                   => ['sometimes', 'integer'],
            'timezone_id'                                           => ['sometimes', 'nullable', 'exists:timezones,id'],
            'language_id'                                           => ['sometimes', 'nullable', 'exists:languages,id'],
            'balance'                                               => ['sometimes', 'nullable'],
            'internal_notes'                                        => ['sometimes', 'nullable', 'string'],
            'warehouse_internal_notes'                              => ['sometimes', 'nullable', 'string'],
            'warehouse_public_notes'                                => ['sometimes', 'nullable', 'string'],
            'shipping_notes'                                        => ['sometimes', 'nullable', 'string', 'max:4000'],
            'warehouse_temporary_notes'                             => ['sometimes', 'nullable', 'string'],
            'tax_number'                                            => ['sometimes', 'nullable', 'array', CompanyIdLabels::spanishVatNumberRule(fn () => Country::find($this->get('contact_address.country_id'))?->code ?? $this->customer?->address?->country_code, $this->customer?->taxNumber?->number)],
            'tags'                                                  => ['sometimes', 'array'],
            'email_subscriptions'                                   => ['sometimes', 'array'],
            'email_subscriptions.is_subscribed_to_newsletter'       => ['sometimes', 'boolean'],
            'email_subscriptions.is_subscribed_to_marketing'        => ['sometimes', 'boolean'],
            'email_subscriptions.is_subscribed_to_abandoned_cart'   => ['sometimes', 'boolean'],
            'email_subscriptions.is_subscribed_to_reorder_reminder' => ['sometimes', 'boolean'],
            'email_subscriptions.is_subscribed_to_basket_low_stock' => ['sometimes', 'boolean'],
            'email_subscriptions.is_subscribed_to_basket_reminder'  => ['sometimes', 'boolean'],
            'email_subscriptions.is_subscribed_to_gold_reward_reminder' => ['sometimes', 'boolean'],
            'email_subscriptions.is_subscribed_to_whatsapp_newsletter' => ['sometimes', 'boolean'],
            'email_subscriptions.is_subscribed_to_review_reminder' => ['sometimes', 'boolean'],
            'state'                                                 => ['sometimes', Rule::enum(CustomerStateEnum::class)],
            'shop_type'                                             => ['sometimes', 'nullable', Rule::enum(CustomerShopTypeEnum::class)],
            'shop_type_source'                                      => ['sometimes', 'nullable', Rule::enum(CustomerShopTypeSourceEnum::class)],
            'is_re'                                                 => ['sometimes', 'boolean'],
            'is_credit_customer'                                    => ['sometimes', 'boolean'],
            'excess_refund_mode'                                    => ['sometimes', Rule::in(['shop', 'refund', 'credit'])],
            'accounting_reference'                                  => ['sometimes', 'nullable', 'string', 'max:255'],
            'credit_limit'                                          => ['sometimes', 'numeric', 'min:0', 'max:1000000', Rule::prohibitedIf(fn () => !$this->canGrantCredit())],
            'payment_terms_days'                                    => ['sometimes', 'nullable', 'integer', 'min:0', 'max:365', Rule::prohibitedIf(fn () => !$this->canGrantCredit())],
            'is_gift_opted_out'                                     => ['sometimes', 'boolean'],
            'gr_extended_until'                                     => ['sometimes', 'nullable', 'date'],
            'fiscal_name'                                           => ['sometimes', 'nullable', 'string', 'max:255'],
            'peppol_id'                                             => BuildUblInvoice::peppolIdRules(),
            'peppol_dic'                                            => [
                'sometimes',
                'nullable',
                'string',
                function (string $attribute, mixed $value, Closure $fail) {
                    $dic = preg_replace('/\D/', '', (string)$value);
                    if ($dic !== '' && !BuildUblInvoice::isSlovakDic($dic)) {
                        $fail(__('This is not a valid Slovak DIČ. Please check the number.'));
                    }
                },
            ],
            'is_vip'                                                => ['sometimes', 'boolean'],
            'as_employee_id'                                        => [
                'sometimes',
                'nullable',
                Rule::exists('employees', 'id')->where('organisation_id', $this->organisation->id),
            ],
            'mark_tax_number_valid'                                 => ['sometimes', 'boolean', Rule::prohibitedIf(fn () => empty($this->customer?->taxNumber))],
            'update_current_orders'                                 => ['sometimes', 'boolean'],
        ];

        if ($this?->asAction) {
            $rules['status'] = ['sometimes', 'nullable', Rule::enum(CustomerStatusEnum::class)];
        }


        if (!$this->strict) {
            $rules['as_organisation_id'] = ['sometimes', 'nullable', 'integer'];
            $rules['registered_at']      = ['sometimes', 'nullable', 'date'];
            $rules['reference']          = ['sometimes', 'string', 'max:255'];


            $rules['phone']           = ['sometimes', 'nullable', 'string', 'max:255'];
            $rules['email']           = [
                'sometimes',
                'nullable',
                'string',
                'max:255',
                'exclude_unless:deleted_at,null',
                new IUnique(
                    table: 'customers',
                    extraConditions: [
                        ['column' => 'shop_id', 'value' => $this->shop->id],
                        ['column' => 'deleted_at', 'operator' => 'null'],
                        ['column' => 'id', 'value' => $this->customer->id, 'operator' => '!=']
                    ]
                ),
            ];
            $rules['contact_website'] = ['sometimes', 'nullable', 'string', 'max:255'];
            $rules                    = $this->noStrictUpdateRules($rules);
        }

        return $rules;
    }


    /**
     * A basket still going to the old default delivery address follows the new one (PRE-37). A basket the customer
     * sent somewhere else, a collection, a dropshipping order (it goes to the client) and an Aurora basket keep what they have.
     */
    public static function basketsFollowTheDefaultDeliveryAddress(Customer $customer, ?string $previousDeliveryChecksum): void
    {
        $newDeliveryAddress = $customer->deliveryAddress;

        if (!$previousDeliveryChecksum || !$newDeliveryAddress || $newDeliveryAddress->getChecksum() === $previousDeliveryChecksum) {
            return;
        }

        $baskets = $customer->orders()
            ->with('deliveryAddress')
            ->where('state', OrderStateEnum::CREATING)
            ->whereNull('customer_client_id')
            ->whereNull('source_id')
            ->where('handing_type', '!=', OrderHandingTypeEnum::COLLECTION)
            ->get()
            ->filter(fn (Order $order) => $order->deliveryAddress?->getChecksum() === $previousDeliveryChecksum);

        foreach ($baskets as $order) {
            UpdateOrderDeliveryAddress::make()->action($order, [
                'address'       => $newDeliveryAddress->toArray(),
                'update_parent' => false
            ]);
        }
    }

    private function canGrantCredit(): bool
    {
        return $this->asAction && $this->shop->type === ShopTypeEnum::B2B;
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->authorizeCrmEdit($request)) {
            return true;
        }

        return $this->shop->type !== ShopTypeEnum::FULFILMENT
            && array_keys(Arr::except($request->all(), ['_method'])) === ['is_gift_opted_out']
            && $request->user()->authTo(
                [
                    "accounting.{$this->shop->organisation_id}.edit",
                    "orders.{$this->shop->id}.edit",
                ]
            );
    }

    public function asController(Customer $customer, ActionRequest $request): Customer
    {
        $this->user = $request->user();
        $this->customer = $customer;
        $this->initialisationFromShop($customer->shop, $request);

        $modelData = $customer->shop->type === ShopTypeEnum::EXTERNAL
            ? Arr::only($this->validatedData, ['tax_number', 'update_current_orders', 'peppol_id'])
            : $this->validatedData;

        return $this->handle($customer, $modelData);
    }

    public function action(Customer $customer, array $modelData, int $hydratorsDelay = 0, bool $strict = true, bool $audit = true): Customer
    {
        if (!$audit) {
            Customer::disableAuditing();
        }

        $this->asAction       = true;
        $this->customer       = $customer;
        $this->hydratorsDelay = $hydratorsDelay;
        $this->strict         = $strict;
        $this->initialisationFromShop($customer->shop, $modelData);

        return $this->handle($customer, $this->validatedData);
    }


    public function jsonResponse(Customer $customer): CustomersResource
    {
        return new CustomersResource($customer);
    }
}
