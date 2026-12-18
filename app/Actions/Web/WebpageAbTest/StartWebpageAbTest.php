<?php

namespace App\Actions\Web\WebpageAbTest;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebEditAuthorisation;
use App\Actions\Web\Webpage\BreakWebpageCache;
use App\Enums\Web\WebpageAbTest\WebpageAbTestStateEnum;
use App\Models\Web\WebpageAbTestVariant;
use App\Models\Catalogue\Shop;
use App\Models\Web\WebpageAbTest;
use App\Models\Web\Website;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use Lorisleiva\Actions\ActionRequest;
use Throwable;

class StartWebpageAbTest extends OrgAction
{
    use WithWebEditAuthorisation;
    use WithWebpageAbTestScope;

    public const int MAX_ARMS_PER_WEBSITE = 8;

    public function handle(WebpageAbTest $test): WebpageAbTest
    {
        if ($test->state !== WebpageAbTestStateEnum::DRAFT) {
            throw ValidationException::withMessages(['state' => __('Only a draft test can be started.')]);
        }

        SyncWebpageAbTestEdgeRules::ensureCanSplitVisitorsHere();

        $unpublished = $test->variants()->with('sourceWebpage')->get()
            ->filter(fn ($variant) => !$variant->is_control && !Arr::get($variant->sourceWebpage?->published_layout ?? [], 'web_blocks'))
            ->pluck('label');

        if ($unpublished->isNotEmpty()) {
            throw ValidationException::withMessages(['state' => __('Publish the page of each version first: :versions', ['versions' => $unpublished->implode(', ')])]);
        }

        $runningArms = WebpageAbTestVariant::whereHas('test', fn ($query) => $query->where('website_id', $test->website_id)->where('state', WebpageAbTestStateEnum::RUNNING))->count();
        if ($runningArms + $test->variants()->count() > self::MAX_ARMS_PER_WEBSITE) {
            throw ValidationException::withMessages(['state' => __('Cloudflare allows :max versions running at once on a website. Stop another test first.', ['max' => self::MAX_ARMS_PER_WEBSITE])]);
        }

        $test->update([
            'state'      => WebpageAbTestStateEnum::RUNNING,
            'started_at' => now(),
        ]);
        GetRunningWebpageAbTest::forget($test->webpage_id);

        try {
            SyncWebpageAbTestEdgeRules::run($test->website);
        } catch (Throwable $exception) {
            $test->update([
                'state'      => WebpageAbTestStateEnum::DRAFT,
                'started_at' => null,
            ]);
            GetRunningWebpageAbTest::forget($test->webpage_id);

            throw ValidationException::withMessages([
                'state' => __('Cloudflare did not accept the split, so the test was not started: :error', ['error' => $exception->getMessage()]),
            ]);
        }

        BreakWebpageCache::run($test->webpage);

        return $test->refresh();
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }

    public function asController(Shop $shop, Website $website, WebpageAbTest $webpageAbTest, ActionRequest $request): WebpageAbTest
    {
        $this->ensureWebpageAbTestScope($shop, $website, $webpageAbTest);
        $this->initialisationFromShop($shop, $request);

        return $this->handle($webpageAbTest);
    }
}
