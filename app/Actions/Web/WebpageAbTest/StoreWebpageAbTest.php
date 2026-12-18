<?php

namespace App\Actions\Web\WebpageAbTest;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebEditAuthorisation;
use App\Enums\Web\Webpage\WebpageSubTypeEnum;
use App\Enums\Web\WebpageAbTest\WebpageAbTestDeviceScopeEnum;
use App\Enums\Web\WebpageAbTest\WebpageAbTestStateEnum;
use App\Models\Catalogue\Shop;
use App\Models\Web\WebpageAbTest;
use App\Models\Web\Website;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;
use Symfony\Component\HttpFoundation\Response;

class StoreWebpageAbTest extends OrgAction
{
    use WithWebEditAuthorisation;
    use WithWebpageAbTestScope;

    public const array CODES = ['a', 'b', 'c', 'd', 'e'];

    private Website $website;

    public function handle(Website $website, array $modelData): WebpageAbTest
    {
        return DB::transaction(function () use ($website, $modelData) {
            /** @var WebpageAbTest $test */
            $test = WebpageAbTest::create([
                'group_id'        => $website->group_id,
                'organisation_id' => $website->organisation_id,
                'shop_id'         => $website->shop_id,
                'website_id'      => $website->id,
                'webpage_id'      => $modelData['webpage_id'],
                'name'            => $modelData['name'],
                'state'           => WebpageAbTestStateEnum::DRAFT,
                'device_scope'    => Arr::get($modelData, 'device_scope', WebpageAbTestDeviceScopeEnum::ALL->value),
                'minimum_days'    => Arr::get($modelData, 'minimum_days', 28),
            ]);

            foreach (array_values($modelData['variants']) as $index => $variant) {
                $test->variants()->create([
                    'code'              => self::CODES[$index],
                    'label'             => $variant['label'],
                    'is_control'        => $index === 0,
                    'traffic_percent'   => $variant['traffic_percent'],
                    'source_webpage_id' => $index === 0 ? null : $variant['source_webpage_id'],
                ]);
            }

            return $test->refresh();
        });
    }

    public function rules(): array
    {
        $webpageOfWebsite = Rule::exists('webpages', 'id')->where('website_id', $this->website->id)->whereNull('deleted_at');

        return [
            'name'                         => ['required', 'string', 'max:255'],
            'webpage_id'                   => ['required', 'integer', $webpageOfWebsite],
            'device_scope'                 => ['sometimes', Rule::enum(WebpageAbTestDeviceScopeEnum::class)],
            'minimum_days'                 => ['sometimes', 'integer', 'min:7', 'max:180'],
            'variants'                     => ['required', 'array', 'min:2', 'max:'.count(self::CODES)],
            'variants.*.label'             => ['required', 'string', 'max:255'],
            'variants.*.traffic_percent'   => ['required', 'integer', 'min:1', 'max:99'],
            'variants.*.source_webpage_id' => [
                'nullable',
                'integer',
                Rule::exists('webpages', 'id')->where('website_id', $this->website->id)->where('sub_type', WebpageSubTypeEnum::ADS_TESTING->value)->whereNull('deleted_at'),
            ],
        ];
    }

    public function afterValidator(Validator $validator): void
    {
        $variants = array_values((array) $this->get('variants', []));

        if (array_sum(array_map(fn ($variant) => (int) Arr::get($variant, 'traffic_percent'), $variants)) !== 100) {
            $validator->errors()->add('variants', __('The traffic of all versions must add up to 100%.'));
        }

        foreach (array_slice($variants, 1, null, true) as $index => $variant) {
            if (!Arr::get($variant, 'source_webpage_id')) {
                $validator->errors()->add("variants.$index.source_webpage_id", __('Choose the page this version shows.'));
            }
        }

        $webpageId = (int) $this->get('webpage_id');
        if ($webpageId && WebpageAbTest::where('webpage_id', $webpageId)->whereIn('state', [WebpageAbTestStateEnum::DRAFT, WebpageAbTestStateEnum::RUNNING])->exists()) {
            $validator->errors()->add('webpage_id', __('This page already has a test that is not stopped.'));
        }
    }

    public function htmlResponse(WebpageAbTest $test): Response
    {
        return Redirect::route('grp.org.shops.show.web.ab_tests.show', [
            'organisation'  => $test->organisation->slug,
            'shop'          => $test->shop->slug,
            'website'       => $test->website->slug,
            'webpageAbTest' => $test->id,
        ]);
    }

    public function asController(Shop $shop, Website $website, ActionRequest $request): WebpageAbTest
    {
        $this->ensureWebpageAbTestScope($shop, $website);
        $this->website = $website;
        $this->initialisationFromShop($shop, $request);

        return $this->handle($website, $this->validatedData);
    }

    public function action(Website $website, array $modelData): WebpageAbTest
    {
        $this->asAction = true;
        $this->website  = $website;
        $this->initialisationFromShop($website->shop, $modelData);

        return $this->handle($website, $this->validatedData);
    }
}
