<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 18 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SupplyChain\SupplierSubmission;

use App\Actions\OrgAction;
use App\Actions\Procurement\WithAgentOrganisation;
use App\Actions\Traits\Authorisations\WithProcurementEditAuthorisation;
use App\Enums\SupplyChain\SupplierSubmission\SupplierSubmissionStateEnum;
use App\Enums\SupplyChain\SupplierSubmission\SupplierSubmissionTypeEnum;
use App\Models\Procurement\OrgSupplierProduct;
use App\Models\SupplyChain\SupplierShareLink;
use App\Models\SupplyChain\SupplierSubmission;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Lorisleiva\Actions\ActionRequest;

/**
 * The product can be made again (INI-644): the supplier withdraws its own "can't make any more" report from its page,
 * or agent staff withdraw the open report of a product their agent supplies. The report closes as not proceeding with
 * who withdrew it and when, its red note leaves the order lines and shopping lists, and the buyers are told.
 */
class WithdrawSupplierProductCannotMake extends OrgAction
{
    use WithAgentOrganisation;
    use WithProcurementEditAuthorisation;

    public function handle(SupplierSubmission $report, ?User $user, string $withdrawnByName): SupplierSubmission
    {
        $report = DB::transaction(function () use ($report, $user, $withdrawnByName) {
            $report = SupplierSubmission::lockForUpdate()->findOrFail($report->id);
            abort_unless($report->type === SupplierSubmissionTypeEnum::CANNOT_MAKE && in_array($report->state, SupplierSubmissionStateEnum::cannotMakeStillStands(), true), 404);

            $report = DecideSupplierSubmission::make()->handle($report, [
                'state'              => SupplierSubmissionStateEnum::NOT_PROCEEDING->value,
                'decided_by_user_id' => $user?->id,
            ]);
            $report->update([
                'decided_by_user_id' => $user?->id,
                'data'               => [...$report->data, 'withdrawn_at' => now()->toIso8601String(), 'withdrawn_by_name' => $withdrawnByName],
            ]);

            return $report;
        });

        NotifyPurchasingOfSupplierCannotMake::run($report, $user, withdrawn: true);

        return $report;
    }

    public function asController(Organisation $organisation, OrgSupplierProduct $orgSupplierProduct, ActionRequest $request): RedirectResponse
    {
        $this->initialisation($organisation, $request);
        abort_unless($this->organisationAgentSupplies($orgSupplierProduct), 404);
        $report = $orgSupplierProduct->supplierProduct->openCannotMakeReport ?? abort(404);
        $user   = $request->user();

        $this->handle($report, $user, $user->contact_name ?: $user->username);

        return Redirect::back();
    }

    /**
     * From the supplier's page: only a report the supplier sent itself.
     */
    public function inSupplierPortal(string $token, int $submission): RedirectResponse
    {
        $link = SupplierShareLink::findLiveByToken($token);
        abort_if($link->needsCode(), 403);
        $report = SupplierSubmission::where('supplier_id', $link->supplier_id)
            ->where('type', SupplierSubmissionTypeEnum::CANNOT_MAKE)
            ->whereNotNull('supplier_share_link_id')
            ->findOrFail($submission);

        $this->handle($report, null, $link->supplier->officialName());

        return back();
    }
}
