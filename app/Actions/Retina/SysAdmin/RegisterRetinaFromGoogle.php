<?php

/*
 * Author: Ganes <gustiganes@gmail.com>
 * Created on: 02-06-2025, Bali, Indonesia
 * Github: https://github.com/Ganes556
 * Copyright: 2025
 *
*/

namespace App\Actions\Retina\SysAdmin;

use App\Actions\CRM\WebUser\Retina\GoogleLoginRetina;
use App\Actions\IrisAction;
use Illuminate\Support\Str;
use Lorisleiva\Actions\ActionRequest;

class RegisterRetinaFromGoogle extends IrisAction
{
    use WithRetinaRegistration;

    public function prepareForValidation(ActionRequest $request): void
    {
        $this->prepareRetinaRegistrationInputs($request);
        $this->set('password', Str::random(24));
    }

    /**
     * @throws \Throwable
     */
    public function asController(ActionRequest $request): void
    {
        $this->enableSanitize();
        $this->setSanitizeFields([
            'password',
            'contact_name',
            'company_name',
            'contact_website',
            'contact_address',
        ]);
        $this->initialisation($request);
        $this->handle($this->validatedData);
        $request->session()->forget(GoogleLoginRetina::REGISTRATION_SESSION_KEY);

        // return redirect()->route('retina.dashboard.show');  // Redirect in Frontend to support GTM
    }
}
