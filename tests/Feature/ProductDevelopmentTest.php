<?php

/*
 * Author Louis Perez
 * Created on 15-10-2026-17h-20m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Goods\ProductDevelopment\CreateProductDevelopmentTask;
use App\Actions\Goods\ProductDevelopment\GetProductDevelopmentStageGate;
use App\Actions\Goods\ProductDevelopment\SendProductDevelopmentReminders;
use App\Actions\Goods\ProductDevelopment\Hydrators\ProductDevelopmentHydrateChecklist;
use App\Actions\Goods\ProductDevelopment\MoveProductDevelopmentToNextStage;
use App\Actions\Goods\ProductDevelopment\LinkProductDevelopmentSupplierProduct;
use App\Actions\Goods\ProductDevelopment\StoreProductDevelopment;
use App\Actions\Goods\ProductDevelopment\StoreProductDevelopmentComment;
use App\Actions\Goods\ProductDevelopment\Design\ReviewProductDevelopmentDesignVersion;
use App\Actions\Goods\ProductDevelopment\Design\StoreProductDevelopmentDesignVersion;
use App\Actions\Goods\ProductDevelopment\Design\SubmitProductDevelopmentDesignVersion;
use App\Actions\Goods\ProductDevelopment\Design\UpdateProductDevelopmentDesignVersion;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentDesignRoundStatusEnum;
use App\Actions\Goods\ProductDevelopment\UpdateProductDevelopmentChecklistItem;
use App\Actions\Goods\ProductDevelopment\SyncProductDevelopmentMembers;
use App\Actions\Goods\ProductDevelopment\UI\GetProductDevelopmentDesignOverview;
use App\Actions\Goods\ProductDevelopment\UI\GetProductDevelopmentFormulation;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentFileScopeEnum;
use App\Actions\Goods\ProductDevelopment\UploadProductDevelopmentFiles;
use App\Actions\Goods\ProductDevelopment\UI\GetProductDevelopmentActivity;
use App\Actions\Goods\ProductDevelopment\UI\ShowProductDevelopmentsBoard;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentChecklistItemStateEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentMemberRoleEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentStageEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentStageStateEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentStatusEnum;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentTargetFieldEnum;
use App\Enums\Goods\TradeUnit\TradeUnitStatusEnum;
use App\Models\Goods\ProductDevelopment;
use App\Actions\UI\Grp\Layout\GetGroupNavigation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;

beforeAll(function () {
    loadDBWithShop();
});

beforeEach(function () {
    $this->group      = createGroup();
    $this->adminGuest = createAdminGuest($this->group);
    $this->user       = $this->adminGuest->getUser();
    Config::set('inertia.pages.paths', [resource_path('js/Pages/Grp')]);
    actingAs($this->user);
    if (!str_contains($this->name(), 'a_buyer_creates_a_development_with_4_new_SKUs_and_members')) {
        rollBackDatabaseAfter($this);
    }
});

function testAgent(object $test): \App\Models\SupplyChain\Agent
{
    return \App\Models\SupplyChain\Agent::where('group_id', $test->group->id)->orderBy('id')->first()
        ?? \App\Actions\SupplyChain\Agent\StoreAgent::make()->action($test->group, \App\Models\SupplyChain\Agent::factory()->definition());
}

function newAgentUser(object $test, ?\App\Models\SupplyChain\Agent $agent = null): \App\Models\SysAdmin\User
{
    $agent ??= testAgent($test);
    $user    = newGuestUser($test);
    \Illuminate\Support\Facades\DB::table('user_has_authorised_models')->insert([
        'user_id'    => $user->id,
        'org_id'     => $agent->organisation_id,
        'model_type' => 'Organisation',
        'model_id'   => $agent->organisation_id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $user;
}

function storeDevelopmentWithNewSkus(object $test, int $numberSkus = 4): ProductDevelopment
{
    $suffix = Str::upper(Str::random(5));

    return StoreProductDevelopment::make()->action($test->group, $test->user, [
        'name'     => 'Lavender candles '.$suffix,
        'type'     => 'new',
        'agent_id' => testAgent($test)->id,
        'members' => [
            ['user_id' => $test->user->id, 'role' => ProductDevelopmentMemberRoleEnum::BUYER->value],
            ['user_id' => $test->user->id, 'role' => ProductDevelopmentMemberRoleEnum::APPROVER->value],
        ],
        'items'   => collect(range(1, $numberSkus))->map(fn (int $index) => [
            'code' => 'PD-'.$suffix.'-'.$index,
            'name' => 'Lavender candle '.$index,
        ])->all(),
    ]);
}

test('a buyer creates a development with 4 new SKUs and members', function () {
    $developmentsBefore = ProductDevelopment::count();

    $productDevelopment = storeDevelopmentWithNewSkus($this);

    expect(ProductDevelopment::count())->toBe($developmentsBefore + 1)
        ->and($productDevelopment->code)->toBe('DEV-'.str_pad((string) $productDevelopment->number, 4, '0', STR_PAD_LEFT))
        ->and($productDevelopment->owner_id)->toBe($this->user->id)
        ->and($productDevelopment->current_position)->toBe(1)
        ->and($productDevelopment->items)->toHaveCount(4)
        ->and($productDevelopment->members)->toHaveCount(2)
        ->and($productDevelopment->stages)->toHaveCount(count(ProductDevelopmentStageEnum::forKind(\App\Enums\Goods\ProductDevelopment\ProductDevelopmentKindEnum::PRODUCT)));

    $productDevelopment->items->each(function ($item) {
        expect($item->tradeUnit->status)->toBe(TradeUnitStatusEnum::IN_PROCESS);
    });

    $brief = $productDevelopment->stages->firstWhere('stage', ProductDevelopmentStageEnum::BRIEF);
    expect($brief->state)->toBe(ProductDevelopmentStageStateEnum::IN_PROGRESS)
        ->and($brief->started_at)->not->toBeNull()
        ->and($productDevelopment->stages->firstWhere('stage', ProductDevelopmentStageEnum::CONCEPT)->position)->toBe(2)
        ->and($productDevelopment->stages->where('position', ProductDevelopmentStageEnum::specsPosition())->pluck('stage')->all())->toBe([
            ProductDevelopmentStageEnum::PRODUCT_SPECS,
            ProductDevelopmentStageEnum::COMMERCIAL_TERMS,
            ProductDevelopmentStageEnum::PACK_CONTENT,
        ]);

    $stats = $productDevelopment->stats->fresh();
    expect($stats->number_items)->toBe(4)
        ->and($stats->number_checklist_items)->toBeGreaterThan(0)
        ->and($stats->number_required_missing)->toBe(
            $productDevelopment->checklistItems()->where('required', true)->where('state', ProductDevelopmentChecklistItemStateEnum::MISSING->value)->count()
        );

    return $productDevelopment;
});

test('stage move is blocked with a reason while required items are missing', function (ProductDevelopment $productDevelopment) {
    $gate = GetProductDevelopmentStageGate::run($productDevelopment);

    expect($gate['can_move'])->toBeFalse()
        ->and($gate['reason'])->toContain(__('Buyer'))
        ->and($gate['missing'])->toHaveKey(ProductDevelopmentMemberRoleEnum::BUYER->value);

    expect(fn () => MoveProductDevelopmentToNextStage::make()->action($productDevelopment, $this->user))
        ->toThrow(ValidationException::class);

    expect($productDevelopment->fresh()->current_position)->toBe(1);
})->depends('a buyer creates a development with 4 new SKUs and members');

test('stage moves once the gated items are complete or N/A', function (ProductDevelopment $productDevelopment) {
    $buyerItems = $productDevelopment->checklistItems()->where('role', ProductDevelopmentMemberRoleEnum::BUYER->value)->get();
    $buyerItems->first()->update(['state' => ProductDevelopmentChecklistItemStateEnum::COMPLETE]);
    $buyerItems->skip(1)->each(fn ($item) => $item->update(['state' => ProductDevelopmentChecklistItemStateEnum::NOT_APPLICABLE, 'na_reason' => 'Not needed for this family']));
    ProductDevelopmentHydrateChecklist::run($productDevelopment);

    $productDevelopment = MoveProductDevelopmentToNextStage::make()->action($productDevelopment->fresh(), $this->user);

    expect($productDevelopment->current_position)->toBe(2);

    $stages = $productDevelopment->stages()->get();
    expect($stages->firstWhere('stage', ProductDevelopmentStageEnum::BRIEF)->state)->toBe(ProductDevelopmentStageStateEnum::COMPLETED)
        ->and($stages->firstWhere('stage', ProductDevelopmentStageEnum::CONCEPT)->state)->toBe(ProductDevelopmentStageStateEnum::IN_PROGRESS)
        ->and($stages->where('position', ProductDevelopmentStageEnum::specsPosition())->every(fn ($stage) => $stage->state === ProductDevelopmentStageStateEnum::PENDING))->toBeTrue();

    $sentences = collect(GetProductDevelopmentActivity::run($productDevelopment))->pluck('sentence');
    expect($sentences)->toContain(__('Moved from :from to :to', ['from' => ProductDevelopmentStageEnum::positionLabel(1), 'to' => ProductDevelopmentStageEnum::positionLabel(2)]))
        ->and($sentences)->toContain(__('Created :code', ['code' => $productDevelopment->code]))
        ->and($sentences)->toContain(trans_choice('Added :count SKU|Added :count SKUs', 4, ['count' => 4]))
        ->and(collect(GetProductDevelopmentActivity::run($productDevelopment))->pluck('changes')->flatten(1)->pluck('label'))->not->toContain('Current Position');

    $gate = GetProductDevelopmentStageGate::run($productDevelopment);
    expect($gate['can_move'])->toBeFalse()
        ->and($gate['reason'])->toBe(__('Approve a version of the concept first'));

    $productDevelopment->updateQuietly(['current_position' => ProductDevelopmentStageEnum::specsPosition()]);
    $gate = GetProductDevelopmentStageGate::run($productDevelopment);
    expect($gate['can_move'])->toBeFalse()
        ->and($gate['missing'])->toHaveKeys([
            ProductDevelopmentMemberRoleEnum::AGENT->value,
            ProductDevelopmentMemberRoleEnum::PURCHASING->value,
            ProductDevelopmentMemberRoleEnum::COMPLIANCE->value,
        ]);
})->depends('a buyer creates a development with 4 new SKUs and members');

test('filling a trade unit field completes its checklist item from the live value', function () {
    $productDevelopment = storeDevelopmentWithNewSkus($this, 1);
    $tradeUnit          = $productDevelopment->items->first()->tradeUnit;
    $tradeUnit->update(['tariff_code' => '34060000']);

    ProductDevelopmentHydrateChecklist::run($productDevelopment);

    $tariffItem = $productDevelopment->checklistItems()->where('key', 'trade_unit.tariff_code')->first();
    expect($tariffItem->state)->toBe(ProductDevelopmentChecklistItemStateEnum::COMPLETE);
});

test('a new SKU code that already exists is rejected', function () {
    $productDevelopment = storeDevelopmentWithNewSkus($this, 1);
    $existingCode       = $productDevelopment->items->first()->tradeUnit->code;

    expect(fn () => StoreProductDevelopment::make()->action($this->group, $this->user, [
        'name'  => 'Duplicate code',
        'type'  => 'redesign',
        'items' => [['code' => $existingCode, 'name' => 'Clash']],
    ]))->toThrow(ValidationException::class);
});

test('the list page shows developments with stage and missing count', function () {
    $productDevelopment = storeDevelopmentWithNewSkus($this, 2);

    get(route('grp.product_developments.index', ['filter' => ['global' => $productDevelopment->code]]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Goods/ProductDevelopments')
            ->has('pageHead')
            ->has('viewSwitch', 3)
            ->has('filterBar.counts.status')
            ->where('filterBar.statuses', fn ($statuses) => collect($statuses)->pluck('color', 'key')->all() === collect(ProductDevelopmentStatusEnum::cases())->mapWithKeys(fn ($status) => [$status->value => $status->color()])->all())
            ->where('filterBar.flags', fn ($flags) => collect($flags)->pluck('color', 'key')->all() === ['missing' => 'amber', 'overdue' => 'red'])
            ->has('filterBar.options.stage', ProductDevelopmentStageEnum::lastPosition())
            ->has('data.data', 1)
            ->where('data.data.0.code', $productDevelopment->code)
            ->where('data.data.0.stage_position', 1)
            ->where('data.data.0.number_required_missing', $productDevelopment->stats->fresh()->number_required_missing));
});

test('the board shows the same development in its stage column with the same missing count', function () {
    $productDevelopment = storeDevelopmentWithNewSkus($this, 2);
    $missing            = $productDevelopment->stats->fresh()->number_required_missing;

    get(route('grp.product_developments.board'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Goods/ProductDevelopmentsBoard')
            ->has('columns', 8)
            ->where('columns.0.position', 1)
            ->where('columns.0.cards', fn ($cards) => collect($cards)->contains(fn ($card) => $card['code'] === $productDevelopment->code && $card['number_required_missing'] === $missing))
            ->where('columns.0.cards', function ($cards) use ($productDevelopment, $missing) {
                $card = collect($cards)->firstWhere('code', $productDevelopment->code);

                return array_sum($card['missing_by_role']) === $missing
                    && $card['number_done'] === $card['number_required'] - $missing
                    && $card['owner_user']['id'] === $this->user->id
                    && $card['type_color'] === 'teal'
                    && $card['current_stage_due_at'] !== null;
            })
            ->has('roles.agent.icon'));
});

test('the development page shows the header, stage bar and a blocked move with its reason', function () {
    $productDevelopment = storeDevelopmentWithNewSkus($this, 2);

    get(route('grp.product_developments.show', ['productDevelopment' => $productDevelopment->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Goods/ProductDevelopment')
            ->has('breadcrumbs', 3)
            ->has('header')
            ->has('overview.strip', count(ProductDevelopmentStageEnum::forKind(\App\Enums\Goods\ProductDevelopment\ProductDevelopmentKindEnum::PRODUCT)))
            ->has('overview.roles', 5)
            ->where('overview.roles', fn ($roles) => collect($roles)->every(fn ($role) => count($role['missing_items']) <= $role['missing'] && ($role['missing'] === 0 || count($role['missing_items']) > 0))
                && collect(collect($roles)->firstWhere('role', 'designer')['missing_items'])->pluck('label')->contains(__('Approved concept'))
                && collect(collect($roles)->firstWhere('role', 'buyer')['missing_items'])->every(fn ($item) => $item['skus'] !== null && str_starts_with($item['target'], 'pd-check-')))
            ->has('overview.products', 2)
            ->where('overview.waiting_on', fn ($rows) => count($rows) > 0
                && collect($rows)->contains(fn ($row) => $row['tab'] === 'design' && $row['target'] === 'pd-design')
                && collect($rows)->reject(fn ($row) => $row['tab'] === 'design')->every(fn ($row) => in_array($row['tab'], ['brief', 'products', 'compliance'], true)
                    && \App\Models\Goods\ProductDevelopmentChecklistItem::whereKey((int) str_replace('pd-check-', '', $row['target']))->where('product_development_id', $productDevelopment->id)->exists()))
            ->where('overview.waiting_on', function ($rows) {
                $mine = collect($rows)->where('is_mine', true);

                return $mine->isNotEmpty()
                    && $mine->pluck('role')->diff([__('Buyer'), __('Approver')])->isEmpty()
                    && collect($rows)->where('is_mine', false)->whereIn('role', [__('Buyer'), __('Approver')])->isEmpty()
                    && collect($rows)->take($mine->count())->every(fn ($row) => $row['is_mine']);
            })
            ->where('header.type.color', 'teal')
            ->where('recentActivity', fn ($entries) => count($entries) > 0 && count($entries) <= 5)
            ->where('stageMove.can_move', false)
            ->where('stageMove.reason', fn ($reason) => str_contains($reason, __('Buyer')))
            ->where('tabs.current', 'brief')
            ->has('brief.members', 2)
            ->has('tabs.navigation', 7)
            ->where('tabs.navigation.products.number', 2));
});

test('the create page and the store endpoint create a development', function () {
    get(route('grp.product_developments.create'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Goods/CreateProductDevelopment')
            ->has('options.roles', count(ProductDevelopmentMemberRoleEnum::cases())));

    $suffix = Str::upper(Str::random(5));
    $before = ProductDevelopment::count();

    post(route('grp.models.product_development.store'), [
        'name'    => 'Rose soaps '.$suffix,
        'type'    => 'new',
        'members' => [['user_id' => $this->user->id, 'role' => 'buyer']],
        'items'   => [['code' => 'RS-'.$suffix, 'name' => 'Rose soap']],
    ])->assertRedirect();

    expect(ProductDevelopment::count())->toBe($before + 1);
});

test('the group menu shows Product development just above Trade Units', function () {
    $navigation = GetGroupNavigation::run($this->user);
    $keys       = array_keys($navigation);

    expect($keys)->toContain('product-developments')
        ->and(array_search('product-developments', $keys))->toBe(array_search('trade-units', $keys) - 1);
});

test('the filter bar counts match the list when a quick filter is applied', function () {
    storeDevelopmentWithNewSkus($this, 1);

    $response = get(route('grp.product_developments.index'));
    $counts   = $response->viewData('page')['props']['filterBar']['counts'];

    get(route('grp.product_developments.index', ['filter' => ['missing' => 'yes'], 'perPage' => 500]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('data.meta.total', $counts['missing'])
            ->where('data.data', fn ($rows) => collect($rows)->every(fn ($row) => $row['number_required_missing'] > 0)));

    get(route('grp.product_developments.board', ['filter' => ['status' => 'active']]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('columns', fn ($columns) => collect($columns)->sum(fn ($column) => count($column['cards'])) === min($counts['status']['active'], ShowProductDevelopmentsBoard::MAX_CARDS)));
});

test('the owner changes the target dates and the change shows in the activity feed', function () {
    $productDevelopment = storeDevelopmentWithNewSkus($this, 1);

    patch(route('grp.models.product_development.update', ['productDevelopment' => $productDevelopment->id]), [
        'target_landing_date' => '2026-11-02',
        'target_online_date'  => '2026-11-20',
    ])->assertRedirect();

    $productDevelopment->refresh();
    expect($productDevelopment->target_online_date->toDateString())->toBe('2026-11-20');

    $changes = collect(GetProductDevelopmentActivity::run($productDevelopment))->pluck('changes')->flatten(1);
    expect($changes->firstWhere('label', __('Target online'))['new'])->toBe('20 Nov 2026');

    patch(route('grp.models.product_development.update', ['productDevelopment' => $productDevelopment->id]), [
        'target_landing_date' => '2026-12-01',
        'target_online_date'  => '2026-11-20',
    ])->assertSessionHasErrors('target_online_date');
});

test('the owner renames a development and cancels it, which cancels its open tasks', function () {
    $compliance         = newGuestUser($this);
    $productDevelopment = StoreProductDevelopment::make()->action($this->group, $this->user, [
        'name'    => 'Cancel check '.Str::upper(Str::random(5)),
        'type'    => 'new',
        'members' => [['user_id' => $compliance->id, 'role' => ProductDevelopmentMemberRoleEnum::COMPLIANCE->value]],
        'items'   => [['code' => 'CX-'.Str::upper(Str::random(5)), 'name' => 'Cancel SKU']],
    ]);
    expect(developmentTasks($productDevelopment)->filter(fn ($task) => $task->status->isOpen()))->not->toBeEmpty();

    get(route('grp.product_developments.show', ['productDevelopment' => $productDevelopment->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('header.status.value', ProductDevelopmentStatusEnum::ACTIVE->value)
            ->where('header.edit_route.name', 'grp.product_developments.edit'));

    get(route('grp.product_developments.edit', ['productDevelopment' => $productDevelopment->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('EditModel')
            ->where('formData.blueprint.0.fields.name.value', $productDevelopment->name)
            ->where('formData.blueprint.1.fields.kind.value', 'product')
            ->where('formData.blueprint.2.fields.cancel_development.type', 'product_development_cancel'));

    $slug = $productDevelopment->slug;
    patch(route('grp.models.product_development.update', ['productDevelopment' => $productDevelopment->id]), ['name' => 'Renamed room spray'])->assertRedirect();
    expect($productDevelopment->fresh()->name)->toBe('Renamed room spray')
        ->and($productDevelopment->fresh()->slug)->toBe($slug);

    patch(route('grp.models.product_development.update', ['productDevelopment' => $productDevelopment->id]), ['name' => ''])->assertSessionHasErrors('name');

    patch(route('grp.models.product_development.cancel', ['productDevelopment' => $productDevelopment->id]), ['reason' => 'Should be in-house'])
        ->assertRedirect(route('grp.product_developments.show', ['productDevelopment' => $productDevelopment->slug]));

    $productDevelopment->refresh();
    expect($productDevelopment->status)->toBe(ProductDevelopmentStatusEnum::CANCELLED)
        ->and(developmentTasks($productDevelopment)->filter(fn ($task) => $task->status->isOpen()))->toBeEmpty();

    $activity = collect(GetProductDevelopmentActivity::run($productDevelopment));
    $cancelled = $activity->firstWhere('sentence', __('Cancelled the development'));
    expect($cancelled)->not->toBeNull()
        ->and($cancelled['changes'][0]['new'])->toBe('Should be in-house')
        ->and($activity->pluck('changes')->flatten(1)->firstWhere('label', __('Name'))['new'])->toBe('Renamed room spray');

    patch(route('grp.models.product_development.cancel', ['productDevelopment' => $productDevelopment->id]), [])->assertForbidden();
    patch(route('grp.models.product_development.update', ['productDevelopment' => $productDevelopment->id]), ['name' => 'Renamed after cancelling'])->assertForbidden();
    get(route('grp.product_developments.edit', ['productDevelopment' => $productDevelopment->slug]))->assertForbidden();
    post(route('grp.models.product_development.comments.store', ['productDevelopment' => $productDevelopment->id]), ['body' => 'Too late'])->assertForbidden();
    expect($productDevelopment->fresh()->name)->toBe('Renamed room spray');

    get(route('grp.product_developments.show', ['productDevelopment' => $productDevelopment->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('editor', null)
            ->where('header.can_edit', false)
            ->where('reminders', null)
            ->where('stageMove.is_allowed', false)
            ->where('comments.route', null)
            ->where('overview.waiting_on', [])
            ->where('overview.strip', fn ($segments) => collect($segments)->every(fn ($segment) => $segment['due_at'] === null && $segment['progress'] === null)
                && collect($segments)->where('state', 'cancelled')->count() === 1));
});

test('a development switches between sourced and in-house until its specs are done, keeping the work already done', function () {
    $suffix             = Str::upper(Str::random(5));
    $production         = \App\Actions\Production\Production\StoreProduction::make()->action(createOrganisation(), ['code' => 'CV'.$suffix, 'name' => 'Convert kitchen '.$suffix]);
    $productDevelopment = StoreProductDevelopment::make()->action($this->group, $this->user, [
        'name'     => 'Convert check '.$suffix,
        'type'     => 'new',
        'agent_id' => testAgent($this)->id,
        'items'    => [['code' => 'CV-'.$suffix, 'name' => 'Convert SKU']],
    ]);
    $purchasingItems = $productDevelopment->checklistItems()->where('role', ProductDevelopmentMemberRoleEnum::PURCHASING->value)->count();
    expect($purchasingItems)->toBeGreaterThan(0);

    $answered = $productDevelopment->checklistItems()->where('role', ProductDevelopmentMemberRoleEnum::AGENT->value)->get()
        ->first(fn ($checklistItem) => $checklistItem->key !== \App\Actions\Goods\ProductDevelopment\UploadProductDevelopmentFactoryPhoto::KEY
            && !\App\Enums\Goods\ProductDevelopment\ProductDevelopmentTargetFieldEnum::tryFrom((string) $checklistItem->target_field)?->isOnSupplierProduct());
    expect($answered)->not->toBeNull();
    $answered->update(['state' => ProductDevelopmentChecklistItemStateEnum::NOT_APPLICABLE, 'na_reason' => 'Kept through the change']);

    get(route('grp.product_developments.edit', ['productDevelopment' => $productDevelopment->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('formData.blueprint.1.fields.kind.type', 'product_development_kind')
            ->where('formData.blueprint.1.fields.kind.blocked', null)
            ->has('formData.blueprint.1.fields.kind.productions'));

    $kindRoute = route('grp.models.product_development.kind', ['productDevelopment' => $productDevelopment->id]);
    patch($kindRoute, ['kind' => 'recipe'])->assertSessionHasErrors('production_id');
    patch($kindRoute, ['kind' => 'recipe', 'production_id' => $production->id])->assertRedirect();

    $productDevelopment->refresh();
    $stages = $productDevelopment->stages()->get();
    expect($productDevelopment->kind)->toBe(\App\Enums\Goods\ProductDevelopment\ProductDevelopmentKindEnum::RECIPE)
        ->and($productDevelopment->production_id)->toBe($production->id)
        ->and($productDevelopment->agent_id)->toBeNull()
        ->and($stages->where('stage', ProductDevelopmentStageEnum::COMMERCIAL_TERMS))->toBeEmpty()
        ->and($stages->where('stage', ProductDevelopmentStageEnum::FORMULATION))->toHaveCount(1)
        ->and($stages->firstWhere('stage', ProductDevelopmentStageEnum::PRODUCT_SPECS)->role)->toBe(ProductDevelopmentMemberRoleEnum::PRODUCTION)
        ->and($productDevelopment->checklistItems()->whereIn('role', [ProductDevelopmentMemberRoleEnum::PURCHASING->value, ProductDevelopmentMemberRoleEnum::AGENT->value])->exists())->toBeFalse()
        ->and($answered->fresh()?->role)->toBe(ProductDevelopmentMemberRoleEnum::PRODUCTION)
        ->and($answered->fresh()?->na_reason)->toBe('Kept through the change')
        ->and($productDevelopment->items()->whereNull('artefact_id')->exists())->toBeFalse();

    patch($kindRoute, ['kind' => 'recipe', 'production_id' => $production->id])->assertSessionHasErrors('kind');
    patch($kindRoute, ['kind' => 'product'])->assertRedirect();

    $productDevelopment->refresh();
    $stages = $productDevelopment->stages()->get();
    expect($productDevelopment->kind)->toBe(\App\Enums\Goods\ProductDevelopment\ProductDevelopmentKindEnum::PRODUCT)
        ->and($productDevelopment->production_id)->toBeNull()
        ->and($stages->where('stage', ProductDevelopmentStageEnum::FORMULATION))->toBeEmpty()
        ->and($stages->where('stage', ProductDevelopmentStageEnum::COMMERCIAL_TERMS))->toHaveCount(1)
        ->and($stages->firstWhere('stage', ProductDevelopmentStageEnum::PRODUCT_SPECS)->role)->toBe(ProductDevelopmentMemberRoleEnum::AGENT)
        ->and($productDevelopment->checklistItems()->where('role', ProductDevelopmentMemberRoleEnum::PURCHASING->value)->count())->toBe($purchasingItems)
        ->and($answered->fresh()?->role)->toBe(ProductDevelopmentMemberRoleEnum::AGENT)
        ->and($answered->fresh()?->na_reason)->toBe('Kept through the change')
        ->and($productDevelopment->items()->whereNotNull('artefact_id')->exists())->toBeFalse();

    $sentences = collect(GetProductDevelopmentActivity::run($productDevelopment))->pluck('sentence');
    expect($sentences)->toContain(__('Changed it to in-house production, made by :production', ['production' => $production->name]))
        ->and($sentences)->toContain(__('Changed it to a sourced product'));

    $pastGate = storeDevelopmentWithNewSkus($this, 1);
    $pastGate->update(['current_position' => ProductDevelopmentStageEnum::specsPosition() + 1]);
    get(route('grp.product_developments.edit', ['productDevelopment' => $pastGate->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('formData.blueprint.1.fields.kind.blocked', fn ($reason) => filled($reason)));
    patch(route('grp.models.product_development.kind', ['productDevelopment' => $pastGate->id]), ['kind' => 'recipe', 'production_id' => $production->id])->assertSessionHasErrors('kind');
});

test('the owner adds and removes members and edits markets from the brief, and it shows in the activity feed', function () {
    $productDevelopment = StoreProductDevelopment::make()->action($this->group, $this->user, [
        'name'  => 'No members yet '.Str::upper(Str::random(5)),
        'type'  => 'new',
        'items' => [['code' => 'NM-'.Str::upper(Str::random(5)), 'name' => 'No members SKU']],
    ]);
    expect($productDevelopment->members()->count())->toBe(0);

    get(route('grp.product_developments.show', ['productDevelopment' => $productDevelopment->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('editor.options.users')
            ->where('editor.values.members', []));

    patch(route('grp.models.product_development.members.sync', ['productDevelopment' => $productDevelopment->id]), [
        'members' => [['user_id' => $this->user->id, 'role' => ProductDevelopmentMemberRoleEnum::BUYER->value]],
    ])->assertRedirect();
    expect($productDevelopment->members()->count())->toBe(1);

    patch(route('grp.models.product_development.update', ['productDevelopment' => $productDevelopment->id]), [
        'markets' => ['uk', 'eu'],
    ])->assertRedirect();
    expect($productDevelopment->fresh()->markets)->toBe(['uk', 'eu']);

    patch(route('grp.models.product_development.members.sync', ['productDevelopment' => $productDevelopment->id]), [
        'members' => [],
    ])->assertRedirect();
    expect($productDevelopment->members()->count())->toBe(0);

    $sentences = collect(GetProductDevelopmentActivity::run($productDevelopment))->pluck('sentence');
    expect($sentences)->toContain(__('Added members'))
        ->and($sentences)->toContain(__('Removed members'));
});

test('a new SDS replaces the old one on the trade unit and keeps it as an earlier version', function () {
    $productDevelopment = storeDevelopmentWithNewSkus($this, 1);
    $item               = $productDevelopment->items->first();
    $tradeUnit          = $item->tradeUnit;

    UploadProductDevelopmentFiles::make()->action($productDevelopment, $this->user, [
        'files'                       => [UploadedFile::fake()->createWithContent('sds-v1.pdf', 'SDS version one '.Str::random(20))],
        'scope'                       => 'sds',
        'product_development_item_id' => $item->id,
    ]);
    $firstMediaId = $tradeUnit->attachments()->wherePivot('scope', 'sds')->value('media.id');
    expect($firstMediaId)->not->toBeNull();

    UploadProductDevelopmentFiles::make()->action($productDevelopment, $this->user, [
        'files'                       => [UploadedFile::fake()->createWithContent('sds-v2.pdf', 'SDS version two '.Str::random(20))],
        'scope'                       => 'sds',
        'product_development_item_id' => $item->id,
    ]);

    $onTradeUnit = $tradeUnit->attachments()->wherePivot('scope', 'sds')->pluck('media.id');
    expect($onTradeUnit)->toHaveCount(1)
        ->and($onTradeUnit->first())->not->toBe($firstMediaId);

    $files = $productDevelopment->files()->where('scope', 'sds')->orderBy('version')->get();
    expect($files)->toHaveCount(2)
        ->and($files[0]->version)->toBe(1)
        ->and($files[0]->superseded_at)->not->toBeNull()
        ->and($files[0]->media_id)->toBe($firstMediaId)
        ->and($files[1]->version)->toBe(2)
        ->and($files[1]->superseded_at)->toBeNull();

    $sentences = collect(GetProductDevelopmentActivity::run($productDevelopment))->pluck('sentence');
    expect($sentences->contains(fn ($sentence) => str_contains($sentence, 'SDS (v2)') && str_contains($sentence, $tradeUnit->code)))->toBeTrue();
});

test('an agent uploads six factory photos for one SKU and none of them replaces another', function () {
    $productDevelopment = storeDevelopmentWithNewSkus($this, 1);
    $item               = $productDevelopment->items->first();

    UploadProductDevelopmentFiles::make()->action($productDevelopment, $this->user, [
        'files'                       => collect(range(1, 6))->map(fn (int $index) => UploadedFile::fake()->createWithContent("photo-$index.jpg", "photo $index ".Str::random(20)))->all(),
        'scope'                       => 'factory_photo',
        'product_development_item_id' => $item->id,
    ]);

    $photos = $productDevelopment->files()->where('scope', 'factory_photo')->get();
    expect($photos)->toHaveCount(6)
        ->and($photos->whereNotNull('superseded_at'))->toHaveCount(0)
        ->and($photos->pluck('media_id')->unique())->toHaveCount(6);

    expect(collect(GetProductDevelopmentActivity::run($productDevelopment))->pluck('sentence')->first())->toContain('6');

    get(route('grp.product_developments.show', ['productDevelopment' => $productDevelopment->slug, 'tab' => 'files']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('tabs.navigation.files.number', 6)
            ->has('files.groups', 1)
            ->has('files.groups.0.current', 6)
            ->where('files.groups.0.sku', $item->tradeUnit->code)
            ->has('files.upload.scopes'));
});

test('a per-SKU file needs its SKU', function () {
    $productDevelopment = storeDevelopmentWithNewSkus($this, 1);

    expect(fn () => UploadProductDevelopmentFiles::make()->action($productDevelopment, $this->user, [
        'files' => [UploadedFile::fake()->createWithContent('sds.pdf', 'no sku '.Str::random(20))],
        'scope' => 'sds',
    ]))->toThrow(ValidationException::class);
});

function newGuestUser(object $test): \App\Models\SysAdmin\User
{
    return \App\Actions\SysAdmin\Guest\StoreGuest::make()->action($test->group, [...\App\Models\SysAdmin\Guest::factory()->definition(), 'positions' => []])->getUser();
}

function developmentTasks(ProductDevelopment $productDevelopment): \Illuminate\Support\Collection
{
    return \App\Models\Tasks\StaffTask::where('model_type', 'ProductDevelopment')->where('model_id', $productDevelopment->id)->get();
}

test('creating a development opens the agent and compliance tasks once, for the right people', function () {
    $agent      = newAgentUser($this);
    $compliance = newGuestUser($this);

    $productDevelopment = StoreProductDevelopment::make()->action($this->group, $this->user, [
        'name'     => 'Tasks check '.Str::upper(Str::random(5)),
        'agent_id' => testAgent($this)->id,
        'type'    => 'new',
        'members' => [
            ['user_id' => $agent->id, 'role' => ProductDevelopmentMemberRoleEnum::AGENT->value],
            ['user_id' => $compliance->id, 'role' => ProductDevelopmentMemberRoleEnum::COMPLIANCE->value],
        ],
        'items'   => [['code' => 'TK-'.Str::upper(Str::random(5)), 'name' => 'Tasks SKU']],
    ]);

    $tasks = developmentTasks($productDevelopment)->keyBy(fn ($task) => $task->data['product_development_event']);
    expect($tasks->keys()->sort()->values()->all())->toBe([CreateProductDevelopmentTask::SPECS, CreateProductDevelopmentTask::COMPLIANCE_SCOPE])
        ->and($tasks[CreateProductDevelopmentTask::SPECS]->assignee_id)->toBe($agent->id)
        ->and($tasks[CreateProductDevelopmentTask::SPECS]->due_at)->not->toBeNull()
        ->and($tasks[CreateProductDevelopmentTask::COMPLIANCE_SCOPE]->assignee_id)->toBe($compliance->id);

    expect(CreateProductDevelopmentTask::run($productDevelopment, CreateProductDevelopmentTask::SPECS))->toBeNull()
        ->and(developmentTasks($productDevelopment))->toHaveCount(2);
});

test('entering artwork to supplier asks purchasing to send it, and once done asks the agent to confirm', function () {
    $purchasing = newGuestUser($this);
    $agent      = newAgentUser($this);
    $productDevelopment = StoreProductDevelopment::make()->action($this->group, $this->user, [
        'name'     => 'Artwork check '.Str::upper(Str::random(5)),
        'agent_id' => testAgent($this)->id,
        'type'    => 'new',
        'members' => [
            ['user_id' => $purchasing->id, 'role' => ProductDevelopmentMemberRoleEnum::PURCHASING->value],
            ['user_id' => $agent->id, 'role' => ProductDevelopmentMemberRoleEnum::AGENT->value],
        ],
        'items'   => [['code' => 'AW-'.Str::upper(Str::random(5)), 'name' => 'Artwork SKU']],
    ]);
    $productDevelopment->checklistItems()->update(['state' => ProductDevelopmentChecklistItemStateEnum::NOT_APPLICABLE->value, 'na_reason' => 'test']);
    $productDevelopment->update([
        'current_position' => ProductDevelopmentStageEnum::FINAL_APPROVAL->position(),
        'data'             => ['sign_off' => ['buyer' => ['user_id' => $this->user->id, 'name' => 'Buyer', 'at' => now()->toIso8601String()], 'compliance' => ['user_id' => $this->user->id, 'name' => 'Compliance', 'at' => now()->toIso8601String()]], 'artwork_locked_at' => now()->toIso8601String()],
    ]);
    ProductDevelopmentHydrateChecklist::run($productDevelopment);

    MoveProductDevelopmentToNextStage::make()->action($productDevelopment->fresh(), $this->user);

    $sendTask = developmentTasks($productDevelopment)->first(fn ($task) => $task->data['product_development_event'] === CreateProductDevelopmentTask::SEND_ARTWORK);
    expect($sendTask)->not->toBeNull()
        ->and($sendTask->assignee_id)->toBe($purchasing->id);

    \App\Actions\Tasks\UpdateStaffTask::run($sendTask, $purchasing, ['status' => 'done']);

    $confirmTask = developmentTasks($productDevelopment)->first(fn ($task) => $task->data['product_development_event'] === CreateProductDevelopmentTask::CONFIRM_ARTWORK);
    expect($confirmTask)->not->toBeNull()
        ->and($confirmTask->assignee_id)->toBe($agent->id);
});

test('an SDS upload notifies compliance but not the uploader', function () {
    $compliance         = newGuestUser($this);
    $productDevelopment = StoreProductDevelopment::make()->action($this->group, $this->user, [
        'name'    => 'Notify check '.Str::upper(Str::random(5)),
        'type'    => 'new',
        'members' => [['user_id' => $compliance->id, 'role' => ProductDevelopmentMemberRoleEnum::COMPLIANCE->value]],
        'items'   => [['code' => 'NT-'.Str::upper(Str::random(5)), 'name' => 'Notify SKU']],
    ]);
    $complianceBefore = $compliance->notifications()->count();
    $uploaderBefore   = $this->user->notifications()->count();

    UploadProductDevelopmentFiles::make()->action($productDevelopment, $this->user, [
        'files'                       => [UploadedFile::fake()->createWithContent('sds.pdf', 'notify sds '.Str::random(20))],
        'scope'                       => 'sds',
        'product_development_item_id' => $productDevelopment->items->first()->id,
    ]);

    expect($compliance->notifications()->count())->toBe($complianceBefore + 1)
        ->and($this->user->notifications()->count())->toBe($uploaderBefore);
});

test('three days before a stage is due its role is reminded, and the owner gets a digest', function () {
    $agent              = newAgentUser($this);
    $productDevelopment = StoreProductDevelopment::make()->action($this->group, $this->user, [
        'name'     => 'Reminder check '.Str::upper(Str::random(5)),
        'agent_id' => testAgent($this)->id,
        'type'    => 'new',
        'members' => [['user_id' => $agent->id, 'role' => ProductDevelopmentMemberRoleEnum::AGENT->value]],
        'items'   => [['code' => 'RM-'.Str::upper(Str::random(5)), 'name' => 'Reminder SKU']],
    ]);
    $today = \Illuminate\Support\Carbon::today();
    $productDevelopment->stages()->where('stage', ProductDevelopmentStageEnum::PRODUCT_SPECS->value)->update(['state' => ProductDevelopmentStageStateEnum::IN_PROGRESS->value, 'due_at' => $today->copy()->addDays(3)->toDateString()]);

    $agentBefore = $agent->notifications()->count();
    $ownerBefore = $this->user->notifications()->count();

    SendProductDevelopmentReminders::run($today);

    expect($agent->notifications()->count())->toBe($agentBefore + 1)
        ->and($this->user->notifications()->count())->toBeGreaterThan($ownerBefore);
});

test('the owner changes a stage due date and it shows in the activity feed', function () {
    $productDevelopment = storeDevelopmentWithNewSkus($this, 1);
    $stage              = $productDevelopment->stages()->where('stage', ProductDevelopmentStageEnum::CONCEPT->value)->first();

    patch(route('grp.models.product_development.stage.due_date', ['productDevelopmentStage' => $stage->id]), ['due_at' => '2026-12-24'])->assertRedirect();

    expect($stage->fresh()->due_at->toDateString())->toBe('2026-12-24')
        ->and(collect(GetProductDevelopmentActivity::run($productDevelopment))->pluck('sentence'))->toContain(__('Changed the due date of :stage', ['stage' => __('Concept')]));
});

test('a role task waits for someone holding the role, then later holders join as collaborators', function () {
    $productDevelopment = storeDevelopmentWithNewSkus($this, 1);
    $specsTask          = fn () => developmentTasks($productDevelopment)->first(fn ($task) => $task->data['product_development_event'] === CreateProductDevelopmentTask::SPECS);

    expect($specsTask())->toBeNull();

    $firstAgent  = newAgentUser($this);
    $secondAgent = newAgentUser($this);
    $members     = $productDevelopment->members()->get(['user_id', 'role'])->map(fn ($member) => ['user_id' => $member->user_id, 'role' => $member->role->value])->all();

    SyncProductDevelopmentMembers::make()->action($productDevelopment, ['members' => [...$members, ['user_id' => $firstAgent->id, 'role' => ProductDevelopmentMemberRoleEnum::AGENT->value]]]);
    expect($specsTask()?->assignee_id)->toBe($firstAgent->id);

    SyncProductDevelopmentMembers::make()->action($productDevelopment, ['members' => [
        ...$members,
        ['user_id' => $firstAgent->id, 'role' => ProductDevelopmentMemberRoleEnum::AGENT->value],
        ['user_id' => $secondAgent->id, 'role' => ProductDevelopmentMemberRoleEnum::AGENT->value],
    ]]);

    $task = $specsTask();
    expect($task->assignee_id)->toBe($firstAgent->id)
        ->and($task->collaborators()->pluck('users.id')->all())->toContain($secondAgent->id)
        ->and(developmentTasks($productDevelopment)->filter(fn ($row) => $row->data['product_development_event'] === CreateProductDevelopmentTask::SPECS))->toHaveCount(1);
});

function developmentWithSupplier(object $test, array $members = []): ProductDevelopment
{
    $agent    = \App\Actions\SupplyChain\Agent\StoreAgent::make()->action($test->group, \App\Models\SupplyChain\Agent::factory()->definition());
    $supplier = \App\Actions\SupplyChain\Supplier\StoreSupplier::make()->action($agent, \App\Models\SupplyChain\Supplier::factory()->definition());

    return StoreProductDevelopment::make()->action($test->group, $test->user, [
        'name'        => 'Checklist check '.Str::upper(Str::random(5)),
        'type'        => 'new',
        'supplier_id' => $supplier->id,
        'members'     => $members,
        'items'       => [['code' => 'CL-'.Str::upper(Str::random(5)), 'name' => 'Checklist SKU']],
    ]);
}

test('saving a spec item writes the real trade unit field and records who saved it', function () {
    $agent              = newAgentUser($this);
    $productDevelopment = storeDevelopmentWithNewSkus($this, 1);
    \App\Actions\Goods\ProductDevelopment\SyncProductDevelopmentMembers::make()->action($productDevelopment, ['members' => [['user_id' => $agent->id, 'role' => 'agent']]]);
    $item         = $productDevelopment->items->first();
    $netWeight    = $productDevelopment->checklistItems()->where('product_development_item_id', $item->id)->where('key', 'trade_unit.net_weight')->first();
    $missingBefore = $productDevelopment->stats->fresh()->number_required_missing;

    actingAs($agent);
    patch(route('grp.models.product_development.checklist_item.update', ['productDevelopmentChecklistItem' => $netWeight->id]), ['operation' => 'save', 'value' => 250])->assertRedirect();

    expect($item->tradeUnit->fresh()->net_weight)->toBe(250)
        ->and($netWeight->fresh()->state)->toBe(ProductDevelopmentChecklistItemStateEnum::COMPLETE)
        ->and($netWeight->fresh()->completed_by_id)->toBe($agent->id)
        ->and($productDevelopment->stats->fresh()->number_required_missing)->toBe($missingBefore - 1);

    $compliance = $productDevelopment->checklistItems()->where('role', 'compliance')->first();
    patch(route('grp.models.product_development.checklist_item.update', ['productDevelopmentChecklistItem' => $compliance->id]), ['operation' => 'save', 'value' => '3406'])->assertForbidden();
});

test('INI-274 dimensions typed in cm on a spec item are stored in metres and read back in cm', function () {
    $productDevelopment = storeDevelopmentWithNewSkus($this, 1);
    $item               = $productDevelopment->items->first();
    $dimensions         = $productDevelopment->checklistItems()->where('product_development_item_id', $item->id)->where('key', 'trade_unit.marketing_dimensions')->first();

    UpdateProductDevelopmentChecklistItem::make()->action($dimensions, $this->user, ['operation' => 'save', 'value' => ['l' => 20, 'w' => 10, 'h' => 5, 'units' => 'cm']]);

    expect($item->tradeUnit->fresh()->marketing_dimensions)->toEqual(['type' => 'rectangular', 'units' => 'cm', 'l' => 0.2, 'w' => 0.1, 'h' => 0.05])
        ->and(App\Helpers\NaturalLanguage::make()->dimensions($item->tradeUnit->fresh()->marketing_dimensions))->toBe('20x10x5 (cm)')
        ->and(App\Actions\Goods\ProductDevelopment\UI\GetProductDevelopmentChecklistEditor::liveValue(ProductDevelopmentTargetFieldEnum::TRADE_UNIT_MARKETING_DIMENSIONS, $item->fresh()))
        ->toMatchArray(['l' => 20, 'w' => 10, 'h' => 5, 'units' => 'cm']);
});

test('HELP-5291 a liquid sold by volume has its net weight emptied, which marks the spec item not applicable', function () {
    $productDevelopment = storeDevelopmentWithNewSkus($this, 1);
    $item               = $productDevelopment->items->first();
    $tradeUnit          = $item->tradeUnit;
    $netWeight          = $productDevelopment->checklistItems()->where('product_development_item_id', $item->id)->where('key', 'trade_unit.net_weight')->first();

    UpdateProductDevelopmentChecklistItem::make()->action($netWeight, $this->user, ['operation' => 'save', 'value' => 100]);
    expect(fn () => UpdateProductDevelopmentChecklistItem::make()->action($netWeight->fresh(), $this->user, ['operation' => 'save', 'value' => null]))->toThrow(ValidationException::class)
        ->and($tradeUnit->fresh()->net_weight)->toBe(100);

    app()->setLocale('zh-Hans');
    $chineseError = null;
    try {
        UpdateProductDevelopmentChecklistItem::make()->action($netWeight->fresh(), $this->user, ['operation' => 'save', 'value' => null]);
    } catch (ValidationException $exception) {
        $chineseError = $exception->errors()['value'][0];
    }
    expect($chineseError)->toBe('请输入净重，液体请先填写净容量');

    App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($tradeUnit->fresh(), ['net_volume' => 120]);
    UpdateProductDevelopmentChecklistItem::make()->action($netWeight->fresh(), $this->user, ['operation' => 'save', 'value' => null]);

    expect($tradeUnit->fresh()->net_weight)->toBeNull()
        ->and($tradeUnit->fresh()->net_volume)->toBe(120)
        ->and($netWeight->fresh()->state)->toBe(ProductDevelopmentChecklistItemStateEnum::NOT_APPLICABLE)
        ->and($netWeight->fresh()->na_reason)->toBe('Sold by volume')
        ->and(__($netWeight->fresh()->na_reason))->toBe('按容量销售');
    app()->setLocale('en');

    App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($tradeUnit->fresh(), ['net_weight' => null]);
    expect($tradeUnit->fresh()->net_weight)->toBeNull();
});

test('the buyer answers and marks N/A with a reason, and the brief then moves on by itself, HELP-5300', function () {
    $productDevelopment = storeDevelopmentWithNewSkus($this, 1);
    [$first, $second]   = $productDevelopment->checklistItems()->where('role', 'buyer')->orderBy('id')->get()->all();

    UpdateProductDevelopmentChecklistItem::make()->action($first, $this->user, ['operation' => 'save', 'value' => 'Women 25-45, £12-15']);
    expect(fn () => UpdateProductDevelopmentChecklistItem::make()->action($second, $this->user, ['operation' => 'not_applicable']))->toThrow(ValidationException::class);
    UpdateProductDevelopmentChecklistItem::make()->action($second, $this->user, ['operation' => 'not_applicable', 'na_reason' => 'Same mood board as the old range']);

    expect($first->fresh()->value)->toBe(['text' => 'Women 25-45, £12-15'])
        ->and($second->fresh()->state)->toBe(ProductDevelopmentChecklistItemStateEnum::NOT_APPLICABLE)
        ->and($productDevelopment->fresh()->current_position)->toBe(ProductDevelopmentStageEnum::CONCEPT->position())
        ->and($productDevelopment->stages()->where('stage', ProductDevelopmentStageEnum::BRIEF->value)->value('state'))->toBe(ProductDevelopmentStageStateEnum::COMPLETED);
});

test('supplier product fields wait for a linked supplier product, and charges go to the supplier notes', function () {
    $productDevelopment = developmentWithSupplier($this);
    $item               = $productDevelopment->items->first();
    $unitsPerCarton     = $productDevelopment->checklistItems()->where('product_development_item_id', $item->id)->where('key', 'supplier_product.units_per_carton')->first();

    expect(fn () => UpdateProductDevelopmentChecklistItem::make()->action($unitsPerCarton, $this->user, ['operation' => 'save', 'value' => 24]))->toThrow(ValidationException::class);

    LinkProductDevelopmentSupplierProduct::make()->action($item, $this->user, ['code' => 'SP-'.Str::upper(Str::random(6)), 'cost' => 1.25, 'units_per_pack' => 1, 'units_per_carton' => 12]);
    $item = $item->fresh();
    expect($item->supplier_product_id)->not->toBeNull()
        ->and($item->supplierProduct->tradeUnits()->where('trade_units.id', $item->trade_unit_id)->exists())->toBeTrue();

    UpdateProductDevelopmentChecklistItem::make()->action($unitsPerCarton->fresh(), $this->user, ['operation' => 'save', 'value' => 24]);
    expect($unitsPerCarton->fresh()->state)->toBe(ProductDevelopmentChecklistItemStateEnum::COMPLETE)
        ->and($item->supplierProduct->fresh()->units_per_carton)->toBe(24);

    $charge      = $productDevelopment->checklistItems()->where('key', 'charge_label_print')->first();
    $notesBefore = \App\Models\Procurement\ProcurementNote::where('subject_type', 'Supplier')->where('subject_id', $productDevelopment->supplier_id)->count();
    UpdateProductDevelopmentChecklistItem::make()->action($charge, $this->user, ['operation' => 'save', 'value' => 'USD 0.05 per label, min 5,000']);

    $note = \App\Models\Procurement\ProcurementNote::where('subject_type', 'Supplier')->where('subject_id', $productDevelopment->supplier_id)->latest('id')->first();
    expect(\App\Models\Procurement\ProcurementNote::where('subject_type', 'Supplier')->where('subject_id', $productDevelopment->supplier_id)->count())->toBe($notesBefore + 1)
        ->and($note->body)->toContain('USD 0.05 per label');
});

test('a supplier fixes the agent of a development', function () {
    $productDevelopment = developmentWithSupplier($this);
    $otherAgent         = \App\Actions\SupplyChain\Agent\StoreAgent::make()->action($this->group, \App\Models\SupplyChain\Agent::factory()->definition());

    expect($productDevelopment->agent_id)->toBe($productDevelopment->supplier->agent_id)
        ->and(fn () => StoreProductDevelopment::make()->action($this->group, $this->user, [
            'name'        => 'Mismatched agent',
            'type'        => 'new',
            'supplier_id' => $productDevelopment->supplier_id,
            'agent_id'    => $otherAgent->id,
            'items'       => [['code' => 'MA-'.Str::upper(Str::random(5)), 'name' => 'Mismatch SKU']],
        ]))->toThrow(ValidationException::class);
});

test('the concept runs from v1 through pinned comments and changes to an approved, locked v2 that opens the artwork task', function () {
    $designer           = newGuestUser($this);
    $buyer              = newGuestUser($this);
    $agent              = newAgentUser($this);
    $productDevelopment = storeDevelopmentWithNewSkus($this, 1);
    SyncProductDevelopmentMembers::make()->action($productDevelopment, ['members' => [
        ['user_id' => $designer->id, 'role' => 'designer'],
        ['user_id' => $buyer->id, 'role' => 'approver'],
        ['user_id' => $agent->id, 'role' => 'agent'],
    ]]);

    expect($productDevelopment->designSections()->pluck('name')->all())->toBe(['Box', 'Label'])
        ->and(fn () => StoreProductDevelopmentDesignVersion::make()->action($productDevelopment, $designer, ['round' => 'packaging']))->toThrow(ValidationException::class);

    $v1 = StoreProductDevelopmentDesignVersion::make()->action($productDevelopment, $designer, ['round' => 'concept']);
    expect($v1->version)->toBe(1)
        ->and(fn () => SubmitProductDevelopmentDesignVersion::make()->action($v1, $designer))->toThrow(ValidationException::class);

    \App\Actions\Goods\ProductDevelopment\Design\UploadProductDevelopmentDesignArtwork::make()->action($v1, $designer, ['file' => UploadedFile::fake()->create('concept.pdf', 120, 'application/pdf')]);
    UpdateProductDevelopmentDesignVersion::make()->action($v1->fresh(), $designer, ['notes' => 'First take']);
    SubmitProductDevelopmentDesignVersion::make()->action($v1->fresh(), $designer);

    $pin = StoreProductDevelopmentComment::make()->action($productDevelopment, $buyer, ['body' => 'Make the scent name larger', 'design_round_id' => $v1->id, 'pin' => ['x' => 0.42, 'y' => 0.5]]);
    expect($pin->model_type)->toBe('ProductDevelopmentDesignRound')
        ->and($pin->data['pin']['number'])->toBe(1);

    ReviewProductDevelopmentDesignVersion::make()->action($v1->fresh(), $buyer, ['operation' => 'request_changes']);
    expect($v1->fresh()->status)->toBe(ProductDevelopmentDesignRoundStatusEnum::CHANGES_REQUESTED);

    $v2 = StoreProductDevelopmentDesignVersion::make()->action($productDevelopment, $designer, ['round' => 'concept']);
    expect($v2->version)->toBe(2);

    \App\Actions\Goods\ProductDevelopment\UpdateProductDevelopmentCommentStatus::make()->action($pin, $designer, ['status' => 'resolved']);
    expect($pin->fresh()->data['resolved_in_version'])->toBe(2);

    \App\Actions\Goods\ProductDevelopment\Design\UploadProductDevelopmentDesignArtwork::make()->action($v2, $designer, ['file' => UploadedFile::fake()->create('concept-2.pdf', 120, 'application/pdf')]);
    SubmitProductDevelopmentDesignVersion::make()->action($v2->fresh(), $designer);
    expect(fn () => ReviewProductDevelopmentDesignVersion::make()->action($v2->fresh(), $buyer, ['operation' => 'approve']))->toThrow(ValidationException::class)
        ->and(fn () => ReviewProductDevelopmentDesignVersion::make()->action($v2->fresh(), $buyer, ['operation' => 'check', 'check' => 'print_limits']))->toThrow(ValidationException::class);

    ReviewProductDevelopmentDesignVersion::make()->action($v2->fresh(), $agent, ['operation' => 'check', 'check' => 'print_limits']);
    ReviewProductDevelopmentDesignVersion::make()->action($v2->fresh(), $buyer, ['operation' => 'check', 'check' => 'matches_brief']);
    ReviewProductDevelopmentDesignVersion::make()->action($v2->fresh(), $buyer, ['operation' => 'check', 'check' => 'compliance_space']);
    ReviewProductDevelopmentDesignVersion::make()->action($v2->fresh(), $buyer, ['operation' => 'approve']);

    $v2 = $v2->fresh();
    expect($v2->status)->toBe(ProductDevelopmentDesignRoundStatusEnum::APPROVED)
        ->and($v2->locked_at)->not->toBeNull()
        ->and($v2->approved_by_id)->toBe($buyer->id)
        ->and(fn () => UpdateProductDevelopmentDesignVersion::make()->action($v2, $designer, ['notes' => 'too late']))->toThrow(ValidationException::class);

    $artworkTask = developmentTasks($productDevelopment)->first(fn ($task) => ($task->data['product_development_event'] ?? null) === CreateProductDevelopmentTask::DESIGN_ARTWORK);
    expect($artworkTask)->not->toBeNull()
        ->and($artworkTask->assignee_id)->toBe($designer->id);

    actingAs($buyer);
    get(route('grp.product_developments.design', ['productDevelopment' => $productDevelopment->slug, 'round' => 'concept']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Goods/ProductDevelopmentDesign')
            ->where('round.sentence_label', 'concept')
            ->where('version.version', 2)
            ->where('version.status.value', 'approved')
            ->has('versions', 2)
            ->has('comments.threads', 0)
            ->where('previous.version', 1));

    get(route('grp.product_developments.design', ['productDevelopment' => $productDevelopment->slug, 'round' => 'concept', 'version' => 1]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('version.version', 1)->has('comments.threads', 1));

    actingAs(newGuestUser($this));
    get(route('grp.product_developments.design', ['productDevelopment' => $productDevelopment->slug]))->assertForbidden();
});

test('the specs task follows the agent checklist: in progress, done, and reopened when an item goes missing again', function () {
    $agent              = newAgentUser($this);
    $productDevelopment = storeDevelopmentWithNewSkus($this, 1);
    SyncProductDevelopmentMembers::make()->action($productDevelopment, ['members' => [['user_id' => $agent->id, 'role' => 'agent']]]);

    $specsTask = fn () => developmentTasks($productDevelopment)->first(fn ($task) => ($task->data['product_development_event'] ?? null) === CreateProductDevelopmentTask::SPECS);
    expect($specsTask()->status)->toBe(\App\Enums\Tasks\StaffTaskStatusEnum::TODO);

    $agentItems = $productDevelopment->checklistItems()->where('role', 'agent')->where('required', true)->orderBy('id')->get();
    UpdateProductDevelopmentChecklistItem::make()->action($agentItems->first(), $agent, ['operation' => 'not_applicable', 'na_reason' => 'Test']);
    expect($specsTask()->status)->toBe(\App\Enums\Tasks\StaffTaskStatusEnum::IN_PROGRESS);

    $agentItems->skip(1)->each(fn ($checklistItem) => UpdateProductDevelopmentChecklistItem::make()->action($checklistItem->fresh(), $agent, ['operation' => 'not_applicable', 'na_reason' => 'Test']));
    expect($specsTask()->status)->toBe(\App\Enums\Tasks\StaffTaskStatusEnum::DONE)
        ->and($specsTask()->data['closed_by_development'])->toBeTrue();

    UpdateProductDevelopmentChecklistItem::make()->action($agentItems->first()->fresh(), $agent, ['operation' => 'reopen']);
    expect($specsTask()->status)->toBe(\App\Enums\Tasks\StaffTaskStatusEnum::IN_PROGRESS);
});

test('the agent role only goes to someone working for the development\'s agent', function () {
    $productDevelopment = storeDevelopmentWithNewSkus($this, 1);
    $outsider           = newGuestUser($this);

    expect(fn () => SyncProductDevelopmentMembers::make()->action($productDevelopment, ['members' => [['user_id' => $outsider->id, 'role' => 'agent']]]))->toThrow(ValidationException::class);

    SyncProductDevelopmentMembers::make()->action($productDevelopment, ['members' => [['user_id' => $outsider->id, 'role' => 'designer']]]);
    expect($productDevelopment->members()->where('user_id', $outsider->id)->value('role')->value)->toBe('designer');

    $agentStaff = newAgentUser($this);
    SyncProductDevelopmentMembers::make()->action($productDevelopment, ['members' => [['user_id' => $agentStaff->id, 'role' => 'agent']]]);
    expect($productDevelopment->members()->where('user_id', $agentStaff->id)->exists())->toBeTrue();
});

test('a new SKU code is checked before saving, with a readable message', function () {
    $taken = storeDevelopmentWithNewSkus($this, 1)->items->first()->tradeUnit;

    get(route('grp.product_developments.json.sku_code', ['code' => strtolower($taken->code)]))
        ->assertOk()
        ->assertJson(['valid' => false])
        ->assertJsonPath('message', __('Already used by trade unit :code · :name', ['code' => $taken->code, 'name' => $taken->name]));

    get(route('grp.product_developments.json.sku_code', ['code' => 'FREE-'.Str::upper(Str::random(8))]))->assertOk()->assertJson(['valid' => true]);

    post(route('grp.models.product_development.store'), [
        'name'  => 'Duplicate code',
        'type'  => 'new',
        'items' => [['code' => $taken->code, 'name' => 'Clash']],
    ])->assertSessionHasErrors(['items.0.code' => __('This code is already used by another trade unit')]);
});

function commentNotices(\App\Models\SysAdmin\User $user, ProductDevelopment $productDevelopment, string $kind): \Illuminate\Support\Collection
{
    return $user->notifications()->get()->pluck('data')
        ->filter(fn (array $notice) => str_contains($notice['title'], $kind) && str_contains($notice['title'], $productDevelopment->code))
        ->values();
}

function approveDesign(ProductDevelopment $productDevelopment, string $round, array $people): \App\Models\Goods\ProductDevelopmentDesignRound
{
    $version = StoreProductDevelopmentDesignVersion::make()->action($productDevelopment, $people['designer'], ['round' => $round]);
    \App\Actions\Goods\ProductDevelopment\Design\UploadProductDevelopmentDesignArtwork::make()->action($version, $people['designer'], ['file' => UploadedFile::fake()->create('artwork.pdf', 120, 'application/pdf')]);
    SubmitProductDevelopmentDesignVersion::make()->action($version->fresh(), $people['designer']);
    ReviewProductDevelopmentDesignVersion::make()->action($version->fresh(), $people['agent'], ['operation' => 'check', 'check' => 'print_limits']);
    ReviewProductDevelopmentDesignVersion::make()->action($version->fresh(), $people['approver'], ['operation' => 'check', 'check' => 'matches_brief']);
    ReviewProductDevelopmentDesignVersion::make()->action($version->fresh(), $people['approver'], ['operation' => 'check', 'check' => 'compliance_space']);
    ReviewProductDevelopmentDesignVersion::make()->action($version->fresh(), $people['approver'], ['operation' => 'approve']);

    return $version->fresh();
}

function completeChecklist(ProductDevelopment $productDevelopment): void
{
    $productDevelopment->checklistItems()->update(['state' => ProductDevelopmentChecklistItemStateEnum::NOT_APPLICABLE->value, 'na_reason' => 'Not needed for this test']);
    ProductDevelopmentHydrateChecklist::run($productDevelopment);
}

function uploadArtwork(\App\Models\Goods\ProductDevelopmentDesignSection $section, \App\Models\SysAdmin\User $user, int $itemId, ?string $note = null, bool $withComplianceOk = true): \App\Models\Goods\ProductDevelopmentArtwork
{
    $artwork = \App\Actions\Goods\ProductDevelopment\Design\UploadProductDevelopmentArtwork::make()->action($section, $user, [
        'product_development_item_id' => $itemId,
        'file'                        => UploadedFile::fake()->create('artwork-'.$itemId.'.pdf', 80, 'application/pdf'),
        'update_note'                 => $note,
    ]);

    if ($withComplianceOk) {
        $artwork->update(['compliance_ok_at' => now()]);
    }

    return $artwork;
}

function developmentWithDesignTeam(object $test, int $numberSkus): array
{
    $people             = ['designer' => newGuestUser($test), 'buyer' => newGuestUser($test), 'agent' => newAgentUser($test), 'compliance' => newGuestUser($test), 'approver' => newGuestUser($test)];
    $productDevelopment = storeDevelopmentWithNewSkus($test, $numberSkus);
    SyncProductDevelopmentMembers::make()->action($productDevelopment, ['members' => collect($people)->map(fn ($user, $role) => ['user_id' => $user->id, 'role' => $role])->values()->all()]);

    return [$productDevelopment->fresh(), $people];
}

test('compliance gives its OK before an artwork is approved, the owner then approves their own upload, and nobody else approves or OKs a version they uploaded', function () {
    [$productDevelopment, $people] = developmentWithDesignTeam($this, 1);
    $item                          = $productDevelopment->items()->firstOrFail();
    $box                           = $productDevelopment->designSections()->where('name', 'Box')->firstOrFail();
    $boxRow                        = fn (\App\Models\SysAdmin\User $viewer) => collect(GetProductDevelopmentDesignOverview::run($productDevelopment->fresh(), $viewer)['sections'])->firstWhere('name', 'Box')['rows'][0]['artwork'];
    $review                        = \App\Actions\Goods\ProductDevelopment\Design\ReviewProductDevelopmentArtwork::make();
    $complianceOk                  = \App\Actions\Goods\ProductDevelopment\Design\GiveProductDevelopmentArtworkComplianceOk::make();
    $lastNotice                    = fn (\App\Models\SysAdmin\User $user) => $user->notifications()->get()->pluck('data.title')->filter(fn ($title) => str_contains((string) $title, 'Box'))->all();

    $artwork = uploadArtwork($box, $this->user, $item->id, null, false);
    expect($productDevelopment->owner_id)->toBe($this->user->id)
        ->and($boxRow($this->user)['approval_blocked'])->toBe('Compliance has not given its OK yet')
        ->and($boxRow($people['approver'])['approval_blocked'])->toBe('Compliance has not given its OK yet')
        ->and($boxRow($people['compliance'])['can_compliance_ok'])->toBeTrue()
        ->and($boxRow($people['approver'])['can_compliance_ok'])->toBeFalse()
        ->and($boxRow($people['approver'])['compliance_ok'])->toBeNull()
        ->and($lastNotice($people['compliance']))->toHaveCount(1)
        ->and($lastNotice($people['approver']))->toBe([])
        ->and(fn () => $review->action($artwork->fresh(), $people['approver'], ['operation' => 'approve']))
        ->toThrow(ValidationException::class, 'Compliance has not given its OK yet');

    $waitingOn       = collect((new \App\Actions\Goods\ProductDevelopment\ProductDevelopmentWaitingOn())->byRole($productDevelopment->fresh()))->flatten(1)->pluck('label');
    $complianceRoute = route('grp.models.product_development.artwork.compliance_ok', ['productDevelopmentArtwork' => $artwork->id]);
    expect($waitingOn)->toContain('Give the Compliance OK on 1 Box artwork')
        ->and($waitingOn)->not->toContain('Review 1 Box artwork');

    actingAs($people['approver']);
    patch($complianceRoute)->assertForbidden();
    actingAs($people['compliance']);
    patch($complianceRoute)->assertRedirect();
    actingAs($this->user);

    expect($artwork->fresh()->compliance_ok_by_id)->toBe($people['compliance']->id)
        ->and($boxRow($this->user)['approval_blocked'])->toBeNull()
        ->and($boxRow($this->user)['compliance_ok']['at'])->not->toBeNull()
        ->and($boxRow($people['compliance'])['can_compliance_ok'])->toBeFalse()
        ->and($lastNotice($people['approver']))->toHaveCount(1)
        ->and(fn () => $complianceOk->action($artwork->fresh(), $people['compliance']))->toThrow(ValidationException::class, 'This version already has the Compliance OK');

    $review->action($artwork->fresh(), $this->user, ['operation' => 'approve']);
    expect($artwork->fresh()->status)->toBe(\App\Enums\Goods\ProductDevelopment\ProductDevelopmentArtworkStatusEnum::APPROVED)
        ->and($artwork->fresh()->reviewed_by_id)->toBe($this->user->id);

    $artwork = uploadArtwork($box, $people['approver'], $item->id, 'New colours', false);
    expect($artwork->version)->toBe(2)
        ->and($artwork->compliance_ok_at)->toBeNull()
        ->and($artwork->compliance_ok_by_id)->toBeNull();

    $complianceOk->action($artwork->fresh(), $people['compliance']);
    expect(fn () => $review->action($artwork->fresh(), $people['approver'], ['operation' => 'approve']))
        ->toThrow(ValidationException::class, 'You uploaded this version, so someone else has to approve it');

    $artwork = uploadArtwork($box, $people['compliance'], $item->id, 'Warning text moved', false);
    expect($boxRow($people['compliance'])['compliance_ok_blocked'])->toBe('You uploaded this version, so someone else has to give the Compliance OK')
        ->and(fn () => $complianceOk->action($artwork->fresh(), $people['compliance']))
        ->toThrow(ValidationException::class, 'You uploaded this version, so someone else has to give the Compliance OK');
});

test('artwork is uploaded per SKU in each section, sent back with a required comment, and the stage passes once every SKU in every section is approved', function () {
    [$productDevelopment, $people] = developmentWithDesignTeam($this, 2);
    [$first, $second]              = $productDevelopment->items()->orderBy('id')->get()->all();
    $box                           = $productDevelopment->designSections()->where('name', 'Box')->firstOrFail();

    $artwork = uploadArtwork($box, $people['designer'], $first->id);
    expect($artwork->status)->toBe(\App\Enums\Goods\ProductDevelopment\ProductDevelopmentArtworkStatusEnum::IN_REVIEW)
        ->and($artwork->version)->toBe(1)
        ->and(fn () => \App\Actions\Goods\ProductDevelopment\Design\UploadProductDevelopmentArtwork::make()->action($box, $people['designer'], ['product_development_item_id' => $first->id, 'file' => UploadedFile::fake()->image('artwork.jpg')]))->toThrow(ValidationException::class);

    $review = \App\Actions\Goods\ProductDevelopment\Design\ReviewProductDevelopmentArtwork::make();
    expect(fn () => $review->action($artwork->fresh(), $people['buyer'], ['operation' => 'request_changes']))->toThrow(ValidationException::class);
    $review->action($artwork->fresh(), $people['buyer'], ['operation' => 'request_changes', 'comment' => 'Please adjust the logo size']);
    expect($artwork->fresh()->status)->toBe(\App\Enums\Goods\ProductDevelopment\ProductDevelopmentArtworkStatusEnum::CHANGES_REQUIRED)
        ->and($artwork->fresh()->reviewed_by_id)->toBe($people['buyer']->id);

    $artwork = uploadArtwork($box, $people['designer'], $first->id, 'Logo smaller');
    expect($artwork->version)->toBe(2)
        ->and($artwork->status)->toBe(\App\Enums\Goods\ProductDevelopment\ProductDevelopmentArtworkStatusEnum::IN_REVIEW)
        ->and($artwork->update_note)->toBe('Logo smaller')
        ->and($artwork->review_comment)->toBeNull()
        ->and($box->artworks()->count())->toBe(1);

    $review->action($artwork->fresh(), $people['buyer'], ['operation' => 'approve']);
    expect($artwork->fresh()->status)->toBe(\App\Enums\Goods\ProductDevelopment\ProductDevelopmentArtworkStatusEnum::APPROVED);

    $label        = $productDevelopment->designSections()->where('name', 'Label')->firstOrFail();
    $labelArtwork = uploadArtwork($label, $people['designer'], $first->id);
    expect($label->needs_compliance_text)->toBeTrue()
        ->and(fn () => $review->action($labelArtwork->fresh(), $people['buyer'], ['operation' => 'approve']))->toThrow(ValidationException::class);

    approveDesign($productDevelopment, 'concept', $people);
    $productDevelopment->updateQuietly(['current_position' => ProductDevelopmentStageEnum::ARTWORK->position()]);
    expect(GetProductDevelopmentStageGate::run($productDevelopment->fresh())['can_move'])->toBeFalse();

    $productDevelopment->checklistItems()->where('role', ProductDevelopmentMemberRoleEnum::COMPLIANCE->value)->update(['state' => ProductDevelopmentChecklistItemStateEnum::NOT_APPLICABLE->value, 'na_reason' => 'Not needed for this test']);
    $review->action($labelArtwork->fresh(), $people['buyer'], ['operation' => 'approve']);
    expect($labelArtwork->fresh()->status)->toBe(\App\Enums\Goods\ProductDevelopment\ProductDevelopmentArtworkStatusEnum::APPROVED);

    foreach ($productDevelopment->designSections as $section) {
        foreach ([$first, $second] as $item) {
            $existing = $section->artworks()->where('product_development_item_id', $item->id)->first();
            if ($existing?->status === \App\Enums\Goods\ProductDevelopment\ProductDevelopmentArtworkStatusEnum::APPROVED) {
                continue;
            }
            $review->action(uploadArtwork($section, $people['designer'], $item->id), $people['buyer'], ['operation' => 'approve']);
        }
    }

    $productDevelopment = $productDevelopment->fresh();
    completeChecklist($productDevelopment);
    $artworkTask        = fn () => developmentTasks($productDevelopment)->first(fn ($task) => ($task->data['product_development_event'] ?? null) === CreateProductDevelopmentTask::DESIGN_ARTWORK);
    expect(GetProductDevelopmentStageGate::run($productDevelopment)['can_move'])->toBeTrue()
        ->and($artworkTask()->status)->toBe(\App\Enums\Tasks\StaffTaskStatusEnum::DONE);

    $replaced = uploadArtwork($box, $people['designer'], $second->id, 'Corrected barcode');
    expect($replaced->status)->toBe(\App\Enums\Goods\ProductDevelopment\ProductDevelopmentArtworkStatusEnum::IN_REVIEW)
        ->and(GetProductDevelopmentStageGate::run($productDevelopment->fresh())['can_move'])->toBeFalse()
        ->and($artworkTask()->status)->toBe(\App\Enums\Tasks\StaffTaskStatusEnum::IN_PROGRESS);

    $tag = \App\Actions\Goods\ProductDevelopment\Design\StoreProductDevelopmentDesignSection::make()->action($productDevelopment, ['name' => 'Tag', 'packaging_supplier' => 'Creative Tags Ltd']);
    expect(fn () => \App\Actions\Goods\ProductDevelopment\Design\StoreProductDevelopmentDesignSection::make()->action($productDevelopment, ['name' => 'tag']))->toThrow(ValidationException::class)
        ->and(fn () => \App\Actions\Goods\ProductDevelopment\Design\DeleteProductDevelopmentDesignSection::make()->action($box->fresh(), $people['designer']))->toThrow(ValidationException::class);
    \App\Actions\Goods\ProductDevelopment\Design\UpdateProductDevelopmentDesignSection::make()->action($tag, ['name' => 'Hang tag', 'description' => 'Hanging tag design.']);
    expect($tag->fresh()->name)->toBe('Hang tag');

    actingAs($people['approver']);
    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'design']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('design.sections', 3)
            ->where('design.sections.0.name', 'Box')
            ->where('design.sections.0.progress', ['done' => 1, 'total' => 2])
            ->where('design.sections.0.files', 2)
            ->where('design.sections.0.rows.1.status.value', 'in_review')
            ->where('design.sections.0.rows.1.artwork.version', 2)
            ->where('design.sections.0.rows.1.artwork.update_note', 'Corrected barcode')
            ->where('design.sections.0.rows.1.artwork.can_review', true)
            ->where('design.sections.2.packaging_supplier', 'Creative Tags Ltd')
            ->where('design.sections.2.rows.0.status.value', 'not_submitted')
            ->where('design.sections.2.can_delete', false));

    actingAs($people['buyer']);
    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'design']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('design.sections.0.rows.1.artwork.can_review', false));
    actingAs($people['approver']);

    $zip = get(route('grp.product_developments.design_section.zip', ['productDevelopment' => $productDevelopment->slug, 'section' => $box->id]))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/zip');
    $zipPath = tempnam(sys_get_temp_dir(), 'pd-zip-test');
    file_put_contents($zipPath, $zip->getContent());
    $archive = new ZipArchive();
    $archive->open($zipPath);
    $names = collect(range(0, $archive->numFiles - 1))->map(fn (int $index) => $archive->getNameIndex($index))->sort()->values()->all();
    $archive->close();
    unlink($zipPath);
    expect($names)->toBe([$first->tradeUnit->code.'_Box_V2.pdf', $second->tradeUnit->code.'_Box_V2.pdf']);

    actingAs($people['designer']);
    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'design']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('design.can_manage', true)
            ->where('design.sections.0.can_delete', false)
            ->where('design.sections.2.can_delete', true));
    delete(route('grp.models.product_development.design_section.delete', ['productDevelopmentDesignSection' => $tag->id]))->assertRedirect();
    expect($productDevelopment->designSections()->count())->toBe(2);

    actingAs(newGuestUser($this));
    get(route('grp.product_developments.design_section.zip', ['productDevelopment' => $productDevelopment->slug, 'section' => $box->id]))->assertForbidden();
});

test('final approval needs the buyer and compliance to sign off, which locks the artwork', function () {
    [$productDevelopment, $people] = developmentWithDesignTeam($this, 1);
    $productDevelopment->updateQuietly(['current_position' => ProductDevelopmentStageEnum::FINAL_APPROVAL->position()]);
    CreateProductDevelopmentTask::make()->ensureForDevelopment($productDevelopment->fresh(), $this->user);
    $productDevelopment = $productDevelopment->fresh();

    $signOffTask = fn (string $key) => developmentTasks($productDevelopment)->first(fn ($task) => ($task->data['product_development_event'] ?? null) === $key);
    expect($signOffTask(CreateProductDevelopmentTask::SIGN_OFF_BUYER)->assignee_id)->toBe($people['buyer']->id)
        ->and($signOffTask(CreateProductDevelopmentTask::SIGN_OFF_COMPLIANCE)->assignee_id)->toBe($people['compliance']->id)
        ->and(GetProductDevelopmentStageGate::run($productDevelopment)['can_move'])->toBeFalse();

    expect(fn () => \App\Actions\Goods\ProductDevelopment\SignOffProductDevelopment::make()->action($productDevelopment, $people['designer'], ['role' => 'buyer', 'operation' => 'sign']))->toThrow(ValidationException::class);

    \App\Actions\Goods\ProductDevelopment\SignOffProductDevelopment::make()->action($productDevelopment, $people['buyer'], ['role' => 'buyer', 'operation' => 'sign']);
    expect(GetProductDevelopmentStageGate::run($productDevelopment->fresh())['reason'])->toContain('Compliance')
        ->and($signOffTask(CreateProductDevelopmentTask::SIGN_OFF_BUYER)->status)->toBe(\App\Enums\Tasks\StaffTaskStatusEnum::DONE);

    \App\Actions\Goods\ProductDevelopment\SignOffProductDevelopment::make()->action($productDevelopment->fresh(), $people['compliance'], ['role' => 'compliance', 'operation' => 'sign']);
    $productDevelopment = $productDevelopment->fresh();
    expect($productDevelopment->data['artwork_locked_at'])->not->toBeNull()
        ->and((string) GetProductDevelopmentStageGate::run($productDevelopment)['reason'])->not->toContain('sign-off')
        ->and(fn () => StoreProductDevelopmentDesignVersion::make()->action($productDevelopment, $people['designer'], ['round' => 'concept']))->toThrow(ValidationException::class)
        ->and(fn () => uploadArtwork($productDevelopment->designSections()->firstOrFail(), $people['designer'], $productDevelopment->items->first()->id))->toThrow(ValidationException::class);

    \App\Actions\Goods\ProductDevelopment\SignOffProductDevelopment::make()->action($productDevelopment, $people['compliance'], ['role' => 'compliance', 'operation' => 'withdraw']);
    expect($productDevelopment->fresh()->data['artwork_locked_at'])->toBeNull()
        ->and($signOffTask(CreateProductDevelopmentTask::SIGN_OFF_COMPLIANCE)->status)->toBe(\App\Enums\Tasks\StaffTaskStatusEnum::IN_PROGRESS);
});

test('compliance confirms pictograms and label marks, and links ingredients, straight on the trade unit', function () {
    [$productDevelopment, $people] = developmentWithDesignTeam($this, 1);
    $item                          = $productDevelopment->items->first();
    $checklistItem                 = fn (string $key) => $productDevelopment->checklistItems()->where('product_development_item_id', $item->id)->where('key', $key)->first();

    expect($checklistItem('trade_unit.pictograms')->state)->toBe(ProductDevelopmentChecklistItemStateEnum::MISSING);

    UpdateProductDevelopmentChecklistItem::make()->action($checklistItem('trade_unit.pictograms'), $people['compliance'], ['operation' => 'save', 'value' => ['pictogram_flammable' => true, 'pictogram_toxic' => false]]);
    expect($item->tradeUnit->fresh()->pictogram_flammable)->toBeTrue()
        ->and($checklistItem('trade_unit.pictograms')->state)->toBe(ProductDevelopmentChecklistItemStateEnum::COMPLETE);

    UpdateProductDevelopmentChecklistItem::make()->action($checklistItem('trade_unit.label_info'), $people['compliance'], ['operation' => 'save', 'value' => ['markets' => ['uk'], 'ce_marking' => true, 'best_before' => null, 'label_info_approved' => true]]);
    $labelInfo = $item->tradeUnit->fresh()->label_info;
    expect($labelInfo['markets'])->toBe(['uk'])
        ->and($labelInfo['ce_marking'])->toBeTrue()
        ->and($labelInfo['label_info_approved'] ?? false)->toBeFalse()
        ->and($checklistItem('trade_unit.label_info')->state)->toBe(ProductDevelopmentChecklistItemStateEnum::COMPLETE);

    $ingredient = \App\Actions\Goods\Ingredient\StoreIngredient::make()->action($this->group, \App\Models\Goods\Ingredient::factory()->definition());
    UpdateProductDevelopmentChecklistItem::make()->action($checklistItem('trade_unit.ingredients'), $people['compliance'], ['operation' => 'save', 'value' => [$ingredient->slug]]);
    expect($item->tradeUnit->ingredients()->pluck('slug')->all())->toBe([$ingredient->slug])
        ->and($checklistItem('trade_unit.ingredients')->state)->toBe(ProductDevelopmentChecklistItemStateEnum::COMPLETE);

    ProductDevelopmentHydrateChecklist::run($productDevelopment->fresh());
    expect($checklistItem('trade_unit.pictograms')->state)->toBe(ProductDevelopmentChecklistItemStateEnum::COMPLETE);
});

test('send reminders tells each role what is waiting on it, and only the owner or purchasing can send them', function () {
    [$productDevelopment, $people] = developmentWithDesignTeam($this, 1);
    $productDevelopment->update(['current_position' => ProductDevelopmentStageEnum::specsPosition()]);

    $reminded = \App\Actions\Goods\ProductDevelopment\RemindProductDevelopmentMembers::make()->action($productDevelopment, $this->user);
    $agentRows = \App\Actions\Goods\ProductDevelopment\RemindProductDevelopmentMembers::remindable($productDevelopment->fresh())[ProductDevelopmentMemberRoleEnum::AGENT->value];
    expect(\App\Actions\Goods\ProductDevelopment\RemindProductDevelopmentMembers::openAt($agentRows[0]))
        ->toContain('tab=products')
        ->toContain('focus=pd-check-'.$agentRows[0]['items'][0]);
    expect($reminded)->toContain('Agent')
        ->and($productDevelopment->fresh()->data['reminders_sent']['roles'])->toContain('Agent')
        ->and(collect(GetProductDevelopmentActivity::run($productDevelopment->fresh()))->pluck('sentence')->first())->toContain('Sent reminders to');

    actingAs($people['agent']);
    post(route('grp.models.product_development.remind', ['productDevelopment' => $productDevelopment->id]))->assertForbidden();
});

test('waiting on me lists what the person has to do across developments, and the dashboard widget only shows for members', function () {
    [$productDevelopment, $people] = developmentWithDesignTeam($this, 1);
    $waitingOn                     = new \App\Actions\Goods\ProductDevelopment\ProductDevelopmentWaitingOn();

    $agentRows = collect($waitingOn->forUser($people['agent']))->where('development.code', $productDevelopment->code);
    expect($agentRows)->not->toBeEmpty()
        ->and($agentRows->pluck('kind')->unique()->all())->toBe(['checklist'])
        ->and(\App\Actions\Goods\ProductDevelopment\ProductDevelopmentWaitingOn::dashboardWidget($people['agent']))->toBeInstanceOf(\Inertia\DeferProp::class)
        ->and(\App\Actions\Goods\ProductDevelopment\ProductDevelopmentWaitingOn::dashboardWidget(newGuestUser($this)))->toBeNull();

    actingAs($people['agent']);
    get(route('grp.product_developments.waiting_on_me'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Goods/ProductDevelopmentsWaitingOnMe')
            ->where('rows', fn ($rows) => collect($rows)->contains(fn ($row) => $row['development']['code'] === $productDevelopment->code
                && $row['kind'] === 'checklist'
                && count($row['fields']) > 0
                && $row['fields'][0]['can_edit'] === true)));
});

test('an artwork built in Aiku shows the SKU pack text from compliance and its three barcodes, saves its layout and is sent for review, and once in review a PDF can replace it and the other way round', function () {
    [$productDevelopment, $people] = developmentWithDesignTeam($this, 1);
    $item                          = $productDevelopment->items->first();
    $label                         = $productDevelopment->designSections()->where('name', 'Label')->firstOrFail();
    approveDesign($productDevelopment, 'concept', $people);
    \App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($item->tradeUnit, ['gpsr_warnings' => 'Keep away from flames', 'pictogram_flammable' => true]);

    $artwork = \App\Actions\Goods\ProductDevelopment\Design\StartProductDevelopmentArtworkInAiku::make()->action($label, $people['designer'], ['product_development_item_id' => $item->id]);
    expect($artwork->source)->toBe('aiku')
        ->and($artwork->layout['kind'])->toBe('sheet')
        ->and($artwork->layout['width'])->toBeNull()
        ->and(fn () => \App\Actions\Goods\ProductDevelopment\Design\SubmitProductDevelopmentArtwork::make()->action($artwork, $people['designer'], []))->toThrow(ValidationException::class)
        ->and(fn () => uploadArtwork($label, $people['designer'], $item->id))->toThrow(ValidationException::class);

    $box = $productDevelopment->designSections()->where('name', 'Box')->firstOrFail();
    \App\Actions\Goods\ProductDevelopment\Design\ReviewProductDevelopmentArtwork::make()->action(uploadArtwork($box, $people['designer'], $item->id)->fresh(), $people['buyer'], ['operation' => 'approve']);
    expect(fn () => \App\Actions\Goods\ProductDevelopment\Design\StartProductDevelopmentArtworkInAiku::make()->action($box, $people['designer'], ['product_development_item_id' => $item->id]))->toThrow(ValidationException::class);

    actingAs($people['designer']);
    get(route('grp.product_developments.artwork', ['productDevelopment' => $productDevelopment->slug, 'artwork' => $artwork->id]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Goods/ProductDevelopmentArtwork')
            ->where('artwork.can_edit', true)
            ->where('labelContent.sku.code', $item->tradeUnit->code)
            ->has('labelContent.barcodes', 3)
            ->has('labelContent.pictograms', 1)
            ->where('labelContent.values.text.warnings', 'Keep away from flames')
            ->where('labelContent.values.pictograms.pictogram_flammable', true)
            ->has('dataSources.barcodes', 3));

    $layout = [...$artwork->layout, 'width' => 100, 'height' => 40];
    $layout['faces']['sheet']['elements'] = [
        ['id' => 'w', 'type' => 'data', 'source' => 'warnings', 'x' => 2, 'y' => 2, 'w' => 60, 'h' => 10],
        ['id' => 'p', 'type' => 'pictogram', 'source' => 'pictogram_flammable', 'x' => 70, 'y' => 2, 'w' => 10, 'h' => 10],
        ['id' => 'b', 'type' => 'barcode', 'source' => 'unit', 'x' => 60, 'y' => 20, 'w' => 37, 'h' => 18, 'group_id' => 'g1', 'locked' => true],
        ['id' => 's', 'type' => 'shape', 'shape' => 'rounded', 'x' => 1, 'y' => 1, 'w' => 20, 'h' => 10, 'fill' => 'linear:45:#ff0000:#0000ff', 'stroke' => '#111827', 'stroke_px' => 2, 'radius' => 3],
    ];
    $layout['faces']['sheet']['background']['color'] = 'radial:#ffffff:#cccccc';
    $layout['faces']['sheet']['groups']                = ['g1' => 'Barcode block', 'gone' => 'No members'];
    patch(route('grp.models.product_development.artwork.layout', ['productDevelopmentArtwork' => $artwork->id]), ['layout' => $layout])->assertOk();

    $saved = collect($artwork->fresh()->layout['faces']['sheet']['elements']);
    expect($artwork->fresh()->layout['faces']['sheet']['groups'])->toBe(['g1' => 'Barcode block'])
        ->and($saved->pluck('source')->filter()->values()->all())->toBe(['warnings', 'pictogram_flammable', 'unit'])
        ->and($saved->firstWhere('id', 's')['fill'])->toBe('linear:45:#ff0000:#0000ff')
        ->and($artwork->fresh()->layout['faces']['sheet']['background']['color'])->toBe('radial:#ffffff:#cccccc')
        ->and($saved->firstWhere('id', 'b')['locked'])->toBeTrue();

    \App\Actions\Goods\ProductDevelopment\Design\SubmitProductDevelopmentArtwork::make()->action($artwork->fresh(), $people['designer'], ['update_note' => 'First layout']);
    expect($artwork->fresh()->status)->toBe(\App\Enums\Goods\ProductDevelopment\ProductDevelopmentArtworkStatusEnum::IN_REVIEW)
        ->and($artwork->fresh()->version)->toBe(1)
        ->and(fn () => \App\Actions\Goods\ProductDevelopment\Design\UpdateProductDevelopmentArtworkLayout::make()->action($artwork->fresh(), ['layout' => $layout]))->toThrow(ValidationException::class);

    $reopened = \App\Actions\Goods\ProductDevelopment\Design\StartProductDevelopmentArtworkInAiku::make()->action($label, $people['designer'], ['product_development_item_id' => $item->id]);
    expect($reopened->id)->toBe($artwork->id)
        ->and($reopened->status)->toBe(\App\Enums\Goods\ProductDevelopment\ProductDevelopmentArtworkStatusEnum::NOT_SUBMITTED)
        ->and($reopened->layout['width'])->toEqual(100);

    \App\Actions\Goods\ProductDevelopment\Design\SubmitProductDevelopmentArtwork::make()->action($reopened->fresh(), $people['designer'], []);
    $asPdf = uploadArtwork($label, $people['designer'], $item->id, 'Redone in Illustrator');
    expect($asPdf->id)->toBe($artwork->id)
        ->and($asPdf->source)->toBe('upload')
        ->and($asPdf->version)->toBe(3);

    uploadArtwork($box, $people['designer'], $item->id, 'New barcode');
    $inAiku = \App\Actions\Goods\ProductDevelopment\Design\StartProductDevelopmentArtworkInAiku::make()->action($box, $people['designer'], ['product_development_item_id' => $item->id]);
    expect($inAiku->source)->toBe('aiku')
        ->and($inAiku->status)->toBe(\App\Enums\Goods\ProductDevelopment\ProductDevelopmentArtworkStatusEnum::NOT_SUBMITTED)
        ->and($inAiku->layout['kind'])->toBe('box');
});

test('the agent completes factory photos angle by angle, and a new photo for an angle keeps the old one as an earlier version', function () {
    [$productDevelopment, $people] = developmentWithDesignTeam($this, 1);
    $item                          = $productDevelopment->items->first();
    $photos                        = $productDevelopment->checklistItems()->where('product_development_item_id', $item->id)->where('key', 'factory_photos')->first();
    $upload                        = \App\Actions\Goods\ProductDevelopment\UploadProductDevelopmentFactoryPhoto::make();

    expect($photos)->not->toBeNull()
        ->and(fn () => UpdateProductDevelopmentChecklistItem::make()->action($photos, $people['agent'], ['operation' => 'save', 'value' => 'done']))->toThrow(ValidationException::class);

    foreach (array_slice(\App\Actions\Goods\ProductDevelopment\UploadProductDevelopmentFactoryPhoto::ANGLES, 0, 5) as $angle) {
        $upload->action($photos->fresh(), $people['agent'], ['angle' => $angle, 'photo' => UploadedFile::fake()->image($angle.'.jpg')]);
    }
    expect($photos->fresh()->state)->toBe(ProductDevelopmentChecklistItemStateEnum::MISSING);

    $upload->action($photos->fresh(), $people['agent'], ['angle' => 'top', 'photo' => UploadedFile::fake()->image('top.jpg')]);
    expect($photos->fresh()->state)->toBe(ProductDevelopmentChecklistItemStateEnum::COMPLETE)
        ->and($photos->fresh()->completed_by_id)->toBe($people['agent']->id);

    $firstFront = $photos->fresh()->value['angles']['front'];
    $upload->action($photos->fresh(), $people['agent'], ['angle' => 'front', 'photo' => UploadedFile::fake()->image('front-2.jpg')]);
    expect($photos->fresh()->value['angles']['front'])->not->toBe($firstFront)
        ->and($productDevelopment->files()->find($firstFront)->superseded_at)->not->toBeNull()
        ->and($productDevelopment->files()->where('checklist_item_id', $photos->id)->whereNull('superseded_at')->count())->toBe(6);

    $editor = \App\Actions\Goods\ProductDevelopment\UI\GetProductDevelopmentChecklistEditor::run($productDevelopment->fresh(), $this->user, true);
    $front  = collect(collect(collect($editor['skus'])->firstWhere('id', $item->id)['rows'])->firstWhere('id', $photos->id)['value']['angles'])->firstWhere('key', 'front');
    expect($front['name'])->toBe('front.jpg')
        ->and($front['mime'])->toBe('image/jpeg')
        ->and($front['url'])->not->toBeNull();
});

test('concept is uploaded and marked up with pins and freehand lines, and a development without design sections passes the artwork stage as skipped', function () {
    [$productDevelopment, $people] = developmentWithDesignTeam($this, 1);

    $concept = StoreProductDevelopmentDesignVersion::make()->action($productDevelopment, $people['designer'], ['round' => 'concept']);
    expect($concept->data['source'])->toBe('upload')
        ->and(fn () => SubmitProductDevelopmentDesignVersion::make()->action($concept, $people['designer']))->toThrow(ValidationException::class);

    \App\Actions\Goods\ProductDevelopment\Design\UploadProductDevelopmentDesignArtwork::make()->action($concept, $people['designer'], ['file' => UploadedFile::fake()->create('concept.pdf', 200, 'application/pdf')]);
    expect($concept->fresh()->data['upload']['kind'])->toBe('pdf');
    SubmitProductDevelopmentDesignVersion::make()->action($concept->fresh(), $people['designer']);

    $reviewNotice = fn (\App\Models\SysAdmin\User $user) => $user->notifications()->get()->pluck('data.body')->first(fn ($body) => str_starts_with((string) $body, 'Open the design'));
    expect($reviewNotice($people['approver']))->toBe('Open the design to pin comments, tick the checks and approve or request changes.')
        ->and($reviewNotice($this->user))->toBe('Open the design to pin comments, tick the checks and approve or request changes.')
        ->and($reviewNotice($people['agent']))->toBe('Open the design to pin comments and confirm the factory print limits. The owner or an approver approves it.')
        ->and($reviewNotice($people['compliance']))->toBe('Open the design to look it over and pin comments. The owner or an approver approves it.')
        ->and($reviewNotice($people['designer']))->toBeNull();

    $pin    = StoreProductDevelopmentComment::make()->action($productDevelopment, $people['buyer'], ['body' => 'Logo bigger', 'design_round_id' => $concept->id, 'pin' => ['x' => 0.3, 'y' => 0.2, 'page' => 2]]);
    $stroke = StoreProductDevelopmentComment::make()->action($productDevelopment, $people['buyer'], ['body' => 'This whole area', 'design_round_id' => $concept->id, 'stroke' => ['page' => 1, 'points' => [[0.1, 0.1], [0.2, 0.15], [0.3, 0.1]]]]);
    expect(commentNotices($people['designer'], $productDevelopment, 'commented on'))->toHaveCount(2)
        ->and(commentNotices($people['designer'], $productDevelopment, 'commented on')->pluck('route')->contains(fn ($route) => str_contains($route, 'version='.$concept->version.'&comment='.$pin->id)))->toBeTrue()
        ->and(commentNotices($people['approver'], $productDevelopment, 'commented on'))->toBeEmpty();
    expect($pin->data['pin']['page'])->toBe(2)
        ->and($stroke->data['stroke']['number'])->toBe(2)
        ->and($stroke->data['stroke']['points'])->toHaveCount(3);

    foreach (['print_limits' => 'agent', 'matches_brief' => 'approver', 'compliance_space' => 'approver'] as $check => $person) {
        ReviewProductDevelopmentDesignVersion::make()->action($concept->fresh(), $people[$person], ['operation' => 'check', 'check' => $check]);
    }
    ReviewProductDevelopmentDesignVersion::make()->action($concept->fresh(), $people['approver'], ['operation' => 'approve']);

    foreach ($productDevelopment->designSections as $section) {
        \App\Actions\Goods\ProductDevelopment\Design\DeleteProductDevelopmentDesignSection::make()->action($section, $people['designer']);
    }
    $productDevelopment = $productDevelopment->fresh();
    $productDevelopment->updateQuietly(['current_position' => ProductDevelopmentStageEnum::ARTWORK->position()]);
    $productDevelopment->stages()->where('stage', 'artwork')->update(['state' => ProductDevelopmentStageStateEnum::IN_PROGRESS->value]);
    completeChecklist($productDevelopment);

    expect(GetProductDevelopmentStageGate::run($productDevelopment->fresh())['can_move'])->toBeTrue();
    MoveProductDevelopmentToNextStage::make()->action($productDevelopment->fresh(), $this->user);
    expect($productDevelopment->stages()->where('stage', 'artwork')->first()->state)->toBe(ProductDevelopmentStageStateEnum::SKIPPED)
        ->and($productDevelopment->fresh()->current_position)->toBe(ProductDevelopmentStageEnum::FINAL_APPROVAL->position());
});

function purchaseOrderFor(object $test, \App\Models\SupplyChain\Supplier $supplier, ?\App\Models\SupplyChain\HistoricSupplierProduct $orderedProduct = null): \App\Models\Procurement\PurchaseOrder
{
    $organisation = createOrganisation();
    $orgSupplier  = \App\Models\Procurement\OrgSupplier::where('organisation_id', $organisation->id)->where('supplier_id', $supplier->id)->first()
        ?? \App\Actions\Procurement\OrgSupplier\StoreOrgSupplier::make()->action($organisation, $supplier);

    $purchaseOrder = \App\Actions\Procurement\PurchaseOrder\StorePurchaseOrder::make()->action(
        $orgSupplier,
        [...\App\Models\Procurement\PurchaseOrder::factory()->definition(), 'reference' => 'PD-PO-'.Str::upper(Str::random(6))],
        strict: false
    );

    if ($orderedProduct) {
        $stock    = \App\Actions\Goods\Stock\StoreStock::make()->action($test->group, [...\App\Models\Goods\Stock::factory()->definition(), 'state' => \App\Enums\Goods\Stock\StockStateEnum::ACTIVE]);
        $orgStock = \App\Actions\Inventory\OrgStock\StoreOrgStock::make()->action($organisation, $stock);
        \App\Actions\Procurement\PurchaseOrderTransaction\StorePurchaseOrderTransaction::make()->action($purchaseOrder, $orderedProduct, $orgStock, \App\Models\Procurement\PurchaseOrderTransaction::factory()->definition());
    }

    return $purchaseOrder->fresh();
}

test('a trade unit and its family show their developments in a Development tab, only to people who may see them', function () {
    $productDevelopment = storeDevelopmentWithNewSkus($this, 1);
    $tradeUnit          = $productDevelopment->items->first()->tradeUnit;
    $family             = \App\Actions\Goods\TradeUnitFamily\StoreTradeUnitFamily::make()->action($this->group, ['code' => 'TUF-'.Str::upper(Str::random(5)), 'name' => 'Candles family']);
    $tradeUnit->update(['trade_unit_family_id' => $family->id]);

    get(route('grp.trade_units.units.show', [$tradeUnit->slug, 'tab' => 'product_developments']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Goods/TradeUnit')
            ->where('tabs.navigation.product_developments.number', 1)
            ->where('product_developments.rows.0.code', $productDevelopment->code)
            ->where('product_developments.rows.0.route.parameters.productDevelopment', $productDevelopment->slug));

    get(route('grp.trade_units.families.show', [$family->slug, 'tab' => 'product_developments']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Goods/TradeUnitFamily')
            ->where('product_developments.rows', fn ($rows) => collect($rows)->pluck('code')->contains($productDevelopment->code)));

    $outsider = newGuestUser($this);
    expect(\App\Actions\Goods\ProductDevelopment\UI\GetRelatedProductDevelopments::make()->forTradeUnit($tradeUnit, $outsider))->toBe([])
        ->and(\App\Actions\Goods\ProductDevelopment\UI\GetRelatedProductDevelopments::make()->forTradeUnitFamily($family, $outsider))->toBe([]);
});

test('the supplier and agent pages list only the open developments the viewer may see', function () {
    $open      = developmentWithSupplier($this);
    $supplier  = $open->supplier;
    $cancelled = StoreProductDevelopment::make()->action($this->group, $this->user, [
        'name'        => 'Cancelled '.Str::upper(Str::random(5)),
        'type'        => 'new',
        'supplier_id' => $supplier->id,
        'items'       => [['code' => 'CX-'.Str::upper(Str::random(5)), 'name' => 'Cancelled SKU']],
    ]);
    $cancelled->update(['status' => ProductDevelopmentStatusEnum::CANCELLED]);

    get(route('grp.supply-chain.suppliers.show', [$supplier->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('SupplyChain/Supplier')
            ->where('productDevelopments.rows', fn ($rows) => collect($rows)->pluck('code')->all() === [$open->code]));

    get(route('grp.supply-chain.agents.show', [$supplier->agent->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('SupplyChain/Agent')
            ->where('productDevelopments.rows', fn ($rows) => collect($rows)->pluck('code')->all() === [$open->code]));

    $outsider = newGuestUser($this);
    expect(\App\Actions\Goods\ProductDevelopment\UI\GetRelatedProductDevelopments::make()->forSupplier($supplier, $outsider))->toBe([])
        ->and(\App\Actions\Goods\ProductDevelopment\UI\GetRelatedProductDevelopments::make()->forAgent($supplier->agent, $outsider))->toBe([]);
});

test('a purchase order ordering a development\'s SKU links on its own, and others are linked and unlinked by hand', function () {
    $productDevelopment = developmentWithSupplier($this);
    $item               = $productDevelopment->items->first();
    LinkProductDevelopmentSupplierProduct::make()->action($item, $this->user, ['code' => 'SP-'.Str::upper(Str::random(6)), 'cost' => 1.25, 'units_per_pack' => 1, 'units_per_carton' => 12]);
    $supplierProduct = $item->fresh()->supplierProduct;

    $ordering = purchaseOrderFor($this, $productDevelopment->supplier, $supplierProduct->historicSupplierProduct);
    $other    = purchaseOrderFor($this, $productDevelopment->supplier);
    $links    = fn () => collect(\App\Actions\Goods\ProductDevelopment\ProductDevelopmentPurchaseOrders::rows($productDevelopment->fresh()))->pluck('linked', 'reference')->all();

    expect($links())->toBe([$ordering->reference => 'auto']);

    \App\Actions\Goods\ProductDevelopment\LinkProductDevelopmentPurchaseOrder::make()->action($productDevelopment, $this->user, ['purchase_order_ids' => [$other->id], 'operation' => 'link']);
    expect($links())->toEqualCanonicalizing([$ordering->reference => 'auto', $other->reference => 'manual'])
        ->and(collect(GetProductDevelopmentActivity::make()->handle($productDevelopment->fresh()))->pluck('sentence')->implode(' '))->toContain($other->reference);

    get(route('grp.product_developments.show', [$productDevelopment->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('header.number_purchase_orders', 2)
            ->where('header.purchase_orders.link.route.name', 'grp.models.product_development.purchase_order'));

    get(route('grp.org.procurement.purchase_orders.show', [$other->organisation->slug, $other->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Procurement/PurchaseOrder')
            ->where('productDevelopments.0.code', $productDevelopment->code)
            ->where('productDevelopments.0.linked', 'manual'));
    expect(collect(\App\Actions\Goods\ProductDevelopment\UI\GetRelatedProductDevelopments::make()->forPurchaseOrder($ordering, $this->user))->pluck('linked')->all())->toBe(['auto'])
        ->and(\App\Actions\Goods\ProductDevelopment\UI\GetRelatedProductDevelopments::make()->forPurchaseOrder($ordering, newGuestUser($this)))->toBe([]);

    patch(route('grp.models.product_development.purchase_order', [$productDevelopment->id]), ['purchase_order_ids' => [$other->id], 'operation' => 'unlink'])->assertRedirect();
    expect($links())->toBe([$ordering->reference => 'auto']);

    $otherSupplier = \App\Actions\SupplyChain\Supplier\StoreSupplier::make()->action($productDevelopment->agent, \App\Models\SupplyChain\Supplier::factory()->definition());
    $foreign       = purchaseOrderFor($this, $otherSupplier);
    expect(fn () => \App\Actions\Goods\ProductDevelopment\LinkProductDevelopmentPurchaseOrder::make()->action($productDevelopment, $this->user, ['purchase_order_ids' => [$foreign->id], 'operation' => 'link']))
        ->toThrow(ValidationException::class);
});

test('a purchase order is raised from the development for an organisation buying from its supplier, and opens linked to it', function () {
    $productDevelopment = developmentWithSupplier($this);
    $open               = purchaseOrderFor($this, $productDevelopment->supplier);
    LinkProductDevelopmentSupplierProduct::make()->action($productDevelopment->items->first(), $this->user, ['code' => 'SP-'.Str::upper(Str::random(6)), 'cost' => 1.25, 'units_per_pack' => 1, 'units_per_carton' => 12]);
    $orgSupplier = \App\Models\Procurement\OrgSupplier::where('supplier_id', $productDevelopment->supplier_id)->where('organisation_id', $open->organisation_id)->first();
    $store       = fn () => post(route('grp.models.product_development.purchase_order.store', [$productDevelopment->id]), ['org_supplier_ids' => [$orgSupplier->id]]);

    $store()->assertSessionHasErrors(['org_supplier_ids' => __('Ordering opens once the final approval is done')]);
    get(route('grp.product_developments.show', [$productDevelopment->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('header.purchase_orders.link.create.options', [])
            ->where('header.purchase_orders.link.create.empty', __('Ordering opens once the final approval is done')));
    $productDevelopment->updateQuietly(['current_position' => ProductDevelopmentStageEnum::ARTWORK_TO_SUPPLIER->position()]);

    get(route('grp.product_developments.show', [$productDevelopment->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('header.purchase_orders.link.create.options', fn ($options) => collect($options)->pluck('value')->contains($orgSupplier->id)));

    $store()->assertSessionHasErrors(['org_supplier_ids' => $orgSupplier->organisation->name.': '.__('There is already an open purchase order (:reference). Add the products to it, or submit or delete it before creating a new one.', ['reference' => $open->reference])]);

    $open->update(['state' => \App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum::SUBMITTED]);
    $before = \App\Models\Procurement\PurchaseOrder::where('supplier_id', $productDevelopment->supplier_id)->count();
    $store()->assertSessionHasNoErrors()->assertRedirect();

    $raised = \App\Models\Procurement\PurchaseOrder::where('supplier_id', $productDevelopment->supplier_id)->latest('id')->first();
    expect(\App\Models\Procurement\PurchaseOrder::where('supplier_id', $productDevelopment->supplier_id)->count())->toBe($before + 1)
        ->and(collect(\App\Actions\Goods\ProductDevelopment\ProductDevelopmentPurchaseOrders::rows($productDevelopment->fresh()))->firstWhere('reference', $raised->reference)['linked'] ?? null)->toBe('manual')
        ->and($raised->sample_required)->toBeTrue()
        ->and(collect(\App\Actions\Goods\ProductDevelopment\ProductDevelopmentPurchaseOrders::rows($productDevelopment->fresh()))->firstWhere('reference', $raised->reference)['sample'] ?? null)->toBe('required')
        ->and(collect(GetProductDevelopmentActivity::make()->handle($productDevelopment->fresh()))->pluck('sentence')->implode(' '))->toContain('Raised purchase order '.$raised->reference);

    $withoutSupplier = storeDevelopmentWithNewSkus($this, 1);
    post(route('grp.models.product_development.purchase_order.store', [$withoutSupplier->id]), ['org_supplier_ids' => [$orgSupplier->id]])->assertSessionHasErrors('org_supplier_ids');
});

test('the rail shows a developments badge with what waits on the person, and nothing for someone not taking part', function () {
    [$productDevelopment, $people] = developmentWithDesignTeam($this, 1);
    $badge                         = \App\Actions\Goods\ProductDevelopment\ProductDevelopmentWaitingOn::railBadge($people['agent']);

    expect($badge['waiting'])->toBeGreaterThan(0)
        ->and(\App\Actions\Goods\ProductDevelopment\ProductDevelopmentWaitingOn::railBadge(newGuestUser($this)))->toBeNull()
        ->and(\App\Actions\UI\Grp\GetFirstLoadProps::make()->badges($people['agent'])['development_badges'])->toBe($badge);

    actingAs($people['agent']);
    foreach (['grp.product_developments.index', 'grp.product_developments.waiting_on_me'] as $page) {
        get(route($page))->assertInertia(fn (AssertableInertia $inertia) => $inertia->where('viewSwitch.2.count', $badge['waiting']));
    }
    $list = get(route('grp.product_developments.json.waiting_badge'))->assertOk()->json();
    expect($list['total'])->toBe($badge['waiting'])
        ->and(collect($list['rows'])->pluck('development.code'))->toContain($productDevelopment->code);

    patch(route('grp.models.profile.update'), ['rail_hidden_badges' => ['developments']]);
    expect($people['agent']->fresh()->settings['rail_hidden_badges'] ?? [])->toBe(['developments']);
});

test('a sent reminder makes the reminded person\'s rail badge pulse until they open it', function () {
    [$productDevelopment, $people] = developmentWithDesignTeam($this, 1);
    $agent                         = $people['agent'];
    $productDevelopment->update(['current_position' => ProductDevelopmentStageEnum::specsPosition()]);
    \Illuminate\Support\Facades\Event::fake([\App\Events\BroadcastProductDevelopmentBadgeUpdate::class]);

    expect(\App\Actions\Goods\ProductDevelopment\ProductDevelopmentWaitingOn::railBadge($agent->fresh())['reminded'])->toBeFalse();

    \App\Actions\Goods\ProductDevelopment\RemindProductDevelopmentMembers::make()->action($productDevelopment, $this->user);

    expect(\App\Actions\Goods\ProductDevelopment\ProductDevelopmentWaitingOn::railBadge($agent->fresh())['reminded'])->toBeTrue()
        ->and(\App\Actions\Goods\ProductDevelopment\ProductDevelopmentWaitingOn::railBadge($this->user->fresh())['reminded'] ?? false)->toBeFalse();
    \Illuminate\Support\Facades\Event::assertDispatched(\App\Events\BroadcastProductDevelopmentBadgeUpdate::class, fn ($event) => $event->userId === $agent->id && $event->developmentBadges['reminded'] === true);

    actingAs($agent);
    expect(get(route('grp.product_developments.json.waiting_badge'))->assertOk()->json('reminded'))->toBeFalse()
        ->and(\App\Actions\Goods\ProductDevelopment\ProductDevelopmentWaitingOn::railBadge($agent->fresh())['reminded'])->toBeFalse();
});

test('send reminders only chases checklist items of the current stage, while design work is open from day one', function () {
    $productDevelopment = storeDevelopmentWithNewSkus($this, 1);
    $remindable         = \App\Actions\Goods\ProductDevelopment\RemindProductDevelopmentMembers::remindable($productDevelopment->fresh());
    $byRole             = (new \App\Actions\Goods\ProductDevelopment\ProductDevelopmentWaitingOn())->byRole($productDevelopment->fresh());

    expect($productDevelopment->fresh()->current_position)->toBe(1)
        ->and(array_keys($byRole))->toContain(ProductDevelopmentMemberRoleEnum::AGENT->value)
        ->and(array_keys($remindable))->not->toContain(ProductDevelopmentMemberRoleEnum::AGENT->value)
        ->and(array_keys($remindable))->not->toContain(ProductDevelopmentMemberRoleEnum::PURCHASING->value)
        ->and(array_keys($remindable))->not->toContain(ProductDevelopmentMemberRoleEnum::COMPLIANCE->value)
        ->and(collect($remindable[ProductDevelopmentMemberRoleEnum::DESIGNER->value] ?? [])->pluck('kind')->unique()->all())->toBe([\App\Actions\Goods\ProductDevelopment\ProductDevelopmentWaitingOn::KIND_DESIGN]);
});

test('development notifications go to browser push by default, and a saved choice still wins', function () {
    $user = newGuestUser($this);

    foreach (\App\Enums\SysAdmin\User\UserNotificationEnum::PRODUCT_DEVELOPMENT_EVENTS as $event) {
        expect($event->channelsFor($user))->toBe(['browser']);
    }

    $user->update(['settings' => [...($user->settings ?? []), 'notifications' => ['product_development_task' => ['email']]]]);
    expect(\App\Enums\SysAdmin\User\UserNotificationEnum::PRODUCT_DEVELOPMENT_TASK->channelsFor($user->fresh()))->toBe(['email']);

    Config::set('services.webpush.public_key', 'test-public-key');
    $productDevelopment = storeDevelopmentWithNewSkus($this, 1);
    get(route('grp.product_developments.show', [$productDevelopment->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('push.public_key', 'test-public-key'));

    $settings = $this->user->settings ?? [];
    $this->user->update(['settings' => [...$settings, 'notifications' => ['product_development_task' => ['email']]]]);
    get(route('grp.product_developments.show', [$productDevelopment->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('push', null));
    $this->user->update(['settings' => $settings]);
});

test('picking a member warns what their permissions will stop them doing, and nothing for someone with full access', function () {
    $outsider = newGuestUser($this);
    $check    = fn (\App\Models\SysAdmin\User $user, ?string $role) => get(route('grp.product_developments.json.member_access', ['user_id' => $user->id, 'role' => $role]))->assertOk()->json('warnings');

    expect($check($outsider, ProductDevelopmentMemberRoleEnum::DESIGNER->value))->toHaveCount(1)
        ->and($check($outsider, ProductDevelopmentMemberRoleEnum::PURCHASING->value))->toHaveCount(2)
        ->and($check($this->user, ProductDevelopmentMemberRoleEnum::DESIGNER->value))->toBe([]);
});

test('an artwork built in Aiku downloads as a vector PDF at its real size, drawing every item type, and only for people who may see it', function () {
    [$productDevelopment, $people] = developmentWithDesignTeam($this, 1);
    approveDesign($productDevelopment, 'concept', $people);
    $box = $productDevelopment->designSections()->where('name', 'Box')->firstOrFail();

    $artwork  = \App\Actions\Goods\ProductDevelopment\Design\StartProductDevelopmentArtworkInAiku::make()->action($box, $people['designer'], ['product_development_item_id' => $productDevelopment->items->first()->id]);
    $elements = [
        ['id' => 'text', 'type' => 'text', 'x' => 2, 'y' => 2, 'w' => 40, 'h' => 8, 'text' => 'Incense', 'font_size' => 12, 'rotate' => 15],
        ['id' => 'image', 'type' => 'image', 'x' => 2, 'y' => 12, 'w' => 10, 'h' => 10],
        ['id' => 'shape', 'type' => 'shape', 'shape' => 'ellipse', 'x' => 14, 'y' => 12, 'w' => 10, 'h' => 10, 'fill' => 'radial:#fde047:#16a34a', 'stroke' => '#111827', 'stroke_px' => 1],
        ['id' => 'data', 'type' => 'data', 'source' => 'product_name', 'x' => 26, 'y' => 12, 'w' => 30, 'h' => 8],
        ['id' => 'pictogram', 'type' => 'pictogram', 'source' => 'pictogram_flammable', 'x' => 2, 'y' => 24, 'w' => 10, 'h' => 10],
        ['id' => 'barcode', 'type' => 'barcode', 'source' => 'unit', 'x' => 14, 'y' => 24, 'w' => 20, 'h' => 10],
        ['id' => 'zone', 'type' => 'zone', 'zone' => 'compliance', 'x' => 36, 'y' => 24, 'w' => 20, 'h' => 10],
    ];
    $layout = [...$artwork->layout, 'width' => 60, 'length' => 50, 'height' => 40];
    $layout['faces']['front']['elements'] = $elements;
    \App\Actions\Goods\ProductDevelopment\Design\UpdateProductDevelopmentArtworkLayout::make()->action($artwork, ['layout' => $layout]);

    preg_match('/export type ElementType = ([^\n]+)/', file_get_contents(resource_path('js/Components/Goods/ProductDevelopment/Design/boxNet.ts')), $editorTypes);
    preg_match_all('/"(\w+)"/', $editorTypes[1], $editorTypeNames);
    expect(\App\Actions\Goods\ProductDevelopment\Design\ProductDevelopmentDesignPdf::ELEMENT_TYPES)->toEqualCanonicalizing($editorTypeNames[1])
        ->and(collect($elements)->pluck('type')->all())->toEqualCanonicalizing(\App\Actions\Goods\ProductDevelopment\Design\ProductDevelopmentDesignPdf::ELEMENT_TYPES)
        ->and(\App\Actions\Goods\ProductDevelopment\Design\ProductDevelopmentDesignLayout::netSize($layout))->toEqual(['width' => 235, 'height' => 190]);

    $parameters = ['productDevelopment' => $productDevelopment->slug, 'artwork' => $artwork->id];
    $response   = get(route('grp.product_developments.artwork.pdf', $parameters))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $pdf        = $response->getContent();
    preg_match('/\/MediaBox\s*\[\s*0\s+0\s+([\d.]+)\s+([\d.]+)\s*\]/', $pdf, $mediaBox);
    expect(str_starts_with($pdf, '%PDF'))->toBeTrue()
        ->and(round((float) $mediaBox[1] / 72 * 25.4))->toEqual(235.0)
        ->and(round((float) $mediaBox[2] / 72 * 25.4))->toEqual(190.0);

    actingAs(newGuestUser($this));
    get(route('grp.product_developments.artwork.pdf', $parameters))->assertForbidden();
});

test('the HELP-4211 migration turns a development built the old way into the artwork stage without errors', function () {
    [$productDevelopment, $people] = developmentWithDesignTeam($this, 1);
    $item                          = $productDevelopment->items->first();
    $stages                        = \Illuminate\Support\Facades\DB::table('product_development_stages')->where('product_development_id', $productDevelopment->id);
    $artworkStage                  = (clone $stages)->where('stage', 'artwork')->first();

    $productDevelopment->designSections()->delete();
    (clone $stages)->where('stage', 'artwork')->delete();
    (clone $stages)->where('position', '>=', 5)->increment('position');
    foreach (['packaging' => ['position' => 4, 'state' => 'completed'], 'label' => ['position' => 5, 'state' => 'in_progress']] as $stage => $values) {
        \Illuminate\Support\Facades\DB::table('product_development_stages')->insert([
            'product_development_id' => $productDevelopment->id,
            'stage'                  => $stage,
            'role'                   => 'designer',
            'due_at'                 => $artworkStage->due_at,
            'started_at'             => now()->subDays(3),
            'created_at'             => now(),
            'updated_at'             => now(),
            ...$values,
        ]);
    }
    $productDevelopment->updateQuietly(['current_position' => 5, 'data' => [...($productDevelopment->data ?? []), 'skipped_rounds' => ['packaging' => ['name' => 'Someone']]]]);

    $oldRound = \Illuminate\Support\Facades\DB::table('product_development_design_rounds')->insertGetId(['product_development_id' => $productDevelopment->id, 'round' => 'label', 'product_development_item_id' => $item->id, 'version' => 1, 'status' => 'in_review', 'data' => '{}', 'created_at' => now(), 'updated_at' => now()]);
    $comment  = \Illuminate\Support\Facades\DB::table('product_development_comments')->insertGetId(['product_development_id' => $productDevelopment->id, 'model_type' => 'ProductDevelopmentDesignRound', 'model_id' => $oldRound, 'user_id' => $people['buyer']->id, 'body' => 'Old label pin', 'mentions' => '[]', 'data' => '{}', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
    $task     = developmentTasks($productDevelopment)->first();
    $task->update(['status' => \App\Enums\Tasks\StaffTaskStatusEnum::TODO, 'data' => [...($task->data ?? []), 'product_development_event' => 'design_label']]);

    $migration = require database_path('migrations/2026_10_22_120000_create_product_development_design_sections_and_artworks.php');
    (fn () => $this->moveExistingDevelopments())->call($migration);
    (fn () => $this->moveExistingDevelopments())->call($migration);

    $productDevelopment = ProductDevelopment::find($productDevelopment->id);
    $artwork            = $productDevelopment->stages()->where('stage', 'artwork')->first();
    expect($productDevelopment->current_position)->toBe(ProductDevelopmentStageEnum::ARTWORK->position())
        ->and($productDevelopment->stages()->whereIn('stage', ['packaging', 'label'])->count())->toBe(0)
        ->and($artwork->state)->toBe(ProductDevelopmentStageStateEnum::IN_PROGRESS)
        ->and($artwork->position)->toBe(4)
        ->and($productDevelopment->stages()->where('stage', 'final_approval')->value('position'))->toBe(5)
        ->and($productDevelopment->designSections()->pluck('name')->all())->toBe(['Box', 'Label'])
        ->and($productDevelopment->data['skipped_rounds'] ?? [])->toBe([])
        ->and(\Illuminate\Support\Facades\DB::table('product_development_design_rounds')->where('id', $oldRound)->exists())->toBeFalse()
        ->and(\Illuminate\Support\Facades\DB::table('product_development_comments')->where('id', $comment)->value('model_type'))->toBeNull()
        ->and($task->fresh()->status)->toBe(\App\Enums\Tasks\StaffTaskStatusEnum::CANCELLED);

    actingAs($people['buyer']);
    foreach (['brief', 'design', 'activity', 'tasks', 'files'] as $tab) {
        get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => $tab]))->assertOk();
    }
    get(route('grp.product_developments.board'))->assertOk();
    get(route('grp.product_developments.waiting_on_me'))->assertOk();
});

test('the concept-first migration puts the concept before the specs and sends a development on its specs back to the concept', function () {
    $onSpecs    = storeDevelopmentWithNewSkus($this, 1);
    $onConcept  = storeDevelopmentWithNewSkus($this, 1);
    $specsNames = ['product_specs', 'commercial_terms', 'pack_content'];
    $oldLayout  = function (ProductDevelopment $productDevelopment, int $position, string $specsState, string $conceptState) use ($specsNames) {
        $stages = \Illuminate\Support\Facades\DB::table('product_development_stages')->where('product_development_id', $productDevelopment->id);
        (clone $stages)->where('stage', 'brief')->update(['state' => 'completed']);
        (clone $stages)->whereIn('stage', $specsNames)->update(['position' => 2, 'state' => $specsState, 'started_at' => now()->subDays(2), 'due_at' => '2026-10-30']);
        (clone $stages)->where('stage', 'concept')->update(['position' => 3, 'state' => $conceptState, 'due_at' => '2026-11-04']);
        $productDevelopment->updateQuietly(['current_position' => $position]);
    };
    $oldLayout($onSpecs, 2, 'in_progress', 'pending');
    $oldLayout($onConcept, 3, 'completed', 'in_progress');

    $migration = require database_path('migrations/2026_11_02_051447_move_product_development_concept_before_specs.php');
    (fn () => $this->moveExistingDevelopments())->call($migration);
    (fn () => $this->moveExistingDevelopments())->call($migration);

    $onSpecs = ProductDevelopment::find($onSpecs->id);
    $concept = $onSpecs->stages()->where('stage', 'concept')->first();
    $specs   = $onSpecs->stages()->whereIn('stage', $specsNames)->get();
    expect($onSpecs->current_position)->toBe(2)
        ->and($concept->position)->toBe(2)
        ->and($concept->state)->toBe(ProductDevelopmentStageStateEnum::IN_PROGRESS)
        ->and($concept->due_at->toDateString())->toBe('2026-10-30')
        ->and($specs->every(fn ($stage) => $stage->position === 3 && $stage->state === ProductDevelopmentStageStateEnum::PENDING && $stage->started_at === null && $stage->due_at->toDateString() === '2026-11-04'))->toBeTrue()
        ->and(collect(\App\Actions\Goods\ProductDevelopment\UI\GetProductDevelopmentOverview::run($onSpecs)['strip'])->pluck('key')->all())->toBe(['brief', 'concept', ...$specsNames, 'artwork', 'final_approval', 'artwork_to_supplier']);

    $onConcept = ProductDevelopment::find($onConcept->id);
    expect($onConcept->current_position)->toBe(2)
        ->and($onConcept->stages()->where('stage', 'concept')->first()->state)->toBe(ProductDevelopmentStageStateEnum::IN_PROGRESS)
        ->and($onConcept->stages()->whereIn('stage', $specsNames)->get()->every(fn ($stage) => $stage->state === ProductDevelopmentStageStateEnum::COMPLETED))->toBeTrue();
});

test('the brief takes PDF references for the range and a short brief with reference images per product, from the create form and on the Brief tab, HELP-4196', function () {
    $suffix = Str::upper(Str::random(5));

    post(route('grp.models.product_development.store'), [
        'name'        => 'Scented candles '.$suffix,
        'type'        => 'new',
        'brief'       => 'Soft pastel range for spring',
        'brief_files' => [UploadedFile::fake()->create('moodboard.pdf', 50, 'application/pdf'), UploadedFile::fake()->image('inspiration.jpg'), UploadedFile::fake()->create('walkthrough.mp4', 200, 'video/mp4')],
        'items'       => [
            ['code' => 'SC-'.$suffix.'-1', 'name' => 'Lavender candle', 'brief' => 'Lavender, lilac wax', 'images' => [UploadedFile::fake()->image('lavender.jpg'), UploadedFile::fake()->image('jar.jpg')]],
            ['code' => 'SC-'.$suffix.'-2', 'name' => 'Rose candle'],
        ],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $productDevelopment = ProductDevelopment::where('name', 'Scented candles '.$suffix)->firstOrFail();
    [$lavender, $rose]  = $productDevelopment->items()->orderBy('position')->get()->all();
    expect($lavender->brief)->toBe('Lavender, lilac wax')
        ->and($rose->brief)->toBeNull()
        ->and($productDevelopment->files()->where('scope', 'brief_reference')->count())->toBe(3)
        ->and($productDevelopment->files()->where('scope', 'brief_image')->where('product_development_item_id', $lavender->id)->count())->toBe(2);

    post(route('grp.models.product_development.store'), [
        'name' => 'Wrong files '.$suffix, 'type' => 'new', 'brief_files' => [UploadedFile::fake()->create('notes.docx', 10)],
    ])->assertSessionHasErrors('brief_files.0');

    patch(route('grp.models.product_development.update', ['productDevelopment' => $productDevelopment->id]), ['brief' => 'Soft pastel range for spring and summer'])->assertRedirect();
    patch(route('grp.models.product_development.item.brief', ['productDevelopmentItem' => $rose->id]), ['brief' => 'Deep red, rose petals'])->assertRedirect();
    expect($productDevelopment->fresh()->brief)->toBe('Soft pastel range for spring and summer')
        ->and($rose->fresh()->brief)->toBe('Deep red, rose petals')
        ->and(collect(GetProductDevelopmentActivity::run($productDevelopment->fresh()))->pluck('sentence'))->toContain(__('Changed the brief of :sku', ['sku' => 'SC-'.$suffix.'-2']));

    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'brief']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('brief.brief_editor.can_edit', true)
            ->has('brief.brief_editor.references', 3)
            ->where('brief.brief_editor.products.0.brief', 'Lavender, lilac wax')
            ->has('brief.brief_editor.products.0.images', 2)
            ->where('brief.brief_editor.products.1.brief', 'Deep red, rose petals'));

    $image = $productDevelopment->files()->where('scope', 'brief_image')->firstOrFail();
    \Pest\Laravel\delete(route('grp.models.product_development.brief_file.remove', ['productDevelopmentFile' => $image->id]))->assertRedirect();
    expect($productDevelopment->files()->where('scope', 'brief_image')->count())->toBe(1);

    $other = UploadProductDevelopmentFiles::make()->action($productDevelopment, $this->user, ['files' => [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')], 'scope' => 'other'])[0];
    \Pest\Laravel\delete(route('grp.models.product_development.brief_file.remove', ['productDevelopmentFile' => $other->id]))->assertSessionHasErrors('file');
    expect($productDevelopment->files()->whereKey($other->id)->exists())->toBeTrue();
});

test('each SKU artwork has its own discussion with roles, the review comment joins it, and the general feed leaves it out, HELP-4254', function () {
    [$productDevelopment, $people] = developmentWithDesignTeam($this, 1);
    $item                          = $productDevelopment->items()->firstOrFail();
    $box                           = $productDevelopment->designSections()->where('name', 'Box')->firstOrFail();
    $artwork                       = uploadArtwork($box, $people['designer'], $item->id, 'First draft');

    \App\Actions\Goods\ProductDevelopment\StoreProductDevelopmentComment::make()->action($productDevelopment, $people['designer'], ['body' => 'Barcode moved to the back', 'artwork_id' => $artwork->id]);
    \App\Actions\Goods\ProductDevelopment\StoreProductDevelopmentComment::make()->action($productDevelopment, $people['buyer'], ['body' => 'General note on the range']);
    \App\Actions\Goods\ProductDevelopment\Design\ReviewProductDevelopmentArtwork::make()->action($artwork->fresh(), $people['buyer'], ['operation' => 'request_changes', 'comment' => 'Text too small']);

    $otherDevelopment = storeDevelopmentWithNewSkus($this, 1);
    expect(fn () => \App\Actions\Goods\ProductDevelopment\StoreProductDevelopmentComment::make()->action($otherDevelopment, $this->user, ['body' => 'Wrong place', 'artwork_id' => $artwork->id]))->toThrow(ValidationException::class);

    actingAs($people['buyer']);
    $thread = get(route('grp.product_developments.json.artwork_comments', ['productDevelopment' => $productDevelopment->slug, 'artwork' => $artwork->id]))
        ->assertOk()
        ->json('threads');
    $byBody = collect($thread)->keyBy('body');
    expect($thread)->toHaveCount(2)
        ->and($byBody['Barcode moved to the back']['role'])->toBe('Designer')
        ->and($byBody['Text too small']['role'])->toBe('Buyer')
        ->and($byBody['Text too small']['review'])->toBe('request_changes')
        ->and($byBody['Text too small']['version'])->toBe(1);

    expect(collect(\App\Actions\Goods\ProductDevelopment\UI\GetProductDevelopmentComments::run($productDevelopment)['threads'])->pluck('body')->all())->toBe(['General note on the range']);

    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'design']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('design.sections.0.rows.0.artwork.comments', 2)
            ->where('design.sections.0.rows.0.artwork.update_note', 'First draft')
            ->where('design.sections.0.rows.0.artwork.comments_route.name', 'grp.product_developments.json.artwork_comments'));

    actingAs($this->user);
    get(route('grp.product_developments.json.artwork_comments', ['productDevelopment' => $otherDevelopment->slug, 'artwork' => $artwork->id]))->assertNotFound();

    actingAs(newGuestUser($this));
    get(route('grp.product_developments.json.artwork_comments', ['productDevelopment' => $productDevelopment->slug, 'artwork' => $artwork->id]))->assertForbidden();

    expect(commentNotices($people['designer'], $productDevelopment, 'commented on'))->toBeEmpty()
        ->and(commentNotices($this->user, $productDevelopment, 'commented on')->pluck('body')->all())->toBe(['General note on the range']);

    $question = StoreProductDevelopmentComment::make()->action($productDevelopment, $people['buyer'], ['body' => 'Is the warning right, @'.mb_strtoupper($people['compliance']->username).'? Not x@'.$people['agent']->username, 'artwork_id' => $artwork->id]);
    expect($question->mentions)->toBe([$people['compliance']->id])
        ->and(commentNotices($people['designer'], $productDevelopment, 'commented on'))->toHaveCount(1)
        ->and(commentNotices($people['designer'], $productDevelopment, 'commented on')[0]['route'])->toContain('tab=design&artwork='.$artwork->id.'&comment='.$question->id)
        ->and(commentNotices($people['compliance'], $productDevelopment, 'mentioned you on'))->toHaveCount(1)
        ->and(commentNotices($people['compliance'], $productDevelopment, 'commented on'))->toBeEmpty()
        ->and(commentNotices($people['agent'], $productDevelopment, 'on Box'))->toBeEmpty();

    StoreProductDevelopmentComment::make()->action($productDevelopment, $people['designer'], ['body' => 'Fixed', 'parent_id' => $question->id]);
    expect(commentNotices($people['buyer'], $productDevelopment, 'replied on'))->toHaveCount(1)
        ->and(commentNotices($people['compliance'], $productDevelopment, 'replied on'))->toHaveCount(1)
        ->and(commentNotices($people['designer'], $productDevelopment, 'replied on'))->toBeEmpty()
        ->and(commentNotices($this->user, $productDevelopment, 'on Box'))->toBeEmpty();

    $second = uploadArtwork($box, $people['designer'], $item->id, 'Second draft');
    \App\Actions\Goods\ProductDevelopment\Design\ReviewProductDevelopmentArtwork::make()->action($second->fresh(), $people['buyer'], ['operation' => 'request_changes', 'comment' => 'Agree with me @'.$people['approver']->username.' and @'.$people['designer']->username]);
    expect(commentNotices($people['approver'], $productDevelopment, 'mentioned you on'))->toHaveCount(1)
        ->and(commentNotices($people['designer'], $productDevelopment, 'mentioned you on'))->toBeEmpty();
});

test('every artwork version sent for review is kept with its file, note and review, and an earlier PDF still downloads, HELP-4254', function () {
    [$productDevelopment, $people] = developmentWithDesignTeam($this, 1);
    $item                          = $productDevelopment->items()->firstOrFail();
    $box                           = $productDevelopment->designSections()->where('name', 'Box')->firstOrFail();
    $review                        = \App\Actions\Goods\ProductDevelopment\Design\ReviewProductDevelopmentArtwork::make();

    $review->action(uploadArtwork($box, $people['designer'], $item->id, 'First draft')->fresh(), $people['buyer'], ['operation' => 'request_changes', 'comment' => 'Logo too big']);
    uploadArtwork($box, $people['designer'], $item->id, 'Smaller logo');
    $artwork = uploadArtwork($box, $people['designer'], $item->id, 'Fixed a typo');
    $review->action($artwork->fresh(), $people['buyer'], ['operation' => 'approve']);

    expect($artwork->versions()->pluck('status', 'version')->map->value->all())->toBe([3 => 'approved', 2 => 'in_review', 1 => 'changes_required']);

    actingAs($people['buyer']);
    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'design']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('design.sections.0.rows.0.artwork.versions', 3)
            ->where('design.sections.0.rows.0.artwork.versions.0.version', 3)
            ->where('design.sections.0.rows.0.artwork.versions.0.is_current', true)
            ->where('design.sections.0.rows.0.artwork.versions.0.status.value', 'approved')
            ->where('design.sections.0.rows.0.artwork.versions.2.update_note', 'First draft')
            ->where('design.sections.0.rows.0.artwork.versions.2.review_comment', 'Logo too big')
            ->where('design.sections.0.rows.0.artwork.versions.2.reviewed_by', $people['buyer']->contact_name ?: $people['buyer']->username)
            ->where('design.sections.0.rows.0.artwork.versions.2.pdf_route.parameters.version', 1));

    get(route('grp.product_developments.artwork.pdf', ['productDevelopment' => $productDevelopment->slug, 'artwork' => $artwork->id, 'version' => 1]))
        ->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="'.$item->tradeUnit->code.'_Box_V1.pdf"');
    get(route('grp.product_developments.artwork.pdf', ['productDevelopment' => $productDevelopment->slug, 'artwork' => $artwork->id, 'version' => 9]))->assertNotFound();
});

test('a design still being made in Aiku can be cancelled so the artwork is uploaded as a PDF instead, HELP-4245', function () {
    [$productDevelopment, $people] = developmentWithDesignTeam($this, 1);
    $item                          = $productDevelopment->items()->firstOrFail();
    $box                           = $productDevelopment->designSections()->where('name', 'Box')->firstOrFail();
    approveDesign($productDevelopment, 'concept', $people);

    $artwork = \App\Actions\Goods\ProductDevelopment\Design\StartProductDevelopmentArtworkInAiku::make()->action($box, $people['designer'], ['product_development_item_id' => $item->id]);
    expect(fn () => uploadArtwork($box, $people['designer'], $item->id))->toThrow(ValidationException::class);

    actingAs($people['designer']);
    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'design']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('design.sections.0.rows.0.artwork.can_cancel_aiku', true));
    actingAs($people['buyer']);
    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'design']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('design.sections.0.rows.0.artwork.can_cancel_aiku', false));

    \Illuminate\Support\Facades\DB::table('product_development_artworks')->where('id', $artwork->id)->update(['status' => 'in_review']);
    expect(fn () => \App\Actions\Goods\ProductDevelopment\Design\CancelProductDevelopmentArtworkInAiku::make()->action($artwork->fresh()))->toThrow(ValidationException::class);
    \Illuminate\Support\Facades\DB::table('product_development_artworks')->where('id', $artwork->id)->update(['status' => 'not_submitted']);

    actingAs($people['designer']);
    \Pest\Laravel\delete(route('grp.models.product_development.artwork.aiku.cancel', ['productDevelopmentArtwork' => $artwork->id]))->assertRedirect();
    expect($artwork->fresh()->source)->toBeNull()
        ->and($artwork->fresh()->layout)->toBe([]);

    $uploaded = uploadArtwork($box, $people['designer'], $item->id, 'Done in Illustrator');
    expect($uploaded->id)->toBe($artwork->id)
        ->and($uploaded->source)->toBe('upload')
        ->and($uploaded->version)->toBe(1)
        ->and(fn () => \App\Actions\Goods\ProductDevelopment\Design\CancelProductDevelopmentArtworkInAiku::make()->action($uploaded->fresh()))->toThrow(ValidationException::class);

    actingAs(newGuestUser($this));
    \Pest\Laravel\delete(route('grp.models.product_development.artwork.aiku.cancel', ['productDevelopmentArtwork' => $artwork->id]))->assertForbidden();
});

test('compliance marks which pack text goes on the label per SKU, and only that text reaches the Label & Packaging view and the designers, HELP-4244', function () {
    [$productDevelopment, $people] = developmentWithDesignTeam($this, 2);
    [$first, $second]              = $productDevelopment->items()->orderBy('id')->get()->all();
    \App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($first->tradeUnit, ['gpsr_warnings' => 'Keep away from flames', 'gpsr_manufacturer' => 'Ancient Wisdom Ltd', 'net_weight' => 250]);

    $content  = fn () => \App\Actions\Goods\ProductDevelopment\UI\GetProductDevelopmentLabelContent::run($productDevelopment, $first->fresh()->load('tradeUnit'));
    $textKeys = fn () => collect($content()['text'])->pluck('key')->all();

    expect($first->label_excluded)->toBe([])
        ->and($textKeys())->toContain('product_name', 'net_weight', 'warnings', 'manufacturer')
        ->and($content()['label_text'])->toContain('CAUTION: Keep away from flames')
        ->and($content()['barcodes'][0]['type'])->toBe('EAN-13');

    $onLabel = \App\Actions\Goods\ProductDevelopment\UpdateProductDevelopmentItemOnLabel::make();
    $onLabel->action($first, ['field' => 'warnings', 'include' => false]);
    $onLabel->action($first->fresh(), ['field' => 'net_weight', 'include' => false]);
    expect($textKeys())->not->toContain('warnings')
        ->and($textKeys())->not->toContain('net_weight')
        ->and($content()['label_text'])->not->toContain('Keep away from flames')
        ->and($content()['values']['text']['warnings'])->toBeNull()
        ->and($second->fresh()->label_excluded)->toBe([]);

    $onLabel->action($first->fresh(), ['field' => 'warnings', 'include' => true]);
    expect($textKeys())->toContain('warnings')
        ->and(fn () => $onLabel->action($first->fresh(), ['field' => 'tariff_code', 'include' => true]))->toThrow(ValidationException::class);

    actingAs($people['compliance']);
    patch(route('grp.models.product_development.item.on_label', ['productDevelopmentItem' => $first->id]), ['field' => 'manufacturer', 'include' => false])->assertRedirect();
    expect($first->fresh()->label_excluded)->toBe(['manufacturer', 'net_weight']);

    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'compliance']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('compliance.routes.on_label', 'grp.models.product_development.item.on_label')
            ->where('compliance.template.value', 'default')
            ->where('compliance.template.can_change', true)
            ->where('compliance.skus.0.label_content_route.name', 'grp.product_developments.json.label_content')
            ->where('compliance.skus.0.pack_info', fn ($rows) => collect($rows)->firstWhere('key', 'net_weight')['on_label'] === false
                && collect($rows)->firstWhere('key', 'product_name')['on_label'] === true)
            ->where('compliance.skus.0.rows', fn ($rows) => collect($rows)->firstWhere('label_field', 'manufacturer')['on_label'] === false
                && collect($rows)->firstWhere('label_field', 'warnings')['on_label'] === true));

    \App\Actions\Helpers\Translations\Translate::shouldRun()->andReturn('Tenir loin des flammes');
    post(route('grp.models.product_development.item.label_translation.store', ['productDevelopmentItem' => $first->id]), ['language' => 'fr'])
        ->assertSuccessful()
        ->assertJson(['text' => 'Tenir loin des flammes']);
    get(route('grp.product_developments.json.label_content', ['productDevelopment' => $productDevelopment->slug, 'item' => $first->id]))
        ->assertOk()
        ->assertJsonPath('translate_route.name', 'grp.models.product_development.item.label_translation.store');

    actingAs(newGuestUser($this));
    patch(route('grp.models.product_development.item.on_label', ['productDevelopmentItem' => $first->id]), ['field' => 'warnings', 'include' => false])->assertForbidden();
});

test('compliance picks the template that decides its form, and approved artwork is flagged for a recheck when the label information changes, HELP-4244', function () {
    [$productDevelopment, $people] = developmentWithDesignTeam($this, 1);
    $item                          = $productDevelopment->items()->firstOrFail();
    $box                           = $productDevelopment->designSections()->where('name', 'Box')->firstOrFail();
    $template                      = \App\Models\Goods\ProductDevelopmentChecklistTemplate::where('group_id', $productDevelopment->group_id)->where('category', 'default')->where('role', 'compliance')->orderBy('position')->firstOrFail();
    $category                      = 'toys_'.Str::lower(Str::random(5));
    $template->replicate()->fill(['category' => $category])->save();

    \App\Actions\Goods\ProductDevelopment\SetProductDevelopmentComplianceTemplate::make()->action($productDevelopment, ['checklist_category' => $category]);
    expect($productDevelopment->fresh()->checklist_category)->toBe($category)
        ->and($productDevelopment->checklistItems()->where('role', 'compliance')->pluck('key')->unique()->values()->all())->toBe([$template->key])
        ->and(fn () => \App\Actions\Goods\ProductDevelopment\SetProductDevelopmentComplianceTemplate::make()->action($productDevelopment->fresh(), ['checklist_category' => 'nope']))->toThrow(ValidationException::class);

    approveDesign($productDevelopment, 'concept', $people);
    $artwork = uploadArtwork($box, $people['designer'], $item->id);
    \App\Actions\Goods\ProductDevelopment\Design\ReviewProductDevelopmentArtwork::make()->action($artwork->fresh(), $people['approver'], ['operation' => 'approve']);
    expect($artwork->fresh()->approved_label_hash)->not->toBeNull();

    actingAs($people['approver']);
    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'design']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('design.sections.0.rows.0.artwork.needs_recheck', false));

    \App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($item->tradeUnit, ['gpsr_warnings' => 'New warning text']);
    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'design']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('design.sections.0.rows.0.artwork.needs_recheck', true));
});

test('a development is either a sourced product or in-house production, chosen on the create form and shown on the page', function () {
    get(route('grp.product_developments.create'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('options.kinds.0.value', 'product')
            ->where('options.kinds.1.value', 'recipe')
            ->has('options.kinds', 2));

    $suffix     = Str::upper(Str::random(5));
    $production = \App\Actions\Production\Production\StoreProduction::make()->action(createOrganisation(), ['code' => 'PD'.$suffix, 'name' => 'Recipe kitchen '.$suffix]);
    $recipeData = [
        'name'        => 'Diffuser oils '.$suffix,
        'kind'        => 'recipe',
        'type'        => 'new',
        'members'     => [['user_id' => $this->user->id, 'role' => 'buyer']],
        'items'       => [['code' => 'DO-'.$suffix, 'name' => 'Diffuser oil']],
    ];
    post(route('grp.models.product_development.store'), $recipeData)->assertSessionHasErrors('production_id');
    post(route('grp.models.product_development.store'), [...$recipeData, 'production_id' => $production->id, 'agent_id' => testAgent($this)->id])->assertRedirect();

    $recipe = ProductDevelopment::where('name', 'Diffuser oils '.$suffix)->firstOrFail();
    expect($recipe->kind)->toBe(\App\Enums\Goods\ProductDevelopment\ProductDevelopmentKindEnum::RECIPE)
        ->and($recipe->production_id)->toBe($production->id)
        ->and($recipe->agent_id)->toBeNull()
        ->and(storeDevelopmentWithNewSkus($this, 1)->fresh()->kind)->toBe(\App\Enums\Goods\ProductDevelopment\ProductDevelopmentKindEnum::PRODUCT);

    get(route('grp.product_developments.show', [$recipe->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('header.kind.label', 'In-house production')
            ->where('header.kind.icon', 'fal fa-flask')
            ->where('header.production.label', 'Recipe kitchen '.$suffix));

    post(route('grp.models.product_development.store'), [
        'name'    => 'Wrong kind '.$suffix,
        'kind'    => 'candle',
        'type'    => 'new',
        'members' => [['user_id' => $this->user->id, 'role' => 'buyer']],
        'items'   => [['code' => 'WK-'.$suffix, 'name' => 'Wrong']],
    ])->assertSessionHasErrors('kind');
});

function inHouseDevelopment(object $test, int $numberSkus = 2): array
{
    $suffix     = Str::upper(Str::random(5));
    $production = \App\Actions\Production\Production\StoreProduction::make()->action(createOrganisation(), ['code' => 'IH'.$suffix, 'name' => 'Kitchen '.$suffix]);

    $productDevelopment = StoreProductDevelopment::make()->action($test->group, $test->user, [
        'name'          => 'Bath oils '.$suffix,
        'kind'          => 'recipe',
        'production_id' => $production->id,
        'type'          => 'new',
        'members'       => [['user_id' => $test->user->id, 'role' => ProductDevelopmentMemberRoleEnum::BUYER->value]],
        'items'         => collect(range(1, $numberSkus))->map(fn (int $index) => ['code' => 'BO-'.$suffix.'-'.$index, 'name' => 'Bath oil '.$index])->all(),
    ]);

    return [$productDevelopment->fresh(), $production];
}

test('an in-house SKU becomes an experiment; a launched product is branched, never changed, and merging the branch back ends the development', function () {
    [$productDevelopment] = inHouseDevelopment($this, 1);
    $item                 = $productDevelopment->items()->with(['artefact', 'tradeUnit'])->firstOrFail();
    $experiment           = $item->artefact;
    $recipes              = \App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentRecipes::class;

    $item->update(['artefact_id' => null]);
    expect($recipes::linkArtefact($productDevelopment, $item->fresh('tradeUnit'))->id)->toBe($experiment->id);

    $oil = \App\Actions\Production\RawMaterial\StoreRawMaterial::make()->action($experiment->production, ['type' => 'stock', 'code' => 'BOIL'.$item->id, 'description' => 'Almond oil', 'unit' => 'kilogram']);
    \App\Actions\Production\Artefact\AttachRawMaterialToRecipeStep::make()->action(\App\Models\Production\ArtefactManufactureTask::where('artefact_id', $experiment->id)->firstOrFail(), ['raw_material_id' => $oil->id, 'quantity_per_unit' => 0.1]);
    $experiment->update(['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE, 'recommended_batch_size' => 40]);
    $recipeBefore = \App\Actions\Production\Artefact\BranchArtefact::recipeOf($experiment);
    $item->refresh()->update(['artefact_id' => null]);

    $branch = $recipes::linkArtefact($productDevelopment, $item->fresh('tradeUnit'), $this->user);
    expect($branch->branched_from_id)->toBe($experiment->id)
        ->and($branch->state)->toBe(\App\Enums\Production\Artefact\ArtefactStateEnum::IN_PROCESS)
        ->and($branch->recommended_batch_size)->toEqual(40)
        ->and($item->fresh()->artefact_id)->toBe($branch->id)
        ->and($experiment->fresh()->state)->toBe(\App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE)
        ->and($recipeBefore[0]['raw_materials'])->not->toBeEmpty()
        ->and(\App\Actions\Production\Artefact\BranchArtefact::recipeOf($experiment->fresh()))->toBe($recipeBefore)
        ->and(\App\Actions\Production\Artefact\BranchArtefact::recipeOf($branch)[0]['raw_materials'])->toBe($recipeBefore[0]['raw_materials']);

    $item->refresh()->update(['artefact_id' => null]);
    expect($recipes::linkArtefact($productDevelopment, $item->fresh('tradeUnit'))->id)->toBe($branch->id);

    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'formulation']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('formulation.skus.0.artefact.code', $branch->code)
            ->where('formulation.skus.0.artefact.branched_from', $experiment->code));

    [$otherDevelopment] = inHouseDevelopment($this, 1);
    $otherItem          = $otherDevelopment->items()->with('tradeUnit')->firstOrFail();
    $otherItem->update(['trade_unit_id' => $item->trade_unit_id, 'artefact_id' => null]);
    $otherDevelopment->update(['production_id' => $productDevelopment->production_id]);
    $otherBranch = $recipes::linkArtefact($otherDevelopment->fresh(), $otherItem->fresh('tradeUnit'));
    expect($otherBranch->id)->not->toBe($branch->id)
        ->and($otherBranch->branched_from_id)->toBe($experiment->id);
    $otherBranch->update(['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::CANCELLED]);

    $merge = fn () => \App\Actions\Production\Artefact\MergeArtefactBranch::make()->action($branch->fresh(), $this->user);
    expect($merge)->toThrow(ValidationException::class, 'must be approved with this recipe');

    $sample = \App\Actions\Goods\ProductDevelopment\Recipe\StoreProductDevelopmentSample::make()->action($item->fresh(), $this->user, []);
    \App\Actions\Goods\ProductDevelopment\Recipe\SubmitProductDevelopmentSample::make()->action($sample->fresh(), $this->user);
    \App\Actions\Goods\ProductDevelopment\Recipe\ReviewProductDevelopmentSample::make()->action($sample->fresh(), $this->user, ['operation' => 'approve']);
    \App\Models\Production\RecipeStepRawMaterial::whereIn('artefact_manufacture_task_id', \App\Models\Production\ArtefactManufactureTask::where('artefact_id', $branch->id)->select('id'))->update(['quantity_per_unit' => 0.2]);
    expect($merge)->toThrow(ValidationException::class, 'must be approved with this recipe')
        ->and($productDevelopment->fresh()->status)->toBe(\App\Enums\Goods\ProductDevelopment\ProductDevelopmentStatusEnum::ACTIVE);

    \App\Models\Production\RecipeStepRawMaterial::whereIn('artefact_manufacture_task_id', \App\Models\Production\ArtefactManufactureTask::where('artefact_id', $branch->id)->select('id'))->update(['quantity_per_unit' => 0.1]);
    $merge();
    expect($branch->fresh()->state)->toBe(\App\Enums\Production\Artefact\ArtefactStateEnum::MERGED)
        ->and($productDevelopment->fresh()->status)->toBe(\App\Enums\Goods\ProductDevelopment\ProductDevelopmentStatusEnum::COMPLETED);

    $experiment->update(['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::CANCELLED]);
    $item->refresh()->update(['artefact_id' => null]);
    expect($recipes::linkArtefact($productDevelopment, $item->fresh('tradeUnit')))->toBeNull();

    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'formulation']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('formulation.skus.0.no_artefact_reason', fn (string $reason) => str_contains($reason, 'make a new SKU for the experiment')));
});

test('an in-house development makes each SKU as an artefact of its production unit, with numbered samples that keep their recipe, a sample job and a gate on approved samples', function () {
    [$productDevelopment, $production] = inHouseDevelopment($this);
    [$first, $second]                  = $productDevelopment->items()->with('artefact')->orderBy('id')->get()->all();

    expect($first->artefact)->not->toBeNull()
        ->and($first->artefact->production_id)->toBe($production->id)
        ->and($first->artefact->trade_unit_id)->toBe($first->trade_unit_id)
        ->and($first->artefact->state)->toBe(\App\Enums\Production\Artefact\ArtefactStateEnum::IN_PROCESS)
        ->and($first->artefact->isPaidAsDevelopment())->toBeTrue()
        ->and($productDevelopment->stages()->where('stage', 'formulation')->exists())->toBeTrue()
        ->and(storeDevelopmentWithNewSkus($this, 1)->stages()->where('stage', 'formulation')->exists())->toBeFalse();

    $step = \App\Models\Production\ArtefactManufactureTask::where('artefact_id', $first->artefact_id)->firstOrFail();
    $oil  = \App\Actions\Production\RawMaterial\StoreRawMaterial::make()->action($production, ['type' => 'stock', 'code' => 'OIL'.$first->id, 'description' => 'Almond oil', 'unit' => 'kilogram']);
    $scent = \App\Actions\Production\RawMaterial\StoreRawMaterial::make()->action($production, ['type' => 'stock', 'code' => 'SCN'.$first->id, 'description' => 'Lavender fragrance', 'unit' => 'kilogram']);
    \App\Actions\Production\Artefact\AttachRawMaterialToRecipeStep::make()->action($step, ['raw_material_id' => $oil->id, 'quantity_per_unit' => 0.098]);
    \App\Actions\Production\Artefact\AttachRawMaterialToRecipeStep::make()->action($step, ['raw_material_id' => $scent->id, 'quantity_per_unit' => 0.002]);

    $recipe = \App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentRecipes::recipe($first->artefact->fresh());
    expect(collect($recipe['ingredients'])->pluck('percent', 'description')->all())->toBe(['Almond oil' => 98.0, 'Lavender fragrance' => 2.0]);

    $store  = \App\Actions\Goods\ProductDevelopment\Recipe\StoreProductDevelopmentSample::make();
    $review = \App\Actions\Goods\ProductDevelopment\Recipe\ReviewProductDevelopmentSample::make();
    $sample = $store->action($first, $this->user, ['notes' => 'First try']);
    expect($sample->number)->toBe(1)
        ->and(fn () => $store->action($first->fresh(), $this->user, []))->toThrow(ValidationException::class)
        ->and(GetProductDevelopmentStageGate::run($productDevelopment->fresh())['can_move'])->toBeFalse();

    \App\Actions\Goods\ProductDevelopment\Recipe\SubmitProductDevelopmentSample::make()->action($sample->fresh(), $this->user);
    expect($sample->fresh()->status->value)->toBe('ready_for_review')
        ->and(collect($sample->fresh()->recipe['ingredients'])->pluck('code')->all())->toBe(['OIL'.$first->id, 'SCN'.$first->id])
        ->and(fn () => $review->action($sample->fresh(), $this->user, ['operation' => 'request_changes']))->toThrow(ValidationException::class);

    $review->action($sample->fresh(), $this->user, ['operation' => 'request_changes', 'comment' => 'Fragrance too weak']);
    \App\Models\Production\RecipeStepRawMaterial::where('raw_material_id', $scent->id)->update(['quantity_per_unit' => 0.003]);

    $second_sample = $store->action($first->fresh(), $this->user, []);
    \App\Actions\Goods\ProductDevelopment\Recipe\SubmitProductDevelopmentSample::make()->action($second_sample->fresh(), $this->user);
    $review->action($second_sample->fresh(), $this->user, ['operation' => 'approve']);
    expect($second_sample->number)->toBe(2)
        ->and(collect($sample->fresh()->recipe['ingredients'])->firstWhere('description', 'Lavender fragrance')['quantity'])->toEqual(0.002)
        ->and(collect($second_sample->fresh()->recipe['ingredients'])->firstWhere('description', 'Lavender fragrance')['quantity'])->toEqual(0.003);

    $maker = newGuestUser($this);
    $productDevelopment->members()->create(['user_id' => $maker->id, 'role' => 'production']);
    $jobOrders = \App\Actions\Goods\ProductDevelopment\Recipe\CreateProductDevelopmentSampleJob::make()->action($productDevelopment->fresh(), $this->user, [
        'item_ids'     => [$second->id],
        'quantity'     => 6,
        'instructions' => 'Two versions of the scent strength',
    ]);
    $jobSample = $second->samples()->firstOrFail();
    expect($jobOrders)->toHaveCount(1)
        ->and($jobOrders[0]->isTrialRun())->toBeTrue()
        ->and($jobOrders[0]->internal_notes)->toContain('Two versions of the scent strength')
        ->and($jobOrders[0]->jobOrderItems()->first()->artefact_id)->toBe($second->fresh()->artefact_id)
        ->and((float) $jobOrders[0]->jobOrderItems()->first()->quantity)->toBe(6.0)
        ->and($jobSample->job_order_id)->toBe($jobOrders[0]->id)
        ->and($jobSample->made_by_id)->toBeNull()
        ->and($jobOrders[0]->employee_id)->toBeNull()
        ->and($jobOrders[0]->isAwaitingRelease())->toBeTrue()
        ->and($jobOrders[0]->data['product_development'])->toBe($productDevelopment->code)
        ->and(collect(GetProductDevelopmentActivity::run($productDevelopment->fresh()))->pluck('sentence'))->toContain(__('Asked the production manager for trial runs of :skus', ['skus' => $second->tradeUnit->code]));

    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'formulation']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('formulation.artisans')
            ->where('formulation.skus.1.samples.0.job.waiting', true)
            ->where('formulation.skus.1.samples.0.job.status', __('Waiting for the production manager')));

    actingAs($maker);
    patch(route('grp.models.product_development.sample.submit', ['productDevelopmentSample' => $jobSample->id]))->assertRedirect();
    patch(route('grp.models.product_development.sample.review', ['productDevelopmentSample' => $jobSample->id]), ['operation' => 'approve'])->assertForbidden();

    actingAs($this->user);
    $review->action($jobSample->fresh(), $this->user, ['operation' => 'approve']);
    $productDevelopment->updateQuietly(['current_position' => ProductDevelopmentStageEnum::specsPosition()]);
    completeChecklist($productDevelopment->fresh());
    expect(\App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentRecipes::isEverySampleApproved($productDevelopment->fresh()))->toBeTrue();

    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'formulation']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('tabs.navigation.formulation')
            ->where('formulation.progress', ['done' => 2, 'total' => 2])
            ->where('formulation.skus.0.final', '02')
            ->where('formulation.skus.0.recipe_changed', false)
            ->has('formulation.skus.0.samples', 2)
            ->where('formulation.skus.0.samples.1.review_comment', 'Fragrance too weak')
            ->where('formulation.skus.1.samples.0.job.reference', $jobOrders[0]->reference)
            ->where('formulation.skus.1.samples.0.job.quantity', 6));

    \App\Models\Production\RecipeStepRawMaterial::where('raw_material_id', $scent->id)->update(['quantity_per_unit' => 0.004]);
    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'formulation']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('formulation.skus.0.recipe_changed', true));

    post(route('grp.models.product_development.comments.store', ['productDevelopment' => $productDevelopment->id]), ['body' => 'Smells right now', 'sample_id' => $second_sample->id])->assertRedirect();
    expect(get(route('grp.product_developments.json.sample_comments', ['productDevelopment' => $productDevelopment->slug, 'sample' => $second_sample->id]))->assertOk()->json('threads.0.body'))->toBe('Smells right now');

    $sourced = storeDevelopmentWithNewSkus($this, 1);
    get(route('grp.product_developments.show', [$sourced->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->missing('tabs.navigation.formulation'));
});

test('an in-house SKU is formulated in named stages, each with its own trial runs and proposed artisan, and is approved only when every stage is, HELP-4780', function () {
    [$productDevelopment, $production] = inHouseDevelopment($this);
    $item         = $productDevelopment->items()->with('tradeUnit')->orderBy('id')->firstOrFail();
    $organisation = $production->organisation;
    $artisan      = \App\Actions\HumanResources\Employee\StoreEmployee::make()->action($organisation, [
        ...\App\Models\HumanResources\Employee::factory()->make(['organisation_id' => $organisation->id])->toArray(),
        'worker_number'   => 'W'.uniqid(),
        'alias'           => 'Alias '.uniqid(),
        'type'            => \App\Enums\HumanResources\Employee\EmployeeTypeEnum::EMPLOYEE,
        'employment_type' => \App\Enums\HumanResources\Employee\EmploymentTypeEnum::FULL_TIME,
        'state'           => \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING,
    ]);
    $recipes = \App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentRecipes::class;
    $blend   = $recipes::formulations($item)->first();
    $blend->update(['name' => 'Essential oil blend', 'type' => 'base_blend']);

    post(route('grp.models.product_development.item.formulation.store', ['productDevelopmentItem' => $item->id]), ['name' => 'Final product', 'artisan_id' => $artisan->id, 'type' => 'finished_product'])->assertRedirect()->assertSessionHasNoErrors();
    $final = $item->formulations()->where('position', 2)->firstOrFail();
    expect($final->name)->toBe('Final product')->and($final->artisan_id)->toBe($artisan->id)
        ->and($recipes::currentFormulation($item->fresh())->id)->toBe($blend->id);

    $store     = \App\Actions\Goods\ProductDevelopment\Recipe\StoreProductDevelopmentSample::make();
    $submit    = \App\Actions\Goods\ProductDevelopment\Recipe\SubmitProductDevelopmentSample::make();
    $review    = \App\Actions\Goods\ProductDevelopment\Recipe\ReviewProductDevelopmentSample::make();
    expect(fn () => $store->action($item->fresh(), $this->user, ['product_development_formulation_id' => $final->id]))->toThrow(ValidationException::class);
    $blendRun  = $store->action($item->fresh(), $this->user, []);
    $submit->action($blendRun->fresh(), $this->user);
    $review->action($blendRun->fresh(), $this->user, ['operation' => 'approve']);
    expect($blendRun->product_development_formulation_id)->toBe($blend->id)
        ->and($recipes::approvedItemCount($productDevelopment->fresh()))->toBe(0)
        ->and($recipes::currentFormulation($item->fresh())->id)->toBe($final->id);

    $jobOrder = \App\Actions\Goods\ProductDevelopment\Recipe\CreateProductDevelopmentSampleJob::make()->action($productDevelopment->fresh(), $this->user, ['item_ids' => [$item->id], 'quantity' => 2])[0];
    $finalRun = $item->samples()->where('number', 2)->firstOrFail();
    expect($finalRun->product_development_formulation_id)->toBe($final->id)
        ->and($jobOrder->employee_id)->toBeNull()
        ->and($jobOrder->data['proposed_employee_id'])->toBe($artisan->id)
        ->and($jobOrder->internal_notes)->toContain('Final product');

    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'formulation']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('formulation.skus.0.formulations', 2)
            ->where('formulation.skus.0.formulations.0.approved', '01')
            ->where('formulation.skus.0.formulations.1.artisan', $artisan->contact_name)
            ->where('formulation.skus.0.formulations.1.assignment.value', 'pending_approval')
            ->where('formulation.skus.0.formulations.1.can_delete', false)
            ->where('formulation.skus.0.samples.0.formulation_id', $final->id)
            ->where('formulation.skus.0.final', null)
            ->where('formulation.progress.done', 0));

    delete(route('grp.models.product_development.formulation.delete', ['productDevelopmentFormulation' => $final->id]))->assertSessionHasErrors('formulation');

    $submit->action($finalRun->fresh(), $this->user);
    $review->action($finalRun->fresh(), $this->user, ['operation' => 'approve']);
    expect($recipes::approvedItemCount($productDevelopment->fresh()))->toBe(1);

    patch(route('grp.models.product_development.formulation.update', ['productDevelopmentFormulation' => $final->id]), ['name' => 'Shower steamer', 'artisan_id' => null])->assertRedirect();
    expect($final->fresh()->name)->toBe('Shower steamer')->and($final->fresh()->artisan_id)->toBeNull();

    post(route('grp.models.product_development.item.formulation.store', ['productDevelopmentItem' => $item->id]), ['name' => 'Fragrance strength'])->assertRedirect();
    $extra = $item->formulations()->where('name', 'Fragrance strength')->firstOrFail();
    expect($extra->position)->toBe(2)
        ->and($final->fresh()->position)->toBe(3)
        ->and($recipes::approvedItemCount($productDevelopment->fresh()))->toBe(0);
    delete(route('grp.models.product_development.formulation.delete', ['productDevelopmentFormulation' => $extra->id]))->assertRedirect()->assertSessionHasNoErrors();
    expect($recipes::approvedItemCount($productDevelopment->fresh()))->toBe(1)
        ->and($recipes::finalSample($item->fresh())->id)->toBe($finalRun->id);

    $productDevelopment->updateQuietly(['current_position' => ProductDevelopmentStageEnum::specsPosition() + 1]);
    post(route('grp.models.product_development.item.formulation.store', ['productDevelopmentItem' => $item->id]), ['name' => 'Too late'])->assertSessionHasErrors('name');
});

test('a blend stage is made on its own artefact, becomes an ingredient once approved, and the finished product stage gives the production formula, HELP-4800', function () {
    [$productDevelopment, $production] = inHouseDevelopment($this, 1);
    $item    = $productDevelopment->items()->with(['tradeUnit', 'artefact'])->firstOrFail();
    $recipes = \App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentRecipes::class;
    $first   = $recipes::formulations($item)->first();
    expect($first->type->value)->toBe('finished_product');

    post(route('grp.models.product_development.item.formulation.store', ['productDevelopmentItem' => $item->id]), ['name' => 'Shower steamer', 'type' => 'finished_product'])->assertSessionHasErrors('type');
    patch(route('grp.models.product_development.formulation.update', ['productDevelopmentFormulation' => $first->id]), ['name' => 'EO Blend', 'type' => 'base_blend', 'brief' => 'Citrus blend with mandarin and lime'])->assertRedirect()->assertSessionHasNoErrors();
    expect($recipes::finalOf($item->formulations()->get(), collect()))->toBeNull();
    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'formulation']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('formulation.skus.0.has_finished_stage', false)
            ->where('formulation.skus.0.progress.final_status.label', __('No finished product stage')));
    post(route('grp.models.product_development.item.formulation.store', ['productDevelopmentItem' => $item->id]), ['name' => 'Shower steamer', 'type' => 'finished_product', 'brief' => 'The steamer with the blend'])->assertRedirect()->assertSessionHasNoErrors();
    $finished = $item->formulations()->where('position', 2)->firstOrFail();

    post(route('grp.models.product_development.item.formulation.store', ['productDevelopmentItem' => $item->id]), ['name' => 'Citrus accord', 'type' => 'intermediate'])->assertRedirect()->assertSessionHasNoErrors();
    $accord = $item->formulations()->where('name', 'Citrus accord')->firstOrFail();
    expect($accord->position)->toBe(2)->and($finished->fresh()->position)->toBe(3);
    patch(route('grp.models.product_development.formulation.update', ['productDevelopmentFormulation' => $accord->id]), ['type' => 'finished_product'])->assertSessionHasErrors('type');
    post(route('grp.models.product_development.formulation.artefact', ['productDevelopmentFormulation' => $accord->id]))->assertRedirect()->assertSessionHasNoErrors();
    expect($accord->fresh()->artefact?->code)->toBe($item->tradeUnit->code.'-S2')
        ->and(\App\Models\Production\RawMaterial::where('artefact_id', $accord->fresh()->artefact_id)->exists())->toBeFalse();
    post(route('grp.models.product_development.formulation.artefact', ['productDevelopmentFormulation' => $accord->id]))->assertSessionHasErrors('formulation');
    post(route('grp.models.product_development.formulation.artefact', ['productDevelopmentFormulation' => $finished->id]))->assertSessionHasErrors('formulation');
    delete(route('grp.models.product_development.formulation.delete', ['productDevelopmentFormulation' => $accord->id]))->assertRedirect()->assertSessionHasNoErrors();
    expect($finished->fresh()->position)->toBe(2);

    $blendJob    = \App\Actions\Goods\ProductDevelopment\Recipe\CreateProductDevelopmentSampleJob::make()->action($productDevelopment->fresh(), $this->user, ['item_ids' => [$item->id], 'quantity' => 1])[0];
    $blendSample = $item->samples()->where('number', 1)->firstOrFail();
    $blendArtefact = $first->fresh()->artefact;
    expect($blendArtefact)->not->toBeNull()
        ->and($blendArtefact->code)->toBe($item->tradeUnit->code.'-S1')
        ->and($blendArtefact->id)->not->toBe($item->artefact_id)
        ->and($blendArtefact->state->value)->toBe('in_process')
        ->and($blendJob->jobOrderItems()->first()->artefact_id)->toBe($blendArtefact->id)
        ->and($blendSample->artefact_id)->toBe($blendArtefact->id)
        ->and($blendSample->workingArtefact()->id)->toBe($blendArtefact->id);

    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'formulation']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('formulation.skus.0.formulations.0.type.value', 'base_blend')
            ->where('formulation.skus.0.formulations.0.brief', 'Citrus blend with mandarin and lime')
            ->where('formulation.skus.0.formulations.0.artefact.code', $blendArtefact->code)
            ->where('formulation.skus.0.formulations.0.is_current', true)
            ->where('formulation.skus.0.formulations.1.artefact.code', $item->artefact->code)
            ->where('formulation.skus.0.samples.0.artefact', $blendArtefact->code)
            ->where('formulation.skus.0.samples.0.waiting_days', 0)
            ->where('formulation.skus.0.progress.stages', 2)
            ->where('formulation.skus.0.progress.awaiting', 1)
            ->where('formulation.skus.0.progress.artefacts', 2)
            ->where('formulation.skus.0.has_finished_stage', true));
    expect(\App\Actions\Production\Artefact\UI\GetArtefactShowcase::run($blendArtefact)['product_developments'][0]['stage'])->toBe('EO Blend');

    \App\Actions\Goods\ProductDevelopment\Recipe\SubmitProductDevelopmentSample::make()->action($blendSample->fresh(), $this->user);
    \App\Actions\Goods\ProductDevelopment\Recipe\ReviewProductDevelopmentSample::make()->action($blendSample->fresh(), $this->user, ['operation' => 'approve']);
    $ingredient = \App\Models\Production\RawMaterial::where('artefact_id', $blendArtefact->id)->first();
    expect($ingredient?->type->value)->toBe('intermediate');
    patch(route('grp.models.product_development.formulation.update', ['productDevelopmentFormulation' => $first->id]), ['type' => 'intermediate'])->assertSessionHasErrors('type');

    \App\Actions\Production\Artefact\AttachRawMaterialToRecipeStep::make()->action(\App\Models\Production\ArtefactManufactureTask::where('artefact_id', $item->artefact_id)->firstOrFail(), ['raw_material_id' => $ingredient->id, 'quantity_per_unit' => 0.02]);
    $finishedJob = \App\Actions\Goods\ProductDevelopment\Recipe\CreateProductDevelopmentSampleJob::make()->action($productDevelopment->fresh(), $this->user, ['item_ids' => [$item->id], 'quantity' => 1])[0];
    $finishedSample = $item->samples()->where('number', 2)->firstOrFail();
    expect($finishedSample->product_development_formulation_id)->toBe($finished->id)
        ->and($finishedSample->artefact_id)->toBe($item->artefact_id)
        ->and($finishedJob->jobOrderItems()->first()->artefact_id)->toBe($item->artefact_id);

    \App\Actions\Goods\ProductDevelopment\Recipe\SubmitProductDevelopmentSample::make()->action($finishedSample->fresh(), $this->user);
    \App\Actions\Goods\ProductDevelopment\Recipe\ReviewProductDevelopmentSample::make()->action($finishedSample->fresh(), $this->user, ['operation' => 'approve']);
    expect($recipes::finalSample($item->fresh())->id)->toBe($finishedSample->id)
        ->and($recipes::approvedItemCount($productDevelopment->fresh()))->toBe(1)
        ->and(\App\Models\Production\RawMaterial::where('artefact_id', $item->artefact_id)->exists())->toBeFalse();

    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'formulation']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('formulation.skus.0.formulations.0.in_finished_recipe', true)
            ->where('formulation.skus.0.final', '02')
            ->where('formulation.skus.0.progress.final_status.label', __('Approved for production'))
            ->where('formulation.progress.done', 1));
    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'compliance']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('compliance.skus.0.formulation.complete', true)
            ->has('compliance.skus.0.formulation.stages', 2)
            ->where('compliance.skus.0.formulation.stages.0.artefact', $blendArtefact->code)
            ->where('compliance.skus.0.formulation.stages.1.is_finished', true)
            ->where('compliance.skus.0.formulation.stages.1.number', '02'));


    [$legacy] = inHouseDevelopment($this, 1);
    $legacyItem  = $legacy->items()->with('tradeUnit')->firstOrFail();
    $legacyStage = $recipes::formulations($legacyItem)->first();
    $mandarin    = \App\Actions\Production\RawMaterial\StoreRawMaterial::make()->action($legacyItem->artefact->production, ['type' => 'stock', 'code' => 'MAND'.$legacyItem->id, 'description' => 'Mandarin oil', 'unit' => 'kilogram']);
    \App\Actions\Production\Artefact\AttachRawMaterialToRecipeStep::make()->action(\App\Models\Production\ArtefactManufactureTask::where('artefact_id', $legacyItem->artefact_id)->firstOrFail(), ['raw_material_id' => $mandarin->id, 'quantity_per_unit' => 0.05]);
    $legacyRun   = \App\Actions\Goods\ProductDevelopment\Recipe\StoreProductDevelopmentSample::make()->action($legacyItem, $this->user, []);
    \App\Actions\Goods\ProductDevelopment\Recipe\SubmitProductDevelopmentSample::make()->action($legacyRun->fresh(), $this->user);
    \App\Actions\Goods\ProductDevelopment\Recipe\ReviewProductDevelopmentSample::make()->action($legacyRun->fresh(), $this->user, ['operation' => 'approve']);
    $legacyStage->update(['type' => 'base_blend']);
    expect($legacyRun->fresh()->artefact_id)->toBe($legacyItem->artefact_id);
    get(route('grp.product_developments.show', [$legacy->slug, 'tab' => 'formulation']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('formulation.skus.0.formulations.0.artefact', null)
            ->where('formulation.skus.0.formulations.0.can_create_artefact', true));
    $legacyArtefact = \App\Actions\Goods\ProductDevelopment\Recipe\CreateProductDevelopmentFormulationArtefact::make()->action($legacyStage->fresh());
    expect($legacyStage->fresh()->artefact_id)->toBe($legacyArtefact->id)
        ->and(\App\Models\Production\RawMaterial::where('artefact_id', $legacyArtefact->id)->exists())->toBeFalse()
        ->and($legacyRun->fresh()->artefact_id)->toBe($legacyItem->artefact_id)
        ->and($recipes::recipe($legacyArtefact)['ingredients'])->toBe([]);
    get(route('grp.product_developments.show', [$legacy->slug, 'tab' => 'formulation']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('formulation.skus.0.formulations.0.approved_recipe.ingredients.0.code', 'MAND'.$legacyItem->id));
});

test('a stage changes type while its trial run is being made, but only becomes the finished product when that run is on the SKU artefact, HELP-4838', function () {
    [$productDevelopment] = inHouseDevelopment($this, 1);
    $item    = $productDevelopment->items()->with(['tradeUnit', 'artefact'])->firstOrFail();
    $stage   = \App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentRecipes::formulations($item)->first();
    $update  = fn (array $data) => patch(route('grp.models.product_development.formulation.update', ['productDevelopmentFormulation' => $stage->id]), $data);

    \App\Actions\Goods\ProductDevelopment\Recipe\CreateProductDevelopmentSampleJob::make()->action($productDevelopment->fresh(), $this->user, ['item_ids' => [$item->id], 'quantity' => 1]);
    $run = $item->samples()->where('number', 1)->firstOrFail();
    expect($run->status->value)->toBe('in_progress')->and($run->artefact_id)->toBe($item->artefact_id);

    $mandarin = \App\Actions\Production\RawMaterial\StoreRawMaterial::make()->action($item->artefact->production, ['type' => 'stock', 'code' => 'MAND'.$item->id, 'description' => 'Mandarin oil', 'unit' => 'kilogram']);
    \App\Actions\Production\Artefact\AttachRawMaterialToRecipeStep::make()->action(\App\Models\Production\ArtefactManufactureTask::where('artefact_id', $item->artefact_id)->firstOrFail(), ['raw_material_id' => $mandarin->id, 'quantity_per_unit' => 0.05]);

    $update(['name' => 'EO Fragrance Blend', 'type' => 'base_blend'])->assertRedirect()->assertSessionHasNoErrors();
    expect($stage->fresh()->type->value)->toBe('base_blend')->and($run->fresh()->artefact_id)->toBe($item->artefact_id);
    $update(['type' => 'finished_product'])->assertSessionHasNoErrors();
    $update(['type' => 'base_blend'])->assertSessionHasNoErrors();
    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'formulation']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('formulation.skus.0.formulations.0.can_create_artefact', false));
    post(route('grp.models.product_development.formulation.artefact', ['productDevelopmentFormulation' => $stage->id]))->assertSessionHasErrors('formulation');

    \App\Actions\Goods\ProductDevelopment\Recipe\SubmitProductDevelopmentSample::make()->action($run->fresh(), $this->user);
    \App\Actions\Goods\ProductDevelopment\Recipe\ReviewProductDevelopmentSample::make()->action($run->fresh(), $this->user, ['operation' => \App\Actions\Goods\ProductDevelopment\Recipe\ReviewProductDevelopmentSample::REQUEST_CHANGES, 'comment' => 'Less mandarin']);
    $nextRun  = \App\Actions\Goods\ProductDevelopment\Recipe\StoreProductDevelopmentSample::make()->action($item->fresh(), $this->user, ['product_development_formulation_id' => $stage->id]);
    $artefact = $stage->fresh()->artefact;
    expect($nextRun->artefact_id)->toBe($artefact->id)
        ->and(\App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentRecipes::recipe($artefact)['ingredients'])->toBe([])
        ->and(collect(\App\Actions\Goods\ProductDevelopment\Recipe\RecordTrialRunFormulation::formFormulation($nextRun->fresh(), null)['lines'])->pluck('percent', 'code')->all())->toEqual(['MAND'.$item->id => 100.0]);
    $update(['type' => 'intermediate'])->assertSessionHasNoErrors();
    $update(['type' => 'finished_product'])->assertSessionHasErrors('type');
});

test('a trial run a development asks for shows the artisan the development, and its first step is the formulation, which the development keeps, HELP-4545', function () {
    [$productDevelopment, $production] = inHouseDevelopment($this, 1);
    $item                              = $productDevelopment->items()->with(['artefact', 'tradeUnit'])->firstOrFail();
    $productDevelopment->updateQuietly(['brief' => 'A calming bath oil for the evening']);
    $item->update(['brief' => 'Lavender, 100 ml bottle']);
    $step  = \App\Models\Production\ArtefactManufactureTask::where('artefact_id', $item->artefact_id)->firstOrFail();
    $oil   = \App\Actions\Production\RawMaterial\StoreRawMaterial::make()->action($production, ['type' => 'stock', 'code' => 'FOIL'.$item->id, 'description' => 'Almond oil', 'unit' => 'kilogram']);
    $scent = \App\Actions\Production\RawMaterial\StoreRawMaterial::make()->action($production, ['type' => 'stock', 'code' => 'FSCN'.$item->id, 'description' => 'Lavender fragrance', 'unit' => 'kilogram']);
    \App\Actions\Production\Artefact\AttachRawMaterialToRecipeStep::make()->action($step, ['raw_material_id' => $oil->id, 'quantity_per_unit' => 0.1]);

    $jobOrder = \App\Actions\Goods\ProductDevelopment\Recipe\CreateProductDevelopmentSampleJob::make()->action($productDevelopment->fresh(), $this->user, ['item_ids' => [$item->id], 'quantity' => 4])[0];
    \App\Actions\Production\JobOrder\ConfirmJobOrder::make()->action($jobOrder);
    $task   = $jobOrder->jobOrderItems()->firstOrFail()->tasks()->firstOrFail();
    $sample = $item->samples()->firstOrFail();

    $brief = get(route('grp.json.production.job_order.trial_run_brief', ['jobOrder' => $jobOrder->id]))->assertOk()->json('brief');
    expect($brief['development']['code'])->toBe($productDevelopment->code)
        ->and($brief['sku']['code'])->toBe($item->tradeUnit->code)
        ->and($brief['trial_run'])->toBe('01')
        ->and($brief['brief'])->toBe(['development' => 'A calming bath oil for the evening', 'sku' => 'Lavender, 100 ml bottle', 'stage' => ['name' => __('Formulation'), 'type' => __('Finished product'), 'brief' => null, 'artefact' => $item->artefact->code]])
        ->and($brief['formulation'])->toBeNull()
        ->and($brief['form']['steps'][0]['id'])->toBe($step->id)
        ->and(collect($brief['form']['steps'][0]['raw_materials'])->pluck('code')->all())->toBe(['FOIL'.$item->id])
        ->and(fn () => \App\Actions\Production\ManufactureTaskSession\StartManufactureTaskSession::make()->action($this->user, $task->fresh()))
        ->toThrow(ValidationException::class, 'Record the formulation of this trial run first');

    $floorTask = collect(get(route('grp.org.productions.show.floor', [$production->organisation->slug, $production->slug]))->viewData('page')['props']['tasks'])->firstWhere('id', $task->id);
    expect($floorTask['trial_run']['needs_formulation'])->toBeTrue()
        ->and($floorTask['trial_run']['brief_route']['parameters'])->toBe(['jobOrder' => $jobOrder->id]);

    $record = fn (array $lines, ?string $notes = null) => post(route('grp.models.job-order.trial_run_formulation', ['jobOrder' => $jobOrder->id]), ['steps' => [['recipe_step_id' => $step->id, 'raw_materials' => $lines]], 'notes' => $notes]);
    $record([])->assertSessionHasErrors('formulation');
    $record([['raw_material_id' => $scent->id, 'quantity_per_unit' => 0]])->assertSessionHasErrors('steps.0.raw_materials.0.quantity_per_unit');
    $sample->update(['notes' => 'Try a stronger scent']);
    $record([['raw_material_id' => $oil->id, 'quantity_per_unit' => 0.097], ['raw_material_id' => $scent->id, 'quantity_per_unit' => 0.003]], '3% lavender')->assertRedirect()->assertSessionHasNoErrors();

    $formulation = $jobOrder->fresh()->data['formulation'];
    expect(collect($formulation['recipe']['ingredients'])->pluck('percent', 'code')->all())->toEqual(['FOIL'.$item->id => 97.0, 'FSCN'.$item->id => 3.0])
        ->and($formulation['notes'])->toBe('3% lavender')
        ->and($formulation['recorded_by_id'])->toBe($this->user->id)
        ->and($sample->fresh()->recipe)->toBe($formulation['recipe'])
        ->and($sample->fresh()->notes)->toBe("Try a stronger scent\n\n3% lavender")
        ->and(\App\Models\Production\RecipeStepRawMaterial::where('artefact_manufacture_task_id', $step->id)->pluck('quantity_per_unit', 'raw_material_id')->map(fn ($quantity) => (float) $quantity)->all())->toEqual([$oil->id => 0.097, $scent->id => 0.003])
        ->and(collect(GetProductDevelopmentActivity::run($productDevelopment->fresh()))->pluck('sentence'))->toContain(__('Recorded the formulation of :sample in :job_order', ['sample' => $item->tradeUnit->code.' trial run 01', 'job_order' => $jobOrder->reference]));

    $record([['raw_material_id' => $oil->id, 'quantity_per_unit' => 0.097], ['raw_material_id' => $scent->id, 'quantity_per_unit' => 0.003]], '3% lavender, stirred longer')->assertSessionHasNoErrors();
    expect($sample->fresh()->notes)->toBe("Try a stronger scent\n\n3% lavender, stirred longer");
    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'formulation']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('formulation.skus.0.samples.0.notes', "Try a stronger scent\n\n3% lavender, stirred longer"));

    $brief = get(route('grp.json.production.job_order.trial_run_brief', ['jobOrder' => $jobOrder->id]))->json('brief');
    expect($brief['formulation']['notes'])->toBe('3% lavender, stirred longer')
        ->and(collect($brief['formulation']['recipe']['steps'][0]['raw_materials'])->pluck('code')->all())->toBe(['FOIL'.$item->id, 'FSCN'.$item->id]);

    $session = \App\Actions\Production\ManufactureTaskSession\StartManufactureTaskSession::make()->action($this->user, $task->fresh());
    expect($session->state)->toBe(\App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum::OPEN);
    $session->update(['state' => \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum::VOIDED]);

    $alreadyMade = \App\Actions\Production\JobOrder\StoreTrialRunJobOrder::make()->action($production, ['artefact_id' => $item->artefact_id, 'quantity' => 2, 'product_development' => $productDevelopment->code]);
    $madeTask    = $alreadyMade->jobOrderItems()->firstOrFail()->tasks()->firstOrFail();
    expect(\App\Actions\Goods\ProductDevelopment\Recipe\RecordTrialRunFormulation::isNeededToStart($alreadyMade))->toBeTrue();
    $session->replicate()->fill(['job_order_item_task_id' => $madeTask->id, 'job_order_id' => $alreadyMade->id, 'state' => \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum::CLOSED])->save();
    expect(\App\Actions\Goods\ProductDevelopment\Recipe\RecordTrialRunFormulation::isNeededToStart($alreadyMade->fresh()))->toBeFalse();

    \App\Models\Production\RecipeStepRawMaterial::where('raw_material_id', $scent->id)->update(['quantity_per_unit' => 0.005]);
    \App\Actions\Goods\ProductDevelopment\Recipe\SubmitProductDevelopmentSample::make()->action($sample->fresh(), $this->user);
    expect(collect($sample->fresh()->recipe['ingredients'])->firstWhere('code', 'FSCN'.$item->id)['quantity'])->toEqual(0.003);
    $record([['raw_material_id' => $oil->id, 'quantity_per_unit' => 0.097], ['raw_material_id' => $scent->id, 'quantity_per_unit' => 0.004]])->assertSessionHasNoErrors();
    expect(collect($sample->fresh()->recipe['ingredients'])->firstWhere('code', 'FSCN'.$item->id)['quantity'])->toEqual(0.004);
    \App\Actions\Goods\ProductDevelopment\Recipe\ReviewProductDevelopmentSample::make()->action($sample->fresh(), $this->user, ['operation' => 'approve']);
    $record([['raw_material_id' => $oil->id, 'quantity_per_unit' => 0.09]])->assertSessionHasErrors(['formulation' => \App\Actions\Goods\ProductDevelopment\Recipe\RecordTrialRunFormulation::reviewedMessage()]);
    expect(get(route('grp.json.production.job_order.trial_run_brief', ['jobOrder' => $jobOrder->id]))->json('brief.form'))->toBeNull();

    $concept = StoreProductDevelopmentDesignVersion::make()->action($productDevelopment, $this->user, ['round' => 'concept']);
    \App\Actions\Goods\ProductDevelopment\Design\UploadProductDevelopmentDesignArtwork::make()->action($concept, $this->user, ['file' => UploadedFile::fake()->image('concept.jpg')]);
    SubmitProductDevelopmentDesignVersion::make()->action($concept->fresh(), $this->user);
    $conceptUrl = get(route('grp.json.production.job_order.trial_run_brief', ['jobOrder' => $jobOrder->id]))->json('brief.concept.upload.url');
    expect($conceptUrl)->not->toBeNull();

    $artisan = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id, 'status' => true]);
    actingAsUserWithOnlyPermissions($artisan, ["productions_operations.{$production->id}.view"]);
    expect(get(route('grp.json.production.job_order.trial_run_brief', ['jobOrder' => $jobOrder->id]))->assertOk()->json('brief.form'))->toBeNull();
    $record([['raw_material_id' => $oil->id, 'quantity_per_unit' => 0.09]])->assertForbidden();
    get($conceptUrl)->assertOk();

    $outsider = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id, 'status' => true]);
    actingAsUserWithOnlyPermissions($outsider, []);
    get($conceptUrl)->assertNotFound();
    get(route('grp.json.production.job_order.trial_run_brief', ['jobOrder' => $jobOrder->id]))->assertForbidden();
    actingAs($this->user);
});

test('in-house SKUs get packaging and components with their own approval, shown to compliance with materials and documents and on the buyer\'s list with what is left to order, HELP-4192', function () {
    [$productDevelopment] = inHouseDevelopment($this);
    [$first, $second]     = $productDevelopment->items()->orderBy('id')->get()->all();
    $suffix               = Str::upper(Str::random(5));
    $bottle               = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, ['code' => 'BTL-'.$suffix, 'name' => 'Glass bottle 100ml']);
    $pump                 = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, ['code' => 'PMP-'.$suffix, 'name' => 'Pump']);
    $cap                  = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, ['code' => 'CAP-'.$suffix, 'name' => 'Cap']);
    \App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($bottle, ['compliance' => ['material_composition' => ['text' => 'Glass 100%', 'materials' => [['material' => 'Glass', 'percentage' => 100]]]]]);

    $store = \App\Actions\Goods\ProductDevelopment\Recipe\StoreProductDevelopmentComponent::make();
    $store->action($first, ['trade_unit_id' => $bottle->id, 'quantity' => 500]);
    $store->action($second, ['trade_unit_id' => $bottle->id, 'quantity' => 300]);
    $pumpOnFirst = $store->action($first, ['trade_unit_id' => $pump->id, 'quantity' => 500, 'note' => 'Black']);
    expect(fn () => $store->action($first->fresh(), ['trade_unit_id' => $bottle->id, 'quantity' => 1]))->toThrow(ValidationException::class)
        ->and(fn () => $store->action($first->fresh(), ['trade_unit_id' => $first->trade_unit_id, 'quantity' => 1]))->toThrow(ValidationException::class)
        ->and(fn () => $store->action(storeDevelopmentWithNewSkus($this, 1)->items()->first(), ['trade_unit_id' => $cap->id, 'quantity' => 1]))->toThrow(ValidationException::class);

    \App\Actions\Goods\ProductDevelopment\Recipe\ApproveProductDevelopmentComponent::make()->action($pumpOnFirst, $this->user, ['approved' => true]);
    expect($pumpOnFirst->fresh()->status->value)->toBe('approved');
    $replaced = \App\Actions\Goods\ProductDevelopment\Recipe\UpdateProductDevelopmentComponent::make()->action($pumpOnFirst->fresh(), ['trade_unit_id' => $cap->id, 'quantity' => 600]);
    expect($replaced->status->value)->toBe('pending')
        ->and($replaced->approved_by_id)->toBeNull()
        ->and((float) $replaced->quantity)->toBe(600.0);

    $maker = newGuestUser($this);
    $productDevelopment->members()->create(['user_id' => $maker->id, 'role' => 'production']);
    actingAs($maker);
    patch(route('grp.models.product_development.component.approval', ['productDevelopmentComponent' => $replaced->id]), ['approved' => true])->assertForbidden();
    patch(route('grp.models.product_development.component.update', ['productDevelopmentComponent' => $replaced->id]), ['quantity' => 650])->assertRedirect();
    get(route('grp.product_developments.json.search', ['scope' => 'trade_units', 'product_development' => $productDevelopment->id, 'q' => 'BTL-'.$suffix]))
        ->assertOk()
        ->assertJsonFragment(['code' => 'BTL-'.$suffix, 'url' => route('grp.trade_units.units.show', $bottle->slug)]);

    actingAs($this->user);
    $bottleRows = $productDevelopment->components()->where('trade_unit_id', $bottle->id)->get();
    $bottleRows->each(fn ($component) => \App\Actions\Goods\ProductDevelopment\Recipe\ApproveProductDevelopmentComponent::make()->action($component, $this->user, ['approved' => true]));

    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'buyers_list']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('buyers_list.rows', 2)
            ->where('buyers_list.rows', fn ($rows) => collect($rows)->firstWhere('code', 'BTL-'.$suffix)['required'] == 800
                && collect($rows)->firstWhere('code', 'BTL-'.$suffix)['approved'] === true
                && collect($rows)->firstWhere('code', 'BTL-'.$suffix)['can_confirm'] === true
                && collect($rows)->firstWhere('code', 'BTL-'.$suffix)['skus'] === [$first->tradeUnit->code, $second->tradeUnit->code]
                && collect($rows)->firstWhere('code', 'CAP-'.$suffix)['approved'] === false
                && collect($rows)->firstWhere('code', 'CAP-'.$suffix)['can_confirm'] === false)
            ->where('buyers_list.totals', ['components' => 2, 'approved' => 1, 'confirmed' => 0, 'covered' => 0]));

    $confirm = \App\Actions\Goods\ProductDevelopment\Recipe\ConfirmProductDevelopmentComponentPurchase::make();
    expect(fn () => $confirm->action($productDevelopment, $this->user, ['trade_unit_id' => $cap->id, 'confirmed' => true]))->toThrow(ValidationException::class);
    patch(route('grp.models.product_development.component_purchase', ['productDevelopment' => $productDevelopment->id]), ['trade_unit_id' => $bottle->id, 'confirmed' => true, 'note' => 'PO 1234'])->assertRedirect();
    expect($productDevelopment->components()->where('trade_unit_id', $bottle->id)->whereNotNull('purchase_confirmed_at')->count())->toBe(2)
        ->and($productDevelopment->components()->where('trade_unit_id', $bottle->id)->value('purchase_note'))->toBe('PO 1234');
    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'buyers_list']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('buyers_list.totals.confirmed', 1));

    actingAs($maker);
    patch(route('grp.models.product_development.component_purchase', ['productDevelopment' => $productDevelopment->id]), ['trade_unit_id' => $bottle->id, 'confirmed' => false])->assertForbidden();
    actingAs($this->user);

    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'compliance']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('compliance.in_house', true)
            ->where('compliance.skus.0.formulation', null)
            ->where('compliance.skus.0.components', fn ($components) => collect($components)->firstWhere('code', 'BTL-'.$suffix)['materials'] === ['Glass 100%']
                && collect($components)->firstWhere('code', 'BTL-'.$suffix)['missing'] === ['Documents']
                && collect($components)->firstWhere('code', 'CAP-'.$suffix)['missing'] === ['Material', 'Documents']));

    \App\Actions\Goods\ProductDevelopment\Recipe\DeleteProductDevelopmentComponent::make()->action($replaced->fresh());
    expect($first->components()->count())->toBe(1);

    $sourced = storeDevelopmentWithNewSkus($this, 1);
    get(route('grp.product_developments.show', [$sourced->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->missing('tabs.navigation.buyers_list'));
});

test('components picked on the create form of an in-house development go on every SKU, pending approval, HELP-4192', function () {
    $suffix     = Str::upper(Str::random(5));
    $production = \App\Actions\Production\Production\StoreProduction::make()->action(createOrganisation(), ['code' => 'CF'.$suffix, 'name' => 'Kitchen '.$suffix]);
    $bottle     = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, ['code' => 'FGDB-'.$suffix, 'name' => 'Frosted glass bottle']);
    $pump       = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, ['code' => 'GBOT-'.$suffix, 'name' => 'Plastic pump']);
    $payload    = [
        'name'          => 'Room sprays '.$suffix,
        'kind'          => 'recipe',
        'production_id' => $production->id,
        'type'          => 'new',
        'members'       => [['user_id' => $this->user->id, 'role' => 'buyer']],
        'items'         => [['code' => 'RS-'.$suffix.'-1', 'name' => 'Room spray 1'], ['code' => 'RS-'.$suffix.'-2', 'name' => 'Room spray 2']],
    ];

    post(route('grp.models.product_development.store'), [...$payload, 'components' => [['trade_unit_id' => $bottle->id, 'quantity' => 500], ['trade_unit_id' => $bottle->id, 'quantity' => 10]]])
        ->assertSessionHasErrors('components.1.trade_unit_id');

    post(route('grp.models.product_development.store'), [...$payload, 'components' => [
        ['trade_unit_id' => $bottle->id, 'quantity' => 500, 'note' => 'Main bottle'],
        ['trade_unit_id' => $pump->id, 'quantity' => 500],
    ]])->assertRedirect();

    $productDevelopment = ProductDevelopment::where('name', 'Room sprays '.$suffix)->firstOrFail();
    expect($productDevelopment->components()->count())->toBe(4)
        ->and($productDevelopment->components()->where('status', 'pending')->count())->toBe(4)
        ->and($productDevelopment->items()->get()->every(fn ($item) => $item->components()->pluck('trade_unit_id')->sort()->values()->all() === collect([$bottle->id, $pump->id])->sort()->values()->all()))->toBeTrue()
        ->and($productDevelopment->components()->where('trade_unit_id', $bottle->id)->value('note'))->toBe('Main bottle');
});

test('the developments list filters by kind, and an artefact made for an in-house development links back to it', function () {
    [$productDevelopment] = inHouseDevelopment($this, 1);
    $sourced              = storeDevelopmentWithNewSkus($this, 1);

    get(route('grp.product_developments.index', ['filter' => ['kind' => 'recipe']]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('filterBar.options.kind', ['product' => 'Sourced product', 'recipe' => 'In-house production'])
            ->where('data.data', fn ($rows) => collect($rows)->pluck('code')->contains($productDevelopment->code) && !collect($rows)->pluck('code')->contains($sourced->code)));

    $artefact = $productDevelopment->items()->firstOrFail()->artefact;
    expect(\App\Actions\Production\Artefact\UI\GetArtefactShowcase::run($artefact)['product_developments'])->toBe([[
        'code'  => $productDevelopment->code,
        'name'  => $productDevelopment->name,
        'stage' => null,
        'route' => ['name' => 'grp.product_developments.show', 'parameters' => ['productDevelopment' => $productDevelopment->slug, 'tab' => 'formulation']],
    ]]);
});

test('the agent fills in materials, saved in the trade unit compliance, and the net volume, which reaches the label, HELP-4203 HELP-4204', function () {
    $productDevelopment = storeDevelopmentWithNewSkus($this, 1);
    $item               = $productDevelopment->items()->firstOrFail();
    $tradeUnit          = $item->tradeUnit;
    \App\Actions\Goods\TradeUnit\UpdateTradeUnit::make()->action($tradeUnit, ['compliance' => ['regulatory_category' => 'General product']]);
    $row  = fn (ProductDevelopmentTargetFieldEnum $field) => $productDevelopment->checklistItems()->where('product_development_item_id', $item->id)->where('target_field', $field->value)->firstOrFail();
    $save = \App\Actions\Goods\ProductDevelopment\UpdateProductDevelopmentChecklistItem::make();

    expect($row(ProductDevelopmentTargetFieldEnum::TRADE_UNIT_MATERIALS)->required)->toBeFalse()
        ->and($row(ProductDevelopmentTargetFieldEnum::TRADE_UNIT_NET_VOLUME)->required)->toBeFalse();

    expect(fn () => $save->action($row(ProductDevelopmentTargetFieldEnum::TRADE_UNIT_MATERIALS), $this->user, ['operation' => 'save', 'value' => [['material' => 'Wood', 'percentage' => 80], ['material' => 'Iron', 'percentage' => 40]]]))->toThrow(ValidationException::class);

    $save->action($row(ProductDevelopmentTargetFieldEnum::TRADE_UNIT_MATERIALS), $this->user, ['operation' => 'save', 'value' => [['material' => 'Mango wood', 'percentage' => 70], ['material' => 'Iron', 'percentage' => 30], ['material' => '  ', 'percentage' => null]]]);
    $compliance = $tradeUnit->fresh()->compliance;
    expect($compliance['regulatory_category'])->toBe('General product')
        ->and($compliance['material_composition']['text'])->toBe('Mango wood 70%, Iron 30%')
        ->and($compliance['material_composition']['materials'])->toEqual([['material' => 'Mango wood', 'percentage' => 70], ['material' => 'Iron', 'percentage' => 30]])
        ->and($row(ProductDevelopmentTargetFieldEnum::TRADE_UNIT_MATERIALS)->state->value)->toBe('complete');

    $save->action($row(ProductDevelopmentTargetFieldEnum::TRADE_UNIT_NET_VOLUME), $this->user, ['operation' => 'save', 'value' => 250]);
    expect($tradeUnit->fresh()->net_volume)->toBe(250);

    $content = \App\Actions\Goods\ProductDevelopment\UI\GetProductDevelopmentLabelContent::run($productDevelopment, $item->fresh()->load('tradeUnit'));
    expect($content['values']['text']['net_volume'])->toBe('250 ml')
        ->and($content['label_text'])->toContain('250 ml')
        ->and(\App\Actions\Goods\ProductDevelopment\UI\GetProductDevelopmentLabelContent::volumeLabel(1500))->toBe('1.5 L');

    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'products']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('products.editor.skus.0.rows', fn ($rows) => collect($rows)->firstWhere('input_type', 'materials')['value'] === [['material' => 'Mango wood', 'percentage' => 70], ['material' => 'Iron', 'percentage' => 30]]
            && collect($rows)->firstWhere('label', 'Net volume')['unit'] === 'ml'));
});

test('an in-house development has its product specs filled by production, skips the commercial terms and leaves out what is saved on a supplier product', function () {
    [$productDevelopment] = inHouseDevelopment($this, 1);
    $items                = $productDevelopment->checklistItems()->get();

    expect($productDevelopment->stages()->pluck('stage')->map->value->all())->not->toContain('commercial_terms')
        ->and($productDevelopment->stages()->where('stage', 'product_specs')->first()->role)->toBe(ProductDevelopmentMemberRoleEnum::PRODUCTION)
        ->and($items->where('role', ProductDevelopmentMemberRoleEnum::AGENT))->toHaveCount(0)
        ->and($items->where('role', ProductDevelopmentMemberRoleEnum::PURCHASING))->toHaveCount(0)
        ->and($items->pluck('key'))->not->toContain('factory_photos')
        ->and($items->pluck('target_field')->filter(fn ($field) => str_starts_with((string) $field, 'supplier_product.')))->toHaveCount(0)
        ->and($items->where('role', ProductDevelopmentMemberRoleEnum::PRODUCTION)->pluck('target_field')->all())->toContain(ProductDevelopmentTargetFieldEnum::TRADE_UNIT_NET_WEIGHT->value, ProductDevelopmentTargetFieldEnum::TRADE_UNIT_MATERIALS->value);

    $maker = newGuestUser($this);
    SyncProductDevelopmentMembers::make()->action($productDevelopment, ['members' => [
        ['user_id' => $this->user->id, 'role' => 'buyer'],
        ['user_id' => $maker->id, 'role' => 'production'],
    ]]);
    $specsTask = developmentTasks($productDevelopment)->first(fn ($task) => ($task->data['product_development_event'] ?? null) === CreateProductDevelopmentTask::SPECS);
    expect($specsTask?->assignee_id)->toBe($maker->id);

    get(route('grp.product_developments.show', [$productDevelopment->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('overview.roles', fn ($roles) => collect($roles)->pluck('role')->all() === ['buyer', 'production', 'compliance', 'designer']
                && collect(collect($roles)->firstWhere('role', 'production')['missing_items'])->contains(fn ($item) => $item['label'] === __('Approved trial run') && $item['tab'] === 'formulation')));

    $productDevelopment->updateQuietly(['current_position' => ProductDevelopmentStageEnum::specsPosition()]);
    expect(GetProductDevelopmentStageGate::run($productDevelopment->fresh())['missing'])->toHaveKey('production');

    $sourced = storeDevelopmentWithNewSkus($this, 1);
    expect($sourced->stages()->pluck('stage')->map->value->all())->toContain('commercial_terms')
        ->and($sourced->checklistItems()->where('role', 'agent')->exists())->toBeTrue();
});

test('artefacts made for an in-house development stay out of the production artefacts list until they are launched', function () {
    [$productDevelopment, $production] = inHouseDevelopment($this, 1);
    $artefact                          = $productDevelopment->items()->firstOrFail()->artefact;
    $listed                            = fn () => collect(get(route('grp.org.productions.show.crafts.artefacts.index', [$production->organisation->slug, $production->slug]))->assertOk()->viewData('page')['props']['artefacts']['data'])->pluck('code')->all();

    expect($listed())->not->toContain($artefact->code);

    $artefact->update(['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE]);
    expect($listed())->toContain($artefact->code);
});

test('photos are added to an in-house sample while it is being made, shown on its card, and can only be removed until it is sent for review', function () {
    [$productDevelopment] = inHouseDevelopment($this);
    [$item, $other]       = $productDevelopment->items()->orderBy('id')->get()->all();
    $sample               = \App\Actions\Goods\ProductDevelopment\Recipe\StoreProductDevelopmentSample::make()->action($item, $this->user, []);
    $upload               = \App\Actions\Goods\ProductDevelopment\Recipe\UploadProductDevelopmentSamplePhotos::make();

    $photos = $upload->action($sample, $this->user, ['photos' => [UploadedFile::fake()->image('front.jpg'), UploadedFile::fake()->image('texture.png')]]);
    expect($photos)->toHaveCount(2)
        ->and($sample->photos()->count())->toBe(2)
        ->and($photos[0]->scope)->toBe(ProductDevelopmentFileScopeEnum::SAMPLE_PHOTO)
        ->and($photos[0]->product_development_item_id)->toBe($item->id)
        ->and(fn () => $upload->action($sample, $this->user, ['photos' => [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')]]))->toThrow(ValidationException::class);

    $card = fn () => collect(GetProductDevelopmentFormulation::run($productDevelopment->fresh(), $this->user)['skus'][0]['samples'])->firstWhere('id', $sample->id);
    expect($card()['photos'])->toHaveCount(2)
        ->and($card()['photos'][0]['remove_route'])->not->toBeNull();

    delete(route('grp.models.product_development.photo.remove', ['productDevelopmentFile' => $photos[1]->id]))->assertRedirect();
    expect($sample->photos()->count())->toBe(1);

    \App\Actions\Goods\ProductDevelopment\Recipe\SubmitProductDevelopmentSample::make()->action($sample->fresh(), $this->user);
    expect($card()['photos'][0]['remove_route'])->toBeNull()
        ->and(fn () => $upload->action($sample->fresh(), $this->user, ['photos' => [UploadedFile::fake()->image('late.jpg')]]))->toThrow(ValidationException::class)
        ->and(fn () => \App\Actions\Goods\ProductDevelopment\RemoveProductDevelopmentPhoto::make()->action($photos[0]->fresh()))->toThrow(ValidationException::class);

    $outsider = newGuestUser($this);
    SyncProductDevelopmentMembers::make()->action($productDevelopment->fresh(), ['members' => [['user_id' => $outsider->id, 'role' => 'compliance']]]);
    $another = \App\Actions\Goods\ProductDevelopment\Recipe\StoreProductDevelopmentSample::make()->action($other, $this->user, []);
    actingAs($outsider);
    post(route('grp.models.product_development.sample.photos', ['productDevelopmentSample' => $another->id]), ['photos' => [UploadedFile::fake()->image('x.jpg')]])->assertForbidden();
});

test('a sample is checked per artwork version: sent back, it reopens the artwork for the next version, which gets its own sample check', function () {
    [$productDevelopment, $people] = developmentWithDesignTeam($this, 1);
    $item                          = $productDevelopment->items()->firstOrFail();
    $box                           = $productDevelopment->designSections()->where('name', 'Box')->firstOrFail();
    $artwork                       = uploadArtwork($box, $people['designer'], $item->id);
    $review                        = \App\Actions\Goods\ProductDevelopment\Design\ReviewProductDevelopmentArtwork::make();
    $boxRow                        = fn (\App\Models\SysAdmin\User $viewer) => collect(GetProductDevelopmentDesignOverview::run($productDevelopment->fresh(), $viewer)['sections'])->firstWhere('name', 'Box')['rows'][0]['artwork'];

    actingAs($people['designer']);
    post(route('grp.models.product_development.artwork.packaging_sample.photos', ['productDevelopmentArtwork' => $artwork->id]), ['photos' => [UploadedFile::fake()->image('too-early.jpg')]])->assertSessionHasErrors('photos');
    patch(route('grp.models.product_development.artwork.packaging_sample.review', ['productDevelopmentArtwork' => $artwork->id]), ['status' => 'approved'])->assertSessionHasErrors('status');
    $review->action($artwork->fresh(), $people['approver'], ['operation' => 'approve']);

    actingAs($people['buyer']);
    post(route('grp.models.product_development.artwork.packaging_sample.photos', ['productDevelopmentArtwork' => $artwork->id]), ['photos' => [UploadedFile::fake()->image('box.jpg')]])->assertForbidden();
    patch(route('grp.models.product_development.artwork.packaging_sample.review', ['productDevelopmentArtwork' => $artwork->id]), ['status' => 'approved'])->assertForbidden();

    actingAs($people['designer']);
    post(route('grp.models.product_development.artwork.packaging_sample.photos', ['productDevelopmentArtwork' => $artwork->id]), ['photos' => [UploadedFile::fake()->image('box-front.jpg'), UploadedFile::fake()->image('box-back.jpg')]])->assertRedirect();
    patch(route('grp.models.product_development.artwork.packaging_sample.review', ['productDevelopmentArtwork' => $artwork->id]), ['status' => 'changes_required'])->assertSessionHasErrors('comment');
    patch(route('grp.models.product_development.artwork.packaging_sample.review', ['productDevelopmentArtwork' => $artwork->id]), ['status' => 'changes_required', 'comment' => 'Colours print too dark'])->assertRedirect();

    $artwork = $artwork->fresh();
    $sentBack = collect($boxRow($people['designer'])['versions'])->firstWhere('version', 1)['sample'];
    expect($artwork->status)->toBe(\App\Enums\Goods\ProductDevelopment\ProductDevelopmentArtworkStatusEnum::CHANGES_REQUIRED)
        ->and($artwork->review_comment)->toBe('Colours print too dark')
        ->and($artwork->packaging_sample_status)->toBeNull()
        ->and($artwork->sample_reopened_at)->toBeNull()
        ->and($artwork->packagingSamplePhotos()->count())->toBe(0)
        ->and($sentBack['status'])->toBe('changes_required')
        ->and($sentBack['note'])->toBe('Colours print too dark')
        ->and($sentBack['photos'])->toHaveCount(2)
        ->and($artwork->versions()->where('version', 1)->first()->status)->toBe(\App\Enums\Goods\ProductDevelopment\ProductDevelopmentArtworkStatusEnum::APPROVED)
        ->and($productDevelopment->comments()->where('model_type', 'ProductDevelopmentArtwork')->where('model_id', $artwork->id)->where('body', 'Colours print too dark')->exists())->toBeTrue()
        ->and(collect(GetProductDevelopmentActivity::make()->handle($productDevelopment->fresh()))->pluck('sentence')->implode(' '))->toContain('Sent back the sample of');

    $inAiku = \App\Actions\Goods\ProductDevelopment\Design\StartProductDevelopmentArtworkInAiku::make()->action($box, $people['designer'], ['product_development_item_id' => $item->id]);
    expect($inAiku->source)->toBe(\App\Models\Goods\ProductDevelopmentArtwork::SOURCE_AIKU)
        ->and($inAiku->status)->toBe(\App\Enums\Goods\ProductDevelopment\ProductDevelopmentArtworkStatusEnum::CHANGES_REQUIRED);

    $artwork = uploadArtwork($box, $people['designer'], $item->id, 'Lighter colours');
    $review->action($artwork->fresh(), $people['approver'], ['operation' => 'approve']);
    expect($artwork->fresh()->version)->toBe(2)
        ->and($boxRow($people['designer'])['packaging_sample']['photos'])->toBeEmpty();

    post(route('grp.models.product_development.artwork.packaging_sample.photos', ['productDevelopmentArtwork' => $artwork->id]), ['photos' => [UploadedFile::fake()->image('box-v2.jpg')]])->assertRedirect();
    \App\Actions\Goods\ProductDevelopment\Design\ReviewProductDevelopmentPackagingSample::make()->action($artwork->fresh(), $people['designer'], ['status' => 'approved']);

    $row = $boxRow($people['designer']);
    expect($row['packaging_sample']['status'])->toBe('approved')
        ->and($row['packaging_sample']['photos'])->toHaveCount(1)
        ->and($row['packaging_sample']['can_check'])->toBeTrue()
        ->and(collect($row['versions'])->firstWhere('version', 2)['sample']['status'])->toBe('approved')
        ->and(collect($row['versions'])->firstWhere('version', 1)['sample']['photos'])->toHaveCount(2)
        ->and($boxRow($people['buyer'])['packaging_sample']['can_check'])->toBeFalse();
});

test('artwork in a design section is marked up with numbered pins and drawings per version, like the concept', function () {
    [$productDevelopment, $people] = developmentWithDesignTeam($this, 1);
    $item                          = $productDevelopment->items()->firstOrFail();
    $box                           = $productDevelopment->designSections()->where('name', 'Box')->firstOrFail();
    $artwork                       = uploadArtwork($box, $people['designer'], $item->id);
    $comment                       = \App\Actions\Goods\ProductDevelopment\StoreProductDevelopmentComment::make();
    $threads                       = fn () => collect(\App\Actions\Goods\ProductDevelopment\UI\GetProductDevelopmentComments::make()->handle($productDevelopment->fresh(), null, $artwork->fresh())['threads']);

    $comment->action($productDevelopment, $people['approver'], ['body' => 'Logo too close to the edge', 'artwork_id' => $artwork->id, 'pin' => ['x' => 0.2, 'y' => 0.3, 'page' => 1]]);
    $comment->action($productDevelopment, $people['approver'], ['body' => 'This whole panel is off', 'artwork_id' => $artwork->id, 'stroke' => ['page' => 1, 'points' => [[0.1, 0.1], [0.4, 0.5]]]]);
    $comment->action($productDevelopment, $people['approver'], ['body' => 'General note', 'artwork_id' => $artwork->id]);

    $pinned = $threads()->firstWhere('body', 'Logo too close to the edge');
    expect($pinned['pin'])->toMatchArray(['x' => 0.2, 'y' => 0.3, 'page' => 1, 'number' => 1])
        ->and($pinned['version'])->toBe(1)
        ->and($threads()->firstWhere('body', 'This whole panel is off')['stroke']['number'])->toBe(2)
        ->and($threads()->firstWhere('body', 'General note')['version'])->toBe(1);

    \App\Actions\Goods\ProductDevelopment\Design\ReviewProductDevelopmentArtwork::make()->action($artwork->fresh(), $people['approver'], ['operation' => 'request_changes', 'comment' => 'See the pins']);
    $artwork = uploadArtwork($box, $people['designer'], $item->id, 'Moved the logo');
    $comment->action($productDevelopment, $people['approver'], ['body' => 'Better, but the barcode', 'artwork_id' => $artwork->id, 'pin' => ['x' => 0.7, 'y' => 0.8]]);

    actingAs($people['designer']);
    patch(route('grp.models.product_development.comment.status', ['productDevelopmentComment' => $pinned['id']]), ['status' => 'resolved'])->assertRedirect();

    expect($threads()->firstWhere('body', 'Better, but the barcode')['pin']['number'])->toBe(1)
        ->and($threads()->firstWhere('body', 'Better, but the barcode')['version'])->toBe(2)
        ->and($threads()->firstWhere('id', $pinned['id'])['resolved_in'])->toBe(2);
});

test('a sample sent back after the final sign-off reopens only its own artwork, which locks again once its next version is approved', function () {
    [$productDevelopment, $people] = developmentWithDesignTeam($this, 1);
    $item                          = $productDevelopment->items()->firstOrFail();
    $box                           = $productDevelopment->designSections()->where('name', 'Box')->firstOrFail();
    $label                         = $productDevelopment->designSections()->where('name', 'Label')->firstOrFail();
    $artwork                       = uploadArtwork($box, $people['designer'], $item->id);
    \App\Actions\Goods\ProductDevelopment\Design\ReviewProductDevelopmentArtwork::make()->action($artwork->fresh(), $people['approver'], ['operation' => 'approve']);

    $productDevelopment->updateQuietly(['current_position' => ProductDevelopmentStageEnum::FINAL_APPROVAL->position()]);
    \App\Actions\Goods\ProductDevelopment\SignOffProductDevelopment::make()->action($productDevelopment->fresh(), $people['buyer'], ['role' => 'buyer', 'operation' => 'sign']);
    \App\Actions\Goods\ProductDevelopment\SignOffProductDevelopment::make()->action($productDevelopment->fresh(), $people['compliance'], ['role' => 'compliance', 'operation' => 'sign']);
    expect(\App\Actions\Goods\ProductDevelopment\Design\ProductDevelopmentDesignRounds::isArtworkLocked($productDevelopment->fresh()))->toBeTrue();

    \App\Actions\Goods\ProductDevelopment\Design\ReviewProductDevelopmentPackagingSample::make()->action($artwork->fresh(), $people['designer'], ['status' => 'changes_required', 'comment' => 'Wrong pen colour']);
    $artwork = $artwork->fresh();
    $row     = collect(GetProductDevelopmentDesignOverview::run($productDevelopment->fresh(), $people['designer'])['sections'])->firstWhere('name', 'Box')['rows'][0];

    expect($artwork->sample_reopened_at)->not->toBeNull()
        ->and($row['can_upload'])->toBeTrue()
        ->and($row['artwork']['reopened_by_sample'])->toBeTrue()
        ->and(collect((new \App\Actions\Goods\ProductDevelopment\ProductDevelopmentWaitingOn())->byRole($productDevelopment->fresh()))->flatten(1)->pluck('label')->implode(' '))->toContain('Fix 1 Box artwork')
        ->and(fn () => uploadArtwork($label, $people['designer'], $item->id))->toThrow(ValidationException::class);

    $artwork = uploadArtwork($box, $people['designer'], $item->id, 'Blue ink');
    \App\Actions\Goods\ProductDevelopment\Design\ReviewProductDevelopmentArtwork::make()->action($artwork->fresh(), $people['approver'], ['operation' => 'approve']);
    expect($artwork->fresh()->sample_reopened_at)->toBeNull()
        ->and($artwork->fresh()->version)->toBe(2)
        ->and(fn () => uploadArtwork($box, $people['designer'], $item->id))->toThrow(ValidationException::class);
});

test('approving the samples ticks Sample approved on the purchase orders waiting for them, with the sample photos as evidence', function () {
    $approver           = newGuestUser($this);
    $productDevelopment = developmentWithSupplier($this, [['user_id' => $approver->id, 'role' => ProductDevelopmentMemberRoleEnum::APPROVER->value]]);
    $item               = $productDevelopment->items->first();
    LinkProductDevelopmentSupplierProduct::make()->action($item, $this->user, ['code' => 'SP-'.Str::upper(Str::random(6)), 'cost' => 1.25, 'units_per_pack' => 1, 'units_per_carton' => 12]);
    $purchaseOrder = purchaseOrderFor($this, $productDevelopment->supplier, $item->fresh()->supplierProduct->historicSupplierProduct);
    $draft         = purchaseOrderFor($this, $productDevelopment->supplier, $item->fresh()->supplierProduct->historicSupplierProduct);
    $purchaseOrder->updateQuietly(['state' => \App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum::SUBMITTED, 'sample_required' => true]);
    $draft->updateQuietly(['sample_required' => true]);

    $sections = $productDevelopment->designSections()->orderBy('position')->get();
    $pens     = $sections->firstWhere('name', 'Box');
    $artwork  = uploadArtwork($pens, $this->user, $item->id);
    \App\Actions\Goods\ProductDevelopment\Design\ReviewProductDevelopmentArtwork::make()->action($artwork->fresh(), $approver, ['operation' => 'approve']);
    \App\Actions\Goods\ProductDevelopment\Design\UploadProductDevelopmentPackagingSamplePhotos::make()->action($artwork->fresh(), $this->user, ['photos' => [UploadedFile::fake()->image('pen-sample.jpg')]]);

    $approveSample = fn () => \App\Actions\Goods\ProductDevelopment\Design\ReviewProductDevelopmentPackagingSample::make()->action($artwork->fresh(), $this->user, ['status' => 'approved']);
    $approveSample();
    expect($purchaseOrder->fresh()->sample_approved_at)->toBeNull();

    $sections->firstWhere('name', 'Label')->delete();
    $approveSample();

    $purchaseOrder = $purchaseOrder->fresh();
    expect($purchaseOrder->sample_approved_at)->not->toBeNull()
        ->and($purchaseOrder->isWaitingForSample())->toBeFalse()
        ->and($purchaseOrder->attachments()->wherePivot('scope', \App\Enums\Procurement\PurchaseOrder\PurchaseOrderAttachmentScopeEnum::SAMPLE_PHOTO->value)->count())->toBe(1)
        ->and($draft->fresh()->sample_approved_at)->toBeNull()
        ->and(collect(GetProductDevelopmentActivity::make()->handle($productDevelopment->fresh()))->pluck('changes')->flatten(1)->pluck('new')->implode(' '))->toContain($purchaseOrder->reference);
});

test('purchasing links one or more purchase orders to a component on the buyer\'s list, one per organisation, and sees how many each orders', function () {
    [$productDevelopment] = inHouseDevelopment($this);
    $item                 = $productDevelopment->items()->orderBy('id')->firstOrFail();
    $bottle               = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, ['code' => 'BTL-'.Str::upper(Str::random(5)), 'name' => 'Glass bottle 100ml']);
    \App\Actions\Goods\ProductDevelopment\Recipe\StoreProductDevelopmentComponent::make()->action($item, ['trade_unit_id' => $bottle->id, 'quantity' => 500]);

    $sourced = developmentWithSupplier($this);
    LinkProductDevelopmentSupplierProduct::make()->action($sourced->items->first(), $this->user, ['code' => 'SP-'.Str::upper(Str::random(6)), 'cost' => 1.25, 'units_per_pack' => 1, 'units_per_carton' => 12]);
    $ordering = purchaseOrderFor($this, $sourced->supplier, $sourced->items->first()->fresh()->supplierProduct->historicSupplierProduct);
    $other    = purchaseOrderFor($this, $sourced->supplier);
    $line     = $ordering->purchaseOrderTransactions()->firstOrFail();
    $line->orgStock->tradeUnits()->attach($bottle->id, ['quantity' => 6]);

    $link  = route('grp.models.product_development.component_purchase_order', ['productDevelopment' => $productDevelopment->id]);
    $maker = newGuestUser($this);
    $productDevelopment->members()->create(['user_id' => $maker->id, 'role' => 'production']);
    actingAs($maker);
    patch($link, ['trade_unit_id' => $bottle->id, 'purchase_order_ids' => [$ordering->id], 'operation' => 'link'])->assertForbidden();

    actingAs($this->user);
    patch($link, ['trade_unit_id' => $bottle->id, 'purchase_order_ids' => [$ordering->id, $other->id], 'operation' => 'link'])->assertRedirect();
    patch($link, ['trade_unit_id' => $bottle->id, 'purchase_order_ids' => [$ordering->id], 'operation' => 'link'])->assertRedirect();
    patch($link, ['trade_unit_id' => $item->trade_unit_id, 'purchase_order_ids' => [$ordering->id], 'operation' => 'link'])->assertSessionHasErrors('trade_unit_id');

    $row = fn () => collect(\App\Actions\Goods\ProductDevelopment\UI\GetProductDevelopmentBuyersList::run($productDevelopment->fresh(), $this->user)['rows'])->firstWhere('trade_unit_id', $bottle->id);
    $linked = collect($row()['purchase_orders'])->keyBy('reference');
    expect($linked)->toHaveCount(2)
        ->and($linked[$ordering->reference]['organisation'])->toBe($ordering->organisation->name)
        ->and($linked[$ordering->reference]['ordered'])->toEqual((float) $line->quantity_ordered * 6)
        ->and($linked[$other->reference]['ordered'])->toBeNull();

    patch($link, ['trade_unit_id' => $bottle->id, 'purchase_order_ids' => [$other->id], 'operation' => 'unlink'])->assertRedirect();
    expect(collect($row()['purchase_orders'])->pluck('reference')->all())->toBe([$ordering->reference])
        ->and($productDevelopment->purchaseOrders()->count())->toBe(0);
});

test('the buyer\'s list suggests the purchase orders of other organisations already ordering a component, for purchasing to link', function () {
    [$productDevelopment] = inHouseDevelopment($this);
    $item                 = $productDevelopment->items()->orderBy('id')->firstOrFail();
    $tag                  = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, ['code' => 'TAG-'.Str::upper(Str::random(5)), 'name' => 'Tag made by hand']);
    \App\Actions\Goods\ProductDevelopment\Recipe\StoreProductDevelopmentComponent::make()->action($item, ['trade_unit_id' => $tag->id, 'quantity' => 500]);

    $sourced = developmentWithSupplier($this);
    LinkProductDevelopmentSupplierProduct::make()->action($sourced->items->first(), $this->user, ['code' => 'SP-'.Str::upper(Str::random(6)), 'cost' => 1.25, 'units_per_pack' => 1, 'units_per_carton' => 12]);
    $historicSupplierProduct = $sourced->items->first()->fresh()->supplierProduct->historicSupplierProduct;
    $otherOrganisation       = \App\Models\SysAdmin\Organisation::where('code', 'pdo2')->first()
        ?? \App\Actions\SysAdmin\Organisation\StoreOrganisation::make()->action($this->group, [...\App\Models\SysAdmin\Organisation::factory()->definition(), 'code' => 'pdo2', 'type' => \App\Enums\SysAdmin\Organisation\OrganisationTypeEnum::SHOP]);
    $orderingTag             = function () use ($sourced, $historicSupplierProduct, $tag, $otherOrganisation) {
        $purchaseOrder = purchaseOrderFor($this, $sourced->supplier, $historicSupplierProduct);
        $line          = $purchaseOrder->purchaseOrderTransactions()->firstOrFail();
        $line->orgStock->tradeUnits()->attach($tag->id, ['quantity' => 1]);
        $line->orgStock->updateQuietly(['packed_in' => 1]);
        $purchaseOrder->updateQuietly(['organisation_id' => $otherOrganisation->id]);

        return $purchaseOrder;
    };
    $ordering  = $orderingTag();
    $cancelled = $orderingTag();
    $cancelled->updateQuietly(['state' => \App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum::CANCELLED]);
    $before = $orderingTag();
    $before->updateQuietly(['created_at' => $productDevelopment->created_at->copy()->subMonth()]);

    $row = fn () => collect(\App\Actions\Goods\ProductDevelopment\UI\GetProductDevelopmentBuyersList::run($productDevelopment->fresh(), $this->user)['rows'])->firstWhere('trade_unit_id', $tag->id);
    expect($row()['purchase_orders'])->toBe([])
        ->and(collect($row()['suggested_purchase_orders'])->pluck('reference')->all())->toBe([$ordering->reference])
        ->and($row()['suggested_purchase_orders'][0]['ordered'])->toEqual((float) $ordering->purchaseOrderTransactions()->firstOrFail()->quantity_ordered);

    patch(route('grp.models.product_development.component_purchase_order', ['productDevelopment' => $productDevelopment->id]), ['trade_unit_id' => $tag->id, 'purchase_order_ids' => [$ordering->id], 'operation' => 'link'])->assertRedirect();

    expect(collect($row()['purchase_orders'])->pluck('reference')->all())->toBe([$ordering->reference])
        ->and($row()['suggested_purchase_orders'])->toBe([]);
});

test('the buyer\'s list finds the making organisation\'s stock and purchase orders of each component, works out what is outstanding and tells purchasing once every component is approved, HELP-5294', function () {
    [$productDevelopment, $production] = inHouseDevelopment($this, 1);
    $item                              = $productDevelopment->items()->firstOrFail();
    $organisation                      = $production->organisation;
    $suffix                            = Str::upper(Str::random(5));
    $bottle                            = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, ['code' => 'BTL-'.$suffix, 'name' => 'Spray bottle 120ml']);
    $cap                               = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, ['code' => 'CAP-'.$suffix, 'name' => 'Spray top']);
    $store                             = \App\Actions\Goods\ProductDevelopment\Recipe\StoreProductDevelopmentComponent::make();
    $bottleComponent                   = $store->action($item, ['trade_unit_id' => $bottle->id, 'quantity' => 600]);
    $capComponent                      = $store->action($item->fresh(), ['trade_unit_id' => $cap->id, 'quantity' => 600]);

    $stock         = \App\Actions\Goods\Stock\StoreStock::make()->action($this->group, [...\App\Models\Goods\Stock::factory()->definition(), 'state' => \App\Enums\Goods\Stock\StockStateEnum::ACTIVE]);
    $bottlesInBoxes = \App\Actions\Inventory\OrgStock\StoreOrgStock::make()->action($organisation, $stock);
    $bottlesInBoxes->tradeUnits()->attach($bottle->id, ['quantity' => 10]);
    $bottlesInBoxes->updateQuietly(['packed_in' => 10, 'quantity_in_locations' => 100, 'quantity_available' => 25]);

    $sourced = developmentWithSupplier($this);
    LinkProductDevelopmentSupplierProduct::make()->action($sourced->items->first(), $this->user, ['code' => 'SP-'.Str::upper(Str::random(6)), 'cost' => 0.4, 'units_per_pack' => 1, 'units_per_carton' => 100]);
    $historic   = $sourced->items->first()->fresh()->supplierProduct->historicSupplierProduct;
    $orderBottles = function (string $state, \Carbon\Carbon $createdAt) use ($sourced, $historic, $organisation, $bottle) {
        $purchaseOrder = purchaseOrderFor($this, $sourced->supplier, $historic);
        $line          = $purchaseOrder->purchaseOrderTransactions()->firstOrFail();
        $line->orgStock->tradeUnits()->attach($bottle->id, ['quantity' => 1]);
        $line->orgStock->updateQuietly(['packed_in' => 1]);
        $line->updateQuietly(['quantity_ordered' => 100]);
        $purchaseOrder->updateQuietly(['organisation_id' => $organisation->id, 'state' => $state, 'created_at' => $createdAt, 'estimated_received_at' => now()->addWeeks(3)]);

        return $purchaseOrder->fresh();
    };
    $submitted = $orderBottles(\App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum::SUBMITTED->value, now());
    $draft     = $orderBottles(\App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum::IN_PROCESS->value, now());
    $oldOrder  = $orderBottles(\App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum::SETTLED->value, $productDevelopment->created_at->copy()->subMonth());

    $purchaser = newGuestUser($this);
    $productDevelopment->members()->create(['user_id' => $purchaser->id, 'role' => ProductDevelopmentMemberRoleEnum::PURCHASING->value]);
    $notificationsBefore = $purchaser->notifications()->count();

    $approve = \App\Actions\Goods\ProductDevelopment\Recipe\ApproveProductDevelopmentComponent::make();
    $approve->action($bottleComponent, $this->user, ['approved' => true]);
    expect($purchaser->notifications()->count())->toBe($notificationsBefore);

    $approve->action($capComponent, $this->user, ['approved' => true]);
    expect($purchaser->notifications()->count())->toBe($notificationsBefore + 1)
        ->and($purchaser->notifications()->latest()->first()->data['route'])->toContain('tab=buyers_list');

    $approve->action($capComponent->fresh(), $this->user, ['approved' => true]);
    expect($purchaser->notifications()->count())->toBe($notificationsBefore + 1);

    $list   = \App\Actions\Goods\ProductDevelopment\UI\GetProductDevelopmentBuyersList::run($productDevelopment->fresh(), $this->user);
    $row    = collect($list['rows'])->firstWhere('trade_unit_id', $bottle->id);
    $orders = collect($row['purchase_orders'])->keyBy('reference');
    expect($list['organisation'])->toBe($organisation->name)
        ->and($row['required'])->toEqual(600)
        ->and($row['in_stock'])->toEqual(1000)
        ->and($row['available'])->toEqual(250)
        ->and($row['on_order'])->toEqual(100)
        ->and($row['outstanding'])->toEqual(250)
        ->and($orders->keys()->sort()->values()->all())->toBe(collect([$submitted->reference, $draft->reference])->sort()->values()->all())
        ->and($orders[$submitted->reference]['linked'])->toBe('auto')
        ->and($orders[$submitted->reference]['ordered'])->toEqual(100)
        ->and($orders[$submitted->reference]['received'])->toEqual(0)
        ->and($orders[$submitted->reference]['estimated_delivery'])->toBe(now()->addWeeks(3)->toDateString())
        ->and($orders[$draft->reference]['on_order'])->toEqual(0)
        ->and($orders[$draft->reference]['is_draft'])->toBeTrue()
        ->and($orders[$submitted->reference]['is_draft'])->toBeFalse()
        ->and(collect($list['rows'])->firstWhere('trade_unit_id', $cap->id)['outstanding'])->toEqual(600)
        ->and($list['totals']['covered'])->toBe(0);

    patch(route('grp.models.product_development.component_purchase_order', ['productDevelopment' => $productDevelopment->id]), ['trade_unit_id' => $bottle->id, 'purchase_order_ids' => [$oldOrder->id], 'operation' => 'link'])->assertRedirect();
    $linked = collect(collect(\App\Actions\Goods\ProductDevelopment\UI\GetProductDevelopmentBuyersList::run($productDevelopment->fresh(), $this->user)['rows'])->firstWhere('trade_unit_id', $bottle->id)['purchase_orders'])->keyBy('reference');
    expect($linked[$oldOrder->reference]['linked'])->toBe('manual')
        ->and($linked[$oldOrder->reference]['on_order'])->toEqual(0);
});

test('an in-house concept is approved without the agent print limits check, which a sourced concept still needs', function () {
    [$productDevelopment] = inHouseDevelopment($this, 1);
    $version              = StoreProductDevelopmentDesignVersion::make()->action($productDevelopment, $this->user, ['round' => 'concept']);
    \App\Actions\Goods\ProductDevelopment\Design\UploadProductDevelopmentDesignArtwork::make()->action($version, $this->user, ['file' => UploadedFile::fake()->create('concept.pdf', 120, 'application/pdf')]);
    SubmitProductDevelopmentDesignVersion::make()->action($version->fresh(), $this->user);

    $review = ReviewProductDevelopmentDesignVersion::make();
    expect(array_keys(\App\Actions\Goods\ProductDevelopment\Design\ProductDevelopmentDesignRounds::checks($productDevelopment)))->toBe(['matches_brief', 'compliance_space'])
        ->and(fn () => $review->action($version->fresh(), $this->user, ['operation' => 'check', 'check' => 'print_limits']))->toThrow(ValidationException::class);

    $review->action($version->fresh(), $this->user, ['operation' => 'check', 'check' => 'matches_brief']);
    $review->action($version->fresh(), $this->user, ['operation' => 'check', 'check' => 'compliance_space']);
    $review->action($version->fresh(), $this->user, ['operation' => 'approve']);

    expect($version->fresh()->status->value)->toBe('approved')
        ->and(array_keys(\App\Actions\Goods\ProductDevelopment\Design\ProductDevelopmentDesignRounds::checks(storeDevelopmentWithNewSkus($this, 1))))->toContain('print_limits');
});

test('the owner signs off for a final approval role nobody holds, but not for one a member holds', function () {
    $productDevelopment = storeDevelopmentWithNewSkus($this, 1);
    $compliance         = newGuestUser($this);
    SyncProductDevelopmentMembers::make()->action($productDevelopment, ['members' => [['user_id' => $compliance->id, 'role' => 'compliance']]]);
    $productDevelopment->updateQuietly(['current_position' => ProductDevelopmentStageEnum::FINAL_APPROVAL->position()]);
    $signOff = route('grp.models.product_development.sign_off', ['productDevelopment' => $productDevelopment->id]);

    patch($signOff, ['role' => 'compliance', 'operation' => 'sign'])->assertSessionHasErrors('role');
    patch($signOff, ['role' => 'buyer', 'operation' => 'sign'])->assertSessionHasNoErrors();

    $signOffs = \App\Actions\Goods\ProductDevelopment\SignOffProductDevelopment::signOffs($productDevelopment->fresh());
    expect($signOffs['buyer']['user_id'])->toBe($this->user->id)
        ->and($signOffs['buyer']['as_owner'])->toBeTrue()
        ->and($signOffs['compliance'])->toBeNull();

    get(route('grp.product_developments.show', [$productDevelopment->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('finalApproval.rows.0.as_owner', true)
            ->where('finalApproval.rows.1.nobody_holds', false)
            ->where('finalApproval.rows.1.can_sign', false));
});

test('the label lists ingredients in the order they were entered, and the carton weight is typed in kg and stored in grams', function () {
    $productDevelopment = developmentWithSupplier($this);
    $item               = $productDevelopment->items->first();
    LinkProductDevelopmentSupplierProduct::make()->action($item, $this->user, ['code' => 'SP-'.Str::upper(Str::random(6)), 'cost' => 1.25, 'units_per_pack' => 1, 'units_per_carton' => 12]);
    $suffix  = Str::upper(Str::random(4));
    $zinc    = \App\Actions\Goods\Ingredient\StoreIngredient::make()->action($this->group, [...\App\Models\Goods\Ingredient::factory()->definition(), 'name' => 'Zinc Oxide '.$suffix]);
    $aqua    = \App\Actions\Goods\Ingredient\StoreIngredient::make()->action($this->group, [...\App\Models\Goods\Ingredient::factory()->definition(), 'name' => 'Aqua '.$suffix]);
    $ingredientsItem = $productDevelopment->checklistItems()->where('product_development_item_id', $item->id)->where('target_field', 'trade_unit.ingredients')->firstOrFail();
    UpdateProductDevelopmentChecklistItem::make()->action($ingredientsItem, $this->user, ['operation' => 'save', 'value' => [$zinc->slug, $aqua->slug]]);

    $content = \App\Actions\Goods\ProductDevelopment\UI\GetProductDevelopmentLabelContent::run($productDevelopment, $item->fresh()->load('tradeUnit'));
    $editorRow = collect(\App\Actions\Goods\ProductDevelopment\UI\GetProductDevelopmentChecklistEditor::run($productDevelopment->fresh(), $this->user, true)['skus'][0]['rows'])->firstWhere('id', $ingredientsItem->id);
    expect($content['values']['text']['ingredients'])->toBe('Zinc Oxide '.$suffix.', Aqua '.$suffix)
        ->and(collect($editorRow['value'])->pluck('slug')->all())->toBe([$zinc->slug, $aqua->slug]);

    $carton = $productDevelopment->checklistItems()->where('product_development_item_id', $item->id)->where('target_field', 'supplier_product.carton_weight')->firstOrFail();
    UpdateProductDevelopmentChecklistItem::make()->action($carton, $this->user, ['operation' => 'save', 'value' => 8.5]);
    $row = collect(\App\Actions\Goods\ProductDevelopment\UI\GetProductDevelopmentChecklistEditor::run($productDevelopment->fresh(), $this->user, true)['skus'][0]['rows'])->firstWhere('id', $carton->id);

    expect($item->fresh()->supplierProduct->carton_weight)->toBe(8500)
        ->and($row['unit'])->toBe('kg')
        ->and((float) $row['value'])->toBe(8.5);
});

test('a member row with a role but no person is refused on the create form instead of being dropped', function () {
    $payload = [
        'name'    => 'Members check '.Str::upper(Str::random(5)),
        'type'    => 'new',
        'items'   => [['code' => 'MC-'.Str::upper(Str::random(5)), 'name' => 'Members check']],
        'members' => [['role' => 'buyer', 'user_id' => null]],
    ];

    post(route('grp.models.product_development.store'), $payload)->assertSessionHasErrors(['members.0.user_id' => __('Choose a person or remove this row')]);
});

test('purchasing turns an approved box artwork into its own trade unit, which becomes an approved component on an in-house development', function () {
    [$productDevelopment] = inHouseDevelopment($this, 1);
    $item                 = $productDevelopment->items()->firstOrFail();
    $box                  = $productDevelopment->designSections()->where('name', 'Box')->firstOrFail();
    $artwork              = \App\Actions\Goods\ProductDevelopment\Design\UploadProductDevelopmentArtwork::make()->action($box, $this->user, [
        'product_development_item_id' => $item->id,
        'file'                        => UploadedFile::fake()->createWithContent('box-'.Str::random(6).'.pdf', "%PDF-1.4\n%".Str::random(32)."\n%%EOF"),
    ]);
    $create               = \App\Actions\Goods\ProductDevelopment\Design\CreateProductDevelopmentArtworkTradeUnit::make();
    $code                 = 'BOX-'.Str::upper(Str::random(6));

    expect(fn () => $create->action($artwork->fresh(), $this->user, ['code' => $code, 'name' => 'Box', 'quantity' => 500]))->toThrow(ValidationException::class);

    $approver = newGuestUser($this);
    SyncProductDevelopmentMembers::make()->action($productDevelopment, ['members' => [
        ['user_id' => $this->user->id, 'role' => ProductDevelopmentMemberRoleEnum::BUYER->value],
        ['user_id' => $approver->id, 'role' => ProductDevelopmentMemberRoleEnum::APPROVER->value],
    ]]);
    $artwork->update(['compliance_ok_at' => now()]);
    \App\Actions\Goods\ProductDevelopment\Design\ReviewProductDevelopmentArtwork::make()->action($artwork->fresh(), $approver, ['operation' => 'approve']);

    $designer = newGuestUser($this);
    $productDevelopment->members()->create(['user_id' => $designer->id, 'role' => 'designer']);
    actingAs($designer);
    post(route('grp.models.product_development.artwork.trade_unit', ['productDevelopmentArtwork' => $artwork->id]), ['code' => $code, 'name' => 'Box', 'quantity' => 500])->assertForbidden();

    actingAs($this->user);
    expect(fn () => $create->action($artwork->fresh(), $this->user, ['code' => $code, 'name' => 'Box']))->toThrow(ValidationException::class);
    $tradeUnit = $create->action($artwork->fresh(), $this->user, ['code' => $code, 'name' => 'Box – Bath oil 1', 'quantity' => 500]);

    $component = $productDevelopment->components()->where('trade_unit_id', $tradeUnit->id)->first();
    expect($artwork->fresh()->trade_unit_id)->toBe($tradeUnit->id)
        ->and($component)->not->toBeNull()
        ->and((float) $component->quantity)->toBe(500.0)
        ->and($component->status->value)->toBe('approved')
        ->and(fn () => $create->action($artwork->fresh(), $this->user, ['code' => $code.'X', 'name' => 'Box', 'quantity' => 1]))->toThrow(ValidationException::class);

    $row = collect(GetProductDevelopmentDesignOverview::run($productDevelopment->fresh(), $this->user)['sections'])->firstWhere('name', 'Box')['rows'][0]['artwork'];
    expect($row['trade_unit']['code'])->toBe($code)
        ->and($row['create_trade_unit'])->toBeNull();

    [$sourced, $people] = developmentWithDesignTeam($this, 1);
    $sourcedItem        = $sourced->items()->firstOrFail();
    $sourcedArtwork     = uploadArtwork($sourced->designSections()->where('name', 'Box')->firstOrFail(), $people['designer'], $sourcedItem->id);
    \App\Actions\Goods\ProductDevelopment\Design\ReviewProductDevelopmentArtwork::make()->action($sourcedArtwork->fresh(), $people['approver'], ['operation' => 'approve']);
    expect(fn () => $create->action($sourcedArtwork->fresh(), $this->user, ['code' => $code, 'name' => 'Box']))->toThrow(ValidationException::class);
    $sourcedTradeUnit = $create->action($sourcedArtwork->fresh(), $this->user, ['code' => $code.'-S', 'name' => 'Sourced box']);
    expect($sourcedArtwork->fresh()->trade_unit_id)->toBe($sourcedTradeUnit->id)
        ->and($sourced->components()->count())->toBe(0);
});

test('labels and boxes are priced from the section\'s packaging supplier and ordered on one purchase order with their artwork, HELP-5246', function () {
    [$productDevelopment, $people] = developmentWithDesignTeam($this, 2);
    $productDevelopment->updateQuietly(['current_position' => ProductDevelopmentStageEnum::ARTWORK_TO_SUPPLIER->position()]);
    [$first, $second]              = $productDevelopment->items()->orderBy('id')->get()->all();
    $box                           = $productDevelopment->designSections()->where('name', 'Box')->firstOrFail();
    $review                        = \App\Actions\Goods\ProductDevelopment\Design\ReviewProductDevelopmentArtwork::make();
    $firstArtwork                  = uploadArtwork($box, $people['designer'], $first->id);
    $secondArtwork                 = uploadArtwork($box, $people['designer'], $second->id);
    $review->action($firstArtwork->fresh(), $people['approver'], ['operation' => 'approve']);

    $agent        = \App\Actions\SupplyChain\Agent\StoreAgent::make()->action($this->group, \App\Models\SupplyChain\Agent::factory()->definition());
    $printer      = \App\Actions\SupplyChain\Supplier\StoreSupplier::make()->action($agent, \App\Models\SupplyChain\Supplier::factory()->definition());
    $organisation = createOrganisation();
    $orgSupplier  = \App\Models\Procurement\OrgSupplier::where('organisation_id', $organisation->id)->where('supplier_id', $printer->id)->first()
        ?? \App\Actions\Procurement\OrgSupplier\StoreOrgSupplier::make()->action($organisation, $printer);
    $code         = 'BOX-'.Str::upper(Str::random(6));
    $priceRoute   = fn (\App\Models\Goods\ProductDevelopmentArtwork $artwork) => route('grp.models.product_development.artwork.price', ['productDevelopmentArtwork' => $artwork->id]);
    $orderRoute   = route('grp.models.product_development.design_section.purchase_order', ['productDevelopmentDesignSection' => $box->id]);
    $boxSection   = fn () => collect(GetProductDevelopmentDesignOverview::run($productDevelopment->fresh(), $this->user)['sections'])->firstWhere('name', 'Box');
    $price        = ['code' => $code, 'name' => 'Box – first', 'cost' => 0.12, 'units_per_carton' => 1000, 'org_supplier_ids' => [$orgSupplier->id]];

    expect($boxSection()['purchasing']['can_order'])->toBeFalse()
        ->and($boxSection()['rows'][0]['artwork']['set_price'])->toBeNull();
    patch($priceRoute($firstArtwork), $price)->assertSessionHasErrors('cost');

    patch(route('grp.models.product_development.design_section.supplier', ['productDevelopmentDesignSection' => $box->id]), ['packaging_supplier_id' => $printer->id])->assertRedirect();
    expect($box->fresh()->packaging_supplier_id)->toBe($printer->id)
        ->and($box->fresh()->packaging_supplier)->toBe($printer->nickname() ?? $printer->officialName())
        ->and($boxSection()['purchasing']['org_suppliers'])->toContain(['value' => $orgSupplier->id, 'label' => $organisation->name])
        ->and($boxSection()['rows'][0]['artwork']['set_price']['needs_trade_unit'])->toBeTrue()
        ->and($boxSection()['rows'][1]['artwork']['set_price'])->toBeNull();

    actingAs($people['designer']);
    patch($priceRoute($firstArtwork), $price)->assertForbidden();
    patch(route('grp.models.product_development.design_section.supplier', ['productDevelopmentDesignSection' => $box->id]), ['packaging_supplier_id' => null])->assertForbidden();
    get(route('grp.product_developments.json.packaging_suppliers', [$productDevelopment->slug]))->assertForbidden();
    expect(collect(GetProductDevelopmentDesignOverview::run($productDevelopment->fresh(), $people['designer'])['sections'])->firstWhere('name', 'Box')['purchasing'])->toBeNull();
    actingAs($this->user);
    expect(collect(get(route('grp.product_developments.json.packaging_suppliers', [$productDevelopment->slug]))->assertOk()->json())->pluck('value'))->toContain($printer->id);

    patch($priceRoute($firstArtwork), $price)->assertSessionHasNoErrors()->assertRedirect();
    $firstArtwork    = $firstArtwork->fresh();
    $supplierProduct = $firstArtwork->supplierProduct;
    $orgStock        = \App\Actions\Procurement\OrgSupplierProducts\ResolveOrgStockForSupplierProduct::run($organisation, $supplierProduct);
    expect($firstArtwork->tradeUnit->code)->toBe($code)
        ->and($supplierProduct->supplier_id)->toBe($printer->id)
        ->and((float) $supplierProduct->cost)->toBe(0.12)
        ->and($supplierProduct->units_per_carton)->toBe(1000)
        ->and($orgStock?->stock->tradeUnits->pluck('id')->all())->toBe([$firstArtwork->trade_unit_id])
        ->and($boxSection()['rows'][0]['artwork']['price']['code'])->toBe($supplierProduct->code)
        ->and($boxSection()['purchasing']['can_order'])->toBeTrue();

    patch($priceRoute($firstArtwork), [...$price, 'code' => null, 'name' => null, 'cost' => 0.15])->assertSessionHasNoErrors();
    expect($firstArtwork->fresh()->supplier_product_id)->toBe($supplierProduct->id)
        ->and((float) $supplierProduct->fresh()->cost)->toBe(0.15);

    post($orderRoute, ['org_supplier_id' => $orgSupplier->id, 'lines' => [['artwork_id' => $secondArtwork->id, 'quantity' => 100]]])->assertSessionHasErrors('lines.0.artwork_id');

    post($orderRoute, ['org_supplier_id' => $orgSupplier->id, 'lines' => [['artwork_id' => $firstArtwork->id, 'quantity' => 5000]]])->assertSessionHasNoErrors()->assertRedirect();
    $purchaseOrder = \App\Models\Procurement\PurchaseOrder::where('parent_type', 'OrgSupplier')->where('parent_id', $orgSupplier->id)->where('state', \App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum::IN_PROCESS)->latest('id')->firstOrFail();
    $line          = $purchaseOrder->purchaseOrderTransactions()->where('supplier_product_id', $supplierProduct->id)->first();
    expect($line)->not->toBeNull()
        ->and((float) $line->quantity_ordered)->toBe(5000.0)
        ->and($line->org_stock_id)->toBe($orgStock->id)
        ->and($purchaseOrder->sample_required)->toBeTrue()
        ->and(collect(\App\Actions\Goods\ProductDevelopment\ProductDevelopmentPurchaseOrders::rows($productDevelopment->fresh()))->pluck('reference'))->toContain($purchaseOrder->reference)
        ->and($boxSection()['rows'][0]['artwork']['price']['orders'][0]['reference'])->toBe($purchaseOrder->reference);

    post($orderRoute, ['org_supplier_id' => $orgSupplier->id, 'lines' => [['artwork_id' => $firstArtwork->id, 'quantity' => 10]]])
        ->assertSessionHasErrors(['lines.0.quantity' => __(':code is already on purchase order :reference, change its quantity there', ['code' => $supplierProduct->code, 'reference' => $purchaseOrder->reference])]);

    $activity = collect(GetProductDevelopmentActivity::make()->handle($productDevelopment->fresh()))->pluck('sentence')->implode(' ');
    expect($activity)->toContain('Set the price of')
        ->and($activity)->toContain('Ordered Box on purchase order '.$purchaseOrder->reference)
        ->and($boxSection()['purchasing']['organisations_without_rights'])->not->toContain($organisation->name);

    $ownerWithoutPurchasing = newGuestUser($this);
    $productDevelopment->update(['owner_id' => $ownerWithoutPurchasing->id]);
    $ownerPurchasing = collect(GetProductDevelopmentDesignOverview::run($productDevelopment->fresh(), $ownerWithoutPurchasing)['sections'])->firstWhere('name', 'Box')['purchasing'];
    expect($ownerPurchasing['org_suppliers'])->toBe([])
        ->and($ownerPurchasing['organisations_without_rights'])->toContain($organisation->name);
});

test('several SKUs of a design section get the same price at once, and an error names the SKU it is about, HELP-5246', function () {
    [$productDevelopment, $people] = developmentWithDesignTeam($this, 3);
    $items                         = $productDevelopment->items()->orderBy('id')->get();
    $box                           = $productDevelopment->designSections()->where('name', 'Box')->firstOrFail();
    $review                        = \App\Actions\Goods\ProductDevelopment\Design\ReviewProductDevelopmentArtwork::make();
    $artworks                      = $items->map(fn ($item) => uploadArtwork($box, $people['designer'], $item->id));
    $review->action($artworks[0]->fresh(), $people['approver'], ['operation' => 'approve']);
    $review->action($artworks[1]->fresh(), $people['approver'], ['operation' => 'approve']);

    $agent        = \App\Actions\SupplyChain\Agent\StoreAgent::make()->action($this->group, \App\Models\SupplyChain\Agent::factory()->definition());
    $printer      = \App\Actions\SupplyChain\Supplier\StoreSupplier::make()->action($agent, \App\Models\SupplyChain\Supplier::factory()->definition());
    $organisation = createOrganisation();
    $orgSupplier  = \App\Models\Procurement\OrgSupplier::where('organisation_id', $organisation->id)->where('supplier_id', $printer->id)->first()
        ?? \App\Actions\Procurement\OrgSupplier\StoreOrgSupplier::make()->action($organisation, $printer);
    \App\Actions\Goods\ProductDevelopment\Design\SetProductDevelopmentDesignSectionSupplier::make()->action($box, ['packaging_supplier_id' => $printer->id]);

    $pricesRoute = route('grp.models.product_development.design_section.prices', ['productDevelopmentDesignSection' => $box->id]);
    $prices      = ['cost' => 0.2, 'units_per_carton' => 500, 'org_supplier_ids' => [$orgSupplier->id]];
    $purchasing  = fn () => collect(GetProductDevelopmentDesignOverview::run($productDevelopment->fresh(), $this->user)['sections'])->firstWhere('name', 'Box')['purchasing'];

    expect($purchasing()['can_price'])->toBeTrue()
        ->and($purchasing()['routes']['prices']['name'])->toBe('grp.models.product_development.design_section.prices');

    patch($pricesRoute, [...$prices, 'artwork_ids' => [$artworks[0]->id, $artworks[2]->id]])->assertSessionHasErrors('artwork_ids.1');

    actingAs($people['designer']);
    patch($pricesRoute, [...$prices, 'artwork_ids' => [$artworks[0]->id]])->assertForbidden();
    actingAs($this->user);

    $taken = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, [
        'code' => \App\Actions\Goods\ProductDevelopment\Design\CreateProductDevelopmentArtworkTradeUnit::suggestedCode($artworks[1]->fresh()),
        'name' => 'Already used',
    ]);
    $artworks[2]->update(['trade_unit_id' => $taken->id]);
    patch($pricesRoute, [...$prices, 'artwork_ids' => [$artworks[0]->id, $artworks[1]->id]])
        ->assertSessionHasErrors(['artwork_ids' => $items[1]->tradeUnit->code.': '.__('A trade unit with this code already exists')]);
    expect($artworks[0]->fresh()->supplier_product_id)->toBeNull();

    $taken->update(['code' => $taken->code.'-OLD']);
    patch($pricesRoute, [...$prices, 'artwork_ids' => [$artworks[0]->id, $artworks[1]->id]])->assertSessionHasNoErrors()->assertRedirect();

    $priced = $artworks->take(2)->map(fn ($artwork) => $artwork->fresh()->supplierProduct);
    expect($priced->pluck('supplier_id')->unique()->all())->toBe([$printer->id])
        ->and($priced->map(fn ($supplierProduct) => (float) $supplierProduct->cost)->all())->toBe([0.2, 0.2])
        ->and($priced->pluck('code')->all())->toBe([
            \App\Actions\Goods\ProductDevelopment\Design\CreateProductDevelopmentArtworkTradeUnit::suggestedCode($artworks[0]->fresh()),
            \App\Actions\Goods\ProductDevelopment\Design\CreateProductDevelopmentArtworkTradeUnit::suggestedCode($artworks[1]->fresh()),
        ])
        ->and($artworks[2]->fresh()->supplier_product_id)->toBeNull();

    patch($pricesRoute, [...$prices, 'cost' => 0.25, 'artwork_ids' => [$artworks[0]->id, $artworks[1]->id]])->assertSessionHasNoErrors();
    expect($artworks->take(2)->map(fn ($artwork) => (float) $artwork->fresh()->supplierProduct->cost)->all())->toBe([0.25, 0.25])
        ->and($artworks->take(2)->map(fn ($artwork) => $artwork->fresh()->supplier_product_id)->all())->toBe($priced->pluck('id')->all());
});

test('a label made and ordered by hand before the Design tab priced it is taken over with its stock, supplier product and orders, HELP-5284', function () {
    [$productDevelopment] = inHouseDevelopment($this, 2);
    [$first, $second]     = $productDevelopment->items()->orderBy('id')->get()->all();
    $box                  = $productDevelopment->designSections()->where('name', 'Box')->firstOrFail();
    $approver             = newGuestUser($this);
    SyncProductDevelopmentMembers::make()->action($productDevelopment, ['members' => [
        ['user_id' => $this->user->id, 'role' => ProductDevelopmentMemberRoleEnum::BUYER->value],
        ['user_id' => $approver->id, 'role' => ProductDevelopmentMemberRoleEnum::APPROVER->value],
    ]]);
    $artworks = collect([$first, $second])->map(function ($item) use ($box, $approver) {
        $artwork = \App\Actions\Goods\ProductDevelopment\Design\UploadProductDevelopmentArtwork::make()->action($box, $this->user, [
            'product_development_item_id' => $item->id,
            'file'                        => UploadedFile::fake()->createWithContent('box-'.Str::random(6).'.pdf', "%PDF-1.4\n%".Str::random(32)."\n%%EOF"),
        ]);
        $artwork->update(['compliance_ok_at' => now()]);

        \App\Actions\Goods\ProductDevelopment\Design\ReviewProductDevelopmentArtwork::make()->action($artwork->fresh(), $approver, ['operation' => 'approve']);

        return $artwork->fresh();
    });

    $agent        = \App\Actions\SupplyChain\Agent\StoreAgent::make()->action($this->group, \App\Models\SupplyChain\Agent::factory()->definition());
    $printer      = \App\Actions\SupplyChain\Supplier\StoreSupplier::make()->action($agent, \App\Models\SupplyChain\Supplier::factory()->definition());
    $organisation = createOrganisation();
    $orgSupplier  = \App\Models\Procurement\OrgSupplier::where('organisation_id', $organisation->id)->where('supplier_id', $printer->id)->first()
        ?? \App\Actions\Procurement\OrgSupplier\StoreOrgSupplier::make()->action($organisation, $printer);
    \App\Actions\Goods\ProductDevelopment\Design\SetProductDevelopmentDesignSectionSupplier::make()->action($box, ['packaging_supplier_id' => $printer->id]);

    $byHand = $artworks->map(function ($artwork) use ($organisation, $orgSupplier) {
        $code      = Str::lower(\App\Actions\Goods\ProductDevelopment\Design\CreateProductDevelopmentArtworkTradeUnit::suggestedCode($artwork->fresh()));
        $tradeUnit = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, ['code' => $code, 'name' => 'Made by hand']);
        $stock     = \App\Actions\Goods\Stock\StoreStock::make()->action($this->group, ['code' => $code, 'name' => 'Made by hand'], strict: false);
        \App\Actions\Goods\Stock\SyncStockTradeUnits::run($stock, [$tradeUnit->id => ['quantity' => 1]]);
        $orgStock  = \App\Actions\Inventory\OrgStock\StoreOrgStock::make()->action($organisation, $stock);
        $product   = \App\Actions\Inventory\OrgStockHasOrgSupplierProduct\StoreSupplierProductForOrgStock::make()->action($orgStock, [
            'org_supplier_id'  => $orgSupplier->id,
            'code'             => $code,
            'name'             => 'Made by hand',
            'cost'             => 0.75,
            'units_per_pack'   => 1,
            'units_per_carton' => 100,
        ])->supplierProduct;

        return ['trade_unit' => $tradeUnit, 'supplier_product' => $product];
    });
    $component = \App\Actions\Goods\ProductDevelopment\Recipe\StoreProductDevelopmentComponent::make()->action($first, ['trade_unit_id' => $byHand[0]['trade_unit']->id, 'quantity' => 1]);
    \App\Actions\Goods\ProductDevelopment\Recipe\ApproveProductDevelopmentComponent::make()->action($component, $this->user, ['approved' => true]);

    $rows = collect(GetProductDevelopmentDesignOverview::run($productDevelopment->fresh(), $this->user)['sections'])->firstWhere('name', 'Box')['rows'];
    expect($rows[0]['artwork']['set_price']['needs_trade_unit'])->toBeFalse()
        ->and($rows[0]['artwork']['set_price']['existing_code'])->toBe($byHand[0]['trade_unit']->code)
        ->and($rows[0]['artwork']['set_price']['needs_quantity'])->toBeFalse()
        ->and($rows[0]['artwork']['create_trade_unit']['existing_code'])->toBe($byHand[0]['trade_unit']->code)
        ->and($rows[1]['artwork']['set_price']['needs_quantity'])->toBeTrue()
        ->and($rows[0]['artwork']['price'])->toBeNull()
        ->and($rows[0]['artwork']['existing_price']['code'])->toBe($byHand[0]['supplier_product']->code)
        ->and($rows[0]['artwork']['existing_price']['cost'])->toBe(0.75)
        ->and($rows[0]['artwork']['existing_price']['units_per_carton'])->toBe(100);

    $approverRow = collect(GetProductDevelopmentDesignOverview::run($productDevelopment->fresh(), $approver)['sections'])->firstWhere('name', 'Box')['rows'][0]['artwork'];
    expect($approverRow['set_price'])->toBeNull()
        ->and($approverRow['existing_price']['cost'])->toBe(0.75);

    $price = ['cost' => 0.8, 'units_per_carton' => 100, 'org_supplier_ids' => [$orgSupplier->id]];
    patch(route('grp.models.product_development.artwork.price', ['productDevelopmentArtwork' => $artworks[0]->id]), $price)->assertSessionHasNoErrors()->assertRedirect();

    $priced = $artworks[0]->fresh();
    expect($priced->trade_unit_id)->toBe($byHand[0]['trade_unit']->id)
        ->and($priced->supplier_product_id)->toBe($byHand[0]['supplier_product']->id)
        ->and((float) $byHand[0]['supplier_product']->fresh()->cost)->toBe(0.8)
        ->and(\App\Models\Goods\TradeUnit::whereRaw('lower(code) = ?', [$byHand[0]['trade_unit']->code])->count())->toBe(1)
        ->and($first->components()->where('trade_unit_id', $byHand[0]['trade_unit']->id)->count())->toBe(1);

    $rows = collect(GetProductDevelopmentDesignOverview::run($productDevelopment->fresh(), $this->user)['sections'])->firstWhere('name', 'Box')['rows'];
    expect($rows[0]['artwork']['price']['cost'])->toBe(0.8)
        ->and($rows[0]['artwork']['existing_price'])->toBeNull()
        ->and($rows[1]['artwork']['existing_price']['code'])->toBe($byHand[1]['supplier_product']->code);

    $secondRoute = route('grp.models.product_development.artwork.price', ['productDevelopmentArtwork' => $artworks[1]->id]);
    patch($secondRoute, $price)->assertSessionHasErrors('quantity');
    patch($secondRoute, [...$price, 'quantity' => 2])->assertSessionHasNoErrors();

    $component = $second->components()->where('trade_unit_id', $byHand[1]['trade_unit']->id)->first();
    expect($artworks[1]->fresh()->supplier_product_id)->toBe($byHand[1]['supplier_product']->id)
        ->and((float) $component->quantity)->toBe(2.0)
        ->and($component->status->value)->toBe('approved')
        ->and(collect(GetProductDevelopmentActivity::make()->handle($productDevelopment->fresh()))->pluck('sentence')->implode(' '))->toContain('Linked the existing trade unit '.$byHand[0]['trade_unit']->code);
});

/**
 * An in-house development whose approved Box artworks were each set up and bought by hand before the Design tab priced them,
 * one SKU per cost, as the ACRS tags and labels were.
 *
 * @param array<int, float> $costs
 *
 * @return array{0: ProductDevelopment, 1: \App\Models\Goods\ProductDevelopmentDesignSection, 2: \Illuminate\Support\Collection, 3: \Illuminate\Support\Collection, 4: \App\Models\SysAdmin\Organisation, 5: \App\Models\Procurement\OrgSupplier}
 */
function handMadePackagingDevelopment(object $test, array $costs): array
{
    [$productDevelopment] = inHouseDevelopment($test, count($costs));
    $box                  = $productDevelopment->designSections()->where('name', 'Box')->firstOrFail();
    $approver             = newGuestUser($test);
    SyncProductDevelopmentMembers::make()->action($productDevelopment, ['members' => [
        ['user_id' => $test->user->id, 'role' => ProductDevelopmentMemberRoleEnum::BUYER->value],
        ['user_id' => $approver->id, 'role' => ProductDevelopmentMemberRoleEnum::APPROVER->value],
    ]]);
    $artworks = $productDevelopment->items()->orderBy('id')->get()->map(function ($item) use ($test, $box, $approver) {
        $artwork = \App\Actions\Goods\ProductDevelopment\Design\UploadProductDevelopmentArtwork::make()->action($box, $test->user, [
            'product_development_item_id' => $item->id,
            'file'                        => UploadedFile::fake()->createWithContent('box-'.Str::random(6).'.pdf', "%PDF-1.4\n%".Str::random(32)."\n%%EOF"),
        ]);
        $artwork->update(['compliance_ok_at' => now()]);
        \App\Actions\Goods\ProductDevelopment\Design\ReviewProductDevelopmentArtwork::make()->action($artwork->fresh(), $approver, ['operation' => 'approve']);

        return $artwork->fresh();
    })->values();

    $agent        = \App\Actions\SupplyChain\Agent\StoreAgent::make()->action($test->group, \App\Models\SupplyChain\Agent::factory()->definition());
    $printer      = \App\Actions\SupplyChain\Supplier\StoreSupplier::make()->action($agent, \App\Models\SupplyChain\Supplier::factory()->definition());
    $organisation = createOrganisation();
    $orgSupplier  = \App\Models\Procurement\OrgSupplier::where('organisation_id', $organisation->id)->where('supplier_id', $printer->id)->first()
        ?? \App\Actions\Procurement\OrgSupplier\StoreOrgSupplier::make()->action($organisation, $printer);
    \App\Actions\Goods\ProductDevelopment\Design\SetProductDevelopmentDesignSectionSupplier::make()->action($box, ['packaging_supplier_id' => $printer->id]);

    $byHand = $artworks->map(function ($artwork, $index) use ($test, $costs, $organisation, $orgSupplier) {
        $code      = Str::lower(\App\Actions\Goods\ProductDevelopment\Design\CreateProductDevelopmentArtworkTradeUnit::suggestedCode($artwork->fresh()));
        $tradeUnit = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($test->group, ['code' => $code, 'name' => 'Made by hand']);
        $stock     = \App\Actions\Goods\Stock\StoreStock::make()->action($test->group, ['code' => $code, 'name' => 'Made by hand'], strict: false);
        \App\Actions\Goods\Stock\SyncStockTradeUnits::run($stock, [$tradeUnit->id => ['quantity' => 1]]);
        $orgStock  = \App\Actions\Inventory\OrgStock\StoreOrgStock::make()->action($organisation, $stock);
        $product   = \App\Actions\Inventory\OrgStockHasOrgSupplierProduct\StoreSupplierProductForOrgStock::make()->action($orgStock, [
            'org_supplier_id'  => $orgSupplier->id,
            'code'             => $code,
            'name'             => 'Made by hand',
            'cost'             => $costs[$index],
            'units_per_pack'   => 1,
            'units_per_carton' => 3000,
        ])->supplierProduct;

        return ['trade_unit' => $tradeUnit, 'stock' => $stock, 'supplier_product' => $product];
    });

    return [$productDevelopment, $box, $artworks, $byHand, $organisation, $orgSupplier];
}

function boxRows(ProductDevelopment $productDevelopment, \App\Models\SysAdmin\User $viewer): array
{
    return collect(GetProductDevelopmentDesignOverview::run($productDevelopment->fresh(), $viewer)['sections'])->firstWhere('name', 'Box')['rows'];
}

test('HELP-5292 hand-made tags show their own price, and Set prices on the section links each to its own trade unit and supplier product without making new ones', function () {
    [$productDevelopment, $box, $artworks, $byHand, , $orgSupplier] = handMadePackagingDevelopment($this, [0.75, 0.8, 0.75]);

    $rows = boxRows($productDevelopment, $this->user);
    expect(collect($rows)->map(fn ($row) => $row['artwork']['price'])->filter()->all())->toBe([])
        ->and(collect($rows)->map(fn ($row) => $row['artwork']['existing_price']['code'])->all())->toBe($byHand->map(fn ($made) => $made['supplier_product']->code)->all())
        ->and(collect($rows)->map(fn ($row) => $row['artwork']['existing_price']['cost'])->all())->toBe([0.75, 0.8, 0.75])
        ->and(collect($rows)->map(fn ($row) => $row['artwork']['existing_price']['units_per_carton'])->unique()->values()->all())->toBe([3000]);

    $counts = fn () => [
        \App\Models\Goods\TradeUnit::count(),
        \App\Models\Goods\Stock::count(),
        \App\Models\SupplyChain\SupplierProduct::count(),
    ];
    $before = $counts();

    patch(route('grp.models.product_development.design_section.prices', ['productDevelopmentDesignSection' => $box->id]), [
        'artwork_ids'      => $artworks->pluck('id')->all(),
        'cost'             => 0.75,
        'units_per_carton' => 3000,
        'org_supplier_ids' => [$orgSupplier->id],
        'quantity'         => 1,
    ])->assertSessionHasNoErrors()->assertRedirect();

    $linked = $artworks->map(fn ($artwork) => $artwork->fresh());
    expect($counts())->toBe($before)
        ->and($linked->pluck('trade_unit_id')->all())->toBe($byHand->map(fn ($made) => $made['trade_unit']->id)->all())
        ->and($linked->pluck('supplier_product_id')->all())->toBe($byHand->map(fn ($made) => $made['supplier_product']->id)->all())
        ->and($byHand->map(fn ($made) => (float) $made['supplier_product']->fresh()->cost)->all())->toBe([0.75, 0.75, 0.75]);

    $rows = boxRows($productDevelopment, $this->user);
    expect(collect($rows)->map(fn ($row) => $row['artwork']['existing_price'])->filter()->all())->toBe([])
        ->and(collect($rows)->map(fn ($row) => $row['artwork']['price']['cost'])->all())->toBe([0.75, 0.75, 0.75]);
});

test('HELP-5292 an existing price comes only from the section\'s supplier and from the live stock Set price then updates', function () {
    [$productDevelopment, $box, $artworks, $byHand, $organisation, $orgSupplier] = handMadePackagingDevelopment($this, [0.75]);
    $existingPrice = fn () => boxRows($productDevelopment, $this->user)[0]['artwork']['existing_price'];
    $setSupplier   = fn ($supplierId) => \App\Actions\Goods\ProductDevelopment\Design\SetProductDevelopmentDesignSectionSupplier::make()->action($box->fresh(), ['packaging_supplier_id' => $supplierId]);
    $printerId     = $box->fresh()->packaging_supplier_id;

    $agent = \App\Actions\SupplyChain\Agent\StoreAgent::make()->action($this->group, \App\Models\SupplyChain\Agent::factory()->definition());
    $setSupplier(\App\Actions\SupplyChain\Supplier\StoreSupplier::make()->action($agent, \App\Models\SupplyChain\Supplier::factory()->definition())->id);
    expect($existingPrice())->toBeNull();

    $setSupplier($printerId);
    expect($existingPrice()['cost'])->toBe(0.75);

    $byHand[0]['stock']->update(['state' => \App\Enums\Goods\Stock\StockStateEnum::DISCONTINUED]);
    $code      = $byHand[0]['trade_unit']->code.'-b';
    $liveStock = \App\Actions\Goods\Stock\StoreStock::make()->action($this->group, ['code' => $code, 'name' => 'Bought again by hand'], strict: false);
    \App\Actions\Goods\Stock\SyncStockTradeUnits::run($liveStock, [$byHand[0]['trade_unit']->id => ['quantity' => 1]]);
    $liveProduct = \App\Actions\Inventory\OrgStockHasOrgSupplierProduct\StoreSupplierProductForOrgStock::make()->action(
        \App\Actions\Inventory\OrgStock\StoreOrgStock::make()->action($organisation, $liveStock),
        ['org_supplier_id' => $orgSupplier->id, 'code' => $code, 'name' => 'Bought again by hand', 'cost' => 0.9, 'units_per_pack' => 1, 'units_per_carton' => 3000]
    )->supplierProduct;

    expect($existingPrice()['code'])->toBe($liveProduct->code)
        ->and($existingPrice()['cost'])->toBe(0.9);

    patch(route('grp.models.product_development.artwork.price', ['productDevelopmentArtwork' => $artworks[0]->id]), [
        'cost'             => 0.95,
        'units_per_carton' => 3000,
        'org_supplier_ids' => [$orgSupplier->id],
        'quantity'         => 1,
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect($artworks[0]->fresh()->supplier_product_id)->toBe($liveProduct->id)
        ->and((float) $liveProduct->fresh()->cost)->toBe(0.95)
        ->and((float) $byHand[0]['supplier_product']->fresh()->cost)->toBe(0.75);
});

test('HELP-5292 the buyer\'s list leaves out orders not received, suggests the newest five to purchasing only, and an unlinked order comes back as a suggestion', function () {
    [$productDevelopment] = inHouseDevelopment($this);
    $item                 = $productDevelopment->items()->orderBy('id')->firstOrFail();
    $tag                  = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, ['code' => 'TAG-'.Str::upper(Str::random(5)), 'name' => 'Tag made by hand']);
    \App\Actions\Goods\ProductDevelopment\Recipe\StoreProductDevelopmentComponent::make()->action($item, ['trade_unit_id' => $tag->id, 'quantity' => 500]);

    $sourced = developmentWithSupplier($this);
    LinkProductDevelopmentSupplierProduct::make()->action($sourced->items->first(), $this->user, ['code' => 'SP-'.Str::upper(Str::random(6)), 'cost' => 1.25, 'units_per_pack' => 1, 'units_per_carton' => 12]);
    $historicSupplierProduct = $sourced->items->first()->fresh()->supplierProduct->historicSupplierProduct;
    $otherOrganisation       = \App\Models\SysAdmin\Organisation::where('code', 'pdo2')->first()
        ?? \App\Actions\SysAdmin\Organisation\StoreOrganisation::make()->action($this->group, [...\App\Models\SysAdmin\Organisation::factory()->definition(), 'code' => 'pdo2', 'type' => \App\Enums\SysAdmin\Organisation\OrganisationTypeEnum::SHOP]);
    $orderingTag             = function (int $minutesAfterStart) use ($sourced, $historicSupplierProduct, $tag, $productDevelopment, $otherOrganisation) {
        $purchaseOrder = purchaseOrderFor($this, $sourced->supplier, $historicSupplierProduct);
        $purchaseOrder->purchaseOrderTransactions()->firstOrFail()->orgStock->tradeUnits()->attach($tag->id, ['quantity' => 1]);
        $purchaseOrder->updateQuietly(['organisation_id' => $otherOrganisation->id, 'created_at' => $productDevelopment->created_at->copy()->addMinutes($minutesAfterStart)]);

        return $purchaseOrder;
    };
    $orders = collect(range(1, 6))->map(fn ($minutes) => $orderingTag($minutes));
    $orderingTag(10)->updateQuietly(['state' => \App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum::NOT_RECEIVED]);

    $row        = fn ($viewer) => collect(\App\Actions\Goods\ProductDevelopment\UI\GetProductDevelopmentBuyersList::run($productDevelopment->fresh(), $viewer)['rows'])->firstWhere('trade_unit_id', $tag->id);
    $suggested  = fn () => collect($row($this->user)['suggested_purchase_orders'])->pluck('reference')->all();
    $newestFive = $orders->reverse()->take(5)->pluck('reference')->values()->all();

    expect($suggested())->toBe($newestFive)
        ->and($row(newGuestUser($this))['suggested_purchase_orders'])->toBe([]);

    $linkRoute = route('grp.models.product_development.component_purchase_order', ['productDevelopment' => $productDevelopment->id]);
    patch($linkRoute, ['trade_unit_id' => $tag->id, 'purchase_order_ids' => [$orders[5]->id], 'operation' => 'link'])->assertRedirect();

    expect(collect($row($this->user)['purchase_orders'])->pluck('reference')->all())->toBe([$orders[5]->reference])
        ->and($suggested())->toBe($orders->take(5)->reverse()->pluck('reference')->values()->all());

    patch($linkRoute, ['trade_unit_id' => $tag->id, 'purchase_order_ids' => [$orders[5]->id], 'operation' => 'unlink'])->assertRedirect();

    expect($row($this->user)['purchase_orders'])->toBe([])
        ->and($suggested())->toBe($newestFive);
});

test('a design round inside a sentence keeps the capital a language gives its nouns', function () {
    app()->setLocale('de');
    $german = App\Enums\Goods\ProductDevelopment\ProductDevelopmentDesignRoundEnum::sentenceLabels()['concept'];
    app()->setLocale('en');

    expect($german)->toBe('Konzept')
        ->and(App\Enums\Goods\ProductDevelopment\ProductDevelopmentDesignRoundEnum::sentenceLabels()['concept'])->toBe('concept')
        ->and(__('Design the :round of :family', ['round' => App\Enums\Goods\ProductDevelopment\ProductDevelopmentDesignRoundEnum::sentenceLabels()['concept'], 'family' => 'Bath bombs']))->toBe('Design the concept of Bath bombs');
});

test('an AI translation of the label text is kept with the SKU, marked out of date when the English text changes, and can be redone or removed', function () {
    [$productDevelopment, $people] = developmentWithDesignTeam($this, 1);
    $item                 = $productDevelopment->items()->with('tradeUnit')->firstOrFail();
    $translate            = \App\Actions\Helpers\Translations\Translate::shouldRun();
    $translate->andReturn('Texte français', 'Nouveau texte français');
    $content = fn () => \App\Actions\Goods\ProductDevelopment\Json\GetProductDevelopmentItemLabelContent::run($productDevelopment->fresh(), $item->fresh());

    \App\Actions\Goods\ProductDevelopment\Json\TranslateProductDevelopmentLabel::make()->action($item, $this->user, ['language' => 'fr']);
    $translations = $content()['translations'];
    expect($translations)->toHaveCount(1)
        ->and($translations[0]['language'])->toBe('fr')
        ->and($translations[0]['text'])->toBe('Texte français')
        ->and($translations[0]['outdated'])->toBeFalse()
        ->and($content()['translate_route']['name'])->toBe('grp.models.product_development.item.label_translation.store');

    $item->tradeUnit->update(['name' => 'A renamed product '.Str::random(4)]);
    expect($content()['translations'][0]['outdated'])->toBeTrue();

    \App\Actions\Goods\ProductDevelopment\Json\TranslateProductDevelopmentLabel::make()->action($item->fresh(), $this->user, ['language' => 'fr']);
    $translations = $content()['translations'];
    expect($translations)->toHaveCount(1)
        ->and($translations[0]['text'])->toBe('Nouveau texte français')
        ->and($translations[0]['outdated'])->toBeFalse();

    actingAs($people['approver']);
    post(route('grp.models.product_development.item.label_translation.store', ['productDevelopmentItem' => $item->id]), ['language' => 'fr'])->assertForbidden();
    delete(route('grp.models.product_development.label_translation.delete', ['labelTranslation' => $translations[0]['id']]))->assertForbidden();

    \App\Actions\Goods\ProductDevelopment\DeleteProductDevelopmentLabelTranslation::make()->handle(\App\Models\Goods\ProductDevelopmentLabelTranslation::findOrFail($translations[0]['id']));
    expect($content()['translations'])->toBe([]);
});

test('the AI pre-check reads an artwork against the approved label content, compares the barcode numbers itself, and only advises', function () {
    config(['services.openrouter.api_key' => 'test-key', 'services.product_development_artwork_check.model' => 'test/model']);
    [$productDevelopment, $people] = developmentWithDesignTeam($this, 1);
    $item                          = $productDevelopment->items()->with('tradeUnit')->firstOrFail();
    $item->tradeUnit->update(['barcode' => '5056375612345']);
    $label   = $productDevelopment->designSections()->where('name', 'Label')->firstOrFail();
    $artwork = uploadArtwork($label, $people['designer'], $item->id);

    \Illuminate\Support\Facades\Http::fake([
        'openrouter.ai/*' => \Illuminate\Support\Facades\Http::sequence()
            ->push(['choices' => [['message' => ['content' => json_encode([
                'items'           => [['key' => 'text.product_name', 'status' => 'differs', 'note' => 'Printed as "Lavendar oil"']],
                'issues'          => [['kind' => 'spelling', 'text' => 'Lavender is misspelt', 'quote' => 'Lavendar oil']],
                'barcode_numbers' => ['5056375612345', '4006381333931'],
                'summary'         => 'The product name is misspelt.',
            ])]]]])
            ->push(['error' => 'down'], 500),
    ]);

    $check = \App\Actions\Goods\ProductDevelopment\Design\CheckProductDevelopmentArtworkWithAi::make()->action($artwork->fresh(), $people['designer'])->fresh();
    $items = collect($check->result['items'])->keyBy('key');

    expect($check->state)->toBe(\App\Models\Goods\ProductDevelopmentArtworkCheck::DONE)
        ->and($check->version)->toBe($artwork->version)
        ->and($check->model)->toBe('test/model')
        ->and($check->result['carries_label_text'])->toBeTrue()
        ->and($items['text.product_name']['status'])->toBe('differs')
        ->and($items['text.product_name']['note'])->toBe('Printed as "Lavendar oil"')
        ->and($items['text.product_name']['expected'])->toBe($item->tradeUnit->name)
        ->and($check->result['issues'][0]['kind'])->toBe('spelling')
        ->and(collect($check->result['barcodes'])->firstWhere('level', 'unit')['status'])->toBe('read_by_ai')
        ->and(collect($check->result['barcodes'])->firstWhere('value', '4006381333931')['status'])->toBe('unknown')
        ->and($artwork->fresh()->status)->toBe(\App\Enums\Goods\ProductDevelopment\ProductDevelopmentArtworkStatusEnum::IN_REVIEW);

    \Illuminate\Support\Facades\Http::assertSent(fn ($request) => $request['provider'] === ['data_collection' => 'deny']
        && $request['model'] === 'test/model'
        && data_get($request['messages'], '0.content.1.type') === 'file');

    $row = collect(GetProductDevelopmentDesignOverview::run($productDevelopment->fresh(), $people['approver'])['sections'])->firstWhere('name', 'Label')['rows'][0]['artwork'];
    expect($row['ai_check']['can_run'])->toBeTrue()
        ->and($row['ai_check']['check']['state'])->toBe('done')
        ->and(\App\Actions\Goods\ProductDevelopment\Json\GetProductDevelopmentArtworkCheck::run($productDevelopment, $artwork->fresh())['check']['version'])->toBe($artwork->version);

    $failed = \App\Actions\Goods\ProductDevelopment\Design\CheckProductDevelopmentArtworkWithAi::make()->action($artwork->fresh(), $people['designer'])->fresh();
    expect($failed->id)->toBe($check->id)
        ->and($failed->state)->toBe(\App\Models\Goods\ProductDevelopmentArtworkCheck::FAILED)
        ->and($failed->error)->toBe('The artwork could not be checked.');

    $failed->update(['state' => \App\Models\Goods\ProductDevelopmentArtworkCheck::CHECKING]);
    $running = \App\Actions\Goods\ProductDevelopment\Design\CheckProductDevelopmentArtworkWithAi::make()->action($artwork->fresh(), $people['designer'])->fresh();
    expect($running->state)->toBe(\App\Models\Goods\ProductDevelopmentArtworkCheck::CHECKING);

    $this->travel(\App\Models\Goods\ProductDevelopmentArtworkCheck::RUNNING_FOR_MINUTES + 1)->minutes();
    expect(\App\Actions\Goods\ProductDevelopment\Design\CheckProductDevelopmentArtworkWithAi::payload($running->fresh()))
        ->toMatchArray(['state' => 'failed', 'error' => 'The check did not finish, please run it again.']);
    $this->travelBack();

    $older = \App\Models\Goods\ProductDevelopmentArtworkCheck::create(['artwork_id' => $artwork->id, 'version' => $artwork->version - 1, 'state' => 'checking']);
    expect(\App\Actions\Goods\ProductDevelopment\Design\CheckProductDevelopmentArtworkWithAi::make()->handle($older)->fresh()->state)->toBe('failed');

    $unit = [['level' => 'unit', 'label' => 'Unit', 'value' => '5056375612345']];
    expect(\App\Actions\Goods\ProductDevelopment\Design\CheckProductDevelopmentArtworkWithAi::barcodes($unit, "EAN 5 056375 612345\nNet 500 g", [])[0]['status'])->toBe('found')
        ->and(\App\Actions\Goods\ProductDevelopment\Design\CheckProductDevelopmentArtworkWithAi::barcodes($unit, "Lot 5056\nWeight 375612345 g", [])[0]['status'])->toBe('not_found');
});

test('the AI check sends a slim copy of a print-resolution artwork, keeping its text', function () {
    if (!\Illuminate\Support\Facades\Process::run(['which', 'gs'])->successful()) {
        $this->markTestSkipped('Ghostscript is not installed');
    }
    $image   = random_bytes(1500 * 1500 * 3);
    $content = 'q 100 0 0 50 10 10 cm /Im Do Q BT /F 24 Tf 50 200 Td (ROSES OF SAWREY ROOM SPRAY) Tj ET';
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 600 300] /Resources << /XObject << /Im 4 0 R >> /Font << /F 6 0 R >> >> /Contents 5 0 R >>',
        "<< /Type /XObject /Subtype /Image /Width 1500 /Height 1500 /ColorSpace /DeviceRGB /BitsPerComponent 8 /Length ".strlen($image)." >>\nstream\n$image\nendstream",
        '<< /Length '.strlen($content)." >>\nstream\n$content\nendstream",
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
    ];
    $pdf     = "%PDF-1.4\n";
    $offsets = [];
    foreach ($objects as $index => $object) {
        $offsets[] = strlen($pdf);
        $pdf       .= ($index + 1)." 0 obj\n$object\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf  .= "xref\n0 7\n0000000000 65535 f \n".implode('', array_map(fn ($offset) => sprintf("%010d 00000 n \n", $offset), $offsets))
        ."trailer\n<< /Size 7 /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";

    $slim = \App\Actions\Goods\ProductDevelopment\Design\CheckProductDevelopmentArtworkWithAi::slim($pdf);

    expect(strlen($slim))->toBeLessThan(strlen($pdf) / 10)
        ->and((new \Smalot\PdfParser\Parser())->parseContent($slim)->getText())->toContain('ROSES OF SAWREY ROOM SPRAY')
        ->and(\App\Actions\Goods\ProductDevelopment\Design\CheckProductDevelopmentArtworkWithAi::slim('small, sent untouched'))->toBe('small, sent untouched')
        ->and(\App\Actions\Goods\ProductDevelopment\Design\CheckProductDevelopmentArtworkWithAi::slim(str_repeat('not a pdf ', 500_000)))->toBe(str_repeat('not a pdf ', 500_000));
});

test('a cancelled development leaves the list and the All count, and shows under Cancelled, HELP-4776', function () {
    $productDevelopment = storeDevelopmentWithNewSkus($this, 1);
    $productDevelopment->updateQuietly(['status' => ProductDevelopmentStatusEnum::CANCELLED]);

    $response = get(route('grp.product_developments.index', ['perPage' => 500]))->assertOk();
    $props    = $response->viewData('page')['props'];

    expect(collect($props['data']['data'])->pluck('code'))->not->toContain($productDevelopment->code)
        ->and($props['filterBar']['counts']['all'])->toBe($props['data']['meta']['total']);

    get(route('grp.product_developments.index', ['filter' => ['status' => 'cancelled'], 'perPage' => 500]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('data.data', fn ($rows) => collect($rows)->pluck('code')->contains($productDevelopment->code)));
});

test('the To produce board lists the trial runs a development asks for, counts those waiting for an artisan, and assigns and releases them, HELP-4839', function () {
    [$productDevelopment, $production] = inHouseDevelopment($this, 2);
    [$first, $second]                  = $productDevelopment->items()->orderBy('position')->get()->all();
    $artisan                           = \App\Actions\HumanResources\Employee\StoreEmployee::make()->action($production->organisation, [
        ...\App\Models\HumanResources\Employee::factory()->make(['organisation_id' => $production->organisation_id])->toArray(),
        'worker_number'   => 'W'.uniqid(),
        'alias'           => 'Alias '.uniqid(),
        'type'            => \App\Enums\HumanResources\Employee\EmployeeTypeEnum::EMPLOYEE,
        'employment_type' => \App\Enums\HumanResources\Employee\EmploymentTypeEnum::FULL_TIME,
        'state'           => \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING,
    ]);

    [$waiting, $released] = \App\Actions\Goods\ProductDevelopment\Recipe\CreateProductDevelopmentSampleJob::make()->action($productDevelopment->fresh(), $this->user, ['item_ids' => [$first->id, $second->id], 'quantity' => 3]);
    $released->jobOrderItems()->firstOrFail()->tasks()->update(['employee_id' => $artisan->id]);
    \App\Actions\Production\JobOrder\ConfirmJobOrder::make()->action($released);

    $board = fn () => get(route('grp.org.productions.show.to_produce.index', [$production->organisation->slug, $production->slug]))->assertOk()->viewData('page')['props']['trialRuns'];
    $runs  = collect($board()['runs'])->keyBy('id');
    expect($board()['unassigned'])->toBe(1)
        ->and($runs->keys()->all())->toBe([$waiting->id, $released->id])
        ->and($runs[$waiting->id]['awaiting_release'])->toBeTrue()
        ->and($runs[$waiting->id]['can_pick_artisan'])->toBeTrue()
        ->and($runs[$waiting->id]['artisans'])->toBe([])
        ->and($runs[$waiting->id]['development'])->toBe(['code' => $productDevelopment->code, 'name' => $productDevelopment->name, 'slug' => $productDevelopment->slug])
        ->and($runs[$waiting->id]['artefacts'][0]['quantity'])->toEqual(3)
        ->and($runs[$waiting->id]['stages'])->toBe(['Step 1 – '.\App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentRecipes::formulations($first)->first()->name])
        ->and($runs[$released->id]['awaiting_release'])->toBeFalse()
        ->and($runs[$released->id]['artisans'])->toBe([$artisan->contact_name])
        ->and($runs[$released->id]['can_pick_artisan'])->toBeFalse();

    patch(route('grp.models.job-order.update', ['jobOrder' => $waiting->id]), ['employee_id' => $artisan->id])->assertSessionHasNoErrors();
    patch(route('grp.models.job-order.confirm', ['jobOrder' => $waiting->id]))->assertSessionHasNoErrors();
    expect($board()['unassigned'])->toBe(0)
        ->and(collect($board()['runs'])->firstWhere('id', $waiting->id)['artisans'])->toBe([$artisan->contact_name]);
});

test('a blend is formulated as shares of a sample, its recipe in Production is units per kg of blend, and it stays a draft until every share has its units, HELP-4852', function () {
    [$productDevelopment, $production] = inHouseDevelopment($this, 2);
    [$item, $other] = $productDevelopment->items()->with(['tradeUnit', 'artefact'])->orderBy('id')->get()->all();
    $stage = \App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentRecipes::formulations($item)->first();
    patch(route('grp.models.product_development.formulation.update', ['productDevelopmentFormulation' => $stage->id]), ['name' => 'EO Blend', 'type' => 'base_blend'])->assertSessionHasNoErrors();
    post(route('grp.models.product_development.item.formulation.store', ['productDevelopmentItem' => $item->id]), ['name' => 'Body wash', 'type' => 'finished_product'])->assertSessionHasNoErrors();

    $other->tradeUnit->update(['net_weight' => 10000]);
    $vanilla  = \App\Actions\Production\RawMaterial\StoreRawMaterial::make()->action($production, ['type' => 'stock', 'code' => 'VAN'.$item->id, 'description' => 'Vanilla (KG)', 'unit' => 'kilogram']);
    $cedar    = \App\Actions\Production\RawMaterial\StoreRawMaterial::make()->action($production, ['type' => 'stock', 'code' => 'CED'.$item->id, 'description' => 'Cedarwood 10 kg drum', 'unit' => 'unit', 'trade_unit_id' => $other->trade_unit_id]);
    $patchouli = \App\Actions\Production\RawMaterial\StoreRawMaterial::make()->action($production, ['type' => 'stock', 'code' => 'PAT'.$item->id, 'description' => 'Patchouli', 'unit' => 'unit']);

    $jobOrder = \App\Actions\Goods\ProductDevelopment\Recipe\CreateProductDevelopmentSampleJob::make()->action($productDevelopment->fresh(), $this->user, ['item_ids' => [$item->id], 'quantity' => 1])[0];
    $sample   = $item->samples()->where('number', 1)->firstOrFail();
    $blend    = $sample->workingArtefact();
    $step     = \App\Models\Production\ArtefactManufactureTask::where('artefact_id', $blend->id)->orderBy('position')->firstOrFail();

    \App\Actions\Production\Artefact\AttachRawMaterialToRecipeStep::make()->action($step, ['raw_material_id' => $vanilla->id, 'quantity_per_unit' => 0.2]);
    $form = get(route('grp.json.production.job_order.trial_run_brief', ['jobOrder' => $jobOrder->id]))->json('brief.form.percentages');
    expect($form['recipe_step_id'])->toBe($step->id)->and($form['sample_unit'])->toBe('g')
        ->and(collect($form['lines'])->pluck('percent', 'code')->all())->toEqual(['VAN'.$item->id => 100.0]);

    $record = fn (array $shares, string $unit = 'g') => post(route('grp.models.job-order.trial_run_formulation', ['jobOrder' => $jobOrder->id]), [
        'sample_size' => 100, 'sample_unit' => $unit, 'recipe_step_id' => $step->id,
        'lines'       => collect($shares)->map(fn ($percent, $id) => ['raw_material_id' => $id, 'percent' => $percent])->values()->all(),
    ]);
    $record([$vanilla->id => 50, $cedar->id => 30, $patchouli->id => 10])->assertSessionHasErrors('formulation');
    $record([$vanilla->id => 50, $cedar->id => 30, $patchouli->id => 20])->assertRedirect()->assertSessionHasNoErrors();

    $recipeOf = fn () => \App\Models\Production\RecipeStepRawMaterial::where('artefact_manufacture_task_id', $step->id)->pluck('quantity_per_unit', 'raw_material_id')->map(fn ($quantity) => (float) $quantity)->all();
    $lines    = collect($sample->fresh()->recipe['formulation']['lines'])->keyBy('raw_material_id');
    expect($recipeOf())->toEqual([$vanilla->id => 0.5, $cedar->id => 0.03])
        ->and($lines[$vanilla->id]['sample_quantity'])->toEqual(50)
        ->and($lines[$patchouli->id]['units_per_kg'])->toBeNull()
        ->and((float) $sample->fresh()->batch_size)->toEqual(100.0)
        ->and($sample->fresh()->batch_unit)->toBe('g')
        ->and($jobOrder->fresh()->data['formulation']['recipe']['formulation']['sample_unit'])->toBe('g');

    \App\Actions\Goods\ProductDevelopment\Recipe\SubmitProductDevelopmentSample::make()->action($sample->fresh(), $this->user);
    \App\Actions\Goods\ProductDevelopment\Recipe\ReviewProductDevelopmentSample::make()->action($sample->fresh(), $this->user, ['operation' => 'approve']);
    expect(\App\Models\Production\RawMaterial::where('artefact_id', $blend->id)->exists())->toBeFalse();

    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'formulation']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('formulation.skus.0.formulations.0.percentages.trial_run', '01')
            ->where('formulation.skus.0.formulations.0.percentages.pending', 1)
            ->where('formulation.skus.0.formulations.0.percentages.sample_unit', 'g')
            ->where('formulation.skus.0.formulations.0.percentages.can_set_units', true)
            ->where('formulation.skus.0.formulations.0.percentages.approved_by', $this->user->contact_name ?: $this->user->username)
            ->where('formulation.skus.0.formulations.1.percentages', null));

    $units = fn (array $lines) => post(route('grp.models.product_development.sample.units', ['productDevelopmentSample' => $sample->id]), ['lines' => $lines]);
    $units([['raw_material_id' => $vanilla->id, 'units_per_kg' => 0.4]])->assertSessionHasErrors('lines.0.raw_material_id');

    $owner = newGuestUser($this);
    $productDevelopment->update(['owner_id' => $owner->id]);
    $productionMember = newGuestUser($this);
    $productDevelopment->members()->create(['user_id' => $productionMember->id, 'role' => 'production']);
    expect(\App\Actions\Goods\ProductDevelopment\Recipe\SetProductDevelopmentSampleUnits::canSet($owner, $sample->fresh()))->toBeFalse()
        ->and(\App\Actions\Goods\ProductDevelopment\Recipe\SetProductDevelopmentSampleUnits::canSet($productionMember, $sample->fresh()))->toBeTrue();
    actingAs($owner);
    $units([['raw_material_id' => $patchouli->id, 'units_per_kg' => 0.25]])->assertForbidden();
    $productDevelopment->update(['owner_id' => $this->user->id]);
    actingAs($this->user);

    $blend->update(['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::CANCELLED]);
    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'formulation']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('formulation.skus.0.formulations.0.artefact.is_cancelled', true)
            ->where('formulation.skus.0.formulations.0.can_create_artefact', true)
            ->where('formulation.skus.0.formulations.0.approved_by', $this->user->contact_name ?: $this->user->username)
            ->where('formulation.skus.0.formulations.1.blends_made_on_sku', []));
    post(route('grp.models.product_development.formulation.artefact', ['productDevelopmentFormulation' => $stage->id]))->assertSessionHasNoErrors();
    $renewed   = $stage->fresh()->artefact;
    $renewedOf = fn () => collect(\App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentRecipes::recipe($renewed)['ingredients'])->pluck('quantity', 'code')->all();
    expect($renewed->id)->not->toBe($blend->id)
        ->and($renewed->code)->toBe($blend->code.'-2')
        ->and($renewedOf())->toEqual(['VAN'.$item->id => 0.5, 'CED'.$item->id => 0.03])
        ->and(\App\Models\Production\RawMaterial::where('artefact_id', $renewed->id)->exists())->toBeFalse();

    $units([['raw_material_id' => $patchouli->id, 'units_per_kg' => 0.25]])->assertRedirect()->assertSessionHasNoErrors();
    expect($renewedOf())->toEqual(['VAN'.$item->id => 0.5, 'CED'.$item->id => 0.03, 'PAT'.$item->id => 0.25])
        ->and($recipeOf())->toEqual([$vanilla->id => 0.5, $cedar->id => 0.03])
        ->and(\App\Actions\Goods\ProductDevelopment\Recipe\FormulationPercentages::hasPendingUnits($sample->fresh()))->toBeFalse()
        ->and(collect($sample->fresh()->recipe['formulation']['lines'])->pluck('percent', 'raw_material_id')->all())->toEqual([$vanilla->id => 50, $cedar->id => 30, $patchouli->id => 20])
        ->and(\App\Models\Production\RawMaterial::where('artefact_id', $renewed->id)->value('type')?->value)->toBe('intermediate')
        ->and(\App\Actions\Goods\ProductDevelopment\Recipe\FormulationPercentages::unitsPerKg(30, 'ml', 1.0))->toBeNull()
        ->and(\App\Actions\Goods\ProductDevelopment\Recipe\FormulationPercentages::unitsPerKg(0.000001, 'g', 25.0))->toBeNull();
});

test('a blend weighs its raw materials through their SKO, a sample in ml waits for units by hand that are kept while the share stays, the next run starts from the last formulation, and a run on the SKU artefact stays per piece, HELP-4852', function () {
    [$productDevelopment, $production] = inHouseDevelopment($this, 2);
    [$item, $other] = $productDevelopment->items()->with(['tradeUnit', 'artefact'])->orderBy('id')->get()->all();
    $stage = \App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentRecipes::formulations($item)->first();
    patch(route('grp.models.product_development.formulation.update', ['productDevelopmentFormulation' => $stage->id]), ['name' => 'EO Blend', 'type' => 'base_blend'])->assertSessionHasNoErrors();
    post(route('grp.models.product_development.item.formulation.store', ['productDevelopmentItem' => $item->id]), ['name' => 'Body wash', 'type' => 'finished_product'])->assertSessionHasNoErrors();

    $other->tradeUnit->update(['net_weight' => 5000]);
    $stock    = \App\Actions\Goods\Stock\StoreStock::make()->action($this->group, array_merge(\App\Models\Goods\Stock::factory()->definition(), ['state' => \App\Enums\Goods\Stock\StockStateEnum::ACTIVE]));
    $orgStock = \App\Actions\Inventory\OrgStock\StoreOrgStock::make()->action($production->organisation, $stock, \App\Models\Inventory\OrgStock::factory()->definition());
    $orgStock->tradeUnits()->sync([$other->trade_unit_id => ['quantity' => 2]]);
    $drum    = \App\Actions\Production\RawMaterial\StoreRawMaterial::make()->action($production, ['type' => 'stock', 'code' => 'DRM'.$item->id, 'description' => 'Fragrance 10 kg drum', 'unit' => 'unit', 'org_stock_id' => $orgStock->id]);
    $vanilla = \App\Actions\Production\RawMaterial\StoreRawMaterial::make()->action($production, ['type' => 'stock', 'code' => 'VNL'.$item->id, 'description' => 'Vanilla (KG)', 'unit' => 'kilogram']);
    expect(\App\Actions\Goods\ProductDevelopment\Recipe\FormulationPercentages::kgPerUnit($drum->fresh()))->toEqual(10.0);

    $jobOrder = \App\Actions\Goods\ProductDevelopment\Recipe\CreateProductDevelopmentSampleJob::make()->action($productDevelopment->fresh(), $this->user, ['item_ids' => [$item->id], 'quantity' => 1])[0];
    $sample   = $item->samples()->where('number', 1)->firstOrFail();
    $step     = \App\Models\Production\ArtefactManufactureTask::where('artefact_id', $sample->workingArtefact()->id)->orderBy('position')->firstOrFail();
    $recipeOf = fn () => \App\Models\Production\RecipeStepRawMaterial::where('artefact_manufacture_task_id', $step->id)->pluck('quantity_per_unit', 'raw_material_id')->map(fn ($quantity) => (float) $quantity)->all();
    $record   = fn (array $shares, string $unit) => post(route('grp.models.job-order.trial_run_formulation', ['jobOrder' => $jobOrder->id]), [
        'sample_size' => 200, 'sample_unit' => $unit, 'recipe_step_id' => $step->id,
        'lines'       => collect($shares)->map(fn ($percent, $id) => ['raw_material_id' => $id, 'percent' => $percent])->values()->all(),
    ]);

    $record([$drum->id => 40, $vanilla->id => 60], 'g')->assertSessionHasNoErrors();
    expect($recipeOf())->toEqual([$drum->id => 0.04, $vanilla->id => 0.6]);

    $record([$drum->id => 40, $vanilla->id => 60], 'ml')->assertSessionHasNoErrors();
    expect($recipeOf())->toBe([])
        ->and(\App\Actions\Goods\ProductDevelopment\Recipe\FormulationPercentages::pendingLines($sample->fresh()->recipe))->toHaveCount(2)
        ->and(collect($sample->fresh()->recipe['formulation']['lines'])->pluck('sample_quantity', 'raw_material_id')->all())->toEqual([$vanilla->id => 120, $drum->id => 80]);

    \App\Actions\Goods\ProductDevelopment\Recipe\SetProductDevelopmentSampleUnits::make()->action($sample->fresh(), ['lines' => [['raw_material_id' => $drum->id, 'units_per_kg' => 0.035], ['raw_material_id' => $vanilla->id, 'units_per_kg' => 0.52]]]);
    expect($recipeOf())->toEqual([$drum->id => 0.035, $vanilla->id => 0.52])
        ->and($jobOrder->fresh()->data['formulation']['recipe']['formulation']['lines'][0]['manual'])->toBeTrue();

    $record([$drum->id => 40, $vanilla->id => 60], 'ml')->assertSessionHasNoErrors();
    expect($recipeOf())->toEqual([$drum->id => 0.035, $vanilla->id => 0.52]);
    $record([$drum->id => 45, $vanilla->id => 55], 'ml')->assertSessionHasNoErrors();
    expect($recipeOf())->toBe([]);

    \App\Actions\Goods\ProductDevelopment\Recipe\SetProductDevelopmentSampleUnits::make()->action($sample->fresh(), ['lines' => [['raw_material_id' => $drum->id, 'units_per_kg' => 0.04], ['raw_material_id' => $vanilla->id, 'units_per_kg' => 0.5]]]);
    \App\Actions\Goods\ProductDevelopment\Recipe\SubmitProductDevelopmentSample::make()->action($sample->fresh(), $this->user);
    \App\Actions\Goods\ProductDevelopment\Recipe\ReviewProductDevelopmentSample::make()->action($sample->fresh(), $this->user, ['operation' => 'request_changes', 'comment' => 'Less vanilla']);
    $nextJob = \App\Actions\Goods\ProductDevelopment\Recipe\CreateProductDevelopmentSampleJob::make()->action($productDevelopment->fresh(), $this->user, ['item_ids' => [$item->id], 'quantity' => 1])[0];
    $form    = get(route('grp.json.production.job_order.trial_run_brief', ['jobOrder' => $nextJob->id]))->json('brief.form.percentages');
    expect($form['sample_unit'])->toBe('ml')
        ->and(collect($form['lines'])->pluck('percent', 'raw_material_id')->all())->toEqual([$vanilla->id => 55, $drum->id => 45]);
    post(route('grp.models.product_development.sample.units', ['productDevelopmentSample' => $sample->id]), ['lines' => [['raw_material_id' => $drum->id, 'units_per_kg' => 0.04]]])->assertSessionHasErrors('lines');
    post(route('grp.models.job-order.trial_run_formulation', ['jobOrder' => $nextJob->id]), ['sample_size' => 200, 'sample_unit' => 'ml', 'recipe_step_id' => $step->id, 'lines' => [['raw_material_id' => $drum->id, 'percent' => 45], ['raw_material_id' => $vanilla->id, 'percent' => 55]]])->assertSessionHasNoErrors();
    expect($recipeOf())->toEqual([$drum->id => 0.04, $vanilla->id => 0.5]);

    $otherStage = \App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentRecipes::formulations($other)->first();
    $otherJob   = \App\Actions\Goods\ProductDevelopment\Recipe\CreateProductDevelopmentSampleJob::make()->action($productDevelopment->fresh(), $this->user, ['item_ids' => [$other->id], 'quantity' => 1])[0];
    patch(route('grp.models.product_development.formulation.update', ['productDevelopmentFormulation' => $otherStage->id]), ['type' => 'base_blend'])->assertSessionHasNoErrors();
    $otherSample = $other->samples()->firstOrFail();
    expect($otherSample->artefact_id)->toBe($other->artefact_id)
        ->and(\App\Actions\Goods\ProductDevelopment\Recipe\FormulationPercentages::isForSample($otherSample->fresh()))->toBeFalse()
        ->and(get(route('grp.json.production.job_order.trial_run_brief', ['jobOrder' => $otherJob->id]))->json('brief.form.percentages'))->toBeNull();
});

test('a new SKU copies the information of an existing product, and the copied compliance still needs its confirmation', function () {
    $sourceDevelopment = storeDevelopmentWithNewSkus($this, 1);
    $sourceItem        = $sourceDevelopment->items->first();
    $source            = $sourceItem->tradeUnit;

    UploadProductDevelopmentFiles::make()->action($sourceDevelopment, $this->user, [
        'files'                       => [UploadedFile::fake()->createWithContent('sds.pdf', 'SDS '.Str::random(20))],
        'scope'                       => 'sds',
        'product_development_item_id' => $sourceItem->id,
    ]);
    $ingredient = \App\Actions\Goods\Ingredient\StoreIngredient::make()->action($this->group, \App\Models\Goods\Ingredient::factory()->definition());
    $source->ingredients()->sync([$ingredient->id => ['position' => 1, 'percentage' => 12.5]]);
    $source->update([
        'net_weight'           => 250,
        'gross_weight'         => 400,
        'marketing_dimensions' => ['type' => 'rectangle', 'units' => 'cm', 'l' => 0.1, 'w' => 0.08, 'h' => 0.12],
        'tariff_code'          => '34060000',
        'gpsr_warnings'        => 'Keep away from fire.',
        'pictogram_flammable'  => true,
        'description'          => 'A calm lavender candle.',
        'marketing_ingredients' => 'Soy wax, lavender oil (2%)',
        'compliance'           => ['material_composition' => ['text' => 'Soy wax 90%', 'materials' => [['material' => 'Soy wax', 'percentage' => 90]]]],
    ]);

    $suffix      = Str::upper(Str::random(5));
    $development = StoreProductDevelopment::make()->action($this->group, $this->user, [
        'name'  => 'New box for '.$source->code,
        'type'  => 'redesign',
        'items' => [[
            'code'                    => 'PDC-'.$suffix,
            'name'                    => 'Lavender candle new box',
            'copy_from_trade_unit_id' => $source->id,
            'copy_sections'           => ['specifications', 'ingredients', 'compliance'],
        ]],
    ]);

    $item      = $development->items->first();
    $tradeUnit = $item->tradeUnit->refresh();

    expect((int) $tradeUnit->net_weight)->toBe(250)
        ->and((int) $tradeUnit->gross_weight)->toBe(400)
        ->and($tradeUnit->marketing_dimensions['l'])->toEqual(0.1)
        ->and($tradeUnit->tariff_code)->toBe('34060000')
        ->and($tradeUnit->gpsr_warnings)->toBe('Keep away from fire.')
        ->and($tradeUnit->pictogram_flammable)->toBeTrue()
        ->and($tradeUnit->description)->toBeNull()
        ->and($tradeUnit->ingredients()->pluck('ingredients.id')->all())->toBe([$ingredient->id])
        ->and((float) $tradeUnit->ingredients()->first()->pivot->percentage)->toBe(12.5)
        ->and($tradeUnit->marketing_ingredients)->toBe('Soy wax, lavender oil (2%)')
        ->and(data_get($tradeUnit->compliance, 'material_composition.text'))->toBe('Soy wax 90%')
        ->and($tradeUnit->documents_trade_unit_id)->toBe($source->id)
        ->and($tradeUnit->code)->not->toBe($source->code)
        ->and($item->copied_from_trade_unit_id)->toBe($source->id)
        ->and($item->copied_sections)->toBe(['specifications', 'ingredients', 'compliance']);

    $state = fn (string $key) => $development->checklistItems()->where('product_development_item_id', $item->id)->where('key', $key)->value('state');
    expect($state('trade_unit.net_weight'))->toBe(ProductDevelopmentChecklistItemStateEnum::COMPLETE)
        ->and($state('trade_unit.tariff_code'))->toBe(ProductDevelopmentChecklistItemStateEnum::COMPLETE)
        ->and($state('trade_unit.ingredients'))->toBe(ProductDevelopmentChecklistItemStateEnum::COMPLETE)
        ->and($state('trade_unit.pictograms'))->toBe(ProductDevelopmentChecklistItemStateEnum::MISSING);

    $sentences = collect(GetProductDevelopmentActivity::run($development))->pluck('sentence');
    expect($sentences->contains('Copied the information of '.$source->code.' into '.$tradeUnit->code))->toBeTrue();

    $compliance = \App\Actions\Goods\ProductDevelopment\UI\GetProductDevelopmentChecklistEditor::make()->handle($development, $this->user, true, ProductDevelopmentMemberRoleEnum::COMPLIANCE);
    expect($compliance['skus'][0]['copied_from']['code'])->toBe($source->code)
        ->and($compliance['skus'][0]['copied_from']['includes_compliance'])->toBeTrue();

    expect(fn () => StoreProductDevelopment::make()->action($this->group, $this->user, [
        'name'  => 'Existing SKU cannot copy',
        'type'  => 'redesign',
        'items' => [['trade_unit_id' => $tradeUnit->id, 'copy_from_trade_unit_id' => $source->id]],
    ]))->toThrow(ValidationException::class, 'Only a new SKU can copy the information of another product');
});

test('the owner cancels a trial run asked from the factory: its job order is cancelled, it leaves the board, and the run is gone, HELP-5101', function () {
    [$productDevelopment, $production] = inHouseDevelopment($this, 1);
    $item     = $productDevelopment->items()->firstOrFail();
    $firstJob = \App\Actions\Goods\ProductDevelopment\Recipe\CreateProductDevelopmentSampleJob::make()->action($productDevelopment->fresh(), $this->user, ['item_ids' => [$item->id], 'quantity' => 2])[0];
    $jobOrder = \App\Actions\Goods\ProductDevelopment\Recipe\CreateProductDevelopmentSampleJob::make()->action($productDevelopment->fresh(), $this->user, ['item_ids' => [$item->id], 'quantity' => 2])[0];
    $sample   = $item->samples()->where('job_order_id', $jobOrder->id)->firstOrFail();
    $jobOrder->update(['data' => array_merge($jobOrder->data, ['cancellation' => ['mode' => 'cancel']])]);

    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'formulation']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('formulation.skus.0.samples.0.can_cancel', true));

    $member = newGuestUser($this);
    $productDevelopment->members()->create(['user_id' => $member->id, 'role' => 'production']);
    actingAs($member);
    delete(route('grp.models.product_development.sample.cancel', ['productDevelopmentSample' => $sample->id]))->assertForbidden();

    actingAs($this->user);
    delete(route('grp.models.product_development.sample.cancel', ['productDevelopmentSample' => $sample->id]))->assertSessionHasNoErrors()->assertRedirect();

    $jobOrder->refresh();
    expect(\App\Models\Goods\ProductDevelopmentSample::find($sample->id))->toBeNull()
        ->and($jobOrder->state)->toBe(\App\Enums\Production\JobOrder\JobOrderStateEnum::NOT_RECEIVED)
        ->and($firstJob->fresh()->state)->toBe(\App\Enums\Production\JobOrder\JobOrderStateEnum::NOT_RECEIVED)
        ->and(collect(get(route('grp.org.productions.show.to_produce.index', [$production->organisation->slug, $production->slug]))->viewData('page')['props']['trialRuns']['runs'])->pluck('id'))->not->toContain($jobOrder->id)->not->toContain($firstJob->id)
        ->and(collect(GetProductDevelopmentActivity::run($productDevelopment->fresh()))->pluck('sentence'))->toContain(__('Cancelled trial run :number of :sku', ['number' => '01', 'sku' => $item->tradeUnit->code]));
});

test('an artisan finds the trial runs they finished in Trial runs: pink and open to amend until approved, green and locked once approved, gone once the product is complete, HELP-5100', function () {
    [$productDevelopment, $production] = inHouseDevelopment($this, 1);
    $item                              = $productDevelopment->items()->firstOrFail();
    $artisan                           = \App\Actions\HumanResources\Employee\StoreEmployee::make()->action($production->organisation, [
        ...\App\Models\HumanResources\Employee::factory()->make(['organisation_id' => $production->organisation_id])->toArray(),
        'worker_number'   => 'W'.uniqid(),
        'alias'           => 'Alias '.uniqid(),
        'type'            => \App\Enums\HumanResources\Employee\EmployeeTypeEnum::EMPLOYEE,
        'employment_type' => \App\Enums\HumanResources\Employee\EmploymentTypeEnum::FULL_TIME,
        'state'           => \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING,
    ]);

    $jobOrder = \App\Actions\Goods\ProductDevelopment\Recipe\CreateProductDevelopmentSampleJob::make()->action($productDevelopment->fresh(), $this->user, ['item_ids' => [$item->id], 'quantity' => 2])[0];
    $tasks    = $jobOrder->jobOrderItems()->firstOrFail()->tasks();
    $tasks->update(['employee_id' => $artisan->id]);
    \App\Actions\Production\JobOrder\ConfirmJobOrder::make()->action($jobOrder);
    $sample   = $item->samples()->firstOrFail();
    $trialRuns = fn () => \App\Actions\Production\JobOrder\GetArtisanTrialRuns::run($production, $artisan);

    expect($trialRuns())->toBe([]);

    $picker  = \App\Actions\HumanResources\Employee\StoreEmployee::make()->action($production->organisation, [
        ...\App\Models\HumanResources\Employee::factory()->make(['organisation_id' => $production->organisation_id])->toArray(),
        'worker_number'   => 'W'.uniqid(),
        'alias'           => 'Alias '.uniqid(),
        'type'            => \App\Enums\HumanResources\Employee\EmployeeTypeEnum::EMPLOYEE,
        'employment_type' => \App\Enums\HumanResources\Employee\EmploymentTypeEnum::FULL_TIME,
        'state'           => \App\Enums\HumanResources\Employee\EmployeeStateEnum::WORKING,
    ]);
    $jobOrder->update(['data' => [...$jobOrder->fresh()->data, 'formulation' => ['recipe' => [], 'notes' => null]]]);
    $picked = \App\Actions\Production\ManufactureTaskSession\StartManufactureTaskSession::make()->action($this->user, $jobOrder->jobOrderItems()->firstOrFail()->tasks()->firstOrFail());
    $picked->update(['employee_id' => $picker->id, 'state' => \App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum::CLOSED]);

    $jobOrder->jobOrderItems()->firstOrFail()->tasks()->update(['state' => \App\Enums\Production\JobOrderItemTask\JobOrderItemTaskStateEnum::DONE]);
    expect(collect(\App\Actions\Production\JobOrder\GetArtisanTrialRuns::run($production, $picker))->pluck('id')->all())->toBe([$sample->id]);
    $run = $trialRuns()[0];
    expect(count($trialRuns()))->toBe(1)
        ->and($run['job_order_id'])->toBe($jobOrder->id)
        ->and([$run['sku'], $run['step'], $run['step_name']])->toBe([$item->tradeUnit->code, __('Step :number', ['number' => 1]), $sample->formulation->name])
        ->and($run['is_approved'])->toBeFalse()
        ->and($run['can_amend'])->toBeTrue()
        ->and(\App\Actions\Production\JobOrder\GetArtisanTrialRuns::run($production, null))->toBe([]);

    $jobOrder->update(['data' => \Illuminate\Support\Arr::except($jobOrder->fresh()->data, 'product_development')]);
    $legacyStep = \App\Models\Production\ArtefactManufactureTask::where('artefact_id', $item->artefact_id)->firstOrFail();
    $legacyOil  = \App\Actions\Production\RawMaterial\StoreRawMaterial::make()->action($production, ['type' => 'stock', 'code' => 'LOIL'.$item->id, 'description' => 'Almond oil', 'unit' => 'kilogram']);
    post(route('grp.models.job-order.trial_run_formulation', ['jobOrder' => $jobOrder->id]), ['steps' => [['recipe_step_id' => $legacyStep->id, 'raw_materials' => [['raw_material_id' => $legacyOil->id, 'quantity_per_unit' => 0.1]]]]])->assertSessionHasNoErrors();
    expect($jobOrder->fresh()->isRequestedByDevelopment())->toBeFalse()
        ->and(collect($sample->fresh()->recipe['ingredients'])->pluck('code')->all())->toBe(['LOIL'.$item->id])
        ->and($trialRuns()[0]['can_amend'])->toBeTrue();

    \App\Actions\Goods\ProductDevelopment\Recipe\SubmitProductDevelopmentSample::make()->action($sample->fresh(), $this->user);
    expect($trialRuns()[0]['can_amend'])->toBeTrue();

    $sample->update(['status' => \App\Enums\Goods\ProductDevelopment\ProductDevelopmentSampleStatusEnum::APPROVED]);
    expect(fn () => \App\Actions\Goods\ProductDevelopment\Recipe\ReviewProductDevelopmentSample::make()->handle($sample->fresh()->forceFill(['status' => \App\Enums\Goods\ProductDevelopment\ProductDevelopmentSampleStatusEnum::READY_FOR_REVIEW]), $this->user, ['operation' => 'request_changes', 'comment' => 'Too late']))
        ->toThrow(ValidationException::class, __('This trial run is not ready for review'));
    $sample->update(['status' => \App\Enums\Goods\ProductDevelopment\ProductDevelopmentSampleStatusEnum::READY_FOR_REVIEW]);

    \App\Actions\Goods\ProductDevelopment\Recipe\ReviewProductDevelopmentSample::make()->action($sample->fresh(), $this->user, ['operation' => 'approve']);
    expect($trialRuns()[0]['is_approved'])->toBeTrue()
        ->and($trialRuns()[0]['can_amend'])->toBeFalse();

    $sample->workingArtefact()->update(['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE]);
    expect($trialRuns())->toBe([]);
});

test('HELP-5248 packaging stays out of the trial formulations and goes on the Packing step of the recipe once the trial runs are approved', function () {
    [$productDevelopment, $production] = inHouseDevelopment($this, 2);
    $item     = $productDevelopment->items()->with(['artefact', 'tradeUnit'])->firstOrFail();
    $artefact = $item->artefact;
    $step     = \App\Models\Production\ArtefactManufactureTask::where('artefact_id', $artefact->id)->firstOrFail();
    $suffix   = Str::upper(Str::random(5));
    $recipes  = \App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentRecipes::class;
    $send     = \App\Actions\Goods\ProductDevelopment\Recipe\SendProductDevelopmentPackagingToRecipe::class;

    $storeRawMaterial = fn (string $code, ?int $tradeUnitId = null) => \App\Actions\Production\RawMaterial\StoreRawMaterial::make()->action($production, ['type' => 'stock', 'code' => $code, 'description' => $code, 'unit' => 'unit', 'trade_unit_id' => $tradeUnitId]);
    $bottle           = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, ['code' => 'BTL-'.$suffix, 'name' => 'Spray bottle']);
    $cap              = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, ['code' => 'CAP-'.$suffix, 'name' => 'Spray top']);
    $oil              = $storeRawMaterial('OIL'.$suffix);
    $bottleMaterial   = $storeRawMaterial('BTL'.$suffix, $bottle->id);
    $capMaterial      = $storeRawMaterial('CAP'.$suffix, $cap->id);
    $bottleComponent  = \App\Actions\Goods\ProductDevelopment\Recipe\StoreProductDevelopmentComponent::make()->action($item, ['trade_unit_id' => $bottle->id, 'quantity' => 1000]);

    $copied = $productDevelopment->items()->where('id', '!=', $item->id)->with('artefact')->firstOrFail();
    \App\Actions\Goods\ProductDevelopment\Recipe\StoreProductDevelopmentComponent::make()->action($copied, ['trade_unit_id' => $bottle->id, 'quantity' => 1000]);
    $similar = \App\Actions\Production\Artefact\StoreArtefact::make()->action($production, ['code' => 'SIM'.$suffix, 'name' => 'Similar spray', 'state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE->value]);
    $similarStep = \App\Models\Production\ArtefactManufactureTask::where('artefact_id', $similar->id)->firstOrFail();
    \App\Actions\Production\Artefact\AttachRawMaterialToRecipeStep::make()->action($similarStep, ['raw_material_id' => $oil->id, 'quantity_per_unit' => 0.1]);
    \App\Actions\Production\Artefact\AttachRawMaterialToRecipeStep::make()->action($similarStep, ['raw_material_id' => $bottleMaterial->id, 'quantity_per_unit' => 1]);
    \App\Actions\Production\Artefact\BranchArtefact::copyRecipe($similar, $copied->artefact);
    expect(collect($recipes::recipe($copied->artefact->fresh())['ingredients'])->pluck('code')->all())->toBe(['OIL'.$suffix])
        ->and(\App\Models\Production\RecipeStepRawMaterial::whereIn('artefact_manufacture_task_id', $copied->artefact->recipeSteps()->select('id'))->pluck('raw_material_id')->all())->not->toContain($bottleMaterial->id);

    $jobOrder = \App\Actions\Goods\ProductDevelopment\Recipe\CreateProductDevelopmentSampleJob::make()->action($productDevelopment->fresh(), $this->user, ['item_ids' => [$item->id], 'quantity' => 2])[0];
    \App\Actions\Production\JobOrder\ConfirmJobOrder::make()->action($jobOrder);
    $record = fn (array $lines) => post(route('grp.models.job-order.trial_run_formulation', ['jobOrder' => $jobOrder->id]), ['steps' => [['recipe_step_id' => $step->id, 'raw_materials' => $lines]]]);
    $record([['raw_material_id' => $oil->id, 'quantity_per_unit' => 0.1], ['raw_material_id' => $bottleMaterial->id, 'quantity_per_unit' => 1]])
        ->assertSessionHasErrors(['formulation' => $recipes::packagingInFormulationMessage(['BTL'.$suffix])]);
    $record([['raw_material_id' => $oil->id, 'quantity_per_unit' => 0.1]])->assertSessionHasNoErrors();

    expect(fn () => $send::make()->action($item->fresh()))->toThrow(ValidationException::class, 'once the trial runs of');

    $sample = $item->samples()->firstOrFail();
    \App\Actions\Goods\ProductDevelopment\Recipe\SubmitProductDevelopmentSample::make()->action($sample->fresh(), $this->user);
    \App\Actions\Goods\ProductDevelopment\Recipe\ReviewProductDevelopmentSample::make()->action($sample->fresh(), $this->user, ['operation' => 'approve']);

    $tab = fn () => collect(get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'formulation']))->viewData('page')['props']['formulation']['skus'])->firstWhere('id', $item->id)['packaging'];
    expect($tab())->toMatchArray(['lines' => [], 'is_sent' => false, 'is_up_to_date' => false, 'can_send' => true])
        ->and(fn () => $send::make()->action($item->fresh()))->toThrow(ValidationException::class, 'has no Packing task');

    $packingTask = \App\Actions\Production\ManufactureTask\StoreManufactureTask::make()->action($production, ['code' => 'PACK-'.$production->code, 'name' => 'Packing', 'is_piece_rate' => false]);
    $trialTasks  = fn () => \App\Models\Production\JobOrderItemTask::where('job_order_id', $jobOrder->id)->count();
    $tasksBefore = $trialTasks();
    $artefact->update(['recipe_changed_at' => now()->subDays(3)->startOfSecond()]);
    $changedAt   = $artefact->fresh()->recipe_changed_at;
    post(route('grp.models.product_development.item.packaging_to_recipe', ['productDevelopmentItem' => $item->id]))->assertRedirect()->assertSessionHasNoErrors();

    $packingStep = \App\Models\Production\ArtefactManufactureTask::where('artefact_id', $artefact->id)->where('manufacture_task_id', $packingTask->id)->firstOrFail();
    $onPacking   = fn () => \App\Models\Production\RecipeStepRawMaterial::where('artefact_manufacture_task_id', $packingStep->id)->pluck('quantity_per_unit', 'raw_material_id')->map(fn ($quantity) => (float) $quantity)->all();
    expect($packingStep->position)->toBe(2)
        ->and($trialTasks())->toBe($tasksBefore)
        ->and($artefact->fresh()->recipe_changed_at->equalTo($changedAt))->toBeTrue()
        ->and($onPacking())->toEqual([$bottleMaterial->id => 1.0])
        ->and(collect($recipes::recipe($artefact->fresh())['ingredients'])->pluck('code')->all())->toBe(['OIL'.$suffix])
        ->and($tab())->toMatchArray(['is_sent' => true, 'is_up_to_date' => true, 'can_send' => false])
        ->and(collect(GetProductDevelopmentActivity::run($productDevelopment->fresh()))->pluck('sentence'))->toContain(__('Put the packaging of :sku on the recipe of :artefact: :packaging', ['sku' => $item->tradeUnit->code, 'artefact' => $artefact->code, 'packaging' => 'BTL'.$suffix]));

    \App\Models\Production\RecipeStepRawMaterial::where('artefact_manufacture_task_id', $packingStep->id)->update(['quantity_per_unit' => 2]);
    \App\Actions\Goods\ProductDevelopment\Recipe\StoreProductDevelopmentComponent::make()->action($item->fresh(), ['trade_unit_id' => $cap->id, 'quantity' => 1000]);
    expect($tab())->toMatchArray(['is_up_to_date' => false, 'can_send' => true]);
    $send::make()->action($item->fresh());
    expect($onPacking())->toEqual([$bottleMaterial->id => 2.0, $capMaterial->id => 1.0]);

    \App\Actions\Goods\ProductDevelopment\Recipe\DeleteProductDevelopmentComponent::make()->action($bottleComponent->fresh());
    $send::make()->action($item->fresh());
    expect($onPacking())->toEqual([$capMaterial->id => 1.0])
        ->and($recipes::packaging($artefact->fresh()))->toBe([['raw_material_id' => $capMaterial->id, 'code' => 'CAP'.$suffix, 'description' => 'CAP'.$suffix, 'quantity' => 1.0, 'step' => $packingStep->name()]]);

    $artefact->update(['branched_from_id' => $similar->id]);
    expect($recipes::packagingCodes($artefact->id, [$capMaterial->id]))->toBe([])
        ->and(fn () => $send::make()->action($item->fresh()))->toThrow(ValidationException::class, 'redesigns a launched product')
        ->and($tab())->toBeNull();
});
test('HELP-5253 packaging can go on the step where it is used and stays out of the trial formulation there', function () {
    [$productDevelopment, $production] = inHouseDevelopment($this, 1);
    $item     = $productDevelopment->items()->with(['artefact', 'tradeUnit'])->firstOrFail();
    $artefact = $item->artefact;
    $making   = \App\Models\Production\ArtefactManufactureTask::where('artefact_id', $artefact->id)->firstOrFail();
    $suffix   = Str::upper(Str::random(5));
    $recipes  = \App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentRecipes::class;
    $attach   = \App\Actions\Production\Artefact\AttachRawMaterialToRecipeStep::class;

    $storeRawMaterial = fn (string $code, ?int $tradeUnitId = null) => \App\Actions\Production\RawMaterial\StoreRawMaterial::make()->action($production, ['type' => 'stock', 'code' => $code, 'description' => $code, 'unit' => 'unit', 'trade_unit_id' => $tradeUnitId]);
    $bottle           = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, ['code' => 'BTL-'.$suffix, 'name' => 'Spray bottle']);
    $cap              = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, ['code' => 'CAP-'.$suffix, 'name' => 'Spray top']);
    $oil              = $storeRawMaterial('OIL'.$suffix);
    $bottleMaterial   = $storeRawMaterial('BTL'.$suffix, $bottle->id);
    $capMaterial      = $storeRawMaterial('CAP'.$suffix, $cap->id);
    \App\Actions\Goods\ProductDevelopment\Recipe\StoreProductDevelopmentComponent::make()->action($item, ['trade_unit_id' => $bottle->id, 'quantity' => 1000]);
    \App\Actions\Goods\ProductDevelopment\Recipe\StoreProductDevelopmentComponent::make()->action($item->fresh(), ['trade_unit_id' => $cap->id, 'quantity' => 1000]);

    $attach::make()->action($making, ['raw_material_id' => $oil->id, 'quantity_per_unit' => 0.1]);
    $attach::make()->action($making, ['raw_material_id' => $bottleMaterial->id, 'quantity_per_unit' => 1]);
    \App\Actions\Production\Artefact\SetArtefactsRecipe::make()->action($production, ['artefacts' => [$artefact->id], 'steps' => [[
        'manufacture_task_id' => $making->manufacture_task_id, 'position' => 1, 'units_per_artefact' => 1,
        'raw_materials'       => [['raw_material_id' => $oil->id, 'quantity_per_unit' => 0.1], ['raw_material_id' => $bottleMaterial->id, 'quantity_per_unit' => 1], ['raw_material_id' => $capMaterial->id, 'quantity_per_unit' => 1]],
    ]]]);
    $making   = \App\Models\Production\ArtefactManufactureTask::where('artefact_id', $artefact->id)->firstOrFail();
    $onMaking = fn () => \App\Models\Production\RecipeStepRawMaterial::where('artefact_manufacture_task_id', $making->id)->pluck('quantity_per_unit', 'raw_material_id')->map(fn ($quantity) => (float) $quantity)->all();

    expect(collect($recipes::recipe($artefact->fresh())['ingredients'])->pluck('code')->all())->toBe(['OIL'.$suffix])
        ->and(collect($recipes::packaging($artefact->fresh()))->pluck('step', 'code')->all())->toBe(['BTL'.$suffix => $making->name(), 'CAP'.$suffix => $making->name()])
        ->and(collect(\App\Actions\Goods\ProductDevelopment\Recipe\RecordTrialRunFormulation::formSteps($artefact->fresh())[0]['raw_materials'])->pluck('code')->all())->toBe(['OIL'.$suffix]);

    $jobOrder = \App\Actions\Goods\ProductDevelopment\Recipe\CreateProductDevelopmentSampleJob::make()->action($productDevelopment->fresh(), $this->user, ['item_ids' => [$item->id], 'quantity' => 2])[0];
    \App\Actions\Production\JobOrder\ConfirmJobOrder::make()->action($jobOrder);
    post(route('grp.models.job-order.trial_run_formulation', ['jobOrder' => $jobOrder->id]), ['steps' => [['recipe_step_id' => $making->id, 'raw_materials' => [['raw_material_id' => $oil->id, 'quantity_per_unit' => 0.12]]]]])
        ->assertSessionHasNoErrors();

    $sample = $item->samples()->firstOrFail();
    expect($onMaking())->toEqual([$oil->id => 0.12, $bottleMaterial->id => 1.0, $capMaterial->id => 1.0])
        ->and(collect($sample->fresh()->recipe['ingredients'])->pluck('code')->all())->toBe(['OIL'.$suffix]);

    \App\Actions\Goods\ProductDevelopment\Recipe\SubmitProductDevelopmentSample::make()->action($sample->fresh(), $this->user);
    \App\Actions\Goods\ProductDevelopment\Recipe\ReviewProductDevelopmentSample::make()->action($sample->fresh(), $this->user, ['operation' => 'approve']);

    $tab = fn () => collect(get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'formulation']))->viewData('page')['props']['formulation']['skus'])->firstWhere('id', $item->id)['packaging'];
    expect($tab())->toMatchArray(['is_sent' => true, 'is_up_to_date' => true, 'can_send' => false]);

    \App\Actions\Goods\ProductDevelopment\Recipe\SendProductDevelopmentPackagingToRecipe::make()->action($item->fresh());
    expect($onMaking())->toEqual([$oil->id => 0.12, $bottleMaterial->id => 1.0, $capMaterial->id => 1.0])
        ->and(\App\Actions\Goods\ProductDevelopment\Recipe\SendProductDevelopmentPackagingToRecipe::packingStep($artefact->fresh()))->toBeNull();

    $productDevelopment->update(['status' => \App\Enums\Goods\ProductDevelopment\ProductDevelopmentStatusEnum::COMPLETED]);
    expect(collect($recipes::recipe($artefact->fresh())['ingredients'])->pluck('code')->all())->toBe(['OIL'.$suffix]);
});

/**
 * An in-house SKU that costs £1.00: oil £0.50, two bottles £0.20, a printed box £0.10 and one minute of labour £0.20.
 */
function costedDevelopment(object $test, int $numberSkus = 1): array
{
    [$productDevelopment, $production] = inHouseDevelopment($test, $numberSkus);
    $suffix           = Str::upper(Str::random(5));
    $storeRawMaterial = function (string $code, string $unit, float $unitCost, ?int $tradeUnitId = null) use ($production) {
        $rawMaterial = \App\Actions\Production\RawMaterial\StoreRawMaterial::make()->action($production, ['type' => 'stock', 'code' => $code, 'description' => $code, 'unit' => $unit, 'trade_unit_id' => $tradeUnitId]);
        $rawMaterial->updateQuietly(['unit_cost' => $unitCost]);

        return $rawMaterial;
    };

    $test->group->update(['currency_id' => $production->organisation->currency_id]);
    $productDevelopment->designSections()->where('name', '!=', 'Box')->get()->each->delete();
    $bottle    = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($test->group, ['code' => 'BTL-'.$suffix, 'name' => 'Bottle']);
    $boxUnit   = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($test->group, ['code' => 'BOX-'.$suffix, 'name' => 'Printed box']);
    $materials = [
        'oil'    => $storeRawMaterial('OIL'.$suffix, 'kilogram', 5),
        'bottle' => $storeRawMaterial('BTL'.$suffix, 'unit', 0.1, $bottle->id),
    ];

    foreach ($productDevelopment->items as $item) {
        $making = \App\Models\Production\ArtefactManufactureTask::where('artefact_id', $item->artefact_id)->firstOrFail();
        \App\Actions\Production\Artefact\AttachRawMaterialToRecipeStep::make()->action($making, ['raw_material_id' => $materials['oil']->id, 'quantity_per_unit' => 0.1]);
        \App\Actions\Goods\ProductDevelopment\Recipe\StoreProductDevelopmentComponent::make()->action($item->fresh(), ['trade_unit_id' => $bottle->id, 'quantity' => 1000, 'quantity_per_unit' => 2]);
    }

    return [$productDevelopment->fresh(), $materials, $storeRawMaterial, $boxUnit];
}

function costingOf(ProductDevelopment $productDevelopment, ?\App\Models\SysAdmin\User $viewer = null): array
{
    return \App\Actions\Goods\ProductDevelopment\UI\GetProductDevelopmentCosting::run($productDevelopment->fresh(), $viewer ?? auth()->user());
}

test('HELP-5382 the cost of a SKU adds up its recipe, packaging, printed pieces and labour, each once, and gives the wholesale price and the RRP', function () {
    [$productDevelopment, $materials, $storeRawMaterial] = costedDevelopment($this);
    $item    = $productDevelopment->items()->with(['artefact', 'tradeUnit'])->firstOrFail();
    $box     = $productDevelopment->designSections()->firstOrFail();
    $update  = fn (array $data) => patch(route('grp.models.product_development.costing.update', ['productDevelopment' => $productDevelopment->id]), ['item_ids' => [$item->id], ...$data]);
    $sku     = fn () => costingOf($productDevelopment)['skus'][0];
    $line    = fn (string $key) => collect($sku()['lines'])->firstWhere('key', $key);
    $history = fn () => collect(costingOf($productDevelopment)['history']);

    expect($line('rm:'.$materials['oil']->id))->toMatchArray(['group' => 'ingredient', 'quantity' => 0.1, 'unit' => 'kilogram', 'unit_cost' => 5.0, 'cost' => 0.5, 'percent' => 100.0, 'status' => 'estimated', 'pending' => 'formulation_not_approved'])
        ->and(collect($sku()['lines'])->firstWhere('group', 'primary'))->toMatchArray(['quantity' => 2.0, 'cost' => 0.2, 'status' => 'estimated', 'origin' => 'packaging'])
        ->and($line('section:'.$box->id))->toMatchArray(['group' => 'printed', 'cost' => null, 'status' => 'missing', 'section' => 'Box'])
        ->and($sku()['costs']['printed'])->toBe(['cost' => null, 'status' => 'missing'])
        ->and($sku()['total'])->toBe(['cost' => 0.7, 'status' => 'estimated'])
        ->and($sku()['wholesale'])->toBeNull();

    $update(['labour' => ['minutes' => 1, 'hourly_rate' => 12]])->assertSessionHasNoErrors();
    $first = $history()->first();
    expect($sku()['labour'])->toMatchArray(['cost' => 0.2, 'status' => 'confirmed'])
        ->and($first['sentence'])->toContain($item->tradeUnit->code)
        ->and($first['changes'])->toHaveCount(1)
        ->and($first['changes'][0]['label'])->toBe('Labour');

    $update(['estimate' => ['key' => 'section:'.$box->id, 'unit_cost' => 0.1]])->assertSessionHasNoErrors();
    $update(['margin' => 60])->assertSessionHasNoErrors();
    expect($line('section:'.$box->id))->toMatchArray(['cost' => 0.1, 'status' => 'temporary'])
        ->and($sku()['total']['cost'])->toEqual(1.0)
        ->and($sku()['wholesale'])->toBe(2.5)
        ->and($sku()['rrp'])->toBe(['amount' => 6.25, 'calculated' => 6.25, 'is_manual' => false, 'note' => null]);

    \App\Actions\SysAdmin\Group\UpdateGroupSettings::make()->action($this->group->fresh(), ['rrp_multiplier' => 3]);
    expect($sku()['rrp']['amount'])->toBe(7.5);
    \App\Actions\SysAdmin\Group\UpdateGroupSettings::make()->action($this->group->fresh(), ['rrp_multiplier' => 2.5]);

    $update(['rrp' => ['amount' => 6.95]])->assertSessionHasErrors('rrp.note');
    $update(['rrp' => ['amount' => 6.95, 'note' => 'Same as the diffuser']])->assertSessionHasNoErrors();
    expect($sku()['rrp'])->toBe(['amount' => 6.95, 'calculated' => 6.25, 'is_manual' => true, 'note' => 'Same as the diffuser']);
    $update(['rrp' => null])->assertSessionHasNoErrors();
    expect($sku()['rrp']['is_manual'])->toBeFalse();

    $update(['labour' => ['note' => 'Only a note']])->assertSessionHasErrors('labour.amount');
    $update(['labour' => ['minutes' => 2]])->assertSessionHasErrors('labour.hourly_rate');
    $update(['margin' => 100])->assertSessionHasErrors('margin');

    $shrink = $storeRawMaterial('SHR'.Str::upper(Str::random(5)), 'unit', 0);
    $making = \App\Models\Production\ArtefactManufactureTask::where('artefact_id', $item->artefact_id)->firstOrFail();
    $packing = \App\Actions\Production\ManufactureTask\StoreManufactureTask::make()->action($item->artefact->production, ['code' => 'PACK-'.$item->artefact->production->code, 'name' => 'Packing', 'is_piece_rate' => false]);
    \App\Actions\Production\Artefact\SetArtefactsRecipe::make()->action($item->artefact->production, ['artefacts' => [$item->artefact_id], 'steps' => [
        ['manufacture_task_id' => $making->manufacture_task_id, 'position' => 1, 'units_per_artefact' => 1, 'raw_materials' => [['raw_material_id' => $materials['oil']->id, 'quantity_per_unit' => 0.1]]],
        ['manufacture_task_id' => $packing->id, 'position' => 2, 'units_per_artefact' => 1, 'raw_materials' => [['raw_material_id' => $materials['bottle']->id, 'quantity_per_unit' => 3], ['raw_material_id' => $shrink->id, 'quantity_per_unit' => 1]]],
    ]]);
    $primary = collect($sku()['lines'])->where('group', 'primary')->keyBy('origin');
    expect($primary)->toHaveCount(2)
        ->and($primary['packaging'])->toMatchArray(['quantity' => 3.0, 'cost' => 0.3])
        ->and($primary['recipe'])->toMatchArray(['key' => 'rm:'.$shrink->id, 'unit_cost' => null, 'cost' => null, 'status' => 'missing'])
        ->and($sku()['costs']['primary'])->toBe(['cost' => 0.3, 'status' => 'missing'])
        ->and($sku()['total']['cost'])->toEqual(1.1);

    $organisation = $item->artefact->production->organisation;
    $cap          = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, ['code' => 'CAP-'.Str::upper(Str::random(5)), 'name' => 'Cap with two suppliers']);
    $capStock     = \App\Actions\Goods\Stock\StoreStock::make()->action($this->group, [...\App\Models\Goods\Stock::factory()->definition(), 'state' => \App\Enums\Goods\Stock\StockStateEnum::ACTIVE]);
    \App\Actions\Goods\Stock\SyncStockTradeUnits::run($capStock, [$cap->id => ['quantity' => 1]]);
    $capOrgStock  = \App\Actions\Inventory\OrgStock\StoreOrgStock::make()->action($organisation, $capStock);
    $capOrgStock->tradeUnits()->sync([$cap->id => ['quantity' => 1]]);
    $storeCapSupplier = fn () => \App\Actions\SupplyChain\Supplier\StoreSupplier::make()->action($this->group, [...\App\Models\SupplyChain\Supplier::factory()->definition(), 'currency_id' => $organisation->currency_id]);
    $otherProduct     = \App\Actions\SupplyChain\SupplierProduct\StoreSupplierProduct::make()->action($storeCapSupplier(), [...\App\Models\SupplyChain\SupplierProduct::factory()->definition(), 'cost' => 7]);
    $capStock->supplierProducts()->syncWithoutDetaching([$otherProduct->id => ['available' => true]]);
    $capProduct = \App\Actions\Inventory\OrgStockHasOrgSupplierProduct\StoreSupplierProductForOrgStock::make()->action($capOrgStock, [
        'org_supplier_id'  => \App\Models\Procurement\OrgSupplier::where('organisation_id', $organisation->id)->where('supplier_id', $storeCapSupplier()->id)->firstOrFail()->id,
        'code'             => $cap->code,
        'name'             => $cap->name,
        'cost'             => 0.35,
        'units_per_pack'   => 1,
        'units_per_carton' => 100,
    ])->supplierProduct;
    \App\Actions\Goods\ProductDevelopment\Recipe\StoreProductDevelopmentComponent::make()->action($item->fresh(), ['trade_unit_id' => $cap->id, 'quantity' => 1000]);
    expect($otherProduct->id)->toBeLessThan($capProduct->id)
        ->and($line('tu:'.$cap->id)['unit_cost'])->toBe(0.35);
    $item->components()->where('trade_unit_id', $cap->id)->delete();

    $printedUnit = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, ['code' => $item->tradeUnit->code.'-Box', 'name' => 'Printed box made by hand']);
    $stock       = \App\Actions\Goods\Stock\StoreStock::make()->action($this->group, [...\App\Models\Goods\Stock::factory()->definition(), 'state' => \App\Enums\Goods\Stock\StockStateEnum::ACTIVE]);
    $orgStock    = \App\Actions\Inventory\OrgStock\StoreOrgStock::make()->action($item->artefact->production->organisation, $stock);
    $orgStock->tradeUnits()->sync([$printedUnit->id => ['quantity' => 1]]);
    $printedMaterial = $storeRawMaterial('PBX'.Str::upper(Str::random(5)), 'unit', 0.25);
    $printedMaterial->updateQuietly(['org_stock_id' => $orgStock->id]);
    \App\Actions\Production\Artefact\AttachRawMaterialToRecipeStep::make()->action(\App\Models\Production\ArtefactManufactureTask::where('artefact_id', $item->artefact_id)->orderBy('position')->firstOrFail(), ['raw_material_id' => $printedMaterial->id, 'quantity_per_unit' => 2]);
    expect(collect($sku()['lines'])->where('group', 'printed')->values())->toHaveCount(1)
        ->and($line('section:'.$box->id))->toMatchArray(['code' => $printedUnit->code, 'quantity' => 2.0, 'unit_cost' => 0.25, 'cost' => 0.5])
        ->and($line('rm:'.$printedMaterial->id))->toBeNull()
        ->and(collect($sku()['lines'])->where('group', 'ingredient')->pluck('key')->all())->toBe(['rm:'.$materials['oil']->id])
        ->and($sku()['total']['cost'])->toEqual(1.5);
});

test('HELP-5382 a costing is approved only once every line is confirmed, then it is locked until something it was approved with changes', function () {
    [$productDevelopment, $materials, $storeRawMaterial, $boxUnit] = costedDevelopment($this, 2);
    $items   = $productDevelopment->items()->with('tradeUnit')->orderBy('id')->get();
    $box     = $productDevelopment->designSections()->firstOrFail();
    $costing = newGuestUser($this);
    $sync    = \App\Actions\Goods\ProductDevelopment\Costing\SyncProductDevelopmentCosting::class;
    $update  = fn (array $data) => patch(route('grp.models.product_development.costing.update', ['productDevelopment' => $productDevelopment->id]), ['item_ids' => $items->pluck('id')->all(), ...$data]);
    $approve = fn (bool $approved = true) => patch(route('grp.models.product_development.costing.approval', ['productDevelopment' => $productDevelopment->id]), ['approved' => $approved]);
    $changed = fn () => $productDevelopment->fresh()->audits()->where('event', 'costing_changed')->count();

    SyncProductDevelopmentMembers::make()->action($productDevelopment, ['members' => [
        ['user_id' => $this->user->id, 'role' => ProductDevelopmentMemberRoleEnum::BUYER->value],
        ['user_id' => $costing->id, 'role' => ProductDevelopmentMemberRoleEnum::COSTING->value],
    ]]);
    $update(['margin' => 60])->assertForbidden();
    $approve()->assertForbidden();
    expect(costingOf($productDevelopment, $this->user))->toMatchArray(['can_manage' => false, 'can_enter' => false])
        ->and(costingOf($productDevelopment, $this->user)['skus'][0]['total']['cost'])->toEqual(0.7);

    actingAs($costing);
    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'costing']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('costing.can_enter', true)->has('costing.skus', 2)->where('costing.responsible', $costing->contact_name ?: $costing->username));
    $changesBefore = $changed();
    $update(['labour' => ['amount' => 0.2, 'is_estimate' => true]])->assertSessionHasNoErrors();
    expect($changed())->toBe($changesBefore + 1)
        ->and(collect(costingOf($productDevelopment)['history'])->first()['sentence'])->toBe('Cost of 2 SKUs changed');
    $update(['estimate' => ['key' => 'section:'.$box->id, 'unit_cost' => 0.1]])->assertSessionHasNoErrors();

    $approve()->assertSessionHasErrors('approved');
    expect(costingOf($productDevelopment)['blockers'])->toBe([
        'Formulation not approved yet: all SKUs',
        'Primary packaging not confirmed, not approved in Packaging & Components yet: '.$productDevelopment->components()->first()->tradeUnit->code,
        'Printed packaging not confirmed, artwork not approved yet: Box',
        'No cost in Aiku yet: Box',
        'Labour is still an estimate: all SKUs',
        'Margin not entered yet: all SKUs',
    ]);

    $boxMaterial = $storeRawMaterial('BXM'.Str::upper(Str::random(5)), 'unit', 0.1, $boxUnit->id);
    foreach ($items as $item) {
        $sample = \App\Actions\Goods\ProductDevelopment\Recipe\StoreProductDevelopmentSample::make()->action($item->fresh(), $this->user, []);
        \App\Actions\Goods\ProductDevelopment\Recipe\SubmitProductDevelopmentSample::make()->action($sample->fresh(), $this->user);
        \App\Actions\Goods\ProductDevelopment\Recipe\ReviewProductDevelopmentSample::make()->action($sample->fresh(), $this->user, ['operation' => 'approve']);
        uploadArtwork($box, $this->user, $item->id)->update(['status' => 'approved', 'packaging_sample_status' => 'changes_required', 'trade_unit_id' => $boxUnit->id]);
    }
    $productDevelopment->components()->update(['status' => 'approved']);
    $update(['labour' => ['amount' => 0.2]])->assertSessionHasNoErrors();
    $update(['margin' => 60])->assertSessionHasNoErrors();
    expect(costingOf($productDevelopment)['blockers'])->toBe(['Printed packaging not confirmed, sample not approved yet: Box'])
        ->and(collect(costingOf($productDevelopment)['skus'][0]['lines'])->firstWhere('group', 'printed'))->toMatchArray(['code' => $boxUnit->code, 'cost' => 0.1, 'status' => 'estimated']);

    $productDevelopment->artworks()->update(['packaging_sample_status' => 'approved']);
    expect(collect(costingOf($productDevelopment)['skus'])->pluck('total')->all())->toBe(array_fill(0, 2, ['cost' => 1.0, 'status' => 'confirmed']));
    $approve()->assertSessionHasNoErrors();
    expect(costingOf($productDevelopment))->toMatchArray(['can_enter' => false, 'blockers' => []])
        ->and(costingOf($productDevelopment)['approval'])->toMatchArray(['is_out_of_date' => false, 'name' => $costing->contact_name ?: $costing->username]);
    $update(['margin' => 50])->assertSessionHasErrors('item_ids');

    $approve(false)->assertSessionHasNoErrors();
    $update(['margin' => 50])->assertSessionHasNoErrors();
    $approve()->assertSessionHasNoErrors();

    $changesBefore = $changed();
    $materials['oil']->updateQuietly(['unit_cost' => 5.05]);
    $sync::run($productDevelopment->fresh());
    expect($changed())->toBe($changesBefore)
        ->and(costingOf($productDevelopment)['approval']['is_out_of_date'])->toBeFalse()
        ->and(costingOf($productDevelopment)['skus'][0]['total']['cost'])->toEqual(1.0);

    $snapshotOf = fn (float $first, float $second) => ['total' => $first + $second, 'labour' => null, 'margin' => null, 'rrp' => null, 'lines' => [
        'rm:1' => ['code' => 'A', 'quantity' => 1, 'cost' => $first, 'status' => 'confirmed'],
        'rm:2' => ['code' => 'B', 'quantity' => 1, 'cost' => $second, 'status' => 'confirmed'],
    ]];
    expect($sync::skuChanges($snapshotOf(1, 2), $snapshotOf(2, 1)))->toHaveCount(2)
        ->and($sync::skuChanges($snapshotOf(1, 2), $snapshotOf(1.004, 2.004)))->toBe([])
        ->and($sync::skuChanges($snapshotOf(1, 2), $snapshotOf(1.006, 2.006)))->toHaveCount(2);

    $costing->notifications()->delete();
    $materials['oil']->updateQuietly(['unit_cost' => 6]);
    $sync::run($productDevelopment->fresh());
    $payload = costingOf($productDevelopment);
    expect($changed())->toBe($changesBefore + 1)
        ->and($payload)->toMatchArray(['can_enter' => true])
        ->and($payload['approval']['is_out_of_date'])->toBeTrue()
        ->and($payload['approval']['changes'])->toHaveCount(1)
        ->and($payload['approval']['changes'][0]['label'])->toContain($materials['oil']->code)
        ->and($payload['skus'][0]['total']['cost'])->toEqual(1.1)
        ->and($payload['skus'][0]['approved_total'])->toEqual(1.0)
        ->and($costing->notifications()->count())->toBe(1);
    $sync::run($productDevelopment->fresh());
    expect($costing->notifications()->count())->toBe(1);
    $approve()->assertSessionHasNoErrors();

    $productDevelopment->updateQuietly(['status' => \App\Enums\Goods\ProductDevelopment\ProductDevelopmentStatusEnum::ON_HOLD]);
    $materials['bottle']->updateQuietly(['unit_cost' => 0.2]);
    \App\Actions\Goods\ProductDevelopment\RecordProductDevelopmentActivity::record($productDevelopment->fresh(), 'files_uploaded', [], []);
    expect(costingOf($productDevelopment)['approval']['is_out_of_date'])->toBeFalse();
    \Illuminate\Support\Facades\Artisan::call(\App\Actions\Goods\ProductDevelopment\SyncProductDevelopmentStages::make()->commandSignature);
    expect(costingOf($productDevelopment)['approval']['is_out_of_date'])->toBeTrue()
        ->and($productDevelopment->fresh()->audits()->where('event', 'costing_out_of_date')->latest('id')->first()->new_values['by'])->toBeNull()
        ->and($costing->notifications()->count())->toBe(2);
    $materials['bottle']->updateQuietly(['unit_cost' => 0.1]);
    $productDevelopment->updateQuietly(['status' => \App\Enums\Goods\ProductDevelopment\ProductDevelopmentStatusEnum::ACTIVE]);
    $approve()->assertSessionHasNoErrors();
    expect(costingOf($productDevelopment)['approval']['is_out_of_date'])->toBeFalse();

    \App\Models\Production\RecipeStepRawMaterial::where('raw_material_id', $materials['oil']->id)->update(['quantity_per_unit' => 0.2]);
    $sync::run($productDevelopment->fresh());
    expect(costingOf($productDevelopment)['approval']['is_out_of_date'])->toBeTrue()
        ->and(costingOf($productDevelopment)['blockers'])->toBe(['Recipe changed after its trial run was approved: all SKUs']);
});

test('HELP-5382 the wholesale price and the RRP are estimated while any cost behind them is, and confirmed once every line is', function () {
    [$productDevelopment, , $storeRawMaterial, $boxUnit] = costedDevelopment($this);
    $item   = $productDevelopment->items()->firstOrFail();
    $box    = $productDevelopment->designSections()->firstOrFail();
    $sku    = ['wholesale' => 2.5, 'rrp' => 6.25];
    $update = fn (array $data) => patch(route('grp.models.product_development.costing.update', ['productDevelopment' => $productDevelopment->id]), ['item_ids' => [$item->id], ...$data])->assertSessionHasNoErrors();
    $prices = function () use ($productDevelopment) {
        $sku = costingOf($productDevelopment)['skus'][0];

        return ['wholesale' => $sku['wholesale'], 'rrp' => $sku['rrp']['amount'], 'status' => $sku['total']['status']];
    };

    \App\Actions\SysAdmin\Group\UpdateGroupSettings::make()->action($this->group->fresh(), ['rrp_multiplier' => 2.5]);
    $update(['margin' => 60]);
    $update(['labour' => ['amount' => 0.2, 'is_estimate' => true]]);
    expect($prices())->toBe(['wholesale' => 2.25, 'rrp' => 5.63, 'status' => 'estimated']);

    $update(['estimate' => ['key' => 'section:'.$box->id, 'unit_cost' => 0.1]]);
    expect($prices())->toBe([...$sku, 'status' => 'estimated']);

    $boxMaterial = $storeRawMaterial('BXM'.Str::upper(Str::random(5)), 'unit', 0.1, $boxUnit->id);
    $sample  = \App\Actions\Goods\ProductDevelopment\Recipe\StoreProductDevelopmentSample::make()->action($item->fresh(), $this->user, []);
    \App\Actions\Goods\ProductDevelopment\Recipe\SubmitProductDevelopmentSample::make()->action($sample->fresh(), $this->user);
    \App\Actions\Goods\ProductDevelopment\Recipe\ReviewProductDevelopmentSample::make()->action($sample->fresh(), $this->user, ['operation' => 'approve']);
    $productDevelopment->components()->update(['status' => 'approved']);
    uploadArtwork($box, $this->user, $item->id)->update(['status' => 'approved', 'packaging_sample_status' => 'approved', 'trade_unit_id' => $boxUnit->id]);
    expect($prices())->toBe([...$sku, 'status' => 'estimated']);

    $update(['labour' => ['amount' => 0.2]]);
    expect($prices())->toBe([...$sku, 'status' => 'confirmed']);

    $update(['rrp' => ['amount' => 6.95, 'note' => 'Same as the diffuser']]);
    expect($prices())->toBe(['wholesale' => 2.5, 'rrp' => 6.95, 'status' => 'confirmed']);

    $productDevelopment->components()->update(['status' => 'pending']);
    expect($prices())->toBe(['wholesale' => 2.5, 'rrp' => 6.95, 'status' => 'estimated']);
    $productDevelopment->components()->update(['status' => 'approved']);
    expect($prices()['status'])->toBe('confirmed');

    $boxLine = fn () => collect(costingOf($productDevelopment)['skus'][0]['lines'])->firstWhere('key', 'section:'.$box->id)['status'];
    $boxMaterial->updateQuietly(['unit_cost' => 0]);
    expect($boxLine())->toBe('temporary')
        ->and($prices()['status'])->toBe('estimated');

    $update(['estimate' => ['key' => 'section:'.$box->id, 'unit_cost' => null]]);
    expect($boxLine())->toBe('missing')
        ->and($prices())->toBe(['wholesale' => 2.25, 'rrp' => 6.95, 'status' => 'estimated']);
});

test('HELP-5382 the size of an in-house SKU is set where its formulation is, and its ingredients can follow it while pieces stay whole', function () {
    [$productDevelopment, $materials, $storeRawMaterial] = costedDevelopment($this);
    $item     = $productDevelopment->items()->with(['artefact', 'tradeUnit'])->firstOrFail();
    $making   = \App\Models\Production\ArtefactManufactureTask::where('artefact_id', $item->artefact_id)->firstOrFail();
    $tag      = $storeRawMaterial('TAG'.Str::upper(Str::random(5)), 'unit', 0.05);
    $size     = fn (array $data) => patch(route('grp.models.product_development.item.size', ['productDevelopmentItem' => $item->id]), $data);
    $quantity = fn (\App\Models\Production\RawMaterial $rawMaterial) => (float) \App\Models\Production\RecipeStepRawMaterial::where('artefact_manufacture_task_id', $making->id)->where('raw_material_id', $rawMaterial->id)->value('quantity_per_unit');
    \App\Actions\Production\Artefact\AttachRawMaterialToRecipeStep::make()->action($making, ['raw_material_id' => $tag->id, 'quantity_per_unit' => 1]);

    $size([])->assertSessionHasErrors('net_volume');
    $size(['net_volume' => 100])->assertSessionHasNoErrors();
    expect($item->tradeUnit->fresh()->net_volume)->toBe(100)
        ->and($quantity($materials['oil']))->toBe(0.1);

    $choices = \App\Actions\Goods\ProductDevelopment\UpdateProductDevelopmentItemSize::scalableIngredients($item->fresh());
    expect(collect($choices)->pluck('is_whole', 'id')->all())->toBe([$materials['oil']->id => false, $tag->id => true]);
    $size(['net_volume' => 120, 'scale_raw_material_ids' => [$materials['oil']->id]])->assertSessionHasNoErrors();
    $size(['net_volume' => 120, 'scale_raw_material_ids' => [$materials['oil']->id]])->assertSessionHasNoErrors();
    expect($item->tradeUnit->fresh()->net_volume)->toBe(120)
        ->and($productDevelopment->audits()->where('event', 'sku_size_changed')->latest('id')->first()->new_values)->toMatchArray(['ingredients_factor' => 1.2, 'ingredients' => [$materials['oil']->code]])
        ->and($quantity($materials['oil']))->toBe(0.12)
        ->and($quantity($tag))->toBe(1.0)
        ->and(costingOf($productDevelopment)['skus'][0]['size']['volume'])->toBe(120)
        ->and(collect(costingOf($productDevelopment)['skus'][0]['lines'])->firstWhere('key', 'rm:'.$materials['oil']->id)['cost'])->toBe(0.6);
    $size(['net_volume' => 1000, 'scale_raw_material_ids' => [$materials['oil']->id]])->assertSessionHasNoErrors();
    expect($quantity($materials['oil']))->toBe(1.0);
    $size(['net_volume' => 120, 'scale_raw_material_ids' => [$materials['oil']->id]])->assertSessionHasNoErrors();
    expect($quantity($materials['oil']))->toBe(0.12);

    \App\Actions\Goods\ProductDevelopment\Recipe\StoreProductDevelopmentSample::make()->action($item->fresh(), $this->user, []);
    $size(['net_volume' => 150, 'scale_raw_material_ids' => [$materials['oil']->id]])->assertSessionHasErrors('scale_raw_material_ids');
    $size(['net_volume' => 150])->assertSessionHasNoErrors();
    expect($quantity($materials['oil']))->toBe(0.12);

    actingAs(newGuestUser($this));
    $size(['net_volume' => 200])->assertForbidden();

    actingAs($this->user);
    $sourced = storeDevelopmentWithNewSkus($this, 1);
    get(route('grp.product_developments.show', [$sourced->slug, 'tab' => 'costing']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('costing', null)->where('tabs.navigation', fn ($tabs) => !collect($tabs)->has('costing')));
    patch(route('grp.models.product_development.costing.update', ['productDevelopment' => $sourced->id]), ['item_ids' => $sourced->items()->pluck('id')->all(), 'margin' => 60])->assertSessionHasErrors('item_ids');
});

test('HELP-5355 the all components in date is the latest expected delivery on the buyer\'s list, with the item setting it, or incomplete while an item has no date', function () {
    $row = fn (string $code, float $available, array $orders, float $onOrder = 0) => [
        'code' => $code, 'name' => $code.' name', 'required' => 100, 'available' => $available, 'on_order' => $onOrder, 'purchase_orders' => $orders,
    ];
    $order = fn (?string $date, float $onOrder = 100, string $supplier = 'Box Co') => ['estimated_delivery' => $date, 'on_order' => $onOrder, 'is_draft' => false, 'ordered' => 100, 'received' => 100 - $onOrder, 'supplier' => $supplier];
    $later = now()->addDays(20)->toDateString();
    $arrival = \App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentComponentArrival::fromRows([
        $row('BTL', 100, []),
        $row('BOX', 0, [$order(now()->addDays(5)->toDateString())], 100),
        $row('TAG', 0, [$order($later, 100, 'Label Co')], 100),
    ]);
    expect($arrival['all_in'])->toBeFalse()
        ->and($arrival['date'])->toBe($later)
        ->and($arrival['set_by'])->toBe(['code' => 'TAG', 'name' => 'TAG name', 'supplier' => 'Label Co'])
        ->and($arrival['undated'])->toBe([])
        ->and($arrival['is_late'])->toBeFalse();

    $incomplete = \App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentComponentArrival::fromRows([
        $row('BOX', 0, [$order(now()->subDay()->toDateString())], 100),
        $row('TAG', 0, [$order(null)], 100),
        $row('CAP', 40, []),
    ]);
    expect($incomplete['date'])->toBeNull()
        ->and($incomplete['undated'])->toBe(['TAG', 'CAP']);

    $late = \App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentComponentArrival::fromRows([$row('BOX', 0, [$order(now()->subDay()->toDateString())], 100)]);
    expect($late['is_late'])->toBeTrue();

    $allIn = \App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentComponentArrival::fromRows([$row('BOX', 100, [$order(now()->subDay()->toDateString(), 0)])]);
    expect($allIn['all_in'])->toBeTrue();

    $receivedNotEnough = \App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentComponentArrival::fromRows([$row('BOX', 50, [$order(now()->subDay()->toDateString(), 0)])]);
    expect(\App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentComponentArrival::fromRows([])['all_in'])->toBeFalse()
        ->and($receivedNotEnough['all_in'])->toBeFalse()
        ->and($receivedNotEnough['undated'])->toBe(['BOX']);
});

test('HELP-5355 release to production starts once every component is in, gives production a task, tells the members, and closes the development only after its checklist', function () {
    [$productDevelopment, $production] = inHouseDevelopment($this, 1);
    $item  = $productDevelopment->items()->firstOrFail();
    $box   = \App\Actions\Goods\TradeUnit\StoreTradeUnit::make()->action($this->group, ['code' => 'BOX-'.Str::upper(Str::random(5)), 'name' => 'Gift box']);
    \App\Actions\Goods\ProductDevelopment\Recipe\StoreProductDevelopmentComponent::make()->action($item, ['trade_unit_id' => $box->id, 'quantity' => 50]);
    $maker = newGuestUser($this);
    $productDevelopment->members()->create(['user_id' => $maker->id, 'role' => ProductDevelopmentMemberRoleEnum::PRODUCTION->value]);
    $productDevelopment->stages()->where('stage', ProductDevelopmentStageEnum::RELEASE_TO_PRODUCTION->value)->delete();

    \App\Actions\Goods\ProductDevelopment\SyncProductDevelopmentComponentArrival::run($productDevelopment->fresh());
    $release = $productDevelopment->stages()->where('stage', ProductDevelopmentStageEnum::RELEASE_TO_PRODUCTION->value)->firstOrFail();
    expect($release->position)->toBe(7)
        ->and($release->state)->toBe(ProductDevelopmentStageStateEnum::PENDING)
        ->and(collect(\App\Actions\Goods\ProductDevelopment\UI\GetProductDevelopmentOverview::run($productDevelopment->fresh())['strip'])->firstWhere('key', 'release_to_production')['components']['undated'])->toBe([$box->code])
        ->and(ProductDevelopmentStageEnum::nextPosition(6, \App\Enums\Goods\ProductDevelopment\ProductDevelopmentKindEnum::PRODUCT))->toBe(8)
        ->and(ProductDevelopmentStageEnum::nextPosition(6, \App\Enums\Goods\ProductDevelopment\ProductDevelopmentKindEnum::RECIPE))->toBe(7);

    $stock    = \App\Actions\Goods\Stock\StoreStock::make()->action($this->group, [...\App\Models\Goods\Stock::factory()->definition(), 'state' => \App\Enums\Goods\Stock\StockStateEnum::ACTIVE]);
    $orgStock = \App\Actions\Inventory\OrgStock\StoreOrgStock::make()->action($production->organisation, $stock);
    $orgStock->tradeUnits()->attach($box->id, ['quantity' => 1]);
    $orgStock->updateQuietly(['packed_in' => 1, 'quantity_in_locations' => 50, 'quantity_available' => 50]);

    $productDevelopment->stages()->where('position', '<', 7)->update(['state' => ProductDevelopmentStageStateEnum::COMPLETED->value]);
    $productDevelopment->updateQuietly(['current_position' => 7]);
    $notificationsBefore = $maker->notifications()->count();

    \App\Actions\Goods\ProductDevelopment\SyncProductDevelopmentComponentArrival::run($productDevelopment->fresh());
    expect($release->fresh()->state)->toBe(ProductDevelopmentStageStateEnum::IN_PROGRESS)
        ->and($release->fresh()->due_at->toDateString())->toBe(now()->addDays(14)->toDateString())
        ->and(developmentTasks($productDevelopment)->firstWhere('data.product_development_event', CreateProductDevelopmentTask::PLAN_PRODUCTION)?->assignee_id)->toBe($maker->id)
        ->and($maker->notifications()->count())->toBeGreaterThan($notificationsBefore);

    $gate = GetProductDevelopmentStageGate::run($productDevelopment->fresh());
    expect($gate['can_move'])->toBeFalse()
        ->and($gate['reason'])->toBe('Complete the release checklist first (0 of 5)');

    actingAs($this->user);
    patch(route('grp.models.product_development.release_check', ['productDevelopment' => $productDevelopment->id]), ['key' => 'recipe_locked', 'done' => true])->assertRedirect();
    $rows = collect(\App\Actions\Goods\ProductDevelopment\ProductDevelopmentReleaseChecklist::rows($productDevelopment->fresh()))->keyBy('key');
    expect($rows['recipe_locked']['done'])->toBeTrue()
        ->and($rows['raw_materials']['done'])->toBeFalse()
        ->and($rows['first_job_order']['missing'])->toBe([$item->tradeUnit->code]);

    expect(fn () => MoveProductDevelopmentToNextStage::make()->action($productDevelopment->fresh(), $this->user))->toThrow(ValidationException::class);

    $artefact = $item->fresh()->artefact;
    $artefact->updateQuietly(['state' => \App\Enums\Production\Artefact\ArtefactStateEnum::ACTIVE, 'org_stock_id' => $orgStock->id]);
    $orgStock->updateQuietly(['is_made_in_house' => true]);
    $jobOrder = \App\Actions\Production\JobOrder\StoreJobOrder::make()->action($production, []);
    \App\Actions\Production\JobOrderItem\StoreJobOrderItem::make()->action($jobOrder, ['artefact_id' => $artefact->id, 'quantity' => 10]);
    patch(route('grp.models.product_development.release_check', ['productDevelopment' => $productDevelopment->id]), ['key' => 'raw_materials', 'done' => true])->assertRedirect();

    completeChecklist($productDevelopment->fresh());
    MoveProductDevelopmentToNextStage::make()->action($productDevelopment->fresh(), $this->user);
    $productDevelopment->refresh();
    expect($productDevelopment->status)->toBe(ProductDevelopmentStatusEnum::COMPLETED)
        ->and($productDevelopment->current_position)->toBe(ProductDevelopmentStageEnum::donePosition())
        ->and($release->fresh()->state)->toBe(ProductDevelopmentStageStateEnum::COMPLETED)
        ->and(developmentTasks($productDevelopment)->firstWhere('data.product_development_event', CreateProductDevelopmentTask::PLAN_PRODUCTION)->status->isOpen())->toBeFalse();
});

test('HELP-5355 production is warned the number of days set in the group settings before the all components in date, 7 when nothing is saved, and a change is in the changelog', function () {
    $sync     = \App\Actions\Goods\ProductDevelopment\SyncProductDevelopmentComponentArrival::class;
    $settings = \App\Actions\SysAdmin\Group\UpdateGroupSettings::make();
    $group    = $this->group->fresh();
    $group->updateQuietly(['settings' => \Illuminate\Support\Arr::except($group->settings, 'product_development.components_warning_days')]);

    [$productDevelopment] = inHouseDevelopment($this, 1);
    $maker                = newGuestUser($this);
    $productDevelopment->members()->create(['user_id' => $maker->id, 'role' => ProductDevelopmentMemberRoleEnum::PRODUCTION->value]);

    $date = now()->addDays(10)->toDateString();
    \App\Actions\Goods\ProductDevelopment\UI\GetProductDevelopmentBuyersList::shouldRun()->andReturn(['rows' => [[
        'code'            => 'BOX', 'name' => 'Box', 'required' => 100, 'available' => 0, 'on_order' => 100,
        'purchase_orders' => [['estimated_delivery' => $date, 'on_order' => 100, 'is_draft' => false, 'ordered' => 100, 'received' => 0, 'supplier' => 'Box Co']],
    ]]]);
    $warnings = fn () => $maker->notifications()->get()->filter(fn ($notification) => str_contains(json_encode($notification->data), 'Components due soon'))->count();

    $sync::run($productDevelopment->fresh());
    expect($sync::warningDays($group->fresh()))->toBe(7)
        ->and($warnings())->toBe(0);

    actingAs($this->user);
    get(route('grp.sysadmin.settings.edit'))->assertInertia(fn (AssertableInertia $page) => $page->where(
        'formData.blueprint',
        fn ($blueprint) => collect($blueprint)->pluck('fields')->collapse()['components_warning_days']['value'] === 7
    ));

    foreach ([0, 91, 7.5, null, 'soon'] as $invalid) {
        patch(route('grp.models.group-settings.update'), ['components_warning_days' => $invalid])->assertSessionHasErrors('components_warning_days');
    }

    \Illuminate\Support\Facades\Cache::put('bound-group-'.$this->user->id, $group->fresh(), 3600);
    $settings->action($group->fresh(), ['rrp_multiplier' => 3]);
    $this->travel(5)->seconds();
    $lastAuditId = (int) $group->audits()->max('id');
    patch(route('grp.models.group-settings.update'), ['components_warning_days' => 14])->assertSessionHasNoErrors();
    $audits = $group->audits()->where('id', '>', $lastAuditId)->get();
    expect($sync::warningDays($group->fresh()))->toBe(14)
        ->and(\App\Actions\Goods\ProductDevelopment\Costing\CalculateProductDevelopmentCosting::rrpMultiplier($group->fresh()))->toBe(3.0)
        ->and($audits)->toHaveCount(1)
        ->and($audits[0]->old_values)->toBe(['settings.product_development.components_warning_days' => null])
        ->and($audits[0]->user_id)->toBe($this->user->id)
        ->and($audits[0]->new_values)->toBe(['settings.product_development.components_warning_days' => 14]);

    $sync::run($productDevelopment->fresh());
    $sync::run($productDevelopment->fresh());
    expect($warnings())->toBe(1);

    $settings->action($group->fresh(), ['components_warning_days' => 7, 'rrp_multiplier' => 2.5]);
    \Illuminate\Support\Facades\Cache::forget('bound-group-'.$this->user->id);
});

test('the timeline follows the work: approved artwork overtakes a concept never submitted, stages move on by themselves to the sign-off and stop there, and ordering opens only after it, HELP-5300', function () {
    [$productDevelopment, $people] = developmentWithDesignTeam($this, 1);
    $item                          = $productDevelopment->items()->firstOrFail();
    StoreProductDevelopmentDesignVersion::make()->action($productDevelopment, $people['designer'], ['round' => 'concept']);
    completeChecklist($productDevelopment);

    $review = \App\Actions\Goods\ProductDevelopment\Design\ReviewProductDevelopmentArtwork::make();
    foreach ($productDevelopment->designSections as $section) {
        $review->action(uploadArtwork($section, $people['designer'], $item->id)->fresh(), $people['buyer'], ['operation' => 'approve']);
    }

    $productDevelopment->refresh();
    $strip = fn () => collect(\App\Actions\Goods\ProductDevelopment\UI\GetProductDevelopmentOverview::run($productDevelopment->fresh())['strip'])->keyBy('key');
    expect($productDevelopment->current_position)->toBe(ProductDevelopmentStageEnum::FINAL_APPROVAL->position())
        ->and($strip()['concept']['state'])->toBe('completed')
        ->and($strip()['artwork']['state'])->toBe('completed')
        ->and($strip()['artwork']['phase'])->toBe('approval')
        ->and($strip()['final_approval']['state'])->toBe('awaiting_approval')
        ->and($strip()['artwork_to_supplier']['state'])->toBe('locked')
        ->and(developmentTasks($productDevelopment)->firstWhere('data.product_development_event', CreateProductDevelopmentTask::DESIGN_CONCEPT)?->status->isOpen())->toBeFalse()
        ->and(\App\Actions\Goods\ProductDevelopment\StoreProductDevelopmentPurchaseOrder::lockedReason($productDevelopment))->toBe(__('Ordering opens once the final approval is done'));

    $designerCard = fn () => collect(\App\Actions\Goods\ProductDevelopment\UI\GetProductDevelopmentOverview::run($productDevelopment->fresh())['roles'])->firstWhere('role', 'designer');
    expect($designerCard()['missing'])->toBe(0)
        ->and($designerCard()['missing_items'])->toBe([]);

    $replacedSection = $productDevelopment->designSections()->firstOrFail();
    $replaced        = uploadArtwork($replacedSection, $people['designer'], $item->id, 'New barcode');
    $designerWaits   = collect(app(\App\Actions\Goods\ProductDevelopment\ProductDevelopmentWaitingOn::class)->byRole($productDevelopment->fresh())['designer'] ?? []);
    expect($strip()['concept']['state'])->toBe('completed')
        ->and($designerCard()['missing'])->toBe(1)
        ->and(collect($designerCard()['missing_items'])->pluck('label')->all())->toBe([__('Approved :section artwork', ['section' => $replacedSection->name])])
        ->and($designerWaits)->toBeEmpty();
    $review->action($replaced->fresh(), $people['buyer'], ['operation' => 'approve']);

    $productDevelopment->purchaseOrders()->attach(purchaseOrderFor($this, developmentWithSupplier($this)->supplier)->id);
    expect($strip()['artwork_to_supplier']['state'])->toBe('done_early');

    foreach (['buyer', 'compliance'] as $role) {
        \App\Actions\Goods\ProductDevelopment\SignOffProductDevelopment::make()->action($productDevelopment->fresh(), $people[$role], ['role' => $role, 'operation' => 'sign']);
    }

    expect($productDevelopment->fresh()->current_position)->toBe(ProductDevelopmentStageEnum::FINAL_APPROVAL->position())
        ->and($strip()['final_approval']['state'])->toBe('in_progress');
    \App\Actions\Goods\ProductDevelopment\SignOffProductDevelopment::make()->action($productDevelopment->fresh(), $people['buyer'], ['role' => 'buyer', 'operation' => 'withdraw']);
    \App\Actions\Goods\ProductDevelopment\SignOffProductDevelopment::make()->action($productDevelopment->fresh(), $people['buyer'], ['role' => 'buyer', 'operation' => 'sign']);
    \App\Actions\Goods\ProductDevelopment\SyncProductDevelopmentStages::run($productDevelopment->fresh());
    expect($productDevelopment->fresh()->current_position)->toBe(ProductDevelopmentStageEnum::FINAL_APPROVAL->position());

    MoveProductDevelopmentToNextStage::make()->action($productDevelopment->fresh(), $this->user);
    expect($productDevelopment->fresh()->current_position)->toBe(ProductDevelopmentStageEnum::ARTWORK_TO_SUPPLIER->position())
        ->and(\App\Actions\Goods\ProductDevelopment\StoreProductDevelopmentPurchaseOrder::lockedReason($productDevelopment->fresh()))->toBeNull();
});

test('stages after the current one show their real state, and only the sign-offs and purchasing are locked, HELP-5300', function () {
    $strip = fn (ProductDevelopment $productDevelopment) => collect(\App\Actions\Goods\ProductDevelopment\UI\GetProductDevelopmentOverview::run($productDevelopment->fresh())['strip'])->keyBy('key');

    [$productDevelopment, $people] = developmentWithDesignTeam($this, 1);
    $item                          = $productDevelopment->items()->firstOrFail();
    $productDevelopment->updateQuietly(['current_position' => ProductDevelopmentStageEnum::CONCEPT->position()]);
    $productDevelopment->stages()->update(['state' => ProductDevelopmentStageStateEnum::PENDING->value, 'due_at' => now()->subDays(3)]);
    $productDevelopment->stages()->where('stage', ProductDevelopmentStageEnum::BRIEF->value)->update(['state' => ProductDevelopmentStageStateEnum::COMPLETED->value]);
    $productDevelopment->stages()->where('stage', ProductDevelopmentStageEnum::CONCEPT->value)->update(['state' => ProductDevelopmentStageStateEnum::IN_PROGRESS->value]);
    $productDevelopment->checklistItems()->update(['state' => ProductDevelopmentChecklistItemStateEnum::MISSING->value]);
    $required = fn (string $role) => $productDevelopment->checklistItems()->where('role', $role)->where('required', true);
    $required('agent')->firstOrFail()->update(['state' => ProductDevelopmentChecklistItemStateEnum::COMPLETE->value]);
    $required('compliance')->update(['state' => ProductDevelopmentChecklistItemStateEnum::COMPLETE->value]);

    expect($strip($productDevelopment)->map(fn (array $segment) => [$segment['state'], $segment['is_late']])->all())->toBe([
        'brief'               => ['completed', false],
        'concept'             => ['not_started', true],
        'product_specs'       => ['in_progress', true],
        'commercial_terms'    => ['not_started', true],
        'pack_content'        => ['done_early', false],
        'artwork'             => ['not_started', true],
        'final_approval'      => ['locked', false],
        'artwork_to_supplier' => ['locked', false],
    ]);

    StoreProductDevelopmentDesignVersion::make()->action($productDevelopment->fresh(), $people['designer'], ['round' => 'concept']);
    expect($strip($productDevelopment)['concept']['state'])->toBe('in_progress');

    uploadArtwork($productDevelopment->designSections()->firstOrFail(), $people['designer'], $item->id);
    $productDevelopment->stages()->where('stage', ProductDevelopmentStageEnum::PRODUCT_SPECS->value)->update(['due_at' => now()]);
    expect($strip($productDevelopment)['artwork'])->toMatchArray(['state' => 'awaiting_approval', 'is_late' => true])
        ->and($strip($productDevelopment)['product_specs']['is_late'])->toBeFalse();

    [$inHouse] = inHouseDevelopment($this, 1);
    expect($strip($inHouse)['formulation']['state'])->toBe('not_started')
        ->and($strip($inHouse)['release_to_production']['state'])->toBe('locked');

    $sample = \App\Actions\Goods\ProductDevelopment\Recipe\StoreProductDevelopmentSample::make()->action($inHouse->items()->firstOrFail(), $this->user, []);
    expect($strip($inHouse)['formulation']['state'])->toBe('in_progress');

    $sample->update(['status' => \App\Enums\Goods\ProductDevelopment\ProductDevelopmentSampleStatusEnum::READY_FOR_REVIEW]);
    expect($strip($inHouse)['formulation']['state'])->toBe('awaiting_approval');
});

test('the Compliance OK on every artwork counts as its final sign-off until something changes, and withdrawing it keeps it by hand', function () {
    [$productDevelopment, $people] = developmentWithDesignTeam($this, 1);
    $item                          = $productDevelopment->items()->firstOrFail();
    $sections                      = $productDevelopment->designSections()->get();
    $label                         = $sections->firstWhere('needs_compliance_text', true);
    $review                        = \App\Actions\Goods\ProductDevelopment\Design\ReviewProductDevelopmentArtwork::make();
    $signOff                       = \App\Actions\Goods\ProductDevelopment\SignOffProductDevelopment::make();
    $compliance                    = fn () => \App\Actions\Goods\ProductDevelopment\SignOffProductDevelopment::signOffs($productDevelopment->fresh())['compliance'];
    $isLocked                      = fn () => \App\Actions\Goods\ProductDevelopment\Design\ProductDevelopmentDesignRounds::isArtworkLocked($productDevelopment->fresh());
    $complianceTask                = fn () => developmentTasks($productDevelopment)->first(fn ($task) => ($task->data['product_development_event'] ?? null) === CreateProductDevelopmentTask::SIGN_OFF_COMPLIANCE);
    $approve                       = function ($section) use ($people, $item, $review) {
        $artwork = uploadArtwork($section, $people['designer'], $item->id, null, false);
        \App\Actions\Goods\ProductDevelopment\Design\GiveProductDevelopmentArtworkComplianceOk::make()->action($artwork->fresh(), $people['compliance']);
        $review->action($artwork->fresh(), $people['approver'], ['operation' => 'approve']);
    };

    $productDevelopment->checklistItems()->update(['state' => ProductDevelopmentChecklistItemStateEnum::COMPLETE->value, 'completed_at' => now()->subHour()]);
    $productDevelopment->updateQuietly(['current_position' => ProductDevelopmentStageEnum::FINAL_APPROVAL->position()]);

    $sections->each($approve);
    expect($compliance()['user_id'])->toBe($people['compliance']->id)
        ->and($compliance()['automatic'])->toBeTrue()
        ->and($isLocked())->toBeFalse()
        ->and($complianceTask()?->status->isOpen() ?? false)->toBeFalse();

    $textItem = $productDevelopment->checklistItems()->where('role', 'compliance')->where('product_development_item_id', $item->id)->firstOrFail();
    $textItem->update(['completed_at' => now()->addMinute()]);
    \App\Actions\Goods\ProductDevelopment\SyncProductDevelopmentStages::run($productDevelopment->fresh());
    expect($compliance())->toBeNull()
        ->and($complianceTask()->status->isOpen())->toBeTrue();
    $textItem->update(['completed_at' => now()->subHour()]);

    $item->tradeUnit->update(['name' => 'Renamed after the OK']);
    \App\Actions\Goods\ProductDevelopment\SyncProductDevelopmentStages::run($productDevelopment->fresh());
    expect($compliance())->toBeNull();

    $approve($label);
    expect($compliance()['automatic'])->toBeTrue();

    $changedBeforeApproval = uploadArtwork($label, $people['designer'], $item->id, null, false);
    \App\Actions\Goods\ProductDevelopment\Design\GiveProductDevelopmentArtworkComplianceOk::make()->action($changedBeforeApproval->fresh(), $people['compliance']);
    $item->tradeUnit->update(['net_weight' => 432]);
    $review->action($changedBeforeApproval->fresh(), $people['approver'], ['operation' => 'approve']);
    expect($compliance())->toBeNull();

    $productDevelopment->fresh()->updateQuietly(['data' => [...$productDevelopment->fresh()->data, 'sign_off' => ['buyer' => ['user_id' => $people['buyer']->id, 'name' => 'Buyer', 'at' => now()->subMinute()->toIso8601String()]]]]);
    $approve($label);
    expect($compliance())->toBeNull()
        ->and($isLocked())->toBeFalse();
    $signOff->action($productDevelopment->fresh(), $people['buyer'], ['role' => 'buyer', 'operation' => 'withdraw']);
    expect($compliance()['automatic'])->toBeTrue();

    $signOff->action($productDevelopment->fresh(), $people['compliance'], ['role' => 'compliance', 'operation' => 'withdraw']);
    expect($complianceTask()->status->isOpen())->toBeTrue();
    \App\Actions\Goods\ProductDevelopment\SyncProductDevelopmentStages::run($productDevelopment->fresh());
    expect($compliance())->toBeNull();

    $productDevelopment->fresh()->updateQuietly(['data' => \Illuminate\Support\Arr::except($productDevelopment->fresh()->data, 'compliance_signs_by_hand')]);
    $signOff->action($productDevelopment->fresh(), $people['buyer'], ['role' => 'buyer', 'operation' => 'sign']);
    expect($compliance()['automatic'])->toBeTrue()
        ->and($isLocked())->toBeTrue()
        ->and(collect(GetProductDevelopmentActivity::run($productDevelopment->fresh()))->pluck('sentence'))
        ->toContain('Compliance signed off automatically, from its OK on every artwork', 'Compliance has to sign off again: something changed after its OK');
});

test('HELP-5364 the automatic compliance sign-off is taken back while a recipe differs from its approved trial run, and comes back with it', function () {
    [$productDevelopment, $production] = inHouseDevelopment($this, 1);
    $people = ['designer' => newGuestUser($this), 'buyer' => newGuestUser($this), 'compliance' => newGuestUser($this), 'approver' => newGuestUser($this)];
    SyncProductDevelopmentMembers::make()->action($productDevelopment, ['members' => collect($people)->map(fn ($user, $role) => ['user_id' => $user->id, 'role' => $role])->values()->all()]);
    $item           = $productDevelopment->items()->firstOrFail();
    $step           = \App\Models\Production\ArtefactManufactureTask::where('artefact_id', $item->artefact_id)->firstOrFail();
    $material       = fn (string $code) => \App\Actions\Production\RawMaterial\StoreRawMaterial::make()->action($production, ['type' => 'stock', 'code' => $code.$item->id, 'description' => $code, 'unit' => 'kilogram']);
    $attach         = fn ($rawMaterial, $toStep = null) => \App\Actions\Production\Artefact\AttachRawMaterialToRecipeStep::make()->action($toStep ?? $step, ['raw_material_id' => $rawMaterial->id, 'quantity_per_unit' => 0.1]);
    $detach         = fn ($rawMaterial, $fromStep = null) => \App\Actions\Production\Artefact\DetachRawMaterialFromRecipeStep::make()->action($fromStep ?? $step, $rawMaterial);
    $signOff        = \App\Actions\Goods\ProductDevelopment\SignOffProductDevelopment::make();
    $signOffs       = fn () => $signOff::signOffs($productDevelopment->fresh());
    $complianceTask = fn () => developmentTasks($productDevelopment)->first(fn ($task) => ($task->data['product_development_event'] ?? null) === CreateProductDevelopmentTask::SIGN_OFF_COMPLIANCE);
    $dye            = $material('DYE');

    $oil            = $material('OIL');
    $blend          = $item->formulations()->firstOrFail();
    $approveRun     = function (?\Closure $prepare = null) use ($item) {
        $sample = \App\Actions\Goods\ProductDevelopment\Recipe\StoreProductDevelopmentSample::make()->action($item->fresh(), $this->user, []);
        $prepare && $prepare();
        \App\Actions\Goods\ProductDevelopment\Recipe\SubmitProductDevelopmentSample::make()->action($sample->fresh(), $this->user);
        \App\Actions\Goods\ProductDevelopment\Recipe\ReviewProductDevelopmentSample::make()->action($sample->fresh(), $this->user, ['operation' => 'approve']);
    };

    $blend->update(['name' => 'EO blend', 'type' => 'base_blend']);
    post(route('grp.models.product_development.item.formulation.store', ['productDevelopmentItem' => $item->id]), ['name' => 'Bath oil', 'type' => 'finished_product'])->assertSessionHasNoErrors();
    $blendStep = fn () => \App\Models\Production\ArtefactManufactureTask::where('artefact_id', $blend->fresh()->artefact_id)->firstOrFail();
    $approveRun(fn () => $attach($oil, $blendStep()));
    $attach($oil);
    $approveRun();

    $productDevelopment->checklistItems()->update(['state' => ProductDevelopmentChecklistItemStateEnum::COMPLETE->value, 'completed_at' => now()->subHour()]);
    $productDevelopment->fresh()->updateQuietly(['current_position' => ProductDevelopmentStageEnum::FINAL_APPROVAL->position()]);
    foreach ($productDevelopment->designSections()->get() as $section) {
        $artwork = uploadArtwork($section, $people['designer'], $item->id, null, false);
        \App\Actions\Goods\ProductDevelopment\Design\GiveProductDevelopmentArtworkComplianceOk::make()->action($artwork->fresh(), $people['compliance']);
        \App\Actions\Goods\ProductDevelopment\Design\ReviewProductDevelopmentArtwork::make()->action($artwork->fresh(), $people['approver'], ['operation' => 'approve']);
    }
    expect($signOffs()['compliance']['automatic'])->toBeTrue();

    $attach($dye);
    expect($signOffs()['compliance'])->toBeNull()
        ->and($complianceTask()->status->isOpen())->toBeTrue();

    $detach($dye);
    expect($signOffs()['compliance']['automatic'])->toBeTrue()
        ->and($complianceTask()->status->isOpen())->toBeFalse();

    $attach($dye, $blendStep());
    expect($signOffs()['compliance'])->toBeNull();
    get(route('grp.product_developments.show', [$productDevelopment->slug, 'tab' => 'formulation']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('formulation.skus.0.recipe_changed', false)
            ->where('formulation.skus.0.formulations.0.recipe_changed', true));
    $detach($dye, $blendStep());
    expect($signOffs()['compliance']['automatic'])->toBeTrue();

    $oilLine = \App\Models\Production\RecipeStepRawMaterial::where('artefact_manufacture_task_id', $step->id)->where('raw_material_id', $oil->id);
    (clone $oilLine)->update(['quantity_per_unit' => 0.2]);
    expect($signOffs()['compliance'])->not->toBeNull();
    $signOff->action($productDevelopment->fresh(), $people['buyer'], ['role' => 'buyer', 'operation' => 'sign']);
    expect($signOffs()['buyer'])->not->toBeNull()
        ->and($signOffs()['compliance'])->toBeNull()
        ->and(\App\Actions\Goods\ProductDevelopment\Design\ProductDevelopmentDesignRounds::isArtworkLocked($productDevelopment->fresh()))->toBeFalse();

    $signOff->action($productDevelopment->fresh(), $people['buyer'], ['role' => 'buyer', 'operation' => 'withdraw']);
    $signOff->action($productDevelopment->fresh(), $people['compliance'], ['role' => 'compliance', 'operation' => 'withdraw']);
    $attach($oil);
    expect($signOffs()['compliance'])->toBeNull();
});

test('HELP-5377 a value is applied to all SKUs or the selected ones at once, one SKU is changed afterwards, and the activity log says so', function () {
    $productDevelopment = storeDevelopmentWithNewSkus($this, 3);
    $items              = $productDevelopment->items()->with('tradeUnit')->orderBy('id')->get();
    $row                = fn (int $index, string $key) => $productDevelopment->checklistItems()->where('product_development_item_id', $items[$index]->id)->where('key', $key)->firstOrFail();
    $code               = fn (int $index) => $items[$index]->tradeUnit->code;
    $activity           = fn () => collect(GetProductDevelopmentActivity::run($productDevelopment->fresh()));
    $update             = route('grp.models.product_development.checklist_items.update', ['productDevelopment' => $productDevelopment->id]);

    patch($update, ['changes' => [
        ...array_map(fn (int $index) => ['id' => $row($index, 'trade_unit.gpsr_manufacturer')->id, 'operation' => 'save', 'value' => 'Ancient Wisdom Marketing Ltd'], [0, 1, 2]),
        ...array_map(fn (int $index) => ['id' => $row($index, 'trade_unit.net_weight')->id, 'operation' => 'save', 'value' => 250], [0, 2]),
    ]])->assertRedirect()->assertSessionHasNoErrors();

    expect($items->map(fn ($item) => $item->tradeUnit->fresh()->gpsr_manufacturer)->all())->toBe(array_fill(0, 3, 'Ancient Wisdom Marketing Ltd'))
        ->and($items->map(fn ($item) => $item->tradeUnit->fresh()->net_weight)->all())->toBe([250, null, 250])
        ->and($row(1, 'trade_unit.net_weight')->state)->toBe(ProductDevelopmentChecklistItemStateEnum::MISSING)
        ->and($row(2, 'trade_unit.net_weight')->completed_by_id)->toBe($this->user->id);

    $setWeight = $activity()->first(fn (array $entry) => str_starts_with($entry['sentence'], 'Set Net weight on 2 SKUs'));
    expect($setWeight)->not->toBeNull()
        ->and(array_column($setWeight['changes'], 'label'))->toBe([$code(0), $code(2)])
        ->and($activity()->pluck('sentence')->filter(fn (string $sentence) => str_contains($sentence, 'on 3 SKUs')))->toHaveCount(1);

    UpdateProductDevelopmentChecklistItem::make()->action($row(2, 'trade_unit.net_weight'), $this->user, ['operation' => 'save', 'value' => 300]);
    $changed = $activity()->first(fn (array $entry) => $entry['sentence'] === 'Set Net weight of '.$code(2));
    expect($items->map(fn ($item) => $item->tradeUnit->fresh()->net_weight)->all())->toBe([250, null, 300])
        ->and($changed['changes'][0]['old'])->toContain('250')
        ->and($changed['changes'][0]['new'])->toContain('300');
});

test('HELP-5377 units per carton go to the supplier product of the selected SKUs only', function () {
    $productDevelopment = developmentWithSupplier($this);
    $item               = $productDevelopment->items->first();
    LinkProductDevelopmentSupplierProduct::make()->action($item, $this->user, ['code' => 'SP-'.Str::upper(Str::random(6)), 'cost' => 1.25, 'units_per_pack' => 1, 'units_per_carton' => 12]);
    $rows = fn (string $key) => $productDevelopment->checklistItems()->where('product_development_item_id', $item->id)->where('key', $key)->firstOrFail();

    App\Actions\Goods\ProductDevelopment\UpdateProductDevelopmentChecklistItems::make()->action($productDevelopment->fresh(), $this->user, ['changes' => [
        ['id' => $rows('supplier_product.units_per_carton')->id, 'operation' => 'save', 'value' => 48],
        ['id' => $rows('trade_unit.net_weight')->id, 'operation' => 'save', 'value' => 90],
    ]]);

    expect($item->fresh()->supplierProduct->units_per_carton)->toBe(48)
        ->and($item->fresh()->tradeUnit->net_weight)->toBe(90)
        ->and(collect(GetProductDevelopmentActivity::run($productDevelopment->fresh()))->pluck('sentence'))->toContain('Set Units per carton of '.$item->tradeUnit->code);

    App\Actions\Goods\ProductDevelopment\UpdateProductDevelopmentChecklistItems::make()->action($productDevelopment->fresh(), $this->user, ['changes' => [
        ['id' => $rows('supplier_product.cost')->id, 'operation' => 'save', 'value' => 7.77],
    ]]);
    $sentences = fn ($viewer) => collect(GetProductDevelopmentActivity::run($productDevelopment->fresh(), viewer: $viewer))->pluck('sentence')->implode(' / ');
    $designer  = newGuestUser($this);
    SyncProductDevelopmentMembers::make()->action($productDevelopment, ['members' => [['user_id' => $designer->id, 'role' => 'designer']]]);
    expect((float) $item->fresh()->supplierProduct->cost)->toBe(7.77)
        ->and($sentences(null))->toContain('Supplier cost')
        ->and($sentences($designer->fresh()))->toContain('Units per carton')->not->toContain('Supplier cost');
});

test('HELP-5377 a field is marked not applicable for several SKUs with one reason, and a bulk save is all or nothing', function () {
    $productDevelopment = storeDevelopmentWithNewSkus($this, 3);
    $items              = $productDevelopment->items()->with('tradeUnit')->orderBy('id')->get();
    $rows               = fn (string $key) => $productDevelopment->checklistItems()->whereNotNull('product_development_item_id')->where('key', $key)->orderBy('product_development_item_id')->get();
    $update             = route('grp.models.product_development.checklist_items.update', ['productDevelopment' => $productDevelopment->id]);

    patch($update, ['changes' => $rows('trade_unit.un_number')->map(fn ($row) => ['id' => $row->id, 'operation' => 'not_applicable', 'na_reason' => 'Not dangerous goods'])->all()])->assertSessionHasNoErrors();

    expect($rows('trade_unit.un_number')->pluck('na_reason')->all())->toBe(array_fill(0, 3, 'Not dangerous goods'))
        ->and($rows('trade_unit.un_number')->every(fn ($row) => $row->state === ProductDevelopmentChecklistItemStateEnum::NOT_APPLICABLE))->toBeTrue()
        ->and(collect(GetProductDevelopmentActivity::run($productDevelopment->fresh()))->pluck('sentence')->filter(fn (string $sentence) => str_contains($sentence, 'not applicable on 3 SKUs')))->toHaveCount(1);

    $weights = $rows('trade_unit.net_weight');
    patch($update, ['changes' => [
        ['id' => $weights[0]->id, 'operation' => 'save', 'value' => 100],
        ['id' => $weights[1]->id, 'operation' => 'save', 'value' => 'heavy'],
    ]])->assertSessionHasErrors('changes.1.value');
    expect(session('errors')->first('changes.1.value'))->toStartWith($items[1]->tradeUnit->code.' · Net weight: ')
        ->and($items[0]->tradeUnit->fresh()->net_weight)->toBeNull();

    patch($update, ['changes' => [
        ['id' => $weights[0]->id, 'operation' => 'save', 'value' => 12.5],
    ]])->assertSessionHasErrors('changes.0.value');
    expect($items[0]->tradeUnit->fresh()->net_weight)->toBeNull();

    $materials = $rows('trade_unit.materials');
    patch($update, ['changes' => [
        ['id' => $weights[0]->id, 'operation' => 'save', 'value' => 100],
        ['id' => $materials[1]->id, 'operation' => 'save', 'value' => [['material' => 'Soy wax', 'percentage' => 150]]],
    ]])->assertSessionHasErrors('changes.1.value');
    expect($items[0]->tradeUnit->fresh()->net_weight)->toBeNull()
        ->and($weights[0]->fresh()->state)->toBe(ProductDevelopmentChecklistItemStateEnum::MISSING);

    UpdateProductDevelopmentChecklistItem::make()->action($materials[1]->fresh(), $this->user, ['operation' => 'save', 'value' => [['material' => 'Soy wax', 'percentage' => 100]]]);
    expect(collect(GetProductDevelopmentActivity::run($productDevelopment->fresh()))->pluck('sentence')->filter(fn (string $sentence) => str_contains($sentence, 'Materials') && str_contains($sentence, $items[1]->tradeUnit->code)))->toHaveCount(1);

    $other = storeDevelopmentWithNewSkus($this, 1);
    patch($update, ['changes' => [['id' => $other->checklistItems()->where('key', 'trade_unit.net_weight')->value('id'), 'operation' => 'save', 'value' => 100]]])->assertSessionHasErrors('changes.0.id');

    $agent = newAgentUser($this);
    SyncProductDevelopmentMembers::make()->action($productDevelopment, ['members' => [['user_id' => $agent->id, 'role' => 'agent']]]);
    actingAs($agent);
    patch($update, ['changes' => [
        ['id' => $weights[0]->id, 'operation' => 'save', 'value' => 100],
        ['id' => $rows('trade_unit.gpsr_manufacturer')->first()->id, 'operation' => 'save', 'value' => 'Not theirs to fill in'],
    ]])->assertForbidden();
    patch($update, ['changes' => [['id' => $weights[0]->id, 'operation' => 'save', 'value' => 100]]])->assertRedirect();
    expect($items[0]->tradeUnit->fresh()->net_weight)->toBe(100);
});
