<?php

/*
 *  Author: Raul Perusquia <raul@inikoo.com>
 *  Created: Thu, 11 Aug 2022 18:11:19 Malaysia Time, Kuala Lumpur, Malaysia
 *  Copyright (c) 2022, Inikoo
 *  Version 4.0
 */

namespace App\Http\Middleware;

use App\Actions\Chat\Staff\GetUnreadAikuMessage;
use App\Actions\DevOps\AnnounceMaintenance;
use App\Actions\GoodsIn\StockDelivery\GetStockDeliveriesCostingReminder;
use App\Actions\SysAdmin\User\UI\GetLoggedUser;
use App\Actions\UI\AikuPublic\BlogPosts;
use App\Actions\UI\Grp\GetFirstLoadProps;
use App\Enums\SysAdmin\Authorisation\WarehousePermissionsEnum;
use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use Closure;
use App\Support\AgentOrganisationSelection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Vite;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

class HandleInertiaGrpRequests extends Middleware
{
    protected $rootView = 'app-grp';

    public function version(Request $request): ?string
    {
        return Vite::manifestHash('grp');
    }

    private const string LAYOUT_SHARED_ATTRIBUTE = 'grpLayoutShared';

    /**
     * JSON endpoints outside grp.json.* polled from every open tab: the full layout is never read from their response.
     */
    private const array JSON_ONLY_ROUTES = [
        'grp.chat.staff.coworkers.index',
        'grp.chat.staff.conversations.index',
        'grp.chat.presence.track',
        'grp.chat.staff.gifs.search',
        'grp.chat.staff.conversations.messages.index',
        'grp.search.index',
        'grp.org.productions.show.queue_counts',
        'grp.org.shops.show.dashboard.widgets',
        'grp.org.chat.dashboard-visitors',
        'grp.org.shops.show.chat.dashboard-visitors',
        'grp.org.fulfilments.show.chat.dashboard-visitors',
        'grp.models.work-schedule.index',
        'grp.models.clocking-machine.qr.validate',
        'grp.models.clocking-machine.clocking.notes.update',
        'grp.models.translate',
        'grp.models.delivery_note.state.packed',
        'grp.models.printing.shipment.label',
    ];

    /**
     * php.ini sizes are written as 8M or 512K, and 0 or an empty value means no limit at all,
     * which the browser reads as "do not check".
     */
    private function iniBytes(string $directive): ?int
    {
        $value = trim((string) ini_get($directive));

        if ($value === '' || $value === '0' || $value === '-1') {
            return null;
        }

        $unit   = strtolower(substr($value, -1));
        $number = (int) $value;

        return match ($unit) {
            'g' => $number * 1024 * 1024 * 1024,
            'm' => $number * 1024 * 1024,
            'k' => $number * 1024,
            default => $number,
        };
    }

    private function routeOrganisation(Request $request): ?Organisation
    {
        $organisation = $request->route('organisation');

        if (is_string($organisation)) {
            return Organisation::where('slug', $organisation)->first();
        }

        return $organisation instanceof Organisation ? $organisation : null;
    }

    private function canMoveStockInRouteWarehouse(Request $request, ?User $user): ?bool
    {
        $warehouse = $request->route('warehouse');
        if (!$user || !$warehouse instanceof Warehouse) {
            return null;
        }

        return $user->authTo(WarehousePermissionsEnum::getStockEditPermissionNames($warehouse->organisation));
    }

    /**
     * The layout props only reach the browser on a page response. A login can pass through several
     * redirects (/ to /dashboard to the organisation dashboard), so the flag is kept until one arrives.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = parent::handle($request, $next);

        if ($request->attributes->get(self::LAYOUT_SHARED_ATTRIBUTE) && !$response->isRedirection()) {
            Session::forget('reloadLayout');
        }

        return $response;
    }

    /**
     * A call that is not an Inertia visit and asks for JSON (axios, fetch) never reads the layout,
     * and building it cost a chat reply some 58 queries before the message was even stored.
     */
    private function isJsonCall(Request $request): bool
    {
        return !$request->inertia() && $request->wantsJson();
    }

    public function share(Request $request): array
    {
        $routeName = $request->route()->getName();
        if ($this->isJsonCall($request) || str_starts_with($routeName, 'grp.json.') || in_array($routeName, self::JSON_ONLY_ROUTES, true)) {
            return [];
        }

        /** @var User $user */
        $user = $request->user();

        $firstLoadOnlyProps = [];


        if (!$request->inertia() || Session::get('reloadLayout') || $request->header('X-Reload-Layout')) {
            $firstLoadOnlyProps = GetFirstLoadProps::run($user, $this->routeOrganisation($request));
            $request->attributes->set(self::LAYOUT_SHARED_ATTRIBUTE, true);
        }

        $aikuChatRead = null;
        $aikuChat     = function () use ($user, &$aikuChatRead): ?object {
            $aikuChatRead ??= ['chat' => GetUnreadAikuMessage::aikuChat($user)];

            return $aikuChatRead['chat'];
        };

        return array_merge(
            $firstLoadOnlyProps,
            [
                'auth'  => fn () => [
                    'user' => $request->user() ? GetLoggedUser::run($request->user()) : null,
                ],
                'flash' => [
                    'notification' => fn () => $request->session()->get('notification'),
                    'modal'        => fn () => $request->session()->get('modal'),
                    'reactivation' => fn () => $request->session()->get('reactivation'),
                    'running_low'  => fn () => $request->session()->get('running_low'),
                ],
                'help' => fn () => BlogPosts::helpFor($routeName, $user?->language?->code),
                'can_move_stock' => fn () => $this->canMoveStockInRouteWarehouse($request, $user),
                'maintenance_notice' => fn () => AnnounceMaintenance::current(),
                'staff_calls'    => \App\Models\Chat\StaffCall::isEnabled(),
                'allow_vimeo_videos' => fn () => \App\Actions\Helpers\Video\VimeoVideos::areAllowed(),
                'organisationSelector' => fn () => AgentOrganisationSelection::fromRequest($request)?->selector(),
                'costing_reminder' => fn () => $user && !str_starts_with($routeName, 'grp.clocking_employees.') ? GetStockDeliveriesCostingReminder::run($user) : null,
                'aiku_message' => fn () => $user && !str_starts_with($routeName, 'grp.chat.staff.') ? GetUnreadAikuMessage::run($user, $aikuChat) : null,
                'aiku_dock'    => fn () => $user ? GetUnreadAikuMessage::dock($user, $aikuChat) : null,
                'ziggy' => [
                    'location' => $request->url(),
                ],
                // What this server will actually accept. The browser used to carry its own idea
                // of a size limit, which was a guess: a batch under the guess but over the real
                // limit was refused whole, taking the files that would have been fine with it.
                'upload' => [
                    'max_file_bytes' => $this->iniBytes('upload_max_filesize'),
                    'max_post_bytes' => $this->iniBytes('post_max_size'),
                    'max_files'      => (int) ini_get('max_file_uploads') ?: 20,
                ],
                'phpComponent' => app()->environment('local') ? str_replace('\\', '/', $request->route()->getActionName()) : null,

            ],
            parent::share($request),
        );
    }
}
