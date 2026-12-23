<?php

/*
 * Author Louis Perez
 * Created on 04-12-2026-10h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Api\Group\Verba;

use App\Actions\Chat\Staff\PushStaffMessage;
use App\Actions\Chat\Staff\SetStaffNickname;
use App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess;
use App\Actions\Chat\Staff\StaffChatWallpaper;
use App\Actions\Chat\Staff\StaffUnreadNumber;
use App\Enums\SysAdmin\Authorisation\GroupPermissionsEnum;
use App\Models\Chat\StaffCall;
use App\Models\SysAdmin\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsController;

/**
 * What the staff app needs before it draws Verba: the person's look and feel, push choices, starred chats, nicknames,
 * whether calls are on, whether they may create V·Desks (Verba admins only, HELP-4934), and whether they still have
 * to join Verba from Slack. The same values the web reads from the logged user, so web and app always match.
 */
class GetMobileVerbaSettings
{
    use AsController;

    public const array ALERT_SOUND_LABELS = [
        'chime'     => 'Chime',
        'bells'     => 'Bells',
        'dingdong'  => 'Ding dong',
        'pop'       => 'Pop pop',
        'marimba'   => 'Marimba',
        'submarine' => 'Submarine sonar',
        'voice'     => 'A voice: you have a message',
        'bird'      => 'Angry bird',
        'boing'     => 'Boing',
        'fart'      => 'Fart',
        'triumph'   => 'Triumph fanfare',
        'gong'      => 'Gong',
        'sparkle'   => 'Sparkle',
        'knock'     => 'Knock knock',
        'genie'     => 'A genie voice: your wish is granted',
        'tap'       => 'Soft tap',
        'silent'    => 'Silent',
    ];

    /**
     * @return array<string, mixed>
     */
    public function handle(User $user): array
    {
        $dmJoin   = SlackWriteAccess::joinPending($user, ignoreJoinLater: true);
        $deadline = SlackWriteAccess::$opsDeadlineOverride ?? SlackWriteAccess::OPS_DEADLINE;

        return [
            'user_id'             => $user->id,
            'chat_name'           => $user->chatName(),
            'language_id'         => $user->language_id,
            'timezone'            => $user->timezone_name,
            'nickname'            => $user->nickname,
            'chat_theme'          => Arr::get($user->settings, 'chat_theme') ?? 'classic',
            'chat_themes'         => UpdateMobileVerbaSettings::CHAT_THEMES,
            'wallpaper'           => StaffChatWallpaper::catalogue($user),
            'chat_push'           => PushStaffMessage::choicesOf($user),
            'polish_button'       => Arr::get($user->settings, 'verba_polish_button') ?? 'polish_and_send',
            'chat_auto_translate' => (bool) Arr::get($user->settings, 'chat_auto_translate', true),
            'starred'             => array_values((array) (Arr::get($user->settings, 'desk_starred') ?? [])),
            'muted_desks'         => StaffUnreadNumber::mutedChannelIds($user),
            'categories'          => \App\Actions\UI\Profile\UpdateProfile::chatCategoriesOf($user),
            'chat_alert_sound'      => Arr::get($user->settings, 'alert_sounds.chat') ?? 'chime',
            'colleague_alert_sound' => Arr::get($user->settings, 'alert_sounds.colleague') ?? 'silent',
            'alert_sounds'          => collect(self::ALERT_SOUND_LABELS)->map(fn (string $label, string $sound) => ['key' => $sound, 'label' => __($label)])->values()->all(),
            'alert_preview_seconds' => (int) Arr::get($user->settings, 'alert_preview_seconds', 6),
            'verba_more_room'       => (bool) (Arr::get($user->settings, 'verba_more_room') ?? true),
            'verba_send_on_drop'    => (bool) Arr::get($user->settings, 'verba_send_on_drop', false),
            'nicknames'           => (object) SetStaffNickname::of($user),
            'calls_enabled'       => StaffCall::isEnabled(),
            'is_verba_admin'      => $user->authTo(GroupPermissionsEnum::VERBA_ADMIN->value),
            'join'                => [
                'dm'             => $dmJoin,
                'ops'             => SlackWriteAccess::opsJoinPendingFrom($user, $dmJoin),
                'ops_deadline'    => $deadline === null ? null : Carbon::parse($deadline)->toIso8601String(),
                'deadline_passed' => SlackWriteAccess::opsDeadlinePassed(),
                'web_url'         => route('grp.chat.staff.index'),
            ],
        ];
    }

    public function asController(ActionRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->handle($request->user())]);
    }
}
