<?php

/*
 * Created: Wed, 23 Dec 2026
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\TrafficSource;

use App\Enums\CRM\TrafficSource\TrafficSourcesTypeEnum;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Click rows carry IPs, kept only as long as fraud prevention justifies: the attribution window,
 * 90 days. The campaign of an order is read from its click, so it is copied onto the order before
 * the click goes.
 */
class PruneTrafficSourceClicks
{
    use AsAction;

    public function handle(): int
    {
        $this->keepCampaignsOnOrders();

        return DB::table('traffic_source_clicks')
            ->where('created_at', '<', now()->subDays(ParseGoogleAdsClick::WINDOW_DAYS))
            ->delete();
    }

    /**
     * The campaign Google reported for the click wins over the one in its URL, and a URL campaign
     * never replaces what the order already has: a later visit through the same link logs a click
     * Google may not have reported on.
     */
    private function keepCampaignsOnOrders(): void
    {
        DB::update(
            'UPDATE orders
                SET google_ads_campaign_ref = COALESCE(clicks.google_campaign_ref, clicks.campaign_ref)
               FROM (
                   SELECT DISTINCT ON (shop_id, click_id) shop_id, click_id, google_campaign_ref, campaign_ref
                     FROM traffic_source_clicks
                    WHERE type = ?
                      AND click_id IS NOT NULL
                      AND COALESCE(google_campaign_ref, campaign_ref) IS NOT NULL
                    ORDER BY shop_id, click_id, google_campaign_ref NULLS LAST, id DESC
               ) AS clicks
              WHERE orders.shop_id = clicks.shop_id
                AND orders.google_ads_click_id = clicks.click_id
                AND (orders.google_ads_campaign_ref IS NULL OR clicks.google_campaign_ref IS NOT NULL)
                AND orders.google_ads_campaign_ref IS DISTINCT FROM COALESCE(clicks.google_campaign_ref, clicks.campaign_ref)',
            [TrafficSourcesTypeEnum::GOOGLE_ADS->value]
        );
    }
}
