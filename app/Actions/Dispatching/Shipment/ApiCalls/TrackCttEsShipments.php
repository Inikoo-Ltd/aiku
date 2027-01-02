<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 19:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\Shipment\ApiCalls;

use App\Models\Dispatching\Shipment;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Sleep;
use Lorisleiva\Actions\Concerns\AsAction;
use RuntimeException;
use Sentry;
use Throwable;

/**
 * CTT Express delivers in Spain and Portugal in a few days, so a parcel still undelivered after
 * 30 days is lost or returned and is no longer asked about. CTT answers only a few dozen requests
 * an hour, so the shipments are asked in turns (see queue()): only a delivery from the last day
 * reaches the merchant's Shopify store, so recent parcels come first. Requests are paced and too
 * many requests is waited out (see TrackCttEsShipment); a refusal that persists (rejected token,
 * too many requests, a server error or no answer) ends the run, and so does reaching 45 minutes,
 * so a run never outlives the hour. Too many requests is how a normal run ends, so it is reported
 * only when CTT answered nothing at all before it.
 * Production only: a copy of the production database elsewhere would otherwise mark real merchants'
 * Shopify orders delivered.
 */
class TrackCttEsShipments
{
    use AsAction;

    public const int MAX_RUN_MINUTES = 45;
    public const int PAUSE_MILLISECONDS = 500;
    public const int RECENT_DAYS = 7;

    public string $commandSignature = 'shipments:track_ctt_es';

    /**
     * @return array{checked: int, delivered: int}
     */
    public function handle(): array
    {
        $stats = ['checked' => 0, 'delivered' => 0];

        if (!app()->isProduction()) {
            return $stats;
        }

        $stopAt = now()->addMinutes(self::MAX_RUN_MINUTES);

        foreach ($this->queue()->chunk(100) as $ids) {
            $shipments = Shipment::with('shipper')->whereIn('id', $ids)->get()->keyBy('id');

            foreach ($ids as $id) {
                $shipment = $shipments->get($id);
                if (!$shipment) {
                    continue;
                }
                if (now()->gt($stopAt)) {
                    return $stats;
                }

                try {
                    if (TrackCttEsShipment::run($shipment)->delivered_at) {
                        $stats['delivered']++;
                    }
                    $stats['checked']++;
                } catch (QueryException $e) {
                    Sentry::captureException($e);

                    return $stats;
                } catch (RuntimeException|ConnectionException $e) {
                    if ($e->getCode() !== 429 || $stats['checked'] === 0) {
                        Sentry::captureMessage('CTT Spain tracking stopped after '.$stats['checked'].' shipments: '.$e->getMessage(), Sentry\Severity::warning());
                    }

                    return $stats;
                } catch (Throwable $e) {
                    Sentry::captureException($e);
                }

                Sleep::for(self::PAUSE_MILLISECONDS)->milliseconds();
            }
        }

        return $stats;
    }

    /**
     * The undelivered shipments to ask about, in the order they are asked: those of the last week
     * first, since their deliveries can still reach Shopify, then the older ones; within each, the
     * ones never asked about, then the ones asked about longest ago, newest first. CTT allows few
     * requests an hour, so a run cut short leaves the next one to start where this one stopped
     * instead of asking about the same parcels again.
     *
     * @return \Illuminate\Support\Collection<int, int>
     */
    public function queue(): \Illuminate\Support\Collection
    {
        return Shipment::whereNull('delivered_at')
            ->where('created_at', '>', now()->subDays(30))
            ->whereHas('shipper', fn ($query) => $query->where('api_shipper', 'ctt-es')->whereNotNull('settings->client_id'))
            ->orderByRaw('(created_at > ?) desc', [now()->subDays(self::RECENT_DAYS)])
            ->orderByRaw('tracked_at asc nulls first')
            ->orderByDesc('id')
            ->pluck('id');
    }

    public function asCommand(Command $command): int
    {
        $stats = $this->handle();
        $command->info("Checked {$stats['checked']} CTT Spain shipments, {$stats['delivered']} delivered");

        return 0;
    }
}
