<?php

/*
 * author Arya Permana - Kirin
 * created on 09-06-2025-11h-47m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Dropshipping\Ebay;

use App\Actions\Dropshipping\Ebay\Traits\WithEbayApiRequest;
use App\Actions\RetinaAction;
use App\Models\CRM\Customer;
use App\Models\Dropshipping\EbayUser;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

class AuthorizeRetinaEbayUser extends RetinaAction
{
    use WithEbayApiRequest;

    public $commandSignature = 'retina:ds:authorize-ebay {customer} {name} {url}';

    /**
     * The wizard names the row it is on, and the callback puts the token on that row (PRE-194).
     *
     * @throws \Exception
     */
    public function handle(?EbayUser $ebayUser = null): string
    {
        return $this->getEbayAuthUrl($ebayUser ? CallbackRetinaEbayUser::make()->stateFor($ebayUser) : null);
    }

    public function rules(): array
    {
        return [
            'ebay_user_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('ebay_users', 'id')->where('customer_id', $this->customer->id)->whereNull('deleted_at'),
            ],
        ];
    }

    public function jsonResponse(string $url): string
    {
        return $url;
    }


    /**
     * @throws \Exception
     */
    public function asController(ActionRequest $request): string
    {
        $this->initialisation($request);

        return $this->handle(EbayUser::find(Arr::get($this->validatedData, 'ebay_user_id')));
    }

    /**
     * @param array{ebay_user_id?: int|null} $modelData
     *
     * @throws \Exception
     */
    public function action(Customer $customer, array $modelData): string
    {
        $this->asAction = true;
        $this->initialisationActions($customer, $modelData);

        return $this->handle(EbayUser::find(Arr::get($this->validatedData, 'ebay_user_id')));
    }

    /**
     * @throws \Exception
     */
    public function asCommand(Command $command): void
    {

        $this->customer = Customer::find($command->argument('customer'))->first();

        $this->handle();
    }
}
