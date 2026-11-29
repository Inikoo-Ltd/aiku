<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Chat;

use Illuminate\Database\Eloquent\Model;

/**
 * Someone other than the author played a Verba voice message sent to Slack (INI-605). Ids and time only.
 *
 * @property int $id
 * @property int $slack_message_id
 * @property int $user_id
 * @property \Illuminate\Support\Carbon $listened_at
 */
class SlackVoiceListen extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'listened_at' => 'datetime',
        ];
    }
}
