<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 17 Dec 2026 18:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Emoji;

use App\Enums\SysAdmin\Authorisation\GroupPermissionsEnum;
use App\Models\Chat\SlackEmoji;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Takes a Verba-made emoji off the picker, by the person who made it or a Verba admin. The row and image stay, so messages
 * and reactions that already use it keep showing it. Slack's own emoji are removed in Slack only.
 */
class RemoveStaffCustomEmoji
{
    use AsAction;

    public function handle(SlackEmoji $emoji): void
    {
        $emoji->update(['removed_at' => now()]);
    }

    public static function mayRemove(User $user, SlackEmoji $emoji): bool
    {
        return !$emoji->is_from_slack
            && (bool) $user->status
            && ($emoji->created_by_user_id === $user->id || $user->authTo(GroupPermissionsEnum::VERBA_ADMIN->value));
    }

    public function authorize(ActionRequest $request): bool
    {
        return self::mayRemove($request->user(), $request->route('slackEmoji'));
    }

    /**
     * @return array{removed: string}
     */
    public function asController(SlackEmoji $slackEmoji, ActionRequest $request): array
    {
        $this->handle($slackEmoji);

        return ['removed' => $slackEmoji->name];
    }
}
