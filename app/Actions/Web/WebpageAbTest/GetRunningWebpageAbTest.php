<?php

namespace App\Actions\Web\WebpageAbTest;

use App\Enums\Web\WebpageAbTest\WebpageAbTestStateEnum;
use App\Models\Web\WebpageAbTest;
use Illuminate\Support\Facades\Cache;
use Lorisleiva\Actions\Concerns\AsAction;

class GetRunningWebpageAbTest
{
    use AsAction;

    public const int CACHE_SECONDS = 300;

    public static function cacheKey(int $webpageId): string
    {
        return 'webpage_ab_test_running_'.$webpageId;
    }

    public static function forget(int $webpageId): void
    {
        Cache::forget(self::cacheKey($webpageId));
    }

    /**
     * @return array{id: int, variants: array<string, array{id: int, is_control: bool, source_webpage_id: int|null}>}|null
     */
    public function forTestId(int $testId): ?array
    {
        $webpageId = Cache::remember('webpage_ab_test_webpage_'.$testId, self::CACHE_SECONDS, fn () => WebpageAbTest::where('id', $testId)->value('webpage_id'));

        if (!$webpageId) {
            return null;
        }

        $runningTest = $this->handle((int) $webpageId);

        return $runningTest && $runningTest['id'] === $testId ? $runningTest : null;
    }

    /**
     * @return array{id: int, variants: array<string, array{id: int, is_control: bool, source_webpage_id: int|null}>}|null
     */
    public function handle(int $webpageId): ?array
    {
        return Cache::remember(self::cacheKey($webpageId), self::CACHE_SECONDS, fn () => ['test' => $this->find($webpageId)])['test'];
    }

    private function find(int $webpageId): ?array
    {
        $test = WebpageAbTest::where('webpage_id', $webpageId)
            ->where('state', WebpageAbTestStateEnum::RUNNING)
            ->with('variants')
            ->first();

        if (!$test) {
            return null;
        }

        $variants = [];
        foreach ($test->variants as $variant) {
            $variants[$variant->code] = [
                'id'                => $variant->id,
                'is_control'        => $variant->is_control,
                'source_webpage_id' => $variant->source_webpage_id,
            ];
        }

        return [
            'id'       => $test->id,
            'variants' => $variants,
        ];
    }
}
