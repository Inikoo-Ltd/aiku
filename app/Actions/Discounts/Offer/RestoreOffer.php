<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 29 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Discounts\Offer;

use App\Actions\Discounts\Offer\Traits\HandlesOfferSideEffects;
use App\Enums\Discounts\Offer\OfferStateEnum;
use App\Enums\Discounts\OfferAllowance\OfferAllowanceStateEnum;
use App\Models\Discounts\Offer;
use Illuminate\Support\Carbon;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Puts an offer back to a state taken earlier with snapshot(), also when it was finished since, which no other action
 * undoes. A running offer is kept as "on", because time alone moves it from scheduled to active. A draft without a
 * start date stays a draft.
 */
class RestoreOffer
{
    use AsObject;
    use HandlesOfferSideEffects;

    private const string ON = 'on';

    /**
     * @return array<string, mixed>
     */
    public static function snapshot(Offer $offer): array
    {
        return [
            'state'      => self::stateOf($offer->state->value, $offer),
            'start_at'   => $offer->start_at?->toIso8601String(),
            'end_at'     => $offer->end_at?->toIso8601String(),
            'allowances' => $offer->offerAllowances->sortBy('id')->mapWithKeys(fn ($offerAllowance) => [
                $offerAllowance->id => [
                    'state'  => self::stateOf($offerAllowance->state->value, $offer),
                    'end_at' => $offerAllowance->end_at?->toIso8601String(),
                    'data'   => $offerAllowance->data,
                ],
            ])->all(),
        ];
    }

    public function handle(Offer $offer, array $snapshot): Offer
    {
        $startAt = $snapshot['start_at'] ? Carbon::parse($snapshot['start_at']) : null;
        $endAt   = $snapshot['end_at'] ? Carbon::parse($snapshot['end_at']) : null;
        $state   = $snapshot['state'] === self::ON ? Offer::stateForDates($startAt, $endAt) : OfferStateEnum::from($snapshot['state']);

        foreach ($offer->offerAllowances as $offerAllowance) {
            $allowance = $snapshot['allowances'][$offerAllowance->id] ?? null;
            if (!$allowance) {
                continue;
            }

            $offerAllowance->update([
                'state'  => $allowance['state'] === self::ON
                    ? OfferAllowanceStateEnum::from(Offer::stateForDates($startAt, $endAt)->value)
                    : OfferAllowanceStateEnum::from($allowance['state']),
                'end_at' => $allowance['end_at'] ? Carbon::parse($allowance['end_at']) : null,
                'data'   => $allowance['data'],
            ]);
        }

        $offer->update(['state' => $state, 'start_at' => $startAt, 'end_at' => $endAt]);

        UpdateOfferAllowanceSignature::run($offer);
        $this->handleOfferSideEffects($offer);

        return $offer;
    }

    private static function stateOf(string $state, Offer $offer): string
    {
        $isScheduled = $state === OfferStateEnum::IN_PROCESS->value && $offer->start_at;

        return $isScheduled || $state === OfferStateEnum::ACTIVE->value ? self::ON : $state;
    }
}
