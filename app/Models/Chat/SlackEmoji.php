<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 21 Nov 2026 10:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Chat;

use App\Models\Helpers\Media;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * A custom emoji of the Slack workspace, or one made in Verba (is_from_slack false, which Slack does not know); an alias has
 * no image of its own, and a removed one is kept for old messages.
 *
 * @property int $id
 * @property string $name
 * @property string|null $alias_for
 * @property string|null $url
 * @property int|null $media_id
 * @property \Illuminate\Support\Carbon|null $removed_in_slack_at
 * @property bool $is_from_slack
 * @property int|null $created_by_user_id
 * @property \Illuminate\Support\Carbon|null $removed_at
 */
class SlackEmoji extends Model implements HasMedia
{
    use InteractsWithMedia;

    protected $table = 'slack_emojis';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'removed_in_slack_at' => 'datetime',
            'removed_at'          => 'datetime',
            'is_from_slack'       => 'boolean',
        ];
    }

    public function scopeFromSlack(Builder $query): Builder
    {
        return $query->where('is_from_slack', true);
    }

    /**
     * The emoji people can pick now: not removed in Slack, nor in Verba.
     */
    public function scopeUsable(Builder $query): Builder
    {
        return $query->whereNull('removed_in_slack_at')->whereNull('removed_at');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function copy(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'media_id');
    }
}
