<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\CrossDispatch;

use App\Actions\Dispatching\CrossDispatch\UI\IndexCrossDispatchSettings;
use App\Actions\Helpers\Ticket\StoreTicket;
use App\Actions\OrgAction;
use App\Enums\Helpers\Ticket\TicketKindEnum;
use App\Enums\Helpers\Ticket\TicketModuleEnum;
use App\Enums\Helpers\Ticket\TicketStatusEnum;
use App\Models\Helpers\Ticket;
use App\Models\Procurement\OrgPartner;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Lorisleiva\Actions\ActionRequest;

class RequestCrossDispatchSwitch extends OrgAction
{
    public function authorize(ActionRequest $request): bool
    {
        return IndexCrossDispatchSettings::canBeManagedBy($request->user(), $this->organisation);
    }

    /**
     * INI-484. Nobody switches a direction on or off from the screen: admins ask with one click and the engineers do it in
     * code, once the accountants answered. One open ticket per direction, whoever of the two companies asked first; a
     * cache lock and not a row lock, since raising a ticket talks to Slack.
     */
    public function handle(OrgPartner $orgPartner, Organisation $actingOrganisation, User $user): Ticket
    {
        abort_unless(IndexCrossDispatchSettings::directionsQuery($actingOrganisation)->whereKey($orgPartner->id)->exists(), 404);

        return Cache::lock("cross-dispatch-switch:$orgPartner->id", 60)->block(10, function () use ($orgPartner, $actingOrganisation, $user) {
            $orgPartner->refresh();
            if ($ticket = self::openRequest($orgPartner)) {
                return $ticket;
            }

            $switch    = $orgPartner->isCrossDispatchEnabled() ? 'off' : 'on';
            $direction = "{$orgPartner->organisation->name} orders dispatched by {$orgPartner->partner->name}";

            return StoreTicket::make()->action($user->group, [
                'subject'       => "Switch $switch: $direction",
                'description'   => "{$user->contact_name} ($actingOrganisation->name) asks to switch $switch dispatch from another warehouse: $direction."
                    .($switch === 'on' ? "\n\nBefore switching it on: both companies agree, and the accountants have approved the tax and the Intrastat of this direction. From then on staff can ship real orders from the other warehouse." : ''),
                'kind'          => TicketKindEnum::SUPPORT->value,
                'module'        => TicketModuleEnum::DISPATCHING->value,
                'reporter_type' => 'User',
                'reporter_id'   => $user->id,
                'organisation_id' => $orgPartner->organisation_id,
                'model_type'    => 'OrgPartner',
                'model_id'      => $orgPartner->id,
                'data'          => ['cross_dispatch_switch' => $switch],
            ]);
        });
    }

    public static function openRequest(OrgPartner $orgPartner): ?Ticket
    {
        return Ticket::where('model_type', 'OrgPartner')
            ->where('model_id', $orgPartner->id)
            ->where('data->cross_dispatch_switch', $orgPartner->isCrossDispatchEnabled() ? 'off' : 'on')
            ->whereNotIn('status', [TicketStatusEnum::RESOLVED, TicketStatusEnum::CANCELLED])
            ->first();
    }

    public function asController(Organisation $organisation, OrgPartner $orgPartner, ActionRequest $request): Ticket
    {
        $this->initialisation($organisation, $request);

        return $this->handle($orgPartner, $organisation, $request->user());
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
