<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Thu, 11 Jul 2024 10:16:14 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\ShopifyUser;

use App\Actions\Dropshipping\CustomerSalesChannel\ReopenCustomerSalesChannelPostActions;
use App\Actions\Dropshipping\CustomerSalesChannel\StoreCustomerSalesChannel;
use App\Actions\RetinaAction;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Dropshipping\CustomerSalesChannelStateEnum;
use App\Enums\Dropshipping\CustomerSalesChannelStatusEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Models\CRM\Customer;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\Platform;
use App\Models\Dropshipping\ShopifyUser;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

class StoreShopifyUser extends RetinaAction
{
    use WithActionUpdate;

    /**
     * @throws \Throwable
     */
    public function handle(Customer $customer, $modelData): ShopifyUser
    {
        $name            = Arr::get($modelData, 'name');
        $myShopifyDomain = config('shopify-app.my_shopify_domain');
        $name            = $name.'.'.$myShopifyDomain;
        data_set($modelData, 'name', Str::lower($name));

        $platform = Platform::where('type', PlatformTypeEnum::SHOPIFY->value)->first();

        data_set($modelData, 'group_id', $customer->group_id);
        data_set($modelData, 'organisation_id', $customer->organisation_id);
        data_set($modelData, 'platform_id', $platform->id);


        return DB::transaction(function () use ($customer, $platform, $modelData) {
            /** @var ShopifyUser $shopifyUser */
            $shopifyUser = ShopifyUser::where('name', Arr::get($modelData, 'name'))
                ->where(fn ($query) => $query->whereNull('customer_id')->orWhere('customer_id', $customer->id))
                ->orderByRaw('customer_id is null')
                ->first();


            if ($shopifyUser) {
                data_set($modelData, 'customer_id', $customer->id);
                data_set($modelData, 'organisation_id', $customer->organisation_id);
                data_set($modelData, 'group_id', $customer->group_id);

                $shopifyUser = $this->update($shopifyUser, $modelData);
            } else {
                data_set($modelData, 'username', Str::random(4));
                data_set($modelData, 'password', Str::random(8));

                /** @var ShopifyUser $shopifyUser */
                $shopifyUser = $customer->shopifyUser()->create($modelData);
            }

            $reference = Arr::get(explode('.myshopify.com', $shopifyUser->name), '0');

            $customerSalesChannel = $this->reconnectExistingChannel($customer, $platform, $reference, $shopifyUser)
                ?? StoreCustomerSalesChannel::make()->action($customer, $platform, [
                    'platform_user_type' => class_basename($shopifyUser),
                    'platform_user_id'   => $shopifyUser->id,
                    'reference'          => $reference,
                ]);

            $shopifyUser->update([
                'customer_sales_channel_id' => $customerSalesChannel->id,
            ]);

            return $shopifyUser;
        });
    }

    private function reconnectExistingChannel(Customer $customer, Platform $platform, string $reference, ShopifyUser $shopifyUser): ?CustomerSalesChannel
    {
        /** @var CustomerSalesChannel|null $customerSalesChannel */
        $customerSalesChannel = $customer->customerSalesChannels()
            ->where('platform_id', $platform->id)
            ->where('reference', $reference)
            ->orderByRaw("status = 'open' desc")
            ->orderByDesc('id')
            ->first();

        if (!$customerSalesChannel) {
            return null;
        }

        $wasClosed = $customerSalesChannel->status == CustomerSalesChannelStatusEnum::CLOSED;

        $this->update($customerSalesChannel, [
            'platform_user_type' => class_basename($shopifyUser),
            'platform_user_id'   => $shopifyUser->id,
            'status'             => CustomerSalesChannelStatusEnum::OPEN,
            'state'              => CustomerSalesChannelStateEnum::CREATED,
            'name'               => preg_replace('/ - deleted - \d+$/', '', (string) $customerSalesChannel->name) ?: null,
            'closed_at'          => null,
        ]);

        if ($wasClosed) {
            ReopenCustomerSalesChannelPostActions::dispatch($customerSalesChannel);
        }

        return $customerSalesChannel;
    }


    public function afterValidator(Validator $validator, ActionRequest $request): void
    {
        if (str_contains($this->get('name'), ' ')) {
            $validator->errors()->add('name', __('Shop name cannot contain spaces'));

            return;
        }

        if (!preg_match('/^[a-zA-Z0-9-]+$/', $this->get('name'))) {
            $validator->errors()->add('name', __('This does not look like a Shopify store name. Use the .myshopify.com name, not your own domain. You can find it in your Shopify admin under Settings → Domains.'));

            return;
        }

        $myShopifyDomain = config('shopify-app.my_shopify_domain');

        if (ShopifyUser::where('name', $this->get('name').'.'.$myShopifyDomain)
            ->whereNotNull('customer_id')
            ->where('customer_id', '!=', $this->customer?->id)
            ->exists()) {
            $validator->errors()->add('name', __('This Shopify store is already connected to another account. If that account is yours, log in to it, or close its Shopify channel there and connect the store again here. If it is not yours, please contact us.'));
        }

        if (self::shopifyShopIsMissing($this->get('name'))) {
            $validator->errors()->add('name', __('Shopify shop :shop not found', ['shop' => $this->get('name')]));
        }
    }

    /**
     * Shopify throttles storefront pages (429), so the home page of a real store can fail a first try and work
     * the next. /meta.json is not throttled the same way, and only its 404 means the store does not exist: a
     * throttled or failed check lets the customer on, and Shopify's own install refuses a store that is not there.
     */
    public static function shopifyShopIsMissing(string $handle): bool
    {
        try {
            return Http::timeout(10)
                ->withOptions(['allow_redirects' => false])
                ->get('https://'.$handle.'.'.config('shopify-app.my_shopify_domain').'/meta.json')
                ->notFound();
        } catch (\Throwable) {
            return false;
        }
    }

    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('shopify_users', 'name')->whereNotNull('customer_id')
            ]
        ];
    }

    public function prepareForValidation(ActionRequest $request): void
    {
        $nameInput = $request->input('name');
        $nameInput = trim($nameInput);

        $nameInput = preg_replace('#^https?:?:?//+#i', '', $nameInput);

        if (preg_match('#^admin\.shopify\.com/store/([^/?\#]+)#i', $nameInput, $matches)) {
            $nameInput = $matches[1];
        }

        $nameInput = preg_replace('#/.*$#', '', $nameInput);
        $nameInput = preg_replace('/\.myshopify\.com$/i', '', $nameInput);

        $nameInput = trim($nameInput);


        $this->set('name', Str::lower($this->permanentHandle($nameInput)));
    }

    /**
     * Customers type the store name they chose, but Shopify installs the app for the store's
     * permanent handle (e.g. hekqes-nt). The token then lands on a new row nobody owns and the
     * channel waits forever, so the handle is asked for before anything is stored.
     */
    public function permanentHandle(string $name): string
    {
        if ($name === '' || !preg_match('/^[a-zA-Z0-9-]+$/', $name)) {
            return $name;
        }

        try {
            $domain = Http::timeout(10)->withOptions(['allow_redirects' => false])->get('https://'.$name.'.'.config('shopify-app.my_shopify_domain').'/meta.json')->json('myshopify_domain');
        } catch (\Throwable) {
            return $name;
        }

        if (!is_string($domain) || !preg_match('/^([a-z0-9-]+)\.myshopify\.com$/', $domain, $matches)) {
            return $name;
        }

        return $matches[1];
    }

    public function asController(ActionRequest $request): string
    {
        $this->initialisation($request);

        return ClaimShopifyUser::make()->authenticateUrl($this->customer, Str::lower($this->validatedData['name'].'.'.config('shopify-app.my_shopify_domain')));
    }
}
