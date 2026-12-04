<?php

/*
 * Created: Fri, 16 Oct 2026
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Web\Seo;

use App\Actions\Chat\Staff\SendStaffMessage;
use App\Actions\Tasks\SendStaffTaskBadgeUpdateToUsers;
use App\Actions\Tasks\StoreStaffTask;
use App\Actions\Tasks\UpdateStaffTask;
use App\Enums\Tasks\StaffTaskStatusEnum;
use App\Events\BroadcastStaffTaskChanged;
use App\Models\SysAdmin\User;
use App\Models\Tasks\StaffTask;
use App\Models\Web\Webpage;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\Concerns\AsAction;
use Spatie\Permission\Models\Permission;

/**
 * Sending an SEO review gives the webmasters handling the page one task to implement it. The SEO
 * team picks the webmaster it is assigned to; left empty, the webmaster who locked the page is
 * assigned and the ones granted edit access work on it too. Nobody handles an unlocked page, so
 * its task then waits in the webmaster department. Sending again updates the open task, moving it
 * to the webmaster picked, and validating the review closes it.
 */
class AskWebmastersToImplementSeoReview
{
    use AsAction;

    public const string TASK_KIND = 'seo_review';

    public const string DEPARTMENT = 'webmaster';

    /**
     * @param array{model_type?: string, model_id?: int} $link
     */
    public function handle(Webpage $webpage, User $requester, int $suggestionsCount, string $reviewUrl, array $link = [], ?int $webmasterId = null): ?StaffTask
    {
        if ($suggestionsCount === 0) {
            return null;
        }

        $openTask = $this->openTaskFor($webpage);

        if ($openTask) {
            if ($webmasterId && $webmasterId !== $openTask->assignee_id) {
                $openTask = UpdateStaffTask::run($openTask, $requester, ['assignee_id' => $webmasterId]);
            }

            SendStaffMessage::run($openTask->conversation, $requester, [
                'body' => trans_choice(':user sent the SEO review again, :count suggestion is waiting and replaces the earlier ones.|:user sent the SEO review again, :count suggestions are waiting and replace the earlier ones.', $suggestionsCount, ['user' => $requester->chatName()]),
            ]);
            BroadcastStaffTaskChanged::dispatch($openTask);
            SendStaffTaskBadgeUpdateToUsers::run($openTask->involvedUserIds());

            return $openTask;
        }

        $webmasterIds = $this->webmasterIdsHandling($webpage, $requester);
        if ($webmasterId) {
            $webmasterIds = [$webmasterId, ...array_values(array_diff($webmasterIds, [$webmasterId]))];
        }

        $assignment = $webmasterIds
            ? ['assignee_id' => $webmasterIds[0], 'collaborator_ids' => array_slice($webmasterIds, 1)]
            : ['department' => self::DEPARTMENT];

        return StoreStaffTask::run($requester, [
            'subject'     => __('Implement the SEO suggestions on :page', ['page' => $webpage->code]),
            'description' => trans_choice(':user sent :count SEO suggestion for :page. Implement it, then validate the review.|:user sent :count SEO suggestions for :page. Implement each one, then validate the review.', $suggestionsCount, [
                'user' => $requester->chatName(),
                'page' => $webpage->code,
            ])."\n\n".$reviewUrl,
            'data'        => ['kind' => self::TASK_KIND, 'webpage_id' => $webpage->id, 'shop_id' => $webpage->shop_id, 'organisation_id' => $webpage->organisation_id],
            ...$link,
            ...$assignment,
        ]);
    }

    /**
     * The staff the SEO team can assign the task to: everyone with webmaster access to the page's
     * shop or above, the same permissions that let a webmaster validate the review. Read through
     * the tables rather than User::permission(), because roles are scoped to the group.
     *
     * @return array<int, array{value: int, label: string}>
     */
    public static function webmasterOptions(Webpage $webpage, User $requester): array
    {
        $permissionIds = Permission::whereIn('name', self::webmasterPermissions($webpage))->pluck('id');

        if ($permissionIds->isEmpty()) {
            return [];
        }

        $throughRoles = DB::table('model_has_roles')
            ->join('role_has_permissions', 'role_has_permissions.role_id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', 'User')
            ->where('model_has_roles.group_id', $requester->group_id)
            ->whereIn('role_has_permissions.permission_id', $permissionIds)
            ->select('model_has_roles.model_id');

        $userIds = DB::table('model_has_permissions')
            ->where('model_type', 'User')
            ->where('group_id', $requester->group_id)
            ->whereIn('permission_id', $permissionIds)
            ->select('model_id')
            ->union($throughRoles);

        return User::query()
            ->where('group_id', $requester->group_id)
            ->where('status', true)
            ->where('is_bot', false)
            ->whereIn('id', $userIds)
            ->get()
            ->filter(fn (User $user) => StaffTask::canBeAssigned($user))
            ->map(fn (User $user) => ['value' => $user->id, 'label' => $user->chatName()])
            ->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public static function webmasterPermissions(Webpage $webpage): array
    {
        return ['group-webmaster.view', "supervisor-web.$webpage->shop_id", "web.$webpage->shop_id.edit"];
    }

    /**
     * The webmaster already handling the page: the assignee of its open task, otherwise who locked it.
     */
    public static function currentWebmasterId(Webpage $webpage): ?int
    {
        return self::make()->openTaskFor($webpage)?->assignee_id ?? $webpage->locked_by_user_id;
    }

    /**
     * @return array<int, mixed>
     */
    public static function webmasterRules(Webpage $webpage, User $requester): array
    {
        return ['sometimes', 'nullable', 'integer', Rule::in(array_column(self::webmasterOptions($webpage, $requester), 'value'))];
    }

    public function close(Webpage $webpage): void
    {
        $task = $this->openTaskFor($webpage);

        if (!$task) {
            return;
        }

        $task->update(['status' => StaffTaskStatusEnum::DONE, 'closed_at' => now()]);

        BroadcastStaffTaskChanged::dispatch($task);
        SendStaffTaskBadgeUpdateToUsers::run($task->involvedUserIds());
    }

    /**
     * The lock owner first, so they are the assignee, then everyone whose edit grant is still valid.
     *
     * @return array<int, int>
     */
    private function webmasterIdsHandling(Webpage $webpage, User $requester): array
    {
        if (!$webpage->isLocked()) {
            return [];
        }

        $candidateIds = collect([$webpage->locked_by_user_id])
            ->merge(Arr::pluck(Arr::get($webpage->lock_data, 'editors', []), 'user_id'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $webmasters = User::whereIn('id', $candidateIds)
            ->where('status', true)
            ->whereNot('id', $requester->id)
            ->get()
            ->filter(fn (User $user) => $webpage->canBeEditedBy($user) && StaffTask::canBeAssigned($user))
            ->keyBy('id');

        return $candidateIds->filter(fn (int $id) => $webmasters->has($id))->values()->all();
    }

    private function openTaskFor(Webpage $webpage): ?StaffTask
    {
        return StaffTask::open()
            ->where('data->kind', self::TASK_KIND)
            ->where('data->webpage_id', $webpage->id)
            ->first();
    }
}
