<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 30 Sept 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Middleware;

use App\Models\SysAdmin\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Staff of an agent see their own organisation and nothing of the group: only the sections listed here
 * are open to them, so a group page added later stays closed to agents until someone decides otherwise.
 * Shared json, helper and pdf endpoints are listed one by one: many of them take any record by id.
 */
class KeepAgentStaffInTheirOrganisation
{
    public const array OPEN_SECTIONS = [
        'grp.org.agent.',
        'grp.org.procurement.',
        'grp.org.dashboard.',
        'grp.org.hr.',
        'grp.org.tasks.',
        'grp.org.calendar.',
        'grp.org.tickets.',
        'grp.org.fallback',
        'grp.models.',
        'grp.json.ticket.',
        'grp.json.countries_address_data',
        'grp.json.org-agent.',
        'grp.json.org-supplier.',
        'grp.json.org_supplier_products.',
        'grp.json.org_suppliers.',
        'grp.json.suppliers.relationship_contact_options',
        'grp.json.purchase_order.reference_availability',
        'grp.json.purchase_order.open_agent_containers',
        'grp.json.stock_delivery.attachments',
        'grp.json.crm_return_badge',
        'grp.json.crm_waiting_badge',
        'grp.json.dispatching_waiting_badge',
        'grp.json.faire_skipped_badge',
        'grp.json.master_updated_badge',
        'grp.json.products_need_review_badge',
        'grp.json.layout.badges',
        'grp.json.layout.organisation_navigation',
        'grp.dashboard.show',
        'grp.tickets.',
        'grp.tasks.',
        'grp.product_developments.',
        'grp.supply-chain.suppliers.portal_preview',
        'grp.profile.',
        'grp.chat.staff.',
        'grp.clocking_employees.',
        'grp.clocking_scan',
        'grp.kiosk.',
        'grp.search.index',
        'grp.search.suggestions',
        'grp.search.click',
        'grp.majordomo.redirect_purchase_order',
        'grp.majordomo.redirect_stock_delivery',
        'grp.majordomo.redirect_agent',
        'grp.majordomo.redirect_supplier',
        'grp.purchase_order_labels',
        'grp.media.',
        'grp.gmail.',
        'grp.login.',
        'grp.logout',
        'grp.passkey.',
        'grp.password.',
        'grp.reset.',
        'grp.reset-password.',
        'grp.email.',
        'grp.one_click_unsubscribe',
        'grp.redirect_unsubscribe',
        'grp.unsubscribe-error',
        'grp.fallback',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user      = $request->user();
        $routeName = (string) $request->route()?->getName();

        if ($user instanceof User
            && str_starts_with($routeName, 'grp.')
            && $routeName !== 'grp.'
            && !$this->isOpen($routeName)
            && $user->worksOnlyForAgents()) {
            abort(403);
        }

        return $next($request);
    }

    public function isOpen(string $routeName): bool
    {
        foreach (self::OPEN_SECTIONS as $section) {
            if (str_starts_with($routeName, $section)) {
                return true;
            }
        }

        return false;
    }
}
