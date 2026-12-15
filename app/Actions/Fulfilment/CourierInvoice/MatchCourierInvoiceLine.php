<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\CourierInvoice;

use App\Enums\CRM\Customer\CustomerStateEnum;
use App\Enums\Fulfilment\CourierInvoiceLine\CourierInvoiceLineStateEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Models\Fulfilment\CourierInvoiceLine;
use App\Models\Fulfilment\FulfilmentCustomer;
use App\Models\Fulfilment\PalletReturn;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Finds whose parcel a courier line is and for which order, from its Your Ref ("CHIPPERFIELD 10923MCCARTHY"): the
 * first word names the customer, by its name or one of its courier_references, allowing for the courier's typing;
 * the numbers that follow are the order's number in the order's customer reference. Only a line with one customer,
 * one order and nothing unusual is left to charge: a redelivery, a return, a fee, an extra the courier added, or an
 * order number on several orders goes to review, and a line nobody can place is left unmatched. A line already
 * charged, disputed or set aside by staff is never matched again.
 */
class MatchCourierInvoiceLine
{
    use AsAction;

    /**
     * Consignments sent before this day were recharged by hand on the AWF-DEL invoices (Raul, 10 Dec 2026, HELP-5058).
     * ponytail: one date for every fulfilment, a fulfilment setting if a second one starts on another day.
     */
    public const string CHARGE_FROM = '2026-12-01';

    /** Extras that are part of an ordinary delivery: HD is the home delivery surcharge. */
    public const array ORDINARY_EXTRAS = ['HD'];

    public const array NAME_STOPWORDS = ['THE', 'LTD', 'LIMITED', 'UK', 'CO', 'AND', 'PLC', 'GROUP'];

    public function handle(CourierInvoiceLine $line): CourierInvoiceLine
    {
        if (in_array($line->state, [CourierInvoiceLineStateEnum::CHARGED, CourierInvoiceLineStateEnum::DISPUTED, CourierInvoiceLineStateEnum::SKIPPED], true)) {
            return $line;
        }

        $line->update($this->match($line));

        return ChargeCourierInvoiceLine::run($line);
    }

    /**
     * @return array{state: CourierInvoiceLineStateEnum, review_reason: string|null, fulfilment_customer_id: int|null, pallet_return_id: int|null}
     */
    private function match(CourierInvoiceLine $line): array
    {
        if ($line->sent_on && $line->sent_on->toDateString() < self::CHARGE_FROM) {
            return self::result(CourierInvoiceLineStateEnum::NOT_RECHARGED, __('Sent before :date, billed by hand', ['date' => self::CHARGE_FROM]));
        }

        if ($line->kind === 'extra') {
            return $this->matchExtra($line);
        }

        if ($line->references_consignment) {
            return $this->matchEarlierConsignment($line);
        }

        if (!$line->your_ref) {
            return self::result(CourierInvoiceLineStateEnum::UNMATCHED, __('No reference on the courier invoice'));
        }

        $words = self::words($line->your_ref);

        if (preg_match('/^GB\d+$/', $words[0] ?? '')) {
            return self::result(CourierInvoiceLineStateEnum::NOT_RECHARGED, __('Our own parcel'));
        }

        $customers = self::customersFor($line->fulfilment_id, $words);

        if ($customers->count() !== 1) {
            return self::result(
                CourierInvoiceLineStateEnum::UNMATCHED,
                $customers->isEmpty() ? __('Customer not recognised') : __('Reference fits several customers')
            );
        }

        /** @var FulfilmentCustomer $customer */
        $customer = $customers->first();
        $orders   = self::ordersFor($customer, $line->your_ref);

        if ($orders->count() !== 1) {
            return self::result(
                CourierInvoiceLineStateEnum::UNMATCHED,
                $orders->isEmpty() ? __('Order not found') : __('Order number is on several orders'),
                $customer->id
            );
        }

        return self::result(CourierInvoiceLineStateEnum::TO_CHARGE, null, $customer->id, $orders->first()->id);
    }

    /**
     * An extra belongs to the consignment printed above it; only the ordinary ones are charged without a look.
     *
     * @return array{state: CourierInvoiceLineStateEnum, review_reason: string|null, fulfilment_customer_id: int|null, pallet_return_id: int|null}
     */
    private function matchExtra(CourierInvoiceLine $line): array
    {
        /** @var CourierInvoiceLine|null $consignment */
        $consignment = CourierInvoiceLine::where('courier_invoice_id', $line->courier_invoice_id)
            ->where('consignment', $line->consignment)
            ->where('kind', 'consignment')
            ->where('position', '<', $line->position)
            ->orderByDesc('position')
            ->first();

        if (!$consignment) {
            return self::result(CourierInvoiceLineStateEnum::UNMATCHED, __('Consignment not found'));
        }

        $consignment = $this->handle($consignment);

        if (!in_array($consignment->state, [CourierInvoiceLineStateEnum::TO_CHARGE, CourierInvoiceLineStateEnum::CHARGED], true)) {
            return [
                'state'                  => $consignment->state === CourierInvoiceLineStateEnum::NOT_RECHARGED ? CourierInvoiceLineStateEnum::NOT_RECHARGED : CourierInvoiceLineStateEnum::UNMATCHED,
                'review_reason'          => $consignment->review_reason,
                'fulfilment_customer_id' => $consignment->fulfilment_customer_id,
                'pallet_return_id'       => $consignment->pallet_return_id,
            ];
        }

        $isOrdinary = in_array(Str::upper(trim((string) $line->description)), self::ORDINARY_EXTRAS, true);

        return self::result(
            $isOrdinary ? CourierInvoiceLineStateEnum::TO_CHARGE : CourierInvoiceLineStateEnum::REVIEW,
            $isOrdinary ? null : $line->description,
            $consignment->fulfilment_customer_id,
            $consignment->pallet_return_id
        );
    }

    /**
     * "0730433 RDT", "ANC2095 RTN" and a fee against "Job: 0730617" bill again for a consignment sent before: the
     * customer and order are that consignment's, and someone decides whether to recharge it.
     *
     * @return array{state: CourierInvoiceLineStateEnum, review_reason: string|null, fulfilment_customer_id: int|null, pallet_return_id: int|null}
     */
    private function matchEarlierConsignment(CourierInvoiceLine $line): array
    {
        $reason = match (true) {
            $line->kind === 'sundry'                                  => (string) $line->description,
            (bool) preg_match('/\bRDT\b/i', (string) $line->your_ref) => __('Redelivery'),
            (bool) preg_match('/\bRTN\b/i', (string) $line->your_ref) => __('Return'),
            default                                                   => __('Charged again for an earlier consignment'),
        };

        /** @var CourierInvoiceLine|null $earlier */
        $earlier = CourierInvoiceLine::where('fulfilment_id', $line->fulfilment_id)
            ->where('consignment', $line->references_consignment)
            ->where('kind', 'consignment')
            ->whereNull('references_consignment')
            ->where('id', '!=', $line->id)
            ->orderBy('id')
            ->first();

        if (!$earlier) {
            return self::result(CourierInvoiceLineStateEnum::UNMATCHED, $reason.' · '.__('earlier consignment :consignment not found', ['consignment' => $line->references_consignment]));
        }

        $earlier = $this->handle($earlier);

        if ($earlier->state === CourierInvoiceLineStateEnum::NOT_RECHARGED) {
            return self::result(CourierInvoiceLineStateEnum::NOT_RECHARGED, __('Our own parcel'));
        }

        return self::result(
            $earlier->fulfilment_customer_id ? CourierInvoiceLineStateEnum::REVIEW : CourierInvoiceLineStateEnum::UNMATCHED,
            $reason,
            $earlier->fulfilment_customer_id,
            $earlier->pallet_return_id
        );
    }

    /**
     * @param  list<string>  $words
     * @return Collection<int, FulfilmentCustomer>
     */
    public static function customersFor(int $fulfilmentId, array $words): Collection
    {
        $first = preg_replace('/[^A-Z]/', '', $words[0] ?? '');
        $two   = $first.preg_replace('/[^A-Z]/', '', $words[1] ?? '');

        if (strlen($first) < 3) {
            return collect();
        }

        return FulfilmentCustomer::query()
            ->where('fulfilment_id', $fulfilmentId)
            ->whereHas('customer', fn ($query) => $query->where('state', '!=', CustomerStateEnum::LOST))
            ->with('customer:id,name,company_name')
            ->get()
            ->filter(function (FulfilmentCustomer $customer) use ($first, $two) {
                $aliases = array_map(
                    fn ($alias) => preg_replace('/[^A-Z]/', '', Str::upper(Str::ascii((string) $alias))),
                    array_filter([...(array) $customer->courier_references, $customer->courierLabelName()])
                );
                if (in_array($first, $aliases, true) || in_array($two, $aliases, true)) {
                    return true;
                }

                $name = self::nameKey($customer->customer->company_name ?: $customer->customer->name);
                if ($name === '') {
                    return false;
                }

                return str_starts_with($name, $first) && strlen($first) >= 4
                    || str_starts_with($name, $two) && strlen($two) >= 6
                    || collect([...$aliases, $name])->contains(fn (string $key) => self::isTypo($first, substr($key, 0, max(strlen($first), 1))));
            })
            ->values();
    }

    /**
     * The orders whose customer reference holds, as a whole number, a number of four or more digits of the Your Ref.
     *
     * @return Collection<int, PalletReturn>
     */
    public static function ordersFor(FulfilmentCustomer $customer, string $yourRef): Collection
    {
        preg_match_all('/\d{4,}/', $yourRef, $matches);
        $numbers = array_values(array_unique($matches[0]));

        if (!$numbers) {
            return collect();
        }

        return PalletReturn::query()
            ->where('fulfilment_customer_id', $customer->id)
            ->where('state', '!=', PalletReturnStateEnum::CANCEL)
            ->where(function ($query) use ($numbers) {
                foreach ($numbers as $number) {
                    $query->orWhereRaw('customer_reference::text like ?', ['%'.$number.'%']);
                }
            })
            ->get(['id', 'customer_reference'])
            ->filter(function (PalletReturn $palletReturn) use ($numbers) {
                preg_match_all('/\d+/', (string) $palletReturn->customer_reference, $found);

                return (bool) array_intersect($numbers, $found[0]);
            })
            ->values();
    }

    /**
     * @return list<string>
     */
    private static function words(string $yourRef): array
    {
        return array_values(array_filter(preg_split('/\s+/', Str::upper(trim($yourRef)))));
    }

    private static function nameKey(?string $name): string
    {
        $words = array_filter(
            preg_split('/[^A-Z0-9]+/', Str::upper(Str::ascii((string) $name))),
            fn (string $word) => $word !== '' && !in_array($word, self::NAME_STOPWORDS, true)
        );

        return implode('', $words);
    }

    /**
     * CHIPPERFILED, CHIPERFIELD and CPMPASS are CHIPPERFIELD and COMPASS: the longer the word, the more slips allowed.
     */
    private static function isTypo(string $word, string $key): bool
    {
        $length = strlen($word);

        if ($length < 6 || $key === '') {
            return false;
        }

        return levenshtein($word, $key) <= ($length >= 10 ? 3 : 1);
    }

    /**
     * @return array{state: CourierInvoiceLineStateEnum, review_reason: string|null, fulfilment_customer_id: int|null, pallet_return_id: int|null}
     */
    private static function result(CourierInvoiceLineStateEnum $state, ?string $reason, ?int $fulfilmentCustomerId = null, ?int $palletReturnId = null): array
    {
        return [
            'state'                  => $state,
            'review_reason'          => $reason,
            'fulfilment_customer_id' => $fulfilmentCustomerId,
            'pallet_return_id'       => $palletReturnId,
        ];
    }
}
