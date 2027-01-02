<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 24 Apr 2023 20:22:54 Malaysia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Retina\UI\Profile;

use App\Actions\CRM\Customer\UpdateCustomer;
use App\Actions\CRM\WebUser\UpdateWebUser;
use App\Actions\RetinaAction;
use App\Actions\Traits\UI\WithProfile;
use App\Actions\Traits\WithActionUpdate;
use App\Models\CRM\WebUser;
use App\Models\Helpers\Language;
use App\Rules\AlphaDashDot;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Http\Middleware\SetWebUserLocale;
use App\Rules\IUnique;
use App\Rules\Phone;
use App\Rules\ValidAddress;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\Rules\Password;
use Lorisleiva\Actions\ActionRequest;

class UpdateRetinaProfile extends RetinaAction
{
    use WithActionUpdate;
    use WithProfile;

    public function handle(WebUser $webUser, array $modelData): WebUser
    {
        if (Arr::exists($modelData, 'display_currency')) {
            $displayCurrency = Arr::pull($modelData, 'display_currency');
            data_set($modelData, 'settings.display_currency', $displayCurrency === $webUser->shop->currency->code ? null : $displayCurrency);
        }

        if (Arr::exists($modelData, 'cookie_consent')) {
            data_set($modelData, 'settings.cookie_consent', Arr::pull($modelData, 'cookie_consent'));
        }

        if (Arr::exists($modelData, 'language_id')) {
            session()->forget(SetWebUserLocale::ADDRESS_LOCALE_SESSION_KEY);
        }

        if (Arr::exists($modelData, 'document_language')) {
            $customer         = $webUser->customer;
            $documentLanguage = Arr::pull($modelData, 'document_language');
            $settings         = $customer->settings ?? [];
            data_set($settings, 'document_language', $documentLanguage === $customer->shop->language->code ? null : $documentLanguage);
            $customer->update(['settings' => $settings]);
        }

        $customerData = Arr::only($modelData, ['company_name', 'contact_address']);
        if ($customerData) {
            UpdateCustomer::make()->action($webUser->customer, $customerData);
        }

        return UpdateWebUser::run($webUser, Arr::except($modelData, ['company_name', 'contact_address']));
    }

    /**
     * After the website language changes, the switch offers the same language for invoices and documents when the
     * shop issues them in the customer's language and the customer's documents are in another one.
     *
     * @return array{document_language_offer: array{code: string, name: string}|null}
     */
    public function jsonResponse(WebUser $webUser): array
    {
        $customer = $webUser->customer;
        $language = $this->has('language_id') ? Language::find($this->get('language_id')) : null;

        $offersDocuments = $language
            && $webUser->is_root
            && $customer->shop->issuesDocumentsInCustomerLanguage()
            && $customer->shop->offersLanguageTo($customer, $language->code)
            && $customer->documentsLocale() !== $language->code;

        return [
            'document_language_offer' => $offersDocuments ? ['code' => $language->code, 'name' => $language->native_name ?: $language->name] : null,
        ];
    }


    public function rules(): array
    {
        $rules = [
            'contact_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'email'        => [
                'sometimes',
                'required',
                'email:rfc,filter',
                new IUnique(
                    table: 'web_users',
                    extraConditions: [
                        ['column' => 'website_id', 'value' => $this->website->id],
                        ['column' => 'deleted_at', 'operator' => 'null'],
                        ['column' => 'id', 'value' => $this->webUser->id, 'operator' => '!='],
                    ]
                )
            ],
            'about'        => 'sometimes|nullable|string|max:255',
            'image'        => [
                'sometimes',
                'nullable',
                File::image()
                    ->max(12 * 1024)
            ],

            'username' => [
                'sometimes',
                'required',
                'min:4',
                new AlphaDashDot(),
                new IUnique(
                    table: 'web_users',
                    extraConditions: [
                        ['column' => 'website_id', 'value' => $this->website->id],
                        ['column' => 'deleted_at', 'operator' => 'null'],
                        ['column' => 'id', 'value' => $this->webUser->id, 'operator' => '!='],
                    ]
                )
            ],
            'password' => ['sometimes', 'required', app()->isLocal() || app()->environment('testing') ? Password::min(4) : Password::min(8)],


            'language_id' => ['sometimes', 'required', 'integer', $this->webUser->shop->restrictsLanguages() ? Rule::in($this->webUser->shop->languageIdsFor($this->webUser->customer)) : 'exists:languages,id'],

            'document_language' => [
                'sometimes',
                $this->webUser->is_root && $this->webUser->shop->issuesDocumentsInCustomerLanguage() ? 'required' : 'prohibited',
                'string',
                Rule::in($this->webUser->customer?->is_staff ? $this->webUser->shop->websiteLanguageCodes() : $this->webUser->shop->enabledLanguageCodes()),
            ],

            // Same format as the iris_cookie_consent cookie, kept on the account so the choice follows the customer to other devices (INI-627).
            'cookie_consent' => ['sometimes', 'required', 'string', 'regex:/^(none|(analytics|marketing|preferences)(\.(analytics|marketing|preferences)){0,2})$/'],

            'display_currency' => ['sometimes', $this->webUser->shop->type === ShopTypeEnum::DROPSHIPPING ? 'nullable' : 'prohibited', 'string', Rule::in($this->webUser->shop->displayCurrencyCodes())],


        ];

        if ($this->webUser->is_root) {
            $rules['company_name']    = ['sometimes', 'nullable', 'string', 'max:255'];
            $rules['phone']           = ['sometimes', 'nullable', new Phone()];
            $rules['contact_address'] = ['sometimes', 'required', new ValidAddress(requireFullAddress: !$this->asAction)];
        }


        return $rules;
    }


    public function asController(ActionRequest $request): WebUser
    {
        $this->initialisation($request);

        return $this->handle($this->webUser, $this->validatedData);
    }

    public function action(WebUser $webUser, array $modelData): WebUser
    {
        $this->asAction = true;
        $this->website = $webUser->website;
        $this->webUser = $webUser;
        $this->setRawAttributes($modelData);

        return $this->handle($webUser, $this->validateAttributes());
    }
}
