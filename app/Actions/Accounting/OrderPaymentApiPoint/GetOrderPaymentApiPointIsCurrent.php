<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 24 Dec 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Accounting\OrderPaymentApiPoint;

use App\Actions\Accounting\PaymentAccountShop\UI\GetRetinaPaymentAccountShopCheckoutComData;
use App\Actions\IrisAction;
use App\Enums\Accounting\OrderPaymentApiPoint\OrderPaymentApiPointStateEnum;
use App\Models\Accounting\OrderPaymentApiPoint;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\ActionRequest;

/**
 * A card form charges the price it was opened with. A checkout page that comes back in front of
 * the customer (another tab, the browser's Back button) asks here whether that price still stands,
 * because such a page was asleep when the basket-changed broadcast told open checkouts to reload:
 * AR27712 was charged without the VAT its address change had just added. A form whose price was
 * never kept counts as current, so a page is never reloaded on a guess. So does a form that has been
 * paid or whose payment is being confirmed: its order owes less by then, and reloading that page
 * would cancel the redirect to the placed order (HELP-5118).
 */
class GetOrderPaymentApiPointIsCurrent extends IrisAction
{
    /**
     * @return array{current: bool}
     */
    public function handle(OrderPaymentApiPoint $orderPaymentApiPoint): array
    {
        $pricedCard = Arr::get($orderPaymentApiPoint->data, 'priced.card');

        $paidOrBeingPaid = $orderPaymentApiPoint->state == OrderPaymentApiPointStateEnum::SUCCESS || Arr::has($orderPaymentApiPoint->data, 'pending_payment');

        if ($pricedCard === null || $paidOrBeingPaid) {
            return ['current' => true];
        }

        $cardNow = GetRetinaPaymentAccountShopCheckoutComData::make()->priceCardForm($orderPaymentApiPoint->order)['by_other'];

        return ['current' => (int) round($cardNow * 100) === (int) round($pricedCard * 100)];
    }

    /**
     * @return array{current: bool}
     */
    public function asController(OrderPaymentApiPoint $orderPaymentApiPoint, ActionRequest $request): array
    {
        $this->initialisation($request);

        return $this->handle($orderPaymentApiPoint);
    }
}
