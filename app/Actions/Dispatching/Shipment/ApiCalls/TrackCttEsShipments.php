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
use Lorisleiva\Actions\Concerns\AsAction;
use RuntimeException;
use Sentry;
use Throwable;

/**
 * CTT Express delivers in Spain and Portugal in a few days, so a parcel still undelivered after
 * 30 days is lost or returned and is no longer asked about. A refusal from CTT (rejected token, too
 * many requests, a server error or no answer) ends the run, and so does reaching 45 minutes, so a run
 * never outlives the hour; the next hour carries on from the shipments still undelivered.
 * Production only: a copy of the production database elsewhere would otherwise mark real merchants'
 * Shopify orders delivered.
 */
class TrackCttEsShipments
{
    use AsAction;

    public const int MAX_RUN_MINUTES = 45;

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

        Shipment::whereNull('delivered_at')
            ->where('created_at', '>', now()->subDays(30))
            ->whereHas('shipper', fn ($query) => $query->where('api_shipper', 'ctt-es')->whereNotNull('settings->client_id'))
            ->with('shipper')
            ->eachById(function (Shipment $shipment) use (&$stats, $stopAt) {
                if (now()->gt($stopAt)) {
                    return false;
                }

                try {
                    if (TrackCttEsShipment::run($shipment)->delivered_at) {
                        $stats['delivered']++;
                    }
                    $stats['checked']++;
                } catch (QueryException $e) {
                    Sentry::captureException($e);

                    return false;
                } catch (RuntimeException|ConnectionException $e) {
                    Sentry::captureMessage('CTT Spain tracking stopped after '.$stats['checked'].' shipments: '.$e->getMessage(), Sentry\Severity::warning());

                    return false;
                } catch (Throwable $e) {
                    Sentry::captureException($e);
                }

                usleep(200000);
            });

        return $stats;
    }

    public function asCommand(Command $command): int
    {
        $stats = $this->handle();
        $command->info("Checked {$stats['checked']} CTT Spain shipments, {$stats['delivered']} delivered");

        return 0;
    }
}
