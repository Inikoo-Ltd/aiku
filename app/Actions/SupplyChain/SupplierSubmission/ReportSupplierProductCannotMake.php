<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 17 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SupplyChain\SupplierSubmission;

use App\Actions\OrgAction;
use App\Actions\Procurement\WithAgentOrganisation;
use App\Actions\Traits\Authorisations\WithProcurementEditAuthorisation;
use App\Enums\SupplyChain\SupplierSubmission\SupplierCannotMakeReasonEnum;
use App\Enums\SupplyChain\SupplierSubmission\SupplierSubmissionStateEnum;
use App\Enums\SupplyChain\SupplierSubmission\SupplierSubmissionTypeEnum;
use App\Models\Procurement\OrgSupplierProduct;
use App\Models\SupplyChain\SupplierProduct;
use App\Models\SupplyChain\SupplierSubmission;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

/**
 * The agent reports that the supplier can no longer make a product (INI-644). It is news about the supplier, not a
 * decision about the product: nothing changes on it, the buyers of every organisation that buys it are told, and
 * procurement answers the report in the supplier submissions inbox. The supplier sends the same report from its page
 * through StoreSupplierPortalSubmission.
 */
class ReportSupplierProductCannotMake extends OrgAction
{
    use WithAgentOrganisation;
    use WithProcurementEditAuthorisation;

    private OrgSupplierProduct $orgSupplierProduct;

    /**
     * @param  array{cannot_make_reason: string, note?: string|null, files?: array<int, UploadedFile>|null}  $modelData
     */
    public function handle(SupplierProduct $supplierProduct, array $modelData, User $user): SupplierSubmission
    {
        $submission = SupplierSubmission::create([
            'group_id'            => $supplierProduct->group_id,
            'supplier_id'         => $supplierProduct->supplier_id,
            'supplier_product_id' => $supplierProduct->id,
            'type'                => SupplierSubmissionTypeEnum::CANNOT_MAKE,
            'state'               => SupplierSubmissionStateEnum::RECEIVED,
            'submitted_at'        => now(),
            'data'                => array_filter([
                'cannot_make_reason'  => $modelData['cannot_make_reason'],
                'note'                => $modelData['note'] ?? null,
                'reported_by_user_id' => $user->id,
                'reported_by_name'    => $user->contact_name ?: $user->username,
            ], fn ($value) => $value !== null && $value !== ''),
        ]);

        StoreSupplierPortalSubmission::make()->attachFiles($submission, SupplierSubmissionTypeEnum::CANNOT_MAKE, $modelData['files'] ?? []);

        NotifyPurchasingOfSupplierCannotMake::run($submission, $user);

        return $submission;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function reportRules(): array
    {
        return [
            'cannot_make_reason' => ['required', Rule::enum(SupplierCannotMakeReasonEnum::class)],
            'note'               => ['nullable', 'required_if:cannot_make_reason,'.SupplierCannotMakeReasonEnum::OTHER->value, 'string', 'max:2000'],
            'files'              => ['nullable', 'array', 'max:'.StoreSupplierPortalSubmission::MAX_FILES],
            'files.*'            => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:'.StoreSupplierPortalSubmission::MAX_FILE_KB],
        ];
    }

    public static function alreadyReported(int $supplierProductId): ?SupplierSubmission
    {
        return SupplierProduct::find($supplierProductId)?->openCannotMakeReport;
    }

    public function prepareForValidation(): void
    {
        abort_unless($this->organisationAgentSupplies($this->orgSupplierProduct), 404);
    }

    public function rules(): array
    {
        return self::reportRules();
    }

    public function afterValidator(Validator $validator): void
    {
        $report = self::alreadyReported($this->orgSupplierProduct->supplier_product_id);
        if ($report) {
            $validator->errors()->add('cannot_make_reason', __('Already reported on :date', ['date' => $report->submitted_at?->toDateString()]));
        }
    }

    public function asController(Organisation $organisation, OrgSupplierProduct $orgSupplierProduct, ActionRequest $request): RedirectResponse
    {
        $this->orgSupplierProduct = $orgSupplierProduct;
        $this->initialisation($organisation, $request);

        $this->handle($orgSupplierProduct->supplierProduct, $this->validatedData, $request->user());

        return Redirect::back();
    }
}
