<?php

/*
 * Author Louis Perez
 * Created on 04-12-2026-10h-05m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Api\Group\Verba;

use App\Actions\Chat\Staff\PushStaffMessage;
use App\Actions\Chat\Staff\StaffChatWallpaper;
use App\Actions\UI\Profile\UpdateProfile;
use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsController;

/**
 * Saves the Verba choices the staff app offers (look and feel, push, Polish button, starred chats, muted V·Desks, alert sounds and
 * preview time, more room, send on drop) through the same profile update the web uses, so they follow the account.
 * Only these keys: password, email and the rest of the profile stay on their own endpoints. A chosen sound is merged
 * into the stored ones, so the sounds of the other kinds stay as the web set them.
 */
class UpdateMobileVerbaSettings
{
    use AsController;

    public const array CHAT_THEMES = ['classic', 'light', 'sky', 'blush', 'sand', 'mint', 'dracula', 'nord', 'gruvbox', 'monokai', 'onedark', 'solarized', 'midnight'];

    /**
     * @param array<string, mixed> $modelData
     */
    public function handle(User $user, array $modelData): User
    {
        return UpdateProfile::make()->handle($user, $modelData);
    }

    public function rules(): array
    {
        return [
            'chat_theme'                   => ['sometimes', 'nullable', Rule::in(self::CHAT_THEMES)],
            'chat_wallpaper'               => ['sometimes', 'array'],
            'chat_wallpaper.pattern'       => ['sometimes', 'string', Rule::in([StaffChatWallpaper::NONE, ...array_filter(array_keys(StaffChatWallpaper::PATTERNS), fn (string $pattern) => StaffChatWallpaper::isOffered($pattern))])],
            'chat_wallpaper.colour'        => ['sometimes', 'string', Rule::in([StaffChatWallpaper::NONE, ...array_keys(StaffChatWallpaper::COLOURS)])],
            'chat_wallpaper.style'         => ['sometimes', 'string', Rule::in(StaffChatWallpaper::STYLES)],
            'chat_wallpaper.own_side'      => ['sometimes', 'string', Rule::in(StaffChatWallpaper::OWN_SIDES)],
            'chat_wallpaper.bubble_colour' => ['sometimes', 'string', 'regex:'.StaffChatWallpaper::BUBBLE_COLOUR_PATTERN],
            'chat_push'                    => ['sometimes', 'array'],
            'chat_push.*'                  => ['boolean'],
            'verba_polish_button'          => ['sometimes', Rule::in(['polish_and_send', 'polish'])],
            'chat_auto_translate'          => ['sometimes', 'boolean'],
            'desk_starred'                 => ['sometimes', 'nullable', 'array', 'max:200'],
            'desk_starred.*'               => ['string', 'regex:/^(slack-\d+|dm-[0-9A-Za-z]{26})$/'],
            'desk_muted'                   => ['sometimes', 'nullable', 'array', 'max:500'],
            'desk_muted.*'                 => ['integer', 'min:1'],
            ...UpdateProfile::chatCategoryRules(),
            'chat_alert_sound'             => ['sometimes', Rule::in(UpdateProfile::ALERT_SOUNDS)],
            'colleague_alert_sound'        => ['sometimes', Rule::in(UpdateProfile::ALERT_SOUNDS)],
            'alert_preview_seconds'        => ['sometimes', 'integer', 'between:2,30'],
            'verba_more_room'              => ['sometimes', 'boolean'],
            'verba_send_on_drop'           => ['sometimes', 'boolean'],
        ];
    }

    public function asController(ActionRequest $request): JsonResponse
    {
        $modelData = $request->validated();
        if (isset($modelData['chat_push'])) {
            $modelData['chat_push'] = array_intersect_key($modelData['chat_push'], array_flip(PushStaffMessage::KINDS)) + PushStaffMessage::choicesOf($request->user());
        }

        $chosenSounds = array_filter([
            'chat'      => Arr::pull($modelData, 'chat_alert_sound'),
            'colleague' => Arr::pull($modelData, 'colleague_alert_sound'),
        ]);
        if ($chosenSounds !== []) {
            $modelData['alert_sounds'] = $chosenSounds + (array) (Arr::get($request->user()->settings, 'alert_sounds') ?? []);
        }

        $user = $this->handle($request->user(), $modelData);

        return response()->json(['data' => app(GetMobileVerbaSettings::class)->handle($user->refresh())]);
    }
}
