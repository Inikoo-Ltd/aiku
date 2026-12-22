<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 22 Dec 2026, Mexico
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\HumanResources;

use App\Actions\Helpers\History\UI\IndexHistory;
use App\Models\Helpers\Audit;
use App\Models\HumanResources\LeaveType;
use App\Models\HumanResources\OvertimeType;
use App\Models\SysAdmin\Organisation;
use Illuminate\Pagination\LengthAwarePaginator;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Changes to every leave type or overtime type of an organisation in one list. A deleted type has no
 * record left to name it, so it is found by the organisation on its audit and named by its last code.
 */
class IndexOrganisationTypeHistory
{
    use AsObject;

    /**
     * @param class-string<LeaveType|OvertimeType> $typeClass
     */
    public function handle(Organisation $organisation, string $typeClass, string $prefix): LengthAwarePaginator
    {
        $deleted = Audit::where('auditable_type', class_basename($typeClass))
            ->where('organisation_id', $organisation->id)
            ->where('event', 'deleted')
            ->get(['auditable_id', 'old_values'])
            ->mapWithKeys(fn (Audit $audit) => [$audit->auditable_id => $audit->old_values['code'] ?? '#'.$audit->auditable_id])
            ->all();

        $labels = $typeClass::where('organisation_id', $organisation->id)->pluck('code', 'id')->all() + $deleted;

        return IndexHistory::run(new $typeClass(), $prefix, auditScope: [
            ['type' => class_basename($typeClass), 'labels' => $labels ?: [0 => ''], 'shops' => null],
        ]);
    }
}
