<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 20 Jun 2023 20:32:25 Malaysia Time, Pantai Lembeng, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\Customer;

use App\Models\Helpers\Country;
use App\Actions\Accounting\EInvoice\BuildUblInvoice;
use App\Actions\Accounting\EInvoice\VerifyCustomerDic;
use Closure;
use App\Actions\Catalogue\Shop\Hydrators\ShopHydrateCustomersDashboard;
use App\Actions\CRM\Customer\Hydrators\CustomerHydrateIsStaff;
use App\Actions\Catalogue\Shop\Hydrators\ShopHydrateCrmStats;
use App\Actions\Catalogue\Shop\Hydrators\ShopHydrateCustomerInvoices;
use App\Actions\Catalogue\Shop\Hydrators\ShopHydrateCustomers;
use App\Actions\Catalogue\Shop\RedoShopTimeSeries;
use App\Actions\Comms\WhatsappSubscriber\SyncCustomerWhatsappSubscriber;
use App\Actions\SysAdmin\Organisation\RedoOrganisationTimeSeries;
use App\Actions\CRM\TrafficSource\AttachTrafficSourcesToModel;
use App\Actions\CRM\TrafficSource\ParseTrafficSourceTouches;
use App\Actions\Fulfilment\FulfilmentCustomer\StoreFulfilmentCustomerFromCustomer;
use App\Actions\Helpers\Address\ParseCountryID;
use App\Actions\Helpers\SerialReference\GetSerialReference;
use App\Actions\Helpers\TaxNumber\StoreTaxNumber;
use App\Actions\Masters\MasterShop\RedoMasterShopTimeSeries;
use App\Actions\OrgAction;
use App\Actions\SysAdmin\Group\Hydrators\GroupHydrateCustomers;
use App\Actions\SysAdmin\Organisation\Hydrators\OrganisationHydrateCustomers;
use App\Actions\Traits\Rules\WithNoStrictRules;
use App\Actions\Traits\WithModelAddressActions;
use App\Actions\Traits\WithPrepareTaxNumberValidation;
use App\Actions\Traits\WithProcessContactNameComponents;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\CRM\Customer\CustomerStateEnum;
use App\Enums\CRM\Customer\CustomerStatusEnum;
use App\Enums\Helpers\SerialReference\SerialReferenceModelEnum;
use App\Models\Catalogue\Shop;
use App\Models\CRM\Customer;
use App\Models\SysAdmin\Organisation;
use App\Rules\IUnique;
use App\Rules\ValidAddress;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsCommand;
use Throwable;

class StoreCustomer extends OrgAction
{
    use AsCommand;
    use WithModelAddressActions;
    use WithNoStrictRules;
    use WithProcessContactNameComponents;
    use WithPrepareTaxNumberValidation;

    protected Shop $shop;


    /**
     * @throws \Throwable
     */
    public function handle(Shop $shop, array $modelData): Customer
    {
        $this->shop = $shop;
        data_set($modelData, 'contact_name_components', $this->processContactNameComponents(Arr::get($modelData, 'contact_name')));
        data_set($modelData, 'master_shop_id', $shop->master_shop_id);

        $contactAddressData = Arr::get($modelData, 'contact_address', []);
        Arr::forget($modelData, 'contact_address');
        $deliveryAddressData = Arr::get($modelData, 'delivery_address', []);
        Arr::forget($modelData, 'delivery_address');
        $taxNumberData = Arr::pull($modelData, 'tax_number');
        $dic           = preg_replace('/\D/', '', (string)Arr::pull($modelData, 'peppol_dic'));
        if ($dic !== '') {
            $modelData['peppol_id'] = BuildUblInvoice::PEPPOL_SCHEME.':'.$dic;
        }

        data_set($modelData, 'group_id', $shop->group_id);
        data_set($modelData, 'organisation_id', $shop->organisation_id);

        if ($shop->type == ShopTypeEnum::DROPSHIPPING) {
            $modelData['is_dropshipping'] = true;
        } elseif ($shop->type == ShopTypeEnum::FULFILMENT) {
            $modelData['is_fulfilment'] = true;
        }


        if (!Arr::get($modelData, 'reference')) {
            data_set($modelData, 'reference', GetSerialReference::run(container: $shop, modelType: SerialReferenceModelEnum::CUSTOMER));
        }

        data_fill(
            $modelData,
            'status',
            ((Arr::get($shop->settings, 'registration_type', 'open') == 'approval-only') || ($shop->type === ShopTypeEnum::FULFILMENT))
                ?
                CustomerStatusEnum::PENDING_APPROVAL
                :
                CustomerStatusEnum::APPROVED
        );

        $emailSubscriptionsData = Arr::pull($modelData, 'email_subscriptions', []);
        /* Deliberately get, not pull: the raw touch history must persist on the customer row. It is
           the source of truth every attribution recalculation rebuilds from - pivots built here but
           never backed by the column would be silently destroyed by the first recalculation. */
        $trafficSourcesData     = Arr::get($modelData, 'traffic_sources');

        $customer = DB::transaction(function () use ($shop, $modelData, $contactAddressData, $deliveryAddressData, $taxNumberData, $emailSubscriptionsData) {
            /** @var Customer $customer */
            $customer = $shop->customers()->create($modelData);
            $customer->stats()->create();
            $customer->comms()->create(
                array_merge(
                    $this->getCommsBaseValues(),
                    $emailSubscriptionsData
                )
            );

            if ($customer->is_fulfilment) {
                StoreFulfilmentCustomerFromCustomer::run($customer, $shop, ['source_id' => $customer->source_id]);
            }

            if ($contactAddressData) {
                $customer = $this->addAddressToModelFromArray(
                    model: $customer,
                    addressData: $contactAddressData,
                    scope: 'billing',
                    canShip: true
                );
            }

            $customer->refresh();

            if ($deliveryAddressData) {
                $customer = $this->addAddressToModelFromArray(
                    model: $customer,
                    addressData: $deliveryAddressData,
                    scope: 'delivery',
                    updateLocation: false,
                    updateAddressField: 'delivery_address_id'
                );
            } else {
                $customer->updateQuietly(['delivery_address_id' => $customer->address_id]);
            }


            if ($taxNumberData) {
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
            }

            return $customer;
        });

        if (Arr::get($emailSubscriptionsData, 'is_subscribed_to_whatsapp_newsletter')) {
            SyncCustomerWhatsappSubscriber::run($customer);
        }

        CustomerHydrateIsStaff::run($customer);
        ShopHydrateCrmStats::dispatch($customer->shop)->delay($this->hydratorsDelay);
        ShopHydrateCustomers::dispatch($customer->shop)->delay($this->hydratorsDelay);
        ShopHydrateCustomersDashboard::dispatch($customer->shop)->delay(now()->addMinutes(2));
        ShopHydrateCustomerInvoices::dispatch($customer->shop)->delay($this->hydratorsDelay);
        GroupHydrateCustomers::dispatch($customer->group)->delay($this->hydratorsDelay);
        OrganisationHydrateCustomers::dispatch($customer->organisation)->delay($this->hydratorsDelay);


        if ($customer->registered_at) {
            $registeredAtDate = Carbon::parse($customer->registered_at)->toDateString();

            RedoShopTimeSeries::dispatch(shopId: $customer->shop_id, from: $registeredAtDate, to: $registeredAtDate)->delay(900);
            RedoOrganisationTimeSeries::dispatch(organisationId: $customer->organisation_id, from: $registeredAtDate, to: $registeredAtDate)->delay(900);

            if ($customer->master_shop_id) {
                RedoMasterShopTimeSeries::dispatch(masterShopId: $customer->master_shop_id, from: $registeredAtDate, to: $registeredAtDate)->delay(900);
            }
        }

        if ($trafficSourcesData) {
            /* Attribution is bookkeeping; it must never fail a registration. The customer row is
               already committed, so an exception here would 500 the response and the retry would
               hit "email already taken". */
            try {
                $this->processTrafficSources($customer, $trafficSourcesData);
            } catch (Throwable $e) {
                report($e);
            }
        }

        if ($customer->shop->is_aiku) {
            MatchCustomerProspects::run($customer);
        }

        CompanyIdLabels::fillNationalNumber($customer);

        return $customer;
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $request->user()->authTo("crm.{$this->shop->id}.edit");
    }

    private function getCommsBaseValues(): array
    {
        return [
            'is_subscribed_to_newsletter'       => false,
            'is_subscribed_to_marketing'        => false,
            'is_subscribed_to_abandoned_cart'   => true,
            'is_subscribed_to_reorder_reminder' => true,
            'is_subscribed_to_basket_low_stock' => true,
            'is_subscribed_to_basket_reminder'  => true,

        ];
    }

    private function processTrafficSources(Customer $customer, mixed $trafficSourcesData): void
    {
        if (!is_string($trafficSourcesData) || blank($trafficSourcesData)) {
            return;
        }

        $touches = ParseTrafficSourceTouches::run($trafficSourcesData);

        if (empty($touches)) {
            return;
        }

        if (ParseTrafficSourceTouches::wasTranslated($touches)) {
            $customer->updateQuietly(['traffic_sources' => ParseTrafficSourceTouches::serialise($touches)]);
        }

        AttachTrafficSourcesToModel::run($customer, $customer->shop_id, $touches);
    }

    public function rules(): array
    {
        $rules = [
            'reference'                => [
                'sometimes',
                'string',
                'max:16',
                new IUnique(
                    table: 'customers',
                    extraConditions: [
                        ['column' => 'shop_id', 'value' => $this->shop->id],
                    ]
                ),
            ],
            'state'                    => ['sometimes', Rule::enum(CustomerStateEnum::class)],
            'status'                   => ['sometimes', Rule::enum(CustomerStatusEnum::class)],
            'contact_name'             => ['nullable', 'string', 'max:255'],
            'company_name'             => ['nullable', 'string', 'max:255'],
            'fiscal_name'              => ['sometimes', 'nullable', 'string', 'max:255'],
            'external_id'              => [
                'nullable',
                'string',
                new IUnique(
                    table: 'customers',
                    extraConditions: [
                        ['column' => 'shop_id', 'value' => $this->shop->id],
                    ]
                )
            ],
            'email'                    => [
                'nullable',
                $this->strict ? 'email:rfc,filter' : 'string:500',
                new IUnique(
                    table: 'customers',
                    extraConditions: [
                        ['column' => 'shop_id', 'value' => $this->shop->id],
                        ['column' => 'deleted_at', 'operator' => 'null'],
                    ]
                ),
            ],
            'phone'                    => [
                'nullable',
                'string:32'
            ],
            'identity_document_number' => ['sometimes', 'nullable', 'string', CompanyIdLabels::nationalNumberRule(fn () => Country::find($this->get('contact_address.country_id'))?->code, $this->shop)],
            'peppol_id'                => BuildUblInvoice::peppolIdRules(),
            'peppol_dic'               => [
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
            'contact_website'          => ['sometimes', 'nullable', 'string', 'max:255'],
            'contact_address'          => ['sometimes', 'required', new ValidAddress(requireFullAddress: !$this->asAction)],
            'delivery_address'         => ['sometimes', 'required', new ValidAddress(requireFullAddress: !$this->asAction)],


            'timezone_id'                                           => ['nullable', 'exists:timezones,id'],
            'language_id'                                           => ['nullable', 'exists:languages,id'],
            'data'                                                  => ['sometimes', 'array'],
            'registered_at'                                         => ['sometimes', 'nullable', 'date'],
            'internal_notes'                                        => ['sometimes', 'nullable', 'string'],
            'warehouse_internal_notes'                              => ['sometimes', 'nullable', 'string'],
            'warehouse_public_notes'                                => ['sometimes', 'nullable', 'string'],
            'shipping_notes'                                        => ['sometimes', 'nullable', 'string', 'max:4000'],
            'email_subscriptions'                                   => ['sometimes', 'array'],
            'email_subscriptions.is_subscribed_to_newsletter'       => ['sometimes', 'boolean'],
            'email_subscriptions.is_subscribed_to_marketing'        => ['sometimes', 'boolean'],
            'email_subscriptions.is_subscribed_to_abandoned_cart'   => ['sometimes', 'boolean'],
            'email_subscriptions.is_subscribed_to_reorder_reminder' => ['sometimes', 'boolean'],
            'email_subscriptions.is_subscribed_to_basket_low_stock' => ['sometimes', 'boolean'],
            'email_subscriptions.is_subscribed_to_basket_reminder'  => ['sometimes', 'boolean'],
            'email_subscriptions.is_subscribed_to_whatsapp_newsletter' => ['sometimes', 'boolean'],
            'traffic_sources'                                       => ['sometimes', 'nullable'],
            'tax_number'                                            => ['sometimes', 'nullable', 'array', CompanyIdLabels::spanishVatNumberRule(fn () => Country::find($this->get('contact_address.country_id'))?->code)],
            'is_re'                                                 => ['sometimes', 'boolean'],


            'password' =>
                [
                    'sometimes',
                    'required',
                    app()->isLocal() || app()->environment('testing') ? Password::min(3) : Password::min(8)
                ],

        ];
        // Used for aurora and external shops (Faire)
        if (!$this->strict) {
            $rules['is_vip']             = ['sometimes', 'boolean'];
            $rules['as_organisation_id'] = ['sometimes', 'nullable', 'integer'];
            $rules['as_employee_id']     = ['sometimes', 'nullable', 'integer'];
            $rules['identity_document_number'] = ['sometimes', 'nullable', 'string'];
            $rules['tax_number']               = ['sometimes', 'nullable', 'array'];

            $rules['phone']           = ['sometimes', 'nullable', 'string', 'max:255'];
            $rules['email']           = [
                'nullable',
                'string',
                'max:255',
                'exclude_unless:deleted_at,null',
                new IUnique(
                    table: 'customers',
                    extraConditions: [
                        ['column' => 'shop_id', 'value' => $this->shop->id],
                        ['column' => 'deleted_at', 'operator' => 'null'],
                    ]
                ),
            ];
            $rules['contact_website'] = ['sometimes', 'nullable', 'string', 'max:255'];

            $rules = $this->noStrictStoreRules($rules);
        }

        return $rules;
    }

    public function afterValidator(Validator $validator): void
    {
        if ($this->strict && (!$this->get('company_name') && !$this->get('email'))) {
            $validator->errors()->add('company_name', 'At least one of company_name or email must be provided');
        }

        if (!trim($this->get('contact_name'))) {
            $firstName = trim($this->get('first_name'));
            $lastName  = trim($this->get('last_name'));

            if ($firstName || $lastName) {
                $this->set('contact_name', trim($firstName.' '.$lastName));
            }
        }
    }

    /**
     * @throws \Throwable
     */
    public function asController(Organisation $organisation, Shop $shop, ActionRequest $request): Customer
    {
        $this->initialisationFromShop($shop, $request);

        $customer = $this->handle($shop, $this->validatedData);
        VerifyCustomerDic::dispatchIfApplies($customer);

        return $customer;
    }

    /**
     * @throws \Throwable
     */
    public function action(Shop $shop, array $modelData, int $hydratorsDelay = 0, bool $strict = true, bool $audit = true): Customer
    {
        if (!$audit) {
            Customer::disableAuditing();
        }
        $this->asAction       = true;
        $this->hydratorsDelay = $hydratorsDelay;
        $this->strict         = $strict;
        $this->initialisationFromShop($shop, $modelData);

        return $this->handle($shop, $this->validatedData);
    }

    public string $commandSignature = 'customer:create {shop} {--contact_name=} {--company_name=} {--email=} {--phone=}  {--contact_website=} {--country=} ';

    /**
     * @throws \Throwable
     */
    public function asCommand(Command $command): int
    {
        $this->asAction = true;
        $this->strict   = true;

        try {
            /** @var Shop $shop */
            $shop = Shop::where('slug', $command->argument('shop'))->firstOrFail();
        } catch (Exception) {
            $command->error('Shop not found');

            return 1;
        }

        $address = [
            'country_id' => $shop->country_id
        ];

        if ($command->option('country')) {
            $address['country_id'] = ParseCountryID::run($command->option('country'));
        }


        $modelData = [
            'contact_name'    => $command->option('contact_name'),
            'company_name'    => $command->option('company_name'),
            'email'           => $command->option('email'),
            'phone'           => $command->option('phone'),
            'contact_website' => $command->option('contact_website'),
            'contact_address' => $address
        ];

        $this->initialisationFromShop($shop, $modelData);

        $customer = $this->handle($shop, $this->validatedData);

        echo "Customer $customer->reference created 🎉"."\n";

        return 0;
    }

    public function htmlResponse(Customer $customer): RedirectResponse
    {
        return Redirect::route('grp.org.shops.show.crm.customers.show', [$customer->organisation->slug, $customer->shop->slug, $customer->slug]);
    }
}
