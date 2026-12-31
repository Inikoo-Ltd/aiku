<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 24 Apr 2023 20:22:54 Malaysia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\UI\Profile;

use App\Actions\Api\Group\Auth\RevokeMobileTokens;
use App\Actions\Api\Group\Verba\UpdateMobileVerbaSettings;
use App\Actions\Chat\Staff\PushStaffMessage;
use App\Actions\Chat\Staff\Slack\Write\RecordVerbaJoinEvent;
use App\Rules\StaffPassword;
use App\Actions\Chat\Staff\Presence\StaffPresence;
use App\Actions\Chat\Staff\StaffChatWallpaper;
use App\Actions\Chat\Staff\StaffUnreadNumber;
use App\Actions\Chat\WithChatAgentAuthorisation;
use App\Actions\OrgAction;
use App\Actions\SysAdmin\User\GetUserOrderAlerts;
use App\Actions\Traits\UI\WithProfile;
use App\Actions\Traits\WithActionUpdate;
use App\Actions\UI\Grp\BreakUserUiProps;
use App\Events\BroadcastUserOrderAlertsChanged;
use App\Enums\Ordering\Order\OrderAlertTypeEnum;
use App\Enums\SysAdmin\User\UserNotificationEnum;
use App\Events\StaffChatCategoriesChanged;
use App\Events\StaffPresenceChanged;
use App\Models\Dispatching\PrintStationPrinter;
use App\Models\Helpers\Language;
use App\Models\Helpers\Timezone;
use App\Models\SysAdmin\User;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Lorisleiva\Actions\ActionRequest;

class UpdateProfile extends OrgAction
{
    use WithActionUpdate;
    use WithProfile;
    use WithChatAgentAuthorisation;

    private const array ALERT_SOUND_KINDS = ['chat', 'whatsapp', 'email', 'colleague', 'waiting', 'ticket', 'ticket_new', 'ticket_answered', 'ticket_qa'];

    public const array ALERT_SOUNDS = ['chime', 'bells', 'dingdong', 'pop', 'marimba', 'submarine', 'voice', 'bird', 'boing', 'fart', 'triumph', 'gong', 'sparkle', 'knock', 'genie', 'tap', 'silent'];

    /**
     * Each event that alerts, and the ways it can: an event left out, or a way left out, alerts
     * as it always did, so switching nothing on here takes nothing away.
     */
    public const array ALERT_EVENTS = [
        'customer_message' => ['popup', 'desktop', 'sound'],
        'assigned'         => ['popup', 'desktop', 'sound'],
        'colleague'        => ['popup', 'desktop', 'sound'],
        'waiting'          => ['desktop', 'sound'],
        'ticket'           => ['popup', 'desktop', 'sound'],
    ];

    public const array RAIL_BADGES = ['online', 'notifications', 'tickets_queue', 'tickets_mine', 'tasks', 'tasks_created', 'tasks_review', 'developments', 'dispatching_waiting', 'dispatching_production', 'crm_waiting', 'crm_return', 'faire_skipped', 'master_updated', 'products_need_review'];

    public const array CHAT_CATEGORY_SECTIONS = ['verbs', 'desks', 'ops'];

    public const int CHAT_CATEGORIES_PER_SECTION = 30;

    public const int CHAT_CATEGORY_NAME_LENGTH = 40;

    private const string CHAT_KEY_PATTERN = '/^(slack-\d+|dm-[0-9A-Za-z]{26})$/';

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function chatCategoryRules(): array
    {
        return [
            'chat_categories'           => ['sometimes', 'nullable', 'array', 'max:'.(count(self::CHAT_CATEGORY_SECTIONS) * self::CHAT_CATEGORIES_PER_SECTION)],
            'chat_categories.*'         => ['array'],
            'chat_categories.*.id'      => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{1,24}$/'],
            'chat_categories.*.section' => ['required', Rule::in(self::CHAT_CATEGORY_SECTIONS)],
            'chat_categories.*.name'    => ['required', 'string', 'max:'.self::CHAT_CATEGORY_NAME_LENGTH],
            'chat_categories.*.items'   => ['sometimes', 'array', 'max:300'],
            'chat_categories.*.items.*' => ['string', 'regex:'.self::CHAT_KEY_PATTERN],
        ];
    }

    /**
     * Each person's own categories for Verbs, V·Desks and V·Ops, in their order: a known section, a name, at most
     * CHAT_CATEGORIES_PER_SECTION a section, and every chat in one category at most (the first one keeps it).
     *
     * @param  array<int, mixed>  $categories
     * @return list<array{id: string, section: string, name: string, items: list<string>}>
     */
    public static function normaliseChatCategories(array $categories): array
    {
        $kept       = [];
        $ids        = [];
        $placed     = [];
        $perSection = [];
        foreach ($categories as $category) {
            if (!is_array($category)) {
                continue;
            }
            $id      = (string) ($category['id'] ?? '');
            $section = (string) ($category['section'] ?? '');
            $name    = trim(mb_substr(trim((string) ($category['name'] ?? '')), 0, self::CHAT_CATEGORY_NAME_LENGTH));
            if ($id === '' || isset($ids[$id]) || $name === '' || !in_array($section, self::CHAT_CATEGORY_SECTIONS, true)
                || ($perSection[$section] ?? 0) >= self::CHAT_CATEGORIES_PER_SECTION) {
                continue;
            }
            $items = [];
            foreach ((array) ($category['items'] ?? []) as $item) {
                if (is_string($item) && preg_match(self::CHAT_KEY_PATTERN, $item) && !isset($placed[$item])) {
                    $placed[$item] = true;
                    $items[]       = $item;
                }
            }
            $ids[$id]             = true;
            $perSection[$section] = ($perSection[$section] ?? 0) + 1;
            $kept[]               = ['id' => $id, 'section' => $section, 'name' => $name, 'items' => $items];
        }

        return $kept;
    }

    /**
     * @return list<array{id: string, section: string, name: string, items: list<string>}>
     */
    public static function chatCategoriesOf(User $user): array
    {
        return self::normaliseChatCategories((array) (Arr::get($user->settings, 'chat_categories') ?? []));
    }

    public function handle(User $user, array $modelData): User
    {
        if (Arr::exists($modelData, 'nickname')) {
            $nickname               = trim((string) $modelData['nickname']);
            $modelData['nickname'] = $nickname === '' ? null : $nickname;
        }

        if (Arr::exists($modelData, 'verba_more_room')) {
            $modelData['settings']['verba_more_room'] = (bool) Arr::pull($modelData, 'verba_more_room');
        }
        if (Arr::exists($modelData, 'verba_sidebar')) {
            $modelData['settings']['verba_sidebar'] = Arr::pull($modelData, 'verba_sidebar');
        }

        if (Arr::exists($modelData, 'rail_people_filter')) {
            $modelData['settings']['rail_people_filter'] = Arr::pull($modelData, 'rail_people_filter');
        }
        if (Arr::exists($modelData, 'update_popup')) {
            $modelData['settings']['update_popup'] = (bool) Arr::pull($modelData, 'update_popup');
        }
        if (Arr::exists($modelData, 'verba_send_on_drop')) {
            $modelData['settings']['verba_send_on_drop'] = (bool) Arr::pull($modelData, 'verba_send_on_drop');
        }
        if (Arr::exists($modelData, 'verba_polish_button')) {
            $modelData['settings']['verba_polish_button'] = Arr::pull($modelData, 'verba_polish_button');
        }
        if (Arr::exists($modelData, 'appearance')) {
            $modelData['settings']['appearance'] = Arr::pull($modelData, 'appearance');
        }
        if (Arr::exists($modelData, 'hide_logo')) {
            $hideLogo                           = Arr::pull($modelData, 'hide_logo');
            $modelData['settings']['hide_logo'] = $hideLogo;
        }

        $presenceSettings = [];
        if (is_array(Arr::get($modelData, 'settings'))) {
            $modelData['settings'] = Arr::except($modelData['settings'], ['focus_until', 'staff_status', 'quiet_hours', ...preg_grep('/^(focus_until|staff_status|quiet_hours)\W/', array_map('strval', array_keys($modelData['settings'])))]);
        }

        if (Arr::exists($modelData, 'focus_minutes')) {
            $focusMinutes = (int) Arr::pull($modelData, 'focus_minutes');
            $presenceSettings['settings->focus_until'] = match (true) {
                $focusMinutes > 0 => now()->addMinutes($focusMinutes)->toIso8601String(),
                $focusMinutes < 0 => StaffPresence::UNTIL_TURNED_OFF,
                default           => null,
            };
        }

        if (Arr::exists($modelData, 'staff_status')) {
            $status = Arr::pull($modelData, 'staff_status');
            $text   = trim((string) Arr::get($status, 'text'));

            $presenceSettings['settings->staff_status'] = $text === '' && !Arr::get($status, 'emoji') ? null : [
                'emoji' => Arr::get($status, 'emoji') ?: '💬',
                'text'  => $text ?: null,
                'until'       => Arr::get($status, 'until') ? Carbon::parse(Arr::get($status, 'until'))->toIso8601String() : null,
                'clear_after' => Arr::get($status, 'clear_after'),
            ];
        }

        if (Arr::exists($modelData, 'quiet_hours')) {
            $quietHours = Arr::pull($modelData, 'quiet_hours');

            $presenceSettings['settings->quiet_hours'] = $quietHours ? Arr::only($quietHours, ['from', 'to']) : null;
        }

        if (Arr::exists($modelData, 'notifications')) {
            $modelData['settings']['notifications'] = collect(UserNotificationEnum::cases())
                ->mapWithKeys(fn (UserNotificationEnum $event) => [
                    $event->value => array_values(array_intersect(Arr::get($modelData, 'notifications.'.$event->value, []), UserNotificationEnum::CHANNELS)),
                ])->all();
            data_forget($modelData, 'notifications');
        }

        if (Arr::exists($modelData, 'timezone')) {
            $timezoneName            = Arr::pull($modelData, 'timezone');
            $modelData['timezone_id'] = $timezoneName ? Timezone::where('name', $timezoneName)->value('id') : null;
        }

        if (Arr::exists($modelData, 'preferred_printer')) {
            $printerId                                     = Arr::pull($modelData, 'preferred_printer');
            $modelData['settings']['preferred_printer_id'] = $printerId;
        }

        if (Arr::exists($modelData, 'preferred_leaflet_printer')) {
            $modelData['settings']['preferred_leaflet_printer_id'] = Arr::pull($modelData, 'preferred_leaflet_printer');
        }

        if (Arr::exists($modelData, 'preferred_document_printer')) {
            $modelData['settings']['preferred_document_printer_id'] = Arr::pull($modelData, 'preferred_document_printer');
        }

        if (($twoFa = Arr::pull($modelData, 'enable_2fa')) && !data_get($twoFa, 'has_2fa')) {
            data_set($modelData, 'google2fa_secret', null);
        }

        $avatarBeforeUpdate = $user->image_id;
        $user               = $this->processProfileAvatar($modelData, $user);
        $avatarWasChanged   = $user->image_id !== $avatarBeforeUpdate;

        if (Arr::exists($modelData, 'app_theme')) {
            $appTheme                           = Arr::pull($modelData, 'app_theme');
            $modelData['settings']['app_theme'] = $appTheme;
        }

        if (Arr::exists($modelData, 'rail_hidden_badges')) {
            $modelData['settings']['rail_hidden_badges'] = array_values(array_intersect(Arr::pull($modelData, 'rail_hidden_badges') ?? [], self::RAIL_BADGES));
            $modelData['settings']['rail_badges_chosen'] = true;
        }

        if (Arr::exists($modelData, 'rail_parts')) {
            $shown = collect(Arr::pull($modelData, 'rail_parts'))->where('value', true)->pluck('key')->all();

            $modelData['settings']['rail_hidden_badges'] = array_values(array_diff(self::RAIL_BADGES, $shown));
            $modelData['settings']['rail_badges_chosen'] = true;
        }

        if (Arr::exists($modelData, 'tickets_list_mine')) {
            $modelData['settings']['tickets_list_mine'] = (string) Arr::pull($modelData, 'tickets_list_mine');
        }

        $chatListsSubmitted = Arr::exists($modelData, 'desk_starred') || Arr::exists($modelData, 'chat_categories') || Arr::exists($modelData, 'desk_muted');
        $isDeskMuteSubmitted = Arr::exists($modelData, 'desk_muted');

        $mutedBefore = $isDeskMuteSubmitted ? StaffUnreadNumber::mutedChannelIds($user) : [];

        if ($isDeskMuteSubmitted) {
            $modelData['settings']['desk_muted'] = array_values(array_unique(array_map('intval', Arr::pull($modelData, 'desk_muted') ?? [])));
        }

        if (Arr::exists($modelData, 'desk_starred')) {
            $modelData['settings']['desk_starred'] = array_values(array_unique(Arr::pull($modelData, 'desk_starred') ?? []));
        }

        if (Arr::exists($modelData, 'chat_categories')) {
            $modelData['settings']['chat_categories'] = self::normaliseChatCategories((array) (Arr::pull($modelData, 'chat_categories') ?? []));
        }

        if (Arr::exists($modelData, 'projects_view')) {
            $modelData['settings']['projects_view'] = (string) Arr::pull($modelData, 'projects_view');
        }

        if (Arr::exists($modelData, 'po_stages_view')) {
            $modelData['settings']['po_stages_view'] = (string) Arr::pull($modelData, 'po_stages_view');
        }

        if (Arr::exists($modelData, 'sales_quarters')) {
            $modelData['settings']['sales_quarters'] = (int) Arr::pull($modelData, 'sales_quarters');
        }

        if (Arr::exists($modelData, 'agent_card_sections')) {
            $modelData['settings']['agent_card_sections'] = collect(Arr::pull($modelData, 'agent_card_sections'))
                ->filter(fn ($isOpen, $key) => preg_match('/^\d+(cover|orders|next_container|stock_delivery)$/', (string) $key))
                ->map(fn ($isOpen) => (bool) $isOpen)
                ->take(500)
                ->all();
        }

        if (Arr::exists($modelData, 'overview_sections')) {
            $modelData['settings']['overview_sections'] = collect(Arr::pull($modelData, 'overview_sections'))
                ->filter(fn ($isOpen, $key) => preg_match('/^[a-z_]{1,40}$/', (string) $key))
                ->map(fn ($isOpen) => (bool) $isOpen)
                ->take(100)
                ->all();
        }

        foreach (['ticket_comments_newest_first', 'ticket_history_newest_first'] as $ticketOrderSetting) {
            if (Arr::exists($modelData, $ticketOrderSetting)) {
                $modelData['settings'][$ticketOrderSetting] = (bool) Arr::pull($modelData, $ticketOrderSetting);
            }
        }

        if (Arr::exists($modelData, 'alert_sounds')) {
            $modelData['settings']['alert_sounds'] = Arr::only(Arr::pull($modelData, 'alert_sounds'), self::ALERT_SOUND_KINDS);
        }

        if (Arr::exists($modelData, 'alert_events')) {
            $submitted = (array) Arr::pull($modelData, 'alert_events');

            $modelData['settings']['alert_events'] = collect(self::ALERT_EVENTS)
                ->filter(fn (array $ways, string $event) => is_array($submitted[$event] ?? null))
                ->map(fn (array $ways, string $event) => collect($ways)
                    ->filter(fn (string $way) => array_key_exists($way, $submitted[$event]))
                    ->mapWithKeys(fn (string $way) => [$way => (bool) $submitted[$event][$way]])
                    ->all())
                ->all();
        }

        if (Arr::exists($modelData, 'chat_push')) {
            $modelData['settings']['chat_push'] = array_map('boolval', Arr::only((array) Arr::pull($modelData, 'chat_push'), PushStaffMessage::KINDS));
        }

        if (Arr::exists($modelData, 'chat_alert_shops')) {
            $picked = collect(Arr::pull($modelData, 'chat_alert_shops'))->where('value', true)->pluck('key')->map(fn ($id) => (int) $id);

            $modelData['settings']['chat_alert_shops'] = array_values(array_intersect($this->workableShopIdsFor($user), $picked->all()));
        }

        $orderAlertsWereSubmitted = Arr::exists($modelData, 'order_alerts');

        if ($orderAlertsWereSubmitted) {
            $orderAlerts = Arr::pull($modelData, 'order_alerts');
            $settings    = $user->settings;
            $settings['order_alerts'] = [
                'shops' => GetUserOrderAlerts::make()->shopOptions($user)->pluck('id')
                    ->intersect(array_map('intval', Arr::get($orderAlerts, 'shops', [])))
                    ->values()->all(),
                'types' => collect(OrderAlertTypeEnum::values())->mapWithKeys(fn (string $type) => [
                    $type => [
                        'enabled' => (bool) Arr::get($orderAlerts, "types.$type.enabled", false),
                        'sound'   => Arr::get($orderAlerts, "types.$type.sound", OrderAlertTypeEnum::from($type)->defaultSound()),
                        'muted'   => (bool) Arr::get($orderAlerts, "types.$type.muted", false),
                    ],
                ])->all(),
                'popup' => [
                    'show'    => (bool) Arr::get($orderAlerts, 'popup.show', GetUserOrderAlerts::POPUP_DEFAULTS['show']),
                ],
            ];
            $user->update(['settings' => $settings]);
        }

        $orderAlertsPopupWasSubmitted = Arr::exists($modelData, 'order_alerts_popup');

        if ($orderAlertsPopupWasSubmitted) {
            $settings                 = $user->settings;
            $settings['order_alerts'] = array_merge(
                GetUserOrderAlerts::make()->formValue($user),
                ['popup' => ['show' => (bool) Arr::pull($modelData, 'order_alerts_popup')]]
            );
            $user->update(['settings' => $settings]);
        }

        if ($orderAlertsWereSubmitted || $orderAlertsPopupWasSubmitted) {
            rescue(fn () => BroadcastUserOrderAlertsChanged::dispatch($user->id));
        }

        if (Arr::exists($modelData, 'alert_preview_seconds')) {
            $modelData['settings']['alert_preview_seconds'] = (int) Arr::pull($modelData, 'alert_preview_seconds');
        }

        $organisationColoursWereSubmitted = Arr::exists($modelData, 'org_themes');

        if ($organisationColoursWereSubmitted) {
            $orgThemes                           = Arr::pull($modelData, 'org_themes');
            $modelData['settings']['org_themes'] = [
                'enabled' => (bool) Arr::get($orgThemes, 'enabled', false),
                'themes'  => $this->sanitiseOrganisationThemes($user, Arr::get($orgThemes, 'themes', [])),
            ];
        }

        if (Arr::exists($modelData, 'chat_theme')) {
            $chatTheme                           = Arr::pull($modelData, 'chat_theme');
            $modelData['settings']['chat_theme'] = $chatTheme;
        }

        if (Arr::exists($modelData, 'right_bar_theme')) {
            $modelData['settings']['right_bar_theme'] = Arr::pull($modelData, 'right_bar_theme');
        }

        if (Arr::exists($modelData, 'chat_wallpaper')) {
            $modelData['settings']['chat_wallpaper'] = $this->chatWallpaperSettings($user, (array) Arr::pull($modelData, 'chat_wallpaper'));
        }

        if (Arr::exists($modelData, 'chat_auto_translate')) {
            $modelData['settings']['chat_auto_translate'] = (bool) Arr::pull($modelData, 'chat_auto_translate');
        }

        if (Arr::exists($modelData, 'verba_welcome_seen')) {
            $modelData['settings']['verba_welcome_seen'] = (bool) Arr::pull($modelData, 'verba_welcome_seen');
        }

        if (Arr::exists($modelData, 'verba_team_welcome_seen')) {
            $modelData['settings']['verba_team_welcome_seen'] = (bool) Arr::pull($modelData, 'verba_team_welcome_seen');
        }

        if (Arr::pull($modelData, 'verba_join_later')) {
            $modelData['settings']['verba_join_later_until'] = now()->addDay()->toDateString();
        }

        if (Arr::pull($modelData, 'verba_ops_not_now')) {
            $modelData['settings']['verba_ops_not_now_until'] = now($user->timezone_name)->addDay()->toDateString();
        }

        if (Arr::exists($modelData, 'verba_no_slack')) {
            $modelData['settings']['verba_no_slack'] = (bool) Arr::pull($modelData, 'verba_no_slack');
            if ($modelData['settings']['verba_no_slack']) {
                RecordVerbaJoinEvent::run($user->id, 'not_in_slack');
            }
        }

        if (Arr::exists($modelData, 'chat_languages')) {
            $modelData['settings']['chat_languages'] = array_values(array_unique(Arr::pull($modelData, 'chat_languages') ?? []));
        }

        if (Arr::exists($modelData, 'chat_signature')) {
            $signature = Arr::pull($modelData, 'chat_signature');
            if ($user->chatAgent) {
                $user->chatAgent->update(['signature' => $signature]);
            }
        }

        data_forget($modelData, 'image');

        $languageWasSubmitted = Arr::has($modelData, 'language_id');

        $user = $this->update($user, $modelData, ['settings']);

        $changes = $user->getChanges();
        RevokeMobileTokens::afterPasswordChange($user);

        if ($presenceSettings !== []) {
            $this->updatePresence($user, $presenceSettings);
        }

        if ($presenceSettings !== [] || Arr::has($changes, 'timezone_id')) {
            StaffPresence::forget($user->group_id);
            StaffPresenceChanged::dispatch($user);
        }

        if ($isDeskMuteSubmitted) {
            StaffUnreadNumber::applyToArchivedDirects($user, $mutedBefore);
            StaffUnreadNumber::forgetSlack($user->id);
        }

        if ($chatListsSubmitted) {
            StaffChatCategoriesChanged::dispatch($user);
        }

        /*
         * The avatar is saved by SaveModelImage before the update above, so image_id never appears
         * in getChanges() and has to be tracked on its own. Without the recache the cached first
         * load props keep the old avatar_thumbnail for the rest of their TTL, and without
         * reloadLayout the next Inertia request would not ship those props until a full page load.
         */
        if ($avatarWasChanged || $presenceSettings !== [] || Arr::hasAny($changes, ['timezone_id', 'settings'])) {
            BreakUserUiProps::run($user);
        }

        if ($avatarWasChanged) {
            Session::put('reloadLayout', '1');
        }

        /*
         * The organisation colours travel in the first load only layout props, so without asking for
         * those props again the left navigation would keep the old colours until a full page load.
         */
        if ($organisationColoursWereSubmitted || $orderAlertsWereSubmitted || $orderAlertsPopupWasSubmitted) {
            Session::put('reloadLayout', '1');
        }

        /*
         * Deliberately keyed on the language being submitted rather than on it changing: when
         * cached props hold the wrong language, picking the language the account is already set
         * to is a user's only way out, and gating this on a change made that a silent no-op.
         */
        if ($languageWasSubmitted) {
            $language = Language::find($user->language_id);
            $locale   = $language->code;
            app()->setLocale($locale);
            BreakUserUiProps::run($user);
            Cookie::queue('aiku_language', $locale, 60 * 8);
            Session::put('aiku_language', $locale);
            Session::put('reloadLayout', '1');
        }


        return $user;
    }


    /**
     * Outside $this->update(), which audits every settings key: when somebody was busy or away is never kept as history (INI-476).
     *
     * @param  array<string, mixed>  $presenceSettings
     */
    private function updatePresence(User $user, array $presenceSettings): void
    {
        $user->updateQuietly($presenceSettings);
    }

    private function printerIsOpen(string $attribute, mixed $printerId, Closure $fail): void
    {
        if (is_numeric($printerId) && PrintStationPrinter::isClosedTo(request()->user(), (int) $printerId)) {
            $fail(__('This printer is only for the people of its computer. Choose another one.'));
        }
    }

    public function rules(): array
    {
        return [
            'password'          => ['sometimes', 'required', new StaffPassword(request()->user(), app()->isLocal() || app()->environment('testing'))],
            'email'             => 'sometimes|required|email|unique:App\Models\SysAdmin\User,email,'.request()->user()->id,
            'nickname'          => ['sometimes', 'nullable', 'string', 'min:2', 'max:24', 'regex:/^[\pL\pN ._-]+$/u', Rule::unique('users', 'nickname')->ignore(request()->user()->id)],
            'language_id'       => ['sometimes', 'required', 'exists:languages,id'],
            'app_theme'         => ['sometimes', 'required'],
            'chat_theme'        => ['sometimes', 'nullable', Rule::in(UpdateMobileVerbaSettings::CHAT_THEMES)],
            'right_bar_theme'   => ['sometimes', 'nullable', Rule::in(UpdateMobileVerbaSettings::CHAT_THEMES)],
            'org_themes'                          => ['sometimes', 'array'],
            'org_themes.enabled'                  => ['sometimes', 'boolean'],
            'org_themes.themes'                   => ['sometimes', 'array'],
            'org_themes.themes.*.organisation_id' => ['required', 'integer'],
            'org_themes.themes.*.colour'          => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'chat_signature'    => ['sometimes', 'nullable', 'string', 'max:2000'],
            'hide_logo'         => ['sometimes', 'boolean'],
            'verba_more_room'   => ['sometimes', 'boolean'],
            'verba_sidebar'     => ['sometimes', Rule::in(['verba', 'app', 'none'])],
            'rail_people_filter' => ['sometimes', Rule::in(['all', 'org', 'team'])],
            'verba_send_on_drop' => ['sometimes', 'boolean'],
            'update_popup' => ['sometimes', 'boolean'],
            'verba_polish_button' => ['sometimes', Rule::in(['polish_and_send', 'polish'])],
            'appearance' => ['sometimes', Rule::in(['system', 'light', 'dark'])],
            'chat_auto_translate' => ['sometimes', 'boolean'],
            'chat_wallpaper'         => ['sometimes', 'array'],
            'chat_wallpaper.pattern' => ['sometimes', 'string', Rule::in([StaffChatWallpaper::NONE, ...array_filter(array_keys(StaffChatWallpaper::PATTERNS), fn (string $pattern) => StaffChatWallpaper::isOffered($pattern))])],
            'chat_wallpaper.colour'  => ['sometimes', 'string', Rule::in([StaffChatWallpaper::NONE, ...array_keys(StaffChatWallpaper::COLOURS)])],
            'chat_wallpaper.style'   => ['sometimes', 'string', Rule::in(StaffChatWallpaper::STYLES)],
            'chat_wallpaper.own_side' => ['sometimes', 'string', Rule::in(StaffChatWallpaper::OWN_SIDES)],
            'chat_wallpaper.bubble_colour' => ['sometimes', 'string', 'regex:'.StaffChatWallpaper::BUBBLE_COLOUR_PATTERN],
            'chat_languages'    => ['sometimes', 'nullable', 'array', 'max:20'],
            'chat_languages.*'  => ['string', 'exists:languages,code'],
            'focus_minutes'     => ['sometimes', 'integer', Rule::in([-1, 0, 30, 60, 240, 480])],
            'staff_status'       => ['sometimes', 'nullable', 'array'],
            'staff_status.emoji' => ['nullable', 'string', 'max:16'],
            'staff_status.text'  => ['nullable', 'string', 'max:100'],
            'staff_status.until' => ['nullable', 'date', 'after:now'],
            'staff_status.clear_after' => ['nullable', 'string', Rule::in(StaffPresence::CLEAR_AFTER)],
            'quiet_hours'        => ['sometimes', 'nullable', 'array'],
            'quiet_hours.from'   => ['required_with:quiet_hours', 'date_format:H:i'],
            'quiet_hours.to'     => ['required_with:quiet_hours', 'date_format:H:i', 'different:quiet_hours.from'],
            'verba_welcome_seen' => ['sometimes', 'boolean'],
            'verba_team_welcome_seen' => ['sometimes', 'boolean'],
            'verba_no_slack'     => ['sometimes', 'boolean'],
            'verba_join_later'   => ['sometimes', 'boolean'],
            'verba_ops_not_now'  => ['sometimes', 'boolean'],
            'alert_sounds'      => ['sometimes', 'array'],
            'alert_events'      => ['sometimes', 'array'],
            'alert_events.*'    => ['array'],
            'alert_events.*.*'  => ['boolean'],
            'chat_push'         => ['sometimes', 'array:'.implode(',', PushStaffMessage::KINDS)],
            'chat_push.*'       => ['boolean'],
            'alert_preview_seconds' => ['sometimes', 'integer', 'between:2,30'],
            'chat_alert_shops'         => ['sometimes', 'array', 'max:200'],
            'chat_alert_shops.*.key'   => ['required', 'integer'],
            'chat_alert_shops.*.value' => ['required', 'boolean'],
            'order_alerts'                => ['sometimes', 'array'],
            'order_alerts.shops'          => ['sometimes', 'array', 'max:200'],
            'order_alerts.shops.*'        => ['integer'],
            'order_alerts.types'          => ['sometimes', 'array'],
            'order_alerts.types.*.enabled' => ['sometimes', 'boolean'],
            'order_alerts.types.*.sound'  => ['sometimes', Rule::in(OrderAlertTypeEnum::SOUNDS)],
            'order_alerts.types.*.muted'  => ['sometimes', 'boolean'],
            'order_alerts.popup.show'     => ['sometimes', 'boolean'],
            'order_alerts_popup'          => ['sometimes', 'boolean'],
            'alert_sounds.*'    => [Rule::in(self::ALERT_SOUNDS)],
            'notifications'     => ['sometimes', 'array'],
            'notifications.*'   => ['array'],
            'notifications.*.*' => [Rule::in(UserNotificationEnum::CHANNELS)],
            'slack_user_id'     => ['sometimes', 'nullable', 'string', 'regex:/^[UW][A-Z0-9]{6,}$/', Rule::unique('users', 'slack_user_id')->ignore(request()->user()->id)],
            'preferred_printer' => ['sometimes', 'integer', $this->printerIsOpen(...)],
            'preferred_leaflet_printer' => ['sometimes', 'nullable', 'integer', $this->printerIsOpen(...)],
            'preferred_document_printer' => ['sometimes', 'nullable', 'integer', $this->printerIsOpen(...)],
            'image'             => [
                'sometimes',
                'nullable',
                File::image()
                    ->max(12 * 1024)
            ],
            'timezone'          => ['sometimes', 'nullable', 'exists:timezones,name'],
            'enable_2fa'        => ['sometimes', 'array'],
            'settings'          => ['sometimes'],
            'ticket_comments_newest_first'        => ['sometimes', 'boolean'],
            'agent_card_sections'                 => ['sometimes', 'array', 'max:500'],
            'overview_sections'                   => ['sometimes', 'array', 'max:100'],
            'agent_card_sections.*'               => ['boolean'],
            'ticket_history_newest_first'         => ['sometimes', 'boolean'],
            'tickets_list_mine'                   => ['sometimes', 'nullable', 'string', 'max:100'],
            'sales_quarters'                      => ['sometimes', 'integer', 'between:4,8'],
            'projects_view'                       => ['sometimes', 'string', Rule::in(['table', 'cards'])],
            'po_stages_view'                      => ['sometimes', 'string', Rule::in(['compact', 'full'])],
            'desk_starred'                        => ['sometimes', 'nullable', 'array', 'max:200'],
            'desk_starred.*'                      => ['string', 'regex:/^(slack-\d+|dm-[0-9A-Za-z]{26})$/'],
            'desk_muted'                          => ['sometimes', 'nullable', 'array', 'max:500'],
            'desk_muted.*'                        => ['integer', 'min:1'],
            ...self::chatCategoryRules(),
            'rail_hidden_badges'                  => ['sometimes', 'nullable', 'array'],
            'rail_hidden_badges.*'                => ['string', Rule::in(self::RAIL_BADGES)],
            'rail_parts'                          => ['sometimes', 'array', 'max:50'],
            'rail_parts.*.key'                    => ['required', 'string', Rule::in(self::RAIL_BADGES)],
            'rail_parts.*.value'                  => ['required', 'boolean'],
        ];
    }


    /**
     * Drops organisations the user can no longer reach, so a colour left behind by a revoked
     * access cannot travel with the settings.
     *
     * @param  array<int, array{organisation_id: int, colour: string}>  $themes
     * @return array<int, array{organisation_id: int, colour: string}>
     */
    protected function sanitiseOrganisationThemes(User $user, array $themes): array
    {
        $authorisedOrganisationIds = $user->authorisedOrganisations()->pluck('organisations.id')->all();

        $sanitised = [];
        foreach ($themes as $organisationTheme) {
            $organisationId = (int) Arr::get($organisationTheme, 'organisation_id');
            $colour         = Arr::get($organisationTheme, 'colour');

            if (!in_array($organisationId, $authorisedOrganisationIds) || !is_string($colour) || !preg_match('/^#[0-9A-Fa-f]{6}$/', $colour)) {
                continue;
            }

            $sanitised[$organisationId] = [
                'organisation_id' => $organisationId,
                'colour'          => strtolower($colour),
            ];
        }

        return array_values($sanitised);
    }


    public function asController(ActionRequest $request): User
    {
        $this->initialisationFromGroup(app('group'), $request);

        return $this->handle($request->user(), $this->validatedData);
    }

    public function asAction(User $user, array $modelData): User
    {
        $this->asAction = true;
        $this->initialisationFromGroup(app('group'), $modelData);

        return $this->handle($user, $this->validatedData);
    }

    /**
     * A seasonal pattern remembers the pattern it replaced, so the person goes back to it when the season ends.
     *
     * @param  array{pattern?: string, colour?: string, mode?: string, style?: string}  $submitted
     */
    private function chatWallpaperSettings(User $user, array $submitted): array
    {
        $stored  = StaffChatWallpaper::stored($user);
        $pattern = $submitted['pattern'] ?? $stored['pattern'];

        $previousPattern = $stored['previous_pattern'];
        if (StaffChatWallpaper::isSeasonal($pattern) && !StaffChatWallpaper::isSeasonal($stored['pattern'])) {
            $previousPattern = $stored['pattern'];
        } elseif (!StaffChatWallpaper::isSeasonal($pattern)) {
            $previousPattern = null;
        }

        return [
            'pattern'          => $pattern,
            'colour'           => $submitted['colour'] ?? $stored['colour'],
            'style'            => $submitted['style'] ?? $stored['style'],
            'own_side'         => $submitted['own_side'] ?? $stored['own_side'],
            'bubble_colour'    => strtolower($submitted['bubble_colour'] ?? $stored['bubble_colour']),
            'previous_pattern' => $previousPattern,
            'seen'             => $stored['seen'],
        ];
    }
}
