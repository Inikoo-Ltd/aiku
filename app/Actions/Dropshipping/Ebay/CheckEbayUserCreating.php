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
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Dropshipping\EbayUserStepEnum;
use App\Models\CRM\Customer;
use App\Models\Dropshipping\EbayUser;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;

class CheckEbayUserCreating extends RetinaAction
{
    use AsAction;
    use WithAttributes;
    use WithActionUpdate;
    use WithEbayApiRequest;

    /**
     * Continue Registration finishes the channel the customer is looking at; the Add eBay button resumes only a
     * channel that never sold anything, the same one step one would reuse (PRE-194).
     */
    public function handle(Customer $customer, ?int $customerSalesChannelId = null): EbayUser|null
    {
        if ($customerSalesChannelId) {
            return EbayUser::where('customer_id', $customer->id)
                ->where('customer_sales_channel_id', $customerSalesChannelId)
                ->whereNot('step', EbayUserStepEnum::COMPLETED)
                ->first();
        }

        return StoreEbayUser::unfinishedRow($customer);
    }

    public function asController(ActionRequest $request): EbayUser|null
    {
        $this->initialisation($request);

        return $this->handle($this->customer, $request->integer('customer_sales_channel_id') ?: null);
    }

    /**
     * The wizard only needs to know which row and channel to continue on; the row itself carries eBay tokens.
     *
     * @return array{id: int, customer_sales_channel_id: int|null, name: string|null, step: string|null}|null
     */
    public function jsonResponse(?EbayUser $ebayUser): ?array
    {
        if (!$ebayUser) {
            return null;
        }

        return [
            'id'                        => $ebayUser->id,
            'customer_sales_channel_id' => $ebayUser->customer_sales_channel_id,
            'name'                      => $ebayUser->name,
            'step'                      => $ebayUser->step?->value,
        ];
    }
}
