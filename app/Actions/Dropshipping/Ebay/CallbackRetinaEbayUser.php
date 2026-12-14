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
                        $this->notify(true, __('This connection link is no longer valid. Go back to your channel, reload the page and connect again.'));
                    }

                    return route('retina.dropshipping.platform.ebay_callback.success');
                }

                $connectedAccount  = Arr::get($ebayUser->data, 'ebay_user');
                $authorisedAccount = $this->authorisedAccount($tokenData['access_token']);

                if (self::isAnotherAccountOnLiveChannel($ebayUser, Arr::get($authorisedAccount, 'userId'))) {
                    $this->notify(true, __('You signed in to eBay as :authorised, but this channel sells on the eBay account :connected. Sign out of eBay, sign in as :connected and connect again.', [
                        'authorised' => Arr::get($authorisedAccount, 'username') ?? Arr::get($authorisedAccount, 'userId'),
                        'connected'  => Arr::get($connectedAccount, 'username') ?? Arr::get($connectedAccount, 'userId'),
                    ]));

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
     * exist only on the first account, so every stock and price push would go to the wrong seller (PRE-194).
     */
    public static function isAnotherAccountOnLiveChannel(EbayUser $ebayUser, ?string $authorisedUserId): bool
    {
        $connectedUserId = Arr::get($ebayUser->data, 'ebay_user.userId');

        if (!$connectedUserId || !$authorisedUserId || (string) $connectedUserId === (string) $authorisedUserId) {
            return false;
        }

        $customerSalesChannel = $ebayUser->customerSalesChannel;

        return $customerSalesChannel && ($customerSalesChannel->portfolios()->exists() || $customerSalesChannel->orders()->exists());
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
