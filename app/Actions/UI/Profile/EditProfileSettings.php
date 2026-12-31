<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 25 Feb 2025 14:15:21 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\UI\Profile;

use App\Actions\Chat\Staff\PushStaffMessage;
use App\Actions\Chat\Staff\StaffChatWallpaper;
use App\Actions\Chat\WithChatAgentAuthorisation;
use App\Actions\Dispatching\PrintStation\TintaInstallers;
use App\Actions\Helpers\TimeZone\Json\IndexTimeZones;
use App\Actions\Helpers\Language\UI\GetLanguagesOptions;
use App\Actions\SysAdmin\User\GetUserOrderAlerts;
use App\Enums\Ordering\Order\OrderAlertTypeEnum;
use App\Actions\UI\WithInertia;
use App\Models\Catalogue\Shop;
use App\Models\Dispatching\PrintStation;
use App\Models\SysAdmin\User;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class EditProfileSettings
{
    use AsAction;
    use WithInertia;
    use WithChatAgentAuthorisation;

    public function asController(ActionRequest $request): User
    {
        return $request->user();
    }

    public function jsonResponse(User $user): array
    {
        return $this->generateBlueprint($user);
    }

    public function generateBlueprint(User $user): array
    {
        $organisations = $user->authorisedOrganisations()
            ->orderBy('organisations.name')
            ->get(['organisations.id', 'organisations.slug', 'organisations.code', 'organisations.name'])
            ->map(fn ($organisation) => [
                'id'    => $organisation->id,
                'slug'  => $organisation->slug,
                'code'  => $organisation->code,
                'label' => $organisation->name,
            ])->all();

        return [
            "title"       => __("Preferences"),
            "pageHead"    => [
                "title"        => __("Preferences"),

            ],
            "formData" => [
                "blueprint" => [
                    [
                        "label"  => __("Language"),
                        "icon"   => "fal fa-language",
                        "fields" => [
                            "language_id" => [
                                "type"         => "language",
                                "label"        => __("Language"),
                                "noSaveButton" => true,
                                "value"        => $user->language_id,
                                'options'      => GetLanguagesOptions::make()->translated(),
                            ],
                        ],
                    ],
                    [
                        "key"    => "verba",
                        "label"  => __("Verba look and feel"),
                        "icon"   => "fal fa-palette",
                        "fields" => [
                            "chat_wallpaper" => [
                                "type"        => "chat_wallpaper",
                                "noSaveButton" => true,
                                "noTitle"        => true,
                                "sidebar_colour" => Arr::get($user->settings, 'chat_theme', 'classic'),
                                "label"       => __("Wallpaper"),
                                "information" => __("The background behind your messages in the staff chat. Only you see it. You can also set a different one for a single chat from its header"),
                                "full"        => true,
                                "options"     => StaffChatWallpaper::catalogue($user, withUsage: true),
                                "value"       => Arr::only(StaffChatWallpaper::stored($user), ['bubble_colour', 'pattern', 'colour', 'style', 'own_side']),
                            ],
                            "verba_more_room" => [
                                "type"        => "toggle",
                                "label"       => __("Give Verba more room"),
                                "submitOnConfirm" => true,
                                "noSaveButton"    => true,
                                "information" => __("While you are in Verba, the aiku menu on the left and the bar on the right fold to their thin strips. They come back as you had them when you leave Verba"),
                                "noIcon"      => true,
                                "value"       => (bool) (Arr::get($user->settings, 'verba_more_room') ?? true),
                            ],
                            "verba_send_on_drop" => [
                                "type"            => "toggle",
                                "label"           => __("Send pictures and files on drop"),
                                "submitOnConfirm" => true,
                                "noSaveButton"    => true,
                                "information"     => __("When off, a picture or file you drag into a chat waits above the message box so you can add a caption or remove it before you send. When on, it is sent straight away"),
                                "noIcon"          => true,
                                "value"           => (bool) Arr::get($user->settings, 'verba_send_on_drop', false),
                            ],
                            "verba_polish_button" => [
                                "type"        => "select",
                                "label"       => __("Polish button"),
                                "information" => __("Which polish button shows under the message box. Polish & send corrects your message and sends it in one go. Polish with AI corrects it so you can read it before you send"),
                                "value"       => Arr::get($user->settings, 'verba_polish_button') ?? 'polish_and_send',
                                "options"     => [
                                    ['value' => 'polish_and_send', 'label' => __('Polish & send')],
                                    ['value' => 'polish', 'label' => __('Polish with AI')],
                                ],
                            ],
                        ],
                    ],
                    [
                        "key"    => "appearance",
                        "label"  => __("Appearance"),
                        "icon"   => "fal fa-paint-brush",
                        "fields" => [
                            "appearance" => [
                                "type"        => "radio",
                                "mode"        => "card",
                                "columns"     => 3,
                                "valueProp"   => "value",
                                "label"       => __("Light or dark"),
                                "information" => __("Same as my device follows the light or dark setting of your computer or phone"),
                                "value"       => Arr::get($user->settings, 'appearance') ?? 'system',
                                "options"     => [
                                    ['value' => 'system', 'title' => __('Same as my device')],
                                    ['value' => 'light', 'title' => __('Light')],
                                    ['value' => 'dark', 'title' => __('Dark')],
                                ],
                            ],
                            "app_theme" => [
                                "type"  => "app_theme",
                                "label" => __("Theme color"),
                                "value" => Arr::get($user->settings, 'app_theme'),
                            ],
                            "org_themes" => [
                                "type"        => "org_themes",
                                "label"       => __("Colour per organisation"),
                                "information" => __("Give each organisation its own colour for the left navigation, so you can tell at a glance which one you are working in"),
                                "full"        => true,
                                "options"     => [
                                    "organisations" => $organisations,
                                ],
                                "value"       => [
                                    "enabled" => (bool) Arr::get($user->settings, 'org_themes.enabled', false),
                                    "themes"  => array_values(Arr::get($user->settings, 'org_themes.themes') ?: []),
                                ],
                            ],
                            "hide_logo" => [
                                "type"    => "toggle",
                                "label"   => __("Hide logo"),
                                "noIcon"    => true,
                                "value"   => Arr::get($user->settings, 'hide_logo'),

                            ],
                        ],
                    ],
                    [
                        "label"  => __("Alerts"),
                        "icon"   => "fal fa-volume-up",
                        "fields" => [
                            "update_popup" => [
                                "type"            => "toggle",
                                "label"           => __("New version pop-up"),
                                "submitOnConfirm" => true,
                                "noSaveButton"    => true,
                                "information"     => __("When on, a window tells you about each new version of aiku. When off, a bar at the top says a new version is ready and you refresh when it suits you"),
                                "noIcon"          => true,
                                "value"           => (bool) Arr::get($user->settings, 'update_popup', false),
                            ],
                            "alert_preview_seconds" => [
                                "type"        => "select",
                                "label"       => __("Pop-up time"),
                                "information" => __("How long a new customer message or a new order stays on screen"),
                                "value"       => Arr::get($user->settings, 'alert_preview_seconds', 6),
                                "options"     => collect([3, 4, 6, 8, 10, 15, 20])->map(fn (int $seconds) => [
                                    'value' => $seconds,
                                    'label' => __(':count seconds', ['count' => $seconds]),
                                ])->all(),
                            ],
                            "alert_popup_previews" => [
                                "type"         => "alert_popup_previews",
                                "label"        => __("Preview pop-ups"),
                                "information"  => __("Shows a sample of each pop-up with your pop-up time, so you can see what it looks like"),
                                "noSaveButton" => true,
                                "full"         => true,
                                "value"        => null,
                            ],
                            "alert_sounds" => [
                                "type"        => "alert_sounds",
                                "label"       => __("Chat alerts"),
                                "full"        => true,
                                "information" => __("The sound played when a customer or a colleague writes to you. The speaker button mutes a sound"),
                                "value"       => Arr::get($user->settings, 'alert_sounds'),
                            ],
                            "alert_events" => [
                                "type"        => "alert_events",
                                "label"       => __("Which events alert you"),
                                "full"        => true,
                                "information" => __("Switch the pop-up, the desktop notification and the sound on or off for each event. Everything is on until you switch it off"),
                                "value"       => Arr::get($user->settings, 'alert_events'),
                            ],
                            "chat_push" => [
                                "type"        => "chat_push",
                                "label"       => __("Verba push notifications"),
                                "full"        => true,
                                "information" => __("Which Verba messages reach the devices you turned notifications on for, also with Aiku closed. The notification says who wrote to you, never what"),
                                "value"       => PushStaffMessage::choicesOf($user),
                            ],
                            ...$this->chatAlertShopsField($user),
                            "order_alerts" => [
                                "type"        => "order_alerts",
                                "label"       => __("New order alerts"),
                                "information" => __("A sound and a pop-up when a shop you follow gets an order. Ecom orders are small, normal or big compared with that shop's orders in the last 90 days, worked out every night. Dropshipping rings when an order is left unpaid or a customer's store sends its first order"),
                                "full"        => true,
                                "options"     => [
                                    "shops" => GetUserOrderAlerts::make()->shopOptions($user)->map(fn ($shop) => [
                                        'id'    => $shop->id,
                                        'code'  => $shop->code,
                                        'label' => $shop->name,
                                        'type'  => $shop->type->value,
                                    ])->all(),
                                    "types" => collect(OrderAlertTypeEnum::cases())->map(fn (OrderAlertTypeEnum $type) => [
                                        'value' => $type->value,
                                        'label' => $type->label(),
                                    ])->all(),
                                ],
                                "value"       => GetUserOrderAlerts::make()->formValue($user),
                            ],
                        ],
                    ],
                    [
                        "label"  => __("Right bar"),
                        "icon"   => "fal fa-columns",
                        "fields" => $this->railPartsField($user),
                    ],
                    [
                        "label"  => __("Printers"),
                        "icon"   => "fal fa-print",
                        "fields" => [
                            'preferred_printer' => [
                                'type'     => 'select_printer',
                                'label'    => __('Preferred printer'),
                                'note'     => PrintStation::areAvailable() ? __('Used when you are not at a packing bench.') : null,
                                'required' => false,
                                'options'  => [],
                                'fetchRoute' => ['name' => 'grp.profile.printers'],
                                'value'    => Arr::get($user->settings, 'preferred_printer_id'),
                            ],
                            'preferred_leaflet_printer' => [
                                'type'        => 'select_printer',
                                'label'       => __('Leaflet printer'),
                                'note'        => __('Printer used for inserts and leaflets.'),
                                'emptyLabel'  => __('Same as preferred printer'),
                                'required'    => false,
                                'options'     => [],
                                'fetchRoute'  => ['name' => 'grp.profile.printers'],
                                'value'       => Arr::get($user->settings, 'preferred_leaflet_printer_id'),
                            ],
                            ...$this->printStationFields($user),
                        ],
                    ],
                    [
                        "label"  => __("Timezone"),
                        "icon"   => "fal fa-clock",
                        "fields" => [
                            "timezone"  =>  [
                                "type"        => "select_infinite",
                                "label"       => __("Your timezone"),
                                "information" => __("Times across Aiku are shown in this timezone. Defaults to the timezone of the organisation you work for"),
                                "options"     => IndexTimeZones::make()->optionsFor([$user->timezone_name]),
                                "fetchRoute"  => [
                                    "name" => "grp.json.timezones",
                                ],
                                "valueProp"   => "value",
                                "labelProp"   => "label",
                                "required"    => false,
                                "value"       => $user->timezone_name,
                            ],
                        ],
                    ],
                ],
                "args"      => [
                    "updateRoute" => [
                        "name"       => "grp.models.profile.update"
                    ],
                ],
            ],
        ];
    }

    /**
     * Only for somebody working chat on more than one shop: with one there is nothing to pick.
     */
    private function chatAlertShopsField(User $user): array
    {
        $workable = $this->workableShopIdsFor($user);

        if (count($workable) < 2) {
            return [];
        }

        $alerting = $this->chatAlertShopIdsFor($user, $workable);

        return [
            'chat_alert_shops' => [
                'type'         => 'checkbox',
                'mode'         => 'inline',
                'label'        => __('Chat alerts for shops'),
                'information'  => __('New chats from these shops pop up and ring. Chats assigned to you always do, whichever shop they are from'),
                'full'         => true,
                'emptyWarning' => __('With no shop picked, only chats assigned to you alert you'),
                'value'        => Shop::whereIn('id', $workable)->orderBy('name')->get(['id', 'name'])
                    ->map(fn (Shop $shop) => ['key' => $shop->id, 'label' => $shop->name, 'value' => in_array($shop->id, $alerting, true)])
                    ->all(),
            ],
        ];
    }

    public function railPartsField(User $user): array
    {
        $hidden = GetDefaultHiddenRailBadges::hiddenFor($user);

        $labels = [
            'online'               => __('Colleagues online'),
            'notifications'        => __('Notifications'),
            'tickets_queue'        => __('Tickets to fix'),
            'tickets_mine'         => __('Tickets I reported'),
            'tasks'                => __('My tasks'),
            'tasks_created'        => __('Tasks I created'),
            'tasks_review'         => __('To review & publish'),
            'developments'         => __('Developments'),
            'dispatching_waiting'  => __('Orders waiting in the warehouse'),
            'dispatching_production' => __('Items waiting for production'),
            'crm_waiting'          => __('Orders waiting in CRM'),
            'crm_return'           => __('Orders with returns'),
            'faire_skipped'        => __('Faire orders not imported'),
            'master_updated'       => __('Prices not matching master'),
            'products_need_review' => __('Master text changed'),
        ];

        return [
            'rail_parts' => [
                'type'        => 'checkbox',
                'mode'        => 'inline',
                'label'       => __('Shown on the narrow bar'),
                'information' => __('Untick what you never use to keep the narrow bar quiet. Everything still shows when you open the bar wide'),
                'full'        => true,
                'value'       => collect(UpdateProfile::RAIL_BADGES)
                    ->map(fn (string $key) => ['key' => $key, 'label' => $labels[$key], 'value' => !in_array($key, $hidden, true)])
                    ->all(),
            ],
        ];
    }

    public function htmlResponse(User $user): Response
    {

        return Inertia::render("EditModel", $this->generateBlueprint($user));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function printStationFields(User $user): array
    {
        if (!PrintStation::areAvailable()) {
            return [];
        }

        return [
            'preferred_document_printer' => [
                'type'        => 'select_printer',
                'label'       => __('Document printer'),
                'note'        => __('Printer used for A4 papers of pallet returns.'),
                'emptyLabel'  => __('Same as preferred printer'),
                'required'    => false,
                'options'     => [],
                'fetchRoute'  => ['name' => 'grp.profile.printers'],
                'value'       => Arr::get($user->settings, 'preferred_document_printer_id'),
            ],
            'my_computers' => [
                'type'         => 'print_stations',
                'noTitle'      => true,
                'noSaveButton' => true,
                'downloads'    => TintaInstallers::downloads(),
                'value'        => null,
            ],
        ];
    }
}
