<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-11-16 13:31
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\SupplyChain\Supplier;

use App\Actions\Procurement\OrgSupplier\UpdateOrgSupplier;
use App\Actions\SupplyChain\Agent\Hydrators\AgentHydrateSuppliers;
use App\Actions\SysAdmin\Group\Hydrators\GroupHydrateSuppliers;
use App\Models\SupplyChain\Supplier;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Brings an archived supplier back into use. Only the org suppliers DeactivateSupplier switched off are switched
 * back on; a supplier archived before that list was kept brings back all of its org suppliers. A supplier merged
 * into another stays archived: its products, orders and org suppliers now belong to the supplier kept. Every
 * unarchive carries a note, written in the supplier's history, and procurement of the organisations switched back
 * on is told.
 */
class ReactivateSupplier
{
    use AsAction;

    public static function wasMerged(Supplier $supplier): bool
    {
        return Arr::get($supplier->data ?? [], 'merged_into_supplier_id') !== null;
    }

    public function handle(Supplier $supplier, string $note, ?User $unarchivedBy): Supplier
    {
        if (self::wasMerged($supplier)) {
            throw ValidationException::withMessages([
                'supplier' => __('This supplier was merged into another supplier and can not be unarchived'),
            ]);
        }

        $note = trim($note);

        $orgSuppliers = DB::transaction(function () use ($supplier, $note, $unarchivedBy) {
            $data                   = $supplier->data ?? [];
            $archivedOrgSupplierIds = Arr::get($data, 'archived_org_supplier_ids');
            Arr::forget($data, ['archived_org_supplier_ids', 'archive']);

            $supplier->update(['status' => true, 'archived_at' => null, 'data' => $data]);

            $orgSuppliers = $supplier->orgSuppliers()->where('status', false)
                ->when(is_array($archivedOrgSupplierIds), fn ($query) => $query->whereIn('id', $archivedOrgSupplierIds))
                ->get();

            foreach ($orgSuppliers as $orgSupplier) {
                UpdateOrgSupplier::make()->action($orgSupplier, ['status' => true]);
            }

            DeactivateSupplier::recordInHistory($supplier, 'unarchived', array_filter([
                'note'          => $note,
                'unarchived_by' => DeactivateSupplier::userName($unarchivedBy),
            ], fn ($value) => $value !== null));

            return $orgSuppliers;
        });

        if ($supplier->agent) {
            AgentHydrateSuppliers::dispatch($supplier->agent);
        }
        GroupHydrateSuppliers::dispatch($supplier->group);

        DB::afterCommit(fn () => NotifyBuyersOfSupplierArchive::run($supplier, false, null, $note, $unarchivedBy, null, $orgSuppliers, collect()));

        return $supplier;
    }

    public function authorize(ActionRequest $request): bool
    {
        return DeactivateSupplier::canArchive($request->user(), $request->route('supplier'));
    }

    public function rules(): array
    {
        return [
            'note' => ['required', 'string', 'max:500'],
        ];
    }

    public function asController(Supplier $supplier, ActionRequest $request): Supplier
    {
        abort_if($supplier->status, 422, __('The supplier is not archived'));

        return $this->handle($supplier, $request->validated('note'), $request->user());
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
