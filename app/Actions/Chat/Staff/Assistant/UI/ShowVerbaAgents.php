<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 17 Dec 2026 22:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Assistant\UI;

use App\Actions\Chat\Staff\Assistant\RunVerbaLookup;
use App\Actions\Chat\Staff\Assistant\SaveVerbaAgent;
use App\Actions\Helpers\AI\UI\ShowAiDashboard;
use App\Actions\OrgAction;
use App\Enums\CRM\Livechat\ClaudeRoutineJobEnum;
use App\InertiaTable\InertiaTable;
use App\Models\Chat\ClaudeRoutine;
use App\Models\Chat\StaffConversation;
use App\Models\Chat\VerbaAgent;
use App\Models\Chat\VerbaQuestion;
use App\Models\SysAdmin\Group;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;

/**
 * The Verba agents people mention in chats (INI-460): what each one is told, which look-ups it may run as the asker,
 * where it answers, and how much it was asked in the last 30 days.
 */
class ShowVerbaAgents extends OrgAction
{
    public function authorize(ActionRequest $request): bool
    {
        return ClaudeRoutine::canBeManagedBy($request->user());
    }

    public function asController(ActionRequest $request): LengthAwarePaginator
    {
        $this->initialisationFromGroup(app('group'), $request);

        return $this->handle($this->group);
    }

    public function handle(Group $group): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(fn ($where) => $where->where('verba_agents.handle', 'ilike', '%'.$value.'%')->orWhere('verba_agents.name', 'ilike', '%'.$value.'%'));
        });

        $asked = VerbaQuestion::query()->where('route', VerbaQuestion::ROUTE_AGENT)->where('created_at', '>=', now()->subDays(30))
            ->selectRaw('verba_agent_id, count(*) as asked, count(*) filter (where status = ?) as answered, max(created_at) as last_asked_at', [VerbaQuestion::STATUS_ANSWERED])
            ->groupBy('verba_agent_id');

        $query = VerbaAgent::query()
            ->where('verba_agents.group_id', $group->id)
            ->leftJoinSub($asked, 'asked', 'asked.verba_agent_id', '=', 'verba_agents.id')
            ->select(['verba_agents.*', 'asked.asked', 'asked.answered', 'asked.last_asked_at']);

        return QueryBuilder::for($query)
            ->defaultSort('handle')
            ->allowedSorts(['handle', 'name', 'is_on', 'asked', 'last_asked_at'])
            ->allowedFilters([$globalSearch])
            ->withPaginator(null, tableName: request()->route()->getName())
            ->withQueryString();
    }

    public function tableStructure(): Closure
    {
        return function (InertiaTable $table) {
            $table
                ->withGlobalSearch()
                ->column(key: 'handle', label: __('Handle'), canBeHidden: false, sortable: true)
                ->column(key: 'name', label: __('Name'), sortable: true)
                ->column(key: 'is_on', label: __('On'), sortable: true)
                ->column(key: 'instructions', label: __('Instructions'))
                ->column(key: 'lookups', label: __('Look-ups'))
                ->column(key: 'desks', label: __('Answers in'))
                ->column(key: 'asked', label: __('Asked, 30 days'), sortable: true, align: 'right')
                ->column(key: 'last_asked_at', label: __('Last asked'), sortable: true)
                ->column(key: 'actions', label: '', canBeHidden: false)
                ->defaultSort('handle');
        };
    }

    public function jsonResponse(): never
    {
        abort(404);
    }

    public function htmlResponse(LengthAwarePaginator $agents, ActionRequest $request): Response
    {
        $group     = $request->user()->group;
        $deskNames = SaveVerbaAgent::desks($group)->orderBy('name')->get(['id', 'name', 'team_job_position_codes']);
        $names     = $deskNames->pluck('name', 'id');

        $agents->getCollection()->transform(fn (VerbaAgent $agent) => [
            'id'                     => $agent->id,
            'handle'                 => $agent->handle,
            'name'                   => $agent->name,
            'instructions'           => $agent->instructions,
            'is_on'                  => $agent->is_on,
            'lookups'                => $agent->lookups ?? RunVerbaLookup::names(),
            'staff_conversation_ids' => $agent->staff_conversation_ids ?? [],
            'desks'                  => collect($agent->staff_conversation_ids ?? [])->map(fn (int $id) => $names[$id] ?? null)->filter()->values()->all(),
            'asked'                  => (int) $agent->asked,
            'answered'               => (int) $agent->answered,
            'last_asked_at'          => $agent->last_asked_at ? Carbon::parse($agent->last_asked_at)->toIso8601String() : null,
        ]);

        $title = __('Verba agents');

        return Inertia::render('Ai/VerbaAgents', [
            'breadcrumbs'   => $this->getBreadcrumbs(),
            'title'         => $title,
            'pageHead'      => [
                'title' => $title,
                'model' => __('AI'),
                'icon'  => ['title' => $title, 'icon' => ['fal', 'fa-robot']],
            ],
            'data'          => JsonResource::collection($agents),
            'lookupOptions' => array_map(fn (string $name) => ['value' => $name, 'label' => self::lookupLabel($name)], RunVerbaLookup::names()),
            'deskOptions'   => $deskNames->map(fn (StaffConversation $desk) => ['value' => $desk->id, 'label' => $desk->name, 'is_team' => $desk->isTeam()])->values(),
            'routineIsOn'   => ClaudeRoutine::where('group_id', $group->id)->where('job', ClaudeRoutineJobEnum::VERBA_AGENTS)->where('is_on', true)->whereNull('stopped_at')->exists(),
        ])->table($this->tableStructure());
    }

    public static function lookupLabel(string $name): string
    {
        return match ($name) {
            'my-access-tool'      => __('What the asker can see'),
            'product-lookup-tool' => __('Products'),
            'stock-levels-tool'   => __('Stock levels'),
            'order-status-tool'   => __('Orders'),
            'tickets-tool'        => __('Tickets'),
            default               => $name,
        };
    }

    public function getBreadcrumbs(): array
    {
        return array_merge(ShowAiDashboard::make()->getBreadcrumbs(), [[
            'type'   => 'simple',
            'simple' => ['route' => ['name' => 'grp.ai.verba_agents.index'], 'label' => __('Verba agents')],
        ]]);
    }
}
