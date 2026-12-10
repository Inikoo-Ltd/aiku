<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 10 Jan 2024 16:41:28 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

use App\Broadcasting\ChatListChannel;
use App\Broadcasting\MobileRecordChannel;
use App\Broadcasting\MetaChatSessionChannel;
use App\Broadcasting\WhatsappCallChannel;
use App\Actions\SysAdmin\User\GetUserOrderAlerts;
use App\Models\Chat\ChatAgent;
use App\Models\Chat\ChatAssignment;
use App\Models\Chat\ChatSession;
use App\Models\Chat\SlackChannel;
use App\Models\CRM\WebUser;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Inventory\Warehouse;
use App\Models\Dropshipping\ShopifyUser;
use App\Models\Helpers\Ticket;
use App\Models\Goods\TradeUnit;
use App\Models\Masters\MasterAsset;
use App\Models\Masters\MasterProductCategory;
use App\Models\Masters\MasterShop;
use App\Models\SysAdmin\User;
use App\Models\Web\Website;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('retina.pc-clone.{parentId}', function (int|string $shopifyUserId) {
    return true;
});

Broadcast::channel('retina.image.generation.{userId}', function (int|string $shopifyUserId) {
    return true;
});

Broadcast::channel('shopify.upload-product.{shopifyUserId}', function (WebUser|ShopifyUser $user, int|string $shopifyUserId) {
    return true;
});

Broadcast::channel('shopify.{shopifyUserId}.upload-product.{portfolioId}', function (int|string $shopifyUserId, int|string $portfolioId) {
    return true;
});

Broadcast::channel('platform.{platformUserId}.fetch-product', function (int|string $platformUserId, int|string $portfolioId) {
    return true;
});

Broadcast::channel('woo.{wooCommerceUserId}.upload-product.{portfolioId}', function (int|string $wooCommerceUserId, int|string $portfolioId) {
    return true;
});

Broadcast::channel('channel.{customerSalesChannelId}.upload-product', function (int|string $customerSalesChannelId) {
    return true;
});

Broadcast::channel('ebay.{ebayUserId}.upload-product.{portfolioId}', function (int|string $ebayUser, int|string $portfolioId) {
    return true;
});

Broadcast::channel('amazon.{amazonUserId}.upload-product.{portfolioId}', function (int|string $amazonUser, int|string $portfolioId) {
    return true;
});

Broadcast::channel('magento.{amazonUserId}.upload-product.{portfolioId}', function (int|string $magentoUser, int|string $portfolioId) {
    return true;
});

Broadcast::channel('grp.personal.{userID}', function (User $user, int $userID) {
    return $userID === $user->id;
});

Broadcast::channel('grp.slack-direct.{userID}', function (User $user, int $userID) {
    return $userID === $user->id;
});

Broadcast::channel('grp.slack.{groupId}', function (User $user, int $groupId) {
    return $user->group_id === $groupId && SlackChannel::userMayReadPublicChannels($user) && SlackChannel::visibleTo($user)->whereNull('slack_team_id')->exists();
});

Broadcast::channel('grp.slack.{groupId}.team.{teamId}', function (User $user, int $groupId, string $teamId) {
    return $user->group_id === $groupId && SlackChannel::userMayReadPublicChannels($user) && SlackChannel::visibleTo($user)->where('slack_team_id', $teamId)->exists();
});

Broadcast::channel('grp.employee.{employeeID}.clocking', function (User $user, int $employeeID) {
    return $user->employees()->where('id', $employeeID)->exists();
});

Broadcast::channel('grp.purchase_order.{purchaseOrderId}', function (User $user, int $purchaseOrderId) {
    $purchaseOrder = \App\Models\Procurement\PurchaseOrder::find($purchaseOrderId);

    return $purchaseOrder && $user->authTo([
        'procurement.'.$purchaseOrder->organisation_id.'.view',
        'supply-chain.view',
    ]);
});

Broadcast::channel('grp.production.{productionId}.floor', function (User $user, int $productionId) {
    $production = \App\Models\Production\Production::find($productionId);

    return $production && $user->authTo([
        'org-supervisor.'.$production->organisation_id,
        'productions-view.'.$production->organisation_id,
        "productions_operations.{$production->id}.view",
    ]);
});

Broadcast::channel('grp.org.{organisationId}.dispatching-backlog', function (User $user, int $organisationId) {
    return \App\Models\Inventory\Warehouse::where('organisation_id', $organisationId)
        ->get()
        ->contains(fn (\App\Models\Inventory\Warehouse $warehouse) => \App\Actions\UI\Dispatch\ShowDispatchHub::canViewDispatching($user, $warehouse));
});

Broadcast::channel('grp.org.{organisationId}.partner-production', function (User $user, int $organisationId) {
    return $user->authTo("procurement.$organisationId.view");
});

Broadcast::channel('grp.org.{organisationId}.production-queues', function (User $user, int $organisationId) {
    if ($user->authTo(['org-supervisor.'.$organisationId, 'productions-view.'.$organisationId])) {
        return true;
    }

    return \App\Models\Production\Production::where('organisation_id', $organisationId)
        ->pluck('id')
        ->contains(fn (int $productionId) => $user->authTo([
            "productions_operations.$productionId.view",
            "productions_procurement.$productionId.view",
        ]));
});

Broadcast::channel('grp.org.{organisationId}.incoming-purchase-orders', function (User $user, int $organisationId) {
    return $user->authTo("procurement.$organisationId.view");
});

Broadcast::channel('grp.shop.{shopId}.new-orders', function (User $user, int $shopId) {
    return GetUserOrderAlerts::make()->canHear($user, $shopId);
});

Broadcast::channel('grp.ticket.{ticketId}', function (User $user, int $ticketId) {
    return Ticket::whereKey($ticketId)->where('group_id', $user->group_id)->visibleTo($user)->exists();
});

Broadcast::channel('grp.master-shop.{masterShopId}', function (User $user, int $masterShopId) {
    return MasterShop::where('id', $masterShopId)->value('group_id') === $user->group_id;
});

Broadcast::channel('grp.master-asset.{masterAssetId}', function (User $user, int $masterAssetId) {
    return MasterAsset::where('id', $masterAssetId)->value('group_id') === $user->group_id;
});

Broadcast::channel('grp.trade-unit.{tradeUnitId}', function (User $user, int $tradeUnitId) {
    return TradeUnit::where('id', $tradeUnitId)->value('group_id') === $user->group_id;
});

Broadcast::channel('grp.master-product-category.{masterProductCategoryId}', function (User $user, int $masterProductCategoryId) {
    return MasterProductCategory::where('id', $masterProductCategoryId)->value('group_id') === $user->group_id;
});

Broadcast::channel('grp.download-progress.{userID}', function (User $user, int $userID) {
    return $userID === $user->id;
});

Broadcast::channel('grp.{groupID}.general', function (User $user, int $groupID) {
    return $user->group_id === $groupID;
});

Broadcast::channel('grp.{groupID}.devops.ci', function (User $user, int $groupID) {
    return $user->group_id === $groupID && $user->hasGroupAccess();
});

Broadcast::channel('grp.{groupID}.devops.servers', function (User $user, int $groupID) {
    return $user->group_id === $groupID && $user->hasGroupAccess();
});

Broadcast::channel('grp.{groupID}.mailshots.{mailshotId}', function (User $user, int $groupID, int $mailshotId) {
    return $user->group_id === $groupID;
});

Broadcast::channel('grp.{groupID}.whatsapp-campaigns.{campaignId}', function (User $user, int $groupID, int $campaignId) {
    return $user->group_id === $groupID;
});

Broadcast::channel('grp.{groupID}.fulfilmentCustomer.{userID}', function (User $user, int $groupID, int $userID) {
    return $user->id === $userID;
});

Broadcast::channel('grp.live.users', function (User $user) {
    return [
        'id'    => $user->id,
        'alias' => $user->slug,
        'name'  => $user->contact_name,
    ];
});

Broadcast::channel('retina.{websiteId}.website', function (Webuser $webUser, int|string $websiteId) {
    return (int) $websiteId === $webUser->website_id;
});

Broadcast::channel('retina.{customerID}.customer', function (Webuser $webUser, int|string $customerID) {
    return (int) $customerID === $webUser->customer_id;
});

Broadcast::channel('retina.personal.{webUserID}', function (Webuser $webUser, int|string $webUserID) {
    return (int) $webUserID === $webUser->id;
});


Broadcast::channel('webpage.{webpage}.preview', function (User $user) {
    return true;
});


Broadcast::channel("header-footer.{website}.preview", function (User $user) {
    return true;
});

Broadcast::channel("app.general", function () {
    return true;
});

Broadcast::channel("grp.dn.{deliveryNoteId}", function (User|WebUser|ShopifyUser $user, int $deliveryNoteId) {
    return $user instanceof User && (DeliveryNote::find($deliveryNoteId)?->canBeViewedBy($user) ?? false);
});

Broadcast::channel("translate.{randomString}.channel", function () {
    return true;
});

Broadcast::channel("upload-portfolio-to-r2.{randomString}", function () {
    return true;
});


Broadcast::channel("updateWebblocks.{websiteSlug}", function () {
    return true;
});

Broadcast::channel("grp.{organisation}.stock_movement", function (User|WebUser|ShopifyUser $user, string $organisation) {
    return $user instanceof User && $user->authorisedOrganisations()->where('organisations.slug', $organisation)->exists();
});

Broadcast::channel("grp.{organisation}.product_availability", function (User $user, string $organisation) {
    return $user->authorisedOrganisations()->where('organisations.slug', $organisation)->exists();
});

Broadcast::channel("grp.{organisation}.warehouse.{warehouse}.low_stock_audit", function (User|WebUser|ShopifyUser $user, string $organisation, string $warehouse) {
    if (!$user instanceof User) {
        return false;
    }

    $warehouseModel = Warehouse::where('slug', $warehouse)->whereHas('organisation', fn ($query) => $query->where('slug', $organisation))->first();

    return $warehouseModel !== null && $user->authTo([
        "inventory.$warehouseModel->organisation_id.view",
        "accounting.$warehouseModel->organisation_id.view",
        "supervisor-stocks.$warehouseModel->id.view",
        "stocks.$warehouseModel->id.view",
        "fulfilment.$warehouseModel->id.view",
    ]);
});

Broadcast::channel("grp.{order}.transaction_update", function (User $user) {
    return true;
});

Broadcast::channel('chat-session.{ulid}', function (WebUser|User $user, string $ulid) {
    $session = ChatSession::where('ulid', $ulid)->first();
    if ($session) {
        return true;
    };

    if ($user instanceof User) {

        $agent = ChatAgent::where('user_id', $user->id)->first();
        if (!$agent) {
            return false;
        }

        return ChatAssignment::where('chat_session_id', $session->id)
            ->where('chat_agent_id', $agent->id)
            ->exists();
    }

    if ($user instanceof WebUser) {
        return $session->web_user_id === $user->id;
    }

    return false;
});

Broadcast::channel('meta-chat-session.{ulid}', MetaChatSessionChannel::class);

Broadcast::channel('chat-list.{shopId}', ChatListChannel::class);

Broadcast::channel('grp.mobile.{type}.{id}', MobileRecordChannel::class);

Broadcast::channel('whatsapp-calls.{shopId}', WhatsappCallChannel::class);

Broadcast::channel('website.{websiteId}.analytics', function (User $user, int|string $websiteId) {
    return Website::where('id', $websiteId)->value('group_id') === $user->group_id;
});
