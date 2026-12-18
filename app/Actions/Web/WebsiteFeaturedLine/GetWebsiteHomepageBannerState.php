<?php

namespace App\Actions\Web\WebsiteFeaturedLine;

use App\Enums\Web\WebsiteFeaturedLine\WebsiteFeaturedLineAudienceEnum;
use App\Models\Web\Banner;
use App\Models\Web\Website;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Lorisleiva\Actions\Concerns\AsAction;

class GetWebsiteHomepageBannerState
{
    use AsAction;

    public const int STALE_DAYS = 7;

    /**
     * The hand-made banners of a homepage are stale when nobody changed or confirmed them for 7 days:
     * a change is publishing the homepage or one of the banners it shows to that audience.
     *
     * @return array{has_hand_banner: bool, last_changed_at: Carbon|null, confirmed_at: Carbon|null, is_stale: bool, automatic_since: Carbon|null, stale_from: Carbon|null}
     */
    public function handle(Website $website, WebsiteFeaturedLineAudienceEnum $audience): array
    {
        $storefront = $website->storefront;
        $bannerIds  = [];

        foreach (Arr::get($storefront?->published_layout ?? [], 'web_blocks', []) as $webBlock) {
            if (Arr::get($webBlock, 'type') !== 'banner' || !Arr::get($webBlock, 'show') || !Arr::get($webBlock, 'visibility.'.$audience->value)) {
                continue;
            }

            $fieldValue = Arr::get($webBlock, 'web_block.layout.data.fieldValue', []);
            $bannerIds  = [...$bannerIds, Arr::get($fieldValue, 'banner_id'), ...Arr::pluck(Arr::get($fieldValue, 'banner_responsive', []), 'id')];
        }

        $bannerIds = array_values(array_unique(array_filter($bannerIds)));

        $bannerChangedAt   = $bannerIds ? Banner::where('banners.website_id', $website->id)
            ->whereIn('banners.id', $bannerIds)
            ->join('snapshots', 'snapshots.id', '=', 'banners.live_snapshot_id')
            ->max('snapshots.published_at') : null;
        $homepageChangedAt = $storefront?->liveSnapshot?->published_at;

        $lastChangedAt = collect([$bannerChangedAt ? Carbon::parse($bannerChangedAt) : null, $homepageChangedAt])->filter()->max();
        $confirmedAt   = $this->settingDate($website, $audience, 'confirmed_at');
        $watchedSince  = $this->settingDate($website, $audience, 'watched_since');
        $lastTouched   = collect([$lastChangedAt, $confirmedAt, $watchedSince])->filter()->max();

        $staleFrom = $lastTouched?->copy()->addDays(self::STALE_DAYS);

        return [
            'has_hand_banner' => (bool) $bannerIds,
            'last_changed_at' => $lastChangedAt,
            'confirmed_at'    => $confirmedAt,
            'is_stale'        => $bannerIds && $watchedSince && $staleFrom->isPast(),
            'automatic_since' => $this->settingDate($website, $audience, 'automatic_since'),
            'stale_from'      => $staleFrom,
        ];
    }

    public static function isAutomatic(Website $website, WebsiteFeaturedLineAudienceEnum $audience): bool
    {
        return (bool) data_get($website->settings, 'homepage_banners.'.$audience->value.'.automatic_since');
    }

    private function settingDate(Website $website, WebsiteFeaturedLineAudienceEnum $audience, string $key): ?Carbon
    {
        $value = data_get($website->settings, 'homepage_banners.'.$audience->value.'.'.$key);

        return $value ? Carbon::parse($value) : null;
    }
}
