<?php

/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Wix\User;

use App\Actions\Dropshipping\Wix\Traits\WithWixApiServices;
use App\Actions\Dropshipping\Wix\Webhooks\HandleWixAppInstanceInstalled;
use App\Actions\Dropshipping\WithSignedConnectToken;
use App\Actions\OrgAction;
use App\Models\CRM\Customer;
use App\Models\Dropshipping\WixUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class AuthenticateWixAccount extends OrgAction
{
    use AsAction;
    use WithAttributes;
    use WithWixApiServices;
    use WithSignedConnectToken;

    public const string STATE_PURPOSE = 'wix-state';

    /**
     * @throws ValidationException
     */
    public function handle(array $modelData, ?Customer $customer = null): RedirectResponse|string|null
    {
        try {
            $instancePayload = $this->verifySignedInstance(
                Arr::get($modelData, 'instance') ?? Arr::get($modelData, 'signedInstance')
            );

            if (!$instancePayload) {
                throw ValidationException::withMessages([
                    'message' => __('Wix sent an instance we could not verify')
                ]);
            }

            $instanceId = Arr::get($instancePayload, 'instanceId');

            if (!$instanceId) {
                throw ValidationException::withMessages([
                    'message' => __('Wix did not identify the installed site')
                ]);
            }

            $tokenData   = $this->createAccessToken($instanceId);
            $accessToken = Arr::get($tokenData, 'access_token');

            if (!$accessToken) {
                throw ValidationException::withMessages([
                    'message' => Arr::get($tokenData, 'message', __('Wix did not issue an access token'))
                ]);
            }

            $appInstance = $this->getInstanceFromApi($accessToken);

            $userData = [
                'wix_site_id'            => Arr::get($appInstance, 'site.siteId'),
                'name'                   => Arr::get($appInstance, 'site.siteDisplayName') ?: $instanceId,
                'email'                  => Arr::get($appInstance, 'site.ownerInfo.email'),
                'site_url'               => Arr::get($appInstance, 'site.url'),
                'access_token'           => $accessToken,
                'access_token_expire_in' => $this->wixAccessTokenExpiry($tokenData),
            ];

            // The lock wraps the transaction so the install webhook only looks once this row is committed.
            return HandleWixAppInstanceInstalled::lockInstance(
                $instanceId,
                fn () => DB::transaction(fn () => $this->linkInstance($instanceId, $userData, $customer))
            );
        } catch (\Exception $e) {
            \Sentry::captureException($e);

            if ($e instanceof ValidationException && $e->getMessage()) {
                return e($e->getMessage());
            }

            return __('The Wix installation was not completed');
        }
    }

    /**
     * @throws ValidationException
     */
    private function linkInstance(string $instanceId, array $userData, ?Customer $customer): ?RedirectResponse
    {
        $wixUsers = WixUser::where('wix_instance_id', $instanceId)
            ->orderByRaw('customer_id IS NULL')
            ->orderBy('id')
            ->get();

        if ($customer) {
            $wixUser = $wixUsers->firstWhere('customer_id', $customer->id);

            // A site sends its orders to one channel, so a second account may not link it (PRE-43).
            if (!$wixUser && $wixUsers->whereNotNull('customer_id')->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'message' => __('This Wix site is already connected to another account. Close the Wix channel in that account, then install the app again.')
                ]);
            }

            $wixUser ??= $wixUsers->first();
        } else {
            $wixUser  = $wixUsers->first();
            $customer = $wixUser?->customer;
        }

        if (!$wixUser && !$customer) {
            WixUser::create(array_merge($userData, ['wix_instance_id' => $instanceId]));

            return null;
        }

        if (!$wixUser) {
            $wixUser = StoreWixUser::make()->action(
                $customer,
                array_merge($userData, ['wix_instance_id' => $instanceId])
            );
        } else {
            $wixUser = UpdateWixUser::make()->handle($wixUser, $userData, false);

            if ($customer && !$wixUser->customer_id) {
                $wixUser = AttachWixUserToCustomer::run($wixUser, $customer);
            }
        }

        SaveShopDataWixChannel::run($wixUser);
        $wixUser->refresh();

        CheckWixChannel::run($wixUser);

        $customerSalesChannel = $wixUser->customerSalesChannel;

        if (!$customerSalesChannel) {
            return null;
        }

        $domain = "https://{$customerSalesChannel->shop->website->domain}";

        return Redirect::away($domain."/app/dropshipping/channels/$customerSalesChannel->slug");
    }

    private function getInstanceFromApi(string $accessToken): array
    {
        $response = Http::withHeaders([
            'Authorization' => $accessToken,
            'Accept'        => 'application/json',
        ])->get(config('services.wix.api_url').'/apps/v1/instance');

        if ($response->failed()) {
            return [];
        }

        return $response->json() ?? [];
    }

    public function redirectToWix(Customer $customer): string
    {
        return $this->getInstallUrl(route('wix.link', [
            'state' => $this->signConnectToken(self::STATE_PURPOSE, ['customer_id' => $customer->id], 2),
        ]));
    }

    public function checkIsAuthenticated(WixUser $wixUser): bool
    {
        return $wixUser->customerSalesChannel?->platform_status ?? false;
    }

    public function rules(): array
    {
        return [
            'signedInstance' => ['required_without:instance', 'string'],
            'instance'       => ['required_without:signedInstance', 'string'],
        ];
    }

    public function asController(Request $request): RedirectResponse|string|null
    {
        $customer = Customer::find(Arr::get($this->readConnectToken(self::STATE_PURPOSE, $request->query('state')), 'customer_id'));

        if (!$customer) {
            throw new AccessDeniedHttpException('Invalid Wix install callback');
        }

        if (!$request->query('instanceId') || !$request->query('signedInstance')) {
            return __('The Wix installation was not completed');
        }

        $this->fillFromRequest($request);

        return $this->handle($this->validateAttributes(), $customer);
    }
}
