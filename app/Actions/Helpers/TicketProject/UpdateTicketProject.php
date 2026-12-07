<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 03 Oct 2026 12:59:07 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\TicketProject;

use App\Actions\OrgAction;
use App\Enums\Helpers\Ticket\TicketProjectStatusEnum;
use App\Models\Helpers\TicketProject;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

class UpdateTicketProject extends OrgAction
{
    private ?TicketProject $updatingProject = null;

    public function handle(TicketProject $project, array $modelData): TicketProject
    {
        if ($project->isClosed() && array_diff(array_keys($modelData), ['status'])) {
            throw ValidationException::withMessages(['status' => __('This project is closed. Reopen it to change it.')]);
        }

        if (Arr::exists($modelData, 'member_ids')) {
            $project->members()->sync(Arr::pull($modelData, 'member_ids') ?? []);
        }

        if (Arr::exists($modelData, 'milestones')) {
            $this->syncMilestones($project, Arr::pull($modelData, 'milestones') ?? []);
        }

        if (Arr::exists($modelData, 'milestone')) {
            $this->updateMilestone($project, Arr::pull($modelData, 'milestone'));
        }

        if (Arr::get($modelData, 'is_pinned')) {
            $modelData['target_date'] = null;
        }

        $project->update($modelData);

        return $project;
    }

    /**
     * The whole list comes back from the page in its order: rows it no longer has are removed
     * (their tickets and tasks stay in the project, just without a milestone), the rest are
     * updated or created, and done_at keeps its first stamp while the milestone stays ticked.
     *
     * @param array<int, array{id?: int|null, name: string, description?: string|null, start_date?: string|null, due_date?: string|null, done?: bool}> $milestones
     */
    private function syncMilestones(TicketProject $project, array $milestones): void
    {
        DB::transaction(function () use ($project, $milestones) {
            $existing = $project->milestones()->get()->keyBy('id');
            $keptIds  = collect($milestones)->pluck('id')->filter()->all();

            $project->milestones()->whereNotIn('id', $keptIds)->delete();

            foreach (array_values($milestones) as $position => $milestone) {
                $current = isset($milestone['id']) ? $existing->get($milestone['id']) : null;
                $isDone  = (bool) ($milestone['done'] ?? false);

                $attributes = [
                    'name'        => trim($milestone['name']),
                    'description' => $milestone['description'] ?? $current?->description,
                    'start_date'  => $milestone['start_date'] ?? null,
                    'due_date'    => $milestone['due_date'] ?? null,
                    'done_at'     => $isDone ? ($current?->done_at ?? now()) : null,
                    'position'    => $position,
                ];

                $current ? $current->update($attributes) : $project->milestones()->create($attributes);
            }
        });
    }

    /**
     * One milestone edited on its own page: the other milestones are left as they are,
     * and an empty summary clears it.
     *
     * @param array{id: int, name: string, description?: string|null, start_date?: string|null, due_date?: string|null, done?: bool} $data
     */
    private function updateMilestone(TicketProject $project, array $data): void
    {
        $milestone = $project->milestones()->findOrFail($data['id']);
        $isDone    = (bool) ($data['done'] ?? false);

        $milestone->update([
            'name'        => trim($data['name']),
            'description' => Arr::exists($data, 'description') ? (trim((string) $data['description']) ?: null) : $milestone->description,
            'start_date'  => $data['start_date'] ?? null,
            'due_date'    => $data['due_date'] ?? null,
            'done_at'     => $isDone ? ($milestone->done_at ?? now()) : null,
        ]);
    }

    public function authorize(ActionRequest $request): bool
    {
        $project = $request->route('ticketProject');

        return $this->asAction || ($project->group_id === $request->user()->group_id && $project->canBeEditedBy($request->user()));
    }

    public function rules(): array
    {
        return [
            'name'                    => ['sometimes', 'string', 'max:255'],
            'description'             => ['sometimes', 'nullable', 'string', 'max:20000'],
            'status'                  => ['sometimes', Rule::enum(TicketProjectStatusEnum::class)],
            'is_pinned'               => ['sometimes', 'boolean'],
            'start_date'              => ['sometimes', 'date'],
            'target_date'             => ['sometimes', 'nullable', 'date', 'after_or_equal:'.($this->get('start_date') ?? ($this->updatingProject ?? request()->route('ticketProject'))?->start_date?->toDateString() ?? '1900-01-01')],
            'owner_id'                => ['sometimes', 'nullable', Rule::exists('users', 'id')->where('group_id', $this->group->id)],
            'member_ids'              => ['sometimes', 'nullable', 'array'],
            'member_ids.*'            => [Rule::exists('users', 'id')->where('group_id', $this->group->id)],
            'parent_id'               => ['sometimes', 'nullable', 'integer', StoreTicketProject::parentRule($this->group->id), function (string $attribute, mixed $value, Closure $fail) {
                $project = $this->updatingProject ?? request()->route('ticketProject');
                if ($value === null || !$project) {
                    return;
                }
                if ((int) $value === $project->id) {
                    $fail(__('A project cannot be its own parent.'));
                } elseif ($project->children()->exists()) {
                    $fail(__('This project has sub-projects, so it cannot become a sub-project itself.'));
                }
            }],
            'milestones'              => ['sometimes', 'nullable', 'array', 'max:100'],
            'milestones.*.id'          => ['nullable', 'integer'],
            'milestones.*.name'        => ['required', 'string', 'max:255'],
            'milestones.*.description' => ['nullable', 'string', 'max:5000'],
            'milestones.*.start_date'  => ['nullable', 'date'],
            'milestones.*.due_date'    => ['nullable', 'date'],
            'milestones.*.done'        => ['sometimes', 'boolean'],
            'milestone'               => ['sometimes', 'array'],
            'milestone.id'            => ['required_with:milestone', 'integer'],
            'milestone.name'          => ['required_with:milestone', 'string', 'max:255'],
            'milestone.description'   => ['nullable', 'string', 'max:5000'],
            'milestone.start_date'    => ['nullable', 'date'],
            'milestone.due_date'      => ['nullable', 'date'],
            'milestone.done'          => ['sometimes', 'boolean'],
        ];
    }

    public function action(TicketProject $project, array $modelData): TicketProject
    {
        $this->asAction        = true;
        $this->updatingProject = $project;
        $this->initialisationFromGroup($project->group, $modelData);

        return $this->handle($project, $this->validatedData);
    }

    public function asController(TicketProject $ticketProject, ActionRequest $request): TicketProject
    {
        $this->initialisationFromGroup($ticketProject->group, $request);

        return $this->handle($ticketProject, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
