<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 20 Nov 2026 16:15:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Chat;

use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A person (or bot) of the Slack workspace, kept after they leave so their old messages still show a name.
 *
 * @property int $id
 * @property string $slack_id
 * @property string|null $name
 * @property string|null $real_name
 * @property string|null $display_name
 * @property string|null $email
 * @property string|null $avatar_url
 * @property bool $is_bot
 * @property bool $is_deleted
 * @property int|null $user_id
 * @property array|null $data
 * @property \Illuminate\Support\Carbon|null $link_confirmed_at
 * @property int|null $link_confirmed_by_user_id
 */
class SlackUser extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'data'       => 'array',
            'is_bot'     => 'boolean',
            'is_deleted' => 'boolean',
            'link_confirmed_at' => 'datetime',
        ];
    }

    /**
     * How Verba names each of these Slack people: their aiku chat nickname, else their aiku full name, else their Slack
     * name, and the aiku username only when there is nothing else. Apps put the nickname the reader set for them first.
     * Each needs slack_id, user_id, is_bot, display_name, real_name and name loaded.
     *
     * @param  iterable<SlackUser>  $slackUsers
     * @return array<string, string>
     */
    public static function shownNames(iterable $slackUsers): array
    {
        $slackUsers = collect($slackUsers);
        $userIds    = $slackUsers->filter(fn (SlackUser $slackUser) => !$slackUser->is_bot && $slackUser->user_id)->pluck('user_id')->unique()->values()->all();
        $users      = $userIds === [] ? collect() : User::whereIn('id', $userIds)->get(['id', 'username', 'nickname', 'contact_name'])->keyBy('id');

        return $slackUsers->mapWithKeys(function (SlackUser $slackUser) use ($users) {
            $user = !$slackUser->is_bot && $slackUser->user_id ? $users->get($slackUser->user_id) : null;

            return [$slackUser->slack_id => self::shownName($user, $slackUser->display_name ?: $slackUser->real_name ?: $slackUser->name) ?? $slackUser->slack_id];
        })->all();
    }

    public static function shownName(?User $user, ?string $slackName): ?string
    {
        return ($user?->nickname ?: $user?->contact_name ?: $slackName ?: $user?->username) ?: null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
