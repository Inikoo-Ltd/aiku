<?php

/*
 * Author: eka yudinata (https://github.com/ekayudinata)
 * Copyright (c) 2026, eka yudinata
 */

namespace App\Actions\Comms\WhatsappCampaign;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithMarketingEditAuthorisation;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Comms\WhatsappCampaign\WhatsappCampaignStateEnum;
use App\Enums\Comms\WhatsappDeliveryChannel\WhatsappDeliveryChannelStateEnum;
use App\Models\Catalogue\Shop;
use App\Models\Comms\WhatsappCampaign;
use App\Models\SysAdmin\Organisation;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * Sends every channel that did not finish again. A channel left in sending by a job that
 * died is taken too; the channel lock keeps it from running beside a job that is in fact
 * still alive, and contacts that already have a message (sent or failed) are skipped, so
 * nobody is messaged twice.
 */
class ResumeWhatsappCampaign extends OrgAction
{
    use WithActionUpdate;
    use WithMarketingEditAuthorisation;

    /**
     * @throws ValidationException
     */
    public function handle(WhatsappCampaign $campaign): WhatsappCampaign
    {
        if ($campaign->state != WhatsappCampaignStateEnum::STOPPED) {
            return $campaign;
        }

        if (!$campaign->deliveryChannels()->exists()) {
            throw ValidationException::withMessages([
                'campaign' => __('This campaign never started sending, so there is nothing to resume.'),
            ]);
        }

        $this->update($campaign, [
            'state'      => WhatsappCampaignStateEnum::SENDING,
            'stopped_at' => null,
        ]);

        $channels = $campaign->deliveryChannels()
            ->whereIn('state', [
                WhatsappDeliveryChannelStateEnum::STOPPED,
                WhatsappDeliveryChannelStateEnum::SENDING,
            ])
            ->get();

        foreach ($channels as $channel) {
            $channel->update(['state' => WhatsappDeliveryChannelStateEnum::READY]);

            SendWhatsappDeliveryChannel::dispatch($channel->id)->delay(2);
        }

        UpdateWhatsappCampaignSentState::run($campaign->refresh());

        return $campaign->refresh();
    }

    public function asController(Organisation $organisation, Shop $shop, WhatsappCampaign $whatsappCampaign, ActionRequest $request): WhatsappCampaign
    {
        $this->initialisationFromShop($shop, $request);

        return $this->handle($whatsappCampaign);
    }

    public static function canResume(WhatsappCampaign $campaign): bool
    {
        return $campaign->state == WhatsappCampaignStateEnum::STOPPED
            && $campaign->deliveryChannels()->exists();
    }
}
