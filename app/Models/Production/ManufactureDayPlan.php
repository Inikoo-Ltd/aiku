<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Production;

use App\Enums\Production\ManufactureDayPlan\ManufactureDayPlanStateEnum;
use App\Models\SysAdmin\User;
use App\Models\Traits\HasHistory;
use App\Models\Traits\InOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Who does which steps of a production on a day, proposed by aiku and approved by the production manager (HELP-5028).
 * A draft never touches the job orders: only approving it assigns the steps and dates the jobs.
 *
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id
 * @property int $production_id
 * @property \Illuminate\Support\Carbon $date
 * @property ManufactureDayPlanStateEnum $state
 * @property array<int, int> $off_employee_ids
 * @property \Illuminate\Support\Carbon|null $proposed_at
 * @property int|null $proposed_by_user_id
 * @property \Illuminate\Support\Carbon|null $approved_at
 * @property int|null $approved_by_user_id
 * @property array<int, array<string, mixed>>|null $approved_steps as it was when approved: never written again, and it outlives the job steps
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Production $production
 * @property-read User|null $approvedBy
 * @property-read \Illuminate\Database\Eloquent\Collection<int, ManufactureDayPlanStep> $steps
 * @mixin \Eloquent
 */
class ManufactureDayPlan extends Model implements Auditable
{
    use HasHistory;
    use InOrganisation;

    protected $guarded = [];

    protected $attributes = [
        'state'            => 'draft',
        'off_employee_ids' => '[]',
    ];

    protected array $auditInclude = [
        'state',
        'off_employee_ids',
        'proposed_at',
        'approved_at',
        'approved_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'date'             => 'date',
            'state'            => ManufactureDayPlanStateEnum::class,
            'off_employee_ids' => 'array',
            'approved_steps'   => 'array',
            'proposed_at'      => 'datetime',
            'approved_at'      => 'datetime',
        ];
    }

    public function isApproved(): bool
    {
        return $this->state === ManufactureDayPlanStateEnum::APPROVED;
    }

    public function production(): BelongsTo
    {
        return $this->belongsTo(Production::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(ManufactureDayPlanStep::class);
    }
}
