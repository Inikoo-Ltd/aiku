<?php

/*
 * author Arya Permana - Kirin
 * created on 09-06-2025-11h-47m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Dropshipping\Ebay;

use App\Actions\Dropshipping\Ebay\Traits\WithEbayApiRequest;
use App\Actions\Dropshipping\WithSignedConnectToken;
use App\Actions\RetinaAction;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Dropshipping\EbayUserStepEnum;
use App\Models\CRM\Customer;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\EbayUser;
use Exception;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;
use Symfony\Component\HttpFoundation\Response;

class CallbackRetinaEbayUser extends RetinaAction
{
    use AsAction;
    use WithAttributes;
    use WithActionUpdate;
    use WithEbayApiRequest;
    use WithSignedConnectToken;

    public const string STATE_PURPOSE = 'ebay-state';

    public const string NOTICE_SESSION_KEY = 'ebay_connect_notice';

    public const int OFFERS_TO_ASK = 3;

    /**
     * The state names the eBay row the customer started from (the create wizard, Continue Registration or
     * Reconnect), so the token lands on that row and never on whichever row of the customer was touched last
     * (PRE-194). No state at all is a tab opened before the state existed: the newest row waiting for eBay.
     *
     * @throws \Illuminate\Http\Client\ConnectionException
     */
    public function handle(Customer $customer, array $modelData): string
    {
        $this->customer = $customer;
        $config         = $this->getEbayConfig();

        try {
            $response = Http::asForm()->withHeaders([
                'Authorization' => 'Basic ' . base64_encode($config['client_id'] . ':' . $config['client_secret'])
            ])->post($this->getEbayTokenUrl(), [
                'grant_type' => 'authorization_code',
                'code' => Arr::get($modelData, 'code'),
                'redirect_uri' => $config['redirect_uri']
            ]);

            if ($response->successful()) {
                $tokenData = $response->json();

                $state    = Arr::get($modelData, 'state');
                $ebayUser = $state ? $this->ebayUserFromState($customer, $state) : self::newestRowWaitingForEbay($customer);

                if (! $ebayUser) {
                    if ($state) {
                        Log::warning('eBay authorisation refused: the state is not one we signed, or it expired', ['customer_id' => $customer->id]);
                        $this->notifyLinkNoLongerValid();
                    }

                    return route('retina.dropshipping.platform.ebay_callback.success');
                }

                if ($refusal = $this->anotherAccountRefusal($ebayUser, $tokenData['access_token'])) {
                    $this->notify(true, $refusal);

                    return route('retina.dropshipping.platform.ebay_callback.success');
                }

                $startedOnChannelId = $ebayUser->customer_sales_channel_id;

                $ebayUser = UpdateEbayUser::run($ebayUser, [
                        'step' => EbayUserStepEnum::AUTH,
                        'settings' => [
                            'credentials' => [
                                'ebay_access_token' => $tokenData['access_token'],
                                'ebay_refresh_token' => $tokenData['refresh_token'],
                                'ebay_token_expires_at' => now()->addSeconds($tokenData['expires_in'])
                            ]
                        ]
                    ]);

                $customerSalesChannel = ReconnectEbayChannel::run($ebayUser);

                if ($customerSalesChannel && $customerSalesChannel->id !== $startedOnChannelId) {
                    $this->notify(false, __('This eBay account was already connected to your channel :channel, so we connected that channel again instead of opening a new one.', [
                        'channel' => $customerSalesChannel->name,
                    ]));
                }

                UpdateEbayUserData::make()->restoreLocation($ebayUser->refresh());

                CheckEbayChannel::run($ebayUser);

                $routeName = match ($ebayUser->customer->is_fulfilment) {
                    true => 'retina.fulfilment.dropshipping.customer_sales_channels.show',
                    default => 'retina.dropshipping.platform.ebay_callback.success'
                };

                return route($routeName);
            }

            if ($response->status() === 400 && $response->json('error') === 'invalid_grant') {
                $this->notifyLinkNoLongerValid();

                return route('retina.dropshipping.platform.ebay_callback.success');
            }

            throw new Exception('Failed to exchange code for token: ' . $response->body());
        } catch (Exception $e) {
            Log::error('eBay OAuth Token Exchange Error: ' . $e->getMessage());
            throw $e;
        }
    }

    public function stateFor(EbayUser $ebayUser): string
    {
        return $this->signConnectToken(self::STATE_PURPOSE, [
            'customer_id'  => $ebayUser->customer_id,
            'ebay_user_id' => $ebayUser->id,
        ]);
    }

    private function ebayUserFromState(Customer $customer, string $state): ?EbayUser
    {
        $payload = $this->readConnectToken(self::STATE_PURPOSE, $state);

        if ((int) Arr::get($payload, 'customer_id') !== $customer->id) {
            return null;
        }

        return EbayUser::where('customer_id', $customer->id)->find(Arr::get($payload, 'ebay_user_id'));
    }

    private static function newestRowWaitingForEbay(Customer $customer): ?EbayUser
    {
        return EbayUser::where('customer_id', $customer->id)
            ->where('step', EbayUserStepEnum::MARKETPLACE)
            ->orderBy('updated_at', 'desc')
            ->first();
    }

    /**
     * Asked with the new token alone, before it is stored, so a refused token never replaces the row's own.
     *
     * @return array{userId?: string, username?: string}
     */
    private function authorisedAccount(string $accessToken): array
    {
        try {
            $response = Http::withHeaders($this->identityUserHeaders($accessToken))->get($this->identityUserUrl());
        } catch (Exception $e) {
            Log::warning('eBay identity of a new token could not be read: '.$e->getMessage());

            return [];
        }

        return $response->successful() ? (array) $response->json() : [];
    }

    /**
     * A channel that already sells on one eBay account never takes a token for another: its listings and offers
     * exist only on the first account, so every stock and price push would go to the wrong seller (PRE-194). The
     * account is the one stored on the row. A row that never stored one (on prod, 15 Dec 2026, 814 open channels
     * with portfolios, all waiting for a reconnect) is checked by asking eBay, with the new token, for the
     * channel's own offers. Anything eBay does not answer clearly lets the token through, as before.
     */
    private function anotherAccountRefusal(EbayUser $ebayUser, string $accessToken): ?string
    {
        $customerSalesChannel = $ebayUser->customerSalesChannel;

        if (!$customerSalesChannel || (!$customerSalesChannel->portfolios()->exists() && !$customerSalesChannel->orders()->exists())) {
            return null;
        }

        $authorisedAccount = $this->authorisedAccount($accessToken);
        $authorisedName    = Arr::get($authorisedAccount, 'username') ?? Arr::get($authorisedAccount, 'userId') ?? '?';
        $connectedAccount  = Arr::get($ebayUser->data, 'ebay_user');

        if (Arr::get($connectedAccount, 'userId')) {
            if (!Arr::get($authorisedAccount, 'userId') || (string) Arr::get($connectedAccount, 'userId') === (string) Arr::get($authorisedAccount, 'userId')) {
                return null;
            }

            return __('You signed in to eBay as :authorised, but this channel sells on the eBay account :connected. Sign out of eBay, sign in as :connected and connect again.', [
                'authorised' => $authorisedName,
                'connected'  => Arr::get($connectedAccount, 'username') ?? Arr::get($connectedAccount, 'userId'),
            ]);
        }

        if ($this->offersAreOnAnotherAccount($customerSalesChannel, $accessToken)) {
            return __('You signed in to eBay as :authorised, but the listings of this channel are on another eBay account. Sign out of eBay, sign in to the account this channel sells on and connect again.', [
                'authorised' => $authorisedName,
            ]);
        }

        return null;
    }

    /**
     * An offer id exists only on the account that created it: eBay answers 404 for it on any other. Several are
     * asked, because an offer the seller deleted is a 404 on the right account too.
     */
    private function offersAreOnAnotherAccount(CustomerSalesChannel $customerSalesChannel, string $accessToken): bool
    {
        $offerIds = $customerSalesChannel->portfolios()
            ->where('platform_status', true)
            ->whereNotNull('platform_product_id')
            ->latest('updated_at')
            ->limit(self::OFFERS_TO_ASK)
            ->pluck('platform_product_id');

        if ($offerIds->isEmpty()) {
            return false;
        }

        foreach ($offerIds as $offerId) {
            try {
                $response = Http::withHeaders($this->identityUserHeaders($accessToken))->get($this->getEbayBaseUrl().'/sell/inventory/v1/offer/'.rawurlencode($offerId));
            } catch (Exception $e) {
                Log::warning('eBay offer could not be read with a new token: '.$e->getMessage());

                return false;
            }

            if ($response->status() !== 404) {
                return false;
            }
        }

        return true;
    }

    private function notifyLinkNoLongerValid(): void
    {
        $this->notify(true, __('This connection link is no longer valid. Go back to your channel, reload the page and connect again.'));
    }

    private function notify(bool $refused, string $message): void
    {
        session()->flash(self::NOTICE_SESSION_KEY, ['refused' => $refused, 'message' => $message]);
    }

    public function htmlResponse(string $url): Response
    {
        return redirect($url);
    }

    public function asController(ActionRequest $request): string
    {
        $this->initialisation($request);

        return $this->handle($request->user()->customer, $request->all());
    }
}
