<?php

namespace App\Actions\Web\WebpageAbTest;

use App\Actions\Web\Website\Analytics\RecordWebsiteHit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class RecordWebpageAbTestClicks
{
    use AsAction;

    /**
     * @param  array<string, int>  $clicks  clicks per block of the tested page, keyed by block position and type
     */
    public function handle(string $visitorUuid, int $testId, array $clicks): int
    {
        $clicks = array_filter(
            $clicks,
            fn ($count, $key) => is_string($key) && preg_match('/^\d{1,3}:[a-z0-9_-]{1,60}$/', $key) && is_int($count) && $count > 0 && $count <= 200,
            ARRAY_FILTER_USE_BOTH
        );

        if (!$clicks) {
            return 0;
        }

        $exposure = DB::table('webpage_ab_test_exposures')
            ->where('webpage_ab_test_id', $testId)
            ->where('visitor_uuid', $visitorUuid)
            ->first(['id', 'clicks']);

        if (!$exposure) {
            return 0;
        }

        $stored = json_decode($exposure->clicks ?: '{}', true) ?: [];
        foreach ($clicks as $key => $count) {
            $stored[$key] = ($stored[$key] ?? 0) + $count;
        }

        return DB::table('webpage_ab_test_exposures')->where('id', $exposure->id)->update([
            'clicks'        => json_encode(array_slice($stored, 0, 100, true)),
            'number_clicks' => DB::raw('number_clicks + '.array_sum($clicks)),
            'updated_at'    => now(),
        ]);
    }

    public function rules(): array
    {
        return [
            'test_id' => ['required', 'integer'],
            'clicks'  => ['required', 'array', 'max:50'],
        ];
    }

    public function asController(ActionRequest $request): void
    {
        $visitorUuid = (string) $request->cookie(RecordWebsiteHit::VISITOR_COOKIE);

        if (!Str::isUuid($visitorUuid)) {
            return;
        }

        $this->handle($visitorUuid, (int) $request->validated('test_id'), (array) $request->validated('clicks'));
    }
}
