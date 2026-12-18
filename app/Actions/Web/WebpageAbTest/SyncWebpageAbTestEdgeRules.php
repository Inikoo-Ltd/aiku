<?php

namespace App\Actions\Web\WebpageAbTest;

use App\Enums\Web\WebpageAbTest\WebpageAbTestDeviceScopeEnum;
use App\Enums\Web\WebpageAbTest\WebpageAbTestStateEnum;
use App\Models\Web\WebpageAbTest;
use App\Models\Web\Website;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use RuntimeException;

/**
 * Writes one Cloudflare URL rewrite rule per arm of every running test of the website, so each arm
 * gets its own edge copy of the tested page (Free plans have no custom cache key). Rules this action
 * did not write are kept as they are.
 */
class SyncWebpageAbTestEdgeRules
{
    use AsAction;

    public const string RULE_DESCRIPTION_PREFIX = 'aiku iris: A/B test ';

    public const string COOKIE_PREFIX = 'iris_ab_';

    public const array NON_PEOPLE_USER_AGENT_PARTS = [
        'bot', 'crawl', 'spider', 'scrap', 'slurp', 'python', 'curl', 'wget', 'go-http', 'java/', 'node-fetch', 'axios',
        'php-requests', 'libwww', 'okhttp', 'headless', 'chatgpt-user', 'perplexity-user', 'meta-externalagent',
        'facebookexternalhit', 'importer', 'google', 'bing', 'yandex', 'baidu', 'duckduck', 'aiku-cache-warmer',
        'applebot', 'seznam', 'petalbot', 'yeti', 'sogou', 'qwant', 'aikusiteauditbot',
    ];

    public const int GOOGLE_ASN = 15169;

    private string $apiToken;

    public static function canSplitVisitorsHere(): bool
    {
        return app()->isProduction() || app()->runningUnitTests();
    }

    public static function ensureCanSplitVisitorsHere(): void
    {
        if (!self::canSplitVisitorsHere()) {
            throw ValidationException::withMessages(['state' => __('Visitors are split only on the live websites, never from a local or staging copy.')]);
        }
    }

    public function handle(Website $website): array
    {
        if (!self::canSplitVisitorsHere()) {
            throw new RuntimeException(__('Visitors are split only on the live websites, never from a local or staging copy.'));
        }

        if (!$website->cloudflare_zone_id || !$website->cloudflare_token) {
            throw new RuntimeException(__('This website has no Cloudflare zone and token, so its visitors cannot be split.'));
        }

        $this->apiToken = decrypt($website->cloudflare_token);

        $entrypoint = $this->client()->get("/zones/$website->cloudflare_zone_id/rulesets/phases/http_request_transform/entrypoint");
        $entrypoint->throw();

        $otherRules = array_values(array_filter(
            $entrypoint->json('result.rules', []),
            fn (array $rule) => !str_starts_with($rule['description'] ?? '', self::RULE_DESCRIPTION_PREFIX)
        ));

        $rules = array_map(
            fn (array $rule) => array_intersect_key($rule, array_flip(['action', 'action_parameters', 'description', 'enabled', 'expression'])),
            [...$otherRules, ...$this->testRules($website)]
        );

        $update = $this->client()->put("/zones/$website->cloudflare_zone_id/rulesets/phases/http_request_transform/entrypoint", [
            'rules' => $rules,
        ]);
        $update->throw();

        return $rules;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function testRules(Website $website): array
    {
        $host = parse_url((string) ($website->storefront?->canonical_url ?? $website->getUrl()), PHP_URL_HOST);

        $rules = WebpageAbTest::where('website_id', $website->id)
            ->where('state', WebpageAbTestStateEnum::RUNNING)
            ->with(['variants', 'webpage'])
            ->orderBy('id')
            ->get()
            ->flatMap(fn (WebpageAbTest $test) => $this->rulesForTest($test, (string) $host));

        return $rules->values()->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function rulesForTest(WebpageAbTest $test, string $host): array
    {
        $path   = parse_url((string) $test->webpage->canonical_url, PHP_URL_PATH) ?: '/';
        $cookie = self::COOKIE_PREFIX.$test->id;

        $audience = implode(' and ', array_filter([
            '(http.host eq "'.$host.'")',
            '(http.request.method in {"GET" "HEAD"})',
            '(http.request.uri.path eq "'.addcslashes($path, '"\\').'")',
            '(not http.cookie contains "iris_vua")',
            '(ip.src.asnum ne '.self::GOOGLE_ASN.')',
            '(not ('.implode(' or ', array_map(fn ($part) => 'lower(http.user_agent) contains "'.$part.'"', self::NON_PEOPLE_USER_AGENT_PARTS)).'))',
            $this->deviceExpression($test->device_scope),
        ]));

        $rules = [];
        $from  = 0;
        foreach ($test->variants as $variant) {
            $to = $from + $variant->traffic_percent;

            $rules[] = [
                'description'       => self::RULE_DESCRIPTION_PREFIX.$test->id.' arm '.$variant->code.' ('.$variant->traffic_percent.'%), HELP-5338',
                'enabled'           => true,
                'action'            => 'rewrite',
                'expression'        => $audience.' and (http.cookie contains "'.$cookie.'='.$variant->code.'"'
                    .' or (not http.cookie contains "'.$cookie.'="'
                    .' and hash_in_range(0, 100, cf.random_seed) in {'.$from.'..'.($to - 1).'}))',
                'action_parameters' => [
                    'uri' => [
                        'query' => [
                            'expression' => 'concat('.$this->strippedQueryExpression().', "&'.ResolveWebpageAbTestVariant::QUERY.'='.$test->id.'-'.$variant->code.'")',
                        ],
                    ],
                ],
            ];

            $from = $to;
        }

        return $rules;
    }

    public function deviceExpression(WebpageAbTestDeviceScopeEnum $scope): ?string
    {
        return match ($scope) {
            WebpageAbTestDeviceScopeEnum::ALL     => null,
            WebpageAbTestDeviceScopeEnum::MOBILE  => '(lower(http.user_agent) contains "mobi")',
            WebpageAbTestDeviceScopeEnum::DESKTOP => '(not (lower(http.user_agent) contains "mobi" or lower(http.user_agent) contains "ipad" or lower(http.user_agent) contains "tablet" or lower(http.user_agent) contains "android"))',
        };
    }

    /**
     * The same remove_query_args() as the edge-cache recipe's tracking rule, plus aiku_ab itself: the arm
     * rule's rewrite replaces the query, so it must drop what the tracking rule drops.
     */
    public function strippedQueryExpression(): string
    {
        $recipe     = json_decode((string) file_get_contents(base_path('devops/cloudflare/edge-cache-rules.json')), true);
        $expression = (string) data_get($recipe, 'http_request_transform.rules.0.action_parameters.uri.query.expression');

        if (!str_starts_with($expression, 'remove_query_args(http.request.uri.query') || !str_ends_with($expression, ')')) {
            throw new RuntimeException('The edge-cache recipe has no tracking parameter rule to copy.');
        }

        return substr($expression, 0, -1).', "'.ResolveWebpageAbTestVariant::QUERY.'")';
    }

    protected function client(): PendingRequest
    {
        return Http::withToken($this->apiToken)
            ->baseUrl('https://api.cloudflare.com/client/v4')
            ->acceptJson()
            ->timeout(20);
    }
}
