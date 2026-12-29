<?php

namespace App\Actions\Retina\Ecom\Review;

use App\Actions\Reviews\StoreReview;
use App\Actions\RetinaAction;
use App\Enums\Catalogue\Review\ReviewScopeEnum;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\ProductCategory;
use App\Models\Ordering\Order;
use App\Models\Reviews\Review;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

class StoreRetinaReview extends RetinaAction
{
    /**
     * @throws \Throwable
     */
    public function handle(Order $order, array $modelData): Review
    {
        return Cache::lock("order-review:$order->id", 60)->block(30, fn () => $this->storeOnce($order, $modelData));
    }

    /**
     * @throws \Throwable
     */
    private function storeOnce(Order $order, array $modelData): Review
    {
        if (!$order->canBeReviewed()) {
            throw ValidationException::withMessages(['order' => __('You cannot review this order yet.')]);
        }

        $scope      = ReviewScopeEnum::from($modelData['scope']);
        $reviewable = $this->getReviewable($order, $scope, (int) ($modelData['reviewable_id'] ?? 0));

        $alreadyReviewed = Review::query()
            ->where('order_id', $order->id)
            ->where('scope', $scope)
            ->when($scope === ReviewScopeEnum::PRODUCT, fn ($query) => $query->where('product_id', $reviewable->id))
            ->when($scope === ReviewScopeEnum::FAMILY, fn ($query) => $query->where('product_category_id', $reviewable->id))
            ->exists();

        if ($alreadyReviewed) {
            throw ValidationException::withMessages(['reviewable_id' => __('You have already reviewed this.')]);
        }

        return StoreReview::make()->action($reviewable, [
            ...$modelData,
            'customer_id' => $this->customer?->id,
            'order_id'    => $order->id,
            'is_public'   => filter_var($modelData['is_public'] ?? true, FILTER_VALIDATE_BOOLEAN),
        ]);
    }

    private function getReviewable(Order $order, ReviewScopeEnum $scope, int $reviewableId): Order|Product|ProductCategory
    {
        if ($scope === ReviewScopeEnum::ORDER) {
            return $order;
        }

        $orderedProducts = Product::query()->whereIn(
            'id',
            $order->transactions()->where('model_type', 'Product')->select('model_id')
        );

        if ($scope === ReviewScopeEnum::PRODUCT) {
            return $orderedProducts->find($reviewableId)
                ?? throw ValidationException::withMessages(['reviewable_id' => __('This product is not in the order.')]);
        }

        if (!$orderedProducts->where('family_id', $reviewableId)->exists()) {
            throw ValidationException::withMessages(['reviewable_id' => __('This family is not in the order.')]);
        }

        return ProductCategory::findOrFail($reviewableId);
    }

    public function rules(): array
    {
        return [
            'scope'         => ['required', Rule::in([ReviewScopeEnum::ORDER->value, ReviewScopeEnum::PRODUCT->value, ReviewScopeEnum::FAMILY->value])],
            'reviewable_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'rating'   => ['required', 'numeric', 'min:1', 'max:5'],
            'rating_a' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:5'],
            'rating_b' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:5'],
            'rating_c' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:5'],
            'rating_d' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:5'],
            'rating_e' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:5'],
            'message'   => ['sometimes', 'nullable', 'string', 'max:5000'],
            'is_public' => ['sometimes', 'nullable'],
            'images'          => ['sometimes', 'array'],
            'images.*'        => ['sometimes', File::image()->max(50 * 1024)],
        ];
    }

    public function authorize(ActionRequest $request): bool
    {
        $order = $request->route('order');

        return $order instanceof Order && $order->customer_id === $this->customer?->id;
    }

    public function asController(Order $order, ActionRequest $request): Review
    {
        $this->initialisation($request);

        return $this->handle($order, $this->validatedData);
    }
}
