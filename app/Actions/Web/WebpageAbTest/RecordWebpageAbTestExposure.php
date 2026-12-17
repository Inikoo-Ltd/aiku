<?php

namespace App\Actions\Web\WebpageAbTest;

use App\Enums\Web\WebpageAbTest\WebpageAbTestDeviceClassEnum;
use App\Models\Web\WebpageAbTestExposure;
use App\Models\Web\WebsiteVisitor;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

class RecordWebpageAbTestExposure
{
    use AsAction;

    /**
     * Records the arm a browser was shown, as the page itself reported it. The first arm seen is kept:
     * the cookie pins later visits to it, so a different arm later is a stale copy, never a switch.
     *
     * @param  array{id?: mixed, variant?: mixed}  $abTest
     */
    public function handle(WebsiteVisitor $visitor, string $visitorUuid, array $abTest): ?WebpageAbTestExposure
    {
        $testId = (int) ($abTest['id'] ?? 0);
        $code   = (string) ($abTest['variant'] ?? '');

        $runningTest = $testId ? GetRunningWebpageAbTest::make()->forTestId($testId) : null;
        $variant     = $runningTest['variants'][$code] ?? null;

        if (!$variant) {
            return null;
        }

        DB::table('webpage_ab_test_exposures')->insertOrIgnore([
            'webpage_ab_test_id'         => $testId,
            'webpage_ab_test_variant_id' => $variant['id'],
            'visitor_uuid'               => $visitorUuid,
            'website_visitor_id'         => $visitor->id,
            'web_user_id'                => $visitor->web_user_id,
            'device_class'               => WebpageAbTestDeviceClassEnum::fromBrowserDevice($visitor->device_type)->value,
            'is_new_visitor'             => $visitor->is_new_visitor,
            'clicks'                     => '{}',
            'first_exposed_at'           => now(),
            'created_at'                 => now(),
            'updated_at'                 => now(),
        ]);

        return WebpageAbTestExposure::where('webpage_ab_test_id', $testId)->where('visitor_uuid', $visitorUuid)->first();
    }
}
