<?php

namespace App\Models\HumanResources;

use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use App\Models\Traits\InOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $name User name diambil dari users table
 * @property int $user_id
 * @property int $sequence_number Level approval: 1, 2, 3
 * @property string|null $description
 * @property string|null $department The only department whose leave this approver decides; null = every department
 * @property bool $is_active
 * @property int $organisation_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \App\Models\SysAdmin\Group|null $group
 * @property-read Organisation $organisation
 * @property-read User|null $user
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LeaveApprover active()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LeaveApprover byOrganisation(\App\Models\SysAdmin\Organisation $organisation)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LeaveApprover bySequence(int $sequence)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LeaveApprover newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LeaveApprover newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LeaveApprover onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LeaveApprover query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LeaveApprover withTrashed(bool $withTrashed = true)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|LeaveApprover withoutTrashed()
 * @mixin \Eloquent
 */
class LeaveApprover extends Model
{
    use InOrganisation;
    use SoftDeletes;

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected $guarded = [];

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeByOrganisation($query, Organisation $organisation)
    {
        return $query->where('organisation_id', $organisation->id);
    }

    public function scopeBySequence($query, int $sequence)
    {
        return $query->where('sequence_number', $sequence);
    }

    /**
     * The approvers who may decide the leave of someone in this department: those of that department and those of every department.
     */
    public function scopeForDepartment($query, ?string $department)
    {
        return $query->where(fn ($query) => $query->whereNull('department')->when($department, fn ($query) => $query->orWhere('department', $department)));
    }
}
