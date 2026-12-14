<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 15 Oct 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SupplyChain\Supplier;

use App\Actions\Procurement\OrgSupplier\UpdateOrgSupplier;
use App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrderStateToCancelled;
use App\Actions\SupplyChain\Agent\Hydrators\AgentHydrateSuppliers;
use App\Actions\SysAdmin\Group\Hydrators\GroupHydrateSuppliers;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Enums\SupplyChain\Supplier\SupplierArchiveReasonEnum;
use App\Enums\SysAdmin\Authorisation\RolesEnum;
use App\Models\Procurement\PurchaseOrder;
use App\Models\SupplyChain\Supplier;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use OwenIt\Auditing\Events\AuditCustom;

/**
 * Takes a supplier out of use in every organisation, once no submitted or agreed order is left; its draft orders
 * are cancelled with the reason that the supplier was archived. The record
 * and its history stay, and its products are left as they are. The org suppliers switched off here are kept
 * in data.archived_org_supplier_ids so ReactivateSupplier switches back on only those. Every archive carries a
 * reason, kept in data.archive while archived and in the supplier's history for good, and procurement of each
 * buying organisation is told once the archive is saved.
 */
class DeactivateSupplier
{
    use AsAction;

    public function handle(Supplier $supplier, SupplierArchiveReasonEnum $reason, ?string $note, ?User $archivedBy, ?User $suggestedBy = null): Supplier
    {
        $openOrders = $this->openPurchaseOrderReferences($supplier);

        if ($openOrders->isNotEmpty()) {
            throw ValidationException::withMessages([
                'supplier' => __('The supplier still has open purchase orders: :references', ['references' => $openOrders->implode(', ')]),
            ]);
        }

        $note = trim((string) $note) ?: null;

        [$switchedOffOrgSuppliers, $cancelledPurchaseOrders] = DB::transaction(function () use ($supplier, $reason, $note, $archivedBy, $suggestedBy) {
            $activeOrgSuppliers = $supplier->orgSuppliers()->where('status', true)->get();
            $archivedAt         = now();

            $data = $supplier->data ?? [];
            Arr::set($data, 'archived_org_supplier_ids', $activeOrgSuppliers->pluck('id')->all());
            Arr::set($data, 'archive', [
                'reason'    => $reason->value,
                'note'      => $note,
                'user_id'   => $archivedBy?->id,
                'user_name' => self::userName($archivedBy),
                'at'        => $archivedAt->toIso8601String(),
                ...($suggestedBy ? ['suggested_by_user_id' => $suggestedBy->id, 'suggested_by_name' => self::userName($suggestedBy)] : []),
            ]);

            $supplier->update(['status' => false, 'archived_at' => $archivedAt, 'data' => $data]);

            foreach ($activeOrgSuppliers as $orgSupplier) {
                UpdateOrgSupplier::make()->action($orgSupplier, ['status' => false]);
            }

            $cancelledPurchaseOrders = $this->cancelDraftPurchaseOrders($supplier, $reason, $note);

            self::recordInHistory($supplier, 'archived', array_filter([
                'reason'       => SupplierArchiveReasonEnum::labels()[$reason->value],
                'note'         => $note,
                'archived_by'  => self::userName($archivedBy),
                'suggested_by' => self::userName($suggestedBy),
            ], fn ($value) => $value !== null));

            return [$activeOrgSuppliers, $cancelledPurchaseOrders];
        });

        if ($supplier->agent) {
            AgentHydrateSuppliers::dispatch($supplier->agent);
        }
        GroupHydrateSuppliers::dispatch($supplier->group);

        DB::afterCommit(fn () => NotifyBuyersOfSupplierArchive::run($supplier, true, $reason, $note, $archivedBy, $suggestedBy, $switchedOffOrgSuppliers, $cancelledPurchaseOrders));

        return $supplier;
    }

    /**
     * @return Collection<int, PurchaseOrder>
     */
    private function cancelDraftPurchaseOrders(Supplier $supplier, SupplierArchiveReasonEnum $reason, ?string $note): Collection
    {
        $cancellationReason = __('Supplier :code was archived', ['code' => $supplier->code])
            .': '.SupplierArchiveReasonEnum::labels()[$reason->value]
            .($note ? '. '.$note : '');

        return $supplier->purchaseOrders()
            ->where('state', PurchaseOrderStateEnum::IN_PROCESS)
            ->get()
            ->map(fn (PurchaseOrder $purchaseOrder) => UpdatePurchaseOrderStateToCancelled::make()->handle(
                $purchaseOrder,
                $cancellationReason,
                UpdatePurchaseOrderStateToCancelled::SOURCE_SUPPLIER_ARCHIVED
            ));
    }

    public static function userName(?User $user): ?string
    {
        return $user ? ($user->contact_name ?: $user->username) : null;
    }

    /**
     * Writes an archive or unarchive in the supplier's History tab, with the names, as the queued approval of a
     * suggestion has no signed-in user.
     *
     * @param  array<string, string>  $values
     */
    public static function recordInHistory(Supplier $supplier, string $event, array $values): void
    {
        $supplier->auditEvent     = $event;
        $supplier->isCustomEvent  = true;
        $supplier->auditCustomOld = [];
        $supplier->auditCustomNew = $values;
        Event::dispatch(new AuditCustom($supplier));
        $supplier->isCustomEvent  = false;
        $supplier->auditCustomOld = $supplier->auditCustomNew = [];
    }

    /**
     * What the supplier page shows about the archive: null while the supplier is active. A supplier archived before
     * reasons were asked has only its date.
     *
     * @return array{reason: string|null, note: string|null, by: string|null, at: string|null}|null
     */
    public static function archivedSummary(Supplier $supplier): ?array
    {
        if ($supplier->status) {
            return null;
        }

        $archive = Arr::get($supplier->data ?? [], 'archive') ?? [];
        $reason  = SupplierArchiveReasonEnum::tryFrom((string) Arr::get($archive, 'reason'));

        return [
            'reason' => $reason ? SupplierArchiveReasonEnum::labels()[$reason->value] : null,
            'note'   => Arr::get($archive, 'note'),
            'by'     => Arr::get($archive, 'user_name'),
            'at'     => Arr::get($archive, 'at') ?? $supplier->archived_at?->toIso8601String(),
        ];
    }

    /**
     * Submitted or agreed orders block archiving; drafts do not, they are cancelled when the supplier is archived.
     *
     * @return Collection<int, string>
     */
    public function openPurchaseOrderReferences(Supplier $supplier): Collection
    {
        return $supplier->purchaseOrders()
            ->whereIn('state', PurchaseOrderStateEnum::open())
            ->pluck('reference');
    }

    /**
     * @return array<int, array{reference: string, state: string, organisation: string, is_draft: bool, route: array{name: string, parameters: array<int, string>}}>
     */
    public function openPurchaseOrders(Supplier $supplier): array
    {
        $stateLabels = PurchaseOrderStateEnum::labels();

        return $supplier->purchaseOrders()
            ->whereIn('state', PurchaseOrderStateEnum::live())
            ->with('organisation:id,slug,code')
            ->orderBy('reference')
            ->get(['id', 'slug', 'reference', 'state', 'organisation_id'])
            ->map(fn (PurchaseOrder $purchaseOrder) => [
                'reference'    => $purchaseOrder->reference,
                'state'        => $stateLabels[$purchaseOrder->state->value] ?? $purchaseOrder->state->value,
                'organisation' => $purchaseOrder->organisation->code,
                'is_draft'     => $purchaseOrder->state === PurchaseOrderStateEnum::IN_PROCESS,
                'route'        => [
                    'name'       => 'grp.org.procurement.purchase_orders.show',
                    'parameters' => [$purchaseOrder->organisation->slug, $purchaseOrder->slug],
                ],
            ])
            ->all();
    }

    /**
     * Group admins, the org admins of any organisation that buys from the supplier, and the org admins of
     * the agent the supplier works through.
     */
    public static function canArchive(User $user, Supplier $supplier): bool
    {
        if ($user->hasRole(RolesEnum::GROUP_ADMIN->value) || self::isAgentOrgAdmin($user, $supplier)) {
            return true;
        }

        return $supplier->orgSuppliers()->pluck('organisation_id')
            ->contains(fn (int $organisationId) => $user->authTo("org-admin.$organisationId"));
    }

    public static function isAgentOrgAdmin(User $user, Supplier $supplier): bool
    {
        $agentOrganisationId = $supplier->agent?->organisation_id;

        return $agentOrganisationId !== null && $user->authTo("org-admin.$agentOrganisationId");
    }

    public function authorize(ActionRequest $request): bool
    {
        return self::canArchive($request->user(), $request->route('supplier'));
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', Rule::enum(SupplierArchiveReasonEnum::class)],
            'note'   => ['required_if:reason,'.SupplierArchiveReasonEnum::OTHER->value, 'nullable', 'string', 'max:500'],
        ];
    }

    public function asController(Supplier $supplier, ActionRequest $request): Supplier
    {
        abort_unless($supplier->status, 422, __('The supplier is already archived'));

        return $this->handle(
            $supplier,
            SupplierArchiveReasonEnum::from($request->validated('reason')),
            $request->validated('note'),
            $request->user()
        );
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
