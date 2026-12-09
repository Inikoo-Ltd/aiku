<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026 15:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Production;

use App\Models\HumanResources\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One artisan's share of a step that several artisans work at once (HELP-5178). The step stays one
 * row with one total; what each artisan made is read from their own sessions, never stored here.
 *
 * @property int $id
 * @property int $job_order_item_task_id
 * @property int $employee_id
 * @property numeric $quantity
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\Production\JobOrderItemTask $jobOrderItemTask
 * @property-read Employee $employee
 * @method static \Illuminate\Database\Eloquent\Builder<static>|JobOrderItemTaskAllotment newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|JobOrderItemTaskAllotment newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|JobOrderItemTaskAllotment query()
 * @mixin \Eloquent
 */
class JobOrderItemTaskAllotment extends Model
{
    protected $guarded = [];

    public function jobOrderItemTask(): BelongsTo
    {
        return $this->belongsTo(JobOrderItemTask::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
