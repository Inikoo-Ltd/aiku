<?php

namespace App\Actions\Web\WebpageAbTest\UI;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebAuthorisation;
use App\Actions\Web\WebpageAbTest\GetWebpageAbTestResults;
use App\Actions\Web\WebpageAbTest\WithWebpageAbTestScope;
use App\Enums\Web\WebpageAbTest\WebpageAbTestDeviceClassEnum;
use App\Enums\Web\WebpageAbTest\WebpageAbTestDeviceScopeEnum;
use App\Enums\Web\WebpageAbTest\WebpageAbTestStateEnum;
use App\Models\Catalogue\Shop;
use App\Models\SysAdmin\Organisation;
use App\Models\Web\WebpageAbTest;
use App\Models\Web\WebpageAbTestVariant;
use App\Models\Web\Website;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowWebpageAbTest extends OrgAction
{
    use WithWebAuthorisation;
    use WithWebpageAbTestScope;

    public function handle(WebpageAbTest $test): WebpageAbTest
    {
        return $test->load(['variants.sourceWebpage', 'webpage', 'website']);
    }

    public function asController(Organisation $organisation, Shop $shop, Website $website, WebpageAbTest $webpageAbTest, ActionRequest $request): WebpageAbTest
    {
        $this->ensureWebpageAbTestScope($shop, $website, $webpageAbTest);
        $this->initialisationFromShop($shop, $request);

        return $this->handle($webpageAbTest);
    }

    public function htmlResponse(WebpageAbTest $test, ActionRequest $request): Response
    {
        $routeParameters = $request->route()->originalParameters();
        $modelParameters = ['shop' => $test->shop_id, 'website' => $test->website_id, 'webpageAbTest' => $test->id];

        return Inertia::render(
            'Websites/WebpageAbTest',
            [
                'title'       => $test->name,
                'breadcrumbs' => IndexWebpageAbTests::make()->getBreadcrumbs($routeParameters, $test->name),
                'pageHead'    => [
                    'title' => $test->name,
                    'model' => __('A/B test'),
                    'icon'  => [
                        'title' => __('A/B test'),
                        'icon'  => 'fal fa-flask',
                    ],
                ],
                'test'        => [
                    'id'           => $test->id,
                    'name'         => $test->name,
                    'state'        => $test->state->value,
                    'state_label'  => WebpageAbTestStateEnum::labels()[$test->state->value],
                    'device_scope' => WebpageAbTestDeviceScopeEnum::labels()[$test->device_scope->value],
                    'minimum_days' => $test->minimum_days,
                    'minimum_new_visitors_per_variant' => $test->minimum_new_visitors_per_variant,
                    'started_at'   => $test->started_at,
                    'stopped_at'   => $test->stopped_at,
                    'winner_variant_id' => $test->winner_variant_id,
                    'webpage'      => [
                        'title' => $test->webpage->title,
                        'url'   => $test->webpage->getCanonicalUrl(),
                    ],
                    'variants'     => $test->variants->map(fn (WebpageAbTestVariant $variant) => [
                        'id'              => $variant->id,
                        'code'            => $variant->code,
                        'label'           => $variant->label,
                        'is_control'      => $variant->is_control,
                        'traffic_percent' => $variant->traffic_percent,
                        'source_title'    => $variant->sourceWebpage?->title,
                        'source_url'      => $variant->sourceWebpage?->getCanonicalUrl(),
                    ])->values(),
                ],
                'devices'     => [
                    ['value' => GetWebpageAbTestResults::ALL_DEVICES, 'label' => __('All devices')],
                    ...collect(WebpageAbTestDeviceClassEnum::labels())->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all(),
                ],
                'results'     => $test->started_at ? GetWebpageAbTestResults::run($test) : null,
                'canEdit'     => $this->canEdit,
                'startRoute'  => ['name' => 'grp.models.shop.website.ab_test.start', 'parameters' => $modelParameters],
                'stopRoute'   => ['name' => 'grp.models.shop.website.ab_test.stop', 'parameters' => $modelParameters],
            ]
        );
    }
}
