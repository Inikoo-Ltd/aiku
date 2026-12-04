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
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsController;

/**
 * Saves the Verba choices the staff app offers (look and feel, push, Polish button, starred chats) through the same
 * profile update the web uses, so they follow the account. Only these keys: password, email and the rest of the
 * profile stay on their own endpoints.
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
        ];
    }

    public function asController(ActionRequest $request): JsonResponse
    {
        $modelData = $request->validated();
        if (isset($modelData['chat_push'])) {
            $modelData['chat_push'] = array_intersect_key($modelData['chat_push'], array_flip(PushStaffMessage::KINDS)) + PushStaffMessage::choicesOf($request->user());
        }

        $user = $this->handle($request->user(), $modelData);

        return response()->json(['data' => app(GetMobileVerbaSettings::class)->handle($user->refresh())]);
    }
}
