<?php

namespace App\Actions\Web\WebpageAbTest;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebEditAuthorisation;
use App\Actions\Web\Webpage\BreakWebpageCache;
use App\Enums\Web\WebpageAbTest\WebpageAbTestStateEnum;
use App\Models\Catalogue\Shop;
use App\Models\Web\WebpageAbTest;
use App\Models\Web\Website;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use Lorisleiva\Actions\ActionRequest;
use Throwable;

class StopWebpageAbTest extends OrgAction
{
    use WithWebEditAuthorisation;
    use WithWebpageAbTestScope;

    private WebpageAbTest $webpageAbTest;

    public function handle(WebpageAbTest $test, array $modelData = []): WebpageAbTest
    {
        if ($test->state !== WebpageAbTestStateEnum::RUNNING) {
            throw ValidationException::withMessages(['state' => __('Only a running test can be stopped.')]);
        }

        SyncWebpageAbTestEdgeRules::ensureCanSplitVisitorsHere();

        $test->update([
            'state'             => WebpageAbTestStateEnum::STOPPED,
            'stopped_at'        => now(),
            'winner_variant_id' => $modelData['winner_variant_id'] ?? null,
        ]);
        GetRunningWebpageAbTest::forget($test->webpage_id);

        try {
            SyncWebpageAbTestEdgeRules::run($test->website);
        } catch (Throwable $exception) {
            $test->update([
                'state'             => WebpageAbTestStateEnum::RUNNING,
                'stopped_at'        => null,
                'winner_variant_id' => null,
            ]);
            GetRunningWebpageAbTest::forget($test->webpage_id);

            throw ValidationException::withMessages([
                'state' => __('Cloudflare did not remove the split, so the test keeps running: :error', ['error' => $exception->getMessage()]),
            ]);
        }

        BreakWebpageCache::run($test->webpage);

        return $test->refresh();
    }

    public function rules(): array
    {
        return [
            'winner_variant_id' => ['nullable', 'integer', Rule::exists('webpage_ab_test_variants', 'id')->where('webpage_ab_test_id', $this->webpageAbTest->id)],
        ];
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }

    public function asController(Shop $shop, Website $website, WebpageAbTest $webpageAbTest, ActionRequest $request): WebpageAbTest
    {
        $this->ensureWebpageAbTestScope($shop, $website, $webpageAbTest);
        $this->webpageAbTest = $webpageAbTest;
        $this->initialisationFromShop($shop, $request);

        return $this->handle($webpageAbTest, $this->validatedData);
    }
}
