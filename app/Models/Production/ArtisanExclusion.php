<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Production;

use App\Models\HumanResources\Employee;
use App\Models\SysAdmin\User;
use App\Models\Traits\HasHistory;
use App\Models\Traits\InOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * A product aiku neither suggests nor plans for an artisan (HELP-5028). It is not a restriction: a manager can still
 * give them the work. Who makes a product is in artisan_assignments, never here.
 *
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id
 * @property int $production_id
 * @property int $employee_id
 * @property int $artefact_id
 * @property int|null $excluded_by_user_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Production $production
 * @property-read Employee $employee
 * @property-read Artefact $artefact
 * @property-read User|null $excludedBy
 * @mixin \Eloquent
 */
class ArtisanExclusion extends Model implements Auditable
{
    use HasHistory;
    use InOrganisation;

    protected $guarded = [];

    /**
     * @param  iterable<int, int>  $artefactIds
     *
     * @return array<int, array<int, int>> employee ids by artefact id
     */
    public static function employeeIdsByArtefact(iterable $artefactIds): array
    {
        return self::whereIn('artefact_id', collect($artefactIds)->unique()->values())
            ->toBase()
            ->get(['artefact_id', 'employee_id'])
            ->groupBy('artefact_id')
            ->map(fn ($rows) => $rows->pluck('employee_id')->all())
            ->all();
    }

    public function production(): BelongsTo
    {
        return $this->belongsTo(Production::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function artefact(): BelongsTo
    {
        return $this->belongsTo(Artefact::class);
    }

    public function excludedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'excluded_by_user_id');
    }
}
