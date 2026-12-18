<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 26 Oct 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SupplyChain\SupplierSubmission;

use App\Actions\Helpers\Media\SaveModelAttachment;
use App\Actions\Procurement\OrgSupplierProducts\NotifyPurchasingOfSupplierProductAvailability;
use App\Actions\Procurement\PurchaseOrder\UI\GetPurchaseOrderCompliance;
use App\Actions\SupplyChain\SupplierPortalContact\SyncSupplierPortalContact;
use App\Actions\SupplyChain\SupplierShareLink\UI\GetSupplierPortalOrderPlan;
use App\Actions\SupplyChain\SupplierShareLink\UI\IndexSupplierPortalPurchaseOrders;
use App\Actions\SupplyChain\SupplierProduct\UpdateSupplierProduct;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Enums\SupplyChain\SupplierPortalContact\SupplierPortalContactDesignationEnum;
use App\Enums\SupplyChain\SupplierProduct\SupplierProductAvailabilityStatusEnum;
use App\Enums\SupplyChain\SupplierProduct\SupplierProductUnavailableReasonEnum;
use App\Enums\SupplyChain\SupplierSubmission\SupplierSubmissionStateEnum;
use App\Enums\SupplyChain\SupplierSubmission\SupplierSubmissionTypeEnum;
use App\Enums\Goods\TradeUnit\TradeAttachmentScopeEnum;
use App\Models\Procurement\PurchaseOrder;
use App\Models\SupplyChain\SupplierPortalContact;
use App\Models\SupplyChain\SupplierShareLink;
use App\Models\SupplyChain\SupplierSubmission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * A supplier sends something from its page. The supplier comes from the link, never from what it posts, so a
 * product or a submission of another supplier is not found. Files are kept on the submission only; nothing in aiku
 * changes until staff accept it, except a price change: its product goes on hold (no purchase order can be raised)
 * and its buyers are told, again each time the supplier edits it. A new product idea can be kept as a draft, a
 * submission we asked more about can be completed and sent again, and a price change edited until we decide.
 * Material planning sent from the Plan for next orders page keeps the plan of its product as it was when sent, and
 * tells the product's buyers each time it is sent with something new; it never approves any compliance.
 * A compliance document is always about one product; each time it is sent with something new the product's buyers,
 * the compliance team and the supplier's owner (when another contact sent it) are told.
 * "Can't make any more" changes nothing on the product: its buyers are told and procurement answers it (INI-644).
 */
class StoreSupplierPortalSubmission
{
    use AsAction;

    public const int MAX_FILES = 10;

    public const int MAX_FILE_KB = 15360;

    private SupplierShareLink $link;

    private SupplierSubmissionTypeEnum $type;

    private ?SupplierSubmission $submission = null;

    /**
     * @param  array<string, mixed>  $modelData
     */
    public function handle(SupplierShareLink $link, SupplierSubmissionTypeEnum $type, array $modelData, ?SupplierSubmission $submission = null): SupplierSubmission
    {
        $files   = Arr::pull($modelData, 'files', []);
        $isDraft = $type === SupplierSubmissionTypeEnum::PRODUCT_PROPOSAL && filter_var(Arr::pull($modelData, 'draft'), FILTER_VALIDATE_BOOLEAN);
        $state   = $isDraft ? SupplierSubmissionStateEnum::DRAFT : SupplierSubmissionStateEnum::RECEIVED;
        $before  = $submission ? Arr::except($submission->data ?? [], ['plan', 'escalated_for']) : null;

        if ($type === SupplierSubmissionTypeEnum::MATERIAL_PLANNING) {
            $modelData['plan'] = $this->planOf($link, (int) $modelData['supplier_product_id']);
        }
        if ($type === SupplierSubmissionTypeEnum::COMPLIANCE_DOCUMENT && Arr::get($modelData, 'purchase_order_id')) {
            $modelData['purchase_order_reference'] = PurchaseOrder::find($modelData['purchase_order_id'])?->reference;
        }

        $fields = [
            'supplier_product_id' => Arr::pull($modelData, 'supplier_product_id'),
            'expires_on'          => Arr::pull($modelData, 'expires_on'),
            'data'                => array_filter($modelData, fn ($value) => $value !== null && $value !== ''),
            'state'               => $state,
            'submitted_at'        => $isDraft ? null : now(),
        ];

        if ($submission) {
            $replacesData = in_array($type, [SupplierSubmissionTypeEnum::COMPANY_DETAILS, SupplierSubmissionTypeEnum::CONTACT], true);
            $submission->update([...$fields, 'data' => $replacesData ? $fields['data'] : [...$submission->data, ...$fields['data']]]);
        } else {
            $submission = SupplierSubmission::create([
                ...$fields,
                'group_id'                   => $link->group_id,
                'supplier_id'                => $link->supplier_id,
                'supplier_share_link_id'     => $link->id,
                'supplier_portal_contact_id' => $link->supplier_portal_contact_id,
                'type'                       => $type,
            ]);
        }

        $this->attachFiles($submission, $type, $files);

        if ($type === SupplierSubmissionTypeEnum::PRICE_CHANGE) {
            $this->holdForPriceChange($submission);
        }

        $isNews = $before === null || $files || Arr::except($submission->data ?? [], ['plan', 'escalated_for']) != $before;
        if ($type === SupplierSubmissionTypeEnum::MATERIAL_PLANNING && $isNews) {
            NotifyPurchasingOfSupplierPlanningNote::run($submission);
        }
        if ($type === SupplierSubmissionTypeEnum::COMPLIANCE_DOCUMENT && $isNews) {
            NotifyOfSupplierComplianceDocument::run($submission);
        }
        if ($type === SupplierSubmissionTypeEnum::CANNOT_MAKE && $isNews) {
            NotifyPurchasingOfSupplierCannotMake::run($submission, null);
        }

        return $submission;
    }

    /**
     * The documents a supplier sends for a product: the compliance documents kept on its trade unit, plus Other.
     *
     * @return array<string, string>
     */
    public static function complianceDocumentTypes(): array
    {
        $labels = TradeAttachmentScopeEnum::labels();

        return collect(GetPurchaseOrderCompliance::DOCUMENTS)
            ->push(TradeAttachmentScopeEnum::OTHER)
            ->mapWithKeys(fn (TradeAttachmentScopeEnum $scope) => [$scope->value => $labels[$scope->value]])
            ->all();
    }

    /**
     * @param  array<int, UploadedFile>  $files
     */
    public function attachFiles(SupplierSubmission $submission, SupplierSubmissionTypeEnum $type, array $files): void
    {
        foreach ($files as $file) {
            SaveModelAttachment::make()->action($submission, [
                'path'         => $file->getPathname(),
                'originalName' => $file->getClientOriginalName(),
                'extension'    => $file->guessExtension() ?? 'bin',
                'scope'        => $type === SupplierSubmissionTypeEnum::COMPLIANCE_DOCUMENT ? (string) Arr::get($submission->data, 'document_type', TradeAttachmentScopeEnum::OTHER->value) : $type->value,
                'caption'      => pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
            ]);
        }
    }

    /**
     * The product's line of the Plan for next orders when the note is sent, so buyers read the note against it.
     *
     * @return array<string, mixed>|null
     */
    private function planOf(SupplierShareLink $link, int $supplierProductId): ?array
    {
        $product = collect(GetSupplierPortalOrderPlan::make()->handle($link->supplier, withCompliance: false)['products'])->firstWhere('id', $supplierProductId);
        if (!$product) {
            return null;
        }

        return [
            'as_of' => now()->toDateString(),
            ...Arr::only($product, ['status', 'reason', 'order_from', 'order_to', 'arrive_from', 'arrive_to', 'units_low', 'units_high', 'cartons_low', 'cartons_high', 'reviewed_units', 'reviewed_from', 'reviewed_to']),
        ];
    }

    /**
     * A product already taken off for another reason keeps that reason; it only learns the new cost asked.
     */
    private function holdForPriceChange(SupplierSubmission $submission): void
    {
        $supplierProduct    = $submission->supplierProduct()->firstOrFail();
        $heldForOtherReason = $supplierProduct->availability_status === SupplierProductAvailabilityStatusEnum::UNAVAILABLE
            && $supplierProduct->unavailable_reason !== SupplierProductUnavailableReasonEnum::PRICE_CHANGE_PROPOSED;

        $supplierProduct = UpdateSupplierProduct::make()->action($supplierProduct, [
            'availability_new_cost' => $submission->data['proposed_price'],
            ...($heldForOtherReason ? [] : [
                'availability_status' => SupplierProductAvailabilityStatusEnum::UNAVAILABLE->value,
                'unavailable_reason'  => SupplierProductUnavailableReasonEnum::PRICE_CHANGE_PROPOSED->value,
                'availability_note'   => $submission->data['reason'] ?? null,
            ]),
        ], strict: false);

        NotifyPurchasingOfSupplierProductAvailability::run($supplierProduct, null);
    }

    public function submissionRules(): array
    {
        $isDraft  = $this->type === SupplierSubmissionTypeEnum::PRODUCT_PROPOSAL && filter_var(request()->input('draft'), FILTER_VALIDATE_BOOLEAN);
        $required = $isDraft ? 'nullable' : 'required';
        $product  = ['nullable', 'integer', Rule::exists('supplier_products', 'id')->where('supplier_id', $this->link->supplier_id)->whereNull('deleted_at')];
        $files    = fn (string $mimes, bool $needed) => [
            'files'   => [$needed && !$this->submission ? 'required' : 'nullable', 'array', 'max:'.self::MAX_FILES],
            'files.*' => ['file', 'mimes:'.$mimes, 'max:'.self::MAX_FILE_KB],
        ];
        $text     = fn (int $max = 255) => ['nullable', 'string', 'max:'.$max];

        $rules = match ($this->type) {
            SupplierSubmissionTypeEnum::COMPANY_DETAILS => [
                'phone'           => $text(64),
                'contact_website' => $text(),
                'address'         => $text(1000),
                'note'            => $text(2000),
            ],
            SupplierSubmissionTypeEnum::PHOTOS => [
                'supplier_product_id' => ['required', ...array_slice($product, 1)],
                'picture_kind'        => ['required', Rule::in(['product', 'detail', 'packaging', 'lifestyle'])],
                'note'                => $text(2000),
                ...$files('jpg,jpeg,png,webp', true),
            ],
            SupplierSubmissionTypeEnum::REFERRAL => [
                'company_name'         => ['required', 'string', 'max:255'],
                'country'              => ['required', 'string', 'max:100'],
                'contact_website'      => $text(),
                'contact_name'         => $text(),
                'email'                => ['required_without:phone', 'nullable', 'email:rfc', 'max:255'],
                'phone'                => ['required_without:email', 'nullable', 'string', 'max:64'],
                'products_of_interest' => $text(2000),
                'note'                 => $text(2000),
                'permission_confirmed' => ['accepted'],
            ],
            SupplierSubmissionTypeEnum::PRODUCT_PROPOSAL => [
                ...self::productProposalRules($required),
                'draft' => ['sometimes', 'boolean'],
                ...$files('jpg,jpeg,png,webp,pdf', false),
            ],
            SupplierSubmissionTypeEnum::COMPLIANCE_DOCUMENT => [
                'document_type'       => ['required', Rule::in(array_keys(self::complianceDocumentTypes()))],
                'supplier_product_id' => ['required', ...array_slice($product, 1)],
                'purchase_order_id'   => ['nullable', 'integer', function (string $attribute, mixed $value, \Closure $fail) {
                    $isOnOpenOrder = IndexSupplierPortalPurchaseOrders::make()->sent($this->link->supplier)
                        ->whereIn('purchase_orders.state', PurchaseOrderStateEnum::open())
                        ->where('purchase_orders.id', $value)
                        ->whereHas('purchaseOrderTransactions', fn ($query) => $query->where('supplier_product_id', request()->input('supplier_product_id')))
                        ->exists();
                    if (!$isOnOpenOrder) {
                        $fail(__('This product is not on that open order.'));
                    }
                }],
                'expires_on'          => ['nullable', 'date', 'after:today'],
                'note'                => $text(2000),
                ...$files('pdf,jpg,jpeg,png', true),
            ],
            SupplierSubmissionTypeEnum::PRICE_CHANGE => [
                'supplier_product_id' => $this->submission
                    ? ['required', Rule::in([$this->submission->supplier_product_id])]
                    : ['required', ...array_slice($product, 1), function (string $attribute, mixed $value, \Closure $fail) {
                        $hasOpenPriceChange = SupplierSubmission::where('supplier_id', $this->link->supplier_id)
                            ->where('type', SupplierSubmissionTypeEnum::PRICE_CHANGE)
                            ->where('supplier_product_id', $value)
                            ->whereIn('state', [SupplierSubmissionStateEnum::RECEIVED, SupplierSubmissionStateEnum::UNDER_REVIEW, SupplierSubmissionStateEnum::MORE_INFORMATION_REQUESTED])
                            ->exists();
                        if ($hasOpenPriceChange) {
                            $fail(__('You already proposed a price change for this product. Edit that one in the list below.'));
                        }
                    }],
                'proposed_price'      => ['required', 'numeric', 'min:0'],
                'moq'                 => ['nullable', 'integer', 'min:1'],
                'effective_from'      => ['nullable', 'date'],
                'effective_until'     => ['nullable', 'date', request()->filled('effective_from') ? 'after_or_equal:effective_from' : 'after_or_equal:today'],
                'reason'              => ['required', 'string', 'max:2000'],
            ],
            SupplierSubmissionTypeEnum::MATERIAL_PLANNING => [
                'supplier_product_id' => $this->submission ? ['required', Rule::in([$this->submission->supplier_product_id])] : ['required', ...array_slice($product, 1)],
                'material'            => ['required', 'string', 'max:255'],
                'reserve_by'          => ['nullable', 'date', 'after_or_equal:today'],
                'note'                => $text(2000),
                ...$files('pdf,jpg,jpeg,png', false),
            ],
            SupplierSubmissionTypeEnum::CONTACT => [
                'designation' => ['required', Rule::enum(SupplierPortalContactDesignationEnum::class)],
                'name'        => ['required', 'string', 'max:255'],
                'email'       => ['required', 'email:rfc', 'max:255', SyncSupplierPortalContact::notUsedByAnotherSupplierRule($this->link->supplier), $this->notAlreadyOurContactRule()],
                'mobile'      => $text(64),
                'whatsapp'    => $text(64),
                'wechat'      => $text(64),
                'note'        => $text(2000),
            ],
            SupplierSubmissionTypeEnum::TERMS_CHANGE => [
                'requested_change' => ['required', 'string', 'max:2000'],
            ],
            SupplierSubmissionTypeEnum::CANNOT_MAKE => [
                'supplier_product_id' => $this->submission
                    ? ['required', Rule::in([$this->submission->supplier_product_id])]
                    : ['bail', 'required', ...array_slice($product, 1), function (string $attribute, mixed $value, \Closure $fail) {
                        if (ReportSupplierProductCannotMake::alreadyReported((int) $value)) {
                            $fail(__('We already have a report that this product can no longer be made.'));
                        }
                    }],
                ...ReportSupplierProductCannotMake::reportRules(),
                ...$files('pdf,jpg,jpeg,png', false),
            ],
        };

        if ($this->type === SupplierSubmissionTypeEnum::COMPANY_DETAILS) {
            $rules['phone'][] = 'required_without_all:contact_website,address';
        }

        return $rules;
    }

    /**
     * @return array<string, list<string>>
     */
    public static function productProposalRules(string $required = 'required'): array
    {
        return [
            'name'           => ['required', 'string', 'max:255'],
            'description'    => [$required, 'string', 'max:5000'],
            'proposed_price' => [$required, 'numeric', 'min:0'],
            'currency'       => [$required, 'string', 'size:3'],
            'unit_basis'     => [$required, 'string', 'max:255'],
            'moq'            => ['nullable', 'string', 'max:255'],
            'lead_time_days' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'materials'      => ['nullable', 'string', 'max:2000'],
            'dimensions'     => ['nullable', 'string', 'max:255'],
            'packaging'      => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * An email the supplier already has, even one we stopped, is changed by staff only: adding it again would rename
     * that contact or let a stopped one sign in again.
     */
    private function notAlreadyOurContactRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            $email = mb_strtolower(trim((string) $value));
            if (in_array($email, SyncSupplierPortalContact::emails($this->link->supplier), true)
                || SupplierPortalContact::where('supplier_id', $this->link->supplier_id)->where('email', $email)->exists()) {
                $fail(__('We already have this email. To change it, ask your contact at :group.', ['group' => $this->link->group->name]));
            }
        };
    }

    /**
     * @return array<string, string>
     */
    public function submissionMessages(): array
    {
        return ['phone.required_without_all' => __('Change at least the phone, the website or the address.')];
    }

    public function asController(string $token, string $type, Request $request): RedirectResponse|JsonResponse
    {
        $this->link = SupplierShareLink::findLiveByToken($token);
        $this->type = SupplierSubmissionTypeEnum::tryFrom($type) ?? abort(404);
        abort_if($this->link->needsCode(), 403);

        $submission = $this->handle($this->link, $this->type, Validator::make($request->all(), $this->submissionRules(), $this->submissionMessages())->validate());

        if ($request->expectsJson() && !$request->header('X-Inertia')) {
            return response()->json(['id' => $submission->id, 'state' => $submission->state->value]);
        }

        return back()->with('submitted', $this->type->value);
    }

    /**
     * Completes a draft, or a submission we asked more about, and sends it again.
     */
    public function inSubmission(string $token, int $submission, Request $request): RedirectResponse
    {
        $this->link       = SupplierShareLink::findLiveByToken($token);
        $this->submission = SupplierSubmission::where('supplier_id', $this->link->supplier_id)->whereNotNull('supplier_share_link_id')->findOrFail($submission);
        $this->type       = $this->submission->type;
        abort_if($this->link->needsCode() || !$this->submission->state->isEditableBySupplier($this->type), 403);

        $this->handle($this->link, $this->type, Validator::make($request->all(), $this->submissionRules(), $this->submissionMessages())->validate(), $this->submission);

        return back()->with('submitted', $this->type->value);
    }
}
