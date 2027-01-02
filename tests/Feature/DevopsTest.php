<?php

use App\Actions\DevOps\MonitorDatabaseReplicas;
use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Actions\DevOps\AnnounceMaintenance;
use App\Actions\DevOps\SendDeveloperAlert;
use App\Actions\Tasks\GetAikuAssistant;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;
use App\Events\AppVersionWebsocketEvent;
use App\Events\MaintenanceNoticeWebsocketEvent;
use App\Enums\Web\Website\WebsiteStateEnum;
use App\Enums\Web\Website\WebsiteTypeEnum;
use App\Models\DevOps\AppDeployment;
use App\Models\DevOps\WebsiteHealthLog;
use App\Models\Web\Webpage;
use App\Models\Web\Website;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

require_once __DIR__.'/../Support/MobileApiHelpers.php';

beforeAll(function () {
    loadDBWithShop();
});

beforeEach(function () {
    $this->alerts = recordDeveloperAlerts();
});

it('logs success and does NOT send notification when website is up', function () {
    Http::fake([
        'https://example.test' => Http::response('OK'),
    ]);

    $this->artisan('monitor:webpage-uptime', ['url' => 'https://example.test'])
        ->assertSuccessful();

    $this->assertDatabaseMissing('website_health_logs', [
        'url'   => 'https://example.test',
        'is_up' => true,
    ]);

    expect($this->alerts)->toHaveCount(0);
});

it('logs failure and sends alert notification when website returns 500', function () {
    $deployment = AppDeployment::create([
        'commit_hash' => 'dummy123',
    ]);

    WebsiteHealthLog::create([
        'url'           => 'https://example.test',
        'is_up'         => false,
        'error_message' => 'Earlier failed check',
    ]);

    Http::fake([
        'https://example.test'                 => Http::response('Error', 500),
    ]);

    $this->artisan('monitor:webpage-uptime', ['url' => 'https://example.test'])
        ->assertSuccessful();

    $this->assertDatabaseHas('website_health_logs', [
        'url'                  => 'https://example.test',
        'is_up'                => false,
        'status_code'          => 500,
        'error_message'        => 'Received status code: 500',
        'last_deployment_date' => $deployment->created_at->format('Y-m-d H:i:s'),
    ]);

    expect($this->alerts)->toHaveCount(1)
        ->and($this->alerts[0])->toContain('Website Down Alert')->toContain('https://example.test')->toContain('500');
});

it('handles timeout and connection exceptions correctly', function () {
    $deployment = AppDeployment::create([
        'commit_hash' => 'dummy123',
    ]);

    WebsiteHealthLog::create([
        'url'           => 'https://example.test',
        'is_up'         => false,
        'error_message' => 'Earlier failed check',
    ]);

    Http::fake([
        'https://example.test'                 => function () {
            throw new \Illuminate\Http\Client\ConnectionException('Connection timed out');
        },
    ]);

    $this->artisan('monitor:webpage-uptime', ['url' => 'https://example.test'])
        ->assertSuccessful();

    $this->assertDatabaseHas('website_health_logs', [
        'url'                  => 'https://example.test',
        'is_up'                => false,
        'status_code'          => null,
        'error_message'        => 'Connection timed out',
        'last_deployment_date' => $deployment->created_at->format('Y-m-d H:i:s'),
    ]);

    expect($this->alerts)->toHaveCount(1)
        ->and($this->alerts[0])->toContain('Website Down Alert')->toContain('https://example.test')->toContain('Connection timed out');
});

it('alerts once when nightowl telemetry has stopped arriving', function () {
    Config::set('database.connections.nightowl.host', '127.0.0.1');
    Config::set('database.connections.nightowl.port', 1);
    Config::set('database.connections.nightowl.database', 'unreachable');
    DB::purge('nightowl');
    Cache::forget('monitor:nightowl_ingest:alerted');

    Http::fake();

    $this->artisan('monitor:nightowl_ingest')->assertFailed();

    expect($this->alerts)->toHaveCount(1)
        ->and($this->alerts[0])->toContain('NightOwl Ingest Alert');

    // A stalled agent stays stalled — the throttle keeps it to one alert per window.
    $this->artisan('monitor:nightowl_ingest')->assertFailed();

    expect($this->alerts)->toHaveCount(1);

    Cache::forget('monitor:nightowl_ingest:alerted');
});

it('resolves the nightowl agent buffer to an absolute path inside storage', function () {
    // A path outside storage/ sits in the deploy-rewritten anchor tree, where a
    // release unlinks the buffer under the running agent and telemetry silently stops.
    $path = config('nightowl.agent.sqlite_path');

    expect($path)->toStartWith(storage_path().DIRECTORY_SEPARATOR);
});

it('does NOT send notification for a single unconfirmed failure', function () {
    Http::fake([
        'https://isolated.test'                => Http::response('Error', 500),
    ]);

    $this->artisan('monitor:webpage-uptime', ['url' => 'https://isolated.test'])
        ->assertSuccessful();

    $this->assertDatabaseHas('website_health_logs', [
        'url'   => 'https://isolated.test',
        'is_up' => false,
    ]);

    expect($this->alerts)->toHaveCount(0);
});

it('monitors all active and migrated websites', function () {
    /** @noinspection PhpUnhandledExceptionInspection */
    [$organisation, , $shop] = createShop();

    /** @var Website $websiteUp */
    $websiteUp = Website::factory()->create([
        'shop_id'         => $shop->id,
        'organisation_id' => $organisation->id,
        'group_id'        => $organisation->group_id,
        'type'            => WebsiteTypeEnum::INFO,
        'state'           => WebsiteStateEnum::LIVE,
        'migrated'        => true,
        'status'          => true,
    ]);
    /** @var Webpage $webpageUp */
    $webpageUp = Webpage::factory()->create([
        'website_id'      => $websiteUp->id,
        'shop_id'         => $shop->id,
        'organisation_id' => $organisation->id,
        'group_id'        => $organisation->group_id,
        'canonical_url'   => 'https://up.test',
        'level'           => 0,
        'state'           => WebpageStateEnum::LIVE,
    ]);
    $websiteUp->update(['storefront_id' => $webpageUp->id]);

    /** @var Website $websiteDown */
    $websiteDown = Website::factory()->create([
        'shop_id'         => $shop->id,
        'organisation_id' => $organisation->id,
        'group_id'        => $organisation->group_id,
        'type'            => WebsiteTypeEnum::INFO,
        'state'           => WebsiteStateEnum::LIVE,
        'migrated'        => true,
        'status'          => true,
    ]);
    /** @var Webpage $webpageDown */
    $webpageDown = Webpage::factory()->create([
        'website_id'      => $websiteDown->id,
        'shop_id'         => $shop->id,
        'organisation_id' => $organisation->id,
        'group_id'        => $organisation->group_id,
        'canonical_url'   => 'https://down.test',
        'level'           => 0,
        'state'           => WebpageStateEnum::LIVE,
    ]);
    $websiteDown->update(['storefront_id' => $webpageDown->id]);

    Http::fake([
        'https://up.test'                      => Http::response('OK'),
        'https://down.test'                    => Http::response('Error', 500),
    ]);

    $this->artisan('monitor:websites')
        ->expectsOutput('Website https://up.test is up')
        ->expectsOutput('Website https://down.test is down')
        ->assertSuccessful();
});

it('can record a deployment via artisan command', function () {
    $commit = 'abc123456';

    $this->artisan('deploy:record-deployment', ['--commit' => $commit])
        ->expectsOutput("Deployment recorded successfully for commit $commit.")
        ->assertSuccessful();

    $this->assertDatabaseHas('app_deployments', [
        'commit_hash' => $commit,
    ]);
});

it('generates an AI change log and saves committers between deployments', function () {
    $previousHash = trim(exec('git rev-parse HEAD~2'));
    $currentHash  = trim(exec('git rev-parse HEAD'));

    AppDeployment::create(['commit_hash' => $previousHash]);
    $deployment = AppDeployment::create(['commit_hash' => $currentHash]);

    Config::set('askbot-laravel.openai_api_key', 'test-key');
    Http::fake([
        'https://api.openai.com/*' => Http::response([
            'choices' => [['message' => ['content' => 'We made the app better!']]],
        ]),
        'https://api.github.com/*' => Http::response([
            'author' => ['login' => 'octocat', 'avatar_url' => 'https://avatars.githubusercontent.com/u/1'],
        ]),
    ]);

    \App\Actions\DevOps\AppDeployment\GenerateAppDeploymentChangeLog::run($deployment);

    $deployment->refresh();
    expect($deployment->change_log)->toBe('We made the app better!')
        ->and($deployment->committers)->not->toBeEmpty()
        ->and($deployment->committers[0]['avatar'])->toBe('https://avatars.githubusercontent.com/u/1');

    $this->assertDatabaseHas('committers', [
        'email'           => $deployment->committers[0]['email'],
        'github_username' => 'octocat',
        'avatar'          => 'https://avatars.githubusercontent.com/u/1',
    ]);
});

it('skips change log generation when commits are not resolvable', function () {
    AppDeployment::create(['commit_hash' => 'previousdummy']);
    $deployment = AppDeployment::create(['commit_hash' => 'notarealhash']);

    Http::fake();

    \App\Actions\DevOps\AppDeployment\GenerateAppDeploymentChangeLog::run($deployment);

    expect($deployment->refresh()->change_log)->toBeNull();
    Http::assertNothingSent();
});

it('records the deployment even when change log generation fails', function () {
    \App\Actions\DevOps\AppDeployment\GenerateAppDeploymentChangeLog::shouldRun()
        ->andThrow(new \RuntimeException('boom'));

    $this->artisan('deploy:record-deployment', ['--commit' => 'resilient123'])
        ->assertSuccessful();

    $this->assertDatabaseHas('app_deployments', [
        'commit_hash' => 'resilient123',
    ]);
});

it('broadcasts the latest deployment info to refresh vue', function () {
    $deployment = AppDeployment::create([
        'commit_hash'      => 'wsdummy123',
        'semantic_version' => 'v9.9.9',
        'change_log'       => 'We made the app better!',
        'committers'       => [['name' => 'Raul Perusquia', 'email' => 'raul@inikoo.com', 'github_username' => null, 'avatar' => null]],
    ]);

    Event::fake([AppVersionWebsocketEvent::class]);

    $this->artisan('deploy:refresh_vue')
        ->expectsOutput('Refresh vue.')
        ->assertSuccessful();

    Event::assertDispatched(AppVersionWebsocketEvent::class, function (AppVersionWebsocketEvent $event) use ($deployment) {
        return $event->appDeployment?->id === $deployment->id
            && $event->broadcastWith()['deployment']['semantic_version'] === 'v9.9.9'
            && $event->broadcastWith()['deployment']['change_log'] === 'We made the app better!';
    });
});

it('can record a deployment without a commit hash', function () {
    $this->artisan('deploy:record-deployment')
        ->expectsOutput('Deployment recorded successfully.')
        ->assertSuccessful();

    $this->assertDatabaseHas('app_deployments', [
        'commit_hash' => null,
    ]);
});

test('every horizon supervisor reserves jobs for longer than any job it runs can take', function () {
    $queueCeilings = [];

    foreach (File::allFiles(app_path('Actions')) as $file) {
        $source = $file->getContents();

        if (!preg_match("/jobQueue\\s*=\\s*'([^']+)'/", $source, $queue)) {
            continue;
        }

        $jobTimeout = preg_match('/jobTimeout\\s*=\\s*(\\d+)/', $source, $timeout) ? (int)$timeout[1] : 0;

        $queueCeilings[$queue[1]] = max($queueCeilings[$queue[1]] ?? 0, $jobTimeout);
    }

    $offenders = [];

    foreach (config('horizon.defaults') as $name => $supervisor) {
        $ceiling = $supervisor['timeout'];

        foreach ((array)$supervisor['queue'] as $queue) {
            $ceiling = max($ceiling, $queueCeilings[$queue] ?? 0);
        }

        $retryAfter = config('queue.connections.'.$supervisor['connection'].'.retry_after');

        if ($retryAfter <= $ceiling) {
            $offenders[$name] = 'retry_after '.$retryAfter.' <= longest possible run '.$ceiling;
        }
    }

    expect($offenders)->toBe([]);
});

it('records each ai call under its feature, rolls it into the ai time series and shows it on the ai dashboard', function () {
    Config::set('services.openrouter.api_key', 'or-key');
    Config::set('inertia.pages.paths', [resource_path('js/Pages/Grp')]);
    Cache::forget('ai:openrouter_balance');
    Cache::forget(App\Actions\Helpers\AI\GetAiDashboardHighlights::cacheKey(createGroup()));
    Cache::forget(App\Actions\Helpers\AI\GetAiDashboardHighlights::cacheKey(createGroup()).':merlin');
    DB::table('ai_usages')->delete();
    Event::fake([App\Events\BroadcastAiUsageChanged::class]);

    Http::fake([
        'openrouter.ai/api/v1/chat/completions' => Http::response([
            'model'   => 'openai/gpt-4o-mini',
            'choices' => [['message' => ['content' => 'es']]],
            'usage'   => ['prompt_tokens' => 50, 'completion_tokens' => 1, 'cost' => 0.0001, 'is_byok' => true, 'cost_details' => ['upstream_inference_cost' => 0.002]],
        ]),
        'openrouter.ai/api/v1/key'     => Http::response(['data' => ['limit' => 10, 'limit_remaining' => 9.5, 'limit_reset' => 'monthly', 'usage_daily' => 0.5, 'usage_weekly' => 0.5, 'usage_monthly' => 0.5]]),
        'openrouter.ai/api/v1/credits' => Http::response(['data' => ['total_credits' => 20, 'total_usage' => 2]]),
    ]);

    App\Actions\Helpers\Translations\DetectLanguageWithAI::run('Hola, ¿dónde está mi pedido?');
    App\Actions\Helpers\Translations\DetectLanguageWithAI::run('¿Tienen stock?');

    $usages = DB::table('ai_usages')->get();
    expect($usages)->toHaveCount(2)
        ->and($usages->pluck('feature')->unique()->all())->toBe(['DetectLanguageWithAI'])
        ->and($usages->first()->model)->toBe('openai/gpt-4o-mini')
        ->and((float) $usages->first()->cost)->toBe(0.0021)
        ->and((float) $usages->first()->byok_cost)->toBe(0.002);

    DB::table('ai_usages')->insert([
        ['created_at' => now(), 'feature' => 'PaidByTest', 'provider' => 'openrouter', 'model' => 'anthropic/claude-opus-5.5', 'cost' => 3.1, 'byok_cost' => 3],
        ['created_at' => now(), 'feature' => 'PaidByTest', 'provider' => 'openrouter', 'model' => 'anthropic/claude-opus-5.5', 'cost' => 2, 'byok_cost' => 0],
        ['created_at' => now(), 'feature' => 'PaidByTest', 'provider' => 'openrouter', 'model' => 'anthropic/claude-opus-5.5', 'cost' => 5, 'byok_cost' => null],
        ['created_at' => now()->startOfMonth()->subDay(), 'feature' => 'PaidByTest', 'provider' => 'openrouter', 'model' => 'anthropic/claude-opus-5.5', 'cost' => 100, 'byok_cost' => 100],
    ]);
    $paidBy = App\Actions\Helpers\AI\GetAiDashboardHighlights::make()->build(createGroup())['paid_by'];
    DB::table('ai_usages')->where('feature', 'PaidByTest')->delete();
    expect($paidBy['anthropic_keys'])->toEqualWithDelta(3, 0.000001)
        ->and($paidBy['other_keys'])->toEqualWithDelta(0.004, 0.000001)
        ->and($paidBy['openrouter'])->toEqualWithDelta(2.1002, 0.000001)
        ->and($paidBy['unknown'])->toEqualWithDelta(5, 0.000001);

    Event::assertDispatched(App\Events\BroadcastAiUsageChanged::class, 2);

    $monthly = App\Models\Helpers\AiTimeSeries::where('feature', 'DetectLanguageWithAI')->where('frequency', 'monthly')->first()->records()->first();
    expect($monthly->number_calls)->toBe(2)
        ->and((float) $monthly->cost)->toBe(0.0042)
        ->and($monthly->prompt_tokens)->toBe(100);

    $this->actingAs(createAdminGuest(createGroup())->getUser())
        ->get(route('grp.ai.dashboard'))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->where('aura', null)
            ->where('totals.calls_month', 2));

    $this->get(route('grp.ai.dashboard'))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->component('Ai/Dashboard')
            ->where('balance.left', 9.5)
            ->where('balance.is_low', false)
            ->has('paidBy.anthropic_keys')
            ->where('totals.calls_month', 2)
            ->where('totals.tokens_month', 102)
            ->has('daily', 1)
            ->has('claudeUsage')
            ->where('aura.target', App\Actions\Chat\Reports\GetChatAiAcceptance::HIGH)
            ->has('merlin.revenue')
            ->missing('features')
            ->missing('models'));

    $webUser = App\Actions\SysAdmin\Guest\StoreGuest::make()->action(createGroup(), array_merge(App\Models\SysAdmin\Guest::factory()->definition(), ['positions' => []]))->getUser();
    $request = Lorisleiva\Actions\ActionRequest::create(route('grp.ai.dashboard'));
    $request->headers->set('X-Inertia', 'true');
    $request->setUserResolver(fn () => $webUser);
    $dashboard = App\Actions\Helpers\AI\UI\ShowAiDashboard::make();
    (fn () => $this->group = createGroup())->call($dashboard);
    $props = $dashboard->htmlResponse($request)->toResponse($request)->getData(true)['props'];
    expect($props['merlin'])->toBeNull()
        ->and($props['aura'])->not->toBeNull();
    Cache::forget(App\Actions\Helpers\AI\GetAiDashboardHighlights::cacheKey(createGroup()));
    Cache::forget(App\Actions\Helpers\AI\GetAiDashboardHighlights::cacheKey(createGroup()).':merlin');

    $this->get(route('grp.ai.spending'))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->component('Ai/Spending')
            ->where('totals.calls_month', 2)
            ->where('totals.tokens_month', 102)
            ->where('features.data.0.feature', 'DetectLanguageWithAI')
            ->where('features.data.0.label', 'Language detection')
            ->where('features.data.0.calls_month', 2)
            ->where('models.0.label', 'GPT-4o-mini')
            ->where('models.0.calls', 2));

    $this->get(route('grp.ai.spending', ['sort' => 'tokens_month']))->assertOk();

    $this->get(route('grp.ai.features.show', ['feature' => 'DetectLanguageWithAI']))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->component('Ai/Feature')
            ->where('title', 'Language detection')
            ->where('description', 'Works out the language a customer writes in.')
            ->where('spend.calls_month', 2)
            ->where('models.0.label', 'GPT-4o-mini')
            ->has('calls.data', 2)
            ->where('calls.data.0.prompt_tokens', 50)
            ->where('pageHead.actions', []));

    App\Models\Helpers\AiTimeSeries::where('feature', 'DetectLanguageWithAI')->first()->replicate()->fill(['feature' => 'AskShoppingAssistant'])->save();

    $this->get(route('grp.ai.features.show', ['feature' => 'AskShoppingAssistant']))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->where('title', 'Shopping assistant answers')
            ->where('pageHead.actions.0.label', 'Merlin report')
            ->where('pageHead.actions.0.route.name', 'grp.ai.shopping_assistant.show'));

    $this->get(route('grp.ai.features.show', ['feature' => 'DetectLanguageWithAI', 'sort' => '-cost']))->assertOk();

    $this->get(route('grp.ai.features.show', ['feature' => 'NotAFeature']))->assertNotFound();
});

it('names ai features the way staff talk about them', function () {
    $dashboard = App\Actions\Helpers\AI\UI\ShowAiDashboard::make();

    expect($dashboard->featureLabel('ChatGPT5Driver'))->toBe('Translations')
        ->and($dashboard->featureLabel('DetectLanguageWithAI'))->toBe('Language detection')
        ->and($dashboard->featureLabel('DetectLanguageWithJev'))->toBe('Language detection (Jev)')
        ->and($dashboard->featureLabel('Translate'))->toBe('Translation checks')
        ->and($dashboard->featureLabel('ReadPOFromAIVendorPDF'))->toBe('Read po from ai vendor pdf')
        ->and($dashboard->modelLabel('typesafe/jev-1.13-20260917'))->toBe('Jev 1.13')
        ->and($dashboard->modelLabel('openai/gpt-6-sol'))->toBe('GPT-6-sol');
});

it('alerts once when the ai credit left drops below the threshold', function () {
    Config::set('services.openrouter.api_key', 'or-key');
    Config::set('services.openrouter.low_credit_alert', 5);
    Cache::forget('monitor:ai_credit:alerted');

    Http::fake([
        'openrouter.ai/api/v1/key'             => Http::response(['data' => ['limit' => null, 'usage_daily' => 1]]),
        'openrouter.ai/api/v1/credits'         => Http::response(['data' => ['total_credits' => 20, 'total_usage' => 17.5]]),
    ]);

    $this->artisan('monitor:ai_credit')->assertSuccessful();
    $this->artisan('monitor:ai_credit')->assertSuccessful();

    expect($this->alerts)->toHaveCount(1)
        ->and($this->alerts[0])->toContain('$2.50');
});

it('records server usage samples, rolls them into hours and shows them on the devops dashboard', function () {
    Config::set('app.devops_token', 'test-devops-token');

    $sample = [
        'cpu_percent'     => 42.5,
        'memory_percent'  => 61.2,
        'swap_percent'    => 3.1,
        'load_1'          => 2.4,
        'cpu_cores'       => 16,
        'memory_total_mb' => 128000,
        'swap_total_mb'   => 4096,
        'iowait_percent'  => 1.5,
        'net_rx_mbps'     => 10,
        'net_tx_mbps'     => 12,
        'disk_read_mbps'  => 0.5,
        'disk_write_mbps' => 3,
        'processes'       => 900,
        'tcp_connections' => 2300,
        'top_processes'   => [['name' => 'php8.4', 'cpu_percent' => 40.5, 'max_core_percent' => 98, 'processes' => 14], ['name' => 'btop', 'cpu_percent' => 6.2, 'max_core_percent' => 100, 'processes' => 1]],
        'disks'           => [['mount' => '/', 'percent' => 71, 'size_gb' => 900, 'inode_percent' => 7], ['mount' => '/data', 'percent' => 88, 'size_gb' => 3500, 'inode_percent' => 2], ['mount' => '/boot', 'percent' => 95, 'size_gb' => 1, 'inode_percent' => 30]],
    ];

    $this->postJson(route('devops.host.metrics.store', ['serverSlug' => 'metrics-box']), $sample)->assertForbidden();

    $this->postJson(route('devops.host.metrics.store', ['serverSlug' => 'metrics-box']), $sample, ['X-DEVOPS-TOKEN' => 'test-devops-token'])->assertOk();
    $this->postJson(route('devops.host.metrics.store', ['serverSlug' => 'metrics-box']), [...$sample, 'cpu_percent' => 90], ['X-DEVOPS-TOKEN' => 'test-devops-token'])->assertOk();
    $this->postJson(route('devops.host.metrics.store', ['serverSlug' => 'metrics-box']), [...$sample, 'cpu_percent' => 140], ['X-DEVOPS-TOKEN' => 'test-devops-token'])->assertUnprocessable();

    $server = App\Models\DevOps\Server::where('slug', 'metrics-box')->firstOrFail();
    $first = App\Models\DevOps\ServerMetric::where('server_id', $server->id)->first();
    expect((float) $first->disk_percent)->toBe(88.0)
        ->and((float) $first->inode_percent)->toBe(7.0)
        ->and($first->top_processes[1]['name'])->toBe('btop');

    App\Models\DevOps\ServerMetric::create([...Illuminate\Support\Arr::except($sample, 'disks'), 'server_id' => $server->id, 'disk_percent' => 50, 'recorded_at' => now()->subDays(91)]);

    $this->artisan('server-metrics:aggregate')->assertSuccessful();

    expect(App\Models\DevOps\ServerMetric::where('server_id', $server->id)->count())->toBe(2);
    $hour = DB::table('server_metric_hours')->where('server_id', $server->id)->first();
    expect($hour->samples)->toBe(2)
        ->and((float) $hour->cpu_avg)->toBe(66.25)
        ->and((float) $hour->cpu_max)->toBe(90.0)
        ->and($hour->tcp_connections_max)->toBe(2300)
        ->and((float) $hour->net_rx_avg)->toBe(10.0);

    Event::fake([App\Events\BroadcastServerLiveMetrics::class]);
    Illuminate\Support\Facades\Redis::connection('devops')->del(App\Actions\DevOps\Server\StoreServerLiveMetric::cacheKey('metrics-box'));
    $live = ['cpu_percent' => 12.5, 'iowait_percent' => 0.4, 'memory_percent' => 60, 'net_rx_mbps' => 1.2, 'net_tx_mbps' => 0.8];
    $this->postJson(route('devops.host.metrics.live.store', ['serverSlug' => 'metrics-box']), $live)->assertForbidden();
    $this->postJson(route('devops.host.metrics.live.store', ['serverSlug' => 'metrics-box']), $live, ['X-DEVOPS-TOKEN' => 'test-devops-token'])->assertOk();
    $this->postJson(route('devops.host.metrics.live.store', ['serverSlug' => 'metrics-box']), [...$live, 'cpu_percent' => 30], ['X-DEVOPS-TOKEN' => 'test-devops-token'])->assertOk();
    Event::assertDispatched(App\Events\BroadcastServerLiveMetrics::class, fn ($event) => $event->slug === 'metrics-box' && $event->broadcastWith()['cpu_percent'] === 30.0);
    expect(App\Actions\DevOps\Server\StoreServerLiveMetric::recentReadings('metrics-box'))->toHaveCount(2)
        ->and(App\Models\DevOps\ServerMetric::where('server_id', $server->id)->count())->toBe(2);

    $this->actingAs(createAdminGuest(createGroup())->getUser())
        ->get(route('grp.devops.servers.index'))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->component('Devops/Servers', false)
            ->missing('claudeUsage')
            ->missing('claudeRoutines')
            ->where('servers', fn ($servers) => collect($servers)->contains(fn ($row) => $row['slug'] === 'metrics-box' && (float) $row['cpu_percent'] === 90.0 && (float) $row['cpu_24h_max'] === 90.0))
            ->has('liveReadings.metrics-box', 2)
            ->where('databaseReplicas', [])
            ->where('servers', fn ($servers) => collect($servers)->firstWhere('slug', 'metrics-box')['swap_total_mb'] === 4096)
            ->where('servers', fn ($servers) => collect($servers)->firstWhere('slug', 'metrics-box')['tcp_connections'] === 2300 && collect($servers)->firstWhere('slug', 'metrics-box')['group'] === 'Other')
            ->where('servers', fn ($servers) => json_decode(collect($servers)->firstWhere('slug', 'metrics-box')['top_processes'], true)[0]['processes'] === 14));

    $this->get(route('grp.docs'))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->component('Docs/Dashboard', false)->has('publicSiteVisits.daily')->has('modules'));

    $this->get(route('grp.what_aiku_records'))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->component('Docs/WhatAikuRecords', false)->where('title', 'What Aiku records'));

    $this->get(route('grp.devops.servers.show', ['server' => 'metrics-box']))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->component('Devops/Server', false)->where('range', '24h')->has('series', 2));

    $this->get(route('grp.devops.servers.show', ['server' => 'metrics-box', 'range' => '30d']))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->where('range', '30d')->has('series', 1)->where('series.0.cpu_max', fn ($value) => (float) $value === 90.0)->where('series.0.processes', 900));
});

it('records github workflow runs, jobs and deploy task progress and shows them on the devops dashboard', function () {
    Config::set('services.github.webhook_secret', 'test-webhook-secret');
    Config::set('app.devops_token', 'test-devops-token');
    Event::fake([App\Events\BroadcastCiRunUpdated::class]);

    $sendWebhook = function (string $event, array $payload, ?string $secret = 'test-webhook-secret') {
        $body = json_encode($payload);

        return $this->call('POST', route('webhooks.github'), [], [], [], [
            'CONTENT_TYPE'             => 'application/json',
            'HTTP_ACCEPT'              => 'application/json',
            'HTTP_X_GITHUB_EVENT'      => $event,
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, (string) $secret),
        ], $body);
    };

    $run = [
        'id' => 9001, 'name' => 'Deploy Aiku', 'head_branch' => 'production', 'head_sha' => str_repeat('a', 40), 'run_attempt' => 1,
        'head_commit' => ['message' => "📈 Server metrics\n\nmore detail"], 'actor' => ['login' => 'raul'],
        'status' => 'in_progress', 'conclusion' => null, 'html_url' => 'https://github.com/x/y/actions/runs/9001',
        'run_started_at' => now()->subMinutes(2)->toIso8601String(), 'updated_at' => now()->toIso8601String(),
    ];

    $sendWebhook('workflow_run', ['workflow_run' => $run], 'wrong-secret')->assertForbidden();
    $sendWebhook('workflow_run', ['workflow_run' => $run])->assertOk();
    $sendWebhook('workflow_job', ['workflow_job' => [
        'id' => 77, 'run_id' => 9001, 'workflow_name' => 'Deploy Aiku', 'name' => 'Deploy aiku 🚀', 'status' => 'in_progress', 'conclusion' => null,
        'started_at' => now()->subMinutes(2)->toIso8601String(), 'completed_at' => null, 'html_url' => null,
        'steps' => [
            ['number' => 1, 'name' => 'Checkout repo', 'status' => 'completed', 'conclusion' => 'success', 'started_at' => null, 'completed_at' => null],
            ['number' => 2, 'name' => 'Launch 🚀', 'status' => 'in_progress', 'conclusion' => null, 'started_at' => null, 'completed_at' => null],
        ],
    ]])->assertOk();
    $sendWebhook('workflow_job', ['workflow_job' => [
        'id' => 77, 'run_id' => 9001, 'workflow_name' => 'Deploy Aiku', 'name' => 'Deploy aiku 🚀', 'status' => 'in_progress', 'conclusion' => null,
        'started_at' => now()->subMinutes(2)->toIso8601String(), 'completed_at' => null, 'html_url' => null,
        'steps' => [
            ['number' => 1, 'name' => 'Checkout repo', 'status' => 'completed', 'conclusion' => 'success', 'started_at' => null, 'completed_at' => null],
            ['number' => 2, 'name' => 'Launch 🚀', 'status' => 'in_progress', 'conclusion' => null, 'started_at' => null, 'completed_at' => null],
        ],
    ]])->assertOk();
    expect(App\Models\DevOps\CiRun::where('github_run_id', 9001)->first()->jobs)->toHaveCount(1)->toHaveKey('77');
    $sendWebhook('ping', ['zen' => 'hi'])->assertOk();

    $progress = fn (array $data) => $this->postJson(route('devops.deploy-progress.store'), ['run_id' => 9001, 'total' => 30, ...$data], ['X-DEVOPS-TOKEN' => 'test-devops-token']);
    $this->postJson(route('devops.deploy-progress.store'), ['run_id' => 9001, 'task' => 'deploy:migrate', 'state' => 'start'])->assertForbidden();
    $progress(['task' => 'deploy:prepare', 'state' => 'start', 'host' => 'aiku', 'index' => 1])->assertOk();
    $progress(['task' => 'deploy:prepare', 'state' => 'start', 'host' => 'aiku_litio', 'index' => 1])->assertOk();
    $progress(['task' => 'deploy:prepare', 'state' => 'done', 'host' => 'aiku', 'index' => 1])->assertOk();
    $progress(['task' => 'deploy:prepare', 'state' => 'done', 'host' => 'aiku_litio', 'index' => 1])->assertOk();
    $progress(['task' => 'deploy:migrate', 'state' => 'start', 'host' => 'aiku', 'index' => 2])->assertOk();
    $progress(['task' => 'deploy:migrate', 'state' => 'sideways'])->assertUnprocessable();

    Event::assertDispatchedTimes(App\Events\BroadcastCiRunUpdated::class, 8);
    Event::assertDispatched(App\Events\BroadcastCiRunUpdated::class, fn (App\Events\BroadcastCiRunUpdated $event) => $event->broadcastWith()['deploy'] === [
        'status' => 'in_progress', 'conclusion' => null, 'head_message' => '📈 Server metrics', 'deploy_done' => 1, 'deploy_total' => 30,
    ]);

    $this->actingAs(createAdminGuest(createGroup())->getUser())
        ->get(route('grp.devops.delivery'))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->component('Devops/Delivery', false)
            ->where('ciRuns.deploy.github_run_id', 9001)
            ->where('ciRuns.deploy.head_message', '📈 Server metrics')
            ->where('ciRuns.deploy.jobs.0.steps.1.name', 'Launch 🚀')
            ->where('ciRuns.deploy.deploy_total', 30)
            ->where('ciRuns.deploy.deploy_done', 1)
            ->where('ciRuns.deploy.deploy_tasks.0.hosts', ['boro', 'litio'])
            ->where('ciRuns.deploy.deploy_tasks.1.state', 'start')
            ->where('ciRuns.usual_tests_seconds', null));

    $sendWebhook('workflow_run', ['workflow_run' => [...$run, 'status' => 'completed', 'conclusion' => 'failure']])->assertOk();

    $this->get(route('grp.devops.delivery'))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->where('ciRuns.deploy.conclusion', 'failure')
            ->where('ciRuns.deploy.deploy_tasks.1.state', 'failed'));
});

it('imports recent github workflow runs with their jobs', function () {
    Event::fake([App\Events\BroadcastCiRunUpdated::class]);
    Http::fake([
        'api.github.com/repos/*/actions/runs/9100/jobs*' => Http::response(['jobs' => [[
            'id' => 501, 'run_id' => 9100, 'workflow_name' => 'Backend Tests', 'name' => 'tests', 'status' => 'completed', 'conclusion' => 'failure',
            'started_at' => '2026-10-04T10:00:00Z', 'completed_at' => '2026-10-04T10:12:00Z', 'html_url' => null,
            'steps' => [['number' => 1, 'name' => 'Run tests', 'status' => 'completed', 'conclusion' => 'failure', 'started_at' => null, 'completed_at' => null]],
        ]]]),
        'api.github.com/repos/*/actions/runs*' => Http::response(['workflow_runs' => [[
            'id' => 9100, 'name' => 'Backend Tests', 'head_branch' => 'main', 'head_sha' => str_repeat('b', 40), 'run_attempt' => 1,
            'head_commit' => ['message' => 'Fix things'], 'actor' => ['login' => 'raul'], 'status' => 'completed', 'conclusion' => 'failure',
            'html_url' => null, 'run_started_at' => '2026-10-04T10:00:00Z', 'updated_at' => '2026-10-04T10:12:30Z',
        ]]]),
    ]);

    App\Models\DevOps\CiRun::create(['github_run_id' => 9100, 'jobs' => ['0' => ['name' => 'stale copy', 'steps' => []], '501' => ['name' => 'old', 'steps' => []]]]);

    $this->artisan('ci-runs:import', ['--runs' => 5])->assertSuccessful();

    $ciRun = App\Models\DevOps\CiRun::where('github_run_id', 9100)->firstOrFail();
    expect($ciRun->conclusion)->toBe('failure')
        ->and($ciRun->jobs)->toHaveCount(1)
        ->and($ciRun->jobs['501']['steps'][0]['name'])->toBe('Run tests');
});

it('records backend test results and shows counts, failures and daily stats on the tests tab', function () {
    Config::set('app.devops_token', 'test-devops-token');
    Event::fake([App\Events\BroadcastCiRunUpdated::class]);

    App\Models\DevOps\CiRun::create(['github_run_id' => 9201, 'workflow' => 'Backend Tests', 'branch' => 'main', 'status' => 'completed', 'conclusion' => 'failure', 'started_at' => now()->subMinutes(20), 'completed_at' => now()->subMinutes(8)]);
    App\Models\DevOps\CiRun::create(['github_run_id' => 9200, 'workflow' => 'Backend Tests', 'branch' => 'main', 'status' => 'completed', 'conclusion' => 'success', 'started_at' => now()->subHours(3), 'completed_at' => now()->subHours(3)->addMinutes(10), 'test_results' => ['tests' => 5000, 'failures' => 0, 'errors' => 0, 'skipped' => 4]]);

    $results = ['run_id' => 9201, 'tests' => 5003, 'assertions' => 20000, 'failures' => 2, 'errors' => 1, 'skipped' => 4, 'seconds' => 640.5, 'failed' => [['test' => 'Tests\Feature\OrderingTest › it submits', 'message' => 'Failed asserting that false is true.']]];
    $this->postJson(route('devops.test-results.store'), $results)->assertForbidden();
    $this->postJson(route('devops.test-results.store'), $results, ['X-DEVOPS-TOKEN' => 'test-devops-token'])->assertOk();
    Event::assertDispatched(App\Events\BroadcastCiRunUpdated::class);

    $this->actingAs(createAdminGuest(createGroup())->getUser())
        ->get(route('grp.devops.delivery'))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->component('Devops/Delivery', false)
            ->where('ciRuns.tests.github_run_id', 9201)
            ->where('ciRuns.tests.test_counts', ['tests' => 5003, 'failed' => 3, 'skipped' => 4])
            ->where('ciRuns.tests.failed_tests.0.test', 'Tests\Feature\OrderingTest › it submits')
            ->where('ciRuns.recent_tests.0.test_counts.tests', 5000)
            ->where('ciRuns.test_stats.runs', fn (int $runs) => $runs >= 2)
            ->where('ciRuns.test_stats.pass_rate', fn ($rate) => $rate > 0 && $rate < 100)
            ->where('ciRuns.test_stats.average_seconds', 600)
            ->where('ciRuns.test_stats.average_tests', 5001)
            ->has('ciRuns.test_stats.daily', 14));
});

it('shows nightowl telemetry graphs, top tables, request, job and command waterfalls, exception stack traces with issue status changes and logs on the devops dashboard', function () {
    Config::set('database.connections.nightowl', array_merge(config('database.connections.nightowl'), Arr::only(config('database.connections.'.config('database.default')), ['host', 'port', 'database', 'username', 'password'])));
    DB::purge('nightowl');
    $nightowl = DB::connection('nightowl');
    $nightowl->beginTransaction();

    $histogram = collect(NightOwl\Support\QueryHistogram::columns())->map(fn (string $column) => "$column bigint default 0")->implode(', ');
    $counters  = collect(['call_count', 'success_count', 'client_error_count', 'server_error_count', 'processed_count', 'failed_count', 'released_count', 'unsuccessful_count', 'successful_count', 'queued_count', 'attempts_count', 'skipped_count', 'handled_count', 'unhandled_count', 'authenticated_count', 'hits', 'misses', 'writes', 'fails', 'total_duration', 'min_duration', 'max_duration'])
        ->map(fn (string $column) => "$column bigint default 0")->implode(', ');
    foreach (['request', 'job', 'command', 'scheduled_task', 'query', 'outgoing_request', 'exception', 'cache', 'notification', 'mail'] as $type) {
        $nightowl->statement("create temporary table nightowl_{$type}_hourly_rollups (group_hash varchar, fingerprint varchar, bucket_start timestamp, environment varchar, route_methods text, route_path text, job_class text, queue text, command text, expression text, sql_query text, connection varchar, host text, notification text, mailable text, channel varchar, key text, store varchar, $counters, $histogram)");
    }
    $nightowl->statement('create temporary table nightowl_issues (id bigint, group_hash varchar, assigned_to varchar, type varchar, status varchar, priority varchar, exception_class varchar, exception_message text, first_seen_at timestamp, last_seen_at timestamp, occurrences_count int, users_count int, updated_at timestamp)');
    $nightowl->statement('create temporary table nightowl_issue_activity (id bigserial, issue_id bigint, user_id varchar, user_name varchar, action varchar, old_value varchar, new_value varchar, created_at timestamp, actor_type varchar)');
    $nightowl->statement('create temporary table nightowl_dict_route (id bigint, method varchar, path varchar, name varchar)');
    $nightowl->statement('create temporary table nightowl_dict_sql (id bigint, sql text, file varchar, line int)');
    $nightowl->statement('create temporary table nightowl_dict_string (id int, kind varchar, value varchar)');
    $nightowl->statement('create temporary table nightowl_requests_v2 (id bigint, created_at timestamp, ts_us bigint, trace_id uuid, url text, status_code int, duration bigint, user_id varchar, route_id bigint, queries int, cache_events int, outgoing_requests int, bootstrap bigint, before_middleware bigint, action bigint, render bigint, after_middleware bigint, sending bigint, terminating bigint, peak_memory_usage bigint, exception_preview text, group_hash bytea, method_id int, server_id int, environment_id int, ip varchar, request_size bigint, response_size bigint, headers_z bytea)');
    $nightowl->statement('create temporary table nightowl_jobs_v2 (id bigint, created_at timestamp, ts_us bigint, trace_id uuid, attempt_id uuid, attempt int, job_class_id int, queue_id int, status_id int, duration bigint, user_id varchar, queries int, cache_events int, outgoing_requests int, peak_memory_usage bigint, exception_preview text, execution_id uuid)');
    $nightowl->statement('create temporary table nightowl_commands_v2 (id bigint, created_at timestamp, ts_us bigint, trace_id uuid, name varchar, command text, exit_code int, duration bigint, user_id varchar, bootstrap bigint, action bigint, terminating bigint, queries int, cache_events int, outgoing_requests int, peak_memory_usage bigint, exception_preview text)');
    $spanColumns = 'created_at timestamp, ts_us bigint, trace_id uuid, execution_id uuid, duration bigint';
    $nightowl->statement("create temporary table nightowl_queries_v2 ($spanColumns, sql_id bigint)");
    $nightowl->statement("create temporary table nightowl_cache_events_v2 ($spanColumns, event_type_id int, key varchar)");
    $nightowl->statement("create temporary table nightowl_outgoing_requests_v2 ($spanColumns, method_id int, url text, status_code int)");
    $nightowl->statement("create temporary table nightowl_exceptions_v2 (id bigint, $spanColumns, fingerprint bytea, server_id int, execution_source_id int, execution_stage_id int, trace_ref bigint, handled boolean, user_id varchar, execution_preview varchar, class varchar, message text, code varchar, file varchar, line int, php_version varchar, laravel_version varchar)");
    $nightowl->statement("create temporary table nightowl_logs_v2 (id bigint, $spanColumns, server_id int, execution_source_id int, execution_preview varchar, user_id varchar, level_id int, channel_id int, message text, context_z bytea)");
    $nightowl->statement('create temporary table nightowl_dict_trace (id bigint, trace_z bytea)');
    $nightowl->statement('create temporary table nightowl_exception_server_hourly_rollups (fingerprint varchar, server varchar, bucket_start timestamp, environment varchar, call_count bigint)');

    foreach (['nightowl_user_hourly_rollups', 'nightowl_user_exception_hourly_rollups', 'nightowl_user_job_hourly_rollups'] as $table) {
        $nightowl->statement("create temporary table $table (user_id varchar, bucket_start timestamp, environment varchar, call_count bigint default 0, client_error_count bigint default 0, server_error_count bigint default 0)");
    }
    $nightowl->statement('create temporary table nightowl_users (user_id varchar, name varchar, email varchar)');

    $hour      = now()->startOfHour()->subHour()->toDateTimeString();
    $routeHash = md5('GET /products');
    $nightowl->table('nightowl_request_hourly_rollups')->insert([
        ['group_hash' => $routeHash, 'bucket_start' => $hour, 'route_methods' => '["GET","HEAD"]', 'route_path' => '/products', 'call_count' => 100, 'success_count' => 95, 'client_error_count' => 4, 'server_error_count' => 1, 'total_duration' => 20_000_000, 'max_duration' => 900_000, 'hist_20' => 95, 'hist_26' => 5],
        ['group_hash' => 'b', 'bucket_start' => $hour, 'route_methods' => '["POST"]', 'route_path' => '/basket', 'call_count' => 10, 'success_count' => 10, 'client_error_count' => 0, 'server_error_count' => 0, 'total_duration' => 1_000_000, 'max_duration' => 200_000, 'hist_20' => 10, 'hist_26' => 0],
    ]);
    $nightowl->table('nightowl_job_hourly_rollups')->insert(['group_hash' => 'j', 'bucket_start' => $hour, 'job_class' => 'App\\Jobs\\Hydrate', 'queue' => 'default', 'call_count' => 14, 'queued_count' => 7, 'attempts_count' => 7, 'processed_count' => 6, 'failed_count' => 1, 'total_duration' => 7_000_000, 'max_duration' => 2_000_000, 'hist_28' => 7]);
    $nightowl->table('nightowl_query_hourly_rollups')->insert(['group_hash' => 'q', 'bucket_start' => $hour, 'sql_query' => 'select * from "products" where "id" = ?', 'connection' => 'pgsql', 'call_count' => 500, 'total_duration' => 5_000_000, 'max_duration' => 80_000, 'hist_10' => 500]);
    $fingerprint = 'fd7619e4eb885b9de0d7e97b4afaebd0';
    $nightowl->table('nightowl_exception_hourly_rollups')->insert(['fingerprint' => $fingerprint, 'bucket_start' => $hour, 'handled_count' => 2, 'unhandled_count' => 3]);
    $nightowl->table('nightowl_exception_server_hourly_rollups')->insert(['fingerprint' => $fingerprint, 'server' => 'litio', 'bucket_start' => $hour, 'call_count' => 5]);
    $nightowl->table('nightowl_cache_hourly_rollups')->insert(['group_hash' => 'c', 'bucket_start' => $hour, 'key' => 'website-{int}', 'store' => 'redis', 'call_count' => 100, 'hits' => 90, 'misses' => 10, 'total_duration' => 7_000]);
    $nightowl->table('nightowl_notification_hourly_rollups')->insert(['group_hash' => 'n', 'bucket_start' => $hour, 'notification' => 'App\\Notifications\\TicketNotification', 'channel' => 'mail', 'call_count' => 4, 'failed_count' => 1, 'total_duration' => 400_000, 'max_duration' => 200_000, 'hist_20' => 4]);
    $nightowl->table('nightowl_user_hourly_rollups')->insert([
        ['user_id' => '42', 'bucket_start' => $hour, 'call_count' => 30, 'client_error_count' => 2, 'server_error_count' => 0],
        ['user_id' => '', 'bucket_start' => $hour, 'call_count' => 80, 'client_error_count' => 0, 'server_error_count' => 0],
    ]);
    $nightowl->table('nightowl_user_exception_hourly_rollups')->insert(['user_id' => '42', 'bucket_start' => $hour, 'call_count' => 3]);
    $nightowl->table('nightowl_users')->insert(['user_id' => '42', 'name' => 'Ana Picker', 'email' => 'ana@example.test']);
    $nightowl->table('nightowl_issues')->insert(['id' => 1, 'group_hash' => $fingerprint, 'type' => 'exception', 'status' => 'open', 'exception_class' => 'RuntimeException', 'exception_message' => 'Boom', 'first_seen_at' => $hour, 'last_seen_at' => $hour, 'occurrences_count' => 3, 'users_count' => 1]);

    $traceId   = '210d444d-72fa-466d-a601-1421cd1e2c6c';
    $createdAt = now()->subMinutes(5)->startOfSecond();
    $startUs   = $createdAt->getTimestamp() * 1_000_000;
    $nightowl->table('nightowl_dict_route')->insert(['id' => 68, 'method' => 'GET', 'path' => '/products', 'name' => 'products.index']);
    $nightowl->table('nightowl_dict_sql')->insert(['id' => 9, 'sql' => 'select * from "products"', 'file' => 'app/Actions/ShowProducts.php', 'line' => 30]);
    $nightowl->table('nightowl_dict_string')->insert([
        ['id' => 101, 'kind' => 'event_type', 'value' => 'hit'],
        ['id' => 805, 'kind' => 'job_class', 'value' => 'App\\Jobs\\Hydrate'],
        ['id' => 33, 'kind' => 'queue', 'value' => 'default'],
        ['id' => 48, 'kind' => 'status', 'value' => 'failed'],
        ['id' => 2, 'kind' => 'server', 'value' => 'litio'],
        ['id' => 7, 'kind' => 'execution_source', 'value' => 'request'],
        ['id' => 60, 'kind' => 'level', 'value' => 'warning'],
        ['id' => 61, 'kind' => 'level', 'value' => 'error'],
        ['id' => 1195, 'kind' => 'channel', 'value' => 'production'],
    ]);
    $nightowl->insert("insert into nightowl_logs_v2 (id, created_at, ts_us, trace_id, execution_id, duration, server_id, execution_source_id, level_id, channel_id, message, context_z) values (1, ?, ?, null, ?, 0, 2, 7, 60, 1195, 'Unverified Shopify webhook allowed', decode(?, 'hex')), (2, ?, ?, null, null, 0, 2, null, 61, 1195, 'No route to host', null)", [
        $createdAt, $startUs + 30_000, $traceId, bin2hex(gzdeflate(json_encode(['reason' => 'signature']), 6)), $createdAt->copy()->addSecond(), $startUs + 1_000_000,
    ]);
    $frames = [
        ['file' => 'app/Actions/ShowProducts.php:31', 'source' => '', 'code' => ['30' => '$products = load();', '31' => 'throw new RuntimeException("Boom");']],
        ['file' => 'vendor/laravel/framework/src/Illuminate/Pipeline/Pipeline.php:170', 'source' => 'App\\Actions\\ShowProducts->handle()', 'code' => null],
    ];
    $nightowl->insert("insert into nightowl_dict_trace (id, trace_z) values (1, decode(?, 'hex'))", [bin2hex(gzdeflate(json_encode($frames), 6))]);
    $nightowl->insert("insert into nightowl_exceptions_v2 (id, created_at, ts_us, trace_id, execution_id, duration, fingerprint, server_id, execution_source_id, trace_ref, handled, class, message, file, line, php_version, laravel_version) values (99, ?, ?, null, ?, 0, decode(?, 'hex'), 2, 7, 1, false, 'RuntimeException', 'Boom', 'app/Actions/ShowProducts.php', 31, '8.4.21', '13.26.1')", [$createdAt, $startUs + 250_000, $traceId, $fingerprint]);
    $attemptId = '2667426f-2004-40c1-b4a4-125243439e26';
    $commandTraceId = 'f3d4b85a-5166-46f4-88ba-088c68aa8e83';
    $nightowl->table('nightowl_jobs_v2')->insert(['id' => 777, 'created_at' => $createdAt, 'ts_us' => $startUs, 'trace_id' => $traceId, 'attempt_id' => $attemptId, 'attempt' => 2, 'job_class_id' => 805, 'queue_id' => 33, 'status_id' => 48, 'duration' => 2_000_000, 'queries' => 1, 'cache_events' => 0, 'outgoing_requests' => 1, 'peak_memory_usage' => 80_000_000, 'exception_preview' => 'RuntimeException: Boom']);
    $nightowl->table('nightowl_commands_v2')->insert(['id' => 888, 'created_at' => $createdAt, 'ts_us' => $startUs, 'trace_id' => $commandTraceId, 'name' => 'data_feeds:save', 'command' => 'data_feeds:save --all', 'exit_code' => 1, 'duration' => 9_000_000, 'bootstrap' => 100_000, 'action' => 8_800_000, 'terminating' => 100_000, 'queries' => 1, 'cache_events' => 0, 'outgoing_requests' => 0, 'peak_memory_usage' => 90_000_000]);
    $nightowl->table('nightowl_queries_v2')->insert([
        ['created_at' => $createdAt, 'ts_us' => $startUs + 1_500_000, 'trace_id' => $traceId, 'execution_id' => $attemptId, 'duration' => 3_000, 'sql_id' => 9],
        ['created_at' => $createdAt->copy()->addSeconds(5), 'ts_us' => $startUs + 5_000_000, 'trace_id' => null, 'execution_id' => $commandTraceId, 'duration' => 4_000, 'sql_id' => 9],
    ]);
    $nightowl->table('nightowl_outgoing_requests_v2')->insert(['created_at' => $createdAt, 'ts_us' => $startUs + 100_000, 'trace_id' => $traceId, 'execution_id' => $attemptId, 'duration' => 900_000, 'method_id' => null, 'url' => 'https://api.shopify.test/products', 'status_code' => 429]);
    $nightowl->table('nightowl_requests_v2')->insert(['id' => 555, 'created_at' => $createdAt, 'ts_us' => $startUs, 'trace_id' => $traceId, 'url' => 'https://aiku.test/products', 'status_code' => 200, 'duration' => 300_000, 'route_id' => 68, 'queries' => 1, 'cache_events' => 1, 'outgoing_requests' => 0, 'bootstrap' => 0, 'before_middleware' => 10_000, 'action' => 280_000, 'render' => 5_000, 'after_middleware' => 2_000, 'sending' => 1_000, 'terminating' => 2_000, 'peak_memory_usage' => 50_000_000]);
    $nightowl->table('nightowl_queries_v2')->insert(['created_at' => $createdAt, 'ts_us' => $startUs + 20_000, 'trace_id' => null, 'execution_id' => $traceId, 'duration' => 1_500, 'sql_id' => 9]);
    $nightowl->table('nightowl_cache_events_v2')->insert(['created_at' => $createdAt, 'ts_us' => $startUs + 5_000, 'trace_id' => null, 'execution_id' => $traceId, 'duration' => 70, 'event_type_id' => 101, 'key' => 'website-1']);

    $nightowl->update("update nightowl_requests_v2 set group_hash = decode(?, 'hex'), server_id = 2, ip = '203.0.113.9', user_id = '42', headers_z = decode(?, 'hex') where id = 555", [$routeHash, bin2hex(gzdeflate(json_encode(['user-agent' => ['Pest'], 'cookie' => ['aiku_session=[40 bytes redacted]']]), 6))]);
    $nightowl->table('nightowl_jobs_v2')->insert(['id' => 778, 'created_at' => $createdAt, 'ts_us' => $startUs + 260_000, 'execution_id' => $traceId, 'job_class_id' => 805, 'duration' => 0]);
    $sectionCaches = collect(['requests', 'jobs', 'exceptions', 'cache', 'notifications', 'users', 'queries', 'commands'])->map(fn (string $section) => "devops-telemetry-$section-24h");
    $sectionCaches->each(fn (string $key) => Cache::forget($key));
    Cache::forget('devops-telemetry-24h');
    Config::set('inertia.testing.ensure_pages_exist', false);

    try {
        $this->actingAs(createAdminGuest(createGroup())->getUser())
            ->get(route('grp.devops.telemetry', ['range' => '24h', 'trace' => 'request', 'id' => 555, 'at' => $createdAt->toDateTimeString()]))
            ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
                ->component('Devops/Telemetry', false)
                ->missing('telemetry')
                ->missing('telemetryTrace')
                ->reloadOnly('telemetry', fn (Inertia\Testing\AssertableInertia $reload) => $reload
                    ->where('telemetry.range', '24h')
                    ->where('telemetry.requests.0.calls', 110)
                    ->where('telemetry.requests.0.server_errors', fn ($value) => (int) $value === 1)
                    ->where('telemetry.requests.0.p95', fn ($value) => $value > 92_682 && $value <= 131_072)
                    ->where('telemetry.jobs.0.failed', fn ($value) => (int) $value === 1)
                    ->where('telemetry.exceptions.0.unhandled', fn ($value) => (int) $value === 3)
                    ->where('telemetry.cache.hits', fn ($value) => (int) $value === 90)
                    ->missing('telemetry.routes')
                    ->missing('telemetry.slowRequests'))
                ->reloadOnly('telemetryTrace', fn (Inertia\Testing\AssertableInertia $reload) => $reload
                    ->where('telemetryTrace.summary.kind', 'request')
                    ->where('telemetryTrace.summary.subtitle', 'products.index')
                    ->where('telemetryTrace.stages.1.label', 'Controller')
                    ->has('telemetryTrace.spans', 5)
                    ->where('telemetryTrace.spans.4.type', 'job')
                    ->where('telemetryTrace.spans.4.label', 'App\\Jobs\\Hydrate')
                    ->where('telemetryTrace.summary.panels.info.server', 'litio')
                    ->where('telemetryTrace.summary.panels.user.name', 'Ana Picker')
                    ->where('telemetryTrace.summary.panels.user.ip', '203.0.113.9')
                    ->where('telemetryTrace.summary.panels.headers.user-agent', 'Pest')
                    ->where('telemetryTrace.spans.2.type', 'log')
                    ->where('telemetryTrace.spans.2.label', 'WARNING: Unverified Shopify webhook allowed')
                    ->where('telemetryTrace.spans.3.type', 'exception')
                    ->where('telemetryTrace.spans.0.type', 'cache')
                    ->where('telemetryTrace.spans.0.label', 'hit website-1')
                    ->where('telemetryTrace.spans.1.type', 'query')
                    ->where('telemetryTrace.spans.1.offset', 20_000)
                    ->where('telemetryTrace.spans.1.file', 'app/Actions/ShowProducts.php')));

        $this->get(route('grp.devops.telemetry', ['trace' => 'job', 'id' => 777, 'at' => $createdAt->toDateTimeString()]))
            ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
                ->reloadOnly('telemetryTrace', fn (Inertia\Testing\AssertableInertia $reload) => $reload
                    ->where('telemetryTrace.summary.title', 'App\\Jobs\\Hydrate')
                    ->where('telemetryTrace.summary.failed', true)
                    ->has('telemetryTrace.spans', 2)
                    ->where('telemetryTrace.spans.0.type', 'http')
                    ->where('telemetryTrace.spans.0.label', ' https://api.shopify.test/products 429')
                    ->where('telemetryTrace.spans.1.offset', 1_500_000)));

        $this->get(route('grp.devops.telemetry', ['trace' => 'command', 'id' => 888, 'at' => $createdAt->toDateTimeString()]))
            ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
                ->reloadOnly('telemetryTrace', fn (Inertia\Testing\AssertableInertia $reload) => $reload
                    ->where('telemetryTrace.summary.title', 'data_feeds:save --all')
                    ->where('telemetryTrace.summary.failed', true)
                    ->has('telemetryTrace.stages', 3)
                    ->has('telemetryTrace.spans', 1)
                    ->where('telemetryTrace.spans.0.offset', 5_000_000)));

        $this->get(route('grp.devops.telemetry', ['exception' => $fingerprint]))
            ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
                ->reloadOnly('telemetryException', fn (Inertia\Testing\AssertableInertia $reload) => $reload
                    ->where('telemetryException.issue.status', 'open')
                    ->where('telemetryException.occurrence.class', 'RuntimeException')
                    ->where('telemetryException.occurrence.server', 'litio')
                    ->where('telemetryException.occurrence.frames.0.code.31', 'throw new RuntimeException("Boom");')
                    ->where('telemetryException.occurrence.frames.0.is_vendor', false)
                    ->where('telemetryException.occurrence.frames.1.is_vendor', true)
                    ->where('telemetryException.occurrence.execution', ['kind' => 'request', 'id' => 555, 'at' => $createdAt->toDateTimeString()])
                    ->has('telemetryException.occurrences', 1)
                    ->where('telemetryException.servers.0.server', 'litio')
                    ->where('telemetryException.hourly.0.unhandled', fn ($value) => (int) $value === 3)));

        $this->get(route('grp.devops.telemetry', ['range' => '24h']))
            ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
                ->reloadOnly('telemetryLogs', fn (Inertia\Testing\AssertableInertia $reload) => $reload
                    ->has('telemetryLogs.entries', 2)
                    ->where('telemetryLogs.entries.0.level', 'error')
                    ->where('telemetryLogs.entries.1.channel', 'production')
                    ->where('telemetryLogs.entries.1.context', "{\n    \"reason\": \"signature\"\n}")
                    ->where('telemetryLogs.series', fn ($series) => collect($series)->sum('entries') === 2)));

        $this->get(route('grp.devops.telemetry', ['range' => '24h', 'level' => 'warning', 'search' => 'shopify']))
            ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
                ->reloadOnly('telemetryLogs', fn (Inertia\Testing\AssertableInertia $reload) => $reload
                    ->where('telemetryLogs.level', 'warning')
                    ->has('telemetryLogs.entries', 1)
                    ->where('telemetryLogs.entries.0.message', 'Unverified Shopify webhook allowed')));

        $this->get(route('grp.devops.telemetry', ['trace' => 'request', 'execution' => $traceId, 'at' => $createdAt->toDateTimeString()]))
            ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
                ->reloadOnly('telemetryTrace', fn (Inertia\Testing\AssertableInertia $reload) => $reload->where('telemetryTrace.summary.subtitle', 'products.index')));

        $this->patch(route('grp.devops.telemetry.issues.update', ['issueId' => 1]), ['status' => 'resolved', 'priority' => 'high'])->assertRedirect();
        $this->patch(route('grp.devops.telemetry.issues.update', ['issueId' => 1]), ['status' => 'resolved'])->assertRedirect();
        $this->patch(route('grp.devops.telemetry.issues.update', ['issueId' => 1]), ['status' => 'deleted'])->assertSessionHasErrors('status');
        $this->patch(route('grp.devops.telemetry.issues.update', ['issueId' => 404]), ['status' => 'ignored'])->assertNotFound();

        expect($nightowl->table('nightowl_issues')->where('id', 1)->first(['status', 'priority']))->toEqual((object) ['status' => 'resolved', 'priority' => 'high'])
            ->and($nightowl->table('nightowl_issue_activity')->orderBy('action')->get(['action', 'old_value', 'new_value', 'actor_type'])->map(fn ($row) => (array) $row)->all())->toBe([
                ['action' => 'priority_changed', 'old_value' => null, 'new_value' => 'high', 'actor_type' => 'user'],
                ['action' => 'status_changed', 'old_value' => 'open', 'new_value' => 'resolved', 'actor_type' => 'user'],
            ]);

        $this->get(route('grp.devops.telemetry', ['exception' => $fingerprint]))
            ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
                ->reloadOnly('telemetryException', fn (Inertia\Testing\AssertableInertia $reload) => $reload
                    ->where('telemetryException.issue.status', 'resolved')
                    ->has('telemetryException.activity', 2)));

        $this->get(route('grp.devops.telemetry', ['exception' => 'not-a-fingerprint']))
            ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
                ->reloadOnly('telemetryException', fn (Inertia\Testing\AssertableInertia $reload) => $reload->where('telemetryException', null)));

        $this->get(route('grp.devops.telemetry', ['range' => '24h', 'section' => 'requests', 'group' => $routeHash]))
            ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
                ->missing('telemetrySection')
                ->missing('telemetryGroup')
                ->reloadOnly('telemetrySection', fn (Inertia\Testing\AssertableInertia $reload) => $reload
                    ->where('telemetrySection.section', 'requests')
                    ->where('telemetrySection.series.0.calls', 110)
                    ->where('telemetrySection.rows.0.group_hash', $routeHash)
                    ->where('telemetrySection.rows.0.label', '["GET","HEAD"] /products')
                    ->where('telemetrySection.rows.0.avg', 200_000)
                    ->where('telemetrySection.limit', 1000)
                    ->where('telemetrySection.rows.0.client_errors', fn ($value) => (int) $value === 4)
                    ->where('telemetrySection.slow.0.route_name', 'products.index'))
                ->reloadOnly('telemetryGroup', fn (Inertia\Testing\AssertableInertia $reload) => $reload
                    ->where('telemetryGroup.label', '["GET","HEAD"] /products')
                    ->where('telemetryGroup.order', 'latest')
                    ->where('telemetryGroup.series.0.calls', 100)
                    ->has('telemetryGroup.runs', 1)
                    ->where('telemetryGroup.runs.0.id', 555)
                    ->where('telemetryGroup.runs.0.status_code', 200)));

        $section = fn (string $name) => $this->get(route('grp.devops.telemetry', ['range' => '24h', 'section' => $name]));
        $section('jobs')->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->reloadOnly('telemetrySection', fn (Inertia\Testing\AssertableInertia $reload) => $reload
            ->where('telemetrySection.rows.0.label', 'App\\Jobs\\Hydrate')
            ->where('telemetrySection.rows.0.calls', 7)
            ->where('telemetrySection.rows.0.avg', 1_000_000)
            ->where('telemetrySection.rows.0.queued', fn ($value) => (int) $value === 7)
            ->where('telemetrySection.slow.0.job_class', 'App\\Jobs\\Hydrate')));
        $section('exceptions')->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->reloadOnly('telemetrySection', fn (Inertia\Testing\AssertableInertia $reload) => $reload
            ->where('telemetrySection.series.0.unhandled', fn ($value) => (int) $value === 3)
            ->where('telemetrySection.limit', 50)
            ->where('telemetrySection.rows.0.exception_class', 'RuntimeException')
            ->where('telemetrySection.rows.0.unhandled', fn ($value) => (int) $value === 3)));
        $section('queries')->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->reloadOnly('telemetrySection', fn (Inertia\Testing\AssertableInertia $reload) => $reload
            ->where('telemetrySection.rows.0.label', 'select * from "products" where "id" = ?')
            ->where('telemetrySection.rows.0.calls', 500)));
        $section('commands')->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->reloadOnly('telemetrySection', fn (Inertia\Testing\AssertableInertia $reload) => $reload
            ->where('telemetrySection.slow.0.name', 'data_feeds:save')));
        $section('cache')->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->reloadOnly('telemetrySection', fn (Inertia\Testing\AssertableInertia $reload) => $reload
            ->where('telemetrySection.rows.0.label', 'website-{int}')
            ->where('telemetrySection.rows.0.avg', 70)
            ->where('telemetrySection.series.0.hits', fn ($value) => (int) $value === 90)));
        $section('notifications')->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->reloadOnly('telemetrySection', fn (Inertia\Testing\AssertableInertia $reload) => $reload
            ->where('telemetrySection.rows.0.label', 'App\\Notifications\\TicketNotification')
            ->where('telemetrySection.rows.0.channel', 'mail')
            ->where('telemetrySection.rows.0.sent', fn ($value) => (int) $value === 3)));
        $section('users')->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->reloadOnly('telemetrySection', fn (Inertia\Testing\AssertableInertia $reload) => $reload
            ->has('telemetrySection.rows', 1)
            ->where('telemetrySection.rows.0.label', 'Ana Picker')
            ->missing('telemetrySection.rows.0.email')
            ->where('telemetrySection.rows.0.exceptions', fn ($value) => (int) $value === 3)
            ->where('telemetrySection.limit', 200)
            ->where('telemetrySection.guests', 80)));
        $section('nonsense')->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->reloadOnly('telemetrySection', fn (Inertia\Testing\AssertableInertia $reload) => $reload->where('telemetrySection', null)));
        $this->get(route('grp.devops.telemetry', ['section' => 'requests', 'group' => 'not-a-hash']))
            ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->reloadOnly('telemetryGroup', fn (Inertia\Testing\AssertableInertia $reload) => $reload->where('telemetryGroup', null)));
    } finally {
        $nightowl->rollBack();
        $sectionCaches->each(fn (string $key) => Cache::forget($key));
        Cache::forget('devops-telemetry-24h');
    }
});

test('warm telemetry fills the flexible cache so the dashboard never builds it inline', function () {
    $telemetry = Mockery::mock(App\Actions\DevOps\UI\GetNightOwlTelemetry::class)->makePartial();
    $telemetry->shouldReceive('build')->times(3)->andReturnUsing(fn (string $range) => ['range' => $range, 'warmed' => true]);
    app()->instance(App\Actions\DevOps\UI\GetNightOwlTelemetry::class, $telemetry);

    App\Actions\DevOps\WarmNightOwlTelemetry::run();

    expect($telemetry->overview('1h'))->toBe(['range' => '1h', 'warmed' => true])
        ->and($telemetry->overview('7d'))->toBe(['range' => '7d', 'warmed' => true]);
});

test('warm telemetry keeps the last figures while the telemetry server is unreachable and still reports any other failure', function () {
    $failWith = function (string $message): void {
        $telemetry = Mockery::mock(App\Actions\DevOps\UI\GetNightOwlTelemetry::class)->makePartial();
        $telemetry->shouldReceive('build')->once()->andThrow(new Illuminate\Database\QueryException('nightowl', 'select 1', [], new PDOException($message)));
        app()->instance(App\Actions\DevOps\UI\GetNightOwlTelemetry::class, $telemetry);
    };
    Cache::put(App\Actions\DevOps\UI\GetNightOwlTelemetry::cacheKey('1h'), ['range' => '1h', 'kept' => true], 60);

    $failWith('SQLSTATE[08006] [7] connection to server at "192.0.2.1", port 5432 failed: No route to host');
    App\Actions\DevOps\WarmNightOwlTelemetry::run();
    expect(Cache::get(App\Actions\DevOps\UI\GetNightOwlTelemetry::cacheKey('1h')))->toBe(['range' => '1h', 'kept' => true]);

    $failWith('SQLSTATE[42P01]: Undefined table');
    expect(fn () => App\Actions\DevOps\WarmNightOwlTelemetry::run())->toThrow(Illuminate\Database\QueryException::class);

    Cache::forget(App\Actions\DevOps\UI\GetNightOwlTelemetry::cacheKey('1h'));
});

it('keeps the pgBackRest report litio pushes and shows the backups and problems on the devops dashboard', function () {
    $info = [[
        'name'   => 'aiku',
        'status' => ['code' => 0, 'message' => 'ok', 'lock' => ['backup' => ['held' => false]]],
        'repo'   => [['key' => 1, 'cipher' => 'none', 'status' => ['code' => 0, 'message' => 'ok']]],
        'backup' => [
            ['label' => '20261017-120933F', 'database' => ['id' => 1, 'repo-key' => 1], 'type' => 'full', 'timestamp' => ['start' => 1792238973, 'stop' => 1792241141], 'info' => ['size' => 328000000000, 'repository' => ['size' => 65500000000, 'delta' => 65500000000]], 'error' => false],
            ['label' => '20261017-120933F_20261018-020002I', 'type' => 'incr', 'timestamp' => ['start' => 1792288802, 'stop' => 1792289102], 'info' => ['size' => 328100000000, 'repository' => ['size' => 65600000000, 'delta' => 2100000000]], 'error' => false],
        ],
    ]];

    Config::set('app.devops_token', 'test-devops-token');

    $this->postJson(route('devops.pgbackrest.store'), $info)->assertForbidden();
    $this->postJson(route('devops.pgbackrest.store'), [['name' => 'aiku', 'status' => [], 'backup' => [['label' => 'x', 'type' => 'weekly']]]], ['X-DEVOPS-TOKEN' => 'test-devops-token'])->assertUnprocessable();
    $this->postJson(route('devops.pgbackrest.store'), $info, ['X-DEVOPS-TOKEN' => 'test-devops-token'])->assertOk();

    expect(App\Actions\DevOps\MonitorDatabaseReplicas::make()->backupReport()['backups'])->toHaveCount(2);

    Illuminate\Support\Facades\Cache::put(App\Actions\DevOps\MonitorDatabaseReplicas::PROBLEMS_CACHE_KEY, ['No WAL has reached the pgBackRest repositories ever.'], now()->addMinutes(15));

    $user = createAdminGuest(createGroup())->getUser();
    $isEngineer = App\Models\Helpers\Ticket::canBeManagedBy($user) && $user->hasGroupAccess();

    $this->actingAs($user)
        ->get(route('grp.devops.servers.index'))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->component('Devops/Servers', false)
            ->where('databaseBackups.backups.0.label', '20261017-120933F_20261018-020002I')
            ->where('databaseBackups.backups.0.repo_delta', 2100000000)
            ->where('databaseBackups.backups.1.repo_name', 'AWS S3 Frankfurt')
            ->where('databaseBackups.backups.1.duration_seconds', 2168)
            ->where('databaseBackups.restore_from', Carbon\CarbonImmutable::createFromTimestamp(1792241141)->toIso8601String())
            ->where('auth.user.is_engineer', $isEngineer)
            ->where('auth.user.devops_problems', $isEngineer ? ['No WAL has reached the pgBackRest repositories ever.'] : []));
});

it('records nightly coverage by module and bundle sizes, separates codecov history and shows them on the code health tab', function () {
    Config::set('app.devops_token', 'test-devops-token');
    Config::set('inertia.testing.ensure_pages_exist', false);
    App\Models\DevOps\CiMetricSnapshot::query()->delete();

    expect(App\Actions\DevOps\CiMetricSnapshot\StoreCoverageSnapshot::moduleOf('app/Actions/CRM/Customer/UI'))->toBe('CRM')
        ->and(App\Actions\DevOps\CiMetricSnapshot\StoreCoverageSnapshot::moduleOf('app/Http/Resources/CRM'))->toBe('CRM')
        ->and(App\Actions\DevOps\CiMetricSnapshot\StoreCoverageSnapshot::moduleOf('app/Models/Ordering'))->toBe('Ordering')
        ->and(App\Actions\DevOps\CiMetricSnapshot\StoreCoverageSnapshot::moduleOf('app/Actions'))->toBe('Shared');

    App\Actions\DevOps\CiMetricSnapshot\StoreCoverageSnapshot::run(['head_sha' => str_repeat('a', 40), 'measured_at' => now()->subDays(40)->toIso8601String(), 'directories' => [
        'app/Actions/CRM/Customer' => [100, 40],
        'app/Models/Ordering'      => [50, 50],
    ]]);

    $this->actingAs(createAdminGuest(createGroup())->getUser())
        ->get(route('grp.devops.delivery'))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->reloadOnly('codeHealth', fn (Inertia\Testing\AssertableInertia $reload) => $reload
                ->where('codeHealth.coverage.coverage', 60)
                ->where('codeHealth.coverage.change', null)));

    App\Actions\DevOps\CiMetricSnapshot\StoreCoverageSnapshot::run(['run_id' => 9300, 'head_sha' => str_repeat('d', 40), 'measured_at' => now()->subDays(35)->toIso8601String(), 'directories' => [
        'app/Actions/CRM/Customer' => [100, 40],
        'app/Models/Ordering'      => [50, 50],
    ]]);

    $coverage = ['run_id' => 9301, 'head_sha' => str_repeat('c', 40), 'directories' => [
        'app/Actions/CRM/Customer'      => [100, 70],
        'app/Http/Resources/CRM'        => [100, 70],
        'app/Actions/Ordering/Order'    => [50, 50],
        'app/Models/Ordering'           => [50, 0],
    ]];
    $this->postJson(route('devops.coverage.store'), $coverage)->assertForbidden();
    $this->postJson(route('devops.coverage.store'), [...$coverage, 'directories' => ['app/Actions/CRM' => [-1, 0]]], ['X-DEVOPS-TOKEN' => 'test-devops-token'])->assertUnprocessable();
    $this->postJson(route('devops.coverage.store'), $coverage, ['X-DEVOPS-TOKEN' => 'test-devops-token'])->assertOk()->assertJson(['coverage' => 63.33]);

    $bundle = ['files' => 3, 'js_bytes' => 2_000_000, 'css_bytes' => 100_000, 'gzip_bytes' => 600_000, 'largest' => [['file' => 'assets/app-x.js', 'bytes' => 1_500_000, 'gzip_bytes' => 400_000]]];
    $this->postJson(route('devops.bundle-sizes.store'), ['run_id' => 9302, 'head_sha' => str_repeat('c', 40), 'bundles' => ['grp' => $bundle, 'iris' => [...$bundle, 'largest' => []]]], ['X-DEVOPS-TOKEN' => 'test-devops-token'])->assertOk();

    $this->actingAs(createAdminGuest(createGroup())->getUser())
        ->get(route('grp.devops.delivery'))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->component('Devops/Delivery', false)
            ->missing('codeHealth')
            ->reloadOnly('codeHealth', fn (Inertia\Testing\AssertableInertia $reload) => $reload
            ->where('codeHealth.coverage.coverage', 63.33)
            ->where('codeHealth.coverage.change', 3.33)
            ->where('codeHealth.coverage.modules.0', ['module' => 'CRM', 'lines' => 200, 'hits' => 140, 'coverage' => 70, 'change' => 30])
            ->where('codeHealth.coverage.modules.1.coverage', 50)
            ->has('codeHealth.coverage_history', 3)
            ->where('codeHealth.coverage_history.0.source', 'codecov')
            ->where('codeHealth.coverage_history.2.source', 'aiku')
            ->where('codeHealth.bundles.bytes', 4_200_000)
            ->where('codeHealth.bundles.gzip_bytes', 1_200_000)
            ->where('codeHealth.bundles.bundles.0.name', 'grp')
            ->where('codeHealth.bundles.bundles.0.largest.0.file', 'assets/app-x.js')
            ->has('codeHealth.bundle_history', 1)));
});

it('checks writing quality on request, keeps only suggestions found in the text and records the cost', function () {
    Config::set('services.openrouter.api_key', 'or-key');
    DB::table('ai_usages')->where('feature', 'CheckWritingQuality')->delete();

    Http::fake([
        'openrouter.ai/api/v1/chat/completions' => Http::response([
            'model'   => 'deepseek/deepseek-v4.1-flash',
            'choices' => [['message' => ['content' => json_encode(['issues' => [
                ['segment' => 'text', 'quote' => 'Elevate your experience', 'category' => 'cliche', 'explanation' => 'Stock phrase.', 'suggestion' => 'Light it after dinner'],
                ['segment' => 'text', 'quote' => 'words that are not in the text', 'category' => 'filler', 'explanation' => 'Invented.', 'suggestion' => ''],
                ['segment' => 'text', 'quote' => 'truly amazing', 'category' => 'not-a-category', 'explanation' => 'Overselling.', 'suggestion' => ''],
            ]])]]],
            'usage'   => ['prompt_tokens' => 900, 'completion_tokens' => 300, 'cost' => 0.0004],
        ]),
    ]);

    $this->actingAs(createAdminGuest(createGroup())->getUser())
        ->postJson(route('grp.json.writing_quality.check'), [
            'context'  => 'product_description',
            'segments' => [['id' => 'text', 'text' => '<p>Elevate your experience with this <strong>truly amazing</strong> soy candle.</p>']],
        ])
        ->assertOk()
        ->assertJsonCount(2, 'issues')
        ->assertJsonPath('issues.0.quote', 'Elevate your experience')
        ->assertJsonPath('issues.0.suggestion', 'Light it after dinner')
        ->assertJsonPath('issues.1.quote', 'truly amazing')
        ->assertJsonPath('issues.1.category', 'tone');

    Http::assertSent(fn ($request) => $request['model'] === 'deepseek/deepseek-v4.1-flash'
        && $request['reasoning'] === ['enabled' => false]
        && str_contains($request['messages'][1]['content'], 'Elevate your experience with this truly amazing soy candle.'));

    expect(DB::table('ai_usages')->where('feature', 'CheckWritingQuality')->count())->toBe(1);

    $this->postJson(route('grp.json.writing_quality.check'), ['context' => 'poem', 'segments' => [['id' => 'text', 'text' => 'Hi']]])
        ->assertJsonValidationErrors('context');
});

it('warns engineers everywhere when the disaster recovery rehearsal is overdue and clears it once a rehearsal is recorded', function () {
    $user = createAdminGuest(createGroup())->getUser();
    $isEngineer = App\Models\Helpers\Ticket::canBeManagedBy($user) && $user->hasGroupAccess();

    App\Models\DevOps\DisasterRecoveryRehearsal::create(['rehearsed_on' => now()->toDateString(), 'next_due_on' => now()->subDays(3)->toDateString()]);
    Cache::forget(App\Models\DevOps\DisasterRecoveryRehearsal::ISSUE_CACHE_KEY);
    Cache::forget(App\Actions\DevOps\MonitorDatabaseReplicas::PROBLEMS_CACHE_KEY);

    $this->actingAs($user)
        ->get(route('grp.devops.servers.index'))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->component('Devops/Servers', false)
            ->where('disasterRecovery.days_until_due', -3)
            ->where('disasterRecovery.issue', fn (string $issue) => str_contains($issue, 'was due on'))
            ->where('auth.user.devops_problems', fn ($problems) => collect($problems)->contains(fn (string $problem) => str_contains($problem, 'disaster recovery')) === $isEngineer));

    $this->actingAs($user)
        ->post(route('grp.devops.disaster_recovery_rehearsals.store'), ['rehearsed_on' => now()->addDay()->toDateString(), 'next_due_on' => now()->addMonths(3)->toDateString()])
        ->assertSessionHasErrors('rehearsed_on');

    $this->actingAs($user)
        ->post(route('grp.devops.disaster_recovery_rehearsals.store'), ['rehearsed_on' => now()->toDateString(), 'next_due_on' => now()->addMonths(3)->toDateString(), 'notes' => 'Second rehearsal from the PDF'])
        ->assertRedirect();

    $this->actingAs($user)
        ->get(route('grp.devops.servers.index'))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->where('disasterRecovery.issue', null)
            ->where('disasterRecovery.last.notes', 'Second rehearsal from the PDF')
            ->where('disasterRecovery.last.user', $user->contact_name ?: $user->username)
            ->where('auth.user.devops_problems', []));
});

it('records varnish per web box from the server metrics sampler and charts it on the websites dashboard', function () {
    Config::set('app.devops_token', 'test-devops-token');
    $this->freezeTime();

    $sample = ['cpu_percent' => 10, 'memory_percent' => 20, 'disks' => []];
    $post   = fn (string $slug, array $extra) => $this->postJson(route('devops.host.metrics.store', ['serverSlug' => $slug]), [...$sample, ...$extra], ['X-DEVOPS-TOKEN' => 'test-devops-token']);

    $post('varnish-box-a', ['varnish_hits' => 60, 'varnish_misses' => 20, 'varnish_memory_mb' => 250.5])->assertOk();
    $post('varnish-box-b', ['varnish_hits' => 30, 'varnish_misses' => 10, 'varnish_memory_mb' => 100])->assertOk();
    $post('varnish-box-c', [])->assertOk();
    $post('varnish-box-a', ['varnish_hits' => -1])->assertUnprocessable();

    $this->artisan('server-metrics:aggregate')->assertSuccessful();

    $hour = DB::table('server_metric_hours')->join('servers', 'servers.id', 'server_metric_hours.server_id')->where('servers.slug', 'varnish-box-a')->first();
    expect((int) $hour->varnish_hits)->toBe(60)
        ->and((int) $hour->varnish_misses)->toBe(20)
        ->and((float) $hour->varnish_memory_max)->toBe(250.5);

    AppDeployment::create(['semantic_version' => 'v9.9.9-varnish', 'commit_hash' => 'varnish']);

    $this->actingAs(createAdminGuest(createGroup())->getUser());

    $this->get(route('grp.websites.index', ['tab' => 'varnish']))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->component('Org/Web/WebsitesDashboard', false)
            ->where('varnish.range', '1h')
            ->has('varnish.buckets', 60)
            ->where('varnish.hosts.varnish-box-a.hits.59', 60)
            ->where('varnish.hosts.varnish-box-a.memory_mb.59', 250.5)
            ->where('varnish.hosts.varnish-box-b.misses.59', 10)
            ->missing('varnish.hosts.varnish-box-c')
            ->has('varnish.page_views', 60)
            ->where('varnish.releases', fn ($releases) => collect($releases)->contains(fn ($release) => $release['label'] === 'v9.9.9-varnish' && $release['index'] === 59)));

    $this->get(route('grp.websites.index', ['tab' => 'varnish', 'varnish_range' => '7d']))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->where('varnish.range', '7d')
            ->has('varnish.buckets', 168)
            ->where('varnish.hosts.varnish-box-a.hits.167', 60));

    $this->get(route('grp.websites.index', ['tab' => 'varnish']))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->where('varnish.range', '7d'));
});

it('announces and clears a maintenance notice', function () {
    Event::fake([MaintenanceNoticeWebsocketEvent::class]);

    $startsAt = now('UTC')->addHour()->startOfMinute();

    $this->artisan('maintenance:announce', ['starts_at' => $startsAt->toDateTimeString(), 'minutes' => 20])
        ->assertSuccessful();

    expect(AnnounceMaintenance::current())->toBe(['starts_at' => $startsAt->toIso8601String(), 'minutes' => 20]);
    Event::assertDispatched(MaintenanceNoticeWebsocketEvent::class, fn ($event) => $event->broadcastWith()['notice']['minutes'] === 20);

    $this->artisan('maintenance:announce', ['starts_at' => now('UTC')->subHours(2)->toDateTimeString(), 'minutes' => 10])
        ->assertFailed();

    $this->artisan('maintenance:announce', ['--clear' => true])->assertSuccessful();

    expect(AnnounceMaintenance::current())->toBeNull();
    Event::assertDispatched(MaintenanceNoticeWebsocketEvent::class, fn ($event) => $event->broadcastWith()['notice'] === null);
});

it('starts the Claude routine of a job only when it is on, in hours and has work, never twice, and takes turns', function () {
    $group = createGroup();
    $url   = fn (string $triggerId) => sprintf(App\Actions\Chat\ClaudeRoutine\StartClaudeRoutines::URL, $triggerId);
    $job   = App\Enums\CRM\Livechat\ClaudeRoutineJobEnum::CHAT_FAST;
    $make  = fn (string $account, string $triggerId) => App\Models\Chat\ClaudeRoutine::create(['group_id' => $group->id, 'job' => $job, 'account' => $account, 'trigger_id' => $triggerId, 'api_key' => 'sk-ant-test-'.$account, 'api_key_set_at' => now(), 'is_on' => true]);
    $start = fn () => App\Actions\Chat\ClaudeRoutine\StartClaudeRoutines::make()->handle();
    $ok    = Http::response(['type' => 'routine_fire', 'claude_code_session_url' => 'https://claude.ai/code/session_1']);
    $later = fn (int $minutes) => Illuminate\Support\Carbon::setTestNow(now()->addMinutes($minutes));

    App\Models\Chat\ClaudeRoutine::query()->delete();
    Illuminate\Support\Carbon::setTestNow('2026-12-01 08:00:00');
    $hasWork = false;
    App\Actions\Chat\ClaudeRoutine\HasClaudeRoutineWork::mock()->shouldReceive('handle')->andReturnUsing(function () use (&$hasWork) {
        return $hasWork instanceof Closure ? (bool) $hasWork() : $hasWork;
    });

    $first  = $make('first', 'trig_first');
    $second = $make('second', 'trig_second');
    $answer = $ok;
    Http::fake(function ($request) use (&$answer) {
        return is_callable($answer) ? $answer($request) : $answer;
    });

    expect($start())->toBe([]);
    Http::assertNothingSent();

    $hasWork = true;
    expect($start())->toBe(['chat_fast on first'])
        ->and($start())->toBe([])
        ->and($first->refresh()->last_session_url)->toBe('https://claude.ai/code/session_1');
    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request->url() === $url('trig_first')
        && $request->method() === 'POST'
        && $request->hasHeader('Authorization', 'Bearer sk-ant-test-first')
        && $request->hasHeader('anthropic-version')
        && $request->body() === '');

    $later(1);
    expect($start())->toBe([]);
    $later(1);
    expect($start())->toBe(['chat_fast on second']);

    $later(5);
    $answer = Http::response([], 503);
    expect($start())->toBe(['chat_fast on first'])
        ->and($first->refresh()->last_error)->toContain('503')
        ->and($first->last_session_url)->toBeNull()
        ->and($start())->toBe([]);

    $later(5);
    $answer = Http::response([], 408);
    $sent   = Http::recorded()->count();
    expect($start())->toBe(['chat_fast on second'])
        ->and($second->refresh()->stopped_at)->toBeNull()
        ->and($second->last_error)->toContain('408')
        ->and(Http::recorded()->count())->toBe($sent + 1);

    $later(5);
    $answer = $ok;
    expect($start())->toBe(['chat_fast on first']);

    $later(5);
    $answer = fn () => throw new Illuminate\Http\Client\ConnectionException('timed out');
    expect($start())->toBe(['chat_fast on second'])
        ->and($second->refresh()->last_error)->toContain('did not answer')
        ->and($start())->toBe([]);
    Http::assertSentCount(5);

    $later(5);
    $startedAt = $first->refresh()->last_started_at;
    $answer    = fn ($request) => str_contains($request->url(), 'trig_first') ? Http::response([], 429, ['Retry-After' => '600']) : $ok;
    expect($start())->toBe(['chat_fast on second'])
        ->and($first->refresh()->last_started_at->equalTo($startedAt))->toBeTrue()
        ->and($first->retry_after_at->equalTo(now()->addMinutes(10)))->toBeTrue()
        ->and($second->refresh()->last_error)->toBeNull();

    $later(15);
    $answer = fn ($request) => str_contains($request->url(), 'trig_first') ? Http::response([], 401) : $ok;
    expect($start())->toBe(['chat_fast on second'])
        ->and($first->refresh()->stopped_at)->not->toBeNull()
        ->and($first->last_error)->toContain('refused the key');

    $later(5);
    $second->update(['is_on' => false]);
    expect($start())->toBe([]);

    $second->update(['is_on' => true]);
    $answer = Http::response([], 400);
    expect($start())->toBe([])
        ->and($second->refresh()->stopped_at)->toBeNull()
        ->and($second->retry_after_at->equalTo(now()->addMinutes(30)))->toBeTrue();
    $later(31);

    $third  = $make('third', 'trig_third');
    $answer = $ok;
    $sent   = Http::recorded()->count();
    $hasWork = fn () => DB::table('claude_routines')->where('id', $third->id)->update(['last_started_at' => now()]);
    expect($start())->toBe([])
        ->and(Http::recorded()->count())->toBe($sent);
    $hasWork = true;
    $third->delete();
    $second->update(['is_on' => false]);

    App\Actions\Chat\ClaudeRoutine\SaveClaudeRoutine::make()->handle($group, ['job' => $job->value, 'account' => 'first', 'api_key' => 'sk-ant-new']);
    $answer = $ok;
    expect($start())->toBe(['chat_fast on first'])
        ->and($first->refresh()->last_error)->toBeNull();

    Illuminate\Support\Carbon::setTestNow('2026-12-05 10:00:00');
    expect($start())->toBe([])
        ->and($job->gapMinutes(now()))->toBeNull()
        ->and(App\Enums\CRM\Livechat\ClaudeRoutineJobEnum::WHATSAPP_AFTER_HOURS->gapMinutes(now()))->toBe(15)
        ->and(App\Enums\CRM\Livechat\ClaudeRoutineJobEnum::NORMAL->gapMinutes(now()))->toBeNull()
        ->and(App\Enums\CRM\Livechat\ClaudeRoutineJobEnum::NORMAL->gapMinutes(Illuminate\Support\Carbon::parse('2026-12-01 19:05')))->toBeNull()
        ->and(App\Enums\CRM\Livechat\ClaudeRoutineJobEnum::NORMAL->gapMinutes(Illuminate\Support\Carbon::parse('2026-12-01 04:59')))->toBeNull()
        ->and(App\Enums\CRM\Livechat\ClaudeRoutineJobEnum::NORMAL->gapMinutes(Illuminate\Support\Carbon::parse('2026-12-01 02:05')))->toBeNull()
        ->and(App\Enums\CRM\Livechat\ClaudeRoutineJobEnum::NORMAL->gapMinutes(Illuminate\Support\Carbon::parse('2026-12-07 02:05')))->toBe(15)
        ->and(App\Enums\CRM\Livechat\ClaudeRoutineJobEnum::NORMAL->gapMinutes(Illuminate\Support\Carbon::parse('2026-12-07 10:05', 'Asia/Kuala_Lumpur')))->toBe(15)
        ->and(App\Enums\CRM\Livechat\ClaudeRoutineJobEnum::NORMAL->gapMinutes(Illuminate\Support\Carbon::parse('2026-12-01 13:30', 'Asia/Kuala_Lumpur')))->toBe(15)
        ->and(App\Enums\CRM\Livechat\ClaudeRoutineJobEnum::NORMAL->gapMinutes(Illuminate\Support\Carbon::parse('2026-12-01 10:00')))->toBe(5)
        ->and(App\Enums\CRM\Livechat\ClaudeRoutineJobEnum::NORMAL->gapMinutes(Illuminate\Support\Carbon::parse('2026-12-01 16:00')))->toBeNull()
        ->and(App\Enums\CRM\Livechat\ClaudeRoutineJobEnum::WHATSAPP_AFTER_HOURS->gapMinutes(Illuminate\Support\Carbon::parse('2026-12-01 12:00')))->toBeNull();

    $competitors = App\Enums\CRM\Livechat\ClaudeRoutineJobEnum::COMPETITOR_MATCHES;
    $starts      = 0;
    $make('matches', 'trig_matches')->update(['job' => $competitors]);
    App\Models\Chat\ClaudeRoutine::where('job', '!=', $competitors->value)->delete();
    foreach (range(0, 24 * 60 - 1, 5) as $minute) {
        Illuminate\Support\Carbon::setTestNow(Illuminate\Support\Carbon::parse('2026-12-02 00:00:05')->addMinutes($minute));
        $starts += count($start());
    }
    expect($starts)->toBe(2);

    $starts = 0;
    foreach (['03:00:00', '03:59:30', '04:00:30', '04:59:00', '04:59:59'] as $time) {
        Illuminate\Support\Carbon::setTestNow("2026-12-03 $time");
        $starts += count($start());
    }
    expect($starts)->toBe(2)
        ->and($competitors->gapMinutes(Illuminate\Support\Carbon::parse('2026-12-02 11:00', 'Asia/Kuala_Lumpur')))->toBe(61)
        ->and($competitors->gapMinutes(Illuminate\Support\Carbon::parse('2026-12-02 13:00', 'Asia/Kuala_Lumpur')))->toBeNull();

    App\Models\Chat\ClaudeRoutine::query()->delete();
    Illuminate\Support\Carbon::setTestNow();
});

it('shares Monday mornings with the accounts that help then, never when normal CS is off everywhere', function () {
    $group = createGroup();
    $start = fn () => App\Actions\Chat\ClaudeRoutine\StartClaudeRoutines::make()->handle();
    $later = fn () => Illuminate\Support\Carbon::setTestNow(now()->addMinutes(15));
    $make  = fn (string $account, array $data) => App\Models\Chat\ClaudeRoutine::create(['group_id' => $group->id, 'job' => App\Enums\CRM\Livechat\ClaudeRoutineJobEnum::NORMAL, 'account' => $account, 'trigger_id' => 'trig_'.$account, 'api_key' => 'sk-ant-test', 'api_key_set_at' => now(), ...$data]);

    App\Models\Chat\ClaudeRoutine::query()->delete();
    App\Actions\Chat\ClaudeRoutine\HasClaudeRoutineWork::mock()->shouldReceive('handle')->andReturn(true);
    Http::fake(['*' => Http::response(['claude_code_session_url' => 'https://claude.ai/code/session_1'])]);
    Illuminate\Support\Carbon::setTestNow('2026-12-07 02:00:00');

    $main = $make('main', ['is_on' => true]);
    $make('helper', ['helps_on_mondays' => true]);
    $make('off', []);

    expect($start())->toBe(['normal on main']);
    $later();
    expect($start())->toBe(['normal on helper']);
    $later();
    expect($start())->toBe(['normal on main']);

    $main->update(['is_on' => false]);
    $later();
    expect($start())->toBe([]);

    $main->update(['is_on' => true]);
    Illuminate\Support\Carbon::setTestNow('2026-12-07 08:00:00');
    expect($start())->toBe(['normal on main']);
    $later();
    expect($start())->toBe(['normal on main']);

    Illuminate\Support\Carbon::setTestNow('2026-12-08 05:00:00');
    expect($start())->toBe(['normal on main']);
    $later();
    expect($start())->toBe(['normal on main']);

    App\Models\Chat\ClaudeRoutine::query()->delete();
    Illuminate\Support\Carbon::setTestNow();
});

it('lets only the lead engineer with unrestricted SQL set up Claude routines, always off at first, and never shows or records the key', function () {
    $group = createGroup();
    $admin = createAdminGuest($group)->getUser();
    $key   = 'sk-ant-oat01-'.Illuminate\Support\Str::random(40);
    App\Models\Chat\ClaudeRoutine::query()->delete();

    setPermissionsTeamId($group->id);
    $borrower = App\Actions\SysAdmin\Guest\StoreGuest::make()->action($group, array_merge(App\Models\SysAdmin\Guest::factory()->definition(), ['positions' => []]))->getUser();
    $borrower->borrowPermissionsFrom($admin);
    $this->actingAs($borrower)->post(route('grp.ai.claude.routines.save'), ['job' => 'normal', 'account' => 'raul@', 'trigger_id' => 'trig_1', 'api_key' => $key])->assertForbidden();
    expect(App\Models\Chat\ClaudeRoutine::count())->toBe(0);

    $leadEngineer = App\Actions\SysAdmin\Guest\StoreGuest::make()->action($group, array_merge(App\Models\SysAdmin\Guest::factory()->definition(), ['positions' => []]))->getUser();
    $canManage    = fn () => App\Models\Chat\ClaudeRoutine::canBeManagedBy($leadEngineer->refresh());
    $leadEngineer->assignRole('help-desk-supervisor');
    expect($canManage())->toBeFalse();
    $leadEngineer->pseudoJobPositions()->attach(App\Models\HumanResources\JobPosition::where('group_id', $group->id)->where('code', 'gp-hd-m')->firstOrFail()->id, ['group_id' => $group->id, 'scopes' => []]);
    expect($canManage())->toBeFalse();
    $this->actingAs($leadEngineer)->post(route('grp.ai.claude.routines.save'), ['job' => 'normal', 'account' => 'lead@', 'trigger_id' => 'trig_lead', 'api_key' => $key])->assertForbidden();
    $leadEngineer->update(['mcp_sql_unrestricted' => true]);
    expect($canManage())->toBeTrue()
        ->and($leadEngineer->isGroupAdminThemselves())->toBeFalse();
    $this->actingAs($leadEngineer)->post(route('grp.ai.claude.routines.save'), ['job' => 'normal', 'account' => 'lead@', 'trigger_id' => 'trig_lead', 'api_key' => $key])->assertSessionHasNoErrors()->assertRedirect();
    expect(App\Models\Chat\ClaudeRoutine::sole()->is_on)->toBeFalse();
    App\Models\Chat\ClaudeRoutine::query()->delete();
    $borrower->borrowPermissionsFrom($leadEngineer);
    $borrower->update(['mcp_sql_unrestricted' => true]);
    expect(App\Models\Chat\ClaudeRoutine::canBeManagedBy($borrower))->toBeFalse();
    $leadEngineer->update(['is_bot' => true]);
    expect($canManage())->toBeFalse();
    $this->actingAs($leadEngineer)->post(route('grp.ai.claude.routines.save'), ['job' => 'normal', 'account' => 'lead@', 'trigger_id' => 'trig_lead', 'api_key' => $key])->assertForbidden();
    $leadEngineer->update(['is_bot' => false]);

    $admin->update(['mcp_sql_unrestricted' => true]);
    expect($admin->isGroupAdminThemselves())->toBeTrue()
        ->and(App\Models\Chat\ClaudeRoutine::canBeManagedBy($admin))->toBeFalse();
    $this->actingAs($admin)->post(route('grp.ai.claude.routines.save'), ['job' => 'normal', 'account' => 'raul@', 'trigger_id' => 'trig_1', 'api_key' => $key])->assertForbidden();
    expect(App\Models\Chat\ClaudeRoutine::count())->toBe(0);

    $user = $leadEngineer->refresh();
    $post = fn (array $data) => $this->actingAs($user)->from(route('grp.ai.claude.dashboard'))->post(route('grp.ai.claude.routines.save'), ['job' => 'normal', 'account' => 'raul@', ...$data]);

    config(['audit.console' => true]);
    App\Models\Chat\ClaudeRoutine::enableAuditing();

    $post(['is_on' => true])->assertSessionHasErrors('trigger_id');
    $post(['trigger_id' => 'trig_1/../x', 'api_key' => $key])->assertSessionHasErrors('trigger_id');
    expect(session()->getOldInput('api_key'))->toBeNull();

    $post(['trigger_id' => 'trig_1', 'api_key' => $key])->assertSessionHasNoErrors();
    $routine = App\Models\Chat\ClaudeRoutine::sole();
    expect($routine->is_on)->toBeFalse()
        ->and($routine->api_key)->toBe($key)
        ->and($routine->getRawOriginal('api_key'))->not->toContain($key)
        ->and($routine->toArray())->not->toHaveKey('api_key');

    $post(['trigger_id' => 'trig_2'])->assertSessionHasErrors('api_key');
    $post(['account' => 'artha@', 'trigger_id' => 'trig_1', 'api_key' => $key])->assertSessionHasErrors('trigger_id');

    $post(['job' => 'chat_fast', 'helps_on_mondays' => true])->assertSessionHasErrors('helps_on_mondays');
    $post(['is_on' => true])->assertSessionHasNoErrors();
    expect($routine->refresh()->is_on)->toBeTrue()
        ->and($routine->api_key)->toBe($key);

    $audits = DB::table('audits')->where('auditable_type', 'ClaudeRoutine')->where('auditable_id', $routine->id)->get();
    expect($audits)->toHaveCount(2)
        ->and($audits->toJson())->not->toContain($key)->not->toContain('"api_key\\"')
        ->and($audits->last()->user_id)->toBe($user->id);

    $this->actingAs($admin)->get(route('grp.ai.claude.dashboard'))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->where('claudeRoutines.can_edit', false)->where('claudeRoutines.routines.0.trigger_id', null));
    $admin->update(['mcp_sql_unrestricted' => false]);

    $this->actingAs($user)->get(route('grp.ai.claude.dashboard'))
        ->assertDontSee($key)
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->where('claudeRoutines.can_edit', true)
            ->where('claudeRoutines.routines.0.is_on', true)
            ->missing('claudeRoutines.routines.0.api_key'));

    $routine->delete();
});

it('adds up what the Claude runs used per day, job and account, and never takes an uncounted run as zero', function () {
    $group = createGroup();
    App\Models\Chat\ChatAiRun::query()->delete();

    $row = fn (array $row) => [...['by' => 'main', 'model' => 'claude-opus-5-5', 'transcripts' => 1, 'input' => 0, 'cache_write_5m' => 0, 'cache_write_1h' => 0, 'cache_read' => 0, 'output' => 0], ...$row];
    $run = fn (array $data) => App\Models\Chat\ChatAiRun::factory()->create([...['group_id' => $group->id, 'account' => 'artha@', 'finished_at' => now()], ...$data]);

    $run([
        'counts' => ['draft' => ['email' => 3, 'whatsapp' => 1], 'spam' => ['email' => 5]],
        'tokens' => [
            $row(['input' => 1_000_000, 'cache_write_5m' => 100_000, 'cache_read' => 1_000_000]),
            $row(['by' => 'workers', 'model' => 'claude-sonnet-5-5[1m]', 'cache_write_1h' => 500_000, 'output' => 100_000]),
        ],
    ]);
    $run(['kind' => 'early_sweep', 'found_nothing' => true, 'tokens' => [$row(['output' => 10_000])]]);
    $run(['counts' => ['draft' => ['email' => 2]]]);
    $run(['tokens' => [$row(['input' => 5]), $row(['model' => 'claude-unknown-9', 'input' => 5])]]);
    $run(['kind' => 'manual', 'tokens' => [$row(['input' => 5])]]);
    $run(['kind' => 'competitor_matches', 'counts' => ['checked' => ['match' => 50]]]);
    $run(['started_at' => now()->subDays(App\Actions\Chat\ClaudeRoutine\GetClaudeRunStats::DAYS + 1)]);

    $stats = App\Actions\Chat\ClaudeRoutine\GetClaudeRunStats::run($group);
    $rows  = collect($stats['rows'])->keyBy('job');

    expect($rows->keys()->sort()->values()->all())->toBe(['competitor_matches', 'normal'])
        ->and($rows['normal'])->toMatchArray(['runs' => 4, 'no_result' => 2, 'results' => 6, 'counted_runs' => 2, 'counted_results' => 4, 'tokens' => 2_710_000])
        ->and(round($rows['normal']['cost'], 4))->toBe(7.9)
        ->and(round($rows['normal']['workers_cost'], 4))->toBe(3.0)
        ->and($rows['competitor_matches'])->toMatchArray(['runs' => 1, 'results' => 50, 'counted_runs' => 0, 'tokens' => 0]);

    $admin = createAdminGuest($group)->getUser();
    $this->actingAs($admin)->get(route('grp.ai.claude.dashboard'))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->has('claudeRunStats.rows', 2)->has('claudeRunStats.jobs.competitor_matches'));

    App\Models\Chat\ChatAiRun::query()->delete();
    App\Models\Chat\ChatAiAccountUsageSample::query()->delete();
    $resets = now()->addDays(3)->startOfHour();
    $read   = fn (string $account, float $percent, int $hoursAgo, $resetsAt = null) => App\Models\Chat\ChatAiAccountUsageSample::create(['group_id' => $group->id, 'account' => $account, 'percent_used' => $percent, 'resets_at' => $resetsAt ?? $resets, 'sampled_at' => now()->subHours($hoursAgo)]);
    $spent  = fn (string $account, int $dollars, int $hoursAgo, array $data = []) => $run(['account' => $account, 'started_at' => now()->subHours($hoursAgo), 'finished_at' => now()->subHours($hoursAgo)->addMinutes(10), 'tokens' => [$row(['input' => $dollars * 250_000])], ...$data]);

    $read('raul@ · Team', 10, 20);
    $spent('raul@ · Team', 14, 19, ['counts' => ['draft' => ['email' => 2]]]);
    $spent('raul@ · Team', 100, 21);
    $read('raul@ · Team', 13, 15);
    $read('raul@ · Team', 15, 10);
    $spent('raul@ · Team', 7, 8, ['kind' => 'chat']);
    $read('raul@ · Team', 22, 5);
    $read('raul@ · Team', 21, 4);
    $read('raul@ · Team', 2, 3);
    $read('raul@ · Team', 40, 1, $resets->copy()->addWeek());
    $spent('raul@ · Team', 90, 5, ['started_at' => now()->subHours(5)->subMinutes(12), 'finished_at' => now()->subHours(5)->subMinutes(5), 'kind' => 'manual']);
    $read('dev@', 10, 20);
    $spent('dev@', 5, 19);
    $read('dev@', 14, 10);

    $read('reset@', 60, 20);
    $read('reset@', 3, 19);
    $spent('reset@', 900, 10);
    $read('reset@', 4, 5);
    $read('reset@', 66, 1);
    $spent('louis@', 5, 1, ['finished_at' => null, 'last_activity_at' => now()->subHour()]);

    expect(App\Actions\Chat\ClaudeRoutine\EstimateClaudeSubscriptionPoint::run($group))->toEqual(['raul@ · Team' => 2.0, 'reset@' => 900 / 65]);

    $this->actingAs($admin)->get(route('grp.ai.claude.accounts.show', ['account' => 'raul@ · Team']))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->component('Ai/ClaudeRuns', false)
            ->where('overview.group_by', 'job')
            ->where('navigation.previous.route.parameters.account', 'dev@')
            ->where('navigation.next.route.parameters.account', 'reset@')
            ->where('overview.readings', fn ($readings) => collect($readings)->pluck('percent')->map(fn ($percent) => $percent === null ? null : (int) $percent)->all() === [10, 13, 15, 22, 21, null, 2, null, 40])
            ->has('overview.usage.percent_used')
            ->where('overview.stats.rows', fn ($rows) => collect($rows)->sum('subscription_percent') == 60.5 && collect($rows)->sum('seconds') === 1800 && collect($rows)->pluck('account')->unique()->all() === ['raul@ · Team'])
            ->missing('runs'));

    $this->actingAs($admin)->get(route('grp.ai.claude.accounts.show', ['account' => 'raul@ · Team', 'tab' => 'runs', 'runs_sort' => 'started_at']))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->missing('overview')
            ->has('runs.data', 3)
            ->where('runs.data.1.results', 2)
            ->where('runs.data.1.seconds', 600)
            ->where('runs.data.1.tokens', 3_500_000)
            ->where('runs.data.1.share_percent', fn ($share) => (float) $share === 7.0));

    $this->actingAs($admin)->get(route('grp.ai.claude.jobs.show', ['job' => 'normal', 'tab' => 'runs']))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->has('runs.data', 5)
            ->where('runs.data.0.account', 'louis@')
            ->where('runs.data.0.state', 'stopped')
            ->where('runs.data.0.share_percent', null));
    $this->actingAs($admin)->get(route('grp.ai.claude.jobs.show', ['job' => 'normal']))->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->where('overview.usage', null)->where('overview.group_by', 'account')->where('navigation.previous', null)->where('navigation.next.label', 'Fast chat')->where('navigation.next.route.parameters.job', 'chat_fast'));
    $this->actingAs($admin)->get(route('grp.ai.claude.accounts.show', ['account' => 'louis@']))->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->where('navigation.previous', null)->where('navigation.next', null));
    $this->actingAs($admin)->get(route('grp.ai.claude.jobs.show', ['job' => 'normal', 'tab' => 'runs', 'runs_sort' => '-seconds']))->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->where('runs.data.0.seconds', 600)->where('runs.data.4.seconds', null));
    $this->actingAs($admin)->get(route('grp.ai.claude.jobs.show', ['job' => 'nothing']))->assertNotFound();
    $this->actingAs($admin)->get(route('grp.ai.claude.accounts.show', ['account' => 'nobody@']))->assertNotFound();
    $this->actingAs(App\Actions\SysAdmin\Guest\StoreGuest::make()->action($group, array_merge(App\Models\SysAdmin\Guest::factory()->definition(), ['positions' => []]))->getUser())
        ->get(route('grp.ai.claude.jobs.show', ['job' => 'normal']))->assertForbidden();

    App\Models\Chat\ChatAiAccountUsageSample::query()->delete();

    App\Models\Chat\ChatAiRun::query()->delete();
});

describe('Alerts feed in Verba, INI-665', function () {
    beforeEach(function () {
        SendDeveloperAlert::clearFake();
        Event::fake([App\Events\StaffMessageSent::class]);
        Bus::fake([
            fn ($job) => $job instanceof Lorisleiva\Actions\Decorators\JobDecorator && $job->decorates(App\Actions\Chat\Staff\TranslateStaffMessage::class),
            fn ($job) => $job instanceof Lorisleiva\Actions\Decorators\JobDecorator && $job->decorates(App\Actions\Chat\Staff\PushStaffMessage::class),
        ]);
        $this->group     = createGroup();
        $this->engineer  = createAdminGuest($this->group)->getUser();
        $this->colleague = User::factory()->create(['group_id' => $this->group->id, 'status' => true]);
        $engineerPosition = DB::table('job_positions')->where('group_id', $this->group->id)->whereNull('organisation_id')->where('code', 'gp-hd')->value('id');
        DB::table('user_has_pseudo_job_positions')->insertOrIgnore(['user_id' => $this->colleague->id, 'job_position_id' => $engineerPosition, 'group_id' => $this->group->id, 'scopes' => '{}']);
        $this->outsider = User::factory()->create(['group_id' => $this->group->id, 'status' => true]);
        $this->feed     = App\Actions\Chat\Staff\Alert\GetStaffAlertsFeed::run($this->group->id);
        App\Actions\Chat\Staff\Alert\SyncStaffAlertsFeedMembers::run($this->feed);
        $this->latestAlert = fn () => $this->feed->messages()->with('user')->latest('id')->first();
    });

    test('the Alerts feed holds engineers and group admins by their positions, never bots or anyone else; admins join muted', function () {
        $members = $this->feed->activeParticipants()->pluck('users.id');

        expect($members)->toContain($this->engineer->id)
            ->toContain($this->colleague->id)
            ->not->toContain($this->outsider->id)
            ->not->toContain(GetAikuAssistant::run($this->group->id)->id)
            ->and(App\Actions\Chat\Staff\Alert\GetStaffAlertsFeed::run($this->group->id)->id)->toBe($this->feed->id);

        $admin         = User::factory()->create(['group_id' => $this->group->id, 'status' => true]);
        $adminPosition = DB::table('job_positions')->where('group_id', $this->group->id)->whereNull('organisation_id')->where('code', 'group-admin')->value('id');
        DB::table('user_has_pseudo_job_positions')->insert(['user_id' => $admin->id, 'job_position_id' => $adminPosition, 'group_id' => $this->group->id, 'scopes' => '{}']);
        App\Actions\Chat\Staff\Alert\SyncStaffAlertsFeedMembers::run($this->feed);
        $mutedAt = fn (User $user) => DB::table('staff_conversation_participants')->where('staff_conversation_id', $this->feed->id)->where('user_id', $user->id)->value('muted_at');

        $qa         = User::factory()->create(['group_id' => $this->group->id, 'status' => true]);
        $qaPosition = DB::table('job_positions')->where('group_id', $this->group->id)->whereNull('organisation_id')->where('code', 'gp-qa')->value('id');
        DB::table('user_has_pseudo_job_positions')->insert(['user_id' => $qa->id, 'job_position_id' => $qaPosition, 'group_id' => $this->group->id, 'scopes' => '{}']);
        App\Actions\Chat\Staff\Alert\SyncStaffAlertsFeedMembers::run($this->feed);

        expect($mutedAt($admin))->not->toBeNull()
            ->and($mutedAt($this->colleague))->toBeNull()
            ->and($this->feed->activeParticipants()->pluck('users.id'))->toContain($qa->id)
            ->and($mutedAt($qa))->toBeNull();

        $promoted = User::factory()->create(['group_id' => $this->group->id, 'status' => true]);
        DB::table('user_has_pseudo_job_positions')->insert(['user_id' => $promoted->id, 'job_position_id' => $adminPosition, 'group_id' => $this->group->id, 'scopes' => '{}']);
        App\Actions\Chat\Staff\Alert\SyncStaffAlertsFeedMembers::run($this->feed);
        $engineerPosition = DB::table('job_positions')->where('group_id', $this->group->id)->whereNull('organisation_id')->where('code', 'gp-hd')->value('id');
        DB::table('user_has_pseudo_job_positions')->insert(['user_id' => $promoted->id, 'job_position_id' => $engineerPosition, 'group_id' => $this->group->id, 'scopes' => '{}']);
        App\Actions\Chat\Staff\Alert\SyncStaffAlertsFeedMembers::run($this->feed);
        expect($mutedAt($promoted))->toBeNull();

        DB::table('staff_conversation_participants')->where('staff_conversation_id', $this->feed->id)->where('user_id', $admin->id)->update(['muted_at' => null]);
        App\Actions\Chat\Staff\Alert\SyncStaffAlertsFeedMembers::run($this->feed);
        expect($mutedAt($admin))->toBeNull();

        $page   = $this->actingAs($this->engineer)->get(route('grp.sysadmin.settings.edit'))->assertOk()->viewData('page');
        $fields = collect($page['props']['formData']['blueprint'])->firstWhere('label', 'Verba')['fields'];
        expect($fields)->not->toHaveKey('staff_chat_developer_alerts_conversation_id');
    });

    test('an alert goes to the Alerts feed as Aiku, as an open alert, and nowhere else', function () {
        Http::fake();

        expect(SendDeveloperAlert::run('🧨 **Queue Backlog Alert** 🧨', "Backlog: `queues:default` holds 9 jobs\nClear it: php artisan purge <slug>"))->toBeTrue();
        Http::assertNothingSent();

        $alert = ($this->latestAlert)();
        expect($alert->user->username)->toBe(GetAikuAssistant::USERNAME)
            ->and($alert->body)->toBe("🧨 Queue Backlog Alert 🧨\n\nBacklog: `queues:default` holds 9 jobs\nClear it: php artisan purge <slug>")
            ->and($alert->alert->status)->toBe(App\Models\Chat\StaffAlert::STATUS_OPEN);
    });

    test('an alert that cannot be raised is reported, and the monitor that sent it carries on', function () {
        $handler = Illuminate\Support\Facades\Exceptions::fake();
        App\Actions\Chat\Staff\Alert\RaiseStaffAlert::partialMock()->shouldReceive('handle')->andThrow(new RuntimeException('no Alerts feed'));

        try {
            expect(SendDeveloperAlert::run('Queue Backlog Alert', 'Backlog: 9 jobs'))->toBeFalse();
        } finally {
            App\Actions\Chat\Staff\Alert\RaiseStaffAlert::clearFake();
        }

        $handler->assertReported(fn (RuntimeException $e) => $e->getMessage() === 'no Alerts feed');
    });

    test('one open alert per key: the same words only count up, new words are Aiku\'s reply, and after resolving it starts again', function () {
        $key   = 'test:'.Str::uuid();
        $first = App\Actions\Chat\Staff\Alert\RaiseStaffAlert::run($this->group->id, 'Disk filling', 'Used: 86%', $key);
        $same  = App\Actions\Chat\Staff\Alert\RaiseStaffAlert::run($this->group->id, 'Disk filling', 'Used: 86%', $key);
        $replies = fn () => App\Models\Chat\StaffMessage::where('parent_id', $first->staff_message_id)->count();

        expect($same->id)->toBe($first->id)
            ->and($same->occurrences)->toBe(2)
            ->and($replies())->toBe(0);

        $worse = App\Actions\Chat\Staff\Alert\RaiseStaffAlert::run($this->group->id, 'Disk critical', 'Used: 96%', $key);
        expect($worse->id)->toBe($first->id)
            ->and($worse->occurrences)->toBe(3)
            ->and($replies())->toBe(1);

        App\Actions\Chat\Staff\Alert\ResolveStaffAlert::byKey($this->group->id, $key, 'Disk recovered');
        expect($first->refresh()->status)->toBe(App\Models\Chat\StaffAlert::STATUS_RESOLVED)
            ->and($first->resolved_by_user_id)->toBeNull()
            ->and($first->summary()['resolved_by'])->toBe('Aiku')
            ->and($replies())->toBe(2)
            ->and(App\Actions\Chat\Staff\Alert\ResolveStaffAlert::byKey($this->group->id, $key, 'again'))->toBeNull()
            ->and(App\Actions\Chat\Staff\Alert\RaiseStaffAlert::run($this->group->id, 'Disk filling', 'Used: 86%', $key)->id)->not->toBe($first->id);
    });

    test('the database replica monitor alerts once per problem, waits for a lost backup report, closes its alert on recovery and starts again', function () {
        $forgetState = function () {
            Cache::forget('monitor:database_replicas:alerted');
            Cache::forget(MonitorDatabaseReplicas::PGBACKREST_CACHE_KEY);
            Cache::forget(MonitorDatabaseReplicas::PGBACKREST_MISSING_SINCE_CACHE_KEY);
            Cache::forget(MonitorDatabaseReplicas::PROBLEMS_CACHE_KEY);
        };
        $forgetState();
        $replica      = fn (string $walStatus) => collect([(object) ['slot_name' => 'replica_helio_delayed', 'active' => false, 'wal_status' => $walStatus, 'retained_bytes' => 1024, 'client_addr' => null, 'state' => null, 'unapplied_bytes' => 0]]);
        $disconnected = $replica('reserved');
        $archiver     = fn (string $mode) => (object) ['archive_mode' => $mode, 'last_archived_time' => now()->addMinutes(12)->toDateTimeString(), 'last_failed_time' => null, 'archived_count' => 1, 'failed_count' => 0];
        $alerts       = fn () => App\Models\Chat\StaffAlert::where('key', MonitorDatabaseReplicas::ALERT_KEY)->orderBy('id')->get();

        $mock = MonitorDatabaseReplicas::partialMock();
        $mock->shouldReceive('replicas')->andReturn($disconnected, $disconnected, $replica('lost'), collect(), collect(), $disconnected);
        $mock->shouldReceive('archiver')->andReturn($archiver('off'), $archiver('off'), $archiver('off'), $archiver('on'), $archiver('off'), $archiver('off'));

        try {
            MonitorDatabaseReplicas::run();
            MonitorDatabaseReplicas::run();
            expect($alerts())->toHaveCount(1)
                ->and($alerts()[0]->occurrences)->toBe(1)
                ->and($alerts()[0]->message->body)->toContain('disconnected');

            MonitorDatabaseReplicas::run();
            expect($alerts())->toHaveCount(1)
                ->and($alerts()[0]->occurrences)->toBe(2);

            $this->travel(11)->minutes();
            expect(MonitorDatabaseReplicas::run())->toBe([])
                ->and($alerts()[0]->status)->toBe(App\Models\Chat\StaffAlert::STATUS_OPEN);

            expect(MonitorDatabaseReplicas::run())->toBe([])
                ->and($alerts()[0]->status)->toBe(App\Models\Chat\StaffAlert::STATUS_RESOLVED)
                ->and($alerts()[0]->resolved_by_user_id)->toBeNull();

            MonitorDatabaseReplicas::run();
            expect($alerts())->toHaveCount(2)
                ->and($alerts()[1]->status)->toBe(App\Models\Chat\StaffAlert::STATUS_OPEN);
        } finally {
            MonitorDatabaseReplicas::clearFake();
            $forgetState();
        }
    });

    test('a monitor that finds nothing wrong clears its own open alert as Aiku, once it has been quiet', function () {
        $alert = App\Actions\Chat\Staff\Alert\RaiseStaffAlert::run($this->group->id, 'Queue Backlog Alert', 'Stalled', App\Actions\DevOps\MonitorQueueBacklogs::ALERT_KEY);

        App\Actions\DevOps\SendDeveloperAlert::clear(App\Actions\DevOps\MonitorQueueBacklogs::ALERT_KEY, 'All queues healthy again', 10);
        expect($alert->refresh()->status)->toBe(App\Models\Chat\StaffAlert::STATUS_OPEN);

        $alert->update(['last_seen_at' => now()->subMinutes(11)]);
        App\Actions\DevOps\SendDeveloperAlert::clear(App\Actions\DevOps\MonitorQueueBacklogs::ALERT_KEY, 'All queues healthy again', 10);

        expect($alert->refresh()->status)->toBe(App\Models\Chat\StaffAlert::STATUS_RESOLVED)
            ->and($alert->resolved_by_user_id)->toBeNull()
            ->and(App\Models\Chat\StaffMessage::find($alert->resolution_message_id)->body)->toContain('All queues healthy again');
    });

    test('an open alert nobody resolved and that stopped firing does not swallow the next incident', function () {
        $key       = 'test:'.Str::uuid();
        $forgotten = App\Actions\Chat\Staff\Alert\RaiseStaffAlert::run($this->group->id, 'Website Down Alert', 'URL: https://down.example.test', $key);
        $forgotten->update(['last_seen_at' => now()->subHours(App\Actions\Chat\Staff\Alert\RaiseStaffAlert::STALE_HOURS + 1)]);

        $again = App\Actions\Chat\Staff\Alert\RaiseStaffAlert::run($this->group->id, 'Website Down Alert', 'URL: https://down.example.test', $key);

        expect($again->id)->not->toBe($forgotten->id)
            ->and($again->status)->toBe(App\Models\Chat\StaffAlert::STATUS_OPEN)
            ->and($forgotten->refresh()->status)->toBe(App\Models\Chat\StaffAlert::STATUS_RESOLVED)
            ->and(($this->latestAlert)()->id)->toBe($again->staff_message_id);
    });

    test('a monitor that runs often gets a short window, so a recovery between two runs starts a new alert', function () {
        $key   = 'test:'.Str::uuid();
        $first = App\Actions\Chat\Staff\Alert\RaiseStaffAlert::run($this->group->id, 'Website Down Alert', 'URL: https://down.example.test', $key, 10);
        $first->update(['last_seen_at' => now()->subMinutes(11)]);

        $again = App\Actions\Chat\Staff\Alert\RaiseStaffAlert::run($this->group->id, 'Website Down Alert', 'URL: https://down.example.test', $key, 10);
        $still = App\Actions\Chat\Staff\Alert\RaiseStaffAlert::run($this->group->id, 'Website Down Alert', 'URL: https://down.example.test', $key, 10);

        expect($again->id)->not->toBe($first->id)
            ->and($still->id)->toBe($again->id)
            ->and($still->occurrences)->toBe(2);
    });

    test('people cannot start a message in the Alerts feed, but members reply to an alert, own it and resolve it', function () {
        $alert = App\Actions\Chat\Staff\Alert\RaiseStaffAlert::run($this->group->id, 'Orders nobody can see', '3 orders', 'test:'.Str::uuid());

        $this->actingAs($this->colleague)->postJson(route('grp.chat.staff.conversations.messages.store', $this->feed->ulid), ['body' => 'chatting here'])->assertUnprocessable();
        $this->actingAs($this->colleague)->postJson(route('grp.chat.staff.conversations.messages.store', $this->feed->ulid), ['body' => 'looking', 'parent_id' => $alert->staff_message_id])->assertSuccessful();
        expect(fn () => App\Actions\Chat\Staff\Scheduled\ScheduleStaffMessage::ensureSendable($this->colleague, null, $this->feed, 'later', false))
            ->toThrow(Illuminate\Validation\ValidationException::class);
        $elsewhere = App\Actions\Chat\Staff\SendStaffBotMessage::run($this->colleague, 'A notice', 'elsewhere');
        expect(fn () => App\Actions\Chat\Staff\SendStaffMessage::run($this->feed, $this->colleague, ['body' => 'sneaky', 'parent_id' => $elsewhere->id]))
            ->toThrow(Illuminate\Validation\ValidationException::class);

        $this->actingAs($this->outsider)->postJson(route('grp.chat.staff.alerts.acknowledge', $alert->id))->assertForbidden();

        $this->actingAs($this->colleague)->postJson(route('grp.chat.staff.alerts.acknowledge', $alert->id))->assertSuccessful()
            ->assertJsonPath('status', 'acknowledged')
            ->assertJsonPath('acknowledged_by', $this->colleague->chatName());
        $this->actingAs($this->engineer)->postJson(route('grp.chat.staff.alerts.acknowledge', $alert->id))->assertSuccessful()
            ->assertJsonPath('acknowledged_by', $this->colleague->chatName());

        $this->actingAs($this->engineer)->postJson(route('grp.chat.staff.alerts.resolve', $alert->id))->assertSuccessful()
            ->assertJsonPath('status', 'resolved')
            ->assertJsonPath('resolved_by', $this->engineer->chatName());

        $listed = $this->actingAs($this->colleague)->getJson(route('grp.chat.staff.conversations.messages.index', $this->feed->ulid))->json('data');
        expect(collect($listed)->firstWhere('id', $alert->staff_message_id)['alert']['status'])->toBe('resolved');
    });

    test('a resolve note sits inside the alert, by whoever resolved it, through the screen or verba-manage-tool', function () {
        $alert = App\Actions\Chat\Staff\Alert\RaiseStaffAlert::run($this->group->id, 'Stock leaking from locations', '1 location', 'test:'.Str::uuid());

        $this->actingAs($this->engineer)->postJson(route('grp.chat.staff.alerts.resolve', $alert->id), ['note' => 'Old gap, warehouse counts it: TASK-1'])->assertSuccessful()
            ->assertJsonPath('resolution_note', 'Old gap, warehouse counts it: TASK-1');

        $note = $alert->refresh()->resolutionMessage;
        expect($note->user_id)->toBe($this->engineer->id)
            ->and($note->parent_id)->toBe($alert->staff_message_id);

        $listed = collect($this->actingAs($this->colleague)->getJson(route('grp.chat.staff.conversations.messages.index', $this->feed->ulid))->json('data'));
        expect($listed->firstWhere('id', $alert->staff_message_id)['alert']['resolution_note'])->toBe('Old gap, warehouse counts it: TASK-1')
            ->and($listed->firstWhere('id', $note->id)['is_alert_note'])->toBeTrue();

        $other   = App\Actions\Chat\Staff\Alert\RaiseStaffAlert::run($this->group->id, 'Queue backlog', '9 jobs', 'test:'.Str::uuid());
        $arguments = ['action' => 'resolve_alert', 'conversation' => $this->feed->ulid, 'message' => (string) $other->staff_message_id, 'text' => 'Cleared'];
        App\Mcp\Servers\AikuServer::actingAs($this->outsider)->tool(App\Mcp\Tools\VerbaManageTool::class, $arguments)->assertHasErrors();
        $this->actingAs($this->engineer);
        $token = json_decode((string) app(App\Mcp\Tools\VerbaManageTool::class)->handle(new Laravel\Mcp\Request($arguments))->content(), true)['confirm_token'];
        expect($other->refresh()->status)->toBe(App\Models\Chat\StaffAlert::STATUS_OPEN);
        App\Mcp\Servers\AikuServer::actingAs($this->engineer)->tool(App\Mcp\Tools\VerbaManageTool::class, [...$arguments, 'confirm' => true, 'confirm_token' => $token, 'request_text' => 'yes'])->assertOk();
        expect($other->refresh()->status)->toBe(App\Models\Chat\StaffAlert::STATUS_RESOLVED)
            ->and($other->resolved_by_user_id)->toBe($this->engineer->id)
            ->and($other->resolutionMessage->body)->toBe('Cleared');
    });

    test('servers raise and resolve alerts through the webhook with the shared token only', function () {
        Config::set('services.server_alerts.token', 'server-secret');
        $key = 'disk:helio:/'.Str::uuid();

        $this->postJson(route('webhooks.server_alerts'), ['key' => $key, 'state' => 'firing', 'title' => 'Disk filling — helio', 'body' => 'Used: 90%'])->assertForbidden();
        $this->postJson(route('webhooks.server_alerts'), ['key' => $key, 'state' => 'firing', 'title' => 'x'], ['Authorization' => 'Bearer wrong'])->assertForbidden();

        $this->postJson(route('webhooks.server_alerts'), ['key' => $key, 'state' => 'firing', 'title' => '⚠️ **Disk filling — helio**', 'body' => '**Used:** 90%'], ['Authorization' => 'Bearer server-secret'])->assertSuccessful();
        $alert = App\Models\Chat\StaffAlert::where('key', App\Actions\Chat\Staff\Alert\ReceiveServerAlert::KEY_PREFIX.$key)->sole();
        expect($alert->message->body)->toBe("⚠️ Disk filling — helio\n\nUsed: 90%")
            ->and($alert->status)->toBe('open');

        $this->postJson(route('webhooks.server_alerts'), ['key' => $key, 'state' => 'resolved', 'title' => '✅ Disk recovered — helio'], ['Authorization' => 'Bearer server-secret'])->assertSuccessful();
        expect($alert->refresh()->status)->toBe('resolved');

        Config::set('services.server_alerts.token');
        $this->postJson(route('webhooks.server_alerts'), ['key' => $key, 'state' => 'firing', 'title' => 'x'], ['Authorization' => 'Bearer '])->assertForbidden();
    });

    test('an unattended routine raises an alert only as the alerts account, on its own address, under its own keys, a few per hour', function () {
        $bot = fn (string $username) => User::where('group_id', $this->group->id)->where('username', $username)->first()
            ?? User::factory()->create(['group_id' => $this->group->id, 'username' => $username, 'is_bot' => true, 'status' => true, 'can_use_mcp' => true]);
        $routine = $bot(App\Mcp\Tools\RaiseAlertTool::ROUTINE_USERNAME);
        $aiku    = $bot('aiku');
        $agents  = $bot(App\Models\Chat\VerbaAgent::ROUTINE_USERNAME);
        foreach ([$routine, $aiku, $agents, $this->engineer] as $user) {
            $user->update(['can_use_mcp' => true, 'is_bot' => $user->isNot($this->engineer)]);
        }
        Illuminate\Support\Facades\RateLimiter::clear('mcp-raise-alert:'.$routine->id);
        $key       = 'advisory-'.Str::uuid();
        $arguments = ['key' => $key, 'title' => 'Upload library needs an update', 'body' => 'Fixed in the next patch release.'];
        $raise     = fn (User $user, array $arguments) => App\Mcp\Servers\AlertServer::actingAs($user)->tool(App\Mcp\Tools\RaiseAlertTool::class, $arguments);

        $raise($this->engineer, $arguments)->assertHasErrors();
        $raise($aiku, $arguments)->assertHasErrors();
        expect(App\Models\Chat\StaffAlert::where('key', App\Mcp\Tools\RaiseAlertTool::KEY_PREFIX.$key)->exists())->toBeFalse()
            ->and((new ReflectionClass(App\Mcp\Servers\AikuServer::class))->getDefaultProperties()['tools'])->not->toContain(App\Mcp\Tools\RaiseAlertTool::class);

        $raise($routine, $arguments)->assertOk();
        $alert = App\Models\Chat\StaffAlert::where('key', App\Mcp\Tools\RaiseAlertTool::KEY_PREFIX.$key)->sole();
        expect($alert->group_id)->toBe($this->group->id)
            ->and($alert->message->body)->toBe("Upload library needs an update\n\nFixed in the next patch release.")
            ->and($alert->message->staff_conversation_id)->toBe($this->feed->id)
            ->and($alert->status)->toBe('open');

        $raise($routine, $arguments)->assertOk();
        expect($alert->refresh()->occurrences)->toBe(2);

        $raise($routine, [...$arguments, 'key' => 'bad key!'])->assertHasErrors();

        foreach (range(1, App\Mcp\Tools\RaiseAlertTool::ALERTS_PER_HOUR) as $ignored) {
            $raise($routine, $arguments);
        }
        $raise($routine, $arguments)->assertHasErrors(['Too many alerts']);
        Illuminate\Support\Facades\RateLimiter::clear('mcp-raise-alert:'.$routine->id);

        $gate = fn (User $as, string $path) => rescue(
            fn () => (new App\Http\Middleware\EnsureCanUseMcp())->handle(Illuminate\Http\Request::create($path)->setUserResolver(fn () => $as), fn () => response('ok'))->getStatusCode(),
            fn (Throwable $exception) => $exception instanceof Symfony\Component\HttpKernel\Exception\HttpException ? $exception->getStatusCode() : 500,
            false
        );
        expect($gate($routine, '/mcp/alerts'))->toBe(200)
            ->and($gate($routine, '/mcp/aiku'))->toBe(403)
            ->and($gate($routine, '/mcp/verba-routine'))->toBe(403)
            ->and($gate($routine, '/mcp/verba-agents'))->toBe(403)
            ->and($gate($agents, '/mcp/alerts'))->toBe(403)
            ->and($gate($agents, '/mcp/verba-agents'))->toBe(200)
            ->and($gate($aiku, '/mcp/alerts'))->toBe(403)
            ->and($gate($this->engineer, '/mcp/alerts'))->toBe(403)
            ->and($gate($this->engineer, '/mcp/aiku'))->toBe(200);
    });

    test('Aiku alerts in the Alerts feed push to its members, while Aiku notices in a direct message still do not', function () {
        Http::fake();
        Config::set('services.webpush.public_key', 'public');
        Config::set('services.webpush.private_key', 'private');
        $this->colleague->updateQuietly(['settings' => [...Arr::except($this->colleague->settings ?? [], ['focus_until', 'quiet_hours', 'alert_events', 'chat_push'])]]);
        $this->engineer->pushSubscriptions()->delete();
        $this->colleague->pushSubscriptions()->create(['endpoint' => 'https://push.example.com/'.Str::uuid(), 'public_key' => 'p', 'auth_token' => 'a']);

        $pushed  = [];
        $webPush = Mockery::mock(Minishlink\WebPush\WebPush::class);
        $webPush->shouldReceive('queueNotification')->andReturnUsing(function ($subscription, $payload) use (&$pushed) {
            $pushed[] = json_decode($payload, true);
        });
        $webPush->shouldReceive('flush')->andReturnUsing(fn () => (function () {
            yield from [];
        })());
        app()->bind(Minishlink\WebPush\WebPush::class, fn () => $webPush);

        SendDeveloperAlert::run('🦉 **NightOwl Ingest Alert** 🦉', 'No telemetry for 20 minutes');
        App\Actions\Chat\Staff\PushStaffMessage::make()->handle(($this->latestAlert)()->id);

        expect($pushed)->toHaveCount(1)
            ->and($pushed[0]['title'])->toBe('New group message from '.($this->latestAlert)()->user->chatName())
            ->and(json_encode($pushed))->not->toContain('NightOwl');

        $pushed = [];
        $notice = App\Actions\Chat\Staff\SendStaffBotMessage::run($this->colleague, 'A notice', 'for you only');
        App\Actions\Chat\Staff\PushStaffMessage::make()->handle($notice->id);

        expect($pushed)->toBe([]);
    });

    test('a website down alert from the uptime monitor also lands in the Alerts feed', function () {
        WebsiteHealthLog::create(['url' => 'https://down.example.test', 'is_up' => false, 'error_message' => 'Earlier failed check']);
        Http::fake(['https://down.example.test' => Http::response('Error', 503)]);

        $this->artisan('monitor:webpage-uptime', ['url' => 'https://down.example.test'])->assertSuccessful();

        expect(($this->latestAlert)()->body)->toBe("🚨 Website Down Alert 🚨\n\nURL: https://down.example.test\nStatus Code: 503\nError: Received status code: 503");
    });

    test('Devops Servers lists open alerts first and those resolved in the last day, only to members of the Alerts feed', function () {
        $open     = App\Actions\Chat\Staff\Alert\RaiseStaffAlert::run($this->group->id, 'Disk 91% on boro', 'Used: 91%', 'devops-page:open');
        $resolved = App\Actions\Chat\Staff\Alert\RaiseStaffAlert::run($this->group->id, 'Queue backlog', '', 'devops-page:resolved');
        App\Actions\Chat\Staff\Alert\ResolveStaffAlert::byKey($this->group->id, 'devops-page:resolved', 'Back to normal');
        $old = App\Actions\Chat\Staff\Alert\RaiseStaffAlert::run($this->group->id, 'Old problem', '', 'devops-page:old');
        $old->update(['status' => App\Models\Chat\StaffAlert::STATUS_RESOLVED, 'resolved_at' => now()->subDays(2)]);

        $this->actingAs($this->engineer)->get(route('grp.devops.servers.index'))->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->where('alerts.feed_ulid', $this->feed->ulid)
            ->where('alerts.alerts', function ($alerts) use ($open, $resolved, $old) {
                $ids = collect($alerts)->pluck('id');

                return $ids->search($open->id) < $ids->search($resolved->id)
                    && !$ids->contains($old->id)
                    && collect($alerts)->firstWhere('id', $open->id)['title'] === 'Disk 91% on boro';
            }));

        DB::table('staff_conversation_participants')->where('staff_conversation_id', $this->feed->id)->where('user_id', $this->engineer->id)->update(['left_at' => now()]);
        $this->actingAs($this->engineer)->get(route('grp.devops.servers.index'))->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->where('alerts', null));
    });

    test('a ticket raised from an alert starts with its title, and closing either one closes the other, INI-701', function () {
        $raise = function (string $title) {
            $alert = App\Actions\Chat\Staff\Alert\RaiseStaffAlert::run($this->group->id, '🧨 **'.$title.'** 🧨', 'Backlog: 58947 jobs', 'test:'.Str::uuid());
            $draft = App\Actions\Chat\Staff\Records\GetStaffMessageDraft::run($this->colleague, $alert->message);
            $this->actingAs($this->colleague);

            return [$alert, App\Actions\Chat\Staff\Records\RaiseTicketFromStaffMessage::make()->handle($this->colleague, $alert->message, ['subject' => $draft['subject'], 'type' => 'engineer']), $draft];
        };

        [$alert, $ticket, $draft] = $raise('Queue Backlog Alert');
        expect($draft['subject'])->toBe('🧨 Queue Backlog Alert 🧨');

        App\Actions\Helpers\Ticket\UpdateTicket::make()->action($ticket, ['status' => 'cancelled']);
        expect($alert->refresh()->status)->toBe(App\Models\Chat\StaffAlert::STATUS_RESOLVED)
            ->and($alert->resolved_by_user_id)->toBe($this->colleague->id)
            ->and($alert->resolutionMessage->body)->toBe($ticket->reference.' Cancelled');

        [$alert, $ticket] = $raise('Disk filling');
        App\Actions\Chat\Staff\Alert\ResolveStaffAlert::run($alert, $this->colleague, 'Freed the WAL');
        expect($ticket->refresh()->status)->toBe(App\Enums\Helpers\Ticket\TicketStatusEnum::RESOLVED);

        [$alert, $ticket] = $raise('Orders nobody can see');
        $this->actingAs($this->outsider);
        App\Actions\Helpers\Ticket\UpdateTicket::make()->action($ticket, ['status' => 'resolved']);
        expect($alert->refresh()->status)->toBe(App\Models\Chat\StaffAlert::STATUS_RESOLVED)
            ->and($alert->resolved_by_user_id)->toBeNull();

        [$alert, $ticket] = $raise('Website down');
        App\Actions\Chat\Staff\Alert\ResolveStaffAlert::run($alert, null, 'Back up');
        expect($ticket->refresh()->status->isOpen())->toBeTrue();
    });
});

test('ui usage adds page time, views and element clicks per day, user and route', function () {
    $user  = createAdminGuest(createGroup())->getUser();
    $route = 'grp.test.ui_usage_'.Str::lower(Str::random(8));
    Route::name($route)->get('/'.$route, fn () => '');
    $row   = fn (string $element) => DB::table('ui_usage')->whereRaw('date = CURRENT_DATE')
        ->where(['user_id' => $user->id, 'route' => $route, 'element' => $element])->first(['views', 'seconds', 'clicks']);
    $hourTotals = fn () => array_map('intval', (array) DB::table('ui_usage_hours')->where('user_id', $user->id)
        ->selectRaw('coalesce(sum(seconds), 0) as seconds, coalesce(sum(views), 0) as views, coalesce(sum(clicks), 0) as clicks')->first());
    $hoursBefore = $hourTotals();

    $this->postJson(route('grp.models.profile.ui-usage'), ['pages' => [['route' => $route, 'views' => 1, 'seconds' => 5]]])->assertUnauthorized();

    $this->actingAs($user)->postJson(route('grp.models.profile.ui-usage'), [
        'pages'  => [['route' => $route, 'views' => 1, 'seconds' => 30], ['route' => $route, 'views' => 1, 'seconds' => 10]],
        'clicks' => [['route' => $route, 'element' => 'tab:showcase', 'clicks' => 2], ['route' => $route, 'element' => 'rail:footer_v', 'clicks' => 1]],
    ])->assertNoContent();
    $this->actingAs($user)->postJson(route('grp.models.profile.ui-usage'), [
        'pages'  => [['route' => $route, 'views' => 0, 'seconds' => 20]],
        'clicks' => [['route' => $route, 'element' => 'tab:showcase', 'clicks' => 3]],
    ])->assertNoContent();
    $this->actingAs($user)->postJson(route('grp.models.profile.ui-usage'), [])->assertNoContent();

    $dark = ['choice' => 'system', 'shown' => 'dark', 'seconds' => 40];
    $this->actingAs($user)->postJson(route('grp.models.profile.ui-usage'), ['appearances' => [$dark, [...$dark, 'shown' => 'light', 'seconds' => 5]]])->assertNoContent();
    $this->actingAs($user)->postJson(route('grp.models.profile.ui-usage'), ['appearances' => [$dark]])->assertNoContent();

    expect(DB::table('appearance_usage')->where('user_id', $user->id)->where('choice', 'system')->whereRaw('date = CURRENT_DATE')->pluck('seconds', 'shown')->sortKeys()->all())
        ->toBe(['dark' => 80, 'light' => 5]);

    expect((array) $row(''))->toBe(['views' => 2, 'seconds' => 60, 'clicks' => 0])
        ->and($row('tab:showcase')->clicks)->toBe(5)
        ->and($row('rail:footer_v')->clicks)->toBe(1)
        ->and(DB::table('ui_usage_hours')->where('user_id', $user->id)->whereRaw("hour = date_trunc('hour', now() at time zone 'UTC')")->exists())->toBeTrue();

    $page  = ['route' => $route, 'views' => 1, 'seconds' => 1];
    $click = ['route' => $route, 'element' => 'tab:showcase', 'clicks' => 1];
    foreach ([
        ['clicks' => [[...$click, 'element' => 'Customer Jane']]],
        ['clicks' => [[...$click, 'element' => '']]],
        ['clicks' => [[...$click, 'element' => 'tab:x/1']]],
        ['clicks' => [[...$click, 'clicks' => 0]]],
        ['clicks' => [[...$click, 'element' => str_repeat('a', 161)]]],
        ['pages' => [[...$page, 'route' => '/org/aw/customers/123']]],
        ['pages' => [[...$page, 'seconds' => 7201]]],
        ['pages' => array_fill(0, 51, $page)],
        ['clicks' => array_fill(0, 201, $click)],
        ['appearances' => [[...$dark, 'choice' => 'auto']]],
        ['appearances' => [[...$dark, 'shown' => 'system']]],
        ['appearances' => [[...$dark, 'seconds' => 0]]],
    ] as $payload) {
        $this->actingAs($user)->postJson(route('grp.models.profile.ui-usage'), $payload)->assertUnprocessable();
    }

    expect($row('tab:showcase')->clicks)->toBe(5)
        ->and(array_map(fn (int $total, int $before) => $total - $before, $hourTotals(), $hoursBefore))->toBe([60, 2, 6]);
});

it('reports ui usage by module, page and person against the previous period, with server time from telemetry and a two user comparison', function () {
    $usage = app(App\Actions\DevOps\UI\GetUiUsage::class);
    $admin = createAdminGuest(createGroup())->getUser();
    $userA = $admin->id;
    $userB = User::factory()->create(['group_id' => $admin->group_id, 'status' => true])->id;
    $shopsRoute      = 'grp.org.uttshops.orders.index';
    $ticketsRoute    = 'grp.utttickets.index';
    $day             = fn (int $daysAgo) => today()->subDays($daysAgo)->toDateString();

    Config::set('database.connections.nightowl', array_merge(config('database.connections.nightowl'), Arr::only(config('database.connections.'.config('database.default')), ['host', 'port', 'database', 'username', 'password'])));
    DB::purge('nightowl');
    Cache::forget('devops-ui-usage-7');

    $before = $usage->build(7);
    $lastDayBefore = $usage->build(1);
    $compareBefore = $usage->details(7, [$userA, $userB])['compare'];
    $calendarBefore = $usage->calendar();
    $hoursBefore    = $usage->hourly(7, 'Asia/Kuala_Lumpur');
    $utcHour        = fn (int $daysAgo, int $hour) => today('UTC')->subDays($daysAgo)->setHour($hour)->toDateTimeString();
    DB::table('ui_usage_hours')->insert([
        ['hour' => $utcHour(3, 1), 'user_id' => $userA, 'seconds' => 1800, 'views' => 2, 'clicks' => 7],
        ['hour' => $utcHour(4, 23), 'user_id' => $userB, 'seconds' => 900, 'views' => 1, 'clicks' => 3],
        ['hour' => now('UTC')->startOfHour()->toDateTimeString(), 'user_id' => $userB, 'seconds' => 300, 'views' => 1, 'clicks' => 2],
    ]);

    DB::table('ui_usage')->insert([
        ['date' => $day(0), 'user_id' => $userA, 'route' => $shopsRoute, 'element' => '', 'views' => 3, 'seconds' => 600, 'clicks' => 0],
        ['date' => $day(0), 'user_id' => $userA, 'route' => $shopsRoute, 'element' => 'tab:orders', 'views' => 0, 'seconds' => 0, 'clicks' => 4],
        ['date' => $day(6), 'user_id' => $userA, 'route' => $ticketsRoute, 'element' => '', 'views' => 1, 'seconds' => 120, 'clicks' => 0],
        ['date' => $day(1), 'user_id' => $userB, 'route' => $shopsRoute, 'element' => '', 'views' => 1, 'seconds' => 60, 'clicks' => 0],
        ['date' => $day(7), 'user_id' => $userB, 'route' => $shopsRoute, 'element' => '', 'views' => 2, 'seconds' => 300, 'clicks' => 0],
        ['date' => $day(7), 'user_id' => $userB, 'route' => $shopsRoute, 'element' => 'btn:fa-plus', 'views' => 0, 'seconds' => 0, 'clicks' => 2],
        ['date' => $day(14), 'user_id' => $userB, 'route' => $shopsRoute, 'element' => '', 'views' => 9, 'seconds' => 9000, 'clicks' => 0],
    ]);

    $organisation = createOrganisation();
    DB::table('guests')->where('id', DB::table('user_has_models')->where('user_id', $userA)->where('model_type', 'Guest')->value('model_id'))->update(['data' => json_encode(['department' => 'Management'])]);
    $employeeB = App\Models\HumanResources\Employee::factory()->create(['group_id' => $organisation->group_id, 'organisation_id' => $organisation->id, 'department' => 'Warehouse']);
    DB::table('user_has_models')->insert(['group_id' => $organisation->group_id, 'organisation_id' => $organisation->id, 'user_id' => $userB, 'model_type' => 'Employee', 'model_id' => $employeeB->id, 'status' => true, 'created_at' => now(), 'updated_at' => now()]);
    Cache::forget('devops-ui-usage-7');

    $withoutTelemetry = $usage->build(7);

    $lastDay = $usage->build(1);
    expect($lastDay['daily'])->toHaveCount(24)
        ->and($lastDay['daily'][23]['date'])->toBe(now('UTC')->startOfHour()->toIso8601ZuluString())
        ->and($lastDay['daily'][23]['seconds'] - $lastDayBefore['daily'][23]['seconds'])->toBe(300)
        ->and($lastDay['totals']['seconds'] - $lastDayBefore['totals']['seconds'])->toBe(300)
        ->and($lastDay['totals']['clicks'] - $lastDayBefore['totals']['clicks'])->toBe(2)
        ->and($lastDay['from'])->toBe($day(1));
    expect(collect($withoutTelemetry['pages'])->firstWhere('route', $shopsRoute)['p95'])->toBeNull();

    $nightowl = DB::connection('nightowl');
    $nightowl->beginTransaction();
    try {
        $histogram = collect(NightOwl\Support\QueryHistogram::columns())->map(fn (string $column) => "$column bigint default 0")->implode(', ');
        $nightowl->statement("create temporary table nightowl_request_daily_rollups (group_hash varchar, bucket_start timestamp, route_methods text, route_path text, call_count bigint, total_duration bigint, max_duration bigint, $histogram)");
        $nightowl->statement('create temporary table nightowl_dict_route (id bigint, method varchar, methods varchar, path varchar, name varchar)');
        $nightowl->table('nightowl_dict_route')->insert(['id' => 1, 'method' => 'GET', 'methods' => '["GET","HEAD"]', 'path' => '/org/{organisation}/uttshops', 'name' => $shopsRoute]);
        $nightowl->table('nightowl_request_daily_rollups')->insert([
            ['group_hash' => 'a', 'bucket_start' => $day(2), 'route_methods' => '["GET","HEAD"]', 'route_path' => '/org/{organisation}/uttshops', 'call_count' => 10, 'total_duration' => 2_000_000, 'max_duration' => 400_000, 'hist_20' => 10],
            ['group_hash' => 'b', 'bucket_start' => $day(2), 'route_methods' => '["POST"]', 'route_path' => '/org/{organisation}/uttshops', 'call_count' => 5, 'total_duration' => 50_000_000, 'max_duration' => 10_000_000, 'hist_30' => 5],
            ['group_hash' => 'a', 'bucket_start' => $day(30), 'route_methods' => '["GET","HEAD"]', 'route_path' => '/org/{organisation}/uttshops', 'call_count' => 90, 'total_duration' => 900_000_000, 'max_duration' => 10_000_000, 'hist_30' => 90],
        ]);

        $after   = $usage->build(7);
        $details = $usage->details(7, [$userA, $userB]);
    } finally {
        $nightowl->rollBack();
    }

    $newUsers = fn (array $report, array $userIds) => count(array_diff($userIds, array_column($report['people'], 'user_id')));
    expect($after['totals']['seconds'] - $before['totals']['seconds'])->toBe(780)
        ->and($after['totals']['views'] - $before['totals']['views'])->toBe(5)
        ->and($after['totals']['clicks'] - $before['totals']['clicks'])->toBe(4)
        ->and($after['totals']['users'])->toBe($before['totals']['users'] + $newUsers($before, [$userA, $userB]))
        ->and($after['previous']['seconds'] - $before['previous']['seconds'])->toBe(300)
        ->and($after['previous']['clicks'] - $before['previous']['clicks'])->toBe(2)
        ->and(collect($after['daily'])->firstWhere('date', $day(0))['seconds'] - collect($before['daily'])->firstWhere('date', $day(0))['seconds'])->toBe(600)
        ->and($after['daily'])->toHaveCount(7);

    expect(collect($after['modules'])->firstWhere('module', 'uttshops'))->toBe(['module' => 'uttshops', 'users' => 2, 'seconds' => 660, 'views' => 4, 'clicks' => 4, 'previous_seconds' => 300])
        ->and(collect($after['modules'])->firstWhere('module', 'utttickets')['previous_seconds'])->toBeNull()
        ->and($usage->appModules())->toContain('warehouses', 'devops')->not->toContain('json', 'models')
        ->and(array_diff($usage->appModules(), array_column($after['modules'], 'module')))->toBe([])
        ->and(collect($after['modules'])->every(fn (array $module) => $module['users'] > 0 || $module['seconds'] === 0))->toBeTrue()
        ->and(collect($after['people'])->firstWhere('user_id', $userB)['department'])->toBe('Warehouse')
        ->and(collect($after['people'])->firstWhere('user_id', $userA)['department'])->toBe('Management');

    $shopsPage = collect($after['pages'])->firstWhere('route', $shopsRoute);
    expect($shopsPage)->toMatchArray(['module' => 'uttshops', 'users' => 2, 'views' => 4, 'seconds' => 660, 'clicks' => 4, 'avg' => 200_000])
        ->and($shopsPage['p95'])->toBeGreaterThan(0)->toBeLessThanOrEqual(400_000)
        ->and(collect($after['pages'])->firstWhere('route', $ticketsRoute)['p95'])->toBeNull();

    $pageDetail   = $usage->detail('page', $shopsRoute, 7);
    $moduleDetail = $usage->detail('module', 'uttshops', 7);
    $personDetail = $usage->detail('person', (string) $userA, 7, 'Asia/Kuala_Lumpur');
    $clickDetail  = $usage->detail('element', 'tab:orders', 7);
    expect($pageDetail['elements'])->toBe([['element' => 'tab:orders', 'clicks' => 4, 'users' => 1, 'pages' => 1]])
        ->and(array_column($pageDetail['people'], 'user_id'))->toBe([$userA, $userB])
        ->and($pageDetail['totals'])->toMatchArray(['users' => 2, 'seconds' => 660, 'views' => 4, 'clicks' => 4])
        ->and($pageDetail)->not->toHaveKey('pages')
        ->and(collect($pageDetail['daily'])->firstWhere('date', $day(0)))->toMatchArray(['seconds' => 600, 'clicks' => 4, 'users' => 1])
        ->and(array_column($moduleDetail['pages'], 'route'))->toBe([$shopsRoute])
        ->and($moduleDetail['people'][0])->toMatchArray(['user_id' => $userA, 'seconds' => 600, 'clicks' => 4, 'days' => 1])
        ->and(collect($personDetail['modules'])->firstWhere('module', 'uttshops')['seconds'])->toBe(600)
        ->and(array_column($personDetail['pages'], 'route'))->toContain($shopsRoute, $ticketsRoute)
        ->and($personDetail['hours']['timezone'])->toBe('Asia/Kuala_Lumpur')
        ->and($personDetail)->not->toHaveKey('people')
        ->and($clickDetail['totals']['clicks'])->toBe(4)
        ->and($clickDetail['pages'][0])->toMatchArray(['route' => $shopsRoute, 'clicks' => 4])
        ->and($clickDetail['people'][0]['user_id'])->toBe($userA)
        ->and($usage->detail('page', 'not a route', 7))->toBeNull()
        ->and($usage->detail('nonsense', 'x', 7))->toBeNull()
        ->and(collect($after['elements'])->firstWhere('element', 'tab:orders'))->toMatchArray(['users' => 1, 'pages' => 1])
        ->and($details['compare'][0]['seconds'] - $compareBefore[0]['seconds'])->toBe(720)
        ->and($details['compare'][1]['seconds'] - $compareBefore[1]['seconds'])->toBe(60)
        ->and(collect($details['compare'][0]['modules'])->firstWhere('module', 'uttshops')['seconds'])->toBe(600)
        ->and(collect($details['compare'][1]['modules'])->firstWhere('module', 'utttickets'))->toBeNull()
        ->and($usage->details(7, [$userA])['compare'])->toBeNull();

    $calendar   = $usage->calendar();
    $calendarOf = fn (array $report, string $date, string $metric) => collect($report['days'])->firstWhere('date', $date)[$metric] ?? 0;
    expect(Carbon\Carbon::parse($calendar['from'])->isMonday())->toBeTrue()
        ->and($calendar['to'])->toBe($day(0))
        ->and($calendar['since'])->not->toBeNull()
        ->and($calendarOf($calendar, $day(0), 'seconds') - $calendarOf($calendarBefore, $day(0), 'seconds'))->toBe(600)
        ->and($calendarOf($calendar, $day(0), 'clicks') - $calendarOf($calendarBefore, $day(0), 'clicks'))->toBe(4)
        ->and($calendarOf($calendar, $day(14), 'seconds') - $calendarOf($calendarBefore, $day(14), 'seconds'))->toBe(9000);

    $hoursAfter = $usage->hourly(7, 'Asia/Kuala_Lumpur');
    $cellOf     = fn (array $report, int $weekday, int $hour, string $metric) => collect($report['cells'])->first(fn (array $cell) => $cell['day'] === $weekday && $cell['hour'] === $hour)[$metric] ?? 0;
    $localDay   = today('UTC')->subDays(3)->isoWeekday();
    $utcDay     = today('UTC')->subDays(4)->isoWeekday();
    expect($hoursAfter['timezone'])->toBe('Asia/Kuala_Lumpur')
        ->and($hoursAfter['since'])->not->toBeNull()
        ->and($cellOf($hoursAfter, $localDay, 9, 'seconds') - $cellOf($hoursBefore, $localDay, 9, 'seconds'))->toEqual(1800)
        ->and($cellOf($hoursAfter, $localDay, 9, 'users') - $cellOf($hoursBefore, $localDay, 9, 'users'))->toEqual(1)
        ->and($cellOf($hoursAfter, $localDay, 9, 'clicks') - $cellOf($hoursBefore, $localDay, 9, 'clicks'))->toEqual(7)
        ->and($cellOf($hoursAfter, $localDay, 7, 'seconds') - $cellOf($hoursBefore, $localDay, 7, 'seconds'))->toEqual(900)
        ->and($cellOf($hoursAfter, now('Asia/Kuala_Lumpur')->isoWeekday(), now('Asia/Kuala_Lumpur')->hour, 'seconds') - $cellOf($hoursBefore, now('Asia/Kuala_Lumpur')->isoWeekday(), now('Asia/Kuala_Lumpur')->hour, 'seconds'))->toEqual(300)
        ->and($cellOf($hoursAfter, $utcDay, 23, 'seconds') - $cellOf($hoursBefore, $utcDay, 23, 'seconds'))->toEqual(0);

    Cache::forget('devops-ui-usage-calendar');
    Config::set('inertia.testing.ensure_pages_exist', false);
    $admin->update(['timezone_id' => App\Models\Helpers\Timezone::where('name', 'Asia/Kuala_Lumpur')->value('id')]);
    $this->actingAs($admin->fresh())
        ->get(route('grp.devops.usage', ['usage_range' => 7, 'usage_kind' => 'page', 'usage_key' => $shopsRoute, 'usage_users' => "$userA,$userB"]))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->missing('usage')
            ->missing('usageDetail')
            ->reloadOnly('usageDetail', fn (Inertia\Testing\AssertableInertia $reload) => $reload
                ->where('usageDetail.kind', 'page')
                ->where('usageDetail.key', $shopsRoute)
                ->where('usageDetail.elements.0.element', 'tab:orders'))
            ->reloadOnly('usage', fn (Inertia\Testing\AssertableInertia $reload) => $reload
                ->where('usage.days', 7)
                ->has('usage.elements')
                ->has('usage.compare', 2)
                ->where('usage.hoursUtc.timezone', 'UTC')
                ->where('usage.hours.timezone', 'Asia/Kuala_Lumpur')
                ->where('usage.calendar.to', $day(0))));

    $this->actingAs($admin->fresh())
        ->get(route('grp.devops.usage', ['usage_range' => 7, 'usage_kind' => 'person', 'usage_key' => (string) $userA]))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->reloadOnly('usageDetail', fn (Inertia\Testing\AssertableInertia $reload) => $reload
                ->where('usageDetail.hours.timezone', 'Asia/Kuala_Lumpur')
                ->where('usageDetail.hoursUtc.timezone', 'UTC')));

    Cache::forget('devops-ui-usage-7');
    Cache::forget('devops-ui-usage-calendar');
    Cache::forget('devops-ui-usage-hours-7-Asia/Kuala_Lumpur');
    Cache::forget('devops-ui-usage-hours-7-UTC');
});

it('splits devops into servers, delivery, telemetry and usage pages and sends old dashboard links to them', function () {
    $user = createAdminGuest(createGroup())->getUser();
    $this->actingAs($user);

    $this->get(route('grp.devops.dashboard'))->assertRedirect(route('grp.devops.servers.index'));
    $this->get(route('grp.devops.dashboard', ['tab' => 'tests']))->assertRedirect(route('grp.devops.delivery', ['tab' => 'tests']));
    $this->get(route('grp.devops.dashboard', ['tab' => 'telemetry', 'exception' => 'abc', 'range' => '7d']))
        ->assertRedirect(route('grp.devops.telemetry', ['exception' => 'abc', 'range' => '7d']));
    $this->get(route('grp.devops.dashboard', ['tab' => 'usage', 'usage_range' => 7]))->assertRedirect(route('grp.devops.usage', ['usage_range' => 7]));

    $this->get(route('grp.devops.servers.index'))->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
        ->component('Devops/Servers', false)->has('servers')->has('disasterRecovery')->missing('ciRuns')
        ->where('breadcrumbs', fn ($breadcrumbs) => collect($breadcrumbs)->last()['simple']['route']['name'] === 'grp.devops.servers.index'));
    $this->get(route('grp.devops.delivery'))->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
        ->component('Devops/Delivery', false)->has('ciRuns.test_stats')->missing('servers')->missing('codeHealth'));
    $this->get(route('grp.devops.telemetry'))->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
        ->component('Devops/Telemetry', false)->missing('telemetry')->missing('servers'));
    $this->get(route('grp.devops.usage'))->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
        ->component('Devops/Usage', false)->missing('usage')->missing('ciRuns'));

    $navigation = App\Actions\UI\Grp\Layout\GetGroupNavigation::make()->handle($user)['devops'];
    expect(array_column(array_column($navigation['topMenu']['subSections'], 'route'), 'name'))
        ->toBe(['grp.devops.servers.index', 'grp.devops.delivery', 'grp.devops.telemetry', 'grp.devops.usage', 'grp.devops.apps']);
});

it('raises the oldest Verba Desktop version allowed for the group, never above the live version, and older apps are told to update', function () {
    $user = createAdminGuest(createGroup())->getUser();
    $this->actingAs($user);
    config(['app.verba_desktop.minimum_version' => '0.1.0']);
    App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::forget();
    Illuminate\Support\Facades\Storage::fake(App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::DISK);
    Illuminate\Support\Facades\Storage::disk(App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::DISK)->put('verba-desktop/latest.json', json_encode(['version' => '0.2.10', 'platforms' => ['windows-x86_64' => ['installer' => 'verba-desktop/releases/0.2.10/Verba_0.2.10_x64-setup.exe', 'updater' => 'verba-desktop/releases/0.2.10/Verba_0.2.10_x64-setup.exe', 'signature' => 'c2lnbmF0dXJl']]]));

    Illuminate\Support\Facades\Event::fake([App\Events\VerbaDesktopMinimumVersionChanged::class]);

    $this->patch(route('grp.devops.apps.verba_desktop.minimum_version'), ['version' => '0.3.0'])->assertSessionHasErrors('version');
    $this->patch(route('grp.devops.apps.verba_desktop.minimum_version'), ['version' => 'latest'])->assertSessionHasErrors('version');
    $this->patch(route('grp.devops.apps.verba_desktop.minimum_version'), ['version' => '0.2.10'])->assertRedirect();
    Illuminate\Support\Facades\Event::assertDispatchedTimes(App\Events\VerbaDesktopMinimumVersionChanged::class, 1);
    Illuminate\Support\Facades\Event::assertDispatched(
        App\Events\VerbaDesktopMinimumVersionChanged::class,
        fn (App\Events\VerbaDesktopMinimumVersionChanged $event) => $event->version === '0.2.10'
            && in_array('private-grp.personal.'.$user->id, array_map(fn ($channel) => $channel->name, $event->broadcastOn()))
    );

    $group = $user->group->fresh();
    expect(App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::minimumVersion($group))->toBe('0.2.10')
        ->and(App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::minimumVersion())->toBe('0.1.0')
        ->and(app(App\Actions\Chat\Staff\Desktop\GetVerbaDesktopUpdate::class)->handle('windows', 'x86_64', '0.2.9', $group)['is_required'])->toBeTrue()
        ->and(app(App\Actions\Chat\Staff\Desktop\GetVerbaDesktopUpdate::class)->handle('windows', 'x86_64', '0.2.9')['is_required'])->toBeFalse();

    config(['app.verba_desktop.minimum_version' => '0.2.11']);
    expect(App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::minimumVersion($group))->toBe('0.2.11');

    $settings = $group->settings;
    data_forget($settings, App\Actions\DevOps\StaffApps\UpdateVerbaDesktopMinimumVersion::SETTING);
    $group->update(['settings' => $settings]);
});

it('shows and enforces a new oldest Verba Desktop version at once, even where the group is a copy cached before the change', function () {
    $user = createAdminGuest(createGroup())->getUser();
    $this->actingAs($user);
    config(['app.verba_desktop.minimum_version' => '0.1.0']);
    App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::forget();
    Illuminate\Support\Facades\Storage::fake(App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::DISK);
    Illuminate\Support\Facades\Storage::disk(App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::DISK)->put('verba-desktop/latest.json', json_encode(['version' => '0.2.14', 'platforms' => ['windows-x86_64' => ['installer' => 'verba-desktop/releases/0.2.14/Verba_0.2.14_x64-setup.exe', 'updater' => 'verba-desktop/releases/0.2.14/Verba_0.2.14_x64-setup.exe', 'signature' => 'c2lnbmF0dXJl']]]));
    Illuminate\Support\Facades\Event::fake([App\Events\VerbaDesktopMinimumVersionChanged::class]);

    $settings = $user->group->settings ?? [];
    data_forget($settings, App\Actions\DevOps\StaffApps\UpdateVerbaDesktopMinimumVersion::SETTING);
    $user->group->update(['settings' => $settings]);
    $cachedBefore = $user->group->fresh();
    Illuminate\Support\Facades\Cache::put('bound-group-'.$user->id, $cachedBefore, 3600);

    $this->patch(route('grp.devops.apps.verba_desktop.minimum_version'), ['version' => '0.2.4'])->assertRedirect();

    expect(App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::minimumVersion($cachedBefore))->toBe('0.2.4')
        ->and(app(App\Actions\Chat\Staff\Desktop\GetVerbaDesktopUpdate::class)->handle('windows', 'x86_64', '0.2.3', $cachedBefore)['is_required'])->toBeTrue();

    $this->get(route('grp.devops.apps'))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->where('apps.desktop.0.minimum_version', '0.2.4'));

    $settings = $user->group->fresh()->settings;
    data_forget($settings, App\Actions\DevOps\StaffApps\UpdateVerbaDesktopMinimumVersion::SETTING);
    $user->group->update(['settings' => $settings]);
    Illuminate\Support\Facades\Cache::forget('bound-group-'.$user->id);
});

it('shows each staff app with its last build, live and oldest allowed version, last change and what is new', function () {
    $user = createAdminGuest(createGroup())->getUser();
    $this->actingAs($user);
    config([
        'services.github.repo'                          => 'Inikoo-Ltd/aiku',
        'app.mobile_versions.android.latest_version_name' => '1.4.0',
        'app.mobile_versions.android.latest_version_code' => 14,
        'app.mobile_versions.android.minimum_version_code' => 12,
        'app.mobile_versions.android.apps.hiru.latest_version_name' => '2.0.0',
        'app.mobile_versions.android.apps.hiru.latest_version_code' => 20,
        'app.verba_desktop.minimum_version'             => '0.1.0',
    ]);
    collect(['staff-apps:build:verba-desktop.yml', 'staff-apps:passed-builds:verba-desktop.yml', 'staff-apps:change:apps/aiku_droid', 'staff-apps:change:apps/staff-ios', 'staff-apps:change:apps/verba-desktop'])->each(fn (string $key) => Cache::forget($key));
    App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::forget();
    Illuminate\Support\Facades\Storage::fake(App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::DISK);
    Illuminate\Support\Facades\Storage::disk(App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::DISK)->put('verba-desktop/latest.json', json_encode(['version' => '0.2.0', 'platforms' => []]));
    Illuminate\Support\Facades\Storage::disk(App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::DISK)->put('verba-desktop/whats-new.json', json_encode([
        ['version' => '0.2.0', 'date' => '2026-12-07', 'title' => 'Files open inside Verba', 'sections' => [['heading' => 'Files', 'items' => [['lead' => 'Preview.', 'text' => 'PDFs open inside Verba.']]]]],
    ]));
    Http::fake([
        'api.github.com/repos/Inikoo-Ltd/aiku/actions/workflows/verba-desktop.yml/runs*' => Http::response(['workflow_runs' => [[
            'status' => 'completed', 'conclusion' => 'success', 'display_title' => 'Verba Desktop 0.2.0', 'head_branch' => 'verba-desktop-v0.2.0',
            'html_url' => 'https://github.com/Inikoo-Ltd/aiku/actions/runs/1', 'run_number' => 7, 'updated_at' => '2026-12-07T06:00:00Z',
        ], [
            'status' => 'completed', 'conclusion' => 'failure', 'display_title' => 'Verba Desktop 0.1.9', 'head_branch' => 'verba-desktop-v0.1.9',
            'html_url' => 'https://github.com/Inikoo-Ltd/aiku/actions/runs/0', 'run_number' => 6, 'updated_at' => '2026-12-06T06:00:00Z',
        ], [
            'status' => 'completed', 'conclusion' => 'success', 'display_title' => 'Verba Desktop 0.3.0', 'head_branch' => 'verba-desktop-v0.3.0',
            'html_url' => 'https://github.com/Inikoo-Ltd/aiku/actions/runs/2', 'run_number' => 8, 'updated_at' => '2026-12-08T06:00:00Z',
        ]]]),
        'api.github.com/repos/Inikoo-Ltd/aiku/commits*' => Http::response([[
            'sha' => 'abcdef1234567', 'html_url' => 'https://github.com/Inikoo-Ltd/aiku/commit/abcdef1',
            'commit' => ['message' => "Files open inside Verba\n\nLonger body", 'author' => ['name' => 'Louis', 'date' => '2026-12-07T05:00:00Z']],
        ]]),
    ]);

    $this->get(route('grp.devops.apps'))->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
        ->component('Devops/Apps', false)
        ->where('apps.mobile.0.key', 'pika')
        ->where('apps.mobile.0.status', 'in_development')
        ->where('apps.mobile.0.platforms.0.key', 'android')
        ->where('apps.mobile.0.platforms.0.live_version', '1.4.0 (14)')
        ->where('apps.mobile.0.platforms.0.minimum_version', 'Build 12')
        ->where('apps.mobile.0.platforms.0.last_change.sha', 'abcdef1')
        ->where('apps.mobile.0.platforms.0.identifier', 'io.aiku.pika')
        ->where('apps.mobile.0.platforms.1.key', 'ios')
        ->where('apps.mobile.0.platforms.1.minimum_system', 'iOS 17 or newer')
        ->where('apps.mobile.0.has_build_workflow', false)
        ->where('apps.mobile.0.build', null)
        ->where('apps.mobile.1.key', 'hiru')
        ->where('apps.mobile.1.platforms.0.availability', 'not_released')
        ->where('apps.mobile.1.platforms.0.live_version', '2.0.0 (20)')
        ->where('apps.mobile.1.platforms.0.minimum_version', 'Build 12')
        ->where('apps.mobile.1.platforms.0.identifier', 'io.aiku.hiru')
        ->where('apps.mobile.1.platforms.0.last_change.sha', 'abcdef1')
        ->where('apps.mobile.2.key', 'verba_mobile')
        ->where('apps.mobile.2.platforms.0.live_version', '1.4.0 (14)')
        ->where('apps.mobile.2.platforms.0.identifier', 'io.aiku.verba')
        ->has('apps.mobile', 3)
        ->has('apps.desktop', 1)
        ->where('apps.desktop.0.key', 'verba_desktop')
        ->where('apps.desktop.0.status', 'live')
        ->where('apps.desktop.0.platforms.0.key', 'windows')
        ->where('apps.desktop.0.platforms.1.key', 'macos')
        ->where('apps.desktop.0.platforms.2.key', 'linux')
        ->where('apps.desktop.0.platforms.0.availability', 'not_released')
        ->where('apps.desktop.0.build.conclusion', 'success')
        ->where('apps.desktop.0.build.run_number', 7)
        ->where('apps.desktop.0.live_version', '0.2.0')
        ->where('apps.desktop.0.minimum_version', '0.1.0')
        ->where('apps.desktop.0.lowest_version', '0.1.0')
        ->has('apps.desktop.0.version_choices', 1)
        ->where('apps.desktop.0.version_choices.0.version', '0.2.0')
        ->where('apps.desktop.0.version_choices.0.whats_new.title', 'Files open inside Verba')
        ->where('apps.desktop.0.last_change.message', 'Files open inside Verba')
        ->where('apps.desktop.0.last_change.sha', 'abcdef1')
        ->where('apps.desktop.0.whats_new.title', 'Files open inside Verba'));

    Http::assertSent(fn (Illuminate\Http\Client\Request $request) => str_contains($request->url(), 'commits') && str_contains(urldecode($request->url()), 'path=apps/verba-desktop'));

    $githubReads = fn () => collect(Http::recorded())->map(fn (array $sent) => $sent[0]->url())->filter(fn (string $url) => str_contains($url, 'api.github.com'));
    $coldReads   = $githubReads();
    expect($coldReads->count())->toBeGreaterThan(1)->toBe($coldReads->unique()->count());

    $this->get(route('grp.devops.apps'))->assertOk();
    expect($githubReads()->count())->toBe($coldReads->count());
});

it('keeps who uses each staff app, on which device, system, version and IP, and lists them under the right app and platform', function () {
    $group = createGroup();
    $admin = createAdminGuest($group)->getUser();
    $phone = createMobileAppUser($group);
    config(['app.mobile_app_keys' => ['mobile-test-key'], 'app.verba_desktop.minimum_version' => '0.1.0']);
    App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::forget();
    Illuminate\Support\Facades\Storage::fake(App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::DISK);
    Illuminate\Support\Facades\Storage::disk(App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::DISK)->put('verba-desktop/latest.json', json_encode(['version' => '0.2.14', 'platforms' => ['windows-x86_64' => ['installer' => 'verba-desktop/releases/0.2.14/Verba_0.2.14_x64-setup.exe', 'updater' => 'verba-desktop/releases/0.2.14/Verba_0.2.14_x64-setup.exe', 'signature' => 'c2lnbmF0dXJl']]]));
    $key       = ['X-Aiku-App-Key' => 'mobile-test-key'];
    $asNewUser = fn () => $this->app['auth']->forgetGuards();

    $oldPika = $phone->createToken('mobile|Samsung SM-A546E', ['mobile']);
    $this->withToken($oldPika->plainTextToken)->getJson(route('grp.api.mobile.profile'), [...$key, 'User-Agent' => 'okhttp/4.12.0'])->assertOk();
    $asNewUser();
    $this->withToken($oldPika->plainTextToken)->getJson(route('grp.api.mobile.profile'), [...$key, 'User-Agent' => 'okhttp/4.12.0'])->assertOk();

    $deviceId = (string) Illuminate\Support\Str::uuid();
    $asNewUser();
    $this->withToken($oldPika->plainTextToken)->getJson(route('grp.api.mobile.profile'), [
        ...$key,
        'X-Aiku-App'          => 'pika',
        'X-Aiku-Platform'     => 'android',
        'X-Aiku-App-Version'  => '1.4.0 (14)',
        'X-Aiku-Device'       => $deviceId,
        'X-Aiku-Device-Name'  => 'Samsung Galaxy A54',
        'X-Aiku-Os'           => 'Android 14',
    ])->assertOk();

    $desktop = $phone->createToken('mobile|Verba Desktop (Win32)', ['mobile']);
    $asNewUser();
    $this->withToken($desktop->plainTextToken)->getJson(route('grp.api.mobile.profile'), $key)->assertOk();
    $asNewUser();
    $this->withToken($desktop->plainTextToken)->getJson(route('grp.api.mobile.verba.staff.desktop.update', ['target' => 'windows', 'arch' => 'x86_64', 'current' => '0.2.13']), $key)->assertOk();

    $devices = App\Models\DevOps\StaffAppDevice::where('user_id', $phone->id)->get();
    expect($devices)->toHaveCount(3)
        ->and($devices->firstWhere('device_key', 'token:'.$oldPika->accessToken->id)->only(['app', 'platform', 'device_name', 'app_version', 'ip_address']))
        ->toBe(['app' => 'pika', 'platform' => 'android', 'device_name' => 'Samsung SM-A546E', 'app_version' => null, 'ip_address' => '127.0.0.1'])
        ->and($devices->firstWhere('device_key', $deviceId)->only(['app', 'platform', 'device_name', 'os', 'app_version']))
        ->toBe(['app' => 'pika', 'platform' => 'android', 'device_name' => 'Samsung Galaxy A54', 'os' => 'Android 14', 'app_version' => '1.4.0 (14)'])
        ->and($devices->firstWhere('device_key', 'token:'.$desktop->accessToken->id)->only(['app', 'platform', 'device_name', 'app_version']))
        ->toBe(['app' => 'verba', 'platform' => 'windows', 'device_name' => 'Verba Desktop (Win32)', 'app_version' => '0.2.13']);

    config(['app.mobile_versions.android.apps.hiru.minimum_version_code' => 5]);
    $asNewUser();
    $this->withToken($oldPika->plainTextToken)->getJson(route('grp.api.mobile.profile'), [
        ...$key,
        'X-Aiku-App'         => 'hiru',
        'X-Aiku-Platform'    => 'android',
        'X-Aiku-App-Version' => '1.0.0 (3)',
        'X-Aiku-Device'      => (string) Illuminate\Support\Str::uuid(),
    ])->assertOk();

    $webAppDevice = (string) Illuminate\Support\Str::uuid();
    $asNewUser();
    $this->actingAs($phone)->postJson(route('grp.models.profile.verba-web-app'), [], ['X-Aiku-App' => 'verba', 'X-Aiku-Device' => $webAppDevice, 'X-Aiku-Os' => 'Windows'])->assertNoContent();
    expect(App\Models\DevOps\StaffAppDevice::where('device_key', $webAppDevice)->sole()->only(['user_id', 'app', 'platform', 'os']))
        ->toBe(['user_id' => $phone->id, 'app' => 'verba', 'platform' => 'web_app', 'os' => 'Windows']);

    $asNewUser();
    $this->actingAs($admin);
    $this->get(route('grp.devops.apps'))->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
        ->where('apps.mobile.0.key', 'pika')
        ->where('apps.mobile.0.platforms.0.userbase.people', 1)
        ->where('apps.mobile.0.platforms.0.userbase.devices', 2)
        ->where('apps.mobile.0.platforms.0.userbase.on_latest', 1)
        ->where('apps.mobile.0.platforms.0.availability', 'not_released')
        ->has('apps.mobile.0.platforms.0.userbase.list', 2)
        ->where('apps.mobile.0.platforms.0.userbase.list.0.version', '1.4.0 (14)')
        ->where('apps.mobile.0.platforms.0.userbase.list.0.version_status', 'latest')
        ->where('apps.mobile.0.platforms.0.userbase.list.0.user_id', $phone->id)
        ->where('apps.mobile.0.platforms.0.userbase.list.1.user_id', $phone->id)
        ->where('apps.mobile.0.platforms.1.userbase.people', 0)
        ->where('apps.mobile.1.key', 'hiru')
        ->where('apps.mobile.1.platforms.0.userbase.people', 1)
        ->where('apps.mobile.1.platforms.0.userbase.list.0.version_status', 'blocked')
        ->where('apps.mobile.2.platforms.0.userbase.people', 0)
        ->where('apps.mobile.2.platforms.0.availability', 'not_released')
        ->where('apps.desktop.0.platforms.0.availability', 'released')
        ->where('apps.desktop.0.platforms.0.file', 'Verba_0.2.14_x64-setup.exe')
        ->where('apps.desktop.0.platforms.0.live_version', '0.2.14')
        ->where('apps.desktop.0.platforms.0.userbase.people', 1)
        ->where('apps.desktop.0.platforms.0.userbase.versions.0.version', '0.2.13')
        ->where('apps.desktop.0.platforms.0.userbase.versions.0.status', 'outdated')
        ->where('apps.desktop.0.platforms.0.userbase.list.0.version', '0.2.13')
        ->where('apps.desktop.0.platforms.0.userbase.list.0.ip', '127.0.0.1')
        ->where('apps.desktop.0.platforms.1.availability', 'not_released')
        ->where('apps.desktop.0.platforms.1.userbase.people', 0)
        ->where('apps.desktop.0.platforms.3.key', 'web_app')
        ->where('apps.desktop.0.platforms.3.label', 'Old Chrome app')
        ->where('apps.desktop.0.platforms.3.availability', 'retired')
        ->where('apps.desktop.0.platforms.3.userbase.people', 1));
});

it('closes the old Verba web app from Chrome down to a page that offers Verba Desktop', function () {
    $user = createAdminGuest(createGroup())->getUser();
    $this->actingAs($user);
    App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::forget();
    Illuminate\Support\Facades\Storage::fake(App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::DISK);
    Illuminate\Support\Facades\Storage::disk(App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::DISK)->put('verba-desktop/latest.json', json_encode(['version' => '0.2.32', 'platforms' => ['windows-x86_64' => ['installer' => 'verba-desktop/releases/0.2.32/Verba_0.2.32_x64-setup.exe', 'updater' => 'verba-desktop/releases/0.2.32/Verba_0.2.32_x64-setup.exe', 'signature' => 'c2lnbmF0dXJl']]]));

    config(['inertia.pages.paths' => [resource_path('js/Pages/Grp')]]);
    $this->get(route('grp.chat.staff.old_chrome_app'))->assertOk()->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
        ->component('Chat/VerbaOldChromeApp')
        ->where('title', 'Verba is now Verba Desktop')
        ->has('downloads', 1)
        ->where('downloads.0.platform', 'windows-x86_64')
        ->where('downloads.0.url', route('grp.chat.staff.desktop.download', ['platform' => 'windows-x86_64'])));

    App\Actions\Chat\Staff\Desktop\VerbaDesktopReleases::forget();
});

it('splits a parent scoped module into its sections in ui usage', function () {
    $usage  = app(App\Actions\DevOps\UI\GetUiUsage::class);
    $userId = createAdminGuest(createGroup())->getUser()->id;
    DB::table('ui_usage')->insert([
        ['date' => today()->toDateString(), 'user_id' => $userId, 'route' => 'grp.org.uttsections.show.ordering.orders.index', 'element' => '', 'views' => 1, 'seconds' => 120, 'clicks' => 0],
        ['date' => today()->toDateString(), 'user_id' => $userId, 'route' => 'grp.org.uttsections.show', 'element' => '', 'views' => 1, 'seconds' => 60, 'clicks' => 0],
    ]);

    $modules = $usage->modules(today()->toDateString(), today()->toDateString())->keyBy('module');

    expect($modules['uttsections.ordering']['seconds'])->toBe(120)
        ->and($modules['uttsections']['seconds'])->toBe(60)
        ->and($usage->detail('module', 'uttsections.ordering', 7)['totals']['seconds'])->toBe(120)
        ->and($usage->appModules())->toContain('warehouses.dispatching', 'shops.ordering');
});

it('vacuums delivery notes, orders, order stats and customers once one row in a hundred is dead', function () {
    $options = DB::table('pg_class')
        ->whereRaw("relnamespace = 'public'::regnamespace")
        ->whereIn('relname', ['delivery_notes', 'orders', 'order_stats', 'customers'])
        ->pluck('reloptions', 'relname');

    expect($options)->toHaveCount(4);

    foreach ($options as $tableOptions) {
        expect((string) $tableOptions)
            ->toContain('autovacuum_vacuum_scale_factor=0.01')
            ->toContain('autovacuum_analyze_scale_factor=0.01');
    }
});

describe('Sentry request sessions', function () {
    $keys = fn () => array_map(
        fn (int $minutesAgo) => App\Http\Middleware\CountSentryRequestSession::key(now('UTC')->subMinutes($minutesAgo)),
        range(0, 60)
    );

    beforeEach(function () use ($keys) {
        Illuminate\Support\Carbon::setTestNow(Illuminate\Support\Carbon::parse('2026-11-15 10:30:20', 'UTC'));
        Illuminate\Support\Facades\Redis::del(...$keys());
        config(['sentry.dsn' => 'https://examplepublickey@o1.ingest.sentry.io/123', 'sentry.release' => 'v9.9.9+test']);
    });

    afterEach(function () use ($keys) {
        Illuminate\Support\Facades\Redis::del(...$keys());
        Illuminate\Support\Carbon::setTestNow();
    });

    it('counts each answered request as an exited or crashed session of the release', function () {
        $answer = fn (int $status) => (new App\Http\Middleware\CountSentryRequestSession())
            ->terminate(Illuminate\Http\Request::create('/'), new Illuminate\Http\Response('', $status));
        $key = App\Http\Middleware\CountSentryRequestSession::key(now('UTC'));

        $answer(200);
        $answer(404);
        $answer(500);

        config(['sentry.release' => null]);
        $answer(200);
        config(['sentry.release' => 'v9.9.9+test', 'sentry.dsn' => null]);
        $answer(200);

        config(['sentry.dsn' => 'https://examplepublickey@o1.ingest.sentry.io/123']);
        $exitedBefore = (int) Illuminate\Support\Facades\Redis::hget($key, 'v9.9.9+test|exited');
        $status       = $this->get('/sentry-request-session-probe-'.uniqid())->getStatusCode();

        expect($status)->toBeLessThan(500)
            ->and((int) Illuminate\Support\Facades\Redis::hget($key, 'v9.9.9+test|exited'))->toBe($exitedBefore + 1)
            ->and(Illuminate\Support\Facades\Redis::hgetall($key))->toEqual(['v9.9.9+test|exited' => (string) ($exitedBefore + 1), 'v9.9.9+test|crashed' => '1'])
            ->and($exitedBefore)->toBe(2)
            ->and(Illuminate\Support\Facades\Redis::ttl($key))->toBeGreaterThan(7000);
    });

    $seed = function (int $minutesAgo, string $field, int $count): string {
        $key = App\Http\Middleware\CountSentryRequestSession::key(now('UTC')->subMinutes($minutesAgo));
        Illuminate\Support\Facades\Redis::hset($key, $field, $count);

        return $key;
    };

    it('posts one envelope per release for completed minutes and forgets them', function () use ($seed) {
        Http::fake(['*' => Http::response()]);
        $oldest  = $seed(60, 'v9.9.9+test|exited', 5);
        $last    = $seed(1, 'v9.9.9+test|exited', 2);
        $seed(1, 'v9.9.9+test|crashed', 1);
        $seed(1, 'other|build|crashed', 4);
        $seed(1, 'garbage', 7);
        $current = $seed(0, 'v9.9.9+test|exited', 9);

        expect(App\Actions\DevOps\SendSentryRequestSessions::run())->toBe(12);

        $envelopes = Http::recorded()->map(function (array $pair) {
            [$request] = $pair;
            expect($request->url())->toEndWith('/api/123/envelope/')
                ->and($request->header('X-Sentry-Auth')[0])->toContain('sentry_key=examplepublickey')
                ->and($request->header('Content-Type')[0])->toBe('application/x-sentry-envelope');

            return array_map(fn (string $line) => json_decode($line, true), explode("\n", $request->body()));
        })->keyBy(fn (array $lines) => $lines[2]['attrs']['release']);

        expect($envelopes)->toHaveCount(2)
            ->and($envelopes['v9.9.9+test'][0])->toBe(['sent_at' => '2026-11-15T10:30:20+00:00'])
            ->and($envelopes['v9.9.9+test'][1])->toBe(['type' => 'sessions'])
            ->and($envelopes['v9.9.9+test'][2])->toBe([
                'aggregates' => [
                    ['started' => '2026-11-15T09:30:00Z', 'exited' => 5],
                    ['started' => '2026-11-15T10:29:00Z', 'exited' => 2, 'crashed' => 1],
                ],
                'attrs' => ['release' => 'v9.9.9+test', 'environment' => app()->environment()],
            ])
            ->and($envelopes['other|build'][2]['aggregates'])->toBe([['started' => '2026-11-15T10:29:00Z', 'crashed' => 4]])
            ->and(Illuminate\Support\Facades\Redis::exists($oldest))->toBe(0)
            ->and(Illuminate\Support\Facades\Redis::hgetall($last))->toEqual(['garbage' => '7'])
            ->and(Illuminate\Support\Facades\Redis::exists($current))->toBe(1);
    });

    it('keeps the counts when Sentry refuses them', function () use ($seed) {
        Http::fake(['*' => Http::response('', 500)]);
        $key = $seed(1, 'v9.9.9+test|exited', 2);

        expect(App\Actions\DevOps\SendSentryRequestSessions::run())->toBe(0)
            ->and(Illuminate\Support\Facades\Redis::exists($key))->toBe(1);
        Http::assertSentCount(1);
    });

    it('sends again only the release Sentry did not accept', function () use ($seed) {
        $releaseOf = fn (Illuminate\Http\Client\Request $request) => json_decode(explode("\n", $request->body())[2], true)['attrs']['release'];
        $refused   = 'refused';
        Http::fake(function (Illuminate\Http\Client\Request $request) use ($releaseOf, &$refused) {
            return Http::response('', $releaseOf($request) === $refused ? 500 : 200);
        });
        $key = $seed(1, 'accepted|exited', 2);
        $seed(1, 'accepted|crashed', 1);
        $seed(1, 'refused|exited', 4);

        expect(App\Actions\DevOps\SendSentryRequestSessions::run())->toBe(3)
            ->and(Illuminate\Support\Facades\Redis::hgetall($key))->toEqual(['refused|exited' => '4']);

        $refused = null;

        expect(App\Actions\DevOps\SendSentryRequestSessions::run())->toBe(4)
            ->and(Illuminate\Support\Facades\Redis::exists($key))->toBe(0)
            ->and(Http::recorded()->map(fn (array $pair) => $releaseOf($pair[0]))->all())->toBe(['accepted', 'refused', 'refused']);
    });

    it('makes no request when there is nothing to send', function () {
        Http::fake();

        expect(App\Actions\DevOps\SendSentryRequestSessions::run())->toBe(0);
        $this->artisan('sentry:send-request-sessions')->assertSuccessful();
        Http::assertNothingSent();
    });
});
