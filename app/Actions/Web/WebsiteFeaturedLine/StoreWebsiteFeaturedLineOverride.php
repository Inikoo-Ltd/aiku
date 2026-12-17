<?php

namespace App\Actions\Web\WebsiteFeaturedLine;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebEditAuthorisation;
use App\Actions\Web\Webpage\BreakWebpageCache;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Enums\Web\WebsiteFeaturedLine\WebsiteFeaturedLineAudienceEnum;
use App\Enums\Web\WebsiteFeaturedLine\WebsiteFeaturedLineReasonEnum;
use App\Models\Catalogue\Shop;
use App\Models\Web\WebsiteFeaturedLine;
use App\Models\Web\Website;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

/**
 * The webmaster pins a line on the automatic banner, or keeps one off it, until an end date.
 */
class StoreWebsiteFeaturedLineOverride extends OrgAction
{
    use WithWebEditAuthorisation;
    use WithWebsiteFeaturedLineScope;

    public function handle(Website $website, array $modelData): WebsiteFeaturedLine
    {
        $isPinned = $modelData['mode'] === 'pin';

        $existing = WebsiteFeaturedLine::where('website_id', $website->id)
            ->where('audience', $modelData['audience'])
            ->where('product_category_id', $modelData['product_category_id'])
            ->first();

        /** @var WebsiteFeaturedLine $line */
        $line = WebsiteFeaturedLine::updateOrCreate(
            [
                'website_id'          => $website->id,
                'audience'            => $modelData['audience'],
                'product_category_id' => $modelData['product_category_id'],
            ],
            [
                'reason'             => $isPinned ? WebsiteFeaturedLineReasonEnum::WEBMASTER : ($existing?->reason ?? WebsiteFeaturedLineReasonEnum::WEBMASTER),
                'is_pinned'          => $isPinned,
                'is_removed'         => !$isPinned,
                'until'              => $modelData['until'] ?? null,
                'position'           => $isPinned ? (int) WebsiteFeaturedLine::where('website_id', $website->id)->where('is_pinned', true)->max('position') + 1 : ($existing?->position ?? 0),
                'changed_by_user_id' => $modelData['changed_by_user_id'] ?? null,
            ]
        );

        RefreshWebsiteFeaturedLines::run($website);

        foreach (RefreshWebsiteFeaturedLines::make()->webpagesShowingLines($website) as $webpage) {
            BreakWebpageCache::run($webpage);
        }

        return $line;
    }

    public function rules(): array
    {
        return [
            'product_category_id' => [
                'required',
                'integer',
                Rule::exists('product_categories', 'id')->where('shop_id', $this->shop->id)->where('type', ProductCategoryTypeEnum::FAMILY->value)->whereNull('deleted_at'),
            ],
            'audience'            => ['required', Rule::enum(WebsiteFeaturedLineAudienceEnum::class)],
            'mode'                => ['required', 'in:pin,remove'],
            'until'               => ['nullable', 'date', 'after_or_equal:today'],
        ];
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }

    public function asController(Shop $shop, Website $website, ActionRequest $request): WebsiteFeaturedLine
    {
        $this->ensureWebsiteFeaturedLineScope($shop, $website);
        $this->initialisationFromShop($shop, $request);

        return $this->handle($website, [...$this->validatedData, 'changed_by_user_id' => $request->user()->id]);
    }
}
