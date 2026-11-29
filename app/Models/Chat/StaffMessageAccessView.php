<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 02:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Chat;

use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One look under a StaffMessageAccessRequest. The database refuses to change or delete these rows.
 *
 * @property int $id
 * @property int $staff_message_access_request_id
 * @property int $user_id
 * @property string|null $source
 * @property int|null $conversation_id
 * @property array<int, int> $message_ids
 * @property array<int, int> $told_user_ids
 * @property array<int, string> $untold_slack_user_ids
 * @property string|null $ip_address
 * @property Carbon $viewed_at
 */
class StaffMessageAccessView extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'message_ids'           => 'array',
            'told_user_ids'         => 'array',
            'untold_slack_user_ids' => 'array',
            'viewed_at'             => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
