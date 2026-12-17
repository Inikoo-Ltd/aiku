<?php

namespace App\Actions\Web\WebsiteFeaturedLine;

use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Enums\Web\WebsiteFeaturedLine\WebsiteFeaturedLineAudienceEnum;
use App\Enums\Web\WebsiteFeaturedLine\WebsiteFeaturedLineReasonEnum;
use App\Helpers\WebsiteLanguage;
use App\Http\Resources\Web\WebBlockFamiliesResource;
use App\Models\Web\Website;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

class GetWebsiteFeaturedLines
{
    use AsAction;

    /**
     * Lines of the automatic banner as visitors see them: the webmaster's pinned lines first, then
     * aiku's choice, without the lines the webmaster removed.
     *
     * @return array<int, array<string, mixed>>
     */
    public function handle(Website $website, WebsiteFeaturedLineAudienceEnum $audience): array
    {
        $lines = DB::table('website_featured_lines')
            ->join('product_categories', 'product_categories.id', '=', 'website_featured_lines.product_category_id')
            ->join('webpages', function ($join) {
                $join->on('webpages.model_id', '=', 'product_categories.id')
                    ->where('webpages.model_type', 'ProductCategory')
                    ->where('webpages.state', WebpageStateEnum::LIVE->value)
                    ->whereNull('webpages.deleted_at');
            })
            ->where('website_featured_lines.website_id', $website->id)
            ->where('website_featured_lines.audience', $audience->value)
            ->where('website_featured_lines.is_removed', false)
            ->where(fn ($query) => $query->where('website_featured_lines.is_pinned', false)
                ->orWhereNull('website_featured_lines.until')
                ->orWhere('website_featured_lines.until', '>=', today()))
            ->orderByDesc('website_featured_lines.is_pinned')
            ->orderBy('website_featured_lines.position')
            ->orderBy('website_featured_lines.id')
            ->limit(RefreshWebsiteFeaturedLines::NUMBER_LINES)
            ->get([
                'website_featured_lines.reason',
                'website_featured_lines.is_pinned',
                'product_categories.code',
                'product_categories.web_images',
                'product_categories.offers_data',
                WebsiteLanguage::column('product_categories.name'),
                'product_categories.image_id',
                'webpages.url',
                'webpages.canonical_url',
                'webpages.title',
            ]);

        $reasonLabels = WebsiteFeaturedLineReasonEnum::labels();

        return $lines->map(fn ($line) => [
            ...WebBlockFamiliesResource::make($line)->resolve(),
            'reason'       => $line->reason,
            'reason_label' => $reasonLabels[$line->is_pinned ? WebsiteFeaturedLineReasonEnum::WEBMASTER->value : $line->reason] ?? null,
        ])->values()->all();
    }
}
