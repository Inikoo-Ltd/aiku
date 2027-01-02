<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 15 Feb 2024 17:08:30 Malaysia Time, Mexico City, Mexico
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\WebUser\Retina\UI;

use App\Actions\CRM\WebUser\Retina\GoogleLoginRetina;
use App\Actions\IrisAction;
use App\Actions\Retina\SysAdmin\RegisterRetinaFromStandalone;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsController;
use App\Actions\Helpers\Country\UI\GetAddressDataForShop;
use App\Http\Resources\CRM\PollsResource;
use App\Models\CRM\Poll;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;

class ShowRetinaRegisterWithGoogle extends IrisAction
{
    use AsController;


    public function handle(ActionRequest $request): Response
    {
        $shop          = $this->shop;
        $polls         = Poll::where('shop_id', $shop->id)->where('in_registration', true)->get();

        $pollsResource = PollsResource::collection($polls)->toArray($request);

        $countriesAddressData = GetAddressDataForShop::run($shop, excludeForbiddenBilling: true, excludeForbiddenDelivery: false);

        return Inertia::render(
            'Auth/RegistrationWithGoogle',
            [
                'countriesAddressData' => $countriesAddressData,
                'defaultCountryId'     => GetRetinaRegistrationDefaultCountry::run($shop, $countriesAddressData, $request),
                'requiresPhoneNumber' => Arr::get($this->shop->settings, 'registration.require_phone_number', false),
                'polls'                => $pollsResource,
                'registration_settings' => [...Arr::get($this->shop->settings, 'registration', []), 'asks_for_dic' => RegisterRetinaFromStandalone::asksForDic($this->shop)],
                'registerRoute'        => [
                    'name'       => 'retina.register_from_google.store',
                ],

                'googleData' => $request->session()->get(GoogleLoginRetina::REGISTRATION_SESSION_KEY),

                'google'               => [
                    'client_id' => config('services.google.client_id')
                ]
            ]
        );
    }

    public function asController(ActionRequest $request): Response|RedirectResponse
    {
        $this->initialisation($request);

        if ($request->query->has('google_access_token')) {
            return redirect()->route('retina.register_from_google');
        }

        if (!$request->session()->has(GoogleLoginRetina::REGISTRATION_SESSION_KEY)) {
            return redirect()->route('retina.register');
        }

        return $this->handle($request);
    }
}
