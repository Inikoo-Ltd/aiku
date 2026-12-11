<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 11 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Masters\MasterAsset\Json;

use App\Actions\Chat\Staff\Json\GetStaffCoworkers;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithMastersAuthorisation;
use App\Models\Inventory\OrgStock;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;

/**
 * Who should fix an organisation stock whose cost does not fit the master product (HELP-5221): the last person
 * who changed its packing, else the last person who edited it, else nobody and the Products department.
 */
class GetOrgStockPackingFixer extends OrgAction
{
    use WithMastersAuthorisation;

    public const string DEPARTMENT = 'products';

    /**
     * @return array{assignee: array{id: int, name: string, avatar: mixed}|null, reason: string|null, department: string, org_stock_url: string|null}
     */
    public function handle(OrgStock $orgStock): array
    {
        $audits = DB::table('audits')
            ->where('auditable_type', 'OrgStock')
            ->where('auditable_id', $orgStock->id)
            ->where('user_type', 'User')
            ->whereIn('user_id', User::where('status', true)->select('id'))
            ->orderByDesc('id');

        $packingAudit = (clone $audits)->where(fn ($query) => $query
            ->whereRaw("new_values::jsonb ->> 'packed_in' is not null")
            ->orWhereRaw("old_values::jsonb ->> 'packed_in' is not null"))
            ->first(['user_id', 'created_at']);
        $audit  = $packingAudit ?? $audits->first(['user_id', 'created_at']);
        $user   = $audit ? User::find($audit->user_id) : null;
        $reason = match (true) {
            $user === null    => null,
            (bool) $packingAudit => __('Last changed its packing, :date', ['date' => substr((string) $audit->created_at, 0, 10)]),
            default           => __('Last edited it, :date', ['date' => substr((string) $audit->created_at, 0, 10)]),
        };

        return [
            'assignee'      => $user ? ['id' => $user->id, 'name' => $user->chatName(), 'avatar' => GetStaffCoworkers::make()->avatarsByUser(User::whereKey($user->id)->get())[$user->id] ?? null] : null,
            'reason'        => $reason,
            'department'    => self::DEPARTMENT,
            'org_stock_url' => $this->orgStockUrl($orgStock),
        ];
    }

    private function orgStockUrl(OrgStock $orgStock): ?string
    {
        $warehouse = $orgStock->organisation->warehouses()->orderBy('id')->first();

        return $warehouse ? route('grp.org.warehouses.show.inventory.org_stocks.all_org_stocks.show', [
            'organisation' => $orgStock->organisation->slug,
            'warehouse'    => $warehouse->slug,
            'orgStock'     => $orgStock->slug,
        ]) : null;
    }

    /**
     * @param  array<string, mixed>  $fixer
     * @return array<string, mixed>
     */
    public function jsonResponse(array $fixer): array
    {
        return $fixer;
    }

    /**
     * @return array<string, mixed>
     */
    public function asController(OrgStock $orgStock, ActionRequest $request): array
    {
        $this->initialisationFromGroup(group(), $request);

        return $this->handle($orgStock);
    }
}
