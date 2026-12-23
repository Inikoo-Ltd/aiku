<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 22 Dec 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Goods\ProductDevelopment\Costing;

use App\Actions\Goods\ProductDevelopment\RecordProductDevelopmentActivity;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithProductDevelopmentAuthorisation;
use App\Models\Goods\ProductDevelopment;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

/**
 * Approves the costing of an in-house development once every line is confirmed and every SKU has its labour and margin
 * (HELP-5382). The figures are kept as they were approved, exchange rates and RRP multiplier included, and nothing can
 * be entered until the costing is reopened or goes out of date (SyncProductDevelopmentCosting).
 */
class ApproveProductDevelopmentCosting extends OrgAction
{
    use WithProductDevelopmentAuthorisation;

    private ProductDevelopment $productDevelopment;

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $this->canViewProductDevelopment($request->user(), $this->productDevelopment)
            && $this->productDevelopmentAccess()->canManageCosting($request->user(), $this->productDevelopment);
    }

    public static function isApproved(ProductDevelopment $productDevelopment): bool
    {
        $approval = $productDevelopment->costing['approval'] ?? null;

        return $approval && empty($approval['out_of_date_at']);
    }

    public function handle(ProductDevelopment $productDevelopment, User $user, array $modelData): ProductDevelopment
    {
        $name = $user->contact_name ?: $user->username;

        DB::transaction(function () use ($productDevelopment, $user, $modelData, $name) {
            $locked  = ProductDevelopment::lockForUpdate()->findOrFail($productDevelopment->id);
            $costing = Arr::except($locked->costing, 'approval');
            if ($modelData['approved']) {
                $figures  = CalculateProductDevelopmentCosting::run($locked);
                $blockers = CalculateProductDevelopmentCosting::blockers($figures);
                if ($blockers !== []) {
                    throw ValidationException::withMessages(['approved' => implode('. ', $blockers)]);
                }

                $costing['approval'] = [
                    'user_id'  => $user->id,
                    'name'     => $name,
                    'at'       => now()->toIso8601String(),
                    'figures'  => $figures,
                    'snapshot' => SyncProductDevelopmentCosting::snapshot($figures),
                ];
            }
            $locked->updateQuietly(['costing' => $costing]);

            RecordProductDevelopmentActivity::record($locked, $modelData['approved'] ? RecordProductDevelopmentActivity::COSTING_APPROVED : RecordProductDevelopmentActivity::COSTING_REOPENED, [], ['by' => $name]);
        });

        return $productDevelopment->refresh();
    }

    public function rules(): array
    {
        return [
            'approved' => ['required', 'boolean'],
        ];
    }

    public function afterValidator(Validator $validator): void
    {
        if (!SyncProductDevelopmentCosting::isFor($this->productDevelopment)) {
            $validator->errors()->add('approved', __('Only an in-house development that is still open can be costed'));
        }
    }

    public function asController(ProductDevelopment $productDevelopment, ActionRequest $request): ProductDevelopment
    {
        $this->productDevelopment = $productDevelopment;
        $this->initialisationFromGroup($productDevelopment->group, $request);

        return $this->handle($productDevelopment, $request->user(), $this->validatedData);
    }

    public function action(ProductDevelopment $productDevelopment, User $user, array $modelData): ProductDevelopment
    {
        $this->asAction           = true;
        $this->productDevelopment = $productDevelopment;
        $this->initialisationFromGroup($productDevelopment->group, $modelData);

        return $this->handle($productDevelopment, $user, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }

    /**
     * @return array{id: int}
     */
    public function jsonResponse(ProductDevelopment $productDevelopment): array
    {
        return ['id' => $productDevelopment->id];
    }
}
