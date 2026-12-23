<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 04 May 2026 11:11:51 Nepal Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace Tests\Unit\Actions\Search;

use App\Actions\Search\GetSearchAnalytics;
use App\Actions\Search\RecordSearchClick;
use App\Actions\Search\Search;
use App\Actions\Search\SearchAccounting;
use App\Actions\Search\SearchCustomers;
use App\Actions\Search\SearchOrders;
use App\Actions\Search\SearchSysAdmin;
use App\Actions\Search\StoreSearchLog;
use App\Models\Helpers\SearchLog;
use App\Enums\Production\Artefact\ArtefactStateEnum;
use App\Enums\Production\JobOrder\JobOrderStateEnum;
use App\Enums\Production\RawMaterial\RawMaterialStateEnum;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Production\Artefact;
use App\Models\Production\ArtefactDepartment;
use App\Models\Production\ArtefactFamily;
use App\Models\Production\JobOrder;
use App\Models\Production\ManufactureTask;
use App\Models\Production\RawMaterial;
use App\Models\SupplyChain\Agent;
use App\Enums\CRM\Customer\CustomerStateEnum;
use App\Enums\CRM\Customer\CustomerStatusEnum;
use App\Models\CRM\Customer;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use ReflectionMethod;
use App\Actions\Search\SearchProcurement;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Models\GoodsIn\StockDelivery;
use Laravel\Scout\Builder as ScoutBuilder;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\Engine;
use Mockery;

it('returns null route scope for unknown route prefix', function () {
    $action = app(Search::class);

    expect($action->getRouteScope('unknown.route'))->toBeNull();
});

it('maps known route prefixes to expected scopes', function (string $route, string $expectedScope) {
    $action = app(Search::class);

    expect($action->getRouteScope($route))->toBe($expectedScope);
})->with([
    ['grp.sysadmin.users.index', 'sysadmin'],
    ['grp.org.shops.show.catalogue.products.index', 'catalogue'],
    ['grp.org.shops.show.crm.prospects.index', 'prospects'],
    ['grp.org.shops.show.crm.customers.index', 'customers'],
    ['grp.org.shops.show.ordering.orders.index', 'orders'],
    ['grp.org.shops.show.reviews.dashboard', 'reviews'],
    ['grp.org.accounting.invoices.index', 'accounting'],
    ['grp.org.accounting.payments.index', 'accounting'],
    ['grp.org.warehouses.show.inventory.org_stocks.current_org_stocks.index', 'inventory'],
    ['grp.org.warehouses.show.dispatching.delivery_notes.index', 'dispatching'],
    ['grp.org.warehouses.show.infrastructure.locations.index', 'locations'],
    ['grp.goods.stocks.index', 'goods'],
    ['grp.goods.trade-units.index', 'goods'],
    ['grp.supply-chain.suppliers.index', 'supply_chain'],
    ['grp.trade_units.units.index', 'trade_units'],
    ['grp.trade_units.brands.index', 'trade_units'],
    ['grp.masters.master_shops.show', 'master_shop'],
    ['grp.masters.master_shops.show.master_products.index', 'master_shop'],
    ['grp.org.shops.show.billables.charges.index', 'billables'],
    ['grp.org.shops.show.discounts.offers.index', 'offers'],
    ['grp.org.shops.show.marketing.mailshots.index', 'marketing'],
    ['grp.org.shops.show.web.webpages.index', 'website'],
    ['grp.org.shops.show.dashboard.show', 'shop_accounting'],
    ['grp.org.hr.employees.index', 'hr'],
    ['grp.chat.reports', 'chat'],
    ['grp.org.chat.reports', 'chat'],
    ['grp.org.productions.show.crafts.artefacts.index', 'production'],
    ['grp.org.productions.show.crafts.artefact_families.show', 'production'],
    ['grp.org.productions.show.operations.job-orders.index', 'production'],
]);

it('indexes production models against their production', function (string $model, array $attributes, string $label) {
    $record = new $model([...$attributes, 'production_id' => 7, 'organisation_id' => 3]);
    $record->id         = 11;
    $record->slug       = 'slug-11';
    $record->created_at = now();

    $searchable = $record->toSearchableArray();

    expect($searchable['production_id'])->toBe(7)
        ->and($searchable['organisation_id'])->toBe(3)
        ->and($searchable['slug'])->toBe('slug-11')
        ->and($searchable[$label])->not->toBeEmpty();
})->with([
    [Artefact::class, ['code' => 'ART-1', 'state' => ArtefactStateEnum::ACTIVE], 'code'],
    [ArtefactFamily::class, ['code' => 'FAM-1'], 'code'],
    [ArtefactDepartment::class, ['code' => 'DEP-1'], 'code'],
    [RawMaterial::class, ['code' => 'RAW-1', 'state' => RawMaterialStateEnum::IN_USE], 'code'],
    [ManufactureTask::class, ['code' => 'TASK-1'], 'code'],
    [JobOrder::class, ['reference' => 'JO-1', 'state' => JobOrderStateEnum::IN_PROCESS], 'reference'],
]);

it('includes orders and invoices in the crm customers scope', function () {
    SearchCustomers::mock()->shouldReceive('handle')->once()
        ->andReturn(['scope' => 'customers', 'results' => ['customers' => [['id' => 1]]]]);
    SearchOrders::mock()->shouldReceive('handle')->once()
        ->andReturn(['scope' => 'orders', 'results' => ['orders' => [['id' => 2]]]]);
    SearchAccounting::mock()->shouldReceive('handle')->once()
        ->andReturn(['scope' => 'accounting', 'results' => ['invoices' => [['id' => 3]], 'payments' => [['id' => 4]]]]);

    $results = app(Search::class)->handle('customers', 'john', ['shop_id' => 1]);

    expect($results['results'])->toBe([
        'customers' => [['id' => 1]],
        'orders'    => [['id' => 2]],
        'invoices'  => [['id' => 3]],
    ]);
});

it('returns empty array for unknown search scope', function () {
    $action = app(Search::class);

    expect($action->handle('unknown-scope', 'john'))->toBe([]);
});

it('caches results for queries of three characters or fewer', function () {
    $expected = ['scope' => 'sysadmin', 'results' => ['users' => [], 'guests' => []]];
    SearchSysAdmin::mock()->shouldReceive('handle')->once()->andReturn($expected);

    $action = app(Search::class);

    expect($action->handle('sysadmin', 'abc'))->toBe($expected)
        ->and($action->handle('sysadmin', 'abc'))->toBe($expected);
});

it('logs searches, records clicks and aggregates analytics', function () {
    Http::fake(['*/analytics/events' => Http::response(['ok' => true])]);
    SearchLog::query()->delete();
    $group = createGroup();

    $user = \App\Models\SysAdmin\User::first();

    $clickedUlid = (string)Str::ulid();
    StoreSearchLog::run([
        'ulid'          => $clickedUlid,
        'group_id'      => $group->id,
        'user_id'       => $user?->id,
        'scope'         => 'catalogue',
        'query'         => 'bath bomb',
        'results_count' => 12,
    ]);
    StoreSearchLog::run([
        'ulid'          => (string)Str::ulid(),
        'group_id'      => $group->id,
        'scope'         => 'catalogue',
        'query'         => 'nonexistent thing',
        'results_count' => 0,
    ]);

    RecordSearchClick::run($clickedUlid, 'https://app.aiku.test/majordomo/redirect-product/1');

    expect(SearchLog::where('ulid', $clickedUlid)->value('clicked_at'))->not->toBeNull();

    $analytics = GetSearchAnalytics::run($group);

    expect($analytics['total_searches'])->toBe(2)
        ->and($analytics['click_through'])->toEqual(50)
        ->and($analytics['zero_results_rate'])->toEqual(50)
        ->and($analytics['top_queries'][0]['query'])->toBe('bath bomb')
        ->and((int)$analytics['top_queries'][0]['clicks'])->toBe(1)
        ->and($analytics['top_zero_queries'][0]['query'])->toBe('nonexistent thing');

    if ($user) {
        expect($analytics['top_searchers'][0]['username'])->toBe($user->username)
            ->and((int)$analytics['top_searchers'][0]['searches'])->toBe(1)
            ->and((int)$analytics['top_searchers'][0]['clicks'])->toBe(1);
    }
});

it('collapses type-ahead query refinements into a single search log', function () {
    SearchLog::query()->delete();
    $group = createGroup();

    $base = [
        'group_id'   => $group->id,
        'scope'      => 'catalogue',
        'session_id' => 'refine-session',
    ];

    StoreSearchLog::run([...$base, 'ulid' => (string)Str::ulid(), 'query' => 'e', 'results_count' => 100]);
    StoreSearchLog::run([...$base, 'ulid' => (string)Str::ulid(), 'query' => 'eo', 'results_count' => 20]);
    $finalUlid = (string)Str::ulid();
    StoreSearchLog::run([...$base, 'ulid' => $finalUlid, 'query' => 'eo-01', 'results_count' => 3]);

    expect(SearchLog::count())->toBe(1)
        ->and(SearchLog::first()->query)->toBe('eo-01')
        ->and(SearchLog::first()->ulid)->toBe($finalUlid)
        ->and(SearchLog::first()->results_count)->toBe(3);

    StoreSearchLog::run([...$base, 'ulid' => (string)Str::ulid(), 'query' => 'bath bomb', 'results_count' => 5]);

    expect(SearchLog::count())->toBe(2);

    StoreSearchLog::run(['group_id' => $group->id, 'scope' => 'catalogue', 'session_id' => 'other-session', 'ulid' => (string)Str::ulid(), 'query' => 'bath bombs', 'results_count' => 5]);

    expect(SearchLog::count())->toBe(3);

    SearchLog::query()->delete();
});

it('includes organisation_id in PurchaseOrder toSearchableArray', function () {
    $purchaseOrder = PurchaseOrder::factory()->make([
        'organisation_id' => 42,
        'created_at'      => now(),
    ]);

    expect($purchaseOrder->toSearchableArray()['organisation_id'])->toBe(42);
});

it('includes organisation_ids in Agent toSearchableArray', function () {
    $agent = Agent::factory()->make([
        'created_at' => now(),
    ]);
    $agent->id = 99;

    expect($agent->toSearchableArray())->toHaveKey('organisation_ids');
});

it('does not cache results for queries longer than three characters', function () {
    $expected = ['scope' => 'sysadmin', 'results' => ['users' => [], 'guests' => []]];
    SearchSysAdmin::mock()->shouldReceive('handle')->twice()->andReturn($expected);

    $action = app(Search::class);

    $action->handle('sysadmin', 'abcd');
    $action->handle('sysadmin', 'abcd');
});

it('indexes the identity document number and no longer the retired eori and ukims columns', function () {
    $customer = Customer::factory()->make([
        'status'                   => CustomerStatusEnum::APPROVED,
        'state'                    => CustomerStateEnum::ACTIVE,
        'identity_document_number' => 'ID-123',
        'created_at'               => now(),
    ]);

    $searchable = $customer->toSearchableArray();

    expect($searchable['identity_document_number'])->toBe('ID-123')
        ->and($searchable)->not->toHaveKey('eori')
        ->and($searchable)->not->toHaveKey('ukims');
});

it('emits every required typesense schema field in toSearchableArray', function () {
    // ponytail: source-text match, not a real instance — catches fields dropped from the
    // model but left in the schema (the AIKU-1939 shape), not fields emitted behind an if.
    $drift = [];

    foreach (config('scout.typesense.model-settings') as $model => $settings) {
        $method = new ReflectionMethod($model, 'toSearchableArray');
        $body   = implode('', array_slice(
            file($method->getFileName()),
            $method->getStartLine() - 1,
            $method->getEndLine() - $method->getStartLine() + 1
        ));

        $missing = collect($settings['collection-schema']['fields'] ?? [])
            ->reject(fn (array $field) => ($field['optional'] ?? false) || str_starts_with($field['name'], '__'))
            ->pluck('name')
            ->reject(fn (string $name) => str_contains($body, "'$name'") || str_contains($body, "\"$name\""));

        if ($missing->isNotEmpty()) {
            $drift[class_basename($model)] = $missing->values()->all();
        }
    }

    expect($drift)->toBe([]);
});

it('finds agent organisation purchase orders and stock deliveries by agent, not by the agent organisation', function () {
    $filters = [];
    $engine  = Mockery::mock(Engine::class);
    $engine->shouldReceive('search')->andReturnUsing(function (ScoutBuilder $builder) use (&$filters) {
        $filters[class_basename($builder->model)] = ['wheres' => array_column($builder->wheres, 'value', 'field'), 'whereNotIns' => $builder->whereNotIns];

        return ['hits' => []];
    });
    app(EngineManager::class)->extend('spy', fn () => $engine);
    config(['scout.driver' => 'spy']);

    SearchProcurement::run('AWChina-MOONC-SK', ['organisation_id' => 7, 'agent_id' => 3]);

    expect($filters['PurchaseOrder']['wheres'])->toBe(['agent_id' => 3])
        ->and($filters['PurchaseOrder']['whereNotIns'])->toBe(['state' => [PurchaseOrderStateEnum::IN_PROCESS->value]])
        ->and($filters['StockDelivery']['wheres'])->toBe(['agent_id' => 3])
        ->and((new PurchaseOrder(['agent_id' => 3]))->forceFill(['created_at' => now()])->toSearchableArray()['agent_id'])->toBe(3)
        ->and((new StockDelivery(['agent_id' => 3]))->forceFill(['created_at' => now()])->toSearchableArray()['agent_id'])->toBe(3);
});
