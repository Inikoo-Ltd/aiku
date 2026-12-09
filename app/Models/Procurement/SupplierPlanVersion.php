<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-08 14:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Models\Procurement;

use App\Enums\Procurement\SupplierPlanReview\SupplierPlanReviewStateEnum;
use App\Enums\Procurement\SupplierPlanReview\SupplierPlanVersionStateEnum;
use App\Models\SysAdmin\User;
use App\Models\Traits\InOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One version of an organisation's review of a supplier's plan: each line keeps the system estimate it was made from
 * beside the buyer's answer. Publishing it supersedes the version published before; it never creates a purchase order.
 *
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id
 * @property int $supplier_plan_review_id
 * @property int $org_supplier_id
 * @property int $number
 * @property SupplierPlanVersionStateEnum $state
 * @property SupplierPlanReviewStateEnum $decision
 * @property string|null $supplier_message
 * @property string|null $internal_note
 * @property \Illuminate\Support\Carbon|null $next_review_on
 * @property array<string, mixed> $assumptions
 * @property int|null $created_by_user_id
 * @property int|null $published_by_user_id
 * @property \Illuminate\Support\Carbon|null $published_at
 * @property \Illuminate\Support\Carbon|null $superseded_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read SupplierPlanReview $review
 * @property-read OrgSupplier $orgSupplier
 * @property-read User|null $createdBy
 * @property-read User|null $publishedBy
 * @property-read \Illuminate\Database\Eloquent\Collection<int, SupplierPlanVersionLine> $lines
 * @mixin \Eloquent
 */
class SupplierPlanVersion extends Model
{
    use InOrganisation;

    protected $table = 'supplier_plan_versions';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'state'          => SupplierPlanVersionStateEnum::class,
            'decision'       => SupplierPlanReviewStateEnum::class,
            'next_review_on' => 'date',
            'assumptions'    => 'array',
            'published_at'   => 'datetime',
            'superseded_at'  => 'datetime',
        ];
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(SupplierPlanReview::class, 'supplier_plan_review_id');
    }

    public function orgSupplier(): BelongsTo
    {
        return $this->belongsTo(OrgSupplier::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function publishedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by_user_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SupplierPlanVersionLine::class);
    }
}
