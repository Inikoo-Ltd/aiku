<?php

/*
 * Author Louis Perez
 * Created on 26-10-2026-14h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Goods\ProductDevelopment\Recipe;

use App\Actions\Goods\ProductDevelopment\NotifyProductDevelopmentComment;
use App\Actions\Goods\ProductDevelopment\SyncProductDevelopmentStages;
use App\Actions\Goods\ProductDevelopment\RecordProductDevelopmentActivity;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithProductDevelopmentAuthorisation;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentSampleStatusEnum;
use App\Enums\Production\Artefact\ArtefactStateEnum;
use App\Actions\Production\Artefact\SetArtefactAsMix;
use App\Models\Goods\ProductDevelopmentSample;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

/**
 * Approves a sample, which makes its formulation the final recipe of the SKU, or sends it back with a comment
 * saying what to change. The comment also goes into the sample's discussion.
 */
class ReviewProductDevelopmentSample extends OrgAction
{
    use WithProductDevelopmentAuthorisation;

    public const string APPROVE = 'approve';

    public const string REQUEST_CHANGES = 'request_changes';

    private ProductDevelopmentSample $sample;

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        $productDevelopment = $this->sample->productDevelopment;

        return $this->canViewProductDevelopment($request->user(), $productDevelopment)
            && $this->productDevelopmentAccess()->canReviewSamples($request->user(), $productDevelopment);
    }

    public function handle(ProductDevelopmentSample $sample, User $user, array $modelData): ProductDevelopmentSample
    {
        $approved = $modelData['operation'] === self::APPROVE;
        $comment  = trim((string) ($modelData['comment'] ?? '')) ?: null;

        DB::transaction(function () use ($sample, $user, $approved, $comment) {
            ProductDevelopmentSample::whereKey($sample->id)->lockForUpdate()->first();
            if ($sample->refresh()->status !== ProductDevelopmentSampleStatusEnum::READY_FOR_REVIEW) {
                throw ValidationException::withMessages(['operation' => __('This trial run is not ready for review')]);
            }

            $sample->update([
                'status'         => $approved ? ProductDevelopmentSampleStatusEnum::APPROVED : ProductDevelopmentSampleStatusEnum::CHANGES_REQUIRED,
                'review_comment' => $comment,
                'reviewed_by_id' => $user->id,
                'reviewed_at'    => now(),
            ]);
        });

        $commentNotifier = NotifyProductDevelopmentComment::make();
        $reviewComment   = null;
        if ($comment) {
            $reviewComment = $sample->productDevelopment->comments()->create([
                'user_id'    => $user->id,
                'body'       => $comment,
                'mentions'   => $commentNotifier->mentionedUsers($sample->productDevelopment, $comment, $user)->pluck('id')->all(),
                'model_type' => $sample->getMorphClass(),
                'model_id'   => $sample->id,
                'data'       => ['review' => $modelData['operation']],
            ]);
        }

        RecordProductDevelopmentActivity::record(
            $sample->productDevelopment,
            $approved ? RecordProductDevelopmentActivity::SAMPLE_APPROVED : RecordProductDevelopmentActivity::SAMPLE_CHANGES_REQUIRED,
            [],
            ['sample' => ProductDevelopmentRecipes::label($sample), 'comment' => $comment]
        );
        $told = ProductDevelopmentRecipes::notifyProduction($sample, $user);
        if ($reviewComment) {
            $commentNotifier->handle($reviewComment, $user, $told);
        }

        if ($approved) {
            self::offerAsIngredient($sample);
            SyncProductDevelopmentStages::run($sample->productDevelopment->refresh(), $user);
        }

        return $sample;
    }

    /**
     * An approved blend or intermediate made on its stage's own artefact becomes an in-house ingredient, so the
     * finished product's recipe can use it by its code instead of repeating its ingredients. While some of its
     * shares still wait for their units it stays a draft (HELP-4852): the units entered last make it one. A run in
     * shares counts for a new artefact made after its own was cancelled, since that artefact was seeded from it.
     */
    public static function offerAsIngredient(ProductDevelopmentSample $sample): void
    {
        $formulation = $sample->formulation;
        $madeOnItOrInShares = $sample->artefact_id === $formulation?->artefact_id || isset($sample->recipe['formulation']);
        if (!$formulation?->type->hasOwnArtefact() || !$formulation->artefact || $formulation->artefact->state === ArtefactStateEnum::CANCELLED || !$madeOnItOrInShares || FormulationPercentages::hasPendingUnits($sample)) {
            return;
        }

        SetArtefactAsMix::make()->action($formulation->artefact, true);
    }

    public function rules(): array
    {
        return [
            'operation' => ['required', Rule::in([self::APPROVE, self::REQUEST_CHANGES])],
            'comment'   => ['required_if:operation,'.self::REQUEST_CHANGES, 'nullable', 'string', 'max:2000'],
        ];
    }

    public function getValidationMessages(): array
    {
        return [
            'comment.required_if' => __('Say what needs changing'),
        ];
    }

    public function afterValidator(Validator $validator): void
    {
        if ($this->sample->status !== ProductDevelopmentSampleStatusEnum::READY_FOR_REVIEW) {
            $validator->errors()->add('operation', __('This trial run is not ready for review'));
        }
    }

    public function asController(ProductDevelopmentSample $productDevelopmentSample, ActionRequest $request): ProductDevelopmentSample
    {
        $this->sample = $productDevelopmentSample;
        $this->initialisationFromGroup($productDevelopmentSample->productDevelopment->group, $request);

        return $this->handle($productDevelopmentSample, $request->user(), $this->validatedData);
    }

    public function action(ProductDevelopmentSample $sample, User $user, array $modelData): ProductDevelopmentSample
    {
        $this->asAction = true;
        $this->sample   = $sample;
        $this->initialisationFromGroup($sample->productDevelopment->group, $modelData);

        return $this->handle($sample, $user, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }
}
