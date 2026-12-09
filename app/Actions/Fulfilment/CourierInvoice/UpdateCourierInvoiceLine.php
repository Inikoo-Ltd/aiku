<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\CourierInvoice;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithFulfilmentShopEditAuthorisation;
use App\Enums\Fulfilment\CourierInvoiceLine\CourierInvoiceLineStateEnum;
use App\Models\Fulfilment\CourierInvoiceLine;
use App\Models\Fulfilment\PalletReturn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * What staff decide about a courier line: which order it is (given by the order's reference, which also says whose
 * it is), and whether it is charged, disputed with the courier or not charged. Placing a line can teach the customer
 * the first word of its Your Ref, which places the other lines waiting with that word and those of later invoices. A charged line can only be sent back to review, which takes the charge off its bill while that is not invoiced.
 */
class UpdateCourierInvoiceLine extends OrgAction
{
    use WithFulfilmentShopEditAuthorisation;

    private CourierInvoiceLine $courierInvoiceLine;

    /**
     * @param  array{order_reference?: string, state?: string, remember_reference?: bool}  $modelData
     * @throws ValidationException
     */
    public function handle(CourierInvoiceLine $courierInvoiceLine, array $modelData): CourierInvoiceLine
    {
        if ($courierInvoiceLine->state === CourierInvoiceLineStateEnum::CHARGED) {
            if (Arr::get($modelData, 'state') !== CourierInvoiceLineStateEnum::REVIEW->value) {
                throw ValidationException::withMessages(['state' => __('This line is already charged: remove the charge first.')]);
            }

            return ChargeCourierInvoiceLine::undo($courierInvoiceLine);
        }

        $changes = [];

        if (filled(Arr::get($modelData, 'order_reference'))) {
            /** @var PalletReturn|null $palletReturn */
            $palletReturn = PalletReturn::where('fulfilment_id', $courierInvoiceLine->fulfilment_id)
                ->where('reference', trim($modelData['order_reference']))
                ->first();

            if (!$palletReturn) {
                throw ValidationException::withMessages(['order_reference' => __('No order :reference in this fulfilment.', ['reference' => $modelData['order_reference']])]);
            }

            $changes['pallet_return_id']       = $palletReturn->id;
            $changes['fulfilment_customer_id'] = $palletReturn->fulfilment_customer_id;
            $changes['state']                  = CourierInvoiceLineStateEnum::TO_CHARGE;

            if (Arr::get($modelData, 'remember_reference') && $courierInvoiceLine->your_ref) {
                $this->rememberReference($palletReturn, $courierInvoiceLine->your_ref);
            }
        }

        if (filled(Arr::get($modelData, 'state'))) {
            $changes['state'] = CourierInvoiceLineStateEnum::from($modelData['state']);
        }

        if (($changes['state'] ?? null) === CourierInvoiceLineStateEnum::TO_CHARGE && !($changes['pallet_return_id'] ?? $courierInvoiceLine->pallet_return_id)) {
            throw ValidationException::withMessages(['state' => __('Give the order first.')]);
        }

        $courierInvoiceLine->update($changes);

        return ChargeCourierInvoiceLine::run($courierInvoiceLine);
    }

    private function rememberReference(PalletReturn $palletReturn, string $yourRef): void
    {
        $word = Str::upper((string) preg_replace('/[^A-Za-z]/', '', explode(' ', trim($yourRef))[0]));

        if (strlen($word) < 3 || preg_match('/^GB$/', $word)) {
            return;
        }

        $fulfilmentCustomer = $palletReturn->fulfilmentCustomer;
        $references         = (array) $fulfilmentCustomer->courier_references;

        if (in_array($word, $references, true)) {
            return;
        }

        $fulfilmentCustomer->update(['courier_references' => [...$references, $word]]);

        CourierInvoiceLine::where('fulfilment_id', $fulfilmentCustomer->fulfilment_id)
            ->where('state', CourierInvoiceLineStateEnum::UNMATCHED)
            ->whereNull('fulfilment_customer_id')
            ->where('id', '!=', $this->courierInvoiceLine->id)
            ->each(fn (CourierInvoiceLine $line) => MatchCourierInvoiceLine::run($line));
    }

    public function rules(): array
    {
        return [
            'order_reference'    => ['sometimes', 'nullable', 'string', 'max:64'],
            'state'              => ['sometimes', 'nullable', Rule::in([
                CourierInvoiceLineStateEnum::TO_CHARGE->value,
                CourierInvoiceLineStateEnum::DISPUTED->value,
                CourierInvoiceLineStateEnum::SKIPPED->value,
                CourierInvoiceLineStateEnum::REVIEW->value,
            ])],
            'remember_reference' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @throws ValidationException
     */
    public function asController(CourierInvoiceLine $courierInvoiceLine, ActionRequest $request): CourierInvoiceLine
    {
        $this->courierInvoiceLine = $courierInvoiceLine;
        $this->initialisationFromFulfilment($courierInvoiceLine->courierInvoice->fulfilment, $request);

        return $this->handle($courierInvoiceLine, $this->validatedData);
    }

    public function action(CourierInvoiceLine $courierInvoiceLine, array $modelData): CourierInvoiceLine
    {
        $this->asAction           = true;
        $this->courierInvoiceLine = $courierInvoiceLine;
        $this->initialisationFromFulfilment($courierInvoiceLine->courierInvoice->fulfilment, $modelData);

        return $this->handle($courierInvoiceLine, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
