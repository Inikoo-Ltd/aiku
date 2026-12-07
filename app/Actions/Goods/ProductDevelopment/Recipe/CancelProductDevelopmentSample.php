<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 03 Dec 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Goods\ProductDevelopment\Recipe;

use App\Actions\Goods\ProductDevelopment\RecordProductDevelopmentActivity;
use App\Actions\OrgAction;
use App\Actions\Production\JobOrder\CancelJobOrder;
use App\Enums\Production\JobOrder\JobOrderStateEnum;
use App\Models\Goods\ProductDevelopmentSample;
use App\Models\Production\JobOrder;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

/**
 * The owner takes back a trial run not needed or asked by mistake (HELP-5101): its job order is cancelled, so it
 * leaves the board's Trial runs and the artisan's floor, and the trial run is deleted as if never asked for.
 */
class CancelProductDevelopmentSample extends OrgAction
{
    private ProductDevelopmentSample $sample;

    private ?User $user = null;

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $this->sample->productDevelopment->owner_id === $request->user()->id;
    }

    public function afterValidator(Validator $validator): void
    {
        if (!$this->sample->status->isOpen() || $this->sample->job_order_id === null) {
            $validator->errors()->add('sample', __('Only a trial run asked from the factory and not yet reviewed can be cancelled'));
        }
    }

    public function handle(ProductDevelopmentSample $sample): void
    {
        DB::transaction(function () use ($sample) {
            $jobOrder = $sample->jobOrder;
            foreach ($this->jobOrdersOf($sample) as $runJob) {
                $this->closeJobOrder($runJob, $sample);
            }

            RecordProductDevelopmentActivity::record($sample->productDevelopment, RecordProductDevelopmentActivity::SAMPLE_CANCELLED, [], [
                'sku'       => $sample->item?->tradeUnit?->code,
                'trial_run' => $sample->reference(),
                'job_order' => $jobOrder?->reference,
            ]);

            $sample->productDevelopment->comments()->where('model_type', 'ProductDevelopmentSample')->where('model_id', $sample->id)->delete();
            $sample->photos()->delete();
            $sample->delete();
        });
    }

    /**
     * Every open job making this run: its own, the ones carried over from it when a step fell short, and earlier
     * jobs of the same development on the same artefact that a repeated request left behind.
     *
     * @return Collection<int, JobOrder>
     */
    private function jobOrdersOf(ProductDevelopmentSample $sample): Collection
    {
        $jobOrder = $sample->jobOrder;
        if (!$jobOrder) {
            return collect();
        }
        $root       = (int) ($jobOrder->data['carried_from'] ?? $jobOrder->id);
        $artefactId = $sample->workingArtefact()?->id;

        return JobOrder::where('production_id', $jobOrder->production_id)
            ->whereIn('state', JobOrderStateEnum::open())
            ->where(fn ($query) => $query->whereIn('id', [$jobOrder->id, $root])
                ->orWhereRaw("(job_orders.data->>'carried_from')::bigint = ?", [$root])
                ->orWhere(fn ($query) => $query->where('data->product_development', $sample->productDevelopment->code)
                    ->whereHas('jobOrderItems', fn ($query) => $query->where('artefact_id', $artefactId))
                    ->whereNotIn('id', ProductDevelopmentSample::where('id', '!=', $sample->id)->whereNotNull('job_order_id')->select('job_order_id'))))
            ->get();
    }

    /**
     * A cancelled run's job closes even when something was made: what was made stays at the development office.
     */
    private function closeJobOrder(JobOrder $jobOrder, ProductDevelopmentSample $sample): void
    {
        if (!isset($jobOrder->data['cancellation'])) {
            CancelJobOrder::make()->action($jobOrder, [
                'mode'   => 'cancel',
                'kind'   => 'other',
                'reason' => __('Trial run :reference cancelled by Product Development', ['reference' => $sample->reference()]),
            ], $this->user);
            $jobOrder->refresh();
        }

        if (in_array($jobOrder->state, JobOrderStateEnum::open())) {
            $jobOrder->update(['state' => JobOrderStateEnum::NOT_RECEIVED, 'not_received_at' => now()]);
        }
    }

    public function asController(ProductDevelopmentSample $productDevelopmentSample, ActionRequest $request): void
    {
        $this->sample = $productDevelopmentSample;
        $this->user   = $request->user();
        $this->initialisationFromGroup($productDevelopmentSample->productDevelopment->group, $request);

        $this->handle($productDevelopmentSample);
    }

    public function action(ProductDevelopmentSample $sample, ?User $user = null): void
    {
        $this->asAction = true;
        $this->sample   = $sample;
        $this->user     = $user;
        $this->initialisationFromGroup($sample->productDevelopment->group, []);

        $this->handle($sample);
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }
}
