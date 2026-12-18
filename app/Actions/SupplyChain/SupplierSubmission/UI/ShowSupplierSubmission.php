<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 26 Oct 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SupplyChain\SupplierSubmission\UI;

use App\Actions\UI\Grp\GetFirstLoadProps;
use App\Actions\OrgAction;
use App\Actions\SupplyChain\SupplierSubmission\ApplySupplierSubmission;
use App\Actions\SupplyChain\SupplierSubmission\DecideSupplierSubmission;
use App\Actions\Traits\Authorisations\WithSupplyChainAuthorisation;
use App\Actions\Traits\UI\WithBucketNavigation;
use App\Enums\Goods\TradeUnit\TradeAttachmentScopeEnum;
use App\Enums\SupplyChain\SupplierPortalContact\SupplierPortalContactDesignationEnum;
use App\Enums\SupplyChain\SupplierSubmission\SupplierCannotMakeReasonEnum;
use App\Enums\SupplyChain\SupplierSubmission\SupplierSubmissionStateEnum;
use App\Enums\SupplyChain\SupplierSubmission\SupplierSubmissionTypeEnum;
use App\Models\CRM\Customer;
use App\Models\CRM\Prospect;
use App\Models\Goods\TradeUnit;
use App\Models\Helpers\Media;
use App\Models\SupplyChain\SupplierSubmission;
use App\Models\SysAdmin\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowSupplierSubmission extends OrgAction
{
    use WithBucketNavigation;
    use WithSupplyChainAuthorisation {
        authorize as supplyChainAuthorize;
    }

    private ?SupplierSubmission $supplierSubmission = null;

    private bool $canViewList = false;

    public function authorize(ActionRequest $request): bool
    {
        $canView = $this->canViewList = $this->supplyChainAuthorize($request);
        if ($this->asAction || !$this->supplierSubmission) {
            return $canView;
        }

        $this->canEdit = DecideSupplierSubmission::canDecide($request->user(), $this->supplierSubmission);

        return $canView || $this->canEdit;
    }

    public static function summary(SupplierSubmission $submission, ?string $productCode = null): string
    {
        $data = $submission->data ?? [];

        return match ($submission->type) {
            SupplierSubmissionTypeEnum::COMPANY_DETAILS => implode(', ', array_keys(Arr::except($data, ['note']))),
            SupplierSubmissionTypeEnum::PHOTOS => trim(($productCode ?? '').' '.Arr::get($data, 'picture_kind', '')),
            SupplierSubmissionTypeEnum::REFERRAL => trim(Arr::get($data, 'company_name', '').' · '.Arr::get($data, 'country', ''), ' ·'),
            SupplierSubmissionTypeEnum::PRODUCT_PROPOSAL => (string) Arr::get($data, 'name', ''),
            SupplierSubmissionTypeEnum::COMPLIANCE_DOCUMENT => trim(implode(' · ', array_filter([
                $productCode,
                TradeAttachmentScopeEnum::labels()[Arr::get($data, 'document_type', '')] ?? Arr::get($data, 'document_type'),
                $submission->expires_on ? __('expires :date', ['date' => $submission->expires_on->toDateString()]) : null,
            ]))),
            SupplierSubmissionTypeEnum::PRICE_CHANGE => trim(($productCode ?? '').' → '.Arr::get($data, 'proposed_price', '')),
            SupplierSubmissionTypeEnum::CONTACT => trim(Arr::get($data, 'name', '').' · '.Arr::get($data, 'email', ''), ' ·'),
            SupplierSubmissionTypeEnum::MATERIAL_PLANNING => trim(($productCode ?? '').' · '.Arr::get($data, 'material', ''), ' ·'),
            SupplierSubmissionTypeEnum::TERMS_CHANGE => Str::limit((string) Arr::get($data, 'requested_change', ''), 80),
            SupplierSubmissionTypeEnum::CANNOT_MAKE => trim(($productCode ?? '').' · '.(SupplierCannotMakeReasonEnum::labels()[Arr::get($data, 'cannot_make_reason', '')] ?? ''), ' ·'),
        };
    }

    public function handle(SupplierSubmission $supplierSubmission): SupplierSubmission
    {
        return $supplierSubmission->load(['supplier.currency', 'supplierProduct', 'portalContact', 'decidedBy', 'attachments']);
    }

    public function asController(SupplierSubmission $supplierSubmission, ActionRequest $request): SupplierSubmission
    {
        $this->supplierSubmission = $supplierSubmission;
        $this->initialisationFromGroup($supplierSubmission->group, $request);

        return $this->handle($supplierSubmission);
    }

    /**
     * For a referral, the prospects and customers that already have its email or phone, so staff do not add it twice.
     *
     * @return array<int, array{kind: string, name: string|null, email: string|null}>
     */
    private function duplicates(SupplierSubmission $submission): array
    {
        if ($submission->type !== SupplierSubmissionTypeEnum::REFERRAL) {
            return [];
        }

        $email = Arr::get($submission->data, 'email');
        $phone = Arr::get($submission->data, 'phone');
        $match = fn ($query) => $query->where('group_id', $submission->group_id)
            ->where(fn ($query) => $query->when($email, fn ($q) => $q->orWhere('email', $email))->when($phone, fn ($q) => $q->orWhere('phone', $phone)));

        return collect()
            ->merge(Prospect::query()->tap($match)->limit(5)->get(['company_name', 'contact_name', 'email'])->map(fn ($row) => ['kind' => __('Prospect'), 'name' => $row->company_name ?? $row->contact_name, 'email' => $row->email]))
            ->merge(Customer::query()->tap($match)->limit(5)->get(['name', 'email'])->map(fn ($row) => ['kind' => __('Customer'), 'name' => $row->name, 'email' => $row->email]))
            ->values()
            ->all();
    }

    /**
     * Where an accepted compliance document went: the attachments of each trade unit it was put on.
     *
     * @return array<int, array{label: string, url: string}>
     */
    /**
     * The supplier's own file name already carries its extension; one stored without it gets the extension added.
     */
    public static function fileName(Media $media): string
    {
        $extension = pathinfo($media->file_name, PATHINFO_EXTENSION);

        return !$extension || str_ends_with(strtolower($media->name), '.'.strtolower($extension)) ? $media->name : $media->name.'.'.$extension;
    }

    private function appliedTo(SupplierSubmission $submission): array
    {
        $tradeUnitIds = Arr::get($submission->applied ?? [], 'trade_unit_ids', []);
        if ($submission->type !== SupplierSubmissionTypeEnum::COMPLIANCE_DOCUMENT || !$tradeUnitIds) {
            return [];
        }

        return TradeUnit::whereIn('id', $tradeUnitIds)->orderBy('code')->get(['id', 'code', 'slug'])
            ->map(fn (TradeUnit $tradeUnit) => [
                'label' => $tradeUnit->code,
                'url'   => route('grp.trade_units.units.show', [$tradeUnit->slug, 'tab' => 'attachments']),
            ])
            ->all();
    }

    /**
     * Every change of state staff made, with who, when and, for an override, why. Internal: the supplier never sees it.
     *
     * @return array<int, array{from: string, to: string, by: string|null, at: string, reason: string|null, override: bool}>
     */
    private function history(SupplierSubmission $submission): array
    {
        $entries = collect(Arr::get($submission->data ?? [], DecideSupplierSubmission::HISTORY_KEY, []));
        if ($entries->isEmpty()) {
            return [];
        }

        $states = SupplierSubmissionStateEnum::labels();
        $users  = User::whereIn('id', $entries->pluck('user_id')->filter()->unique())->get()->keyBy('id');

        return $entries->map(fn (array $entry) => [
            'from'     => $states[$entry['from']] ?? $entry['from'],
            'to'       => $states[$entry['to']] ?? $entry['to'],
            'by'       => ($user = $users->get(Arr::get($entry, 'user_id'))) ? ($user->contact_name ?: $user->username) : null,
            'at'       => $entry['at'],
            'reason'   => Arr::get($entry, 'reason'),
            'override' => (bool) Arr::get($entry, 'override', false),
        ])->reverse()->values()->all();
    }

    /**
     * The submission before or after this one in the list it was opened from, with the same filters, search and sort.
     * A submission decided since then has left a list filtered by state, but the next one is still found from it.
     * Sorting by state is left out: deciding moves the submission in that order, so it walks the most recently sent first.
     *
     * @return array{label: string, route: array{name: string, parameters: array<string, int>}}|null
     */
    private function getNavigation(SupplierSubmission $submission, ActionRequest $request, bool $forward): ?array
    {
        if (!$this->canViewList) {
            return null;
        }

        $query = SupplierSubmission::query()
            ->join('suppliers', 'suppliers.id', 'supplier_submissions.supplier_id')
            ->leftJoin('supplier_products', 'supplier_products.id', 'supplier_submissions.supplier_product_id')
            ->where('supplier_submissions.group_id', $submission->group_id)
            ->where('supplier_submissions.state', '!=', SupplierSubmissionStateEnum::DRAFT->value);

        foreach (['state', 'type'] as $column) {
            $elements = $request->input("elements.$column");
            if (is_string($elements) && $elements !== '') {
                $query->whereIn("supplier_submissions.$column", explode(',', $elements));
            }
        }

        $search = $request->input('bucket_search');
        if (is_string($search) && $search !== '') {
            IndexSupplierSubmissions::search($query, $search);
        }

        $sort      = $request->input('bucket_sort');
        $neighbour = $this->getBucketNeighbour(
            query: $query,
            model: $submission,
            sort: is_string($sort) ? $sort : null,
            sortColumns: [
                'submitted_at'          => 'supplier_submissions.submitted_at',
                'supplier_code'         => 'suppliers.code',
                'supplier_product_code' => ['(supplier_products.code is null)::int', "coalesce(supplier_products.code, '')"],
                'type'                  => 'supplier_submissions.type',
            ],
            defaultSort: ['supplier_submissions.submitted_at', true],
            forward: $forward,
            sortValues: [
                'suppliers.code'         => $submission->supplier->code,
                '(supplier_products.code is null)::int' => $submission->supplierProduct?->code === null ? 1 : 0,
                "coalesce(supplier_products.code, '')" => $submission->supplierProduct?->code ?? '',
            ],
        );

        return $neighbour ? [
            'label' => '#'.$neighbour->id,
            'route' => [
                'name'       => 'grp.supply-chain.supplier_submissions.show',
                'parameters' => ['supplierSubmission' => $neighbour->id],
            ],
        ] : null;
    }

    public function htmlResponse(SupplierSubmission $supplierSubmission, ActionRequest $request): Response
    {
        $supplier = $supplierSubmission->supplier;
        $current  = $supplierSubmission->type === SupplierSubmissionTypeEnum::COMPANY_DETAILS
            ? [...collect(ApplySupplierSubmission::COMPANY_FIELDS)->mapWithKeys(fn (string $field) => [$field => $supplier->{$field}])->all(), 'address' => $supplier->address?->formatted_address]
            : [];

        return Inertia::render('SupplyChain/SupplierSubmission', [
            'supplier_submissions_received_count' => GetFirstLoadProps::make()->supplierSubmissionsReceivedCount($request->user()),
            'breadcrumbs' => array_merge(IndexSupplierSubmissions::make()->getBreadcrumbs(), [[
                'type'   => 'simple',
                'simple' => ['label' => '#'.$supplierSubmission->id],
            ]]),
            'navigation'  => [
                'previous' => $this->getNavigation($supplierSubmission, $request, forward: false),
                'next'     => $this->getNavigation($supplierSubmission, $request, forward: true),
            ],
            'title'       => __('Supplier submission'),
            'pageHead'    => [
                'title' => SupplierSubmissionTypeEnum::labels()[$supplierSubmission->type->value].' · '.$supplier->code,
                'model' => __('Supplier submission'),
                'icon'  => ['icon' => ['fal', 'fa-inbox-in'], 'title' => __('Supplier submission')],
            ],
            'submission'  => [
                'id'           => $supplierSubmission->id,
                'type'         => $supplierSubmission->type->value,
                'type_label'   => SupplierSubmissionTypeEnum::labels()[$supplierSubmission->type->value],
                'state'        => $supplierSubmission->state->value,
                'state_label'  => SupplierSubmissionStateEnum::labels()[$supplierSubmission->state->value],
                'data'         => match ($supplierSubmission->type) {
                    SupplierSubmissionTypeEnum::COMPLIANCE_DOCUMENT => [...Arr::except($supplierSubmission->data, [DecideSupplierSubmission::HISTORY_KEY]), 'document_type' => TradeAttachmentScopeEnum::labels()[Arr::get($supplierSubmission->data, 'document_type', '')] ?? Arr::get($supplierSubmission->data, 'document_type')],
                    SupplierSubmissionTypeEnum::CANNOT_MAKE         => [...Arr::except($supplierSubmission->data ?? [], [DecideSupplierSubmission::HISTORY_KEY, 'reported_by_user_id']), 'cannot_make_reason' => SupplierCannotMakeReasonEnum::labels()[Arr::get($supplierSubmission->data, 'cannot_make_reason', '')] ?? null],
                    default                                         => Arr::except($supplierSubmission->data ?? [], [DecideSupplierSubmission::HISTORY_KEY]),
                },
                'current'      => $current,
                'feedback'     => $supplierSubmission->feedback,
                'expires_on'   => $supplierSubmission->expires_on?->toDateString(),
                'submitted_at' => $supplierSubmission->submitted_at,
                'decided_at'   => $supplierSubmission->decided_at,
                'decided_by'   => $supplierSubmission->decidedBy?->contact_name,
                'applied'      => $supplierSubmission->applied,
                'applied_at'   => $supplierSubmission->applied_at,
                'applied_to'   => $this->appliedTo($supplierSubmission),
                'history'      => $this->history($supplierSubmission),
                'sent_by'      => $supplierSubmission->portalContact?->email,
                'supplier'     => ['code' => $supplier->code, 'name' => $supplier->full_name, 'url' => route('grp.majordomo.redirect_supplier', [$supplier->id])],
                'product'      => $supplierSubmission->supplierProduct ? ['code' => $supplierSubmission->supplierProduct->code, 'name' => $supplierSubmission->supplierProduct->name, 'cost' => $supplierSubmission->supplierProduct->cost, 'currency' => $supplier->currency?->code] : null,
                'files'        => $supplierSubmission->attachments->map(fn (Media $media) => [
                    'name'  => self::fileName($media),
                    'url'   => route('grp.media.download', $media->ulid),
                    'image' => str_starts_with((string) $media->mime_type, 'image/'),
                ])->values()->all(),
                'duplicates'   => $this->duplicates($supplierSubmission),
            ],
            'decide'      => [
                'can'            => $this->canEdit && $supplierSubmission->state !== SupplierSubmissionStateEnum::DRAFT,
                'is_final'       => $supplierSubmission->type === SupplierSubmissionTypeEnum::COMPLIANCE_DOCUMENT && in_array($supplierSubmission->state, DecideSupplierSubmission::FINAL_STATES, true),
                'can_override'   => DecideSupplierSubmission::canOverride($request->user()),
                'route'          => ['name' => 'grp.models.supplier_submission.decide', 'parameters' => ['supplierSubmission' => $supplierSubmission->id]],
                'states'         => collect(SupplierSubmissionStateEnum::labels())->except([SupplierSubmissionStateEnum::DRAFT->value, SupplierSubmissionStateEnum::RECEIVED->value])
                    ->merge($supplierSubmission->type === SupplierSubmissionTypeEnum::CANNOT_MAKE ? [
                        SupplierSubmissionStateEnum::ACCEPTED->value       => __('Noted, finding another supplier'),
                        SupplierSubmissionStateEnum::NOT_PROCEEDING->value => __('Not right'),
                    ] : [])
                    ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values()->all(),
                'discontinue_url' => $supplierSubmission->type === SupplierSubmissionTypeEnum::CANNOT_MAKE && $supplierSubmission->supplier_product_id
                    ? route('grp.majordomo.redirect_supplier_product', [$supplierSubmission->supplier_product_id])
                    : null,
                'applies'        => in_array($supplierSubmission->type, [SupplierSubmissionTypeEnum::COMPANY_DETAILS, SupplierSubmissionTypeEnum::PHOTOS, SupplierSubmissionTypeEnum::REFERRAL, SupplierSubmissionTypeEnum::COMPLIANCE_DOCUMENT, SupplierSubmissionTypeEnum::PRICE_CHANGE, SupplierSubmissionTypeEnum::CONTACT], true),
                'shops'          => $supplierSubmission->type === SupplierSubmissionTypeEnum::REFERRAL ? DecideSupplierSubmission::shopOptions($supplierSubmission->group_id) : [],
                'company_fields' => ApplySupplierSubmission::COMPANY_FIELDS,
                'designations'   => SupplierPortalContactDesignationEnum::labels(),
            ],
        ]);
    }
}
