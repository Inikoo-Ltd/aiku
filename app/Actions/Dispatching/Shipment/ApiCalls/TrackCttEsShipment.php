<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 19:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\Shipment\ApiCalls;

use App\Models\Dispatching\Shipment;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Lorisleiva\Actions\Concerns\AsAction;
use RuntimeException;

/**
 * Asks CTT Express where each parcel of the shipment is (item-history-api, view APITRACK, with the
 * token that books the labels). Asked by the shipping code, CTT answers for the first parcel only,
 * so each parcel is asked by its item code: the shipping code followed by 001, 002...
 * A parcel's state is its latest STATUS event; it counts as delivered when that event says
 * "Entregado" (an exact match, so "No entregado" never marks it). The shipment counts as delivered
 * once every parcel is, at the time the last one was.
 */
class TrackCttEsShipment
{
    use AsAction;
    use WithShipmentDeliveredToPlatforms;

    public const string DELIVERED = 'entregado';

    public const int RATE_LIMIT_RETRIES = 3;
    public const int RATE_LIMIT_DEFAULT_WAIT_SECONDS = 15;
    public const int RATE_LIMIT_MAX_WAIT_SECONDS = 60;

    public function handle(Shipment $shipment): Shipment
    {
        $ctt  = CallApiCttEsShipping::make();
        $code = (string)($shipment->tracking ?: Arr::first($shipment->trackings ?? []));

        $parcels     = max(1, (int)$shipment->number_parcels);
        $statuses    = [];
        $codes       = [];
        $deliveredAt = [];

        for ($parcel = 1; $code !== '' && $parcel <= $parcels; $parcel++) {
            $itemCode = $parcels == 1 ? $code : $code.str_pad((string)$parcel, 3, '0', STR_PAD_LEFT);
            $status   = $this->latestStatus($ctt, $shipment, $itemCode);
            if (!$status) {
                continue;
            }

            $description = trim((string)Arr::get($status, 'description'));
            $statuses[]  = $description;
            $codes[]     = (string)Arr::get($status, 'code');

            if (mb_strtolower($description) === self::DELIVERED) {
                $deliveredAt[] = $status['at']->setTimezone(config('app.timezone'));
            }
        }

        $shipment->tracked_at = now();
        if ($statuses) {
            $shipment->carrier_status = implode(', ', array_unique($statuses));
            $shipment->data           = array_merge($shipment->data ?? [], ['ctt_status_codes' => array_values(array_unique($codes))]);
        }
        if (!$shipment->delivered_at && $code !== '' && count($deliveredAt) == $parcels) {
            $shipment->delivered_at = max($deliveredAt);
        }

        $isNewlyDelivered = $shipment->isDirty('delivered_at');
        $shipment->save();

        $this->tellPlatformsIfNewlyDelivered($shipment, $isNewlyDelivered);

        return $shipment;
    }

    /**
     * The parcel's latest STATUS event, or null when CTT has nothing for it (204 or an empty history).
     * Too many requests is waited out (CTT's Retry-After, at most a minute) and asked again a few
     * times; a refusal that persists (rejected token, still too many requests or a server error) is
     * thrown so the run stops.
     */
    private function latestStatus(CallApiCttEsShipping $ctt, Shipment $shipment, string $itemCode): ?array
    {
        $request = fn (bool $forceRefresh) => Http::withToken($ctt->getAccessToken($shipment->shipper, $forceRefresh))
            ->acceptJson()
            ->connectTimeout(10)
            ->timeout(20)
            ->get($ctt->getBaseUrl().'/trf/item-history-api/history/'.$itemCode, ['view' => 'APITRACK']);

        $response = $request(false);
        if ($response->status() == 401) {
            $response = $request(true);
        }

        for ($retry = 1; $response->status() == 429 && $retry <= self::RATE_LIMIT_RETRIES; $retry++) {
            $wait = (int)$response->header('Retry-After') ?: self::RATE_LIMIT_DEFAULT_WAIT_SECONDS * $retry;
            Sleep::for(min(max($wait, 1), self::RATE_LIMIT_MAX_WAIT_SECONDS))->seconds();
            $response = $request(false);
        }

        if (in_array($response->status(), [401, 403, 429]) || $response->serverError()) {
            throw new RuntimeException('CTT Spain tracking refused: HTTP '.$response->status(), $response->status());
        }

        if (!$response->successful()) {
            return null;
        }

        return collect((array)$response->json('data.shipping_history.events'))
            ->filter(fn ($event) => is_array($event) && Arr::get($event, 'type') == 'STATUS')
            ->map(fn (array $event) => array_merge($event, ['at' => rescue(fn () => Carbon::parse(Arr::get($event, 'event_date')), null, false)]))
            ->filter(fn (array $event) => $event['at'] !== null)
            ->sortBy(fn (array $event) => $event['at']->getTimestamp())
            ->last();
    }
}
