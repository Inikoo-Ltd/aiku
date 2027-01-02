<?php

/*
 * Author: Ganes <gustiganes@gmail.com>
 * Created: Tue, 03 Jun 2025, Bali, Indonesia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\WebUser\Retina;

use App\Actions\CRM\WebUser\LogWebUserFailLogin;
use App\Actions\CRM\WebUser\LogWebUserLogin;
use App\Actions\IrisAction;
use App\Actions\Web\Website\Analytics\RecordWebsiteHit;
use App\Actions\Traits\WithIrisAuthCookie;
use App\Models\Catalogue\Shop;
use App\Models\CRM\WebUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;
use App\Exceptions\GoogleCredentialVerificationException;

class GoogleLoginRetina extends IrisAction
{
    use WithIrisAuthCookie;

    public const string REGISTRATION_SESSION_KEY = 'retina_google_registration';

    public function handle(Shop $shop, ActionRequest $request): array|WebUser
    {
        $websiteId = $request->input('website')->id;

        $googleUser = $this->google_user ?? [];
        $webUser    = WebUser::where('shop_id', $shop->id)
            ->where('email', Arr::get($googleUser, 'email'))
            ->first();

        $geoLocation = [
            $request->header('CF-IPCountry') ?? 'XX',
            $request->header('CF-Region'),
            $request->header('CF-IPCity'),
            $request->header('CF-IPLongitude'),
            $request->header('CF-IPLatitude'),
        ];

        if (!$webUser) {
            LogWebUserFailLogin::dispatch(
                websiteId: $websiteId,
                credentials: [
                    'username' => Arr::get($googleUser, 'email'),
                ],
                ip: request()->ip(),
                userAgent: $request->header('User-Agent'),
                datetime: now(),
                geoLocation: $geoLocation,
                source: 'G'
            )->delay(now()->addSeconds(5));

            $request->session()->put(self::REGISTRATION_SESSION_KEY, $googleUser);

            return $googleUser;
        }

        $webUser->update([
            'google_id' => Arr::get($googleUser, 'id'),
        ]);

        auth('retina')->login($webUser, true);

        return $webUser;
    }


    public function jsonResponse(array|WebUser $result, ActionRequest $request): JsonResponse
    {
        if (is_array($result)) {
            return response()->json([
                'logged_in'   => false,
                'google_user' => $result,
            ]);
        }

        return $this->postProcessRetinaLoginGoogle($result, $request);
    }

    /**
     * @throws \Throwable
     */
    public function asController(ActionRequest $request): array|WebUser
    {
        $this->initialisation($request);

        return $this->handle($this->shop, $request);
    }

    public function postProcessRetinaLoginGoogle(WebUser $webUser, $request): JsonResponse
    {
        $geoLocation = [
            $request->header('CF-IPCountry') ?? 'XX',
            $request->header('CF-Region'),
            $request->header('CF-IPCity'),
            $request->header('CF-IPLongitude'),
            $request->header('CF-IPLatitude'),
        ];


        LogWebUserLogin::dispatch(
            webUser: $webUser,
            ip: request()->ip(),
            userAgent: $request->header('User-Agent'),
            datetime: now(),
            geoLocation: $geoLocation,
            source: 'G',
            visitorUuid: $request->cookie(RecordWebsiteHit::VISITOR_COOKIE)
        )->delay(now()->addSeconds(5));


        $request->session()->regenerate();
        Session::put('reloadLayout', '1');


        $language = $webUser->language;
        if ($language) {
            app()->setLocale($language->code);
        }
        $this->queueIrisAuthCookie();
        return response()->json([
            'logged_in' => true,
        ]);
    }


    /**
     * @throws \App\Exceptions\GoogleCredentialVerificationException
     */
    private function verifyGoogleCredential(#[\SensitiveParameter] string $googleAccessToken): array
    {
        try {
            $tokenInfo = Http::withToken($googleAccessToken)
                ->asForm()
                ->post('https://oauth2.googleapis.com/tokeninfo')
                ->throw()
                ->json();
        } catch (\Exception $e) {
            throw new GoogleCredentialVerificationException($e->getMessage());
        }

        $clientId = config('services.google.client_id');

        if (blank($clientId)
            || Arr::get($tokenInfo, 'aud') !== $clientId
            || !in_array(Arr::get($tokenInfo, 'email_verified'), [true, 'true'], true)) {
            throw new GoogleCredentialVerificationException();
        }

        try {
            $googleUser = Http::withToken($googleAccessToken)
                ->get('https://www.googleapis.com/oauth2/v2/userinfo')
                ->throw()
                ->json();
        } catch (\Exception $e) {
            throw new GoogleCredentialVerificationException($e->getMessage());
        }

        if (!Arr::get($googleUser, 'id') || !Arr::get($googleUser, 'email')) {
            throw new GoogleCredentialVerificationException();
        }

        return [
            'id'    => $googleUser['id'],
            'email' => $googleUser['email'],
            'name'  => Arr::get($googleUser, 'name'),
        ];
    }


    public function rules(): array
    {
        return [
            'google_access_token' => ['required', 'string', 'max:2048'],
        ];
    }

    public function afterValidator(Validator $validator, ActionRequest $request): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        try {
            $this->set('google_user', $this->verifyGoogleCredential($request->input('google_access_token')));
        } catch (\Exception $e) {
            $validator->errors()->add('google_access_token', $e->getMessage());
        }
    }

}
