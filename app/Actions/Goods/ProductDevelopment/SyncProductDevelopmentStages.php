<?php

/*
 * Author Raul Perusquia
 * Created on 18-12-2026
 * Copyright 2026
*/

namespace App\Actions\Goods\ProductDevelopment;

use App\Actions\Goods\ProductDevelopment\Costing\SyncProductDevelopmentCosting;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentKindEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentStageEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentStatusEnum;
use App\Models\Goods\ProductDevelopment;
use App\Models\SysAdmin\User;
use Illuminate\Console\Command;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * HELP-5300: the timeline follows the work. After anything a stage gate reads changes, the development moves on
 * through every stage whose gate is already met, so nobody has to press "next stage" for work that is done.
 * It stops at Final approval: moving on from the sign-offs stays a person's step, so a sign-off can still be
 * withdrawn and Artwork to supplier is never passed before the artwork is sent. There it keeps the automatic
 * compliance sign-off and the sign-off tasks up to date (HELP-5364).
 */
class SyncProductDevelopmentStages
{
    use AsAction;

    public string $commandSignature = 'product-developments:stages';

    public function handle(ProductDevelopment $productDevelopment, ?User $user = null): ProductDevelopment
    {
        $user ??= $productDevelopment->owner;
        if (!$user) {
            return $productDevelopment;
        }

        while ($productDevelopment->status === ProductDevelopmentStatusEnum::ACTIVE
            && $productDevelopment->current_position < ProductDevelopmentStageEnum::FINAL_APPROVAL->position()
            && GetProductDevelopmentStageGate::run($productDevelopment)['can_move']) {
            $productDevelopment = MoveProductDevelopmentToNextStage::make()->action($productDevelopment, $user)->refresh();
        }

        if (SignOffProductDevelopment::isOpenForSignOff($productDevelopment)) {
            CreateProductDevelopmentTask::make()->ensureForDevelopment($productDevelopment, $user);
        }

        return $productDevelopment;
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        ProductDevelopment::query()
            ->where('status', ProductDevelopmentStatusEnum::ACTIVE->value)
            ->each(function (ProductDevelopment $productDevelopment) {
                try {
                    $this->handle($productDevelopment);
                } catch (Throwable $exception) {
                    report($exception);
                }
            });

        ProductDevelopment::query()
            ->where('kind', ProductDevelopmentKindEnum::RECIPE->value)
            ->where('status', '!=', ProductDevelopmentStatusEnum::CANCELLED->value)
            ->each(fn (ProductDevelopment $productDevelopment) => SyncProductDevelopmentCosting::dispatch($productDevelopment));

        return 0;
    }
}
