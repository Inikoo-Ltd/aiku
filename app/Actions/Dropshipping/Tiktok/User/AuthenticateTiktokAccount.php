<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Mon, 10 Mar 2025 16:53:20 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Tiktok\User;

use App\Actions\Dropshipping\WithSignedConnectToken;
use App\Actions\OrgAction;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Models\CRM\Customer;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\Platform;
use App\Models\Dropshipping\TiktokUser;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;

class AuthenticateTiktokAccount extends OrgAction
{
    use AsAction;
    use WithAttributes;
    use WithActionUpdate;
    use WithSignedConnectToken;

    public const string STATE_PURPOSE = 'tiktok-state';
    public const string ONBOARDING_CODE_PURPOSE = 'tiktok-onboarding-code';

    /**
     * The callback has no session, so the state is the only thing that says which customer started
     * the connection: it is honoured only when we signed it. No state at all is a seller who
     * authorised from TikTok before having an account, kept without a customer until they sign in.
     */
    public function handle(array $modelData): RedirectResponse|string
    {
        try {
            $customer = null;
            $state    = [];
            if (Arr::get($modelData, 'state')) {
                $state    = $this->readConnectToken(self::STATE_PURPOSE, Arr::get($modelData, 'state')) ?? [];
                $customer = Customer::find(Arr::get($state, 'customer_id'));

                if (!$customer) {
                    Log::warning('TikTok authorisation refused: the state is not one we signed, or it expired', ['state_length' => strlen((string) Arr::get($modelData, 'state'))]);

                    return $this->redirectToOnboarding(__('This connection link is no longer valid. Go back to your account, reload the page and connect again.'));
                }
            }

            $platform = Platform::where('type', PlatformTypeEnum::TIKTOK->value)->first();
            $response = Http::get(config('services.tiktok.auth_url')."/api/v2/token/get", [
                'app_key' => config('services.tiktok.client_id'),
                'app_secret' => config('services.tiktok.client_secret'),
                'auth_code' => Arr::get($modelData, 'code'),
                'grant_type' => 'authorized_code'
            ]);

            $data = json_decode($response->getBody(), true);

            if (isset($data['data']['access_token'])) {
                $userData = $data['data'];

                if (isset($userData)) {
                    $userData = [
                        'tiktok_id' => $userData['open_id'],
                        'name' => $userData['seller_name'],
                        'username' => $userData['seller_name'],
                        'access_token' => $userData['access_token'],
                        'access_token_expire_in' => $userData['access_token_expire_in'],
                        'refresh_token' => $userData['refresh_token'],
                        'refresh_token_expire_in' => $userData['refresh_token_expire_in'],
                        'platform_id' => $platform->id
                    ];

                    $tiktokUser = $customer ? $this->tiktokUserForIntent($customer, $userData, $state) : null;

                    $tiktokUser ??= TiktokUser::withTrashed()
                        ->where('customer_id', $customer?->id)
                        ->where('tiktok_id', $userData['tiktok_id'])
                        ->orderByRaw('deleted_at is null desc')
                        ->orderByDesc('id')
                        ->first();

                    if ($tiktokUser?->trashed()) {
                        $tiktokUser = $customer?->id ? ReconnectTiktokUser::run($tiktokUser) : null;
                    }

                    if (!$tiktokUser && $customer?->id) {
                        $tiktokUser = StoreTiktokUser::make()->action($customer, $userData);
                    } elseif (!$tiktokUser && $customer === null) {
                        $tiktokUser = TiktokUser::create($userData);
                    }

                    if ($customer?->id) {
                        $tiktokUser = UpdateTiktokUser::make()->action($tiktokUser, $userData);
                    }

                    SaveShopDataTiktokChannel::run($tiktokUser);
                    $tiktokUser->refresh();

                    if ($customer?->id) {
                        CheckTiktokChannel::run($tiktokUser);
                        $this->updateSiblingShops($tiktokUser, $userData);
                        Cache::put(self::connectingCacheKey($customer), $tiktokUser->id, now()->addDay());
                    }

                    $model = $tiktokUser;
                } else {
                    $model = __('Something went wrong.');
                }

            } else {
                $model = __('tiktok.access_token');
            }

            return $this->redirectToOnboarding($model);

        } catch (\Exception $e) {
            Log::error('API Request failed: ' . $e->getMessage());

            return $e->getMessage();
        }
    }

    private function redirectToOnboarding(TiktokUser|string $model): RedirectResponse
    {
        return redirect()->route('aiku-public.tiktok.onboarding', [
            'tiktok_code' => $this->signConnectToken(self::ONBOARDING_CODE_PURPOSE, [
                'tiktok_user_id' => $model instanceof TiktokUser ? $model->id : null,
                'message' => $model instanceof TiktokUser ? null : $model
            ])
        ]);
    }

    /**
     * One TikTok seller login authorises every regional shop of the account at once (Sell Across
     * Europe), and each shop is its own channel. The state says why the seller went to TikTok: to
     * add a shop (create page) or to reconnect one channel. Without saying, the newest row of the
     * seller is taken, as before.
     */
    public function redirectToTikTok(Customer $customer, ?CustomerSalesChannel $reconnecting = null): string
    {
        $clientId = config('services.tiktok.client_id');
        $redirectUri = route('webhooks.tiktok.callback');
        $state = $this->signConnectToken(self::STATE_PURPOSE, $reconnecting
            ? ['customer_id' => $customer->id, 'customer_sales_channel_id' => $reconnecting->id]
            : ['customer_id' => $customer->id, 'new_shop' => true]);

        return config('services.tiktok.auth_url')."/oauth/authorize?app_key={$clientId}&state={$state}&redirect_uri={$redirectUri}";
    }

    /**
     * null leaves the choice to the newest row of the seller (or a new one when there is none).
     */
    private function tiktokUserForIntent(Customer $customer, array $userData, array $state): ?TiktokUser
    {
        if ($customerSalesChannelId = Arr::get($state, 'customer_sales_channel_id')) {
            return TiktokUser::withTrashed()
                ->where('customer_id', $customer->id)
                ->where('tiktok_id', $userData['tiktok_id'])
                ->where('customer_sales_channel_id', $customerSalesChannelId)
                ->first();
        }

        if (!Arr::get($state, 'new_shop')) {
            return null;
        }

        $liveTiktokUsers = TiktokUser::where('customer_id', $customer->id)
            ->where('tiktok_id', $userData['tiktok_id'])
            ->orderByDesc('id')
            ->get();

        if ($liveTiktokUsers->isEmpty()) {
            return null;
        }

        if ($withoutShop = $liveTiktokUsers->firstWhere('tiktok_shop_id', null)) {
            return $withoutShop;
        }

        $authorizedShops = Arr::get($liveTiktokUsers->first()->fill(Arr::only($userData, ['access_token', 'access_token_expire_in']))->getAuthorizedShop(), 'data.shops');

        if (!is_array($authorizedShops) || array_diff(Arr::pluck($authorizedShops, 'id'), $liveTiktokUsers->pluck('tiktok_shop_id')->all()) === []) {
            return null;
        }

        return StoreTiktokUser::make()->action($customer, $userData);
    }

    /**
     * The other shops of the seller get the new tokens; one whose channel was disconnected (its
     * authorisation had run out) is checked again so it comes back without its own reconnect.
     */
    private function updateSiblingShops(TiktokUser $tiktokUser, array $userData): void
    {
        $siblings = TiktokUser::where('customer_id', $tiktokUser->customer_id)
            ->where('tiktok_id', $tiktokUser->tiktok_id)
            ->whereNot('id', $tiktokUser->id)
            ->get();

        foreach ($siblings as $sibling) {
            $sibling->update(Arr::only($userData, ['access_token', 'access_token_expire_in', 'refresh_token', 'refresh_token_expire_in']));

            if ($sibling->customerSalesChannel && !$sibling->customerSalesChannel->platform_status) {
                CheckTiktokChannel::run($sibling);
            }
        }
    }

    public static function connectingCacheKey(Customer $customer): string
    {
        return 'tiktok-connecting-'.$customer->id;
    }

    public function checkIsAuthenticated(TiktokUser $tiktokUser): bool
    {
        return $tiktokUser->customerSalesChannel->platform_status;
    }

    public function checkIsAuthenticatedExpired(TiktokUser $tiktokUser): bool
    {
        return now()->greaterThanOrEqualTo(Carbon::createFromTimestamp($tiktokUser->access_token_expire_in));
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string'],
            'state' => ['nullable', 'string']
        ];
    }
    public function getAccessTokenViaRefreshToken(TiktokUser $tiktokUser): void
    {
        if ($this->isAuthorisationExpired($tiktokUser)) {
            $this->markChannelDisconnected($tiktokUser);

            return;
        }

        $response = Http::get(config('services.tiktok.auth_url')."/api/v2/token/refresh", [
            'app_key' => config('services.tiktok.client_id'),
            'app_secret' => config('services.tiktok.client_secret'),
            'refresh_token' => $tiktokUser->refresh_token,
            'grant_type' => 'refresh_token'
        ]);

        $accessToken = Arr::get($response->json(), 'data.access_token');

        if (blank($accessToken)) {
            Log::warning('TikTok token refresh failed, keeping the current tokens', [
                'tiktok_user_id' => $tiktokUser->id,
                'status'         => $response->status(),
                'message'        => Arr::get($response->json(), 'message')
            ]);

            return;
        }

        UpdateTiktokUser::run($tiktokUser, [
            'access_token' => $accessToken,
            'access_token_expire_in' => Arr::get($response->json(), 'data.access_token_expire_in'),
            'refresh_token' => Arr::get($response->json(), 'data.refresh_token'),
            'refresh_token_expire_in' => Arr::get($response->json(), 'data.refresh_token_expire_in')
        ]);
    }

    /**
     * The seller chooses how long the authorisation lasts when they connect (from a day to years):
     * refresh_token_expire_in is that deadline, and refreshing does not extend it. After it only a
     * new authorisation from the seller works.
     */
    public function isAuthorisationExpired(TiktokUser $tiktokUser): bool
    {
        return $tiktokUser->refresh_token_expire_in && now()->timestamp >= (int) $tiktokUser->refresh_token_expire_in;
    }

    private function markChannelDisconnected(TiktokUser $tiktokUser): void
    {
        $customerSalesChannel = $tiktokUser->customerSalesChannel;

        if (!$customerSalesChannel?->platform_status) {
            return;
        }

        Log::warning('TikTok authorisation expired, channel marked disconnected', [
            'tiktok_user_id'            => $tiktokUser->id,
            'customer_sales_channel_id' => $customerSalesChannel->id,
        ]);

        $customerSalesChannel->update(['platform_status' => false]);
    }

    public string $commandSignature = 'getAccessTokenViaRefreshToken {tiktokUser}';

    public function asCommand(Command $command)
    {
        $tiktokUser = TiktokUser::find($command->argument('tiktokUser'));

        $this->getAccessTokenViaRefreshToken($tiktokUser);
    }

    public function asController(ActionRequest $request): RedirectResponse|string
    {
        $this->fillFromRequest($request);
        $validatedData = $this->validateAttributes();

        return $this->handle($validatedData);
    }
}
