<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 24 Jul 2025 11:35:56 British Summer Time, Trnava, Slovakia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Retina\Dropshipping\Portfolio;

use App\Actions\RetinaAction;
use App\Models\CRM\Customer;
use App\Models\Dropshipping\Portfolio;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class UpdateAndUploadRetinaBulkPortfolioPriceToCurrentChannel extends RetinaAction
{
    use AsAction;

    /**
     * Each price is also sent to the customer's store, about a second per product on Shopify, so a large selection
     * ran past the 45s request limit and was killed without a trace (MER-27). Up to SYNC_LIMIT products are updated
     * while the customer waits; more go to the queue.
     */
    public const int SYNC_LIMIT = 20;

    /**
     * @return array{updated: int, queued: int}
     */
    public function handle(Customer $customer, array $modelData, $isDraft = false): array
    {
        $items = Arr::pull($modelData, 'items');

        $portfolios = Portfolio::where('customer_id', $customer->id)->whereIn('id', $items)->with(['item', 'platform'])->get();

        if ($portfolios->count() > self::SYNC_LIMIT) {
            foreach ($portfolios as $portfolio) {
                UpdateAndUploadRetinaPortfolioPriceInBackground::dispatch($portfolio, $modelData, $isDraft)
                    ->onQueue(UpdateAndUploadRetinaPortfolioPriceInBackground::queueFor($portfolio));
            }

            return ['updated' => 0, 'queued' => $portfolios->count()];
        }

        $refusals = [];

        foreach ($portfolios as $portfolio) {
            $update = UpdateAndUploadRetinaPortfolioToCurrentChannel::make();

            try {
                $update->handle($portfolio, $modelData, $isDraft);
                $update->throwIfShopifyRefusedPrice();
            } catch (ValidationException $e) {
                $refusals[] = $portfolio->item_code.': '.collect($e->errors())->flatten()->first();
            }
        }

        if ($refusals) {
            throw ValidationException::withMessages(['products' => $refusals]);
        }

        return ['updated' => $portfolios->count(), 'queued' => 0];
    }

    public function rules(): array
    {
        return [
            'items' => ['array'],
            'pricing_type' => ['required', Rule::in(['percent', 'fixed', 'not_follow'])],
            'pricing_value' => ['exclude_if:pricing_type,not_follow', 'required', 'numeric', 'gte:-100'],
        ];
    }

    /**
     * @return array{updated: int, queued: int}
     */
    public function asController(ActionRequest $request): array
    {
        $this->initialisation($request);

        return $this->handle($this->customer, $this->validatedData);
    }

    /**
     * @return array{updated: int, queued: int}
     */
    public function asDraft(ActionRequest $request): array
    {
        $this->initialisation($request);

        return $this->handle($this->customer, $this->validatedData, true);
    }

}
