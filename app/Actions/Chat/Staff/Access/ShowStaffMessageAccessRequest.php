<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 02:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Access;

use App\Actions\OrgAction;
use App\Actions\UI\WithInertia;
use App\InertiaTable\InertiaTable;
use App\Models\Chat\StaffMessageAccessRequest;
use App\Models\Chat\StaffMessageAccessView;
use App\Models\SysAdmin\User;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Resources\Json\JsonResource;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * One request: who asked and why, the second approval, and the record of who looked at what and when. Opening this page
 * shows no message and records nothing; reading goes through ViewStaffMessageAccess. A conversation's name and who is in
 * it are as private as its messages, so only whoever may read right now sees them here; others get ids and counts.
 */
class ShowStaffMessageAccessRequest extends OrgAction
{
    use AsAction;
    use WithInertia;

    private StaffMessageAccessRequest $accessRequest;

    private User $viewer;

    public function authorize(ActionRequest $request): bool
    {
        return StaffMessageAccessRequest::isOwnGroupAdmin($request->user());
    }

    public function asController(StaffMessageAccessRequest $staffMessageAccessRequest, ActionRequest $request): LengthAwarePaginator
    {
        $this->initialisationFromGroup(app('group'), $request);
        $this->viewer        = $request->user();
        $this->accessRequest = $staffMessageAccessRequest;
        abort_if($staffMessageAccessRequest->group_id !== $this->viewer->group_id || $staffMessageAccessRequest->subject_user_id === $this->viewer->id, 404);

        return $this->handle($staffMessageAccessRequest, $this->viewer);
    }

    public function handle(StaffMessageAccessRequest $accessRequest, User $viewer, string $prefix = 'looks'): LengthAwarePaginator
    {
        InertiaTable::updateQueryBuilderParameters($prefix);

        $looks = QueryBuilder::for(StaffMessageAccessView::class)
            ->where('staff_message_access_request_id', $accessRequest->id)
            ->with('user')
            ->defaultSort('-id')
            ->allowedSorts(['id'])
            ->withPaginator($prefix, tableName: request()->route()?->getName())
            ->withQueryString();

        $items  = $accessRequest->isOpenTo($viewer) ? collect($looks->items()) : collect();
        $reader = ViewStaffMessageAccess::make();
        $names  = [
            'verba' => $reader->verbaNames($items->where('source', 'verba')->pluck('conversation_id')),
            'slack' => $reader->slackNames($items->where('source', 'slack')->pluck('conversation_id')),
        ];
        $people = User::whereIn('id', $items->flatMap->told_user_ids)->pluck('contact_name', 'id');

        return $looks->through(function (StaffMessageAccessView $look) use ($names, $people) {
            $conversation = $look->source ? ($names[$look->source][$look->conversation_id] ?? null) : null;

            return [
                'id'              => $look->id,
                'viewed_at'       => $look->viewed_at->toIso8601String(),
                'by'              => $look->user->contact_name,
                'source'          => $look->source,
                'conversation_id' => $look->conversation_id,
                'conversation'    => $conversation ? ($conversation['name'] ?: implode(', ', $conversation['members'])) : null,
                'messages'        => count($look->message_ids),
                'told'            => collect($look->told_user_ids)->map(fn (int $id) => $people[$id] ?? null)->filter()->values()->all(),
                'told_count'      => count($look->told_user_ids),
                'untold'          => count($look->untold_slack_user_ids),
            ];
        });
    }

    public function tableStructure(string $prefix = 'looks'): Closure
    {
        return function (InertiaTable $table) use ($prefix) {
            $table->name($prefix)->pageName($prefix.'Page')
                ->withEmptyState(['title' => __('Nobody has looked yet'), 'count' => 0])
                ->column(key: 'viewed_at', label: __('When'), canBeHidden: false)
                ->column(key: 'by', label: __('Who looked'), canBeHidden: false)
                ->column(key: 'conversation', label: __('What'), canBeHidden: false)
                ->column(key: 'messages', label: __('Messages'), align: 'right')
                ->column(key: 'told', label: __('Told'))
                ->defaultSort('-id');
        };
    }

    public function htmlResponse(LengthAwarePaginator $looks, ActionRequest $request): Response
    {
        $accessRequest = $this->accessRequest->load(['subject', 'requestedBy', 'approvedBy']);
        $title         = __('Messages of :name', ['name' => $accessRequest->subject->contact_name]);

        return Inertia::render(
            'Chat/StaffMessageAccessRequest',
            [
                'breadcrumbs' => array_merge(IndexStaffMessageAccessRequests::make()->getBreadcrumbs(), [
                    [
                        'type'   => 'simple',
                        'simple' => [
                            'route' => ['name' => 'grp.chat.staff.access.show', 'parameters' => ['staffMessageAccessRequest' => $accessRequest->ulid]],
                            'label' => $accessRequest->subject->contact_name,
                        ],
                    ],
                ]),
                'title'       => $title,
                'pageHead'    => [
                    'title' => $title,
                    'icon'  => ['icon' => ['fal', 'fa-user-shield'], 'title' => $title],
                ],
                'access_request' => [
                    ...$accessRequest->summary(),
                    'reason_details'       => $accessRequest->reason_details,
                    'sources'              => $accessRequest->sources,
                    'tell_forbidden'       => $accessRequest->tell_forbidden,
                    'tell_forbidden_basis' => $accessRequest->tell_forbidden_basis,
                    'approved_at'          => $accessRequest->approved_at?->toIso8601String(),
                    'expires_at'           => $accessRequest->expires_at?->toIso8601String(),
                    'ended_at'             => $accessRequest->ended_at?->toIso8601String(),
                    'subject_told_at'      => $accessRequest->subject_told_at?->toIso8601String(),
                    'can_approve'          => $accessRequest->status === 'pending' && $accessRequest->requested_by_user_id !== $this->viewer->id,
                    'can_read'             => $accessRequest->isOpenTo($this->viewer),
                ],
                'access_hours' => StaffMessageAccessRequest::ACCESS_HOURS,
                'per_page'     => ViewStaffMessageAccess::PER_PAGE,
                'looks'        => JsonResource::collection($looks),
            ]
        )->table($this->tableStructure());
    }
}
