<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-08 14:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Models\Procurement;

use App\Enums\Procurement\SupplierPlanReview\SupplierPlanReviewStateEnum;
use App\Models\SupplyChain\Supplier;
use App\Models\SupplyChain\SupplierPortalContact;
use App\Models\Traits\InOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An organisation's review of the plan for next orders of one supplier: the supplier asks for it from its portal,
 * the organisation's buyer answers it by publishing a version. One row per org supplier, reused by every request.
 *
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id
 * @property int $supplier_id
 * @property int $org_supplier_id
 * @property SupplierPlanReviewStateEnum $state
 * @property \Illuminate\Support\Carbon|null $requested_at
 * @property \Illuminate\Support\Carbon|null $respond_by
 * @property string|null $request_note
 * @property int|null $supplier_share_link_id
 * @property int|null $supplier_portal_contact_id
 * @property int|null $published_version_id
 * @property array<string, mixed> $data
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\SysAdmin\Group $group
 * @property-read \App\Models\SysAdmin\Organisation $organisation
 * @property-read Supplier $supplier
 * @property-read OrgSupplier $orgSupplier
 * @property-read SupplierPortalContact|null $supplierPortalContact
 * @property-read SupplierPlanVersion|null $publishedVersion
 * @property-read \Illuminate\Database\Eloquent\Collection<int, SupplierPlanVersion> $versions
 * @mixin \Eloquent
 */
class SupplierPlanReview extends Model
{
    use InOrganisation;

    protected $table = 'supplier_plan_reviews';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'state'        => SupplierPlanReviewStateEnum::class,
            'requested_at' => 'datetime',
            'respond_by'   => 'date',
            'data'         => 'array',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function orgSupplier(): BelongsTo
    {
        return $this->belongsTo(OrgSupplier::class);
    }

    public function supplierPortalContact(): BelongsTo
    {
        return $this->belongsTo(SupplierPortalContact::class);
    }

    public function publishedVersion(): BelongsTo
    {
        return $this->belongsTo(SupplierPlanVersion::class, 'published_version_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(SupplierPlanVersion::class);
    }
}
