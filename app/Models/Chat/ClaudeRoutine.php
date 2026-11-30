<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 00:05:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Chat;

use App\Enums\CRM\Livechat\ClaudeRoutineJobEnum;
use App\Models\SysAdmin\User;
use App\Models\Traits\HasHistory;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * The Claude routine that does one customer service job on one claude.ai account. It has no schedule:
 * aiku starts it, with a key that can do nothing else and never leaves the server.
 *
 * @property int $id
 * @property int $group_id
 * @property ClaudeRoutineJobEnum $job
 * @property string $account
 * @property string $trigger_id
 * @property string $api_key
 * @property \Illuminate\Support\Carbon $api_key_set_at
 * @property bool $is_on
 * @property bool $helps_on_mondays
 * @property \Illuminate\Support\Carbon|null $last_started_at
 * @property string|null $last_session_url
 * @property string|null $last_error
 * @property \Illuminate\Support\Carbon|null $last_error_at
 * @property \Illuminate\Support\Carbon|null $retry_after_at
 * @property \Illuminate\Support\Carbon|null $stopped_at
 */
class ClaudeRoutine extends Model implements Auditable
{
    use HasHistory;

    protected $guarded = [];

    protected $hidden = ['api_key'];

    /**
     * What a person changes; never the key itself, only when it was set.
     */
    protected array $auditInclude = [
        'job',
        'account',
        'trigger_id',
        'api_key_set_at',
        'is_on',
        'helps_on_mondays',
    ];

    protected function casts(): array
    {
        return [
            'job'             => ClaudeRoutineJobEnum::class,
            'api_key'         => 'encrypted',
            'api_key_set_at'  => 'datetime',
            'is_on'           => 'boolean',
            'helps_on_mondays' => 'boolean',
            'last_started_at' => 'datetime',
            'last_error_at'   => 'datetime',
            'retry_after_at'  => 'datetime',
            'stopped_at'      => 'datetime',
        ];
    }

    /**
     * Group admins, and the lead engineer who also has unrestricted SQL (given by hand, on no
     * screen): not every lead engineer. Never a bot or with permissions somebody lent them: the
     * routines sign in as bots that hold both positions and unrestricted SQL.
     */
    public static function canBeManagedBy(User $user): bool
    {
        return $user->isGroupAdminThemselves() || ($user->mcp_sql_unrestricted && $user->isLeadEngineerThemselves());
    }

    public function generateTags(): array
    {
        return ['chat'];
    }
}
