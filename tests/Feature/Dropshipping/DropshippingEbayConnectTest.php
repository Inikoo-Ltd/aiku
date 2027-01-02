<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Mon, 14 Dec 2026 16:00:00 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Catalogue\Product\StoreProduct;
use App\Actions\Catalogue\Shop\StoreShop;
use App\Actions\Catalogue\Shop\UpdateShop;
use App\Actions\CRM\Customer\StoreCustomer;
use App\Actions\Dropshipping\Ebay\AuthorizeRetinaEbayUser;
use App\Actions\Dropshipping\Ebay\CallbackRetinaEbayUser;
use App\Actions\Dropshipping\Ebay\CheckEbayChannel;
use App\Actions\Dropshipping\CustomerSalesChannel\CloseCustomerSalesChannel;
use App\Actions\Dropshipping\CustomerSalesChannel\ReopenCustomerSalesChannelPostActions;
use App\Actions\Dropshipping\Ebay\CheckEbayUserCreating;
use App\Actions\Dropshipping\Ebay\MergeEbayChannelInto;
use App\Actions\Dropshipping\Ebay\StoreEbayUser;
use App\Actions\Dropshipping\Portfolio\StorePortfolio;
use App\Actions\Maintenance\Dropshipping\RepairEbayReturnFoldedPortfolios;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Dropshipping\CustomerSalesChannelStatusEnum;
use App\Enums\Dropshipping\EbayUserStepEnum;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\Shop;
use App\Models\CRM\Customer;
use App\Models\Dropshipping\EbayUser;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

beforeAll(function () {
    loadDB();
});

beforeEach(function () {
    $this->organisation = createOrganisation();

    $shop = Shop::first();
    if (!$shop) {
        $storeData = Shop::factory()->definition();
        data_set($storeData, 'type', ShopTypeEnum::DROPSHIPPING);

        $shop = StoreShop::make()->action($this->organisation, $storeData);
    }

    $this->shop = UpdateShop::make()->action($shop, ['state' => ShopStateEnum::OPEN, 'channel_languages' => false]);
    $this->shop->update([
        'settings' => array_merge($this->shop->settings ?? [], [
            'ebay' => array_merge(Arr::get($this->shop->settings, 'ebay', []), [
                'marketplace_id' => 'EBAY_GB',
                'redirect_key'   => 'aiku-redirect',
            ])
        ])
    ]);
    $this->shop->refresh();

    list(, $this->product) = createProduct($this->shop);

    Queue::fake();
    CheckEbayChannel::mock()->shouldReceive('handle')->andReturnUsing(fn ($ebayUser) => $ebayUser->customerSalesChannel);
});

function ebayConnectCustomer(Shop $shop): Customer
{
    return StoreCustomer::make()->action($shop, Customer::factory()->definition());
}

function ebayConnectSellingChannel($ctx, Customer $customer, string $name, ?string $ebayAccountId): EbayUser
{
    $ebayUser = StoreEbayUser::make()->handle($customer, ['name' => $name]);
    $ebayUser->update([
        'settings' => ['credentials' => ['ebay_access_token' => $name.'-access', 'ebay_refresh_token' => $name.'-refresh']],
        'data'     => $ebayAccountId ? ['ebay_user' => ['userId' => $ebayAccountId, 'username' => $name]] : [],
    ]);
    StorePortfolio::make()->action($ebayUser->customerSalesChannel, $ctx->product, []);

    return $ebayUser->refresh();
}

function ebayConnectAuthorisesAs(string $ebayAccountId, string $username): void
{
    Http::fake(function ($request) use ($ebayAccountId, $username) {
        if (str_contains($request->url(), 'oauth2/token')) {
            return Http::response(['access_token' => 'new-access', 'refresh_token' => 'new-refresh', 'expires_in' => 7200]);
        }
        if (str_contains($request->url(), '/commerce/identity/')) {
            return Http::response(['userId' => $ebayAccountId, 'username' => $username]);
        }
        if (str_contains($request->url(), '/sell/inventory/v1/offer/offer-elsewhere')) {
            return Http::response(['errors' => [['errorId' => 25713, 'message' => 'This Offer is not available.']]], 404);
        }

        return Http::response([]);
    });
}

function ebayConnectNewProduct($ctx): Product
{
    $family = $ctx->shop->productCategories()->where('type', ProductCategoryTypeEnum::FAMILY)->first();

    return StoreProduct::make()->action($family, array_merge(Product::factory()->definition(), [
        'trade_units' => [['id' => $ctx->product->tradeUnits->first()->id, 'quantity' => 1]],
        'price'       => 50,
    ]));
}

function ebayConnectStateFromAuthoriseUrl(Customer $customer, EbayUser $ebayUser): string
{
    $url = AuthorizeRetinaEbayUser::make()->action($customer, ['ebay_user_id' => $ebayUser->id]);
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    return $query['state'];
}

test('the eBay callback puts the token on the row the authorise state names, not on the most recently updated row of the customer', function () {
    $customer = ebayConnectCustomer($this->shop);
    $puppy    = ebayConnectSellingChannel($this, $customer, 'puppyshop', 'EBAY-PUPPY');
    $gaia     = ebayConnectSellingChannel($this, $customer, 'gaiaspirit', 'EBAY-GAIA');

    expect($gaia->id)->not->toBe($puppy->id)
        ->and($gaia->customer_sales_channel_id)->not->toBe($puppy->customer_sales_channel_id);

    EbayUser::whereIn('id', [$puppy->id, $gaia->id])->update(['step' => EbayUserStepEnum::MARKETPLACE]);
    EbayUser::whereKey($puppy->id)->update(['updated_at' => now()->addMinute()]);

    $state = ebayConnectStateFromAuthoriseUrl($customer, $gaia);
    ebayConnectAuthorisesAs('EBAY-GAIA', 'gaiaspirit');

    CallbackRetinaEbayUser::make()->handle($customer, ['code' => 'abc', 'state' => $state]);

    $puppy->refresh();
    $gaia->refresh();

    expect(Arr::get($gaia->settings, 'credentials.ebay_access_token'))->toBe('new-access')
        ->and($gaia->step)->toBe(EbayUserStepEnum::AUTH)
        ->and(Arr::get($puppy->settings, 'credentials.ebay_access_token'))->toBe('puppyshop-access')
        ->and(Arr::get($puppy->data, 'ebay_user.userId'))->toBe('EBAY-PUPPY')
        ->and($puppy->customerSalesChannel->status)->toBe(CustomerSalesChannelStatusEnum::OPEN)
        ->and($puppy->customerSalesChannel->portfolios()->count())->toBe(1)
        ->and($gaia->customerSalesChannel->portfolios()->count())->toBe(1)
        ->and(session(CallbackRetinaEbayUser::NOTICE_SESSION_KEY))->toBeNull();
});

test('a token for another eBay account is refused on a channel that already sells on one, and the row keeps its own token', function () {
    $customer = ebayConnectCustomer($this->shop);
    $puppy    = ebayConnectSellingChannel($this, $customer, 'puppyshop', 'EBAY-PUPPY');
    $puppy->update(['step' => EbayUserStepEnum::MARKETPLACE]);

    $state = ebayConnectStateFromAuthoriseUrl($customer, $puppy);
    ebayConnectAuthorisesAs('EBAY-GAIA', 'gaiaspirit');

    expect(CallbackRetinaEbayUser::make()->handle($customer, ['code' => 'abc', 'state' => $state]))->toBe(route('retina.dropshipping.platform.ebay_callback.success'));

    $puppy->refresh();
    $notice = session(CallbackRetinaEbayUser::NOTICE_SESSION_KEY);

    expect(Arr::get($puppy->settings, 'credentials.ebay_access_token'))->toBe('puppyshop-access')
        ->and($puppy->step)->toBe(EbayUserStepEnum::MARKETPLACE)
        ->and(Arr::get($puppy->data, 'ebay_user.userId'))->toBe('EBAY-PUPPY')
        ->and($notice['refused'])->toBeTrue()
        ->and($notice['message'])->toContain('gaiaspirit')->toContain('puppyshop');
});

test('an eBay channel with listings is never folded into an open sibling of the same eBay account', function () {
    $customer = ebayConnectCustomer($this->shop);
    $sibling  = ebayConnectSellingChannel($this, $customer, 'gaiaspirit', 'EBAY-GAIA');
    $sibling->update(['step' => EbayUserStepEnum::COMPLETED]);
    $listed   = ebayConnectSellingChannel($this, $customer, 'no-identity-yet', null);
    $listed->update(['step' => EbayUserStepEnum::MARKETPLACE]);

    ebayConnectAuthorisesAs('EBAY-GAIA', 'gaiaspirit');

    CallbackRetinaEbayUser::make()->handle($customer, ['code' => 'abc', 'state' => ebayConnectStateFromAuthoriseUrl($customer, $listed)]);

    $listed->refresh();
    $sibling->refresh();

    expect($listed->customerSalesChannel->status)->toBe(CustomerSalesChannelStatusEnum::OPEN)
        ->and($listed->customerSalesChannel->platform_user_id)->toBe($listed->id)
        ->and($listed->customerSalesChannel->portfolios()->count())->toBe(1)
        ->and($sibling->customerSalesChannel->status)->toBe(CustomerSalesChannelStatusEnum::OPEN)
        ->and($sibling->customerSalesChannel->portfolios()->count())->toBe(1)
        ->and($sibling->trashed())->toBeFalse();
});

test('a new eBay channel authorised with an account the customer already sells on joins that channel and says so', function () {
    $customer = ebayConnectCustomer($this->shop);
    $selling  = ebayConnectSellingChannel($this, $customer, 'gaiaspirit', 'EBAY-GAIA');
    $selling->update(['step' => EbayUserStepEnum::COMPLETED, 'marketplace' => 'EBAY_DE']);

    $fresh  = StoreEbayUser::make()->handle($customer, ['name' => 'second-try']);
    $minted = $fresh->customerSalesChannel;

    ebayConnectAuthorisesAs('EBAY-GAIA', 'gaiaspirit');

    CallbackRetinaEbayUser::make()->handle($customer, ['code' => 'abc', 'state' => ebayConnectStateFromAuthoriseUrl($customer, $fresh)]);

    $notice = session(CallbackRetinaEbayUser::NOTICE_SESSION_KEY);

    expect($fresh->refresh()->customer_sales_channel_id)->toBe($selling->customer_sales_channel_id)
        ->and($fresh->marketplace)->toBe('EBAY_DE')
        ->and($minted->refresh()->status)->toBe(CustomerSalesChannelStatusEnum::CLOSED)
        ->and($notice['refused'])->toBeFalse()
        ->and($notice['message'])->toContain('gaiaspirit');
});

test('an eBay state that is not ours is refused and no row takes the token', function () {
    $customer = ebayConnectCustomer($this->shop);
    $waiting  = StoreEbayUser::make()->handle($customer, ['name' => 'waiting']);

    ebayConnectAuthorisesAs('EBAY-GAIA', 'gaiaspirit');

    CallbackRetinaEbayUser::make()->handle($customer, ['code' => 'abc', 'state' => base64_encode(json_encode(['customer_id' => $customer->id, 'ebay_user_id' => $waiting->id])).'.forged']);

    expect(Arr::get($waiting->refresh()->settings, 'credentials'))->toBeNull()
        ->and($waiting->step)->toBe(EbayUserStepEnum::MARKETPLACE)
        ->and(session(CallbackRetinaEbayUser::NOTICE_SESSION_KEY)['refused'])->toBeTrue();
});

test('authorising eBay only names a row of the customer itself', function () {
    $customer = ebayConnectCustomer($this->shop);
    $other    = StoreEbayUser::make()->handle(ebayConnectCustomer($this->shop), ['name' => 'not-yours']);

    expect(fn () => AuthorizeRetinaEbayUser::make()->action($customer, ['ebay_user_id' => $other->id]))->toThrow(ValidationException::class);
});

test('Continue Registration resumes the channel it was pressed on, and Add eBay never resumes or renames a channel that sells', function () {
    $customer = ebayConnectCustomer($this->shop);
    $puppy    = ebayConnectSellingChannel($this, $customer, 'puppyshop', 'EBAY-PUPPY');
    $gaia     = ebayConnectSellingChannel($this, $customer, 'gaiaspirit', 'EBAY-GAIA');
    EbayUser::whereIn('id', [$puppy->id, $gaia->id])->update(['step' => EbayUserStepEnum::MARKETPLACE]);
    EbayUser::whereKey($puppy->id)->update(['updated_at' => now()->addMinute()]);

    expect(CheckEbayUserCreating::make()->handle($customer, $gaia->customer_sales_channel_id)?->id)->toBe($gaia->id)
        ->and(CheckEbayUserCreating::make()->handle($customer, $puppy->customer_sales_channel_id)?->id)->toBe($puppy->id)
        ->and(CheckEbayUserCreating::make()->handle(ebayConnectCustomer($this->shop), $gaia->customer_sales_channel_id))->toBeNull()
        ->and(CheckEbayUserCreating::make()->handle($customer))->toBeNull();

    $new = StoreEbayUser::make()->handle($customer, ['name' => 'third-store']);

    expect($new->id)->not->toBeIn([$puppy->id, $gaia->id])
        ->and($puppy->refresh()->customerSalesChannel->name)->toBe('puppyshop')
        ->and($gaia->refresh()->customerSalesChannel->name)->toBe('gaiaspirit')
        ->and(CheckEbayUserCreating::make()->handle($customer)?->id)->toBe($new->id);
});

test('the folded portfolios go back to their closed channel, which the next authorisation of its own account reopens with them', function () {
    $customer = ebayConnectCustomer($this->shop);

    $earlier = StoreEbayUser::make()->handle($customer, ['name' => 'puppyshop-first-try']);
    $earlier->update(['data' => ['ebay_user' => ['userId' => 'EBAY-PUPPY', 'username' => 'puppyshop']]]);
    CloseCustomerSalesChannel::run($earlier->customerSalesChannel);

    $puppy        = ebayConnectSellingChannel($this, $customer, 'puppyshop', 'EBAY-PUPPY');
    $gaia         = ebayConnectSellingChannel($this, $customer, 'gaiaspirit', 'EBAY-GAIA');
    $puppyChannel = $puppy->customerSalesChannel;
    $gaiaChannel  = $gaia->customerSalesChannel;
    $family       = $this->shop->productCategories()->where('type', ProductCategoryTypeEnum::FAMILY)->first();
    $puppyOnly    = StorePortfolio::make()->action($puppyChannel, StoreProduct::make()->action($family, array_merge(Product::factory()->definition(), [
        'trade_units' => [['id' => $this->product->tradeUnits->first()->id, 'quantity' => 1]],
        'price'       => 50,
    ])), []);
    $gaiaOwn      = $gaiaChannel->portfolios()->first();

    $puppy->update(['customer_sales_channel_id' => $gaiaChannel->id, 'data' => ['ebay_user' => ['userId' => 'EBAY-GAIA', 'username' => 'gaiaspirit']]]);
    $gaia->update(['customer_sales_channel_id' => $puppyChannel->id]);
    $gaiaChannel->update(['platform_user_id' => $puppy->id]);
    $puppyChannel->update(['platform_user_id' => $gaia->id]);
    MergeEbayChannelInto::run($puppyChannel->refresh(), $gaiaChannel->refresh());

    expect($puppyChannel->refresh()->status)->toBe(CustomerSalesChannelStatusEnum::CLOSED)
        ->and($puppyOnly->refresh()->customer_sales_channel_id)->toBe($gaiaChannel->id);

    $preview = RepairEbayReturnFoldedPortfolios::make()->handle($gaiaChannel, $puppyChannel, 'EBAY-PUPPY', [$puppyOnly->id, $gaiaOwn->id + 1000000], dryRun: true);

    expect($preview['moved'])->toBe([$puppyOnly->id])
        ->and($preview['target_open'])->toBeFalse()
        ->and($preview['ebay_user_id'])->toBe($gaia->id)
        ->and($preview['account'])->toBe(['userId' => 'EBAY-PUPPY', 'username' => 'puppyshop'])
        ->and($puppyOnly->refresh()->customer_sales_channel_id)->toBe($gaiaChannel->id);

    RepairEbayReturnFoldedPortfolios::make()->handle($gaiaChannel, $puppyChannel, 'EBAY-PUPPY', [$puppyOnly->id]);

    expect($puppyOnly->refresh()->customer_sales_channel_id)->toBe($puppyChannel->id)
        ->and($puppyOnly->status)->toBeFalse()
        ->and($gaiaChannel->refresh()->portfolios()->pluck('id')->all())->toBe([$gaiaOwn->id])
        ->and(Arr::get(EbayUser::withTrashed()->find($gaia->id)->data, 'ebay_user.userId'))->toBe('EBAY-PUPPY');

    $reconnecting = StoreEbayUser::make()->handle($customer, ['name' => 'puppyshop-again']);
    $closedAt     = $puppyChannel->refresh()->closed_at;
    ebayConnectAuthorisesAs('EBAY-PUPPY', 'puppyshop');

    CallbackRetinaEbayUser::make()->handle($customer, ['code' => 'abc', 'state' => ebayConnectStateFromAuthoriseUrl($customer, $reconnecting)]);

    $puppyChannel->refresh();

    expect($puppyOnly->refresh()->status)->toBeFalse();
    ReopenCustomerSalesChannelPostActions::assertPushed(
        fn ($job, array $arguments) => $arguments[0]->id === $puppyChannel->id && $arguments[1]?->equalTo($closedAt)
    );

    ReopenCustomerSalesChannelPostActions::run($puppyChannel, $closedAt);

    expect($reconnecting->refresh()->customer_sales_channel_id)->toBe($puppyChannel->id)
        ->and(Arr::get($reconnecting->settings, 'credentials.ebay_access_token'))->toBe('new-access')
        ->and($puppyChannel->status)->toBe(CustomerSalesChannelStatusEnum::OPEN)
        ->and($puppyChannel->name)->toBe('puppyshop')
        ->and($puppyOnly->refresh()->status)->toBeTrue()
        ->and($puppyOnly->customer_sales_channel_id)->toBe($puppyChannel->id)
        ->and($gaiaChannel->refresh()->status)->toBe(CustomerSalesChannelStatusEnum::OPEN)
        ->and($gaiaChannel->portfolios()->pluck('id')->all())->toBe([$gaiaOwn->id])
        ->and($earlier->customerSalesChannel->refresh()->status)->toBe(CustomerSalesChannelStatusEnum::CLOSED);
});

test('folded portfolios move to the open channel the customer reconnected their account on, keeping their status, with the selling settings of the channel they sold on', function () {
    $customer = ebayConnectCustomer($this->shop);

    $original        = ebayConnectSellingChannel($this, $customer, 'puppyshop', 'EBAY-PUPPY');
    $originalChannel = $original->customerSalesChannel;
    $originalChannel->update([
        'settings'               => array_merge($originalChannel->settings ?? [], ['pricing' => ['type' => 'fixed', 'value' => 5], 'do_not_update_prices' => false]),
        'max_quantity_advertise' => 3,
    ]);

    $gaia        = ebayConnectSellingChannel($this, $customer, 'gaiaspirit', 'EBAY-GAIA');
    $gaiaChannel = $gaia->customerSalesChannel;
    $gaiaOwn     = $gaiaChannel->portfolios()->first();
    $folded      = StorePortfolio::make()->action($gaiaChannel, ebayConnectNewProduct($this), []);
    CloseCustomerSalesChannel::run($originalChannel->refresh());

    $reconnected        = StoreEbayUser::make()->handle($customer, ['name' => 'koraessencestore']);
    $reconnectedChannel = $reconnected->customerSalesChannel;
    $reconnected->update(['step' => EbayUserStepEnum::COMPLETED, 'data' => ['ebay_user' => ['userId' => 'EBAY-PUPPY', 'username' => 'koraessencestore']]]);
    $reconnectedChannel->update([
        'settings'               => array_merge($reconnectedChannel->settings ?? [], ['pricing' => ['type' => 'fixed', 'value' => 0], 'do_not_update_prices' => false]),
        'max_quantity_advertise' => 0,
    ]);

    $preview = RepairEbayReturnFoldedPortfolios::make()->handle($gaiaChannel, $reconnectedChannel->refresh(), 'EBAY-PUPPY', [$folded->id], $originalChannel->refresh(), dryRun: true);

    expect($preview['moved'])->toBe([$folded->id])
        ->and($preview['target_open'])->toBeTrue()
        ->and($preview['ebay_user_id'])->toBe($reconnected->id)
        ->and($preview['settings']['settings.pricing'])->toBe([['type' => 'fixed', 'value' => 0], ['type' => 'fixed', 'value' => 5]])
        ->and($preview['settings']['max_quantity_advertise'])->toBe([0, 3])
        ->and($folded->refresh()->customer_sales_channel_id)->toBe($gaiaChannel->id)
        ->and($reconnectedChannel->refresh()->max_quantity_advertise)->toBe(0);

    RepairEbayReturnFoldedPortfolios::make()->handle($gaiaChannel, $reconnectedChannel, 'EBAY-PUPPY', [$folded->id], $originalChannel);

    $reconnectedChannel->refresh();

    expect($folded->refresh()->customer_sales_channel_id)->toBe($reconnectedChannel->id)
        ->and($folded->status)->toBeTrue()
        ->and($reconnectedChannel->status)->toBe(CustomerSalesChannelStatusEnum::OPEN)
        ->and(Arr::get($reconnectedChannel->settings, 'pricing'))->toBe(['type' => 'fixed', 'value' => 5])
        ->and($reconnectedChannel->max_quantity_advertise)->toBe(3)
        ->and($reconnectedChannel->number_portfolios)->toBe(1)
        ->and($gaiaChannel->refresh()->portfolios()->pluck('id')->all())->toBe([$gaiaOwn->id])
        ->and(Arr::get($reconnected->refresh()->data, 'ebay_user.username'))->toBe('koraessencestore');
});

test('returning folded portfolios refuses a target on another eBay account, an account the customer never authorised, and an account open on a second channel', function () {
    $customer = ebayConnectCustomer($this->shop);
    $puppy    = ebayConnectSellingChannel($this, $customer, 'puppyshop', 'EBAY-PUPPY');
    $gaia     = ebayConnectSellingChannel($this, $customer, 'gaiaspirit', 'EBAY-GAIA');

    expect(fn () => RepairEbayReturnFoldedPortfolios::make()->handle($gaia->customerSalesChannel, $puppy->customerSalesChannel, 'EBAY-GAIA', [], dryRun: true))
        ->toThrow(RuntimeException::class, 'sells on the eBay account EBAY-PUPPY, not EBAY-GAIA');

    CloseCustomerSalesChannel::run($puppy->customerSalesChannel);

    expect(fn () => RepairEbayReturnFoldedPortfolios::make()->handle($gaia->customerSalesChannel, $puppy->customerSalesChannel->refresh(), 'EBAY-STRANGER', [], dryRun: true))
        ->toThrow(RuntimeException::class, 'never authorised');

    ebayConnectSellingChannel($this, $customer, 'puppyshop-again', 'EBAY-PUPPY');

    expect(fn () => RepairEbayReturnFoldedPortfolios::make()->handle($gaia->customerSalesChannel, $puppy->customerSalesChannel->refresh(), 'EBAY-PUPPY', [], dryRun: true))
        ->toThrow(RuntimeException::class, 'is open on the eBay account EBAY-PUPPY too');
});

test('a channel whose eBay row never recorded its account refuses a token whose account does not hold its offers, and takes one that does', function () {
    $customer = ebayConnectCustomer($this->shop);

    $elsewhere = ebayConnectSellingChannel($this, $customer, 'no-identity-elsewhere', null);
    $elsewhere->update(['step' => EbayUserStepEnum::MARKETPLACE]);
    $elsewhere->customerSalesChannel->portfolios()->update(['platform_product_id' => 'offer-elsewhere-1', 'platform_status' => true]);

    ebayConnectAuthorisesAs('EBAY-GAIA', 'gaiaspirit');

    CallbackRetinaEbayUser::make()->handle($customer, ['code' => 'abc', 'state' => ebayConnectStateFromAuthoriseUrl($customer, $elsewhere)]);

    $notice = session(CallbackRetinaEbayUser::NOTICE_SESSION_KEY);

    expect(Arr::get($elsewhere->refresh()->settings, 'credentials.ebay_access_token'))->toBe('no-identity-elsewhere-access')
        ->and($elsewhere->step)->toBe(EbayUserStepEnum::MARKETPLACE)
        ->and($notice['refused'])->toBeTrue()
        ->and($notice['message'])->toContain('gaiaspirit');

    session()->forget(CallbackRetinaEbayUser::NOTICE_SESSION_KEY);

    $here = ebayConnectSellingChannel($this, $customer, 'no-identity-here', null);
    $here->update(['step' => EbayUserStepEnum::MARKETPLACE]);
    $here->customerSalesChannel->portfolios()->update(['platform_product_id' => 'offer-here-1', 'platform_status' => true]);

    CallbackRetinaEbayUser::make()->handle($customer, ['code' => 'abc', 'state' => ebayConnectStateFromAuthoriseUrl($customer, $here)]);

    expect(Arr::get($here->refresh()->settings, 'credentials.ebay_access_token'))->toBe('new-access')
        ->and(Arr::get($here->data, 'ebay_user.userId'))->toBe('EBAY-GAIA')
        ->and(session(CallbackRetinaEbayUser::NOTICE_SESSION_KEY))->toBeNull();
});

test('an eBay code that was already used or expired tells the customer to connect again, any other refusal still fails', function () {
    $customer = ebayConnectCustomer($this->shop);
    $ebayUser = ebayConnectSellingChannel($this, $customer, 'usedcode', 'EBAY-USED');
    $state    = ebayConnectStateFromAuthoriseUrl($customer, $ebayUser);

    Http::fake(['*' => Http::sequence()
        ->push(['error' => 'invalid_grant', 'error_description' => 'the provided authorization grant code is invalid or was issued to another client'], 400)
        ->push(['error' => 'invalid_client'], 401)]);

    expect(CallbackRetinaEbayUser::make()->handle($customer, ['code' => 'used', 'state' => $state]))->toBe(route('retina.dropshipping.platform.ebay_callback.success'))
        ->and(session(CallbackRetinaEbayUser::NOTICE_SESSION_KEY)['refused'])->toBeTrue()
        ->and(Arr::get($ebayUser->refresh()->settings, 'credentials.ebay_access_token'))->toBe('usedcode-access')
        ->and(fn () => CallbackRetinaEbayUser::make()->handle($customer, ['code' => 'abc', 'state' => $state]))->toThrow(Exception::class, 'invalid_client');
});
