<?php

namespace App\Actions\Web\WebsiteFeaturedLine;

use App\Actions\Web\WebpageAbTest\GetRunningWebpageAbTest;
use App\Actions\Tasks\GetAikuAssistant;
use App\Actions\Tasks\StoreStaffTask;
use App\Actions\Web\Webpage\BreakWebpageCache;
use App\Enums\Web\WebsiteFeaturedLine\WebsiteFeaturedLineAudienceEnum;
use App\Models\SysAdmin\User;
use App\Models\Tasks\StaffTask;
use App\Models\Web\Website;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Daily, per homepage (logged out and logged in): once the hand-made banners went 7 days without a
 * change or a confirmation, the automatic banner takes their place and the shop's webmaster gets one
 * task to change or confirm them. A change or a confirmation hands the homepage back.
 */
class CheckWebsiteHomepageBanners
{
    use AsAction;

    public const string TASK_KIND = 'homepage_banners_stale';

    public const int WARNING_DAYS = 2;

    public function handle(Website $website): void
    {
        if (!$website->storefront || GetRunningWebpageAbTest::run($website->storefront_id)) {
            return;
        }

        $settings = $website->settings ?? [];
        $changed  = false;
        $stale    = [];
        $upcoming = [];

        foreach (WebsiteFeaturedLineAudienceEnum::cases() as $audience) {
            if (!data_get($settings, 'homepage_banners.'.$audience->value.'.watched_since')) {
                data_set($settings, 'homepage_banners.'.$audience->value.'.watched_since', now()->toIso8601String());
                $website->update(['settings' => $settings]);
                $website->refresh();
            }

            $state       = GetWebsiteHomepageBannerState::run($website, $audience);
            $isAutomatic = (bool) data_get($settings, 'homepage_banners.'.$audience->value.'.automatic_since');
            $hasLines    = (bool) GetWebsiteFeaturedLines::run($website, $audience);

            if ($state['is_stale'] && $hasLines && !$isAutomatic) {
                data_set($settings, 'homepage_banners.'.$audience->value.'.automatic_since', now()->toIso8601String());
                $changed = true;
            } elseif ((!$state['is_stale'] || !$hasLines) && $isAutomatic) {
                data_set($settings, 'homepage_banners.'.$audience->value.'.automatic_since', null);
                $changed = true;
            }

            if ($state['is_stale'] && $hasLines) {
                $stale[] = $audience;
            } elseif ($hasLines && $state['has_hand_banner'] && $state['stale_from'] && $state['stale_from']->lte(now()->addDays(self::WARNING_DAYS))) {
                $upcoming[] = ['audience' => $audience, 'from' => $state['stale_from']];
            }
        }

        if ($changed) {
            $website->update(['settings' => $settings]);
            BreakWebpageCache::run($website->storefront);
        }

        if ($stale || $upcoming) {
            $this->remindWebmaster($website, $stale, $upcoming);
        }
    }

    /**
     * One task per website, from two days before the switch: it says which homepages already show the
     * automatic banner and which will, and when.
     *
     * @param  array<int, WebsiteFeaturedLineAudienceEnum>  $audiences
     * @param  array<int, array{audience: WebsiteFeaturedLineAudienceEnum, from: \Illuminate\Support\Carbon}>  $upcoming
     */
    public function remindWebmaster(Website $website, array $audiences, array $upcoming = []): ?StaffTask
    {
        $openTask = StaffTask::open()
            ->where('data->kind', self::TASK_KIND)
            ->where('data->website_id', $website->id)
            ->first();

        if ($openTask) {
            return $openTask;
        }

        $shop       = $website->shop;
        $shopkeeper = User::where('id', data_get($shop->settings, 'catalog.shopkeeper_in_charge_id'))->where('status', true)->first();
        $assignment = $shopkeeper && StaffTask::canBeAssigned($shopkeeper) ? ['assignee_id' => $shopkeeper->id] : ['department' => 'webmaster'];

        $labels = WebsiteFeaturedLineAudienceEnum::labels();
        $lines  = [];

        if ($audiences) {
            $lines[] = __('Nobody changed or confirmed these homepage banners for :days days, so the automatic banner (trending, seasonal, best-selling and new lines in stock) is showing instead: :homepages. Change the banners, or open Website > Homepage lines and confirm them; either brings your banners back.', [
                'days'      => GetWebsiteHomepageBannerState::STALE_DAYS,
                'homepages' => implode(', ', array_map(fn (WebsiteFeaturedLineAudienceEnum $audience) => $labels[$audience->value], $audiences)),
            ]);
        }

        foreach ($upcoming as $soon) {
            $lines[] = __(':homepage: the automatic banner replaces your banners on :date unless you change them or confirm them in Website > Homepage lines.', [
                'homepage' => $labels[$soon['audience']->value],
                'date'     => $soon['from']->isoFormat('D MMM'),
            ]);
        }

        return StoreStaffTask::run(GetAikuAssistant::run($website->group_id), [
            'subject'     => __('Change the homepage banners of :website', ['website' => $website->name]),
            'description' => implode("\n\n", $lines),
            ...$assignment,
            'data'        => ['kind' => self::TASK_KIND, 'website_id' => $website->id, 'shop_id' => $shop->id],
        ]);
    }
}
