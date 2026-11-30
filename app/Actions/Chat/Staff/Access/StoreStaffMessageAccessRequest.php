<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 02:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Access;

use App\Models\Chat\StaffMessageAccessRequest;
use App\Models\SysAdmin\User;
use App\Notifications\StaffMessageAccessNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * A group administrator asks to open one person's messages (INI-602). Nothing opens until a second one approves.
 */
class StoreStaffMessageAccessRequest
{
    use AsAction;

    public function authorize(ActionRequest $request): bool
    {
        return StaffMessageAccessRequest::isOwnGroupAdmin($request->user());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(ActionRequest $request): array
    {
        return [
            'subject_user_id'      => ['required', 'integer', Rule::exists('users', 'id')->where('group_id', $request->user()->group_id)],
            'reason'               => ['required', Rule::in(StaffMessageAccessRequest::REASONS)],
            'reason_details'       => ['required', 'string', 'min:10', 'max:2000'],
            'sources'              => ['required', 'array', 'min:1'],
            'sources.*'            => ['distinct', Rule::in(StaffMessageAccessRequest::SOURCES)],
            'period_from'          => ['required', 'date_format:Y-m-d'],
            'period_to'            => ['required', 'date_format:Y-m-d', 'after_or_equal:period_from'],
            'tell_forbidden'       => ['sometimes', 'boolean'],
            'tell_forbidden_basis' => ['nullable', 'required_if_accepted:tell_forbidden', 'string', 'min:10', 'max:2000'],
        ];
    }

    /**
     * @param  array<string, mixed>  $modelData
     */
    public function handle(User $requestedBy, array $modelData): StaffMessageAccessRequest
    {
        abort_unless(StaffMessageAccessRequest::isOwnGroupAdmin($requestedBy), 403);
        if ((int) $modelData['subject_user_id'] === $requestedBy->id) {
            throw ValidationException::withMessages(['subject_user_id' => __('Your own messages are already open to you')]);
        }

        $accessRequest = StaffMessageAccessRequest::create([
            ...$modelData,
            'sources'              => array_values($modelData['sources']),
            'tell_forbidden_basis' => ($modelData['tell_forbidden'] ?? false) ? $modelData['tell_forbidden_basis'] : null,
            'group_id'             => $requestedBy->group_id,
            'requested_by_user_id' => $requestedBy->id,
        ]);

        Notification::send($accessRequest->possibleApprovers(), new StaffMessageAccessNotification(
            __('A request to open messages is waiting'),
            __(':requester asks to open the messages of a person for :reason. A second group administrator has to approve it.', [
                'requester' => $requestedBy->contact_name,
                'reason'    => $accessRequest->reasonLabel(),
            ]),
            route('grp.chat.staff.access.show', $accessRequest)
        ));

        return $accessRequest;
    }

    public function asController(ActionRequest $request): JsonResponse
    {
        $accessRequest = $this->handle($request->user(), $request->validated());

        return response()->json(['id' => $accessRequest->ulid, 'status' => $accessRequest->status], 201);
    }
}
