<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Production;

use App\Enums\Production\ManufactureDayPlan\ManufactureDayPlanMinutesSourceEnum;
use App\Enums\Production\ManufactureDayPlan\ManufactureDayPlanUnplacedReasonEnum;
use App\Models\HumanResources\Employee;
use App\Models\Traits\HasHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * One step on a day plan. Steps worked as one (a combined batch, a shared mix) are one piece of work: the lead's row
 * holds the time and the others point to it with lead_id, so the work is never counted twice.
 *
 * @property int $id
 * @property int $manufacture_day_plan_id
 * @property int $job_order_item_task_id
 * @property int|null $lead_id
 * @property int|null $employee_id
 * @property int $position
 * @property numeric $quantity
 * @property int|null $minutes
 * @property int|null $planned_minutes
 * @property ManufactureDayPlanMinutesSourceEnum|null $minutes_source
 * @property ManufactureDayPlanUnplacedReasonEnum|null $unplaced_reason
 * @property bool $is_locked
 * @property array<string, mixed> $data
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read ManufactureDayPlan $manufactureDayPlan
 * @property-read JobOrderItemTask $jobOrderItemTask
 * @property-read Employee|null $employee
 * @property-read \Illuminate\Database\Eloquent\Collection<int, ManufactureDayPlanStep> $members
 * @mixin \Eloquent
 */
class ManufactureDayPlanStep extends Model implements Auditable
{
    use HasHistory;

    protected $guarded = [];

    protected $attributes = [
        'data' => '{}',
    ];

    protected array $auditEvents = [
        'updated',
    ];

    protected array $auditInclude = [
        'employee_id',
        'position',
        'minutes',
        'is_locked',
    ];

    protected function casts(): array
    {
        return [
            'minutes_source'  => ManufactureDayPlanMinutesSourceEnum::class,
            'unplaced_reason' => ManufactureDayPlanUnplacedReasonEnum::class,
            'is_locked'       => 'boolean',
            'data'            => 'array',
        ];
    }

    public function manufactureDayPlan(): BelongsTo
    {
        return $this->belongsTo(ManufactureDayPlan::class);
    }

    public function jobOrderItemTask(): BelongsTo
    {
        return $this->belongsTo(JobOrderItemTask::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(self::class, 'lead_id');
    }
}
