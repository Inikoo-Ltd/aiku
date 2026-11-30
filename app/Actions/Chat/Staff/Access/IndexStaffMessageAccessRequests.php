<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 02:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Access;

use App\Actions\Chat\Staff\UI\ShowStaffMessaging;
use App\Actions\OrgAction;
use App\Actions\UI\WithInertia;
use App\InertiaTable\InertiaTable;
use App\Models\Chat\StaffMessageAccessRequest;
use App\Models\SysAdmin\User;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Resources\Json\JsonResource;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Spatie\QueryBuilder\AllowedFilter;

/**
 * Requests to open messages, for group administrators. Requests about the viewer are never listed: an investigation may
 * have to stay unknown to them.
 */
class IndexStaffMessageAccessRequests extends OrgAction
{
    use AsAction;
    use WithInertia;

    private User $viewer;

    public function authorize(ActionRequest $request): bool
    {
        return StaffMessageAccessRequest::isOwnGroupAdmin($request->user());
    }

    public function asController(ActionRequest $request): LengthAwarePaginator
    {
        $this->initialisationFromGroup(app('group'), $request);
        $this->viewer = $request->user();

        return $this->handle($this->viewer);
    }

    public function handle(User $viewer, string $prefix = 'requests'): LengthAwarePaginator
    {
        InertiaTable::updateQueryBuilderParameters($prefix);

        $personMatches = AllowedFilter::callback('global', fn ($query, $value) => $query->whereHas('subject', fn ($subject) => $subject
            ->where(fn ($name) => $name->whereStartWith('users.contact_name', $value)->orWhereStartWith('users.username', $value))));

        return QueryBuilder::for(StaffMessageAccessRequest::class)
            ->where('staff_message_access_requests.group_id', $viewer->group_id)
            ->where('subject_user_id', '!=', $viewer->id)
            ->with(['subject', 'requestedBy', 'approvedBy'])
            ->defaultSort('-created_at')
            ->allowedSorts(['created_at'])
            ->allowedFilters([$personMatches])
            ->withPaginator($prefix, tableName: request()->route()?->getName())
            ->withQueryString()
            ->through(fn (StaffMessageAccessRequest $accessRequest) => $accessRequest->summary());
    }

    public function tableStructure(string $prefix = 'requests'): Closure
    {
        return function (InertiaTable $table) use ($prefix) {
            $table->name($prefix)->pageName($prefix.'Page')
                ->withGlobalSearch()
                ->withEmptyState(['title' => __('Nobody has asked to open messages'), 'count' => 0])
                ->column(key: 'subject', label: __('Person'), canBeHidden: false, searchable: true)
                ->column(key: 'status', label: __('Status'), canBeHidden: false)
                ->column(key: 'reason', label: __('Reason'))
                ->column(key: 'period', label: __('Messages from'))
                ->column(key: 'requested_by', label: __('Asked by'))
                ->column(key: 'approved_by', label: __('Approved by'))
                ->column(key: 'created_at', label: __('Asked on'), sortable: true)
                ->defaultSort('-created_at');
        };
    }

    public function htmlResponse(LengthAwarePaginator $requests, ActionRequest $request): Response
    {
        $title = __('Message access');

        return Inertia::render(
            'Chat/StaffMessageAccess',
            [
                'breadcrumbs' => $this->getBreadcrumbs(),
                'title'       => $title,
                'pageHead'    => [
                    'title' => $title,
                    'icon'  => ['icon' => ['fal', 'fa-user-shield'], 'title' => $title],
                ],
                'access_hours' => StaffMessageAccessRequest::ACCESS_HOURS,
                'people'       => User::where('group_id', $this->viewer->group_id)
                    ->where('id', '!=', $this->viewer->id)
                    ->orderBy('contact_name')
                    ->get(['id', 'username', 'contact_name', 'status'])
                    ->map(fn (User $user) => [
                        'id'       => $user->id,
                        'label'    => ($user->contact_name ?: $user->username).' ('.$user->username.')',
                        'has_left' => !$user->status,
                    ]),
                'requests'     => JsonResource::collection($requests),
            ]
        )->table($this->tableStructure());
    }

    public function getBreadcrumbs(): array
    {
        return array_merge(
            ShowStaffMessaging::make()->getBreadcrumbs(null),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'icon'  => 'fal fa-user-shield',
                        'route' => ['name' => 'grp.chat.staff.access.index'],
                        'label' => __('Message access'),
                    ],
                ],
            ]
        );
    }
}
