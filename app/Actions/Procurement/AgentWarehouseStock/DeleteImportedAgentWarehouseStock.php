<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-11-30 10:47
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\Procurement\AgentWarehouseStock;

use App\Actions\OrgAction;
use App\Actions\Procurement\PurchaseOrder\RecordPurchaseOrderHandedOverWhenReady;
use App\Enums\Procurement\AgentWarehouseStock\AgentWarehouseStockStateEnum;
use App\Models\Helpers\Audit;
use App\Models\Procurement\AgentWarehouseStock;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * The agent deletes a line imported into its warehouse whose goods were entered again through a goods receipt. The
 * goods receipt is the record that holds (INI-204) and is never touched. Only a received import not linked to a
 * purchase order line can go, and only while a goods receipt of the same product code exists, as an import without one
 * may be the only record of real stock. The table has no soft deletes, so the whole row is kept in the audit, written
 * in the same transaction, with who deleted it, why and the goods receipts it was compared with.
 */
class DeleteImportedAgentWarehouseStock extends OrgAction
{
    private const float QUANTITY_TOLERANCE = 0.0001;

    /**
     * @param  array{quantity: float|string, reason: string}  $modelData
     */
    public function handle(AgentWarehouseStock $agentWarehouseStock, array $modelData, ?User $user = null): void
    {
        $purchaseOrderId = DB::transaction(function () use ($agentWarehouseStock, $modelData, $user) {
            $stock = AgentWarehouseStock::whereKey($agentWarehouseStock->id)->lockForUpdate()->firstOrFail();
            $code  = $stock->supplierProduct?->code;

            if (!$stock->isUnlinkedImport()) {
                throw ValidationException::withMessages(['delete' => __(':code is not an imported line without a purchase order line, it can not be deleted', ['code' => $code])]);
            }

            if ($stock->state !== AgentWarehouseStockStateEnum::RECEIVED) {
                throw ValidationException::withMessages(['delete' => __(':code is packed: unpack it first', ['code' => $code])]);
            }

            if (abs((float) $stock->quantity - (float) $modelData['quantity']) > self::QUANTITY_TOLERANCE) {
                throw ValidationException::withMessages(['delete' => __('The units of :code changed, reload the page and check them again', ['code' => $code])]);
            }

            $goodsReceipts = GetGoodsReceiptsOfImportedAgentWarehouseStocks::run([$stock->id], true)->get($stock->id, []);
            if ($goodsReceipts === []) {
                throw ValidationException::withMessages(['delete' => __(':code has no goods receipt, this line may be the only record of these goods', ['code' => $code])]);
            }

            Audit::create([
                'group_id'        => $stock->group_id,
                'organisation_id' => $stock->organisation_id,
                'user_type'       => $user?->getMorphClass(),
                'user_id'         => $user?->id,
                'auditable_type'  => $stock->getMorphClass(),
                'auditable_id'    => $stock->id,
                'event'           => 'deleted',
                'old_values'      => $stock->getRawOriginal(),
                'new_values'      => [
                    'reason'         => $modelData['reason'],
                    'goods_receipts' => $goodsReceipts,
                ],
            ]);

            $stock->delete();

            return $stock->purchase_order_id;
        });

        RecordPurchaseOrderHandedOverWhenReady::make()->forPurchaseOrderIds([$purchaseOrderId]);
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $request->user()->authTo("procurement.{$this->organisation->id}.edit");
    }

    public function rules(): array
    {
        return [
            'quantity'         => ['required', 'numeric', 'gt:0'],
            'reason'           => ['required', 'string', 'max:500'],
            'is_stock_counted' => ['accepted'],
        ];
    }

    public function asController(Organisation $organisation, AgentWarehouseStock $agentWarehouseStock, ActionRequest $request): void
    {
        abort_unless($organisation->agent && $agentWarehouseStock->agent_id === $organisation->agent->id, 404);
        $this->initialisation($organisation, $request);

        $this->handle($agentWarehouseStock, $this->validatedData, $request->user());
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }
}
