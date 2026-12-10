<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Billables\Service\StoreService;
use App\Actions\Fulfilment\CourierInvoice\ParseCourierLogisticsInvoice;
use App\Actions\Fulfilment\CourierInvoice\StoreCourierInvoice;
use App\Actions\Fulfilment\CourierInvoice\UpdateCourierInvoiceLine;
use App\Actions\Fulfilment\FulfilmentCustomer\StoreFulfilmentCustomer;
use App\Actions\Fulfilment\PalletReturn\StorePalletReturn;
use App\Enums\Billables\Rental\RentalUnitEnum;
use App\Enums\Billables\Service\ServiceStateEnum;
use App\Enums\CRM\Customer\CustomerStateEnum;
use App\Enums\CRM\Customer\CustomerStatusEnum;
use App\Enums\Fulfilment\CourierInvoiceLine\CourierInvoiceLineStateEnum;
use App\Models\Fulfilment\CourierInvoiceLine;
use App\Models\Catalogue\Asset;
use App\Models\Fulfilment\FulfilmentCustomer;
use App\Models\Fulfilment\FulfilmentTransaction;
use App\Models\Fulfilment\PalletReturn;
use App\Models\Helpers\Address;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeAll(function () {
    loadDB();
});

beforeEach(function () {
    $this->organisation = createOrganisation();
    $this->adminGuest   = createAdminGuest($this->organisation->group);
    $this->warehouse    = createWarehouse();
    $this->fulfilment   = createFulfilment($this->organisation);

    if (!Asset::where('shop_id', $this->fulfilment->shop_id)->where('code', 'AWF-DEL')->exists()) {
        StoreService::make()->action($this->fulfilment->shop, [
            'code'  => 'AWF-DEL',
            'name'  => 'Delivery charges',
            'price' => 1,
            'unit'  => RentalUnitEnum::DAY->value,
            'state' => ServiceStateEnum::ACTIVE,
        ]);
    }

    $this->newCustomer = function (string $companyName): FulfilmentCustomer {
        return StoreFulfilmentCustomer::make()->action($this->fulfilment, [
            'state'           => CustomerStateEnum::ACTIVE,
            'status'          => CustomerStatusEnum::APPROVED,
            'contact_name'    => 'courier test',
            'company_name'    => $companyName,
            'interest'        => ['items_storage'],
            'contact_address' => Address::factory()->definition(),
        ]);
    };

    $this->newOrder = function (FulfilmentCustomer $customer, string $customerReference): PalletReturn {
        $palletReturn = StorePalletReturn::make()->action($customer, ['warehouse_id' => $this->warehouse->id]);
        $palletReturn->update(['customer_reference' => $customerReference]);

        return $palletReturn;
    };

    $this->invoiceText = function (string $number, array $consignments, float $fuel): string {
        $rows  = [];
        $total = 0.0;
        foreach ($consignments as $consignmentLine) {
            [$consignment, $yourRef, $cost, $extras] = $consignmentLine;
            $sent   = $consignmentLine[4] ?? '02/12/2026';
            $rows[] = "$consignment\t0\t90EC010\tBI LF$sent\t1Test Consignee\tTestville TE1 1ST\t£".number_format($cost, 2);
            $rows[] = $yourRef === null ? 'Collection by 071 - Service:Next Day' : "Your Ref: $yourRef";
            $total  += $cost;
            foreach ($extras as [$description, $amount]) {
                $rows[] = "@1$description\t£".number_format($amount, 2).number_format($amount, 2);
                $total  += $amount;
            }
        }

        return implode("\n", [
            'INVOICE',
            'Account:ANC004',
            "0$number",
            '15/11/2026',
            '19/11/2026Print Date:',
            'Courier Logistics Limited',
            "Number\tConsignee\tDestination\tF\tKG\tPriceDate Sent\tSrvHQO\tSurchDel Post\tSpc",
            ...$rows,
            '19.75%    Fuel Surcharge           £'.number_format($fuel, 2),
            '1 Goods -  '.number_format($total + $fuel, 2).'     VAT @   20.00 %',
        ]);
    };

    actingAs($this->adminGuest->getUser());
});

test('a courier invoice is read to the penny and each line goes to charge, review, unmatched or not recharged', function () {
    $word       = 'ZORB'.Str::upper(Str::random(8));
    $word       = preg_replace('/[^A-Z]/', 'Q', $word);
    $customer   = ($this->newCustomer)(Str::title($word).' Garden Machinery');
    $order      = ($this->newOrder)($customer, '10923 McCarthy');
    $typo       = substr($word, 0, 5).$word[6].$word[5].substr($word, 7);
    $typoOrder  = ($this->newOrder)($customer, 'ORD1003206 Russel');
    $number     = (string) random_int(100000, 999999);

    $text = ($this->invoiceText)($number, [
        ['ANC9001', "$word\t10923MCCARTHY", 111.06, [['HD', 10.00], ['Redelivery Charge', 43.55]]],
        ['ANC9002', "$typo\tORD1003206RUSSEL", 53.41, []],
        ['ANC9003', "GB593451\tGB593451", 57.71, []],
        ['ANC9004', "NOBODYKNOWS\t77777", 39.20, []],
        ['0810909', "ANC9001 RTN\tCollection by 111 - Service:EconomyANC9001 RTN", 39.20, []],
        ['0810910', null, 39.20, []],
        ['ANC9005', "$word\t10923MCCARTHY", 20.00, [], '28/11/2026'],
    ], 80.37);

    $reading = ParseCourierLogisticsInvoice::parse($text);

    expect($reading)->not->toBeNull()
        ->and($reading['number'])->toBe($number)
        ->and($reading['lines'])->toHaveCount(9)
        ->and(ParseCourierLogisticsInvoice::parse(str_replace('£53.41', '£53.42', $text)))->toBeNull();

    $courierInvoice = StoreCourierInvoice::run($this->fulfilment, $reading);
    $lines          = $courierInvoice->lines()->get()->keyBy(fn (CourierInvoiceLine $line) => $line->consignment.'|'.($line->description ?? ''));

    expect(StoreCourierInvoice::run($this->fulfilment, $reading))->toBeNull()
        ->and(round($courierInvoice->lines->sum('fuel'), 2))->toBe(80.37)
        ->and($lines['ANC9001|']->state)->toBe(CourierInvoiceLineStateEnum::CHARGED)
        ->and($lines['ANC9001|']->pallet_return_id)->toBe($order->id)
        ->and((float) $lines['ANC9001|']->recharge_amount)->toBe(round(((float) $lines['ANC9001|']->cost + (float) $lines['ANC9001|']->fuel) * 1.1, 2))
        ->and($lines['ANC9001|HD']->state)->toBe(CourierInvoiceLineStateEnum::CHARGED)
        ->and($lines['ANC9001|Redelivery Charge']->state)->toBe(CourierInvoiceLineStateEnum::REVIEW)
        ->and($lines['ANC9001|Redelivery Charge']->pallet_return_id)->toBe($order->id)
        ->and($lines['ANC9002|']->state)->toBe(CourierInvoiceLineStateEnum::CHARGED)
        ->and($lines['ANC9002|']->pallet_return_id)->toBe($typoOrder->id)
        ->and($lines['ANC9003|']->state)->toBe(CourierInvoiceLineStateEnum::NOT_RECHARGED)
        ->and($lines['ANC9004|']->state)->toBe(CourierInvoiceLineStateEnum::UNMATCHED)
        ->and($lines['0810909|']->state)->toBe(CourierInvoiceLineStateEnum::REVIEW)
        ->and($lines['0810909|']->pallet_return_id)->toBe($order->id)
        ->and($lines['0810910|']->state)->toBe(CourierInvoiceLineStateEnum::UNMATCHED)
        ->and($lines['ANC9005|']->state)->toBe(CourierInvoiceLineStateEnum::NOT_RECHARGED);

    $charge = FulfilmentTransaction::find($lines['ANC9001|']->fulfilment_transaction_id);

    expect($charge->parent_id)->toBe($order->id)
        ->and($charge->asset->code)->toBe('AWF-DEL')
        ->and((float) $charge->quantity)->toBe((float) $lines['ANC9001|']->recharge_amount)
        ->and((float) $charge->net_amount)->toBe((float) $lines['ANC9001|']->recharge_amount)
        ->and(FulfilmentTransaction::where('parent_type', 'PalletReturn')->where('parent_id', $order->id)->count())->toBe(2);

    UpdateCourierInvoiceLine::make()->action($lines['ANC9001|HD'], ['state' => CourierInvoiceLineStateEnum::REVIEW->value]);

    expect($lines['ANC9001|HD']->refresh()->state)->toBe(CourierInvoiceLineStateEnum::REVIEW)
        ->and($lines['ANC9001|HD']->fulfilment_transaction_id)->toBeNull()
        ->and(FulfilmentTransaction::where('parent_type', 'PalletReturn')->where('parent_id', $order->id)->count())->toBe(1);
});

test('placing a line by hand can teach the customer its courier reference, which places the waiting lines', function () {
    $customer = ($this->newCustomer)('Quamtrell Holdings '.Str::random(4));
    $first    = ($this->newOrder)($customer, '5551 first');
    $second   = ($this->newOrder)($customer, '5552 second');
    $alias    = 'MOX'.preg_replace('/[^A-Z]/', 'Q', Str::upper(Str::random(6)));

    $courierInvoice = StoreCourierInvoice::run($this->fulfilment, ParseCourierLogisticsInvoice::parse(($this->invoiceText)((string) random_int(100000, 999999), [
        ['ANC9101', "$alias\t5551", 20.00, []],
        ['ANC9102', "$alias\t5552", 30.00, []],
    ], 9.88)));

    [$firstLine, $secondLine] = $courierInvoice->lines()->get()->all();

    expect($firstLine->state)->toBe(CourierInvoiceLineStateEnum::UNMATCHED)
        ->and($secondLine->state)->toBe(CourierInvoiceLineStateEnum::UNMATCHED);

    UpdateCourierInvoiceLine::make()->action($firstLine, ['order_reference' => $first->reference, 'remember_reference' => true]);

    expect($firstLine->refresh()->pallet_return_id)->toBe($first->id)
        ->and($firstLine->state)->toBe(CourierInvoiceLineStateEnum::CHARGED)
        ->and($customer->refresh()->courier_references)->toBe([$alias])
        ->and($secondLine->refresh()->state)->toBe(CourierInvoiceLineStateEnum::CHARGED)
        ->and($secondLine->pallet_return_id)->toBe($second->id);

    UpdateCourierInvoiceLine::make()->action($secondLine, ['state' => CourierInvoiceLineStateEnum::REVIEW->value]);
    UpdateCourierInvoiceLine::make()->action($secondLine->refresh(), ['state' => CourierInvoiceLineStateEnum::DISPUTED->value]);

    expect($secondLine->refresh()->state)->toBe(CourierInvoiceLineStateEnum::DISPUTED)
        ->and($secondLine->fulfilment_transaction_id)->toBeNull();
});

test('UI courier charges page lists the lines with their cost for staff', function () {
    Config::set('inertia.pages.paths', [resource_path('js/Pages/Grp')]);

    get(route('grp.org.fulfilments.show.operations.recurring_bills.courier_charges.index', [$this->organisation->slug, $this->fulfilment->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Org/Fulfilment/CourierCharges')
            ->has('routes.upload')
            ->has('data.data')
            ->where('title', 'Courier charges'));
});
