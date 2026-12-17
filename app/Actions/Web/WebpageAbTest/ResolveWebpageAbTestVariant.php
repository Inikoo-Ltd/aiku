<?php

namespace App\Actions\Web\WebpageAbTest;

use Illuminate\Http\Request;
use Lorisleiva\Actions\Concerns\AsAction;

class ResolveWebpageAbTestVariant
{
    use AsAction;

    public const string HEADER = 'X-Aiku-Ab';

    public const string QUERY = 'aiku_ab';

    /**
     * The edge puts the arm in the aiku_ab query argument; Varnish moves it to the X-Aiku-Ab header,
     * hashes it and strips it from the URL, for logged-out people only. Outside production, where there
     * is no Varnish, the query argument is read instead.
     *
     * @return array{test_id: int, code: string, variant_id: int, is_control: bool, source_webpage_id: int|null}|null
     */
    public function handle(int $webpageId, Request $request): ?array
    {
        $arm = $request->header(self::HEADER);
        if ($arm === null && !app()->isProduction()) {
            $arm = $request->query(self::QUERY);
        }

        if (!is_string($arm)) {
            return null;
        }

        if (!preg_match('/^(\d{1,9})-([a-e])$/', $arm, $matches)) {
            return null;
        }

        $runningTest = GetRunningWebpageAbTest::run($webpageId);

        if (!$runningTest || $runningTest['id'] !== (int) $matches[1]) {
            return null;
        }

        $variant = $runningTest['variants'][$matches[2]] ?? null;

        if (!$variant) {
            return null;
        }

        return [
            'test_id'           => $runningTest['id'],
            'code'              => $matches[2],
            'variant_id'        => $variant['id'],
            'is_control'        => $variant['is_control'],
            'source_webpage_id' => $variant['is_control'] ? null : $variant['source_webpage_id'],
        ];
    }
}
