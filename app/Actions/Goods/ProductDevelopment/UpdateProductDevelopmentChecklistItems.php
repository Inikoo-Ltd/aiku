<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 22 Dec 2026 23:10:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Goods\ProductDevelopment;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithProductDevelopmentAuthorisation;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentChecklistItemStateEnum;
use App\Models\Goods\ProductDevelopment;
use App\Models\Goods\ProductDevelopmentChecklistItem;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

/**
 * HELP-5377: saves many checklist fields of a development's SKUs at once, from "apply to SKUs" and the table view.
 * Each goes through UpdateProductDevelopmentChecklistItem::write; all or nothing, and an error names the SKU and field.
 */
class UpdateProductDevelopmentChecklistItems extends OrgAction
{
    use WithProductDevelopmentAuthorisation;

    private ProductDevelopment $productDevelopment;

    /** @var Collection<int, ProductDevelopmentChecklistItem>|null */
    private ?Collection $checklistItems = null;

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $this->canViewProductDevelopment($request->user(), $this->productDevelopment)
            && $this->checklistItems()->every(fn (ProductDevelopmentChecklistItem $checklistItem) => $this->productDevelopmentAccess()->canEditChecklistItem($request->user(), $checklistItem));
    }

    /**
     * @return Collection<int, ProductDevelopmentChecklistItem>
     */
    private function checklistItems(): Collection
    {
        return $this->checklistItems ??= $this->productDevelopment->checklistItems()
            ->whereNotNull('product_development_item_id')
            ->whereIn('id', collect((array) $this->get('changes'))->pluck('id')->filter(fn ($id) => is_numeric($id))->all())
            ->with(['item.tradeUnit', 'item.supplierProduct'])
            ->get()
            ->each(fn (ProductDevelopmentChecklistItem $checklistItem) => $checklistItem->setRelation('productDevelopment', $this->productDevelopment))
            ->keyBy('id');
    }

    /**
     * @throws ValidationException
     */
    public function handle(ProductDevelopment $productDevelopment, User $user, array $modelData): ProductDevelopment
    {
        $single = UpdateProductDevelopmentChecklistItem::make();

        DB::transaction(function () use ($productDevelopment, $user, $modelData, $single) {
            $recorded = collect($modelData['changes'])->map(function (array $data, int $index) use ($user, $single) {
                $checklistItem = $this->checklistItems()->get($data['id']);
                $wasComplete   = $checklistItem->state === ProductDevelopmentChecklistItemStateEnum::COMPLETE;

                try {
                    $change = ProductDevelopmentChecklistItem::withoutAuditing(fn () => $single->write($checklistItem, $user, $data));
                } catch (ValidationException $exception) {
                    throw ValidationException::withMessages([
                        "changes.$index.value" => $this->errorMessage($checklistItem, collect($exception->errors())->flatten()->first()),
                    ]);
                }

                return $wasComplete
                    && $data['operation'] === UpdateProductDevelopmentChecklistItem::SAVE
                    && !RecordProductDevelopmentActivity::valueChanged($change['old'], $change['new']) ? null : $change;
            })->filter()->values();

            RecordProductDevelopmentActivity::checklistChanges($productDevelopment, $recorded);
        });

        $single->syncDevelopment($productDevelopment, $user);

        return $productDevelopment->refresh();
    }

    private function errorMessage(ProductDevelopmentChecklistItem $checklistItem, string $message): string
    {
        return $checklistItem->item->tradeUnit->code.' · '.$checklistItem->label.': '.$message;
    }

    public function rules(): array
    {
        return [
            'changes'             => ['required', 'array', 'list', 'min:1', 'max:2000'],
            'changes.*.id'        => ['required', 'integer', 'distinct', Rule::in($this->checklistItems()->modelKeys())],
            'changes.*.operation' => ['required', Rule::in([UpdateProductDevelopmentChecklistItem::SAVE, UpdateProductDevelopmentChecklistItem::NOT_APPLICABLE])],
            'changes.*.value'     => ['nullable'],
            'changes.*.na_reason' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function afterValidator(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $single = UpdateProductDevelopmentChecklistItem::make();

        foreach ($this->get('changes') as $index => $data) {
            $checklistItem = $this->checklistItems()->get($data['id']);
            foreach ($single->inputErrors($checklistItem, Arr::only($data, ['operation', 'value', 'na_reason'])) as $field => $message) {
                $validator->errors()->add("changes.$index.$field", $this->errorMessage($checklistItem, $message));
            }
        }
    }

    /**
     * @throws ValidationException
     */
    public function asController(ProductDevelopment $productDevelopment, ActionRequest $request): ProductDevelopment
    {
        $this->productDevelopment = $productDevelopment;
        $this->initialisationFromGroup($productDevelopment->group, $request);

        return $this->handle($productDevelopment, $request->user(), $this->validatedData);
    }

    /**
     * @throws ValidationException
     */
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
}
