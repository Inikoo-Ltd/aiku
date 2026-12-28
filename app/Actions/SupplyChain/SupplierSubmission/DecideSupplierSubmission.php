<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 26 Oct 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SupplyChain\SupplierSubmission;

use App\Actions\OrgAction;
use App\Actions\Procurement\PurchaseOrderTransaction\RepriceOpenPurchaseOrderTransactions;
use App\Enums\SupplyChain\SupplierSubmission\SupplierSubmissionStateEnum;
use App\Enums\SysAdmin\Organisation\OrganisationTypeEnum;
use App\Enums\SupplyChain\SupplierSubmission\SupplierSubmissionTypeEnum;
use App\Models\Catalogue\Shop;
use App\Models\SupplyChain\SupplierSubmission;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

/**
 * Staff move a submission along (under review, more information requested, accepted, not proceeding) with the
 * feedback the supplier reads on its page. Accepting applies it in aiku where it can be: the company details on the
 * supplier, pictures on the supplier product, a referral as a prospect of the shop chosen here, a compliance
 * document on the trade unit of its product, a price change as the product cost. A new product idea is never applied by itself. Not
 * proceeding with a price change lifts the hold it put on the product, at the cost it had. A compliance document is
 * also decided by the compliance team or a buyer of its product (canReviewComplianceDocument), and a "can't make any
 * more" report by a buyer of its product too; accepting it only notes it, nothing is applied (INI-644). An accepted price change
 * can also reprice the lines of its product on draft and submitted orders (update_open_purchase_orders).
 */
class DecideSupplierSubmission extends OrgAction
{
    private SupplierSubmission $supplierSubmission;

    public const array FINAL_STATES = [SupplierSubmissionStateEnum::ACCEPTED, SupplierSubmissionStateEnum::NOT_PROCEEDING];

    /**
     * @param  array{state: string, feedback?: string|null, shop_id?: int|null, fields?: array<int, string>|null, decided_by_user_id?: int|null, override_reason?: string|null, update_open_purchase_orders?: bool}  $modelData
     */
    public function handle(SupplierSubmission $supplierSubmission, array $modelData): SupplierSubmission
    {
        $state = SupplierSubmissionStateEnum::from($modelData['state']);

        return DB::transaction(function () use ($supplierSubmission, $modelData, $state) {
            $previousState     = $supplierSubmission->state;
            $previousDeciderId = $supplierSubmission->decided_by_user_id;
            $isOverride        = self::isOverride($supplierSubmission, $state);

            if ($supplierSubmission->type === SupplierSubmissionTypeEnum::COMPLIANCE_DOCUMENT && $state !== SupplierSubmissionStateEnum::ACCEPTED && $supplierSubmission->applied_at) {
                ApplySupplierSubmission::make()->undoComplianceDocument($supplierSubmission);
                $supplierSubmission->update(['applied' => null, 'applied_at' => null]);
            }

            $applied = null;
            if ($state === SupplierSubmissionStateEnum::ACCEPTED && !$supplierSubmission->applied_at) {
                $applied = ApplySupplierSubmission::run($supplierSubmission, Arr::only($modelData, ['shop_id', 'fields', 'decided_by_user_id']));

                if ($supplierSubmission->type === SupplierSubmissionTypeEnum::PRICE_CHANGE && Arr::get($modelData, 'update_open_purchase_orders')) {
                    $decidedBy = Arr::get($modelData, 'decided_by_user_id') ? User::find($modelData['decided_by_user_id']) : null;
                    $repriced  = RepriceOpenPurchaseOrderTransactions::run($supplierSubmission->supplierProduct, (float) $applied['cost'], $decidedBy);

                    $applied['repriced_purchase_order_transaction_ids'] = $repriced->pluck('id')->all();
                }
            }
            if ($state === SupplierSubmissionStateEnum::NOT_PROCEEDING && $supplierSubmission->type === SupplierSubmissionTypeEnum::PRICE_CHANGE && $supplierSubmission->supplierProduct) {
                ApplySupplierSubmission::make()->liftPriceChangeHold($supplierSubmission->supplierProduct);
            }

            $data     = $supplierSubmission->data ?? [];
            $feedback = Arr::get($modelData, 'feedback');
            if (filled($feedback) && $feedback !== $supplierSubmission->feedback) {
                $data['replied_at'] = now()->toIso8601String();
            }
            if ($previousState !== $state) {
                $data[self::HISTORY_KEY][] = array_filter([
                    'from'     => $previousState->value,
                    'to'       => $state->value,
                    'user_id'  => Arr::get($modelData, 'decided_by_user_id'),
                    'at'       => now()->toIso8601String(),
                    'reason'   => $isOverride ? Arr::get($modelData, 'override_reason') : null,
                    'override' => $isOverride ?: null,
                ], fn ($value) => $value !== null);
            }

            $supplierSubmission->update(array_filter([
                'state'              => $state,
                'feedback'           => Arr::get($modelData, 'feedback'),
                'decided_by_user_id' => Arr::get($modelData, 'decided_by_user_id'),
                'decided_at'         => now(),
                'applied'            => $applied,
                'applied_at'         => $applied !== null ? now() : null,
                'data'               => $data,
            ], fn ($value) => $value !== null));

            if ($isOverride && $previousDeciderId && $previousDeciderId !== Arr::get($modelData, 'decided_by_user_id')) {
                NotifyOfSupplierComplianceDocument::make()->tellOverriddenDecider($supplierSubmission, $previousDeciderId, $previousState, Arr::get($modelData, 'override_reason'));
            }

            return $supplierSubmission;
        });
    }

    public const string HISTORY_KEY = 'decisions';

    /**
     * A compliance document accepted or not proceeding has been decided: changing that decision overrides it.
     */
    public static function isOverride(SupplierSubmission $supplierSubmission, SupplierSubmissionStateEnum $state): bool
    {
        return $supplierSubmission->type === SupplierSubmissionTypeEnum::COMPLIANCE_DOCUMENT
            && in_array($supplierSubmission->state, self::FINAL_STATES, true)
            && $state !== $supplierSubmission->state;
    }

    /**
     * Only the compliance team, and Group Admins through it, change a compliance document decision already made.
     */
    public static function canOverride(User $user): bool
    {
        return $user->authTo('compliance.edit');
    }

    public function authorize(ActionRequest $request): bool
    {
        return $this->asAction || self::canDecide($request->user(), $this->supplierSubmission);
    }

    /**
     * Who may open a submission, and so its files.
     */
    public static function canView(User $user, SupplierSubmission $supplierSubmission): bool
    {
        return $user->authTo(['supply-chain.view', 'compliance.view']) || self::canDecide($user, $supplierSubmission);
    }

    public static function canDecide(User $user, SupplierSubmission $supplierSubmission): bool
    {
        if ($user->authTo('supply-chain.edit')) {
            return true;
        }

        return match ($supplierSubmission->type) {
            SupplierSubmissionTypeEnum::COMPLIANCE_DOCUMENT => self::canReviewComplianceDocument($user, $supplierSubmission),
            SupplierSubmissionTypeEnum::CANNOT_MAKE         => self::isBuyerOf($user, $supplierSubmission),
            default                                         => false,
        };
    }

    /**
     * A compliance document is reviewed by the compliance team or by a buyer of the product.
     */
    public static function canReviewComplianceDocument(User $user, SupplierSubmission $supplierSubmission): bool
    {
        return $user->authTo('compliance.edit') || self::isBuyerOf($user, $supplierSubmission);
    }

    /**
     * Anyone who edits procurement in an organisation that buys the product.
     */
    public static function isBuyerOf(User $user, SupplierSubmission $supplierSubmission): bool
    {
        $organisationIds = $supplierSubmission->supplierProduct?->orgSupplierProducts()
            ->whereHas('organisation', fn ($query) => $query->where('type', '!=', OrganisationTypeEnum::AGENT))
            ->pluck('organisation_id') ?? collect();

        return $organisationIds->contains(fn (int $organisationId) => $user->authTo("procurement.$organisationId.edit"));
    }

    public function rules(): array
    {
        return [
            'state'    => ['required', Rule::enum(SupplierSubmissionStateEnum::class)->except([SupplierSubmissionStateEnum::DRAFT, SupplierSubmissionStateEnum::RECEIVED])],
            'feedback' => ['nullable', 'string', 'max:5000'],
            'shop_id'  => ['nullable', 'integer', Rule::exists('shops', 'id')->where('group_id', $this->group->id)],
            'fields'   => ['nullable', 'array'],
            'fields.*' => ['string', Rule::in(ApplySupplierSubmission::COMPANY_FIELDS)],
            'override_reason' => ['nullable', 'string', 'max:2000'],
            'update_open_purchase_orders' => ['sometimes', 'boolean'],
        ];
    }

    public function afterValidator(Validator $validator): void
    {
        $state = SupplierSubmissionStateEnum::tryFrom((string) $this->get('state'));
        if ($state === SupplierSubmissionStateEnum::MORE_INFORMATION_REQUESTED && !$this->get('feedback')) {
            $validator->errors()->add('feedback', $this->supplierSubmission->isCannotMakeReportOfAgent() ? __('Tell the agent what is missing') : __('Tell the supplier what is missing'));
        }
        if ($state === SupplierSubmissionStateEnum::NOT_PROCEEDING && !$this->get('feedback')) {
            $validator->errors()->add('feedback', $this->supplierSubmission->isCannotMakeReportOfAgent() ? __('Tell the agent why') : __('Tell the supplier why'));
        }
        if ($state === SupplierSubmissionStateEnum::ACCEPTED && $this->supplierSubmission->type === SupplierSubmissionTypeEnum::REFERRAL && !$this->get('shop_id') && !$this->supplierSubmission->applied_at) {
            $validator->errors()->add('shop_id', __('Choose the shop the prospect goes to'));
        }
        if ($state && self::isOverride($this->supplierSubmission, $state)) {
            if (!self::canOverride(request()->user())) {
                $validator->errors()->add('state', __('This document is already decided. Only the compliance team can change the decision.'));
            } elseif (!trim((string) $this->get('override_reason'))) {
                $validator->errors()->add('override_reason', __('Say why you change the decision'));
            }
        }
        if ($this->supplierSubmission->state === SupplierSubmissionStateEnum::DRAFT) {
            $validator->errors()->add('state', __('The supplier has not sent this yet'));
        }
    }

    public function asController(SupplierSubmission $supplierSubmission, ActionRequest $request): SupplierSubmission
    {
        $this->supplierSubmission = $supplierSubmission;
        $this->initialisationFromGroup($supplierSubmission->group, $request);

        $previousState    = $supplierSubmission->state;
        $previousFeedback = $supplierSubmission->feedback;
        $decided          = $this->handle($supplierSubmission, [...$this->validatedData, 'decided_by_user_id' => $request->user()->id]);

        $isAnswer = $decided->state !== $previousState && $decided->state !== SupplierSubmissionStateEnum::UNDER_REVIEW;
        if ($isAnswer || $decided->feedback !== $previousFeedback) {
            NotifyAgentOfCannotMakeAnswer::run($decided);
        }

        return $decided;
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }

    public static function shopOptions(int $groupId): array
    {
        return Shop::where('group_id', $groupId)->where('state', 'open')->orderBy('name')->get(['id', 'code', 'name'])
            ->map(fn (Shop $shop) => ['value' => $shop->id, 'label' => $shop->name.' ('.$shop->code.')'])->all();
    }
}
