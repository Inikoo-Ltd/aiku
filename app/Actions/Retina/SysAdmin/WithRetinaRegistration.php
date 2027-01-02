<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 16 Jun 2025 20:58:09 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Retina\SysAdmin;

use App\Actions\CRM\Customer\CompanyIdLabels;
use App\Actions\Accounting\EInvoice\BuildUblInvoice;
use App\Actions\Accounting\EInvoice\VerifyCustomerDic;
use App\Actions\CRM\Customer\RegisterCustomer;
use App\Actions\Fulfilment\FulfilmentCustomer\RegisterFulfilmentCustomer;
use App\Actions\Web\WebsiteConversionEvent\ProcessRegistrationConversionEvent;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\CRM\Poll\PollTypeEnum;
use App\Models\CRM\Poll;
use App\Models\CRM\PollOption;
use App\Models\Catalogue\Shop;
use App\Models\Helpers\Country;
use App\Rules\IUnique;
use App\Rules\ValidAddress;
use App\Actions\Traits\WithPrepareTaxNumberValidation;
use App\Traits\SanitizeInputs;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;
use Closure;
use Lorisleiva\Actions\ActionRequest;

trait WithRetinaRegistration
{
    use SanitizeInputs;
    use WithPrepareTaxNumberValidation;

    public function handle(array $modelData): void
    {
        $sessionId = Arr::pull($modelData, 'session_id');
        $dic       = Arr::pull($modelData, 'dic');
        if ($dic && self::asksForDic($this->shop) && $this->isSlovakAddress($modelData)) {
            $modelData['peppol_id'] = BuildUblInvoice::PEPPOL_SCHEME.':'.$dic;
        }

        if ($this->shop->type == ShopTypeEnum::FULFILMENT) {
            RegisterFulfilmentCustomer::run(
                $this->shop->fulfilment,
                $modelData
            );
        } else {
            $customer = RegisterCustomer::run(
                $this->shop,
                $modelData
            );
            VerifyCustomerDic::dispatchIfApplies($customer);

            if ($sessionId) {
                ProcessRegistrationConversionEvent::dispatch($customer, $sessionId);
            }
        }

        Cookie::queue('aiku_tsd', '', 60);
        Cookie::queue('aiku_lts', '', 60);
    }

    /**
     * Shops of a Slovak company ask Slovak businesses for their DIČ, the address their e-invoices go to on Peppol.
     */
    public static function asksForDic(Shop $shop): bool
    {
        return $shop->organisation->country?->code === 'SK';
    }

    private function dicFromSlovakVatNumber(?array $taxNumber): ?string
    {
        $number = preg_replace('/^SK/', '', strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', (string)Arr::get($taxNumber, 'number'))));

        return Country::find(Arr::get($taxNumber, 'country_id'))?->code === 'SK' && BuildUblInvoice::isSlovakDic($number) ? $number : null;
    }

    private function isSlovakAddress(array $modelData): bool
    {
        return Country::find(Arr::get($modelData, 'contact_address.country_id'))?->code === 'SK';
    }

    public function afterValidator(Validator $validator, ActionRequest $request): void
    {
        if (self::asksForDic($this->shop) && !$this->get('dic') && trim((string)$this->get('company_name')) !== ''
            && $this->isSlovakAddress($this->all())) {
            $validator->errors()->add('dic', __('Enter your company DIČ, we send your invoices to it as e-invoices.'));
        }

        $pollReplies = $request->input('poll_replies', []);

        if (count($pollReplies) === 0) {
            return;
        }

        $pollIds = Arr::pluck($pollReplies, 'id');
        $polls   = Poll::whereIn('id', $pollIds)
            ->where('shop_id', $this->shop->id)
            ->get()
            ->keyBy('id');

        foreach ($pollReplies as $key => $value) {
            $pollId     = Arr::get($value, 'id');
            $pollType   = Arr::get($value, 'type');
            $pollAnswer = strip_tags(Arr::get($value, 'answer'));

            if (!$pollId || !$pollType) {
                $validator->errors()->add(
                    'poll_replies.'.$key,
                    "Poll reply not valid"
                );
                continue;
            }


            /** @var Poll $poll */
            $poll = $polls->get($pollId);

            if (!$pollAnswer && $poll->in_registration_required) {
                $validator->errors()->add(
                    'poll_replies.'.$key,
                    "The answer is required for this poll!"
                );
                continue;
            } else {
                $pollAnswer = $pollAnswer ?? '';
            }

            if (!$poll) {
                $validator->errors()->add(
                    'poll_replies.'.$key,
                    "The poll does not exist!"
                );
                continue;
            }

            if ($pollType === PollTypeEnum::OPTION->value) {
                $pollOptions = PollOption::where('poll_id', $pollId)
                    ->where('shop_id', $this->shop->id)
                    ->pluck('id')
                    ->toArray();

                if (!in_array((int)$pollAnswer, $pollOptions, true)) {
                    $validator->errors()->add(
                        'poll_replies.'.$key,
                        "The answer option does not exist!"
                    );
                }
            } elseif ($pollType === PollTypeEnum::OPEN_QUESTION->value && !is_string($pollAnswer)) {
                $validator->errors()->add(
                    'poll_replies.'.$key,
                    "The answer must be a string!"
                );
            }
        }

        $country  = Country::find($request->input('contact_address.country_id'));
        $postcode = $request->input('contact_address.postal_code');

        $bannedCountry = data_get($this->shop->banned_country_regions ?? [], $country?->code, null);

        if (data_get($bannedCountry, 'billing', false)) {
            $postcodeRegex = data_get($bannedCountry, 'postcode');

            if ($postcodeRegex) {
                // If have postcode regex, check for postcode (Postcode must be present to validate the Forbidden region)
                if (!$postcode) {
                    $validator->errors()->add(
                        'contact_address',
                        __('Postcode must be present for the selected Country')
                    );
                }

                // Check whether regex match or not
                if (preg_match($postcodeRegex, $postcode)) {
                    $validator->errors()->add(
                        'contact_address',
                        __('Forbidden country is being selected. Registration is forbidden for users from the selected region.')
                    );
                }
            } else {
                // If don't have postcode Regex, ban the country al-together
                $validator->errors()->add(
                    'contact_address',
                    __('Forbidden country is being selected. Registration is forbidden for users from the selected region.')
                );
            }
        }
    }

    public function prepareForValidation(ActionRequest $request): void
    {
        $this->prepareRetinaRegistrationInputs($request);
    }

    protected function prepareRetinaRegistrationInputs(ActionRequest $request): void
    {
        $this->sanitizeInputs();
        $this->set('traffic_sources', $request->cookie('aiku_tsd'));
        $this->set('session_id', $request->session()->getId());

        if ($this->has('phone') && strlen(preg_replace('/\D/', '', (string) $this->get('phone'))) <= 4) {
            $this->set('phone', null);
        }

        $this->prepareTaxNumberInput($request);

        if (self::asksForDic($this->shop) && $this->isSlovakAddress($this->all())) {
            $dic = preg_replace('/\D/', '', (string)$this->get('dic'));
            $this->set('dic', $dic ?: $this->dicFromSlovakVatNumber($this->get('tax_number')));
            $this->set('identity_document_number', preg_replace('/\D/', '', (string)$this->get('identity_document_number')) ?: null);
        } elseif ($this->has('dic')) {
            $this->set('dic', null);
        }
    }


    public function rules(): array
    {
        $fulfilmentRules = [
            'product'            => ['required', 'string'],
            'shipments_per_week' => ['required', 'string'],
            'size_and_weight'    => ['required', 'string'],
            'interest'           => ['required', 'required'],
        ];

        $rules = [
            'traffic_sources' => ['sometimes'],
            'session_id'      => ['sometimes', 'nullable', 'string'],
            'contact_name'    => ['required', 'string', 'max:255'],
            'company_name'    => ['sometimes', 'nullable', 'string', 'max:255'],
            'fiscal_name'     => ['sometimes', 'nullable', 'string', 'max:255'],
            'contact_website' => ['sometimes', 'nullable', 'string', 'max:255'],
            'email'           => [
                'required',
                'string',
                'email:rfc,filter',
                'max:255',
                'exclude_unless:deleted_at,null',
                new IUnique(
                    table: 'customers',
                    extraConditions: [
                        ['column' => 'shop_id', 'value' => $this->shop->id],
                        ['column' => 'deleted_at', 'operator' => 'null'],
                    ],
                    message: __('This email already has an account with us. Use "Forgot password" to set a password and log in.')
                ),
                ...$this->shop->website ? [
                    new IUnique(
                        table: 'web_users',
                        extraConditions: [
                            ['column' => 'website_id', 'value' => $this->shop->website->id],
                            ['column' => 'deleted_at', 'operator' => 'null'],
                        ],
                        message: __('This email is already registered.')
                    ),
                    new IUnique(
                        table: 'web_users',
                        column: 'username',
                        extraConditions: [
                            ['column' => 'website_id', 'value' => $this->shop->website->id],
                            ['column' => 'deleted_at', 'operator' => 'null'],
                        ],
                        message: __('This email is already registered.')
                    ),
                ] : [],
            ],
            'phone'           => [Arr::get($this->shop->settings, 'registration.require_phone_number', false) ? 'required' : 'nullable', 'max:255'],
            'tiktok_code'     => ['nullable', 'string', 'max:255'],
            'contact_address' => ['required', new ValidAddress(requireFullAddress: !$this->asAction)],
            'is_opt_in'       => ['required', 'boolean'],
            'is_whatsapp_newsletter_opt_in' => ['required', 'boolean'],
            'poll_replies'    => ['sometimes', 'array'],
            'dic'             => [
                'sometimes',
                'nullable',
                'string',
                function (string $attribute, mixed $value, Closure $fail) {
                    if (is_string($value) && !BuildUblInvoice::isSlovakDic($value)) {
                        $fail(__('This is not a valid Slovak DIČ. Please check the number.'));
                    }
                },
            ],
            'identity_document_number' => [
                'sometimes',
                'nullable',
                'string',
                function (string $attribute, mixed $value, Closure $fail) {
                    if (is_string($value) && self::asksForDic($this->shop) && $this->isSlovakAddress($this->all()) && !preg_match('/^\d{6,8}$/', $value)) {
                        $fail(__('The IČO has 6 to 8 digits.'));
                    }
                },
                CompanyIdLabels::nationalNumberRule(fn () => Country::find($this->get('contact_address.country_id'))?->code, $this->shop),
            ],
            'tax_number'      => [Arr::get($this->shop->settings, 'registration.tax_number_is_required', false) ? 'required' : 'nullable', 'array', CompanyIdLabels::spanishVatNumberRule(fn () => Country::find($this->get('contact_address.country_id'))?->code)],
            'password'        =>
                [
                    'required',
                    'required',
                    app()->isLocal() || app()->environment('testing') ? null : Password::min(8)
                ],
        ];

        if ($this->shop->type == ShopTypeEnum::FULFILMENT) {
            $rules = array_merge($rules, $fulfilmentRules);
        }

        return $rules;
    }
}
