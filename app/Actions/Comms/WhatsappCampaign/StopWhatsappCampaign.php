<?php

/*
 * Author: eka yudinata (https://github.com/ekayudinata)
 * Copyright (c) 2026, eka yudinata
 */

namespace App\Actions\Comms\WhatsappCampaign;

use App\Actions\Comms\WhatsappCampaign\Hydrators\WhatsappCampaignHydrateStats;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithMarketingEditAuthorisation;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Comms\WhatsappCampaign\WhatsappCampaignStateEnum;
use App\Enums\Comms\WhatsappDeliveryChannel\WhatsappDeliveryChannelStateEnum;
use App\Models\Catalogue\Shop;
use App\Models\Comms\WhatsappCampaign;
use App\Models\SysAdmin\Organisation;
use Lorisleiva\Actions\ActionRequest;

/**
 * Channels waiting to start are stopped here; a channel already sending sees the stopped
 * campaign before its next contact and stops itself, so what was sent stays sent.
 */
class StopWhatsappCampaign extends OrgAction
{
    use WithActionUpdate;
    use WithMarketingEditAuthorisation;

    public function handle(WhatsappCampaign $campaign): WhatsappCampaign
    {
        if ($campaign->state != WhatsappCampaignStateEnum::SENDING) {
            return $campaign;
        }

        $this->update($campaign, [
            'state'      => WhatsappCampaignStateEnum::STOPPED,
            'stopped_at' => now(),
        ]);

        $campaign->deliveryChannels()
            ->whereIn('state', [
                WhatsappDeliveryChannelStateEnum::IN_PROCESS,
                WhatsappDeliveryChannelStateEnum::READY,
            ])
            ->update(['state' => WhatsappDeliveryChannelStateEnum::STOPPED]);

        WhatsappCampaignHydrateStats::dispatch($campaign->id);

        return $campaign->refresh();
    }

    public function asController(Organisation $organisation, Shop $shop, WhatsappCampaign $whatsappCampaign, ActionRequest $request): WhatsappCampaign
    {
        $this->initialisationFromShop($shop, $request);

        return $this->handle($whatsappCampaign);
    }
}
