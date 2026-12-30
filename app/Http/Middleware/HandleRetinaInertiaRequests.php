<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 05 Feb 2024 10:36:25 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Http\Middleware;

use App\Actions\Chat\ChatSession\IsChatStaffed;
use App\Actions\CRM\ShoppingAssistant\GetShoppingAssistantSettings;
use App\Actions\Retina\UI\GetRetinaFirstLoadProps;
use App\Http\Resources\UI\LoggedWebUserResource;
use App\Models\CRM\WebUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Facades\Session;
use Inertia\Middleware;
use App\Http\Resources\Helpers\CurrencyResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Arr;
use Tighten\Ziggy\Ziggy;
use App\Enums\Dropshipping\CustomerSalesChannelStatusEnum;
use App\Enums\Comms\Outbox\OutboxCodeEnum;

class HandleRetinaInertiaRequests extends Middleware
{
    use WithIrisInertia;

    protected $rootView = 'app-retina';

    public function version(Request $request): ?string
    {
        return Vite::manifestHash('retina');
    }

    public function share(Request $request): array
    {
        $routeName = $request->route()->getName();
        if (str_starts_with($routeName, 'grp.retina.')) {
            return [];
        }

        /** @var WebUser $webUser */
        $webUser            = $request->user();
        $firstLoadOnlyProps = [];

        if (!$request->inertia() || Session::get('reloadLayout') || $request->header('X-Reload-Layout')) {
            $firstLoadOnlyProps          = GetRetinaFirstLoadProps::run($request, $webUser);
            $firstLoadOnlyProps['ziggy'] = function () use ($request) {
                return array_merge((new Ziggy('retina'))->toArray(), [
                    'location' => $request->url(),
                ]);
            };
        }

        $website                           = $request->input('website');
        $firstLoadOnlyProps['environment'] = app()->environment();

        $customerSalesChannels = [];
        if ($webUser) {
            $channels = DB::table('customer_sales_channels')
                ->leftJoin('platforms', 'customer_sales_channels.platform_id', '=', 'platforms.id')
                ->select('customer_sales_channels.id', 'customer_sales_channels.name as customer_sales_channel_name', 'customer_sales_channels.can_connect_to_platform', 'platform_id', 'platforms.slug', 'platforms.code', 'platforms.name')
                ->where('customer_id', $webUser->customer_id)
                ->where('status', CustomerSalesChannelStatusEnum::OPEN->value)
                ->get();

            foreach ($channels as $channel) {
                $customerSalesChannels[$channel->id] = [
                    'customer_sales_channel_id' => $channel->id,
                    'customer_sales_channel_name' => $channel->customer_sales_channel_name,
                    'platform_id'               => $channel->platform_id,
                    'platform_slug'             => $channel->slug,
                    'platform_code'             => $channel->code,
                    'platform_name'             => $channel->name,
                    'can_connect_to_platform'   => $channel->can_connect_to_platform,
                ];
            }
        }


        $outBoxes = $website?->shop?->outboxes()
            ?->whereIn('code', [OutboxCodeEnum::OOS_NOTIFICATION])
            ->select('id', 'code', 'state')
            ->get()
            ->mapWithKeys(fn ($item) => [
                $item->code->value => [
                    'id'    => $item->id,
                    'state' => $item->state,
                ],
            ])
            ->toArray() ?? [];

        $rates                = null;
        $displayCurrencyRates = function () use (&$rates, $webUser, $website): array {
            return $rates ??= $webUser ? $website->shop->displayCurrencyRates() : [];
        };

        return array_merge(
            $firstLoadOnlyProps,
            [
                'auth'     => [
                    'user'          => $webUser ? LoggedWebUserResource::make($webUser)->getArray() : null,
                    'customerSalesChannels' => $customerSalesChannels
                ],
                'currency' => [
                    'code'   => $website->shop->currency->code,
                    'symbol' => $website->shop->currency->symbol,
                    'name'   => $website->shop->currency->name,
                ],
                'flash'    => [
                    'notification'           => fn () => $request->session()->get('notification'),
                    'modal'                  => fn () => $request->session()->get('modal'),
                    'gtm'                    => fn () => $request->session()->get('gtm'),
                    'confetti'               => fn () => $request->session()->get('confetti'),
                    'pending_cko_payment_id' => fn () => $request->session()->get('pending_cko_payment_id')
                ],
                'ziggy'    => [
                    'location' => $request->url(),
                ],
                'phpComponent' => app()->environment('local') ? str_replace('\\', '/', $request->route()->getActionName()) : null,
                "retina"   => [
                    "type"     => $website->shop->type->value,
                    "currency" => CurrencyResource::make($website->shop->currency)->toArray(request()),
                    'display_currencies' => fn () => $displayCurrencyRates(),
                    'display_currency'   => fn () => $website->shop->displayCurrencyFor($webUser, $displayCurrencyRates()),
                    'portal_link' => Arr::get($website->shop->settings, 'portal.link', ''),
                    "balance"  => $webUser?->customer?->balance,
                    'organisation'      => $website->organisation->slug,
                    'show_cards_modal' => !$webUser?->customer->mitSavedCard()->exists() && $webUser?->customer
                            ->customerSalesChannels()
                            ->whereNot('platform_id', 4)
                            ->exists(),
                ],
                'iris'        => array_merge($this->getIrisData($website), [
                    'own_cookie_banner' => (bool) Arr::get($website->settings, 'own_cookie_banner', false),
                    'google' => [
                        'client_id' => config('services.google.client_id'),
                    ],
                    'shopping_assistant' => $assistant = $website && $webUser ? GetShoppingAssistantSettings::run($website, $webUser->customer, true) : null,
                    'merlin_mode'        => $assistant !== null && !IsChatStaffed::run($website->shop),
                ]),
                'use_chat'    => $website->settings['enable_chat'] ?? false,
                'outboxes' => $outBoxes
            ],
            parent::share($request),
        );
    }
}
