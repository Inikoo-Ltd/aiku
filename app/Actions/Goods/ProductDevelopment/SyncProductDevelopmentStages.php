<?php

/*
 * Author Raul Perusquia
 * Created on 18-12-2026
 * Copyright 2026
*/

namespace App\Actions\Goods\ProductDevelopment;

use App\Actions\Goods\ProductDevelopment\Costing\SyncProductDevelopmentCosting;
use App\Actions\Traits\AsUniqueUntilProcessingAction;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentKindEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentStageEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentStatusEnum;
use App\Models\Goods\ProductDevelopment;
use App\Models\Goods\ProductDevelopmentFormulation;
use App\Models\Goods\ProductDevelopmentItem;
use App\Models\SysAdmin\User;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Laravel\Nightwatch\Facades\Nightwatch;
use Throwable;

/**
 * HELP-5300: the timeline follows the work. After anything a stage gate reads changes, the development moves on
 * through every stage whose gate is already met, so nobody has to press "next stage" for work that is done.
 * It stops at Final approval: moving on from the sign-offs stays a person's step, so a sign-off can still be
 * withdrawn and Artwork to supplier is never passed before the artwork is sent. There it keeps the automatic
 * compliance sign-off and the sign-off tasks up to date (HELP-5364).
 */
class SyncProductDevelopmentStages implements ShouldBeUniqueUntilProcessing
{
    use AsUniqueUntilProcessingAction;

    private const int SECONDS_FOR_A_RECIPE_TO_BE_SAVED = 5;

    public string $commandSignature = 'product-developments:stages';

    public int $jobUniqueFor = 600;

    public function getJobUniqueId(ProductDevelopment $productDevelopment): string
    {
        return (string) $productDevelopment->id;
    }

    /**
     * After a recipe change in Production, for the developments waiting for their sign-offs. A recipe is saved line by
     * line, so the short delay lets one run cover all its lines.
     */
    public static function dispatchForArtefact(int $artefactId): void
    {
        ProductDevelopment::whereIn('id', ProductDevelopmentItem::where('artefact_id', $artefactId)->select('product_development_id'))
            ->orWhereIn('id', ProductDevelopmentFormulation::where('artefact_id', $artefactId)->select('product_development_id'))
            ->get()
            ->filter(fn (ProductDevelopment $productDevelopment) => SignOffProductDevelopment::isOpenForSignOff($productDevelopment))
            ->each(fn (ProductDevelopment $productDevelopment) => static::dispatch($productDevelopment)->delay(self::SECONDS_FOR_A_RECIPE_TO_BE_SAVED)->afterCommit());
    }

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
