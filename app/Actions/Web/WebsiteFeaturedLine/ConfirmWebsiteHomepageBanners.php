<?php

namespace App\Actions\Web\WebsiteFeaturedLine;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebEditAuthorisation;
use App\Actions\Traits\WithSettingsHistory;
use App\Actions\Web\Webpage\BreakWebpageCache;
use App\Enums\Tasks\StaffTaskStatusEnum;
use App\Enums\Web\WebsiteFeaturedLine\WebsiteFeaturedLineAudienceEnum;
use App\Models\Catalogue\Shop;
use App\Models\Tasks\StaffTask;
use App\Models\Web\Website;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

/**
 * The webmaster confirms the hand-made banners of a homepage are still right: they show again, and
 * the 7 days start over.
 */
class ConfirmWebsiteHomepageBanners extends OrgAction
{
    use WithWebEditAuthorisation;
    use WithWebsiteFeaturedLineScope;
    use WithSettingsHistory;

    public function handle(Website $website, WebsiteFeaturedLineAudienceEnum $audience): Website
    {
        $settings    = $website->settings ?? [];
        $wasAutomatic = (bool) data_get($settings, 'homepage_banners.'.$audience->value.'.automatic_since');

        data_set($settings, 'homepage_banners.'.$audience->value.'.confirmed_at', now()->toIso8601String());
        data_set($settings, 'homepage_banners.'.$audience->value.'.automatic_since', null);
        $this->updateSettings($website, $settings);

        if ($wasAutomatic && $website->storefront) {
            BreakWebpageCache::run($website->storefront);
        }

        $stillStale = collect(WebsiteFeaturedLineAudienceEnum::cases())
            ->contains(fn (WebsiteFeaturedLineAudienceEnum $other) => GetWebsiteHomepageBannerState::isAutomatic($website, $other));

        if (!$stillStale) {
            StaffTask::open()
                ->where('data->kind', CheckWebsiteHomepageBanners::TASK_KIND)
                ->where('data->website_id', $website->id)
                ->update(['status' => StaffTaskStatusEnum::DONE, 'closed_at' => now()]);
        }

        return $website;
    }

    public function rules(): array
    {
        return [
            'audience' => ['required', Rule::enum(WebsiteFeaturedLineAudienceEnum::class)],
        ];
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }

    public function asController(Shop $shop, Website $website, ActionRequest $request): Website
    {
        $this->ensureWebsiteFeaturedLineScope($shop, $website);
        $this->initialisationFromShop($shop, $request);

        return $this->handle($website, WebsiteFeaturedLineAudienceEnum::from($this->validatedData['audience']));
    }
}
